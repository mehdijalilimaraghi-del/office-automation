using System;
using System.IO;
using System.Collections.Generic;
using System.Diagnostics;
using System.Security.Cryptography;
using System.Text;
using Microsoft.Win32;
namespace OfficeAutomation.Telephony {
 public static class WindowsInstall {
    public static string UserProgramsRoot {get{return Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),"Programs","OfficeAutomation","Telephony");}}
  public static string RegisteredRoot {get{using(var key=Registry.CurrentUser.OpenSubKey(@"Software\Microsoft\Windows\CurrentVersion\Uninstall\OfficeAutomation.Telephony"))return key==null?null:key.GetValue("InstallLocation") as string;}}
  public static string DefaultRoot {get{string prior=RegisteredRoot;return !String.IsNullOrEmpty(prior)&&!String.Equals(Full(prior),Full(UserProgramsRoot),StringComparison.OrdinalIgnoreCase)?prior:Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.ProgramFiles),"OfficeAutomation","Telephony");}}
  public static bool IsAdministrator {get{return new System.Security.Principal.WindowsPrincipal(System.Security.Principal.WindowsIdentity.GetCurrent()).IsInRole(System.Security.Principal.WindowsBuiltInRole.Administrator);}}
  public static string UserSid {get{return System.Security.Principal.WindowsIdentity.GetCurrent().User.Value;}}
  public static void CheckIdentity(string sid){if(sid!=UserSid)throw new IOException("Use the same Windows account to preserve telephony credentials and pairing. Do not enter another administrator account.");}
  public static string LegacyRoot {get{return Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),"OfficeAutomation","Telephony","Desktop");}}
  static string Full(string path){return Path.GetFullPath(path).TrimEnd(Path.DirectorySeparatorChar);}
  public static bool IsTest(string root){return (Full(root)+"\\").StartsWith(Full(Path.GetTempPath())+"\\",StringComparison.OrdinalIgnoreCase)&&Path.GetFileName(Full(root)).StartsWith("office-setup-test-",StringComparison.Ordinal);}
    public static void CheckRoot(string root){
   if(String.IsNullOrWhiteSpace(root)||!Path.IsPathRooted(root)||root.StartsWith(@"\\",StringComparison.Ordinal)||root.IndexOf('"')>=0)throw new IOException("Choose a local installation folder");root=Full(root);CheckParents(root);if(IsTest(root))return;
   if(root==Full(Path.GetPathRoot(root)))throw new IOException("Do not select a drive root");
   foreach(string reserved in new[]{Environment.GetFolderPath(Environment.SpecialFolder.Windows),Environment.GetFolderPath(Environment.SpecialFolder.UserProfile),Environment.GetFolderPath(Environment.SpecialFolder.ProgramFiles),Environment.GetFolderPath(Environment.SpecialFolder.ProgramFilesX86),Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),"OfficeAutomation","Telephony")}){
    if(String.IsNullOrEmpty(reserved))continue;string full=Full(reserved);if(String.Equals(root,full,StringComparison.OrdinalIgnoreCase)||full.StartsWith(root+"\\",StringComparison.OrdinalIgnoreCase))throw new IOException("Choose a dedicated application folder");
   }
   string data=Full(Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),"OfficeAutomation","Telephony")),windows=Full(Environment.GetFolderPath(Environment.SpecialFolder.Windows));if(root.StartsWith(data+"\\",StringComparison.OrdinalIgnoreCase)||root.StartsWith(windows+"\\",StringComparison.OrdinalIgnoreCase))throw new IOException("Do not install into Windows or private telephony data");
   if(Directory.Exists(root)&&Directory.GetFileSystemEntries(root).Length>0){string exe=Path.Combine(root,"OfficeAutomation.Telephony.exe");if(!File.Exists(Path.Combine(root,"SHA256SUMS"))||!File.Exists(exe)||FileVersionInfo.GetVersionInfo(exe).ProductName!="Office Automation Telephony")throw new IOException("Selected folder contains unrelated files. Choose a new application folder.");}
  }
  public static void CheckParents(string path){for(string p=Full(path);!String.IsNullOrEmpty(p);p=Path.GetDirectoryName(p))if((Directory.Exists(p)||File.Exists(p))&&(File.GetAttributes(p)&FileAttributes.ReparsePoint)!=0)throw new IOException("Redirected installation path");}
  public static void DeleteTree(string path,string expected){path=Full(path);if(!String.Equals(path,Full(expected),StringComparison.OrdinalIgnoreCase)||path==Path.GetPathRoot(path))throw new IOException("Unsafe cleanup path");CheckParents(path);if(!Directory.Exists(path))return;var pending=new Stack<string>();pending.Push(path);while(pending.Count>0){string current=pending.Pop();foreach(string entry in Directory.GetFileSystemEntries(current)){if((File.GetAttributes(entry)&FileAttributes.ReparsePoint)!=0)throw new IOException("Redirected cleanup entry");if(Directory.Exists(entry))pending.Push(entry);}}Directory.Delete(path,true);}
  public static IEnumerable<string> Files(string root){CheckParents(root);var pending=new Stack<string>();pending.Push(root);while(pending.Count>0){string current=pending.Pop();foreach(string entry in Directory.GetFileSystemEntries(current)){if((File.GetAttributes(entry)&FileAttributes.ReparsePoint)!=0)throw new IOException("Redirected installation entry");if(Directory.Exists(entry))pending.Push(entry);else yield return entry;}}}
  public static void EnsureStopped(){System.Threading.Mutex mutex;if(System.Threading.Mutex.TryOpenExisting(@"Local\OfficeAutomation.Telephony.Desktop",out mutex)){mutex.Dispose();throw new IOException("ابتدا تماس‌ها را پایان دهید و پنجرهٔ برنامه تلفن را ببندید؛ سپس نصب را دوباره اجرا کنید.");}}
  public static void ServiceAction(string root,string action){ServiceAction(root,action,root);}
  public static void ServiceAction(string root,string action,string scriptRoot){
   if(IsTest(root))return;
   if(action!="Install"&&action!="StopForUpdate"&&action!="Resume"&&action!="Remove")throw new ArgumentException("Invalid service action");
   string script=Path.Combine(scriptRoot,"Install-TelephonyService.ps1");
   if(!File.Exists(script)){if(action=="Install")throw new FileNotFoundException("Service installer missing");return;}
   string shell=Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.Windows),@"System32\WindowsPowerShell\v1.0\powershell.exe");
   var start=new ProcessStartInfo(shell,"-NoProfile -NonInteractive -ExecutionPolicy Bypass -File \""+script+"\" -Action "+action+" -AppRoot \""+Full(root)+"\"");
   start.UseShellExecute=false;start.CreateNoWindow=true;start.WindowStyle=ProcessWindowStyle.Hidden;start.RedirectStandardOutput=true;start.RedirectStandardError=true;
   using(var process=Process.Start(start)){string output=process.StandardOutput.ReadToEnd(),error=process.StandardError.ReadToEnd();process.WaitForExit();if(process.ExitCode!=0)throw new IOException("Windows service operation failed: "+action+"\n"+error+"\n"+output);}
  }
  public static void EnsureRuntimeStopped(string root){
   EnsureStopped();foreach(var process in Process.GetProcessesByName("FreeSwitchConsole")){try{string binary=process.MainModule.FileName;if((Full(binary)+"\\").StartsWith(Full(root)+"\\",StringComparison.OrdinalIgnoreCase)||(Full(binary)+"\\").StartsWith(Full(LegacyRoot)+"\\",StringComparison.OrdinalIgnoreCase)||(Full(binary)+"\\").StartsWith(Full(UserProgramsRoot)+"\\",StringComparison.OrdinalIgnoreCase))throw new IOException("موتور تلفن هنوز آزاد نشده است. تماس‌ها را پایان دهید و پس از آماده‌شدن خط، نصب را دوباره اجرا کنید.");}catch(System.ComponentModel.Win32Exception){}catch(InvalidOperationException){}finally{process.Dispose();}}
  }
  public static string Key(string root){if(!IsTest(root))return @"Software\Microsoft\Windows\CurrentVersion\Uninstall\OfficeAutomation.Telephony";using(var hash=SHA256.Create())return @"Software\OfficeAutomation\Telephony\InstallerTests\"+BitConverter.ToString(hash.ComputeHash(Encoding.UTF8.GetBytes(Full(root).ToLowerInvariant()))).Replace("-","");}
  static string RunKey(string root){return IsTest(root)?Key(root)+@"\Run":@"Software\Microsoft\Windows\CurrentVersion\Run";}
  public static string Maintenance(string root){return IsTest(root)?Full(root)+".maintenance":Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),"OfficeAutomation","Telephony","Maintenance");}
  public static void Register(string root){
   CheckRoot(root);string exe=Path.Combine(root,"OfficeAutomation.Telephony.exe"),maintenance=Maintenance(root);CheckParents(maintenance);Directory.CreateDirectory(maintenance);File.Copy(exe,Path.Combine(maintenance,"Uninstall.exe"),true);
   using(var key=Registry.CurrentUser.CreateSubKey(Key(root))){key.SetValue("DisplayName","تلفن سازمانی — Office Automation");key.SetValue("DisplayVersion",FileVersionInfo.GetVersionInfo(exe).ProductVersion);key.SetValue("Publisher","Office Automation");key.SetValue("InstallLocation",Full(root));key.SetValue("DisplayIcon",exe+",0");key.SetValue("UninstallString","\""+Path.Combine(maintenance,"Uninstall.exe")+"\" --uninstall");key.SetValue("NoModify",1,RegistryValueKind.DWord);key.SetValue("NoRepair",1,RegistryValueKind.DWord);}
   using(var run=Registry.CurrentUser.CreateSubKey(RunKey(root)))run.SetValue("OfficeAutomation.Telephony","\""+exe+"\" --startup");
  }
  public static void RemoveRegistration(string root){using(var run=Registry.CurrentUser.OpenSubKey(RunKey(root),true)){if(run!=null)run.DeleteValue("OfficeAutomation.Telephony",false);}Registry.CurrentUser.DeleteSubKeyTree(Key(root),false);}
  public static void Uninstall(string root){CheckRoot(root);if(!IsTest(root)&&!String.Equals(Full(root),Full(RegisteredRoot??DefaultRoot),StringComparison.OrdinalIgnoreCase))throw new IOException("Unregistered uninstall path");ServiceAction(root,"Remove");EnsureRuntimeStopped(root);DeleteTree(root,root);RemoveRegistration(root);DeleteTree(Maintenance(root),Maintenance(root));if(!IsTest(root)){string menu=Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.StartMenu),"Programs","Office Automation");foreach(string link in new[]{Path.Combine(menu,"تلفن سازمانی.lnk"),Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.DesktopDirectory),"تلفن سازمانی - Office Automation.lnk")}){if(File.Exists(link))File.Delete(link);}if(Directory.Exists(menu)&&Directory.GetFileSystemEntries(menu).Length==0)Directory.Delete(menu);}}
    public static void CleanUserPrograms(string installed){string root=UserProgramsRoot;if(String.Equals(Full(root),Full(installed),StringComparison.OrdinalIgnoreCase)||!Directory.Exists(root))return;CheckRoot(root);var owned=new HashSet<string>(StringComparer.OrdinalIgnoreCase);foreach(string line in File.ReadAllLines(Path.Combine(root,"SHA256SUMS"))){if(line.Length>66)owned.Add(line.Substring(66).Replace('/',Path.DirectorySeparatorChar));}owned.Add("SHA256SUMS");foreach(string file in Files(root))if(!owned.Contains(file.Substring(root.Length+1)))return;DeleteTree(root,root);}
  public static void CleanLegacy(){CleanLegacy(LegacyRoot);}
  public static void CleanLegacy(string root){if(!String.Equals(Full(root),Full(LegacyRoot),StringComparison.OrdinalIgnoreCase)&&!IsTest(root))throw new IOException("Unexpected legacy installation");
   if(!Directory.Exists(root))return;CheckParents(root);string marker=Path.Combine(root,"current-release.txt");if(!File.Exists(marker))return;string id=File.ReadAllText(marker).Trim();if(!System.Text.RegularExpressions.Regex.IsMatch(id,@"\A[0-9]{14}-[a-f0-9]{8}\z"))return;
   foreach(string entry in Directory.GetFileSystemEntries(root)){string name=Path.GetFileName(entry);if(name!="Releases"&&name!="current-release.txt"&&name!="current-release.txt.previous"&&name!="Start-OfficeTelephony.cmd"&&name!="Start-OfficeTelephony.cmd.previous"&&name!="OfficeAutomation.Telephony.exe"&&name!="modem-bridge-error.txt")return;}
   string error=Path.Combine(root,"modem-bridge-error.txt");if(File.Exists(error)){string logs=Path.Combine(Path.GetDirectoryName(root),"InstallLogs");Directory.CreateDirectory(logs);File.Copy(error,Path.Combine(logs,"legacy-error-"+Guid.NewGuid().ToString("N")+".txt"));}DeleteTree(root,root);
  }
 }
}