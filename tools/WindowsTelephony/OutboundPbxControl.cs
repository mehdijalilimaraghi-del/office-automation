using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.IO;
using System.Net.Sockets;
using System.Text;
using System.Text.RegularExpressions;
using System.Threading;
using OfficeAutomation.Telephony.Diagnostics;
namespace OfficeAutomation.Telephony.Bridge {
 public sealed class OutboundPbxRequest {
  public Guid Channel {get;private set;}public string Extension {get;private set;}public string Number {get;private set;}
  internal OutboundPbxRequest(Guid channel,string extension,string number){Channel=channel;Extension=extension;Number=number;}
 }
 // Local, authenticated ESL with a deliberately fixed API surface; no arbitrary command execution.
 public sealed class OutboundPbxControl:IDisposable {
  readonly int port;readonly string secret;readonly HashSet<string> allowed;
  TcpClient client;NetworkStream stream;CancellationToken cancel;Stopwatch deadline;
  public Guid[] Channels{get;private set;}
  public OutboundPbxControl(int port,string secret,string[] extensions) {
   if(port<1024||port>65535||!Regex.IsMatch(secret??"",@"\A[a-f0-9]{48}\z"))throw new ArgumentException("Invalid local PBX control");
   allowed=new HashSet<string>(StringComparer.Ordinal);
   foreach(string extension in extensions??new string[0]){if(!Regex.IsMatch(extension??"",@"\A[1-9][0-9]{2,5}\z"))throw new ArgumentException("Invalid allowed extension");allowed.Add(extension);}
   this.port=port;this.secret=secret;
  }
  sealed class Frame {public readonly Dictionary<string,string> Headers=new Dictionary<string,string>(StringComparer.OrdinalIgnoreCase);public string Body="";}
  byte ReadByte(){
   while(true){cancel.ThrowIfCancellationRequested();if(deadline.ElapsedMilliseconds>3000)throw new TimeoutException("outbound_control_timeout");
    try{int value=stream.ReadByte();if(value<0)throw new IOException("outbound_control_closed");return (byte)value;}
    catch(IOException error){var socket=error.InnerException as SocketException;if(socket!=null&&socket.SocketErrorCode==SocketError.TimedOut)continue;throw;}
   }
  }
  Frame Read(){
   var header=new StringBuilder();while(true){header.Append((char)ReadByte());if(header.Length>8192)throw new IOException("outbound_control_header_limit");if(header.Length>=2&&header[header.Length-1]=='\n'&&header[header.Length-2]=='\n')break;}
   var result=new Frame();foreach(string line in header.ToString().Split('\n')){int at=line.IndexOf(':');if(at>0)result.Headers[line.Substring(0,at).Trim()]=line.Substring(at+1).Trim();}
   string raw;int length=0;if(result.Headers.TryGetValue("Content-Length",out raw)&&(!int.TryParse(raw,out length)||length<0||length>131072))throw new IOException("outbound_control_body_limit");
   var bytes=new byte[length];for(int i=0;i<length;i++)bytes[i]=ReadByte();result.Body=Encoding.UTF8.GetString(bytes);return result;
  }
  static string Header(Frame frame,string name){string value;return frame.Headers.TryGetValue(name,out value)?value:"";}
  void Send(string command){cancel.ThrowIfCancellationRequested();byte[] bytes=Encoding.ASCII.GetBytes(command+"\n\n");stream.Write(bytes,0,bytes.Length);}
  void Connect(CancellationToken cancellation){
   cancel=cancellation;if(client!=null)return;deadline=Stopwatch.StartNew();client=new TcpClient();
   var pending=client.BeginConnect("127.0.0.1",port,null,null);try{while(!pending.AsyncWaitHandle.WaitOne(50)){cancel.ThrowIfCancellationRequested();if(deadline.ElapsedMilliseconds>2000)throw new TimeoutException("outbound_control_connect_timeout");}client.EndConnect(pending);}finally{pending.AsyncWaitHandle.Close();}
   stream=client.GetStream();stream.ReadTimeout=200;stream.WriteTimeout=1000;
   if(Header(Read(),"Content-Type")!="auth/request")throw new IOException("outbound_control_unexpected_greeting");
   Send("auth "+secret);if(Header(Read(),"Reply-Text")!="+OK accepted")throw new IOException("outbound_control_authentication_rejected");
  }
  string Api(string command){deadline=Stopwatch.StartNew();Send("api "+command);var reply=Read();if(Header(reply,"Content-Type")!="api/response")throw new IOException("outbound_control_unexpected_reply");return reply.Body.Trim();}
  string Variable(Guid channel,string name){return Api("uuid_getvar "+channel.ToString("D")+" "+name);}
  OutboundPbxRequest ReadRequest(Guid channel){
   if(channel==Guid.Empty||Variable(channel,"office_external_request")!="true"||Variable(channel,"current_application")!="park")return null;
   string extension=Variable(channel,"sip_auth_username");if(!allowed.Contains(extension))return null;
   string number=Variable(channel,"office_external_number");if(!Regex.IsMatch(number,@"\A[0-9]{3,20}\z"))return null;
   return new OutboundPbxRequest(channel,extension,number);
  }
  public OutboundPbxRequest[] Pending(CancellationToken cancellation){
   Connect(cancellation);string json=Api("show channels as json");
   var matches=Regex.Matches(json,"\"uuid\"\\s*:\\s*\"([a-fA-F0-9-]{36})\"");
   if(matches.Count>40)throw new IOException("outbound_control_channel_limit");
   var result=new List<OutboundPbxRequest>();var seen=new HashSet<Guid>();
   var channels=new List<Guid>();
   foreach(Match match in matches){Guid id;if(!Guid.TryParse(match.Groups[1].Value,out id)||!seen.Add(id))continue;channels.Add(id);var request=ReadRequest(id);if(request!=null)result.Add(request);}
   Channels=channels.ToArray();return result.ToArray();
  }
  public bool IsPending(OutboundPbxRequest request,CancellationToken cancellation){
   if(request==null)return false;Connect(cancellation);var actual=ReadRequest(request.Channel);
   return actual!=null&&actual.Extension==request.Extension&&actual.Number==request.Number;
  }
  public void RejectBusy(OutboundPbxRequest request,CancellationToken cancellation){
   if(!IsPending(request,cancellation))return;
   if(!Api("uuid_kill "+request.Channel.ToString("D")+" USER_BUSY").StartsWith("+OK",StringComparison.Ordinal))throw new IOException("outbound_request_busy_failed");
  }
  public void Bridge(OutboundPbxRequest request,Guid gatewayChannel,string gatewayCallId,CancellationToken cancellation){
   if(gatewayChannel==Guid.Empty||!Regex.IsMatch(gatewayCallId??"",@"\A[a-f0-9]{32}\z"))throw new ArgumentException("Invalid gateway dialog");
   if(!IsPending(request,cancellation))throw new IOException("outbound_request_cancelled");
   if(Variable(gatewayChannel,"sip_auth_username")!="office_modem"||Variable(gatewayChannel,"destination_number")!="9198"||Variable(gatewayChannel,"sip_call_id")!=gatewayCallId||Variable(gatewayChannel,"current_application")!="park")throw new IOException("outbound_gateway_dialog_mismatch");
   if(!Api("uuid_answer "+request.Channel.ToString("D")).StartsWith("+OK",StringComparison.Ordinal))throw new IOException("outbound_request_answer_failed");
   if(!Api("uuid_bridge "+request.Channel.ToString("D")+" "+gatewayChannel.ToString("D")).StartsWith("+OK",StringComparison.Ordinal))throw new IOException("outbound_request_bridge_failed");
  }
  public void MarkDialAccepted(OutboundPbxRequest request){
   if(request==null||!allowed.Contains(request.Extension))return;
   if(Variable(request.Channel,"sip_auth_username")!=request.Extension||Variable(request.Channel,"office_external_number")!=request.Number)return;
   Api("uuid_setvar "+request.Channel.ToString("D")+" office_dial_accepted true");
  }
  public bool GatewayIsFax(Guid channel,string callId,CancellationToken cancellation){
   if(channel==Guid.Empty||!Regex.IsMatch(callId??"",@"\A[a-f0-9]{32}\z"))return false;Connect(cancellation);
   return Variable(channel,"sip_auth_username")=="office_modem"&&Variable(channel,"sip_call_id")==callId&&Variable(channel,"office_media_mode")=="fax";
  }
  public void StartFax(Guid channel,string callId,Guid jobId,Guid attemptId,string number,CancellationToken cancellation,bool independent=false,bool deferTransfer=false){
   if(channel==Guid.Empty||jobId==Guid.Empty||attemptId==Guid.Empty||!Regex.IsMatch(callId??"",@"\A[a-f0-9]{32}\z")||!Regex.IsMatch(number??"",@"\A[0-9]{3,20}\z"))throw new ArgumentException("Invalid fax dialog");
   Connect(cancellation);
   if(Variable(channel,"sip_auth_username")!="office_modem"||Variable(channel,"destination_number")!="9198"||Variable(channel,"sip_call_id")!=callId||Variable(channel,"current_application")!="park")throw new IOException("fax_gateway_dialog_mismatch");
   string id=channel.ToString("D");
   foreach(var item in new[]{new[]{"office_fax_job",jobId.ToString("D")},new[]{"office_fax_attempt",attemptId.ToString("D")},new[]{"office_external_number",number},new[]{"office_fax_direction","outgoing"},new[]{"office_media_mode","fax"}}){
    if(!Api("uuid_setvar "+id+" "+item[0]+" "+item[1]).StartsWith("+OK",StringComparison.Ordinal))throw new IOException("fax_gateway_metadata_failed");
   }
   if(independent)foreach(string variable in new[]{"office_configuration_revision","office_device_binding"})
    if(!Api("uuid_setvar "+id+" "+variable).StartsWith("+OK",StringComparison.Ordinal))throw new IOException("fax_independent_scope_failed");
   if(deferTransfer)return; // Bind audit metadata before waiting for a destination keypad.
   if(!Api("uuid_transfer "+id+" "+id+" XML office_fax_send").StartsWith("+OK",StringComparison.Ordinal))throw new IOException("fax_gateway_start_failed");
  }
  public void Dispose(){if(stream!=null)stream.Dispose();if(client!=null)client.Close();stream=null;client=null;}
 }

