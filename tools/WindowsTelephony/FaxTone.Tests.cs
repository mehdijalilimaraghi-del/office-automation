using System;
using OfficeAutomation.Telephony.Diagnostics;
public sealed class FaxDetectorProbe:IFaxAudioProcessor {
 public volatile bool Enabled;
 public void EnableFaxPassthrough(){Enabled=true;}
 public static byte[] Cng(int frame){
  var bytes=new byte[160];
  for(int i=0;i<160;i++){
   long sample=(long)frame*160+i;
   double value=sample%28000<4000?7000*Math.Sin(2*Math.PI*1100*sample/8000.0):0;
   bytes[i]=VoiceCodec.EncodeMuLaw((short)value);
  }
  return bytes;
 }
}
