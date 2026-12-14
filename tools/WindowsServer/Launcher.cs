using System;using System.IO;using System.IO.Compression;using System.Collections.Generic;using System.Diagnostics;using System.Reflection;using System.Security.Principal;using System.Security.AccessControl;using System.Security.Cryptography;using System.Text;using System.Web.Script.Serialization;using System.Windows.Forms;
[assembly:AssemblyTitle("Office Automation Server Setup")][assembly:AssemblyProduct("Office Automation Server")][assembly:AssemblyVersion("1.0.0.0")][assembly:AssemblyFileVersion("1.0.0.0")]
namespace OfficeAutomation.ServerSetup {
 internal static class Program {
  static string Hash(Stream stream){using(var h=SHA256.Create())return BitConverter.ToString(h.ComputeHash(stream)).Replace("-","").ToLowerInvariant();}
  static bool Admin(){return new WindowsPrincipal(WindowsIdentity.GetCurrent()).IsInRole(WindowsBuiltInRole.Administrator);}
  internal static string SafePath(string root,string relative){if(String.IsNullOrEmpty(relative)||relative.StartsWith("/")||relative.IndexOf('\\')>=0||relative.IndexOf(':')>=0||relative.IndexOf('\0')>=0)throw new IOException("Invalid archive path");foreach(string part in relative.Split('/'))if(part==".."||part=="."||part.Length==0||part.EndsWith(".")||part.EndsWith(" "))throw new IOException("Unsafe archive path");string prefix=Path.GetFullPath(root).TrimEnd('\\')+"\\",file=Path.GetFullPath(Path.Combine(prefix,relative.Replace('/',Path.DirectorySeparatorChar)));if(!file.StartsWith(prefix,StringComparison.OrdinalIgnoreCase))throw new IOException("Archive escape");return file;}
  internal static string Extract(){
   string root=Path.Combine(Path.GetTempPath(),"office-server-setup-"+Guid.NewGuid().ToString("N"));Directory.CreateDirectory(root);
   var acl=new DirectorySecurity();acl.SetAccessRuleProtection(true,false);foreach(string sid in new[]{"S-1-5-18","S-1-5-32-544",WindowsIdentity.GetCurrent().User.Value})acl.AddAccessRule(new FileSystemAccessRule(new SecurityIdentifier(sid),FileSystemRights.FullControl,InheritanceFlags.ContainerInherit|InheritanceFlags.ObjectInherit,PropagationFlags.None,AccessControlType.Allow));new DirectoryInfo(root).SetAccessControl(acl);
   using(var stream=Assembly.GetExecutingAssembly().GetManifestResourceStream("Server.Payload"))using(var zip=new ZipArchive(stream,ZipArchiveMode.Read)){
    var entry=zip.GetEntry("server-package.json");if(entry==null||entry.Length>16*1024*1024)throw new IOException("Invalid package manifest");
    Dictionary<string,object> manifest;var json=new JavaScriptSerializer{MaxJsonLength=16*1024*1024};using(var r=new StreamReader(entry.Open()))manifest=json.Deserialize<Dictionary<string,object>>(r.ReadToEnd());
    if((string)manifest["product"]!="OfficeAutomation.Server"||Convert.ToInt32(manifest["schema_version"])!=1)throw new IOException("Wrong package identity");
    var hashes=new Dictionary<string,string>(StringComparer.OrdinalIgnoreCase);foreach(object value in (System.Collections.IEnumerable)manifest["files"]){var item=(Dictionary<string,object>)value;hashes.Add((string)item["path"],(string)item["sha256"]);}
    foreach(string required in new[]{"ServerSetup.ps1","Install-Server.ps1","ServerDeployment.psm1","ServerDatabase.php","Application/artisan","Application/vendor/autoload.php","Application/public/build/manifest.json","Runtime/php/php.exe","Runtime/php/php-cgi.exe"})if(!hashes.ContainsKey(required))throw new IOException("Required package file missing");
    var seen=new HashSet<string>(StringComparer.OrdinalIgnoreCase);long total=0;
    foreach(var file in zip.Entries){string name=file.FullName.Replace('\\','/');if(name.EndsWith("/"))continue;string path=SafePath(root,name);if(!seen.Add(name)||((file.ExternalAttributes>>16)&0xf000)==0xa000)throw new IOException("Duplicate/symlink entry");total+=file.Length;if(total>2L*1024*1024*1024||file.Length>1024L*1024*1024||seen.Count>100000)throw new IOException("Package limits exceeded");
     if(name!="server-package.json"){string expected;if(!hashes.TryGetValue(name,out expected))throw new IOException("Unlisted package file");using(var from=file.Open())if(Hash(from)!=expected)throw new IOException("Package checksum mismatch");hashes.Remove(name);}
     Directory.CreateDirectory(Path.GetDirectoryName(path));using(var from=file.Open())using(var to=new FileStream(path,FileMode.CreateNew,FileAccess.Write,FileShare.None))from.CopyTo(to);
    }if(hashes.Count!=0)throw new IOException("Incomplete package");
   }return root;
  }
  internal static void Cleanup(string root){
   string full=Path.GetFullPath(root).TrimEnd('\\'),prefix=Path.GetFullPath(Path.GetTempPath()).TrimEnd('\\')+"\\";
   if(!full.StartsWith(prefix,StringComparison.OrdinalIgnoreCase)||!System.Text.RegularExpressions.Regex.IsMatch(Path.GetFileName(full),@"\Aoffice-server-setup-[a-f0-9]{32}\z"))throw new IOException("Unexpected staging cleanup path");
   if((File.GetAttributes(full)&FileAttributes.ReparsePoint)!=0)throw new IOException("Redirected staging root");
   var paths=new Stack<string>();paths.Push(full);while(paths.Count>0){string dir=paths.Pop();foreach(string child in Directory.GetFileSystemEntries(dir)){var attributes=File.GetAttributes(child);if((attributes&FileAttributes.ReparsePoint)!=0)throw new IOException("Redirected staging entry");if((attributes&FileAttributes.Directory)!=0)paths.Push(child);}}
   Directory.Delete(full,true);
  }
  [STAThread]static int Main(string[] args){try{
   bool verify=args.Length==1&&args[0]=="--verify";
   if(!verify&&!Admin()){var p=Process.Start(new ProcessStartInfo(Application.ExecutablePath){UseShellExecute=true,Verb="runas"});return 0;}
   string root=Extract();if(verify){Cleanup(root);return 0;}
   string script=Path.Combine(root,"ServerSetup.ps1");var info=new ProcessStartInfo(Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.Windows),@"System32\WindowsPowerShell\v1.0\powershell.exe"),"-NoProfile -ExecutionPolicy Bypass -STA -File \""+script+"\" -PackageRoot \""+root+"\" -SetupExe \""+Application.ExecutablePath+"\""){UseShellExecute=false,CreateNoWindow=true};using(var process=Process.Start(info)){process.WaitForExit();int exit=process.ExitCode;try{Cleanup(root);}catch{}return exit;}
  }catch(Exception e){if(args.Length==1&&args[0]=="--verify"){File.WriteAllText(Application.ExecutablePath+".verify-error.txt",e.ToString());return 1;}MessageBox.Show("نصب کامل نشد.\n"+e.Message,"اتوماسیون اداری",MessageBoxButtons.OK,MessageBoxIcon.Error);return 1;}}
 }
}