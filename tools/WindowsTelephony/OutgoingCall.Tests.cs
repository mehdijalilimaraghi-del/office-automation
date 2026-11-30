using System;
using System.Collections.Generic;
using System.IO;
using System.Linq;
using System.Text;
using System.Threading;
using System.Threading.Tasks;
using OfficeAutomation.Telephony.Diagnostics;
public sealed class OutgoingFakePort:IVoicePort,IVoiceFlowControlPort {
 public readonly DiagnosticFakePort Inner=new DiagnosticFakePort{NoRing=true};
 readonly Queue<byte> replies=new Queue<byte>();public bool Busy;public string DialFailure;public Action OnDial;
 public void Open(){Inner.Open();}public int Available{get{return replies.Count>0?replies.Count:Inner.Available;}}
 public int Read(byte[] bytes,int offset,int length){if(replies.Count==0)return Inner.Read(bytes,offset,length);int n=0;while(n<length&&replies.Count>0)bytes[offset+n++]=replies.Dequeue();return n;}
 public void Write(byte[] bytes,int offset,int count){
  string command=Encoding.ASCII.GetString(bytes,offset,count);
  if(command.StartsWith("ATDT",StringComparison.Ordinal)){
   if(OnDial!=null)OnDial();
   if(Busy||DialFailure!=null){foreach(byte b in Encoding.ASCII.GetBytes(command+"\r\n"+(DialFailure??"BUSY")+"\r\n"))replies.Enqueue(b);return;}
  }
  Inner.Write(bytes,offset,count);
 }
 public void SetFlowControl(string setting){Inner.SetFlowControl(setting);}
 public void ReleaseDtr(){Inner.ReleaseDtr();}public void Dispose(){Inner.Dispose();}
}
public sealed class OutgoingFaxProcessor:IVoiceDuplexProcessor,IFaxAudioProcessor {
 readonly LifecycleDuplexProcessor inner;public bool Passthrough;
 public OutgoingFaxProcessor(DiagnosticFakePort port){inner=new LifecycleDuplexProcessor(port);}
 public void EnableFaxPassthrough(){Passthrough=true;}
 public void StartDuplex(){if(!Passthrough)throw new Exception("Fax DSP was not bypassed before duplex");inner.StartDuplex();}
 public void ObserveTransmit(byte[] samples){inner.ObserveTransmit(samples);}
 public byte[] ProcessReceive(byte[] samples){return inner.ProcessReceive(samples);}
 public void Dispose(){inner.Dispose();}
}
public static class OutgoingCallChecks {
 static void Check(bool value,string message){if(!value)throw new Exception(message);}
 static void Finish(VoiceSession session){var watch=System.Diagnostics.Stopwatch.StartNew();while(!session.Completed&&watch.ElapsedMilliseconds<12000)Thread.Sleep(5);if(!session.Completed){session.Cancel();throw new Exception("Outgoing fixture timeout");}}
 static TelephonyLineArbiter Granted(Guid id){var line=new TelephonyLineArbiter();Check(line.Reserve(id,TelephonyLinePurpose.OutgoingVoice)==TelephonyReservationResult.Granted,"Idle line not granted");return line;}
 public static string Run(){
  foreach(bool stale in new[]{false,true}){
   var line=new TelephonyLineArbiter();var id=Guid.NewGuid();
   Check(line.Reserve(id,TelephonyLinePurpose.FaxSend)==TelephonyReservationResult.Granted,"Fax lease unavailable");
   var port=new OutgoingFakePort();var processor=new OutgoingFaxProcessor(port.Inner);
   var endpoint=new BridgeLifecycleEndpoint{EndAfterBlocks=15};
   bool wrongPurpose=false;try{VoiceSession.ForOutgoingCall(port,"unused",endpoint,processor,"01234567890",line,id);}catch(InvalidOperationException){wrongPurpose=true;}
   Check(wrongPurpose,"Voice consumed a fax lease");
   var fax=VoiceSession.ForOutgoingFax(port,"unused",endpoint,processor,"01234567890",line,id);
   Check(processor.Passthrough,"Fax factory did not select transparent media");
   if(stale)line.Complete(id,true);
   fax.Start();Finish(fax);
   Check(stale?!port.Inner.Commands.Any():fax.Result.DuplexStarted,"Fax lease was not checked before touching the modem");
   Check(line.State==TelephonyLineState.Idle,"Fax session did not release its lease");
  }
  for(int trial=0;trial<200;trial++){
   var line=new TelephonyLineArbiter();Guid receiver=Guid.NewGuid(),request=Guid.NewGuid();
   Check(line.BeginListening(receiver),"Listen transition failed");
   Parallel.Invoke(()=>line.Reserve(request,TelephonyLinePurpose.OutgoingVoice),()=>line.IncomingRing(receiver));
   Check(line.State==TelephonyLineState.IncomingCall&&!line.Owns(request,TelephonyLinePurpose.OutgoingVoice),"Incoming ring lost race against outgoing request");
   Check(line.ReceiverReleased(receiver,true,true)&&line.State==TelephonyLineState.Idle,"Incoming release failed");
  }
  {
   var line=new TelephonyLineArbiter();Guid receiver=Guid.NewGuid(),request=Guid.NewGuid();line.BeginListening(receiver);
   Check(line.Reserve(request,TelephonyLinePurpose.FaxSend)==TelephonyReservationResult.PauseReceiver,"Fax must wait for idle receiver release");
   Check(!line.Owns(request,TelephonyLinePurpose.FaxSend),"Fax owned a listening port");
   Check(!line.ReceiverReleased(Guid.NewGuid(),true,true),"Stale receiver released current line");
   Check(line.CancelReservation(request)&&line.State==TelephonyLineState.Listening,"Cancelled reservation did not restore listening");
   Check(line.Reserve(Guid.NewGuid(),TelephonyLinePurpose.OutgoingVoice)==TelephonyReservationResult.PauseReceiver,"New reservation after cancellation failed");
   Check(!line.ReceiverReleased(receiver,false,true)&&line.State==TelephonyLineState.Faulted,"Unconfirmed cleanup must fault the line");
   Check(line.Reserve(Guid.NewGuid(),TelephonyLinePurpose.FaxReceive)==TelephonyReservationResult.Busy,"Faulted line was reused");
  }
  foreach(string invalid in new[]{"12","123;ATZ","123\rATH","123,456","*123","۱۲۳۴","123456789012345678901"}){
   var id=Guid.NewGuid();var line=Granted(id);bool rejected=false;
   try{VoiceSession.ForOutgoingCall(new OutgoingFakePort(),"unused",new BridgeLifecycleEndpoint(),new LifecycleDuplexProcessor(new DiagnosticFakePort()),invalid,line,id);}catch(ArgumentException){rejected=true;}
   Check(rejected,"Unsafe dial string accepted");line.Complete(id,true);
  }
  foreach(string scenario in new[]{"normal","busy","no_dialtone","no_answer","incoming","pbx_failure","cleanup_failure","cancel_dial","stale_lease"}){
   Guid id=Guid.NewGuid();var line=Granted(id);var port=new OutgoingFakePort();var endpoint=new BridgeLifecycleEndpoint{EndAfterBlocks=15};var processor=new LifecycleDuplexProcessor(port.Inner);
   if(scenario=="busy")port.Busy=true;if(scenario=="no_dialtone")port.DialFailure="NO DIALTONE";if(scenario=="no_answer")port.DialFailure="NO ANSWER";if(scenario=="incoming")port.Inner.NoRing=false;
   if(scenario=="pbx_failure")endpoint.FailOpen=true;if(scenario=="cleanup_failure")port.Inner.RejectHangup=true;
   string folder=Path.Combine(Path.GetTempPath(),"office-outgoing-no-recording-"+Guid.NewGuid().ToString("N"));
   var session=VoiceSession.ForOutgoingCall(port,folder,endpoint,processor,"01234567890",line,id);
   if(scenario=="cancel_dial")port.OnDial=session.Cancel;
   if(scenario=="stale_lease")line.Complete(id,true);
   session.Start();Finish(session);var result=session.Result;
   Check(!Directory.Exists(folder)&&string.IsNullOrEmpty(session.RecordingPath),"Outgoing call recorded audio without permission");
   Check(result.Direction=="outgoing"&&!result.Answered,"Dial acknowledgement was incorrectly treated as remote human answer");
   if(scenario=="normal"){
    Check(result.Status=="bridged"&&result.DialAccepted&&result.DuplexStarted&&processor.Started,"Outgoing voice did not enter duplex");
    Check(port.Inner.Commands.IndexOf("ATDT01234567890;")<port.Inner.Commands.IndexOf("AT+VTR"),"Audio began before dialing");
   }
   if(scenario=="busy"||scenario=="no_dialtone"||scenario=="no_answer")Check(!result.DialAccepted&&result.FailureStage=="dial_outgoing_call"&&result.ErrorCode=="outgoing_"+scenario,"Dial result did not preserve its failure cause");
   if(scenario=="incoming")Check(result.RingDetected&&!port.Inner.Commands.Any(c=>c.StartsWith("ATDT")),"Incoming ring did not preempt dialing");
   if(scenario=="pbx_failure")Check(!port.Inner.Commands.Any(c=>c.StartsWith("ATDT")),"PBX failure still dialed outside number");
   if(scenario=="cancel_dial")Check(result.Cancelled&&!result.DuplexStarted&&result.CleanupConfirmed,"Dial cancellation did not safely release line");
   if(scenario=="stale_lease")Check(!port.Inner.Commands.Any(),"Revoked lease touched the modem");
   if(scenario=="cleanup_failure")Check(line.State==TelephonyLineState.Faulted,"Failed hangup reused line");else Check(line.State==TelephonyLineState.Idle,"Clean call did not release line");
   Check(result.Trace.All(t=>!t.Command.Contains("01234567890")&&!t.Response.Contains("01234567890")&&!t.Error.Contains("01234567890")),"Destination leaked into diagnostic traces");
  }
  return "PASS: incoming/outgoing races, single-line ownership, fax contention, stale/cancelled leases, dial validation, normal/busy/PBX failure/incoming-preemption/cancel/cleanup states, no implicit recording and redacted traces; no real modem or external call.";
 }
}
