using System.Threading.Tasks;
public static class NativeOutgoingCall {
 public static Task<NativeSipSmokeResult> Start(int port,string user,string secret,string destination,bool deny){
  return Task.Factory.StartNew(()=>NativeSipSmoke.CallOutgoing(port,user,secret,destination,deny));
 }
}
