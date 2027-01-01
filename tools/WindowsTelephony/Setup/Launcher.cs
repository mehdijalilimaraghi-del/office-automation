using System;
using System.IO;
using System.Text.RegularExpressions;
using System.Windows.Forms;
using System.Diagnostics;
[assembly: System.Reflection.AssemblyTitle("Office Automation Telephony")]
[assembly: System.Reflection.AssemblyProduct("Office Automation Telephony")]
[assembly: System.Reflection.AssemblyVersion("4.0.0.0")]
[assembly: System.Reflection.AssemblyFileVersion("4.0.0.0")]
[assembly: System.Reflection.AssemblyInformationalVersion("4.0.0-rc.8.12")]
namespace OfficeAutomation.Telephony.Desktop {
 internal static class Launcher {
  static string ResolveRuntime() {
   string root=AppDomain.CurrentDomain.BaseDirectory;
   if(File.Exists(Path.Combine(root,"Start-ModemBridge.ps1")))return root;
   string marker=Path.Combine(root,"current-release.txt");
   if(!File.Exists(marker))throw new InvalidDataException("Installed release is missing");
   string id=File.ReadAllText(marker).Trim();
   if(!Regex.IsMatch(id,"\\A[0-9]{14}-[a-f0-9]{8}\\z"))throw new InvalidDataException("Invalid installed release");
   return Path.Combine(root,"Releases",id);
  }
  [STAThread] static int Main(string[] args) {
   if(args.Length==1&&args[0]=="--uninstall"){
    try{if(MessageBox.Show("برنامه تلفن سازمانی حذف شود؟ تنظیمات، رمزها، سوابق و پیام‌ها حفظ می‌شوند.","حذف تلفن سازمانی",MessageBoxButtons.YesNo,MessageBoxIcon.Question)!=DialogResult.Yes)return 0;string helper=Path.Combine(Path.GetTempPath(),"OfficeTelephonyUninstall-"+Guid.NewGuid().ToString("N")+".exe");File.Copy(System.Reflection.Assembly.GetExecutingAssembly().Location,helper);Process.Start(new ProcessStartInfo(helper,"--uninstall-worker "+Process.GetCurrentProcess().Id+" "+OfficeAutomation.Telephony.WindowsInstall.UserSid){UseShellExecute=true,Verb=OfficeAutomation.Telephony.WindowsInstall.IsAdministrator?"open":"runas"});return 0;}catch(Exception error){MessageBox.Show(error.Message,"حذف برنامه");return 1;}
   }
   if(args.Length==3&&args[0]=="--uninstall-worker"){
    try{OfficeAutomation.Telephony.WindowsInstall.CheckIdentity(args[2]);int pid;if(!int.TryParse(args[1],out pid)||pid<=0)return 2;try{using(var parent=Process.GetProcessById(pid)){if(!parent.WaitForExit(10000))throw new IOException("Uninstaller is still running");}}catch(ArgumentException){}OfficeAutomation.Telephony.WindowsInstall.Uninstall(OfficeAutomation.Telephony.WindowsInstall.DefaultRoot);MessageBox.Show("برنامه حذف شد. تنظیمات و سوابق شما حفظ شده‌اند.","تلفن سازمانی");return 0;}catch(Exception error){MessageBox.Show(error.Message,"حذف برنامه کامل نشد");return 1;}
   }
   try {
    string root=ResolveRuntime();
    foreach(string file in new[]{"Start-ModemBridge.ps1","OfficeAutomation.Telephony.Service.exe","TelephonyOperations.psm1","TelephonyMaintenance.psm1","TelephonyInstallerMaintenance.psm1","TelephonyCleanPauseRecovery.psm1","TelephonyPresence.psm1","TelephonyServiceData.psm1","TelephonyServiceNetwork.psm1","TelephonyServiceRuntime.psm1","TelephonyServiceConsole.psm1","Start-TelephonyServiceWorker.ps1","Install-TelephonyService.ps1","TelephonyDesktop.psm1","TelephonyConnection.psm1","TelephonyConfiguration.psm1","Invoke-TelephonyOperation.ps1","PbxLab.psm1","Normalize-Prompt.cs","freeswitch.template.xml","timezones.conf.xml","VoiceDiagnostics.cs","LocalSipAudioEndpoint.cs","OutboundPbxControl.cs","GreetingPrompt.cs","ModemGreetingBridge.cs","ModemLineEcho.cs","TelephonyLineRuntime.psm1","TelephonyLocalSettings.psm1","TelephonyHistory.psm1","TelephonyFax.psm1","TelephonyFaxDispatch.psm1","FaxDocument.cs","FaxPreparation.psm1","DesktopFont.cs","Fonts/Vazirmatn-Regular.ttf","USER-GUIDE.fa.html","Engine/FreeSwitchConsole.exe","Dsp/libspeexdsp-1.dll"})
     if(!File.Exists(Path.Combine(root,file)))throw new FileNotFoundException("Application file is missing: "+file);
    if(args.Length==1&&args[0]=="--verify-runtime")return 0;
    bool startup=args.Length==1&&args[0]=="--startup";if(args.Length!=0&&!startup)return 2;
    string powershell=Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.Windows),"System32","WindowsPowerShell","v1.0","powershell.exe");
    var start=new ProcessStartInfo(powershell,"-NoProfile -ExecutionPolicy Bypass -STA -WindowStyle Hidden -File \""+Path.Combine(root,"Start-ModemBridge.ps1")+"\" -DesktopMode -EngineDirectory \""+Path.Combine(root,"Engine")+"\"");
    start.UseShellExecute=false;start.CreateNoWindow=true;start.WindowStyle=ProcessWindowStyle.Hidden;start.WorkingDirectory=root;
    if(startup)start.Arguments+=" -Startup";Process.Start(start);return 0;
   }catch(Exception error){
    if(args.Length==0)MessageBox.Show("شروع برنامه ممکن نشد. نصب برنامه را بررسی کنید.\n\n"+error.Message,"تلفن سازمانی",MessageBoxButtons.OK,MessageBoxIcon.Error);
    return 1;
   }
  }
 }
}
