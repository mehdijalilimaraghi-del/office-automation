using System;
using System.Collections.Generic;
using System.Linq;
using System.Text;
using System.Threading;
using OfficeAutomation.Telephony.Diagnostics;
public sealed class CallerIdFakePort:IVoicePort,IVoiceFlowControlPort {
 public readonly DiagnosticFakePort Inner=new DiagnosticFakePort{NoRing=true};readonly Queue<byte> replies=new Queue<byte>();
 public string Capabilities="0,1,2";public string Mode="0",Report="NMBR = 02112345678\r\nNAME = Private network label\r\n";public bool Unsupported,RejectRestore,SuppressRing;public string Class="0";
 public int DelayMilliseconds;readonly System.Diagnostics.Stopwatch reportWatch=new System.Diagnostics.Stopwatch();bool configured,reported,delayedSent;
 public void Open(){Inner.Open();}
 public int Available{get{
  if(replies.Count==0&&Inner.Available==0&&configured&&!reported&&!SuppressRing){reported=true;reportWatch.Start();Enqueue("\r\nRING\r\n"+(DelayMilliseconds==0&&Class=="8"?Report:""));}
  if(reported&&DelayMilliseconds>0&&!delayedSent&&reportWatch.ElapsedMilliseconds>=DelayMilliseconds){delayedSent=true;if(Class=="8")Enqueue(Report);}return replies.Count>0?replies.Count:Inner.Available;
 }}
 void Enqueue(string value){foreach(byte b in Encoding.ASCII.GetBytes(value))replies.Enqueue(b);}
 public int Read(byte[] bytes,int offset,int count){if(replies.Count==0)return Inner.Read(bytes,offset,count);int n=0;while(n<count&&replies.Count>0)bytes[offset+n++]=replies.Dequeue();return n;}
 public void Write(byte[] bytes,int offset,int count){
  string command=Encoding.ASCII.GetString(bytes,offset,count).Trim();
  if(command=="AT+FCLASS=0"||command=="AT+FCLASS=8"){Class=command.EndsWith("=0")?"0":"8";configured=(Class=="0");}
  if(command=="AT+VCID?"){Enqueue(Unsupported?"\r\nERROR\r\n":"\r\n+VCID: "+Mode+"\r\nOK\r\n");return;}
  if(command=="AT+VCID=?"){Enqueue("\r\n"+Capabilities+"\r\nOK\r\n");return;}
  if(command=="AT+VCID=1"||command=="AT+VCID=0"||command=="AT+VCID=2"){
   if(command=="AT+VCID=0"&&RejectRestore){Enqueue("\r\nERROR\r\n");return;}Mode=command.Substring(command.Length-1);Enqueue("\r\nOK\r\n");return;
  }
  Inner.Write(bytes,offset,count);if(command=="AT+VSM=4,8000")configured=true;
 }
 public void SetFlowControl(string value){Inner.SetFlowControl(value);}public void ReleaseDtr(){Inner.ReleaseDtr();}public void Dispose(){Inner.Dispose();}
}
public sealed class CallerIdFakeEndpoint:IVoiceAudioEndpoint,ICallerIdentityEndpoint {
 readonly BridgeLifecycleEndpoint inner=new BridgeLifecycleEndpoint{EndAfterBlocks=15};public string Number;
 public bool Ended{get{return inner.Ended;}}public void SetCallerNumber(string value){Number=value;}
 public void Open(CancellationToken cancellation){inner.Open(cancellation);}public void ReceiveAudio(byte[] bytes){inner.ReceiveAudio(bytes);}
 public byte[] TransmitAudio(int count){return inner.TransmitAudio(count);}public void Dispose(){inner.Dispose();}
}
public static class CallerIdentityChecks {
 static void Check(bool value,string message){if(!value)throw new Exception(message);}
 public static string Run(){
  foreach(string number in new[]{"989121234567","+989121234567","00989121234567"})Check(OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint.DisplayCallerNumber(number)=="09121234567","Domestic caller display mismatch");
  foreach(string number in new[]{"1001","09121234567","+442012345678","98123","980123456789","anonymous"})Check(OfficeAutomation.Telephony.Bridge.LocalSipAudioEndpoint.DisplayCallerNumber(number)==number,"Non-domestic/raw identity rewritten");
  foreach(string value in new[]{"NMBR = 02112345678\r\n","NMBR=+982112345678\r\n","NUMBER: 02112345678\n"}){var parser=new CallerIdDetector();foreach(byte b in Encoding.ASCII.GetBytes(value))parser.Feed(b);Check(parser.Complete&&parser.Number!=null,"Formatted caller number was lost");}
  foreach(string value in new[]{"NMBR=P\r\n","NMBR=O\r\n","NMBR=123;ATZ\r\n","NMBR=123456789012345678901\r\n"}){var parser=new CallerIdDetector();foreach(byte b in Encoding.ASCII.GetBytes(value))parser.Feed(b);Check(parser.Complete&&parser.Number==null,"Invalid/private caller was fabricated as a number");}
  foreach(string value in new[]{"+VCID:(0-2)","+VCID: (0-1)","0,1,2","(1-2)"})Check(CallerIdDetector.SupportsFormatted("\r\n"+value+"\r\nOK\r\n"),"Valid formatted caller capability rejected");
  foreach(string value in new[]{"0","2","(0-0)","(0-9)","unknown"})Check(!CallerIdDetector.SupportsFormatted("\r\n"+value+"\r\nOK\r\n"),"Unsupported formatted caller mode fabricated");
  foreach(string scenario in new[]{"normal","range","delayed","withheld","missing","already_enabled","original_two","unsupported","restore_failure"}){
   var port=new CallerIdFakePort();var endpoint=new CallerIdFakeEndpoint();
   if(scenario=="delayed")port.DelayMilliseconds=3500;if(scenario=="range")port.Capabilities="+VCID:(0-2)";if(scenario=="withheld")port.Report="NMBR=P\r\n";
   if(scenario=="missing")port.Report="";if(scenario=="already_enabled")port.Mode="1";if(scenario=="original_two")port.Mode="2";
   if(scenario=="unsupported"){port.Unsupported=true;port.Report="";}
   if(scenario=="restore_failure")port.RejectRestore=true;
   var session=VoiceSession.ForIncomingCalls(port,"unused",endpoint,new LifecycleDuplexProcessor(port.Inner));session.Start();
   var watch=System.Diagnostics.Stopwatch.StartNew();while(!session.Completed&&watch.ElapsedMilliseconds<12000)Thread.Sleep(5);
   if(!session.Completed){session.Cancel();throw new Exception("Caller-ID fixture timed out");}
   Check(session.Result.Status==(scenario=="restore_failure"?"failed":"bridged")&&session.Result.DuplexStarted,"Caller-ID prevented a valid voice call: "+scenario+"/"+session.Result.ErrorCode);
   Check(session.Result.CallerIdReceptionClass=="8"&&port.Class==(scenario=="restore_failure"?"8":"0"),"Caller reception/restore class changed: "+scenario);
   Check(endpoint.Number==((scenario=="normal"||scenario=="range"||scenario=="delayed"||scenario=="already_enabled"||scenario=="original_two"||scenario=="restore_failure")?"02112345678":null),"Wrong caller identity on endpoint");
   if(scenario=="delayed")Check(session.Result.CallerIdNumberDetected&&session.Result.CallerIdWaitMilliseconds>=3300,"Caller-ID was answered before its between-ring report");if(scenario=="restore_failure")Check(!session.Result.CleanupConfirmed,"Unrestored caller-ID mode was claimed clean");
   else Check(session.Result.CleanupConfirmed&&port.Mode==(scenario=="already_enabled"?"1":scenario=="original_two"?"2":"0"),"Caller-ID setting was not restored");
   if(scenario=="missing")Check(session.Result.CallerIdWaitMilliseconds>=6300&&session.Result.CallerIdWaitMilliseconds<7500,"Missing CID fallback wait changed");
   Check(session.Result.Trace.All(t=>!t.Response.Contains("02112345678")&&!t.Response.Contains("Private network label")),"Caller identity leaked into raw traces");
   if(scenario!="unsupported")Check(session.Result.RingInputHex=="","Private caller bytes leaked into ring diagnostics");
  }
  foreach(string pause in new[]{"cancel","configuration","outgoing"}){
   var port=new CallerIdFakePort{SuppressRing=true};var endpoint=new CallerIdFakeEndpoint();var session=VoiceSession.ForIncomingCalls(port,"unused",endpoint,new LifecycleDuplexProcessor(port.Inner));session.Start();
   var watch=System.Diagnostics.Stopwatch.StartNew();while(session.Progress!="waiting_ring"&&!session.Completed&&watch.ElapsedMilliseconds<3000)Thread.Sleep(5);
   Check(session.Progress=="waiting_ring","Receiver did not reach initialized voice-class waiting");if(pause=="cancel")session.Cancel();else session.RequestIdlePause(pause);
   while(!session.Completed&&watch.ElapsedMilliseconds<5000)Thread.Sleep(5);
   Check(session.Completed&&session.Result.CleanupConfirmed&&port.Mode=="0"&&port.Class=="0"&&!session.Result.Answered,"Idle voice-class pause did not restore settings");
   Check(port.Inner.Commands.Contains("AT+FCLASS=8")&&port.Inner.Commands.Contains("AT+VSM=4,8000"),"Receiver did not retain RC7.3 voice initialization before waiting");
   Check(pause=="cancel"?session.Result.Cancelled:pause=="outgoing"?session.Result.PausedForOutgoing:session.Result.PausedForConfiguration,"Idle pause reason was lost");
  }
  return "PASS: formatted/withheld/invalid caller parsing, capability fallback, actual session propagation, preserved voice streaming, confirmed setting restore and trace privacy; no modem or network.";
 }
}
