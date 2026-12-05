using System;
using System.IO;
using System.Text;
using System.Diagnostics;
namespace OfficeAutomation.Telephony.Setup {
 internal static class SetupTrace {
  internal static string Phase="starting",Target="",LogPath="";static bool captured;
  internal static void Begin(string destination){
   captured=false;Phase="starting";Target=destination;LogPath="";
   try{string folder=Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),"OfficeAutomation","Telephony","InstallDiagnostics");Directory.CreateDirectory(folder);LogPath=Path.Combine(folder,"setup-"+DateTime.UtcNow.ToString("yyyyMMdd-HHmmss")+"-"+Guid.NewGuid().ToString("N")+".log");Write("START version="+FileVersionInfo.GetVersionInfo(System.Reflection.Assembly.GetExecutingAssembly().Location).ProductVersion+" pid="+Process.GetCurrentProcess().Id+" administrator="+OfficeAutomation.Telephony.WindowsInstall.IsAdministrator+" sid="+OfficeAutomation.Telephony.WindowsInstall.UserSid+" destination="+destination);}catch{LogPath="";}
  }
  internal static void Mark(string phase,string target){Phase=phase;Target=target;Write("PHASE "+phase+" target="+target);}
  internal static void Write(string value){try{if(LogPath.Length>0)File.AppendAllText(LogPath,DateTime.UtcNow.ToString("o")+" "+value+Environment.NewLine,new UTF8Encoding(false));}catch{}}
  internal static void Failure(Exception error){if(captured)return;captured=true;Write("FAIL phase="+Phase+" target="+Target+Environment.NewLine+error);}
  internal static void CleanupWarning(Exception error){Write("CLEANUP WARNING "+error);}
  internal static string ErrorMessage(Exception error){return error.Message+(File.Exists(LogPath)?Environment.NewLine+Environment.NewLine+"گزارش نصب: "+LogPath:"");}
 }
 internal sealed class WorkerReportedException: IOException {internal WorkerReportedException():base("نصب کامل نشد؛ جزئیات در پنجرهٔ نصب و گزارش آن ثبت شد."){} }
}