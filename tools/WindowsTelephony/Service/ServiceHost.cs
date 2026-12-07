using System;
using System.Diagnostics;
using System.IO;
using System.ServiceProcess;
using System.Threading;

namespace OfficeAutomation.Telephony.Service {
 public sealed class Host : ServiceBase {
  public const string Id="OfficeAutomationTelephony";
  readonly string stateRoot;
  Process worker;
  EventWaitHandle stop;
  volatile bool stopping;
  Host(string root){ServiceName=Id;CanStop=true;CanShutdown=true;AutoLog=false;stateRoot=root;}
  protected override void OnStart(string[] args){
   string root=AppDomain.CurrentDomain.BaseDirectory;
   if(!File.Exists(Path.Combine(root,"Start-TelephonyServiceWorker.ps1")))throw new FileNotFoundException("Service worker is missing");
   string eventName=@"Global\OfficeAutomation.Telephony.Service.Stop."+Guid.NewGuid().ToString("N");
   bool created;stop=new EventWaitHandle(false,EventResetMode.ManualReset,eventName,out created);
   if(!created)throw new IOException("Service event already exists");
   var start=new ProcessStartInfo(Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.Windows),@"System32\WindowsPowerShell\v1.0\powershell.exe"),
    "-NoProfile -NonInteractive -ExecutionPolicy Bypass -File \""+Path.Combine(root,"Start-TelephonyServiceWorker.ps1")+"\" -StateRoot \""+stateRoot+"\" -StopEvent \""+eventName+"\"");
   start.UseShellExecute=false;start.CreateNoWindow=true;start.WindowStyle=ProcessWindowStyle.Hidden;start.WorkingDirectory=root;
   start.EnvironmentVariables["TEMP"]=Path.Combine(stateRoot,"temp");start.EnvironmentVariables["TMP"]=Path.Combine(stateRoot,"temp");
   stopping=false;worker=new Process{StartInfo=start,EnableRaisingEvents=true};
   worker.Exited+=(sender,e)=>{if(!stopping){ExitCode=1;Stop();}};
   if(!worker.Start())throw new IOException("Service worker did not start");
  }
  protected override void OnStop(){
   stopping=true;
   if(stop!=null)stop.Set();
   if(worker!=null&&!worker.HasExited){RequestAdditionalTime(60000);if(!worker.WaitForExit(55000))throw new System.TimeoutException("Receiver cleanup did not complete; worker was not force-killed");}
   if(worker!=null){worker.Dispose();worker=null;}if(stop!=null){stop.Dispose();stop=null;}
  }
  protected override void OnShutdown(){OnStop();}
  public static int Main(string[] args){
   if(args.Length==1&&args[0]=="--verify")return File.Exists(Path.Combine(AppDomain.CurrentDomain.BaseDirectory,"Start-TelephonyServiceWorker.ps1"))?0:1;
   if(args.Length!=2||args[0]!="--service")return 2;
   string expected=Path.GetFullPath(Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.CommonApplicationData),"OfficeAutomation","Telephony","Service"));
   string root=Path.GetFullPath(args[1]).TrimEnd(Path.DirectorySeparatorChar);
   if(!String.Equals(root,expected,StringComparison.OrdinalIgnoreCase))return 2;
   ServiceBase.Run(new Host(root));return 0;
  }
 }
}
