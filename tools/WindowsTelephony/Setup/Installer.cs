using System;
using System.IO;
using System.IO.Compression;
using System.Drawing;
using System.Reflection;
using System.Security.Cryptography;
using System.Text;
using System.Windows.Forms;
using System.Threading.Tasks;
[assembly: AssemblyTitle("Office Automation Telephony Setup")]
[assembly: AssemblyProduct("Office Automation Telephony")]
[assembly: AssemblyVersion("4.0.0.0")]
[assembly: AssemblyFileVersion("4.0.0.0")]
[assembly: AssemblyInformationalVersion("4.0.0-rc.8.10")]
namespace OfficeAutomation.Telephony.Setup {
 internal static class Program {
  static string BaseDirectory {get{return OfficeAutomation.Telephony.WindowsInstall.DefaultRoot;}}
  static string Digest(Stream stream){using(var hash=SHA256.Create())return BitConverter.ToString(hash.ComputeHash(stream)).Replace("-","").ToLowerInvariant();}
  static Stream Payload(){var stream=Assembly.GetExecutingAssembly().GetManifestResourceStream("OfficeAutomation.Payload.zip");if(stream==null)throw new InvalidDataException("Installation payload is missing");return stream;}
  internal static string Extract(string destination,bool verifyOnly,bool failActivation=false) {
   SetupTrace.Begin(destination);try{return ExtractCore(destination,verifyOnly,failActivation);}catch(Exception error){SetupTrace.Failure(error);throw;}
  }
  internal static string ExtractCore(string destination,bool verifyOnly,bool failActivation=false) {
   SetupTrace.Mark("verify_payload",destination);
   string root=Path.GetFullPath(destination).TrimEnd(Path.DirectorySeparatorChar)+Path.DirectorySeparatorChar;
   using(var payload=Payload())using(var zip=new ZipArchive(payload,ZipArchiveMode.Read)) {
    var manifest=zip.GetEntry("SHA256SUMS");if(manifest==null)throw new InvalidDataException("Package manifest is missing");
    var hashes=new System.Collections.Generic.Dictionary<string,string>(StringComparer.OrdinalIgnoreCase);
    using(var reader=new StreamReader(manifest.Open(),Encoding.UTF8)){string line;while((line=reader.ReadLine())!=null){int split=line.IndexOf("  ",StringComparison.Ordinal);if(split!=64)throw new InvalidDataException("Invalid manifest");hashes.Add(line.Substring(split+2),line.Substring(0,split));}}
    long total=0;var seen=new System.Collections.Generic.HashSet<string>(StringComparer.OrdinalIgnoreCase);
    foreach(var entry in zip.Entries){
     if(entry.FullName=="SHA256SUMS" || entry.FullName.EndsWith("/") || entry.FullName.EndsWith("\\"))continue;
     string path=Path.GetFullPath(Path.Combine(root,entry.FullName.Replace('/',Path.DirectorySeparatorChar)));
     if(!path.StartsWith(root,StringComparison.OrdinalIgnoreCase)||Path.IsPathRooted(entry.FullName)||entry.FullName.IndexOf(':')>=0)throw new InvalidDataException("Invalid package path");
     if(entry.Length>268435456 || (total+=entry.Length)>1073741824)throw new InvalidDataException("Package exceeds installation limit");
     string key=entry.FullName.Replace((char)92,(char)47);if(!seen.Add(key))throw new InvalidDataException("Duplicate package file");
     string expected;if(!hashes.TryGetValue(key,out expected))throw new InvalidDataException("Unlisted package file");
     using(var source=entry.Open()){if(Digest(source)!=expected)throw new InvalidDataException("Package integrity check failed");}
    }
    if(hashes.Count!=seen.Count)throw new InvalidDataException("Manifest does not match payload");
    if(!hashes.ContainsKey("Start-OfficeTelephony.cmd"))throw new InvalidDataException("Receiver launcher is missing");
    if(verifyOnly)return "Package integrity verified";
    System.Threading.Mutex receiver;
    if(System.Threading.Mutex.TryOpenExisting(@"Local\OfficeAutomation.Telephony.Desktop",out receiver)){
     receiver.Dispose();throw new IOException("Close the Office Automation telephony application before installing.");
    }
    string installationRoot=root.TrimEnd(Path.DirectorySeparatorChar);OfficeAutomation.Telephony.WindowsInstall.CheckRoot(installationRoot);string registeredRoot=OfficeAutomation.Telephony.WindowsInstall.RegisteredRoot;if(!OfficeAutomation.Telephony.WindowsInstall.IsTest(installationRoot)&&!String.IsNullOrEmpty(registeredRoot)&&!String.Equals(Path.GetFullPath(registeredRoot).TrimEnd(Path.DirectorySeparatorChar),Path.GetFullPath(OfficeAutomation.Telephony.WindowsInstall.UserProgramsRoot).TrimEnd(Path.DirectorySeparatorChar),StringComparison.OrdinalIgnoreCase)&&!String.Equals(Path.GetFullPath(registeredRoot).TrimEnd(Path.DirectorySeparatorChar),installationRoot,StringComparison.OrdinalIgnoreCase))throw new IOException("Uninstall the existing application before choosing a different installation directory. Private data is retained.");
    string staged=installationRoot+".install-new-"+Guid.NewGuid().ToString("N"),old=installationRoot+".install-old";
    if(!Directory.Exists(installationRoot)&&Directory.Exists(old))Directory.Move(old,installationRoot);
    bool replaced=false,activated=false;
    try{
     SetupTrace.Mark("create_staging",staged);Directory.CreateDirectory(staged);
     SetupTrace.Mark("extract_payload",staged);foreach(var entry in zip.Entries){SetupTrace.Target=entry.FullName;if(entry.FullName.EndsWith("/")||entry.FullName.EndsWith("\\"))continue;string path=Path.GetFullPath(Path.Combine(staged,entry.FullName.Replace('/',Path.DirectorySeparatorChar)));Directory.CreateDirectory(Path.GetDirectoryName(path));using(var source=entry.Open())using(var target=new FileStream(path,FileMode.CreateNew,FileAccess.Write,FileShare.None)){source.CopyTo(target);target.Flush(true);}}
     SetupTrace.Mark("prepare_existing_service",installationRoot);OfficeAutomation.Telephony.WindowsInstall.ServiceAction(installationRoot,"StopForUpdate",staged);OfficeAutomation.Telephony.WindowsInstall.EnsureRuntimeStopped(installationRoot);
     if(Directory.Exists(installationRoot)){
      var owned=new System.Collections.Generic.HashSet<string>(StringComparer.OrdinalIgnoreCase);string priorManifest=Path.Combine(installationRoot,"SHA256SUMS");if(File.Exists(priorManifest))foreach(string line in File.ReadAllLines(priorManifest)){if(line.Length>66)owned.Add(line.Substring(66).Replace('/',Path.DirectorySeparatorChar));}owned.Add("SHA256SUMS");
      foreach(string file in OfficeAutomation.Telephony.WindowsInstall.Files(installationRoot)){string relative=file.Substring(installationRoot.Length+1);if(owned.Contains(relative)||hashes.ContainsKey(relative.Replace(Path.DirectorySeparatorChar,'/')))continue;string preserve=Path.Combine(staged,relative);Directory.CreateDirectory(Path.GetDirectoryName(preserve));if(!File.Exists(preserve))File.Copy(file,preserve);}
     }
     SetupTrace.Mark("remove_previous_backup",old);if(Directory.Exists(old))OfficeAutomation.Telephony.WindowsInstall.DeleteTree(old,installationRoot+".install-old");
     OfficeAutomation.Telephony.WindowsInstall.EnsureRuntimeStopped(installationRoot);SetupTrace.Mark("backup_installed_directory",installationRoot);if(Directory.Exists(installationRoot)){Directory.Move(installationRoot,old);replaced=true;}
     if(failActivation){if(!OfficeAutomation.Telephony.WindowsInstall.IsTest(installationRoot))throw new IOException("Invalid test path");throw new IOException("Simulated activation failure");}
     SetupTrace.Mark("activate_staged_directory",staged);Directory.Move(staged,installationRoot);activated=true;SetupTrace.Mark("register_application",installationRoot);OfficeAutomation.Telephony.WindowsInstall.Register(installationRoot);OfficeAutomation.Telephony.WindowsInstall.ServiceAction(installationRoot,"Install");
    }catch(Exception original){SetupTrace.Failure(original);try{if(activated&&Directory.Exists(installationRoot))OfficeAutomation.Telephony.WindowsInstall.DeleteTree(installationRoot,installationRoot);if(replaced&&Directory.Exists(old)){Directory.Move(old,installationRoot);OfficeAutomation.Telephony.WindowsInstall.Register(installationRoot);OfficeAutomation.Telephony.WindowsInstall.ServiceAction(installationRoot,"Resume");}else if(activated)OfficeAutomation.Telephony.WindowsInstall.RemoveRegistration(installationRoot);else OfficeAutomation.Telephony.WindowsInstall.ServiceAction(installationRoot,"Resume");}catch(Exception rollback){SetupTrace.Write("ROLLBACK FAILED "+rollback);throw new AggregateException("Installation failed and rollback requires review.",original,rollback);}throw;}
    finally{try{if(Directory.Exists(staged))OfficeAutomation.Telephony.WindowsInstall.DeleteTree(staged,staged);}catch(Exception cleanup){SetupTrace.CleanupWarning(cleanup);}}
    if(Directory.Exists(old)){try{OfficeAutomation.Telephony.WindowsInstall.DeleteTree(old,installationRoot+".install-old");}catch{}}
    OfficeAutomation.Telephony.WindowsInstall.ServiceAction(installationRoot,"Resume");
    SetupTrace.Write("SUCCESS");return installationRoot;
   }
  }
  static bool CreateShortcut(string path,string target,string working) {
   object shell=null,shortcut=null;
   try{
    var type=Type.GetTypeFromProgID("WScript.Shell");if(type==null)return false;shell=Activator.CreateInstance(type);
    shortcut=type.InvokeMember("CreateShortcut",BindingFlags.InvokeMethod,null,shell,new object[]{path});var shortcutType=shortcut.GetType();
    if(File.Exists(path)){string previous=Convert.ToString(shortcutType.InvokeMember("TargetPath",BindingFlags.GetProperty,null,shortcut,null));if(!String.Equals(previous,target,StringComparison.OrdinalIgnoreCase)&&!String.Equals(previous,Path.Combine(OfficeAutomation.Telephony.WindowsInstall.LegacyRoot,"OfficeAutomation.Telephony.exe"),StringComparison.OrdinalIgnoreCase)&&!String.Equals(previous,Path.Combine(OfficeAutomation.Telephony.WindowsInstall.UserProgramsRoot,"OfficeAutomation.Telephony.exe"),StringComparison.OrdinalIgnoreCase))return false;}
    shortcutType.InvokeMember("TargetPath",BindingFlags.SetProperty,null,shortcut,new object[]{target});
    shortcutType.InvokeMember("WorkingDirectory",BindingFlags.SetProperty,null,shortcut,new object[]{working});
    shortcutType.InvokeMember("Description",BindingFlags.SetProperty,null,shortcut,new object[]{"تلفن سازمانی اتوماسیون اداری"});
    shortcutType.InvokeMember("IconLocation",BindingFlags.SetProperty,null,shortcut,new object[]{target+",0"});
    shortcutType.InvokeMember("Save",BindingFlags.InvokeMethod,null,shortcut,null);return true;
   }catch{return false;}
   finally{if(shortcut!=null)System.Runtime.InteropServices.Marshal.FinalReleaseComObject(shortcut);if(shell!=null)System.Runtime.InteropServices.Marshal.FinalReleaseComObject(shell);}
  }
  static bool InstallShortcuts(string root){
   string target=Path.Combine(root,"OfficeAutomation.Telephony.exe");
   bool desktop=CreateShortcut(Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.DesktopDirectory),"تلفن سازمانی - Office Automation.lnk"),target,root);
   string menu=Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.StartMenu),"Programs","Office Automation");Directory.CreateDirectory(menu);
   return CreateShortcut(Path.Combine(menu,"تلفن سازمانی.lnk"),target,root)||desktop;
  }

    [STAThread] static int Main(string[] args) {
   if(args.Length==3&&args[0]=="--install-elevated"){
    try{OfficeAutomation.Telephony.WindowsInstall.CheckIdentity(args[2]);if(!OfficeAutomation.Telephony.WindowsInstall.IsAdministrator)return 2;Extract(Encoding.UTF8.GetString(Convert.FromBase64String(args[1])),false);return 0;}catch(Exception error){MessageBox.Show(SetupTrace.ErrorMessage(error),"نصب کامل نشد",MessageBoxButtons.OK,MessageBoxIcon.Error);return 1;}
   }
   if(args.Length==1&&args[0]=="--verify"){try{Console.WriteLine(Extract(Path.GetTempPath(),true));return 0;}catch(Exception error){File.WriteAllText(Assembly.GetExecutingAssembly().Location+".verify-error.txt",error.ToString());return 1;}}
   if(args.Length==2&&args[0]=="--test-extract"){try{string full=Path.GetFullPath(args[1]);string temp=Path.GetFullPath(Path.GetTempPath());if(!full.StartsWith(temp,StringComparison.OrdinalIgnoreCase)||!Path.GetFileName(full).StartsWith("office-setup-test-",StringComparison.Ordinal))return 2;Extract(full,false);return 0;}catch(Exception error){File.WriteAllText(Assembly.GetExecutingAssembly().Location+".verify-error.txt",error.ToString());return 1;}}
   if(args.Length==2&&args[0]=="--test-uninstall"){try{OfficeAutomation.Telephony.WindowsInstall.CheckRoot(args[1]);if(!OfficeAutomation.Telephony.WindowsInstall.IsTest(args[1]))return 2;OfficeAutomation.Telephony.WindowsInstall.Uninstall(args[1]);return 0;}catch(Exception error){File.WriteAllText(Assembly.GetExecutingAssembly().Location+".verify-error.txt",error.ToString());return 1;}}
   if(args.Length==2&&args[0]=="--test-fail-upgrade"){if(!OfficeAutomation.Telephony.WindowsInstall.IsTest(args[1]))return 2;try{Extract(args[1],false,true);return 1;}catch(IOException error){return error.Message=="Simulated activation failure"?0:1;}}
   if(args.Length==2&&args[0]=="--test-clean-legacy"){if(!OfficeAutomation.Telephony.WindowsInstall.IsTest(args[1]))return 2;try{OfficeAutomation.Telephony.WindowsInstall.CleanLegacy(args[1]);return 0;}catch{return 1;}}
   OfficeAutomation.Telephony.DesktopFont.SetApplicationIdentity("OfficeAutomation.Telephony.Setup");OfficeAutomation.Telephony.DesktopFont.LoadEmbedded();Application.EnableVisualStyles();Application.SetCompatibleTextRenderingDefault(false);
   if(args.Length==2&&args[0]=="--render"){using(var form=new InstallerForm()){form.ShowInTaskbar=false;form.Opacity=0;form.Show();Application.DoEvents();form.PerformLayout();using(var bitmap=new Bitmap(form.Width,form.Height)){form.DrawToBitmap(bitmap,new Rectangle(Point.Empty,form.Size));bitmap.Save(args[1],System.Drawing.Imaging.ImageFormat.Png);}}return 0;}
   Application.Run(new InstallerForm());return 0;
  }
  internal sealed class InstallerForm : Form {
   readonly TextBox location=new TextBox();readonly Button browse=new Button();readonly Button install=new Button(),finish=new Button();readonly Label status=new Label();readonly ProgressBar progress=new ProgressBar();bool installing;
   public InstallerForm(){
    Icon=System.Drawing.Icon.ExtractAssociatedIcon(Assembly.GetExecutingAssembly().Location);Text="نصب تلفن سازمانی — "+"\u200e"+Application.ProductVersion+"\u200e";Font=OfficeAutomation.Telephony.DesktopFont.Create(11,FontStyle.Regular);RightToLeft=RightToLeft.Yes;RightToLeftLayout=true;StartPosition=FormStartPosition.CenterScreen;ClientSize=new Size(700,500);MinimumSize=new Size(650,480);BackColor=Color.White;
    var layout=new TableLayoutPanel{Dock=DockStyle.Fill,Padding=new Padding(28),ColumnCount=1,RowCount=6};layout.RowStyles.Add(new RowStyle(SizeType.Absolute,65));layout.RowStyles.Add(new RowStyle(SizeType.Percent,100));layout.RowStyles.Add(new RowStyle(SizeType.Absolute,62));layout.RowStyles.Add(new RowStyle(SizeType.Absolute,35));layout.RowStyles.Add(new RowStyle(SizeType.Absolute,54));layout.RowStyles.Add(new RowStyle(SizeType.Absolute,60));
    var title=new Label{Text="تلفن سازمانی — "+"\u200e"+Application.ProductVersion+"\u200e",Font=OfficeAutomation.Telephony.DesktopFont.Create(20,FontStyle.Bold),ForeColor=Color.FromArgb(49,46,129),Dock=DockStyle.Fill,AutoEllipsis=true};
    var body=new Label{Text="مسیر نصب را انتخاب کنید؛ تنظیمات، رمزها و سوابق قبلی حفظ می‌شوند.\nبرنامه در فهرست برنامه‌ها ثبت می‌شود؛ پاسخ‌گویی با روشن‌شدن ویندوز و پیش از ورود کاربر شروع می‌شود.\nنصب در Program Files با تأیید دسترسی مدیر انجام می‌شود.\nپیش از نصب، تماس‌ها را پایان دهید و برنامه تلفن را ببندید.",Dock=DockStyle.Fill};
    location.Text=BaseDirectory;location.ReadOnly=true;location.Multiline=true;location.Dock=DockStyle.Fill;location.RightToLeft=RightToLeft.No;location.BackColor=Color.FromArgb(245,247,250);location.BorderStyle=BorderStyle.FixedSingle;var destination=new TableLayoutPanel{Dock=DockStyle.Fill,ColumnCount=2,RightToLeft=RightToLeft.No};destination.ColumnStyles.Add(new ColumnStyle(SizeType.Percent,100));destination.ColumnStyles.Add(new ColumnStyle(SizeType.Absolute,120));browse.Text="تغییر مسیر…";browse.Dock=DockStyle.Fill;browse.Click+=delegate{using(var dialog=new FolderBrowserDialog{Description="پوشهٔ نصب تلفن سازمانی را انتخاب کنید",SelectedPath=location.Text,ShowNewFolderButton=true}){if(dialog.ShowDialog(this)==DialogResult.OK){location.Text=dialog.SelectedPath;}}};destination.Controls.Add(location,0,0);destination.Controls.Add(browse,1,0);progress.Dock=DockStyle.Fill;status.Dock=DockStyle.Fill;status.Text="آماده نصب";status.AutoEllipsis=true;
    var buttons=new FlowLayoutPanel{Dock=DockStyle.Fill,FlowDirection=FlowDirection.RightToLeft};install.Text="نصب برنامه";install.Size=new Size(150,44);install.BackColor=Color.FromArgb(67,56,202);install.ForeColor=Color.White;install.FlatStyle=FlatStyle.Flat;finish.Text="بستن";finish.Size=new Size(110,44);install.Click+=Install;finish.Click+=delegate{Close();};buttons.Controls.Add(install);buttons.Controls.Add(finish);
    layout.Controls.Add(title);layout.Controls.Add(body);layout.Controls.Add(destination);layout.Controls.Add(progress);layout.Controls.Add(status);layout.Controls.Add(buttons);Controls.Add(layout);AcceptButton=install;FormClosing+=delegate(object sender,FormClosingEventArgs args){if(installing)args.Cancel=true;};
   }
   async void Install(object sender,EventArgs e){installing=true;install.Enabled=false;finish.Enabled=false;progress.Style=ProgressBarStyle.Marquee;status.Text="در حال بررسی و نصب فایل‌ها…";Refresh();try{string selected=location.Text;OfficeAutomation.Telephony.WindowsInstall.CheckRoot(selected);OfficeAutomation.Telephony.WindowsInstall.EnsureRuntimeStopped(selected);string existing=OfficeAutomation.Telephony.WindowsInstall.RegisteredRoot;if(!String.IsNullOrEmpty(existing)&&!String.Equals(existing,OfficeAutomation.Telephony.WindowsInstall.UserProgramsRoot,StringComparison.OrdinalIgnoreCase)&&!String.Equals(Path.GetFullPath(existing).TrimEnd('\\'),Path.GetFullPath(selected).TrimEnd('\\'),StringComparison.OrdinalIgnoreCase))throw new IOException("برای تغییر محل نصب، ابتدا برنامه را حذف کنید؛ تنظیمات و سوابق شما حفظ می‌شوند.");browse.Enabled=false;string installed=await Task.Run(()=>{if(OfficeAutomation.Telephony.WindowsInstall.IsAdministrator)return Extract(selected,false);var request=new System.Diagnostics.ProcessStartInfo(Assembly.GetExecutingAssembly().Location,"--install-elevated "+Convert.ToBase64String(Encoding.UTF8.GetBytes(selected))+" "+OfficeAutomation.Telephony.WindowsInstall.UserSid){UseShellExecute=true,Verb="runas"};using(var elevated=System.Diagnostics.Process.Start(request)){elevated.WaitForExit();if(elevated.ExitCode!=0)throw new WorkerReportedException();}return selected;});bool shortcut=InstallShortcuts(installed);OfficeAutomation.Telephony.WindowsInstall.CleanLegacy();OfficeAutomation.Telephony.WindowsInstall.CleanUserPrograms(installed);status.Text=shortcut?"نصب انجام شد؛ برنامه از میانبر تلفن سازمانی قابل اجراست.":"نصب انجام شد؛ برنامه را از پوشه نصب اجرا کنید.";progress.Style=ProgressBarStyle.Continuous;progress.Value=100;install.Text="اجرای برنامه";install.Click-=Install;install.Click+=delegate{System.Diagnostics.Process.Start(new System.Diagnostics.ProcessStartInfo(Path.Combine(installed,"OfficeAutomation.Telephony.exe")){UseShellExecute=true});};install.Enabled=true;}catch(Exception error){status.Text="نصب کامل نشد؛ برنامه را ببندید و دوباره تلاش کنید.";if(!(error is WorkerReportedException))MessageBox.Show(SetupTrace.ErrorMessage(error),"خطای نصب",MessageBoxButtons.OK,MessageBoxIcon.Error);install.Enabled=true;progress.Style=ProgressBarStyle.Continuous;}finally{installing=false;finish.Enabled=true;browse.Enabled=true;}}
  }
 }
}
