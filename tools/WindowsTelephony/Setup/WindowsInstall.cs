using System;
using System.IO;
using System.Collections.Generic;
using System.Diagnostics;
using System.Security.Cryptography;
using System.Text;
using Microsoft.Win32;
namespace OfficeAutomation.Telephony {
 public static class WindowsInstall {
  public static string DefaultRoot {get{return Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),"Programs","OfficeAutomation","Telephony");}}
  public static string LegacyRoot {get{return Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),"OfficeAutomation","Telephony","Desktop");}}
  static string Full(string path){return Path.GetFullPath(path).TrimEnd(Path.DirectorySeparatorChar);}
  public static bool IsTest(string root){return (Full(root)+"\\").StartsWith(Full(Path.GetTempPath())+"\\",StringComparison.OrdinalIgnoreCase)&&Path.GetFileName(Full(root)).StartsWith("office-setup-test-",StringComparison.Ordinal);}
  public static void CheckRoot(string root){root=Full(root);if(!String.Equals(root,Full(DefaultRoot),StringComparison.OrdinalIgnoreCase)&&!IsTest(root))throw new IOException("Unexpected installation path");CheckParents(root);}
  public static void CheckParents(string path){for(string p=Full(path);!String.IsNullOrEmpty(p);p=Path.GetDirectoryName(p))if((Directory.Exists(p)||File.Exists(p))&&(File.GetAttributes(p)&FileAttributes.ReparsePoint)!=0)throw new IOException("Redirected installation path");}
  public static void DeleteTree(string path,string expected){path=Full(path);if(!String.Equals(path,Full(expected),StringComparison.OrdinalIgnoreCase)||path==Path.GetPathRoot(path))throw new IOException("Unsafe cleanup path");CheckParents(path);if(!Directory.Exists(path))return;var pending=new Stack<string>();pending.Push(path);while(pending.Count>0){string current=pending.Pop();foreach(string entry in Directory.GetFileSystemEntries(current)){if((File.GetAttributes(entry)&FileAttributes.ReparsePoint)!=0)throw new IOException("Redirected cleanup entry");if(Directory.Exists(entry))pending.Push(entry);}}Directory.Delete(path,true);}
  public static IEnumerable<string> Files(string root){CheckParents(root);var pending=new Stack<string>();pending.Push(root);while(pending.Count>0){string current=pending.Pop();foreach(string entry in Directory.GetFileSystemEntries(current)){if((File.GetAttributes(entry)&FileAttributes.ReparsePoint)!=0)throw new IOException("Redirected installation entry");if(Directory.Exists(entry))pending.Push(entry);else yield return entry;}}}
  public static void EnsureStopped(){System.Threading.Mutex mutex;if(System.Threading.Mutex.TryOpenExisting(@"Local\OfficeAutomation.Telephony.Desktop",out mutex)){mutex.Dispose();throw new IOException("Close the telephony application and finish calls before updating or uninstalling.");}}
  public static void EnsureRuntimeStopped(string root){
   EnsureStopped();foreach(var process in Process.GetProcessesByName("FreeSwitchConsole")){try{string binary=process.MainModule.FileName;if((Full(binary)+"\\").StartsWith(Full(root)+"\\",StringComparison.OrdinalIgnoreCase)||(Full(binary)+"\\").StartsWith(Full(LegacyRoot)+"\\",StringComparison.OrdinalIgnoreCase))throw new IOException("Finish calls and stop the existing PBX engine before updating or uninstalling.");}catch(System.ComponentModel.Win32Exception){}catch(InvalidOperationException){}finally{process.Dispose();}}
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
  public static void Uninstall(string root){CheckRoot(root);EnsureRuntimeStopped(root);DeleteTree(root,root);RemoveRegistration(root);DeleteTree(Maintenance(root),Maintenance(root));if(!IsTest(root)){string menu=Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.StartMenu),"Programs","Office Automation");foreach(string link in new[]{Path.Combine(menu,"تلفن سازمانی.lnk"),Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.DesktopDirectory),"تلفن سازمانی - Office Automation.lnk")}){if(File.Exists(link))File.Delete(link);}if(Directory.Exists(menu)&&Directory.GetFileSystemEntries(menu).Length==0)Directory.Delete(menu);}}
  public static void CleanLegacy(){CleanLegacy(LegacyRoot);}
  public static void CleanLegacy(string root){if(!String.Equals(Full(root),Full(LegacyRoot),StringComparison.OrdinalIgnoreCase)&&!IsTest(root))throw new IOException("Unexpected legacy installation");
   if(!Directory.Exists(root))return;CheckParents(root);string marker=Path.Combine(root,"current-release.txt");if(!File.Exists(marker))return;string id=File.ReadAllText(marker).Trim();if(!System.Text.RegularExpressions.Regex.IsMatch(id,@"\A[0-9]{14}-[a-f0-9]{8}\z"))return;
   foreach(string entry in Directory.GetFileSystemEntries(root)){string name=Path.GetFileName(entry);if(name!="Releases"&&name!="current-release.txt"&&name!="current-release.txt.previous"&&name!="Start-OfficeTelephony.cmd"&&name!="Start-OfficeTelephony.cmd.previous"&&name!="OfficeAutomation.Telephony.exe"&&name!="modem-bridge-error.txt")return;}
   string error=Path.Combine(root,"modem-bridge-error.txt");if(File.Exists(error)){string logs=Path.Combine(Path.GetDirectoryName(root),"InstallLogs");Directory.CreateDirectory(logs);File.Copy(error,Path.Combine(logs,"legacy-error-"+Guid.NewGuid().ToString("N")+".txt"));}DeleteTree(root,root);
  }
 }
}