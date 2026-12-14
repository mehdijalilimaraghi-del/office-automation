#requires -Version 5.1
param([Parameter(Mandatory)][string]$PackageRoot,[Parameter(Mandatory)][string]$SetupExe,[string]$PreviewFile)
$ErrorActionPreference='Stop'
Add-Type -AssemblyName System.Windows.Forms,System.Drawing,System.Security
Import-Module (Join-Path $PackageRoot 'ServerDeployment.psm1') -Force
Import-Module (Join-Path $PackageRoot 'ServerGitHub.psm1') -Force
[Windows.Forms.Application]::EnableVisualStyles()
Add-Type -TypeDefinition 'using System.Runtime.InteropServices; public static class ServerAppIdentity { [DllImport("shell32.dll")] public static extern int SetCurrentProcessExplicitAppUserModelID([MarshalAs(UnmanagedType.LPWStr)] string id); }'
[ServerAppIdentity]::SetCurrentProcessExplicitAppUserModelID('OfficeAutomation.Server.Setup')|Out-Null
Add-Type -Path (Join-Path $PackageRoot 'Fonts/FontLoader.cs') -ReferencedAssemblies System.Drawing
[OfficeAutomation.Server.DesktopFont]::Load((Join-Path $PackageRoot 'Fonts/Vazirmatn-Regular.ttf'))
$font=[OfficeAutomation.Server.DesktopFont]::Create(10,[Drawing.FontStyle]::Regular)
$form=[Windows.Forms.Form]::new();$form.Text='نصب و مدیریت سرور اتوماسیون اداری';$form.Size=[Drawing.Size]::new(860,820);$form.Height=[Math]::Min(820,[Windows.Forms.Screen]::PrimaryScreen.WorkingArea.Height-60);$form.MinimumSize=[Drawing.Size]::new(700,[Math]::Min(580,$form.Height));$form.StartPosition='CenterScreen';$form.Font=$font;$form.RightToLeft='Yes';$form.RightToLeftLayout=$true;$form.BackColor=[Drawing.Color]::FromArgb(248,250,252)
$form.Icon=[Drawing.Icon]::ExtractAssociatedIcon($SetupExe)
$layout=[Windows.Forms.TableLayoutPanel]::new();$layout.Dock='Fill';$layout.ColumnCount=1;$layout.RowCount=3;$layout.RowStyles.Add([Windows.Forms.RowStyle]::new('Absolute',74));$layout.RowStyles.Add([Windows.Forms.RowStyle]::new('Percent',100));$layout.RowStyles.Add([Windows.Forms.RowStyle]::new('Absolute',100));$form.Controls.Add($layout)
$packageInfo=Get-Content (Join-Path $PackageRoot 'server-package.json') -Raw|ConvertFrom-Json
$title=[Windows.Forms.Label]::new();$title.Dock='Fill';$title.Padding=[Windows.Forms.Padding]::new(18);$title.Text="سرور اتوماسیون اداری`nنصب مستقل روی ویندوز • نسخهٔ نصب‌کننده $($packageInfo.version) • حفظ اطلاعات در به‌روزرسانی";$layout.Controls.Add($title,0,0)
$tabs=[Windows.Forms.TabControl]::new();$tabs.Dock='Fill';$layout.Controls.Add($tabs,0,1)
$install=[Windows.Forms.TabPage]::new('نصب و به‌روزرسانی');$updates=[Windows.Forms.TabPage]::new('دریافت از GitHub');$tabs.TabPages.AddRange(@($install,$updates))
$grid=[Windows.Forms.TableLayoutPanel]::new();$grid.Dock='Fill';$grid.AutoScroll=$true;$grid.ColumnCount=2;$grid.ColumnStyles.Add([Windows.Forms.ColumnStyle]::new('Absolute',190));$grid.ColumnStyles.Add([Windows.Forms.ColumnStyle]::new('Percent',100));$grid.Padding=[Windows.Forms.Padding]::new(16);$install.Controls.Add($grid)
$fields=@{};$script:row=0
function Field([string]$Key,[string]$Label,[string]$Value,[bool]$Secret=$false){
 $labelControl=[Windows.Forms.Label]::new();$labelControl.Text=$Label;$labelControl.Dock='Fill';$labelControl.TextAlign='MiddleRight'
 $input=[Windows.Forms.TextBox]::new();$input.Text=$Value;$input.Dock='Fill';$input.RightToLeft='No';$input.UseSystemPasswordChar=$Secret
 $grid.RowStyles.Add([Windows.Forms.RowStyle]::new('Absolute',40));$grid.Controls.Add($labelControl,0,$script:row);$grid.Controls.Add($input,1,$script:row);$script:row++;$fields[$Key]=$input
}
Field root 'مسیر نصب برنامه' (Join-Path $env:ProgramFiles 'OfficeAutomation/Server')
Field data 'محل نگهداری اطلاعات' (Join-Path $env:ProgramData 'OfficeAutomation/Server')
Field url 'آدرس دسترسی سامانه' ('http://'+$env:COMPUTERNAME.ToLowerInvariant()+':8080')
Field db_host 'سرور SQL Server' 'localhost\SQLEXPRESS'
Field db_port 'پورت (برای نمونهٔ نام‌دار خالی)' ''
Field db_database 'نام دیتابیس تازه' 'office_automation'
Field db_user 'نام کاربری SQL' ''
Field db_password 'رمز SQL' '' $true
Field admin_email 'ایمیل مدیر اولیه' ''
Field admin_password 'رمز مدیر (حداقل ۱۲ نویسه)' '' $true
Field sql_backup_file 'مسیر فایل بکاپ روی SQL Server' ''
$registered=Get-ItemProperty 'HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\OfficeAutomation.Server' -ErrorAction SilentlyContinue
if($registered){$fields.root.Text=$registered.InstallLocation;$fields.data.Text=$registered.DataLocation;$fields.root.ReadOnly=$true;$fields.data.ReadOnly=$true;$statePath=Join-Path $registered.DataLocation 'installation.json';if(Test-Path $statePath){$prior=Get-Content $statePath -Raw|ConvertFrom-Json;$fields.url.Text=$prior.url;$fields.url.ReadOnly=$true;foreach($name in @('db_host','db_port','db_database','db_user','db_password','admin_email','admin_password')){$fields[$name].Enabled=$false}}}
$integrated=[Windows.Forms.CheckBox]::new();$integrated.Text='ورود SQL با حساب ویندوز (نیازمند مجوز مناسب)';$integrated.Checked=$true;$integrated.Dock='Fill';$grid.RowStyles.Add([Windows.Forms.RowStyle]::new('Absolute',36));$grid.Controls.Add($integrated,0,$script:row);$grid.SetColumnSpan($integrated,2);$script:row++
$trust=[Windows.Forms.CheckBox]::new();$trust.Text='گواهی محلی SQL Server را صریحاً می‌پذیرم؛ فقط برای اتصال مورداعتماد';$trust.Dock='Fill';$grid.RowStyles.Add([Windows.Forms.RowStyle]::new('Absolute',40));$grid.Controls.Add($trust,0,$script:row);$grid.SetColumnSpan($trust,2);$script:row++
$license=[Windows.Forms.CheckBox]::new();$license.Text='شرایط نصب پیش‌نیازهای Microsoft را می‌پذیرم؛ از اطلاعات موجود نسخهٔ پشتیبان دارم.';$license.Dock='Fill';$grid.RowStyles.Add([Windows.Forms.RowStyle]::new('Absolute',44));$grid.Controls.Add($license,0,$script:row);$grid.SetColumnSpan($license,2);$script:row++
$sql=[Windows.Forms.Button]::new();$sql.Text='نصب SQL Server Express با راهنمای Microsoft';$sql.Dock='Fill';$grid.RowStyles.Add([Windows.Forms.RowStyle]::new('Absolute',42));$grid.Controls.Add($sql,0,$script:row);$grid.SetColumnSpan($sql,2)
$sql.Add_Click({try{if(-not $license.Checked){throw 'ابتدا شرایط نصب را تأیید کنید.'};$file=Join-Path $PackageRoot 'Prerequisites/sql-express.exe';if((Get-AuthenticodeSignature $file).Status -ne 'Valid'){throw 'امضای نصب‌کننده معتبر نیست.'};Start-Process $file -Wait}catch{[Windows.Forms.MessageBox]::Show($_.Exception.Message,'نصب SQL')}})
$bottom=[Windows.Forms.FlowLayoutPanel]::new();$bottom.Dock='Fill';$bottom.Padding=[Windows.Forms.Padding]::new(14);$layout.Controls.Add($bottom,0,2)
$run=[Windows.Forms.Button]::new();$run.Text='نصب / اعمال نسخه';$run.Size=[Drawing.Size]::new(170,40);$run.BackColor=[Drawing.Color]::FromArgb(79,70,229);$run.ForeColor=[Drawing.Color]::White;$bottom.Controls.Add($run)
$status=[Windows.Forms.Label]::new();$status.AutoSize=$true;$status.MaximumSize=[Drawing.Size]::new(540,0);$status.Text='برای نصب تازه، دیتابیس هم‌نامِ موجود جایگزین نمی‌شود. HTTPS تغییر نمی‌کند.';$bottom.Controls.Add($status)
$script:process=$null;$script:jobRoot=$null
$run.Add_Click({try{
 if(-not $license.Checked){throw 'ابتدا شرایط نصب را تأیید کنید.'}
 $request=@{};foreach($key in $fields.Keys){$request[$key]=$fields[$key].Text};$request.setup_exe=$SetupExe;$request.integrated=$integrated.Checked;$request.trust_sql_certificate=$trust.Checked
 $jobRoot=Join-Path $env:ProgramData ('OfficeAutomation/ServerSetup/'+[guid]::NewGuid().ToString('N'));Protect-ServerDirectory $jobRoot
 $file=Join-Path $jobRoot 'request.bin';$bytes=[Text.Encoding]::UTF8.GetBytes(($request|ConvertTo-Json -Compress));try{[IO.File]::WriteAllBytes($file,[Security.Cryptography.ProtectedData]::Protect($bytes,$null,'LocalMachine'))}finally{[Array]::Clear($bytes,0,$bytes.Length)}
 $script:jobRoot=$jobRoot;$script:purpose='install'
 $arguments='-NoProfile -NonInteractive -ExecutionPolicy Bypass -File "'+(Join-Path $PackageRoot 'Install-Server.ps1')+'" -Request "'+$file+'" -PackageRoot "'+$PackageRoot+'"'
 $script:process=Start-Process powershell.exe -ArgumentList $arguments -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $jobRoot 'out.log') -RedirectStandardError (Join-Path $jobRoot 'error.log')
 $run.Enabled=$false;$sql.Enabled=$false;$check.Enabled=$false;$status.Text='در حال اجرا؛ پنجره را باز نگه دارید. گزارش در پوشهٔ خصوصی نصب ثبت می‌شود.';$timer.Start()
}catch{[Windows.Forms.MessageBox]::Show($_.Exception.Message,'عملیات شروع نشد')}})
$timer=[Windows.Forms.Timer]::new();$timer.Interval=1000
$timer.Add_Tick({if($script:process -and $script:process.HasExited){
 $timer.Stop();$run.Enabled=$true;$sql.Enabled=$true;$check.Enabled=$true
 $exit=$script:process.ExitCode;$script:process.Dispose();$script:process=$null
 if($script:purpose -eq 'update'){
  if($exit -eq 0){try{$result=Get-Content (Join-Path $script:jobRoot 'update.json') -Raw|ConvertFrom-Json;$expected=Join-Path $script:jobRoot 'OfficeAutomation-Server-Setup.exe';if($result.path -ne $expected){throw 'Invalid target'};Start-Process $expected;$form.Close()}catch{$upStatus.Text='بازکردن نصب‌کننده انجام نشد.'}}else{$upStatus.Text='دریافت انجام نشد. دسترسی مخزن، انتشار بسته و ارتباط اینترنت را بررسی کنید.'}
 }elseif($exit -eq 0){$status.Text='نصب انجام شد؛ ورود به سامانه و امکانات اصلی را بررسی کنید.'}else{$status.Text='نصب کامل نشد. گزارش: '+(Join-Path $script:jobRoot 'error.log')}
}})
$form.Add_FormClosing({param($sender,$event)if($script:process -and -not $script:process.HasExited){$event.Cancel=$true;[Windows.Forms.MessageBox]::Show('تا پایان نصب صبر کنید.','نصب در حال اجرا')}})
$upFlow=[Windows.Forms.FlowLayoutPanel]::new();$upFlow.Dock='Fill';$upFlow.FlowDirection='TopDown';$upFlow.Padding=[Windows.Forms.Padding]::new(22);$updates.Controls.Add($upFlow)
$help=[Windows.Forms.Label]::new();$help.Text='نسخهٔ پایدار از GitHub دریافت می‌شود. برای مخزن خصوصی، توکن فقط‌خواندنی Contents لازم است. توکن ذخیره نمی‌شود.';$help.Size=[Drawing.Size]::new(620,75);$upFlow.Controls.Add($help)
$token=[Windows.Forms.TextBox]::new();$token.Width=520;$token.UseSystemPasswordChar=$true;$token.RightToLeft='No';$upFlow.Controls.Add($token)
$check=[Windows.Forms.Button]::new();$check.Text='بررسی و دریافت نسخهٔ پایدار';$check.Size=[Drawing.Size]::new(280,44);$upFlow.Controls.Add($check)
$upStatus=[Windows.Forms.Label]::new();$upStatus.Size=[Drawing.Size]::new(620,120);$upFlow.Controls.Add($upStatus)
$check.Add_Click({try{
 if([Windows.Forms.MessageBox]::Show('آخرین نسخهٔ پایدار دریافت و نصب‌کنندهٔ آن باز شود؟','دریافت نسخه','YesNo') -ne 'Yes'){return}
 $job=Join-Path $env:ProgramData ('OfficeAutomation/ServerSetup/'+[guid]::NewGuid().ToString('N'));Protect-ServerDirectory $job
 $file=Join-Path $job 'request.bin';$bytes=[Text.Encoding]::UTF8.GetBytes((@{token=$token.Text}|ConvertTo-Json -Compress))
 try{[IO.File]::WriteAllBytes($file,[Security.Cryptography.ProtectedData]::Protect($bytes,$null,'LocalMachine'))}finally{[Array]::Clear($bytes,0,$bytes.Length);$token.Clear()}
 $script:jobRoot=$job;$script:purpose='update'
 $arguments='-NoProfile -NonInteractive -ExecutionPolicy Bypass -File "'+(Join-Path $PackageRoot 'Get-Update.ps1')+'" -Request "'+$file+'" -PackageRoot "'+$PackageRoot+'"'
 $script:process=Start-Process powershell.exe -ArgumentList $arguments -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $job 'out.log') -RedirectStandardError (Join-Path $job 'error.log')
 $check.Enabled=$false;$run.Enabled=$false;$sql.Enabled=$false;$check.Enabled=$false;$upStatus.Text='در حال دریافت و بررسی نسخه؛ پنجره پاسخ‌گو می‌ماند.';$timer.Start()
}catch{$check.Enabled=$true;$run.Enabled=$true;$sql.Enabled=$true;$upStatus.Text='دریافت نسخه شروع نشد.'}})
if($PreviewFile){$form.ShowInTaskbar=$false;$form.Opacity=0;$form.Show();[Windows.Forms.Application]::DoEvents();$form.PerformLayout();$bitmap=[Drawing.Bitmap]::new($form.Width,$form.Height);try{$form.DrawToBitmap($bitmap,[Drawing.Rectangle]::new(0,0,$form.Width,$form.Height));$bitmap.Save($PreviewFile,[Drawing.Imaging.ImageFormat]::Png)}finally{$bitmap.Dispose();$form.Dispose()}}else{[Windows.Forms.Application]::Run($form)}