 public sealed class OutboundPbxSnapshot {
  public readonly OutboundPbxRequest[] Pending;public readonly Guid[] Channels;public readonly long UtcTicks;
  internal OutboundPbxSnapshot(OutboundPbxRequest[] pending,Guid[] channels){Pending=pending;Channels=channels;UtcTicks=DateTime.UtcNow.Ticks;}
  public bool Contains(Guid channel){return Array.IndexOf(Channels,channel)>=0;}
 }
 public sealed class OutboundPbxMonitor:IDisposable {
  readonly int port;readonly string secret;readonly string[] extensions;
  readonly CancellationTokenSource stop=new CancellationTokenSource();System.Threading.Tasks.Task worker;
  volatile OutboundPbxSnapshot snapshot;volatile string errorCode;
  public OutboundPbxSnapshot Snapshot{get{return snapshot;}}public string ErrorCode{get{return errorCode;}}
  public OutboundPbxMonitor(int port,string secret,string[] extensions){this.port=port;this.secret=secret;this.extensions=(string[])extensions.Clone();}
  public void Start(){
   if(worker!=null)throw new InvalidOperationException("Outbound monitor already started");
   worker=System.Threading.Tasks.Task.Factory.StartNew(()=>{
    try{
     while(!stop.IsCancellationRequested){
      try{using(var control=new OutboundPbxControl(port,secret,extensions)){var pending=control.Pending(stop.Token);snapshot=new OutboundPbxSnapshot(pending,control.Channels);errorCode=null;}}
      catch(OperationCanceledException){break;}
      catch{errorCode="outbound_control_unavailable";}
      stop.Token.WaitHandle.WaitOne(500);
     }
    }finally{stop.Dispose();}
   },CancellationToken.None,System.Threading.Tasks.TaskCreationOptions.LongRunning,System.Threading.Tasks.TaskScheduler.Default);
  }
  public System.Threading.Tasks.Task<bool> RejectBusy(OutboundPbxRequest request){
   return System.Threading.Tasks.Task.Factory.StartNew(()=>{
    try{using(var control=new OutboundPbxControl(port,secret,extensions)){control.RejectBusy(request,stop.Token);}return true;}
    catch{errorCode="outbound_rejection_failed";return false;}
   });
  }
  public void Dispose(){try{stop.Cancel();}catch(ObjectDisposedException){}}
 }
 public sealed class OutboundPbxAudioEndpoint:IVoiceAudioEndpoint,IOutgoingDialObserver {
  readonly LocalSipAudioEndpoint sip;readonly OutboundPbxControl control;readonly OutboundPbxRequest request;
  public OutboundPbxAudioEndpoint(LocalSipAudioEndpoint sip,OutboundPbxControl control,OutboundPbxRequest request){if(sip==null||control==null||request==null)throw new ArgumentNullException();this.sip=sip;this.control=control;this.request=request;}
  public bool Ended{get{return sip.Ended;}}
  public SipBridgeMetrics Metrics{get{return sip.Metrics;}}
  public void DialAccepted(){try{control.MarkDialAccepted(request);}catch{/* A reporting outage must not interrupt accepted call audio. */}}
  public void Open(CancellationToken cancellation){sip.Open(cancellation);Guid channel;if(!Guid.TryParse(sip.GreetingChannel,out channel))throw new IOException("outbound_gateway_channel_missing");control.Bridge(request,channel,sip.DialogCallId,cancellation);}
  public void ReceiveAudio(byte[] bytes){sip.ReceiveAudio(bytes);}public byte[] TransmitAudio(int count){return sip.TransmitAudio(count);}
  public void Dispose(){try{sip.Dispose();}finally{control.Dispose();}}
 }
 public sealed class OutgoingFaxAudioEndpoint:IVoiceAudioEndpoint,IOutgoingDialObserver {
  readonly LocalSipAudioEndpoint sip;readonly OutboundPbxControl control;readonly string profileRoot,source,sha256,number;
  readonly Guid jobId,attemptId;readonly bool independent;Guid channel;CancellationToken cancellation;bool accepted;
  public OutgoingFaxAudioEndpoint(LocalSipAudioEndpoint sip,OutboundPbxControl control,string profileRoot,string source,string sha256,string number,Guid jobId,Guid attemptId):this(sip,control,profileRoot,source,sha256,number,jobId,attemptId,false){}
  readonly byte[] extensionAudio;int extensionPosition;
  public OutgoingFaxAudioEndpoint(LocalSipAudioEndpoint sip,OutboundPbxControl control,string profileRoot,string source,string sha256,string number,Guid jobId,Guid attemptId,bool independent):this(sip,control,profileRoot,source,sha256,number,jobId,attemptId,independent,"",5){}
  public OutgoingFaxAudioEndpoint(LocalSipAudioEndpoint sip,OutboundPbxControl control,string profileRoot,string source,string sha256,string number,Guid jobId,Guid attemptId,bool independent,string extension,int waitSeconds){
   extensionAudio=BuildExtensionAudio(extension,waitSeconds);
   if(sip==null||control==null)throw new ArgumentNullException();
   if(!Regex.IsMatch(sha256??"",@"\A[a-f0-9]{64}\z")||!Regex.IsMatch(number??"",@"\A[0-9]{3,20}\z")||jobId==Guid.Empty||attemptId==Guid.Empty)throw new ArgumentException("Invalid prepared fax");
   this.profileRoot=Path.GetFullPath(profileRoot);this.source=Path.GetFullPath(source);
   if(this.profileRoot.StartsWith(@"\\")||!this.source.StartsWith(Path.Combine(this.profileRoot,"storage","fax-jobs")+Path.DirectorySeparatorChar,StringComparison.OrdinalIgnoreCase))throw new ArgumentException("Fax source must be private local storage");
   this.sip=sip;this.control=control;this.sha256=sha256;this.number=number;this.jobId=jobId;this.attemptId=attemptId;this.independent=independent;
  }
  static void CheckLocalPath(string path){
   for(string current=path;!string.IsNullOrEmpty(current);current=Path.GetDirectoryName(current))
    if((File.GetAttributes(current)&FileAttributes.ReparsePoint)!=0)throw new IOException("fax_storage_redirected");
  }
  public bool Ended{get{return sip.Ended;}}
  public SipBridgeMetrics Metrics{get{return sip.Metrics;}}
  public void Open(CancellationToken cancellation){
   this.cancellation=cancellation;cancellation.ThrowIfCancellationRequested();CheckLocalPath(source);
   var info=new FileInfo(source);if(info.Length<8||info.Length>20*1024*1024)throw new IOException("fax_source_invalid");
   sip.Open(cancellation);if(!Guid.TryParse(sip.GreetingChannel,out channel))throw new IOException("fax_gateway_channel_missing");
   string destination=Path.Combine(profileRoot,"storage","fax-"+channel.ToString("D")+".tif");
   CheckLocalPath(Path.GetDirectoryName(destination));
   bool created=false;try{
    using(var input=new FileStream(source,FileMode.Open,FileAccess.Read,FileShare.Read))
    using(var output=new FileStream(destination,FileMode.CreateNew,FileAccess.ReadWrite,FileShare.None)){
     created=true;
     input.CopyTo(output);output.Flush();output.Position=0;
     using(var hash=System.Security.Cryptography.SHA256.Create()){
      string actual=BitConverter.ToString(hash.ComputeHash(output)).Replace("-","").ToLowerInvariant();
      if(actual!=sha256)throw new IOException("fax_source_hash_mismatch");
     }
    }
   }catch{if(created&&File.Exists(destination))File.Delete(destination);throw;}
  }
  public void DialAccepted(){
   if(accepted)throw new InvalidOperationException("fax_already_started");
   accepted=true;
   if(extensionAudio.Length>0)control.StartFax(channel,sip.DialogCallId,jobId,attemptId,number,cancellation,independent,true);
   if(extensionAudio.Length==0)control.StartFax(channel,sip.DialogCallId,jobId,attemptId,number,cancellation,independent);
  }
  public static byte[] BuildExtensionAudio(string extension,int waitSeconds){
   extension=extension??"";
   if(extension.Length==0)return new byte[0];
   if(!Regex.IsMatch(extension,@"\A[0-9*#]{1,20}\z")||waitSeconds<1||waitSeconds>60)throw new ArgumentException("Invalid fax destination extension");
   // 8kHz mu-law, 120ms DTMF / 100ms gap, then 500ms for routing.
   int offset=waitSeconds*8000;var audio=new byte[offset+extension.Length*1760+4000];
   for(int i=0;i<audio.Length;i++)audio[i]=255;
   const string keys="123456789*0#";int[] low={697,770,852,941},high={1209,1336,1477};
   foreach(char digit in extension){int key=keys.IndexOf(digit);for(int i=0;i<960;i++){
    double ramp=Math.Min(1.0,Math.Min(i/40.0,(959-i)/40.0));
    short sample=(short)(ramp*6000*(Math.Sin(2*Math.PI*low[key/3]*i/8000.0)+Math.Sin(2*Math.PI*high[key%3]*i/8000.0)));
    audio[offset+i]=VoiceCodec.EncodeMuLaw(sample);
   }offset+=1760;}
   return audio;
  }
  public void ReceiveAudio(byte[] bytes){sip.ReceiveAudio(bytes);}
  public byte[] TransmitAudio(int count){
   byte[] audio=sip.TransmitAudio(count);
   if(accepted&&extensionPosition<extensionAudio.Length){
    cancellation.ThrowIfCancellationRequested();
    int take=Math.Min(count,extensionAudio.Length-extensionPosition);Array.Copy(extensionAudio,extensionPosition,audio,0,take);extensionPosition+=take;
    if(extensionPosition==extensionAudio.Length)control.StartFax(channel,sip.DialogCallId,jobId,attemptId,number,cancellation,independent);
   }
   return audio;
  }
  public void Dispose(){try{sip.Dispose();}finally{control.Dispose();}}
 }
 public sealed class GatewayFaxMediaObserver:IDisposable {
  readonly CancellationTokenSource stop=new CancellationTokenSource();System.Threading.Tasks.Task worker;
  public GatewayFaxMediaObserver(int port,string secret,LocalSipAudioEndpoint sip,IFaxAudioProcessor processor){
   if(sip==null||processor==null)throw new ArgumentNullException();
   worker=System.Threading.Tasks.Task.Factory.StartNew(()=>{
    try{
     while(!stop.IsCancellationRequested){
      Guid channel;if(Guid.TryParse(sip.GreetingChannel,out channel)){
       try{using(var control=new OutboundPbxControl(port,secret,new string[0]))if(control.GatewayIsFax(channel,sip.DialogCallId,stop.Token)){processor.EnableFaxPassthrough();return;}}catch(OperationCanceledException){break;}catch{/* Retry only our bound private gateway; never switch ordinary voice on an error. */}
      }
      stop.Token.WaitHandle.WaitOne(100);
     }
    }finally{stop.Dispose();}
   },CancellationToken.None,System.Threading.Tasks.TaskCreationOptions.LongRunning,System.Threading.Tasks.TaskScheduler.Default);
  }
  public void Dispose(){try{stop.Cancel();}catch(ObjectDisposedException){}}
 }
}
