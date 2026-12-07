using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Linq;
using System.Net;
using System.Net.Sockets;
using System.Security.Cryptography;
using System.Text;
using System.Text.RegularExpressions;
using System.Threading;

public sealed class NativeSipSmokeResult {
 public int RegisteredEndpoints;
 public bool InviteAuthenticationRequired;
 public bool InternalCallAnswered;
 public int ReceivedPacketsA,ReceivedPacketsB;
 public bool HangupAcknowledged;
}
public static class NativeSipSmoke {
 sealed class Message {
  public string Raw,First,Body;
  public int Code {get{int value;var p=First.Split(' ');return p.Length>1 && p[0]=="SIP/2.0" && int.TryParse(p[1],out value)?value:0;}}
  public string Header(string name){return Headers(name).FirstOrDefault()??"";}
  public string[] Headers(string name){return Raw.Split(new[]{"\r\n"},StringSplitOptions.None).TakeWhile(l=>l.Length>0).Where(l=>l.StartsWith(name+":",StringComparison.OrdinalIgnoreCase)).Select(l=>l.Substring(name.Length+1).Trim()).ToArray();}
  public static Message Parse(byte[] data){string text=Encoding.UTF8.GetString(data);int end=text.IndexOf("\r\n\r\n",StringComparison.Ordinal);return new Message{Raw=text,First=text.Split(new[]{"\r\n"},StringSplitOptions.None)[0],Body=end<0?"":text.Substring(end+4)};}
 }
 sealed class Phone : IDisposable {
  public readonly UdpClient Signal=new UdpClient(new IPEndPoint(IPAddress.Loopback,0));
  public readonly UdpClient Media=new UdpClient(new IPEndPoint(IPAddress.Loopback,0));
  public readonly string User,Password;
  public readonly IPEndPoint Server;
  public int Port {get{return ((IPEndPoint)Signal.Client.LocalEndPoint).Port;}}
  public int MediaPort {get{return ((IPEndPoint)Media.Client.LocalEndPoint).Port;}}
  public string Address {get{return "sip:"+User+"@127.0.0.1";}}
  public string Contact {get{return "<sip:"+User+"@127.0.0.1:"+Port+">";}}
  public Phone(string user,string password,int serverPort){User=user;Password=password;Server=new IPEndPoint(IPAddress.Loopback,serverPort);Signal.Client.ReceiveTimeout=200;Media.Client.ReceiveTimeout=100;
   // UDP has no reset handshake: avoid treating an earlier port-unreachable as a new media connection failure.
   // Packet-count and SIP/BYE assertions still require an actual two-way call.
   Media.Client.IOControl(unchecked((int)0x9800000C),new byte[4],null);}
  public void Send(string text){byte[] b=Encoding.UTF8.GetBytes(text);Signal.Send(b,b.Length,Server);}
  public Message Wait(Func<Message,bool> predicate){return Wait(predicate,7000);}
  public Message Wait(Func<Message,bool> predicate,int timeout){var clock=Stopwatch.StartNew();while(clock.ElapsedMilliseconds<timeout){try{IPEndPoint source=null;var m=Message.Parse(Signal.Receive(ref source));if(source.Address.Equals(IPAddress.Loopback) && source.Port==Server.Port && predicate(m))return m;}catch(SocketException e){if(e.SocketErrorCode!=SocketError.TimedOut)throw;}}throw new Exception("SIP response timed out");}
  public string Sdp(){return "v=0\r\no="+User+" 1 1 IN IP4 127.0.0.1\r\ns=OfficeLabTest\r\nc=IN IP4 127.0.0.1\r\nt=0 0\r\nm=audio "+MediaPort+" RTP/AVP 0 8 101\r\na=rtpmap:0 PCMU/8000\r\na=rtpmap:8 PCMA/8000\r\na=rtpmap:101 telephone-event/8000\r\na=fmtp:101 0-16\r\na=ptime:20\r\na=sendrecv\r\n";}
  public string Request(string method,string uri,string callId,int sequence,string from,string to,string extra,string body,string branch){return method+" "+uri+" SIP/2.0\r\nVia: SIP/2.0/UDP 127.0.0.1:"+Port+";branch="+branch+";rport\r\nMax-Forwards: 70\r\nFrom: "+from+"\r\nTo: "+to+"\r\nCall-ID: "+callId+"\r\nCSeq: "+sequence+" "+method+"\r\nContact: "+Contact+"\r\n"+extra+(body.Length>0?"Content-Type: application/sdp\r\n":"")+"Content-Length: "+Encoding.UTF8.GetByteCount(body)+"\r\n\r\n"+body;}
  public void Reply(Message request,int code,string phrase,string tag,string body){string to=request.Header("To");if(!to.Contains(";tag="))to+=";tag="+tag;string text="SIP/2.0 "+code+" "+phrase+"\r\n"+string.Join("",request.Headers("Via").Select(v=>"Via: "+v+"\r\n"))+"From: "+request.Header("From")+"\r\nTo: "+to+"\r\nCall-ID: "+request.Header("Call-ID")+"\r\nCSeq: "+request.Header("CSeq")+"\r\nContact: "+Contact+"\r\n"+(body.Length>0?"Content-Type: application/sdp\r\n":"")+"Content-Length: "+Encoding.UTF8.GetByteCount(body)+"\r\n\r\n"+body;Send(text);}
  public void Register(){string id=Guid.NewGuid().ToString("N"),from="<"+Address+">;tag="+id,to="<"+Address+">",uri="sip:127.0.0.1:"+Server.Port;Send(Request("REGISTER",uri,id,1,from,to,"Expires: 120\r\n","",Branch()));var challenge=Wait(m=>m.Code>=200 && m.Header("Call-ID")==id);if(challenge.Code!=401)throw new Exception("REGISTER must require authentication");string auth=Authorization(challenge,User,Password,"REGISTER",uri);Send(Request("REGISTER",uri,id,2,from,to,"Expires: 120\r\n"+auth,"",Branch()));if(Wait(m=>m.Code>=200 && m.Header("Call-ID")==id).Code!=200)throw new Exception("Authenticated REGISTER rejected");}
  public void Dispose(){Signal.Close();Media.Close();}
 }
 static string Branch(){return "z9hG4bK"+Guid.NewGuid().ToString("N");}
 static string Hash(string value){using(var md5=MD5.Create())return string.Concat(md5.ComputeHash(Encoding.UTF8.GetBytes(value)).Select(b=>b.ToString("x2")));}
 static string Parameter(string text,string name){var m=Regex.Match(text,"(?:^|[, ])"+name+"=(?:\"([^\"]*)\"|([^, ]+))",RegexOptions.IgnoreCase);return m.Success?(m.Groups[1].Success?m.Groups[1].Value:m.Groups[2].Value):"";}
 static string Authorization(Message challenge,string user,string password,string method,string uri){string header=challenge.Header("WWW-Authenticate"),kind="Authorization";if(header.Length==0){header=challenge.Header("Proxy-Authenticate");kind="Proxy-Authorization";}string realm=Parameter(header,"realm"),nonce=Parameter(header,"nonce"),qop=Parameter(header,"qop");if(nonce.Length==0)throw new Exception("Missing digest nonce");string cnonce=Guid.NewGuid().ToString("N"),ha1=Hash(user+":"+realm+":"+password),ha2=Hash(method+":"+uri),response=qop.Contains("auth")?Hash(ha1+":"+nonce+":00000001:"+cnonce+":auth:"+ha2):Hash(ha1+":"+nonce+":"+ha2);return kind+": Digest username=\""+user+"\", realm=\""+realm+"\", nonce=\""+nonce+"\", uri=\""+uri+"\", response=\""+response+"\", algorithm=MD5"+(qop.Contains("auth")?", qop=auth, nc=00000001, cnonce=\""+cnonce+"\"":"")+"\r\n";}
 static IPEndPoint MediaTarget(string sdp){if(!Regex.IsMatch(sdp,@"(?m)^c=IN IP4 127\.0\.0\.1\r?$"))throw new Exception("Non-loopback RTP rejected by test");var match=Regex.Match(sdp,@"(?m)^m=audio ([0-9]+) RTP/AVP");if(!match.Success)throw new Exception("No RTP offer");int port=int.Parse(match.Groups[1].Value);if(port<17000||port>17199)throw new Exception("Unexpected RTP port");return new IPEndPoint(IPAddress.Loopback,port);}
 static byte MuLaw(short value){int sample=value,sign=0;if(sample<0){sign=128;sample=-sample;}sample=Math.Min(sample,32635)+132;int exp=7;for(int mask=0x4000;exp>0 && (sample&mask)==0;exp--,mask>>=1){}return (byte)(~(sign|(exp<<4)|((sample>>(exp+3))&15)));}
 static void SendRtp(Phone phone,IPEndPoint target,int frame,int tone){var packet=new byte[172];packet[0]=0x80;packet[1]=0;packet[2]=(byte)(frame>>8);packet[3]=(byte)frame;uint timestamp=(uint)(frame*160);for(int i=0;i<4;i++)packet[4+i]=(byte)(timestamp>>(24-i*8));packet[8]=1;packet[11]=(byte)tone;for(int i=0;i<160;i++)packet[12+i]=MuLaw((short)(3000*Math.Sin(2*Math.PI*tone*(frame*160+i)/8000.0)));phone.Media.Send(packet,packet.Length,target);}
 static int Drain(Phone phone){int count=0;for(int i=0;i<128 && phone.Media.Available>0;i++){IPEndPoint source=null;var packet=phone.Media.Receive(ref source);if(source.Address.Equals(IPAddress.Loopback) && packet.Length>=172 && (packet[0]>>6)==2 && (packet[1]&127)==0)count++;}return count;}
 static string ContactUri(Message message){var match=Regex.Match(message.Header("Contact"),"<([^>]+)>");return match.Success?match.Groups[1].Value:message.Header("Contact").Split(';')[0];}
 public static NativeSipSmokeResult Run(int sipPort,string userA,string passwordA,string userB,string passwordB){
  return Run(sipPort,userA,passwordA,userB,passwordB,userB);
 }
 public static System.Threading.Tasks.Task<string> ReceiveIdentity(int sipPort,string user,string password,string expectedNumber,string expectedName,ManualResetEventSlim ready,ManualResetEventSlim seen){
  return System.Threading.Tasks.Task.Factory.StartNew(()=>{
   using(var phone=new Phone(user,password,sipPort)){
    phone.Register();ready.Set();var incoming=phone.Wait(m=>m.First.StartsWith("INVITE "));
    string from=incoming.Header("From");
    if(!from.Contains("sip:"+expectedNumber+"@"))throw new Exception("Incorrect identity delivered to recipient: "+from);
    if(expectedName!=null){if(expectedName.StartsWith("!",StringComparison.Ordinal)){if(from.Contains(expectedName.Substring(1)))throw new Exception("An expired caller display name was delivered");}else if(!from.Contains(expectedName))throw new Exception("Caller display name was not delivered");}
    string tag=Guid.NewGuid().ToString("N");phone.Reply(incoming,200,"OK",tag,phone.Sdp());phone.Wait(m=>m.First.StartsWith("ACK "));seen.Set();
    var bye=phone.Wait(m=>m.First.StartsWith("BYE "));phone.Reply(bye,200,"OK",tag,"");return "PASS: recipient observed the expected authenticated caller identity";
   }
  });
 }
 public static string RunInternalTransfer(int sipPort,string caller,string callerPassword,string passwordB,string passwordC,bool testExternalCaller){
  using(var a=new Phone(caller,callerPassword,sipPort))using(var b=new Phone("1002",passwordB,sipPort))using(var c=new Phone("1003",passwordC,sipPort)){
   a.Register();b.Register();c.Register();
   string id=Guid.NewGuid().ToString("N"),from="<"+a.Address+">;tag="+id,to="<sip:1002@127.0.0.1>",uri="sip:1002@127.0.0.1:"+sipPort,branch=Branch();
   a.Send(a.Request("INVITE",uri,id,1,from,to,"",a.Sdp(),branch));var challenge=a.Wait(m=>m.Code>=200&&m.Header("Call-ID")==id);
   if(challenge.Code!=401&&challenge.Code!=407)throw new Exception("Transfer source did not authenticate");
   a.Send(a.Request("ACK",uri,id,1,from,challenge.Header("To"),"","",branch));
   a.Send(a.Request("INVITE",uri,id,2,from,to,Authorization(challenge,caller,callerPassword,"INVITE",uri),a.Sdp(),Branch()));
   var incoming=b.Wait(m=>m.First.StartsWith("INVITE "));string tagB=Guid.NewGuid().ToString("N");b.Reply(incoming,200,"OK",tagB,b.Sdp());
   var answer=a.Wait(m=>m.Code>=200&&m.Header("Call-ID")==id);if(answer.Code!=200)throw new Exception("Initial transfer call did not answer");
   string contact=ContactUri(answer);a.Send(a.Request("ACK",contact,id,2,from,answer.Header("To"),"","",Branch()));b.Wait(m=>m.First.StartsWith("ACK "));
   var targetA=MediaTarget(answer.Body);var targetB=MediaTarget(incoming.Body);int frameA=0,frameB=0;
   var watch=Stopwatch.StartNew();while(watch.ElapsedMilliseconds<800){if(watch.ElapsedMilliseconds>=frameA*20){SendRtp(a,targetA,frameA++,440);SendRtp(b,targetB,frameB++,660);}Drain(a);Drain(b);Thread.Sleep(2);}
   if(testExternalCaller){
    SendMailboxDigit(a,targetA,ref frameA,10);SendMailboxDigit(a,targetA,ref frameA,2);Thread.Sleep(400);
    foreach(byte key in new byte[]{1,0,0,3,11}){SendMailboxDigit(a,targetA,ref frameA,key);Thread.Sleep(100);}Thread.Sleep(700);
    while(c.Signal.Available>0){IPEndPoint source=null;var packet=Message.Parse(c.Signal.Receive(ref source));if(packet.First.StartsWith("INVITE "))throw new Exception("External caller activated an internal transfer feature");if(packet.First.StartsWith("OPTIONS "))c.Reply(packet,200,"OK","probe","");}
   }
   // Invalid target must leave the established conversation intact.
   SendMailboxDigit(b,targetB,ref frameB,10);SendMailboxDigit(b,targetB,ref frameB,2);Thread.Sleep(500);
   foreach(byte key in new byte[]{9,9,9,9,11}){SendMailboxDigit(b,targetB,ref frameB,key);Thread.Sleep(100);}Thread.Sleep(700);
   while(c.Signal.Available>0){IPEndPoint source=null;var packet=Message.Parse(c.Signal.Receive(ref source));if(packet.First.StartsWith("INVITE "))throw new Exception("Invalid transfer dialled a target");if(packet.First.StartsWith("OPTIONS "))c.Reply(packet,200,"OK","probe","");}
   SendMailboxDigit(b,targetB,ref frameB,10);SendMailboxDigit(b,targetB,ref frameB,2);Thread.Sleep(500);
   foreach(byte key in new byte[]{1,0,0,3,11}){SendMailboxDigit(b,targetB,ref frameB,key);Thread.Sleep(100);}
   var transferred=c.Wait(m=>m.First.StartsWith("INVITE "),12000);
   string expected=testExternalCaller?"anonymous":"1001";if(!transferred.Header("From").Contains("sip:"+expected+"@"))throw new Exception("Transfer replaced the original caller identity");
   string tagC=Guid.NewGuid().ToString("N");c.Reply(transferred,180,"Ringing",tagC,"");c.Reply(transferred,200,"OK",tagC,c.Sdp());c.Wait(m=>m.First.StartsWith("ACK "));
   var targetC=MediaTarget(transferred.Body);int frameC=0,packetsA=0,packetsC=0;watch.Restart();
   while(watch.ElapsedMilliseconds<1600){if(watch.ElapsedMilliseconds>=frameC*20){SendRtp(a,targetA,frameA++,440);SendRtp(c,targetC,frameC++,880);}packetsA+=Drain(a);packetsC+=Drain(c);if(b.Signal.Available>0){IPEndPoint source=null;var message=Message.Parse(b.Signal.Receive(ref source));if(message.First.StartsWith("BYE ")||message.First.StartsWith("OPTIONS "))b.Reply(message,200,"OK",tagB,"");}Thread.Sleep(2);}
   if(packetsA<5||packetsC<5)throw new Exception("Transferred parties have no two-way RTP");
   a.Send(a.Request("BYE",contact,id,3,from,answer.Header("To"),"","",Branch()));a.Wait(m=>m.Code>=200&&m.Header("Call-ID")==id);
   var bye=c.Wait(m=>m.First.StartsWith("BYE "));c.Reply(bye,200,"OK",tagC,"");
   return "PASS: internal transfer feature, invalid-target refusal, original identity and two-way RTP"+(testExternalCaller?"; external caller feature attempt rejected":"");
  }
 }
 public static NativeSipSmokeResult Run(int sipPort,string userA,string passwordA,string userB,string passwordB,string destination){
  var result=new NativeSipSmokeResult();using(var a=new Phone(userA,passwordA,sipPort))using(var b=new Phone(userB,passwordB,sipPort)){
   a.Register();b.Register();result.RegisteredEndpoints=2;
   string id=Guid.NewGuid().ToString("N"),from="<"+a.Address+">;tag="+id,to="<sip:"+destination+"@127.0.0.1>",uri="sip:"+destination+"@127.0.0.1:"+sipPort,branch=Branch();int sequence=1;
   a.Send(a.Request("INVITE",uri,id,sequence,from,to,"",a.Sdp(),branch));var challenge=a.Wait(m=>m.Code>=200 && m.Header("Call-ID")==id);if(challenge.Code!=401 && challenge.Code!=407)throw new Exception("INVITE must require authentication");result.InviteAuthenticationRequired=true;
   a.Send(a.Request("ACK",uri,id,sequence,from,challenge.Header("To"),"","",branch));sequence++;
   a.Send(a.Request("INVITE",uri,id,sequence,from,to,Authorization(challenge,userA,passwordA,"INVITE",uri),a.Sdp(),Branch()));
   var incoming=b.Wait(m=>m.First.StartsWith("INVITE "));string tag=Guid.NewGuid().ToString("N");b.Reply(incoming,180,"Ringing",tag,"");b.Reply(incoming,200,"OK",tag,b.Sdp());
   var answer=a.Wait(m=>m.Code>=200 && m.Header("Call-ID")==id);if(answer.Code!=200)throw new Exception("Internal call was not answered: "+answer.Code);result.InternalCallAnswered=true;
   string contact=ContactUri(answer);a.Send(a.Request("ACK",contact,id,sequence,from,answer.Header("To"),"","",Branch()));
   var targetA=MediaTarget(answer.Body);var targetB=MediaTarget(incoming.Body);var timer=Stopwatch.StartNew();int frame=0;
   while(timer.ElapsedMilliseconds<1800){if(timer.ElapsedMilliseconds>=frame*20){SendRtp(a,targetA,frame,440);SendRtp(b,targetB,frame,660);frame++;}result.ReceivedPacketsA+=Drain(a);result.ReceivedPacketsB+=Drain(b);Thread.Sleep(2);}
   if(result.ReceivedPacketsA<10 || result.ReceivedPacketsB<10)throw new Exception("Two-way RTP did not pass");
   a.Send(a.Request("BYE",contact,id,sequence+1,from,answer.Header("To"),"","",Branch()));var bye=b.Wait(m=>m.First.StartsWith("BYE "));b.Reply(bye,200,"OK",tag,"");result.HangupAcknowledged=a.Wait(m=>m.Code>=200 && m.Header("Call-ID")==id).Code==200;
   if(!result.HangupAcknowledged)throw new Exception("BYE not acknowledged");return result;
  }
 }
 public static string RunIvr(int sipPort,string userA,string passwordA,string userB,string passwordB){
  using(var a=new Phone(userA,passwordA,sipPort))using(var b=new Phone(userB,passwordB,sipPort)){
   a.Register();b.Register();string id=Guid.NewGuid().ToString("N"),from="<"+a.Address+">;tag="+id,to="<sip:9197@127.0.0.1>",uri="sip:9197@127.0.0.1:"+sipPort,branch=Branch();
   a.Send(a.Request("INVITE",uri,id,1,from,to,"",a.Sdp(),branch));var challenge=a.Wait(m=>m.Code>=200 && m.Header("Call-ID")==id);if(challenge.Code!=401 && challenge.Code!=407)throw new Exception("IVR requires authentication");
   a.Send(a.Request("ACK",uri,id,1,from,challenge.Header("To"),"","",branch));a.Send(a.Request("INVITE",uri,id,2,from,to,Authorization(challenge,userA,passwordA,"INVITE",uri),a.Sdp(),Branch()));
   var answer=a.Wait(m=>m.Code>=200 && m.Header("Call-ID")==id);if(answer.Code!=200)throw new Exception("IVR did not answer");a.Send(a.Request("ACK",ContactUri(answer),id,2,from,answer.Header("To"),"","",Branch()));
   var target=MediaTarget(answer.Body);int received=0;for(int f=0;f<60;f++){SendRtp(a,target,f,440);Thread.Sleep(20);received+=Drain(a);}
   for(int n=0;n<8;n++){
    var p=new byte[16];p[0]=0x80;p[1]=(byte)(n==0?229:101);p[2]=1;p[3]=(byte)n;p[5]=1;p[8]=1;p[11]=42;p[12]=1;p[13]=(byte)(n>=5?138:10);int duration=Math.Min(800,(n+1)*160);p[14]=(byte)(duration>>8);p[15]=(byte)duration;a.Media.Send(p,p.Length,target);Thread.Sleep(20);
   }
   var incoming=b.Wait(m=>m.First.StartsWith("INVITE "));b.Reply(incoming,486,"Busy Here",Guid.NewGuid().ToString("N"),"");
   a.Send(a.Request("BYE",ContactUri(answer),id,3,from,answer.Header("To"),"","",Branch()));
   var ended=a.Wait(m=>(m.Code>=200 || m.First.StartsWith("BYE ")) && m.Header("Call-ID")==id);
   if(ended.First.StartsWith("BYE "))a.Reply(ended,200,"OK",id,"");
   if(received<5)throw new Exception("No IVR greeting RTP received");
   return "PASS: authenticated IVR answered, greeting RTP received ("+received+" packets), RFC2833 key 1 routed to "+userB;
  }
 }
 static int DrainAudible(Phone phone){
  int audible=0;while(phone.Media.Available>0){IPEndPoint source=null;var packet=phone.Media.Receive(ref source);if(!source.Address.Equals(IPAddress.Loopback)||packet.Length<172||(packet[1]&127)!=0)continue;int active=0;for(int i=12;i<172;i++)if(packet[i]!=255&&packet[i]!=127)active++;if(active>=40)audible++;}return audible;
 }
 static int DrainExpectedTone(Phone phone,int frequency){
  int matched=0;
  while(phone.Media.Available>0){IPEndPoint source=null;var packet=phone.Media.Receive(ref source);if(packet.Length!=172||(packet[1]&127)!=0)continue;double real=0,imaginary=0,energy=0;
   for(int i=0;i<160;i++){int b=(~packet[12+i])&255;int value=(((b&15)<<3)+132)<<((b&112)>>4);value=(b&128)!=0?132-value:value-132;double phase=2*Math.PI*frequency*i/8000.0;real+=value*Math.Cos(phase);imaginary+=value*Math.Sin(phase);energy+=(double)value*value;}
   if(energy>160000&&2*(real*real+imaginary*imaginary)/(160*energy)>0.65)matched++;
  }return matched;
 }
 public static string RunNoInput(int sipPort,string passwordA,string passwordB,bool repeat){return RunNoInput(sipPort,passwordA,passwordB,repeat,0);}
 public static string RunNoInput(int sipPort,string passwordA,string passwordB,bool repeat,int expectedWaitingHz){
  return RunNoInput(sipPort,passwordA,passwordB,repeat,expectedWaitingHz,false);
 }
 public static string RunNoInput(int sipPort,string passwordA,string passwordB,bool repeat,int expectedWaitingHz,bool silentEarlyMedia){
  using(var a=new Phone("1001",passwordA,sipPort))using(var b=new Phone("1002",passwordB,sipPort)){
   a.Register();b.Register();string id=Guid.NewGuid().ToString("N"),from="<"+a.Address+">;tag="+id,to="<sip:9197@127.0.0.1>",uri="sip:9197@127.0.0.1:"+sipPort,branch=Branch();
   a.Send(a.Request("INVITE",uri,id,1,from,to,"",a.Sdp(),branch));var challenge=a.Wait(m=>m.Code>=200&&m.Header("Call-ID")==id);
   if(challenge.Code!=401&&challenge.Code!=407)throw new Exception("IVR authentication missing");
   a.Send(a.Request("ACK",uri,id,1,from,challenge.Header("To"),"","",branch));a.Send(a.Request("INVITE",uri,id,2,from,to,Authorization(challenge,"1001",passwordA,"INVITE",uri),a.Sdp(),Branch()));
   var answer=a.Wait(m=>m.Code>=200&&m.Header("Call-ID")==id);if(answer.Code!=200)throw new Exception("IVR did not answer");
   a.Send(a.Request("ACK",ContactUri(answer),id,2,from,answer.Header("To"),"","",Branch()));var target=MediaTarget(answer.Body);
   var watch=Stopwatch.StartNew();int frames=0,packets=0,earlyPackets=0;Message incoming=null;
   while(watch.ElapsedMilliseconds<(repeat?11500:6500)){
    if(watch.ElapsedMilliseconds>=frames*20){SendRtp(a,target,frames++,440);}
    int count=DrainAudible(a);packets+=count;if(watch.ElapsedMilliseconds<4500)earlyPackets+=count;
    if(b.Signal.Available>0){IPEndPoint source=null;var message=Message.Parse(b.Signal.Receive(ref source));if(message.First.StartsWith("INVITE ")){incoming=message;if(repeat)throw new Exception("Silence unexpectedly transferred a repeating menu");break;}if(message.First.StartsWith("OPTIONS "))b.Reply(message,200,"OK",id,"");}
    Thread.Sleep(2);
   }
   if(repeat){
    // The fixture prompt is 200 ms (10 packets), so one repeated prompt is enough evidence here.
    if(packets<earlyPackets+5)throw new Exception("Repeated greeting RTP was not received after multiple silence timeouts");
    for(int n=0;n<8;n++){var p=new byte[16];p[0]=0x80;p[1]=(byte)(n==0?229:101);int sequence=frames+n;p[2]=(byte)(sequence>>8);p[3]=(byte)sequence;uint timestamp=(uint)(frames*160);for(int i=0;i<4;i++)p[4+i]=(byte)(timestamp>>(24-i*8));p[8]=1;p[11]=42;p[12]=1;p[13]=(byte)(n>=5?138:10);int duration=Math.Min(800,(n+1)*160);p[14]=(byte)(duration>>8);p[15]=(byte)duration;a.Media.Send(p,p.Length,target);Thread.Sleep(20);}
    incoming=b.Wait(m=>m.First.StartsWith("INVITE "));
   }
   if(incoming==null)throw new Exception("First silence timeout did not transfer to selected extension");
   string ringingTag=Guid.NewGuid().ToString("N");b.Reply(incoming,silentEarlyMedia?183:180,silentEarlyMedia?"Session Progress":"Ringing",ringingTag,silentEarlyMedia?b.Sdp():"");Drain(a);
   IPEndPoint earlyTarget=silentEarlyMedia?MediaTarget(incoming.Body):null;int earlyFrames=0;
   int audibleSamples=0,matchedTonePackets=0;var ringing=Stopwatch.StartNew();
   while(ringing.ElapsedMilliseconds<1200){
    if(silentEarlyMedia)SendRtp(b,earlyTarget,earlyFrames++,0);
    SendRtp(a,target,frames++,440);
    if(expectedWaitingHz>0)matchedTonePackets+=DrainExpectedTone(a,expectedWaitingHz);
    else while(a.Media.Available>0){IPEndPoint source=null;var packet=a.Media.Receive(ref source);if(packet.Length>=172&&(packet[1]&127)==0){for(int i=12;i<172;i++){if(packet[i]!=255&&packet[i]!=127)audibleSamples++;}}}
    Thread.Sleep(20);
   }
   string waitingError=expectedWaitingHz>0?(matchedTonePackets<8?"Selected waiting WAV was not heard while the extension rang":null):(audibleSamples<400?"Answered caller did not receive audible ringback while extension was ringing":null);
   b.Reply(incoming,486,"Busy Here",Guid.NewGuid().ToString("N"),"");a.Send(a.Request("BYE",ContactUri(answer),id,3,from,answer.Header("To"),"","",Branch()));
   var ended=a.Wait(m=>(m.Code>=200||m.First.StartsWith("BYE "))&&m.Header("Call-ID")==id);if(ended.First.StartsWith("BYE "))a.Reply(ended,200,"OK",id,"");
   if(waitingError!=null)throw new Exception(waitingError);
   if(packets<5)throw new Exception("No greeting media received");return repeat?"PASS: native silence repeats across multiple timeouts, then keypad routes correctly":"PASS: native first silence timeout transfers to selected extension";
  }
 }
 public static NativeSipSmokeResult CallOutgoing(int sipPort,string user,string password,string destination,bool expectDenied){
  var result=new NativeSipSmokeResult();
  using(var a=new Phone(user,password,sipPort)){
   a.Register();result.RegisteredEndpoints=1;
   string id=Guid.NewGuid().ToString("N"),from="<"+a.Address+">;tag="+id,to="<sip:"+destination+"@127.0.0.1>",uri="sip:"+destination+"@127.0.0.1:"+sipPort;
   string branch=Branch();a.Send(a.Request("INVITE",uri,id,1,from,to,"",a.Sdp(),branch));
   var challenge=a.Wait(m=>m.Code>=200&&m.Header("Call-ID")==id);
   if(challenge.Code!=401&&challenge.Code!=407)throw new Exception("Outbound INVITE did not require authentication");
   result.InviteAuthenticationRequired=true;a.Send(a.Request("ACK",uri,id,1,from,challenge.Header("To"),"","",branch));
   branch=Branch();a.Send(a.Request("INVITE",uri,id,2,from,to,Authorization(challenge,user,password,"INVITE",uri),a.Sdp(),branch));
   var answer=a.Wait(m=>m.Code>=200&&m.Header("Call-ID")==id,12000);
   if(expectDenied){a.Send(a.Request("ACK",uri,id,2,from,answer.Header("To"),"","",branch));if(answer.Code<400)throw new Exception("Unauthorized extension reached external route");return result;}
   if(answer.Code!=200)throw new Exception("Outbound internal caller was not bridged: "+answer.Code);
   result.InternalCallAnswered=true;string contact=ContactUri(answer);a.Send(a.Request("ACK",contact,id,2,from,answer.Header("To"),"","",Branch()));
   var target=MediaTarget(answer.Body);var timer=Stopwatch.StartNew();int frame=0;
   while(timer.ElapsedMilliseconds<1800){if(timer.ElapsedMilliseconds>=frame*20){SendRtp(a,target,frame++,440);}result.ReceivedPacketsA+=Drain(a);Thread.Sleep(2);}
   if(result.ReceivedPacketsA<10)throw new Exception("Outbound caller did not receive modem-side audio");
   a.Send(a.Request("BYE",contact,id,3,from,answer.Header("To"),"","",Branch()));
   result.HangupAcknowledged=a.Wait(m=>m.Code>=200&&m.Header("Call-ID")==id).Code==200;
   return result;
  }
 }
 public static string RunMailbox(int sipPort,string user,string password,string destination,bool chooseMessage){
  return RunMailbox(sipPort,user,password,destination,chooseMessage,true);
 }
 public static string RunMailbox(int sipPort,string user,string password,string destination,bool chooseMessage,bool cancelWithoutChoice){return RunMailbox(sipPort,user,password,destination,chooseMessage,cancelWithoutChoice,0);}
 public static string RunMailbox(int sipPort,string user,string password,string destination,bool chooseMessage,bool cancelWithoutChoice,int farewellHz){
  using(var a=new Phone(user,password,sipPort)){
   a.Register();string id=Guid.NewGuid().ToString("N"),from="<"+a.Address+">;tag="+id,to="<sip:"+destination+"@127.0.0.1>",uri="sip:"+destination+"@127.0.0.1:"+sipPort,branch=Branch();
   a.Send(a.Request("INVITE",uri,id,1,from,to,"",a.Sdp(),branch));var challenge=a.Wait(m=>m.Code>=200&&m.Header("Call-ID")==id);
   if(challenge.Code!=401&&challenge.Code!=407)throw new Exception("Mailbox INVITE must authenticate");
   a.Send(a.Request("ACK",uri,id,1,from,challenge.Header("To"),"","",branch));
   a.Send(a.Request("INVITE",uri,id,2,from,to,Authorization(challenge,user,password,"INVITE",uri),a.Sdp(),Branch()));
   var answer=a.Wait(m=>m.Code>=200&&m.Header("Call-ID")==id,12000);if(answer.Code!=200)throw new Exception("Unavailable menu did not answer: "+answer.Code);
   string contact=ContactUri(answer);a.Send(a.Request("ACK",contact,id,2,from,answer.Header("To"),"","",Branch()));
   var target=MediaTarget(answer.Body);var watch=Stopwatch.StartNew();int frame=0,audible=0,farewellPackets=0;bool selected=false,stopped=false;
   while(watch.ElapsedMilliseconds<11000){
    if(chooseMessage&&!selected&&watch.ElapsedMilliseconds>=1000){SendMailboxDigit(a,target,ref frame,1);selected=true;}
    if(chooseMessage&&!stopped&&watch.ElapsedMilliseconds>=5500){SendMailboxDigit(a,target,ref frame,11);stopped=true;}
    while(frame*20<=watch.ElapsedMilliseconds){SendRtp(a,target,frame++,440);}if(stopped&&farewellHz>0)farewellPackets+=DrainExpectedTone(a,farewellHz);else audible+=DrainAudible(a);
    if(a.Signal.Available>0){IPEndPoint source=null;var incoming=Message.Parse(a.Signal.Receive(ref source));if(incoming.First.StartsWith("BYE ")&&incoming.Header("Call-ID")==id){a.Reply(incoming,200,"OK",id,"");if(audible<3)throw new Exception("Mailbox prompts/beep were not audible");if(chooseMessage&&farewellHz>0&&farewellPackets<3)throw new Exception("Selected farewell not heard after recording");return "PASS: explicit native voicemail selection, audible prompts, RTP speech and stop key";}if(incoming.First.StartsWith("OPTIONS "))a.Reply(incoming,200,"OK",id,"");}
    if(!chooseMessage&&cancelWithoutChoice&&watch.ElapsedMilliseconds>2200){a.Send(a.Request("BYE",contact,id,3,from,answer.Header("To"),"","",Branch()));a.Wait(m=>m.Code>=200&&m.Header("Call-ID")==id);return "PASS: caller cancelled before choosing voicemail";}
    Thread.Sleep(2);
   }
   throw new Exception("Mailbox did not finish after stop key");
  }
 }
 static void SendMailboxDigit(Phone phone,IPEndPoint target,ref int frame,byte digit){
  uint timestamp=(uint)(frame*160);
  for(int n=0;n<8;n++){
   var packet=new byte[16];packet[0]=0x80;packet[1]=(byte)(n==0?229:101);packet[2]=(byte)(frame>>8);packet[3]=(byte)frame++;for(int i=0;i<4;i++)packet[4+i]=(byte)(timestamp>>(24-i*8));packet[8]=1;packet[11]=42;packet[12]=digit;packet[13]=(byte)(n>=5?138:10);int duration=Math.Min(800,(n+1)*160);packet[14]=(byte)(duration>>8);packet[15]=(byte)duration;phone.Media.Send(packet,packet.Length,target);Thread.Sleep(20);
  }
 }
 public static bool ReceiveGateway(int sipPort,string user,string password){return ReceiveGateway(sipPort,user,password,7000);}
 public static bool ReceiveGateway(int sipPort,string user,string password,int inviteTimeout){return ReceiveGateway(sipPort,user,password,inviteTimeout,0);}
 public static System.Threading.Tasks.Task<bool> ReceiveGatewayEnding(int sipPort,string user,string password,ManualResetEventSlim ready){return System.Threading.Tasks.Task.Factory.StartNew(()=>ReceiveGateway(sipPort,user,password,7000,0,ready));}
 public static bool ReceiveGateway(int sipPort,string user,string password,int inviteTimeout,int ringingMilliseconds){return ReceiveGateway(sipPort,user,password,inviteTimeout,ringingMilliseconds,null);}
 public static bool ReceiveGateway(int sipPort,string user,string password,int inviteTimeout,int ringingMilliseconds,ManualResetEventSlim ready){
  using(var b=new Phone(user,password,sipPort)){
   b.Register();if(ready!=null)ready.Set();var incoming=b.Wait(m=>m.First.StartsWith("INVITE "),inviteTimeout);string tag=Guid.NewGuid().ToString("N");b.Reply(incoming,180,"Ringing",tag,"");if(ringingMilliseconds>0)Thread.Sleep(ringingMilliseconds);b.Reply(incoming,200,"OK",tag,b.Sdp());
   var ack=b.Wait(m=>m.First.StartsWith("ACK "));var target=MediaTarget(incoming.Body.Length>0?incoming.Body:ack.Body);int received=0,frame=0;var voiceClock=Stopwatch.StartNew();while(frame<75){if(voiceClock.ElapsedMilliseconds>=frame*20){SendRtp(b,target,frame++,220);received+=Drain(b);}else Thread.Sleep(1);}received+=Drain(b);
   string from=incoming.Header("To");if(!from.Contains(";tag="))from+=";tag="+tag;
   b.Send(b.Request("BYE",ContactUri(incoming),incoming.Header("Call-ID"),1,from,incoming.Header("From"),"","",Branch()));
   return received>=10 && b.Wait(m=>m.Code>=200 && m.Header("Call-ID")==incoming.Header("Call-ID")).Code==200;
  }
 }}
