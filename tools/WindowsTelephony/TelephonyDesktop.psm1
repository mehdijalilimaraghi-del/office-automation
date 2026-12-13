#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyOperations.psm1') -DisableNameChecking
Add-Type -AssemblyName System.Windows.Forms
Add-Type -AssemblyName System.Drawing
[Windows.Forms.Application]::EnableVisualStyles()
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyLineRuntime.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyFaxDispatch.psm1') -DisableNameChecking
if(-not ('OfficeAutomation.Telephony.DesktopFont' -as [type])){Add-Type -Path (Join-Path $PSScriptRoot 'DesktopFont.cs') -ReferencedAssemblies System.Drawing}
[OfficeAutomation.Telephony.DesktopFont]::Load((Join-Path $PSScriptRoot 'Fonts/Vazirmatn-Regular.ttf'))
[OfficeAutomation.Telephony.DesktopFont]::SetApplicationIdentity('OfficeAutomation.Telephony')
Import-Module (Join-Path $PSScriptRoot 'TelephonyLocalSettings.psm1') -DisableNameChecking
$script:Desktop=$null;$script:PairUi=$null
function Get-TelephonyDesktopMessage([string]$Code) {
 $messages=@{
  pairing_rejected='کد اتصال معتبر نیست یا اعتبار آن تمام شده است. از اتوماسیون کد جدید بگیرید.'
  connection_missing='ابتدا این کامپیوتر را به اتوماسیون متصل کنید.'
  connection_revoked='دسترسی این کامپیوتر لغو شده است؛ کد اتصال جدید لازم است.'
  connection_failed='ارتباط با اتوماسیون برقرار نشد. آدرس سامانه، شبکه و گواهی ارتباط را بررسی کنید.'
  invalid_server_url='آدرس کامل سامانه را به صورت HTTP یا HTTPS وارد کنید.'
  invalid_pairing_code='کد اتصال را کامل و بدون فاصله وارد کنید.'
  configuration_not_ready='ابتدا داخلی‌ها و راهنمای صوتی را در اتوماسیون تنظیم کنید؛ سپس دوباره تلاش کنید.'
  configuration_agent_upgrade_required='برای دریافت پیام راهنمای فکس، برنامهٔ ویندوز را به نسخهٔ جدید به‌روز کنید.'
  configuration_busy='یک مکالمه در جریان است؛ تنظیمات پس از پایان تماس اعمال می‌شوند.'
  configuration_shutdown_pending='مرکز تلفن در حال پایان‌دادن به کار جاری است؛ تغییرات هنوز اعمال نشده‌اند.'
  configuration_hash_mismatch='فایل تنظیمات کامل یا معتبر نیست؛ دریافت مجدد لازم است.'
  configuration_package_invalid='قالب تنظیمات معتبر نیست؛ نسخه برنامه و تنظیمات اتوماسیون را بررسی کنید.'
  configuration_destination_invalid='مقصد تماس معتبر نیست؛ مسیر تماس را در اتوماسیون اصلاح کنید.'
  configuration_other_process_running='مرکز تلفن دیگری روی این کامپیوتر فعال است؛ تنظیمات آن تغییر نکرد.'
  configuration_service_active='سرویس دیگری از مرکز تلفن فعال است؛ برای جلوگیری از تداخل، تغییرات اعمال نشد.'
  configuration_apply_failed='اعمال تنظیمات کامل نشد؛ پیش از ادامه، وضعیت مرکز تلفن و گزارش خطا را بررسی کنید.'
  configuration_process_identity_changed='هویت مرکز تلفن با پروفایل فعلی مطابق نیست؛ هیچ فرایندی متوقف نشد.'
 }
 if($messages.ContainsKey($Code)){return $messages[$Code]}
 return 'عملیات کامل نشد؛ اتصال سامانه و وضعیت مرکز تلفن را بررسی کنید.'
}
function Request-TelephonyDesktopHistory([string]$Stamp,[switch]$Local){
 $desktop=$script:Desktop
 if(-not $desktop -or -not $Stamp -or $Stamp -eq $desktop.historyStamp -or $desktop.operation -or $desktop.run.wantClose -or $desktop.run.desktopBusy){return $false}
 if(-not $Local -and -not $desktop.metadata.connected){return $false}
 $desktop.operation=Start-TelephonyDesktopOperation $(if($Local){'History'}else{'DeliverHistory'}) @{DataRoot=$desktop.data;LabRoot=$desktop.lab}
 $desktop.historyStamp=$Stamp
 return $true
}
function Show-TelephonyConnectionDialog {
 [CmdletBinding()]param([Windows.Forms.Form]$Owner,[string]$DataRoot,[string]$LabRoot,[string]$EngineDirectory,[switch]$Initialize)
 $metadata=Get-TelephonyConnection -DataRoot $DataRoot
 $window=[Windows.Forms.Form]::new();$window.Text='اتصال تلفن سازمانی به اتوماسیون';$window.Size=[Drawing.Size]::new(760,510);$window.MinimumSize=[Drawing.Size]::new(620,460);$window.StartPosition='CenterScreen';$window.RightToLeft='Yes';$window.RightToLeftLayout=$true;$window.Font=[OfficeAutomation.Telephony.DesktopFont]::Create(11,[Drawing.FontStyle]::Regular);$window.BackColor=[Drawing.Color]::White
 $layout=[Windows.Forms.TableLayoutPanel]::new();$layout.Dock='Fill';$layout.Padding=[Windows.Forms.Padding]::new(24);$layout.ColumnCount=1;$layout.RowCount=7
 foreach($height in @(90,28,44,28,44,95,55)){[void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,$height))}
 $intro=[Windows.Forms.Label]::new();$intro.Dock='Fill';$intro.Text='در اتوماسیون، بخش «تلفن سازمانی ← اتصال کامپیوتر» را باز کنید و کد اتصال بگیرید. این کد فقط یک بار استفاده می‌شود. رمز داخلی‌ها تغییر نمی‌کند.'
 $serverLabel=[Windows.Forms.Label]::new();$serverLabel.Text='آدرس سامانه اتوماسیون';$serverLabel.Dock='Fill'
 $server=[Windows.Forms.TextBox]::new();$server.Dock='Fill';$server.RightToLeft='No';$server.Text=if($metadata.connected){$metadata.server_url}else{'https://'}
 $codeLabel=[Windows.Forms.Label]::new();$codeLabel.Text='کد یک‌بارمصرف اتصال';$codeLabel.Dock='Fill'
 $code=[Windows.Forms.TextBox]::new();$code.Dock='Fill';$code.RightToLeft='No';$code.MaxLength=64;$code.Font=[Drawing.Font]::new('Consolas',10)
 $message=[Windows.Forms.Label]::new();$message.Dock='Fill';$message.Text=if($metadata.connected){'اتصال قبلی موجود است؛ برای ادامه با همان اتصال، کد را خالی بگذارید. برای اتصال جدید، کد تازه وارد کنید.'}else{'پس از وارد کردن آدرس و کد، «اتصال» را بزنید. تأیید گواهی HTTPS ویندوز غیرفعال نمی‌شود.'}
 $buttons=[Windows.Forms.FlowLayoutPanel]::new();$buttons.Dock='Fill'
 $connect=[Windows.Forms.Button]::new();$connect.Text='اتصال و ادامه';$connect.Size=[Drawing.Size]::new(170,42);$connect.BackColor=[Drawing.Color]::FromArgb(67,56,202);$connect.ForeColor=[Drawing.Color]::White;$connect.FlatStyle='Flat'
 $cancel=[Windows.Forms.Button]::new();$cancel.Text='انصراف';$cancel.Size=[Drawing.Size]::new(110,42);$cancel.Add_Click({if(-not $script:PairUi.operation){$script:PairUi.window.Close()}})
 [void]$buttons.Controls.Add($connect);[void]$buttons.Controls.Add($cancel)
 foreach($control in @($intro,$serverLabel,$server,$codeLabel,$code,$message,$buttons)){[void]$layout.Controls.Add($control)}
 [void]$window.Controls.Add($layout);$window.AcceptButton=$connect
 $timer=[Windows.Forms.Timer]::new();$timer.Interval=200
 $script:PairUi=@{window=$window;server=$server;code=$code;message=$message;connect=$connect;cancel=$cancel;operation=$null;success=$false;timer=$timer;data=$DataRoot;lab=$LabRoot;engine=$EngineDirectory;initialize=[bool]$Initialize}
 $connect.Add_Click({
  $ui=$script:PairUi
  if($ui.operation){return}
  if($ui.server.Text -notmatch '^https?://'){$ui.message.Text='آدرس کامل سامانه را وارد کنید.';return}
  if($ui.code.Text.Trim() -and $ui.code.Text.Trim() -notmatch '\A[a-f0-9]{64}\z'){$ui.message.Text='کد اتصال باید کامل و بدون فاصله باشد.';return}
  try{
   $ui.connect.Enabled=$false;$ui.cancel.Enabled=$false;$ui.server.Enabled=$false;$ui.code.Enabled=$false;$ui.message.Text='در حال اتصال و بررسی تنظیمات…'
   $ui.operation=Start-TelephonyDesktopOperation 'Connect' @{ServerUrl=$ui.server.Text.Trim();PairingCode=$ui.code.Text.Trim();DataRoot=$ui.data;LabRoot=$ui.lab;EngineDirectory=$ui.engine;Initialize=$ui.initialize}
   $ui.timer.Start()
  }catch{$ui.message.Text=Get-TelephonyDesktopMessage 'connection_failed';$ui.connect.Enabled=$true;$ui.cancel.Enabled=$true;$ui.server.Enabled=$true;$ui.code.Enabled=$true}
 })
 $timer.Add_Tick({
  $ui=$script:PairUi;if(-not $ui.operation){return}
  if(-not $ui.operation.handle.IsCompleted){return}
  $result=Receive-TelephonyDesktopOperation $ui.operation;$ui.operation=$null;$ui.timer.Stop()
  if($result.paired){$ui.code.Text=''}
  $ui.connect.Enabled=$true;$ui.cancel.Enabled=$true;$ui.server.Enabled=$true;$ui.code.Enabled=$true
  if($result.success){$ui.success=$true;$ui.window.DialogResult='OK';$ui.window.Close()}
  else{$ui.message.Text=Get-TelephonyDesktopMessage $result.error_code}
 })
 $window.Add_FormClosing({param($sender,$event) if($script:PairUi.operation){$event.Cancel=$true;$script:PairUi.message.Text='در حال پایان عملیات اتصال؛ لطفاً صبر کنید.'}})
 try{if($Owner){[void]$window.ShowDialog($Owner)}else{[void]$window.ShowDialog()};return [bool]$script:PairUi.success}
 finally{$timer.Stop();$timer.Dispose();$window.Dispose();$script:PairUi=$null}
}
function Release-TelephonyDesktopPortLock {
 $run=$script:Desktop.run
 if($run.mutex){try{$run.mutex.ReleaseMutex()}finally{$run.mutex.Dispose();$run.mutex=$null}}
}
function Start-TelephonyDesktopApply {
 [CmdletBinding()]param([switch]$Resume)
 $desktop=$script:Desktop;if(-not $desktop -or $desktop.operation){return}
 $run=$desktop.run
 if($run.lastResult -and -not $run.lastResult.CleanupConfirmed){$desktop.status.Text='آزادشدن مودم تأیید نشده است؛ پیش از اعمال تنظیمات وضعیت خط را بررسی کنید.';return}
 $run.desktopBusy=$true;if($Resume){$run.resumePending=$true};$run.autoResumeAfterConfig=[bool]$run.resumePending;$desktop.stop.Enabled=[bool]$run.resumePending;$run.nextStart=$null;$desktop.start.Enabled=$false;$desktop.connect.Enabled=$false;$desktop.apply.Enabled=$false
 $desktop.status.Text='در حال اعمال تنظیمات در زمان بیکاری؛ لطفاً صبر کنید.'
 $desktop.operation=Start-TelephonyDesktopOperation 'Apply' @{DataRoot=$desktop.data;LabRoot=$desktop.lab;EngineDirectory=$desktop.engine}
}
function Request-TelephonyDesktopApply {
 $desktop=$script:Desktop;if(-not $desktop -or $desktop.operation){return}
 $run=$desktop.run
 if(-not $desktop.syncConfirmed -or -not (Test-TelephonyAutomationAvailable (Get-TelephonyConnection -DataRoot $desktop.data))){$desktop.status.Text='سرور در دسترس نیست؛ پاسخ‌گویی با تنظیمات قبلی ادامه دارد و اتصال دوباره بررسی می‌شود.';return}
 if($run.line -and ($run.line.pending -or $run.line.startingOutgoing -or ($run.line.direction -eq 'outgoing' -and $run.session -and -not $run.session.Completed))){$desktop.status.Text='خط در حال آماده‌سازی یا اجرای تماس خروجی است؛ تنظیمات منتظر می‌مانند.';return}
 if($run.session -and $run.session.Completed -and -not $run.finished){$run.pauseForConfiguration=$true;$run.autoResumeAfterConfig=(-not $run.stopping);return}
 if($desktop.pbx -and $desktop.pbx.active_calls -gt 0){$desktop.status.Text='تنظیمات پس از پایان تماس‌ها اعمال می‌شوند.';return}
 if($run.session -and -not $run.session.Completed){
  if($run.session.Progress -ne 'waiting_ring'){$desktop.status.Text='تنظیمات جدید پس از پایان تماس اعمال می‌شوند.';return}
  $run.pauseForConfiguration=$true;$run.autoResumeAfterConfig=$true;$run.session.RequestIdlePause()
  $desktop.status.Text='در حال آزادسازی مودم برای اعمال تنظیمات…'
 }else{Start-TelephonyDesktopApply -Resume:([bool]$run.nextStart -or [bool]$run.resumePending)}
}

function Initialize-TelephonyDesktop {
 [CmdletBinding()]param([Windows.Forms.Form]$Form,[Windows.Forms.TableLayoutPanel]$Layout,[hashtable]$Run,[Windows.Forms.Button]$Start,[Windows.Forms.Button]$Stop,[Windows.Forms.CheckBox]$Consent,[Windows.Forms.Label]$DestinationLabel,[string]$LabRoot,[string]$EngineDirectory,[string]$DataRoot)
 $appFile=Join-Path $PSScriptRoot 'OfficeAutomation.Telephony.exe';$appVersion=if(Test-Path -LiteralPath $appFile){[Diagnostics.FileVersionInfo]::GetVersionInfo($appFile).ProductVersion}else{'نسخه توسعه'};$Form.Text='تلفن سازمانی — '+[char]0x200e+$appVersion+[char]0x200e;if(Test-Path -LiteralPath $appFile){$Form.Icon=[Drawing.Icon]::ExtractAssociatedIcon($appFile)};$Form.Size=[Drawing.Size]::new(860,730);$Form.Font=[OfficeAutomation.Telephony.DesktopFont]::Create(11,[Drawing.FontStyle]::Regular);$Form.BackColor=[Drawing.Color]::FromArgb(248,250,252)
 $panel=[Windows.Forms.TableLayoutPanel]::new();$panel.Dock='Fill';$panel.RowCount=2;$panel.ColumnCount=1
 [void]$panel.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,55));[void]$panel.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Percent,100))
 $status=[Windows.Forms.Label]::new();$status.Dock='Fill';$status.Text='در حال بررسی اتصال به اتوماسیون…';$status.ForeColor=[Drawing.Color]::FromArgb(49,46,129)
 $buttons=[Windows.Forms.FlowLayoutPanel]::new();$buttons.Dock='Fill';$buttons.AutoScroll=$true
 $connect=[Windows.Forms.Button]::new();$connect.Text='اتصال به اتوماسیون';$connect.Size=[Drawing.Size]::new(175,40)
 $sync=[Windows.Forms.Button]::new();$sync.Text='دریافت تنظیمات';$sync.Size=[Drawing.Size]::new(145,40)
 $apply=[Windows.Forms.Button]::new();$apply.Text='اعمال تنظیمات';$apply.Size=[Drawing.Size]::new(145,40)
 $settings=[Windows.Forms.Button]::new();$settings.Text='مدیریت داخلی‌ها';$settings.Size=[Drawing.Size]::new(155,40)
 $ivr=[Windows.Forms.Button]::new();$ivr.Text='پیام و سناریوی تماس';$ivr.Size=[Drawing.Size]::new(175,40)
 $historyButton=[Windows.Forms.Button]::new();$historyButton.Text='سوابق تماس';$historyButton.Name='callHistory';$historyButton.Size=[Drawing.Size]::new(145,40)
 foreach($button in @($connect,$sync,$apply,$settings,$ivr)){[void]$buttons.Controls.Add($button)}
 [void]$buttons.Controls.Add($historyButton)
 $historyButton.Add_Click({Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -DisableNameChecking;Show-TelephonyCallHistory -Owner $script:Desktop.form -LabRoot $script:Desktop.lab})
 $faxButton=[Windows.Forms.Button]::new();$faxButton.Text='صندوق فکس';$faxButton.Name='faxInbox';$faxButton.Size=[Drawing.Size]::new(145,40);[void]$buttons.Controls.Add($faxButton)
 $faxButton.Add_Click({Import-Module (Join-Path $PSScriptRoot 'TelephonyFax.psm1') -DisableNameChecking;Show-TelephonyFaxHistory -Owner $script:Desktop.form -LabRoot $script:Desktop.lab})
 $sendFax=[Windows.Forms.Button]::new();$sendFax.Text='ارسال فکس';$sendFax.Name='sendFax';$sendFax.Size=[Drawing.Size]::new(145,40);[void]$buttons.Controls.Add($sendFax)
 $sendFax.Add_Click({
  $d=$script:Desktop
  if($d.source -eq 'automation'){Open-TelephonyDesktopPage 'faxes/dispatch';return}
  if(-not $d.run.profile.fax -or -not $d.run.profile.fax.enabled){$d.status.Text='ابتدا فکس را در تنظیمات مستقل فعال کنید.';return}
  Show-TelephonyFaxCompose -Owner $d.form -LabRoot $d.lab -CanResolve:((-not $d.run.session -or $d.run.session.Completed) -and -not $d.run.line.blocked)
 })
 [void]$panel.Controls.Add($status);[void]$panel.Controls.Add($buttons)
 [void]$Layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,220));$Layout.RowCount++;[void]$Layout.Controls.Add($panel,0,($Layout.RowCount-1))
 $timer=[Windows.Forms.Timer]::new();$timer.Interval=500
 if('OfficeAutomation.Telephony.Diagnostics.TelephonyLineArbiter' -as [type]){Initialize-TelephonyLineRuntime $Run $Run.profile}
 $Run.desktopBusy=$false;$Run.resumePending=$false;$Run.pauseForConfiguration=$false;$Run.autoResumeAfterConfig=$false;$Run.lastResult=$null
 $script:Desktop=@{form=$Form;run=$Run;status=$status;connect=$connect;sync=$sync;apply=$apply;start=$Start;stop=$Stop;consent=$Consent;timer=$timer;operation=$null;presenceOperation=$null;presenceAt=[datetime]::MinValue;pbx=$null;blockedRevision=$null;data=$DataRoot;lab=$LabRoot;engine=$EngineDirectory;nextSync=[datetime]::UtcNow;historyStamp=$null;metadata=$null;pairingOpen=$false;retryAt=[datetime]::MinValue;source='local';settings=$settings;ivr=$ivr;destinationLabel=$DestinationLabel}
 $sourceFile=Join-Path $LabRoot 'desktop-source.txt'
 if((Test-Path -LiteralPath $sourceFile) -and [IO.File]::ReadAllText($sourceFile).Trim() -eq 'automation'){$script:Desktop.source='automation'}
 $standalone=[Windows.Forms.Button]::new();$standalone.Text='حالت مستقل';$standalone.Size=[Drawing.Size]::new(145,40)
 [void]$buttons.Controls.Add($standalone)
 $standalone.Add_Click({
  $d=$script:Desktop;if($d.operation){$d.status.Text='ابتدا منتظر پایان عملیات تنظیمات بمانید.';return}
  $d.source='local';[IO.File]::WriteAllText((Join-Path $d.lab 'desktop-source.txt'),'local')
  if($d.run.sip){Set-TelephonyIncomingIdentity $d.run.sip}
  $d.status.Text='حالت مستقل فعال است؛ اتصال به اتوماسیون لازم نیست.'
 })
 $local=[Windows.Forms.Button]::new();$local.Text='مدیریت داخلی‌ها و تماس';$local.Size=[Drawing.Size]::new(200,40)
 [void]$buttons.Controls.Add($local)
 $local.Add_Click({
  $d=$script:Desktop
  if($d.source -ne 'local'){$d.status.Text='برای ویرایش محلی ابتدا «حالت مستقل» را انتخاب کنید.';return}
  if($d.operation -or ($d.run.session -and -not $d.run.session.Completed) -or ($d.run.session -and -not $d.run.finished)){$d.status.Text='پاسخ‌گویی را متوقف کنید و پس از پایان تماس، تنظیمات را باز کنید.';return}
  $d.pairingOpen=$true
  try{if(Show-TelephonyLocalSettings -Owner $d.form -LabRoot $d.lab -EngineDirectory $d.engine -DataRoot $d.data){
   $d.run.profile=Read-PbxLabState $d.lab
   Update-TelephonyLineProfile $d.run $d.run.profile
   if($d.destinationLabel){$d.destinationLabel.Text='مقصد تماس: '+$d.run.profile.modem_gateway.destination+'     |     مرکز تلفن: '+$d.run.profile.bind_address}
  }}
  finally{$d.pairingOpen=$false}
 })
 $accounts=[Windows.Forms.Button]::new();$accounts.Text='نام کاربری و رمز داخلی‌ها';$accounts.Size=[Drawing.Size]::new(210,40);[void]$buttons.Controls.Add($accounts)
 $accounts.Add_Click({$d=$script:Desktop;Show-TelephonyLocalAccounts -Owner $d.form -LabRoot $d.lab})
 $help=[Windows.Forms.Button]::new();$help.Text='راهنمای استفاده';$help.Name='userGuide';$help.Size=[Drawing.Size]::new(145,40);[void]$buttons.Controls.Add($help)
 $help.Add_Click({$path=Join-Path $PSScriptRoot 'USER-GUIDE.fa.html';if(Test-Path -LiteralPath $path){$open=[Diagnostics.ProcessStartInfo]::new($path);$open.UseShellExecute=$true;[void][Diagnostics.Process]::Start($open)}})
 foreach($button in $buttons.Controls){$button.FlatStyle='Flat';$button.FlatAppearance.BorderColor=[Drawing.Color]::FromArgb(203,213,225);$button.BackColor=[Drawing.Color]::White;$button.ForeColor=[Drawing.Color]::FromArgb(30,41,59);$button.Cursor='Hand';$button.Margin=[Windows.Forms.Padding]::new(5)}
 if($script:Desktop.source -eq 'local'){$status.Text='حالت مستقل — تنظیمات روی همین کامپیوتر مدیریت می‌شوند.'}
 $script:Desktop.local=$local;$script:Desktop.accounts=$accounts;$script:Desktop.standalone=$standalone
 foreach($button in @($sync,$apply,$settings,$ivr)){$button.Visible=($script:Desktop.source -eq 'automation')}
 $standalone.Visible=($script:Desktop.source -eq 'automation')
 $connect.Add_Click({
  $desktop=$script:Desktop;if($desktop.operation){return}
  $desktop.pairingOpen=$true
  try{if(Show-TelephonyConnectionDialog -Owner $desktop.form -DataRoot $desktop.data -LabRoot $desktop.lab -EngineDirectory $desktop.engine){$desktop.source='automation';[IO.File]::WriteAllText((Join-Path $desktop.lab 'desktop-source.txt'),'automation');if($desktop.run.sip){Set-TelephonyIncomingIdentity $desktop.run.sip};$desktop.nextSync=[datetime]::UtcNow}}
  finally{$desktop.pairingOpen=$false}
 })
 $sync.Add_Click({$script:Desktop.nextSync=[datetime]::UtcNow})
 $apply.Add_Click({Request-TelephonyDesktopApply})
 $settings.Add_Click({Open-TelephonyDesktopPage 'extensions'})
 $ivr.Add_Click({Open-TelephonyDesktopPage 'ivr'})
 $timer.Add_Tick({
  $desktop=$script:Desktop;if(-not $desktop -or $desktop.pairingOpen){return}
  $run=$desktop.run
  if($desktop.presenceOperation -and $desktop.presenceOperation.handle.IsCompleted){$null=Receive-TelephonyDesktopOperation $desktop.presenceOperation;$desktop.presenceOperation=$null}
  if(-not $desktop.presenceOperation -and -not $run.wantClose -and -not $run.desktopBusy -and (-not $desktop.operation -or $desktop.operation.action -in @('History','DeliverHistory','Sync')) -and $desktop.source -eq 'automation' -and $desktop.metadata.connected -and [datetime]::UtcNow -ge $desktop.presenceAt){$desktop.presenceAt=[datetime]::UtcNow.AddSeconds(5);$desktop.presenceOperation=Start-TelephonyDesktopOperation 'Presence' @{DataRoot=$desktop.data;LabRoot=$desktop.lab}}
  $historyStamp=Get-TelephonyHistoryStamp -LabRoot $desktop.lab
  if(-not $desktop.operation -or $desktop.operation.action -in @('Sync','History','DeliverHistory','FaxAuthorize')){Update-TelephonyLineRuntime $run $desktop.start}
  foreach($button in @($desktop.sync,$desktop.apply,$desktop.settings,$desktop.ivr,$desktop.standalone)){$button.Visible=($desktop.source -eq 'automation')}
  if($desktop.operation){
   if(-not $desktop.operation.handle.IsCompleted){return}
   $action=$desktop.operation.action;$result=Receive-TelephonyDesktopOperation $desktop.operation;$desktop.operation=$null
   if($action -eq 'Sync'){$desktop.syncConfirmed=[bool]$result.success}
   if($action -eq 'Sync' -and $run.sip -and $run.session -and -not $run.session.Completed -and $run.session.Progress -eq 'waiting_ring'){Set-TelephonyIncomingIdentity $run.sip}
   if($result.connection){$desktop.metadata=$result.connection};if($result.pbx){$desktop.pbx=$result.pbx}
   $desktop.connect.Enabled=$true;$desktop.sync.Enabled=$true
   if($action -eq 'Apply'){
    $run.desktopBusy=$false;$run.pauseForConfiguration=$false;$desktop.retryAt=[datetime]::UtcNow.AddSeconds(15)
    if($result.success){$run.profile=Read-PbxLabState $desktop.lab;Update-TelephonyLineProfile $run $run.profile;$desktop.blockedRevision=$null;$desktop.status.Text='آخرین تنظیمات اتوماسیون روی مرکز تلفن اعمال شد.';$desktop.nextSync=[datetime]::UtcNow}
    else{
     $desktop.status.Text=Get-TelephonyDesktopMessage $result.error_code
     if($result.error_code -notin @('configuration_busy','configuration_shutdown_pending')){$desktop.blockedRevision=$desktop.metadata.state.pending_revision;$run.resumePending=$false}
    }
    if($run.wantClose){$desktop.form.Close();return}
    $canResume=$result.success -or $result.error_code -eq 'configuration_busy'
    if($run.resumePending -and -not $run.stopping -and $canResume){$run.session=$null;$run.finished=$true;$desktop.start.Enabled=$true;$desktop.start.PerformClick();$run.resumePending=$false}
    else{Release-TelephonyDesktopPortLock;$desktop.start.Enabled=$desktop.consent.Checked;$desktop.stop.Enabled=$false}
    $run.autoResumeAfterConfig=$false
   }elseif($action -eq 'FaxAuthorize'){
    $desktop.retryAt=[datetime]::UtcNow.AddSeconds(15)
    $desktop.status.Text=if($result.success){'درخواست فکس تأیید شد؛ پس از آزاد شدن خط ارسال می‌شود.'}else{'تأیید ارسال فکس ممکن نشد؛ درخواست محفوظ است و دوباره بررسی می‌شود.'}
   }elseif(-not $result.success){$desktop.status.Text=Get-TelephonyDesktopMessage $result.error_code}
   elseif($result.connection){
    $desktop.status.Text=if($result.connection.state.pending_revision){'تنظیمات جدید دریافت شد؛ پس از پایان تماس در زمان بیکاری اعمال می‌شوند.'}else{'ارتباط با اتوماسیون برقرار است؛ تنظیمات همگام هستند.'}
   }
   if($run.wantClose -and (-not $run.session -or $run.session.Completed)){$desktop.form.Close();return}
  }
  if($desktop.source -eq 'local'){
   if(Request-TelephonyDesktopHistory -Stamp $historyStamp -Local){return}
   Queue-TelephonyFaxDispatch $run $desktop.start $desktop.data $desktop.lab 'local'
   $desktop.status.Text='حالت مستقل — تنظیمات روی همین کامپیوتر مدیریت می‌شوند.';$desktop.sync.Enabled=$false;$desktop.apply.Enabled=$false
   if([datetime]::UtcNow -ge $desktop.nextSync -and -not $desktop.operation -and -not $run.wantClose){$desktop.nextSync=[datetime]::UtcNow.AddSeconds(15);$desktop.historyStamp=$historyStamp;$desktop.operation=Start-TelephonyDesktopOperation 'History' @{DataRoot=$desktop.data;LabRoot=$desktop.lab}}
   return
  }
  if($run.desktopBusy){return}
  $metadata=Get-TelephonyConnection -DataRoot $desktop.data;$desktop.metadata=$metadata
  $desktop.apply.Enabled=[bool]($desktop.syncConfirmed -and (Test-TelephonyAutomationAvailable $metadata) -and $metadata.state.pending_revision -and -not $desktop.operation)
  $desktop.sync.Enabled=[bool]($metadata.connected -and -not $desktop.operation)
  if(-not $metadata.connected){$desktop.status.Text='این کامپیوتر هنوز به اتوماسیون متصل نشده است.';return}
  if(-not $desktop.operation -and $run.line -and $run.line.incomingDesired -and $run.profile.fax -and $run.profile.fax.enabled -and -not $metadata.state.pending_revision){
   $dispatch=Read-TelephonyFaxDispatch -LabRoot $desktop.lab
   if($dispatch -and $dispatch.status -eq 'authorized'){Queue-TelephonyFaxDispatch $run $desktop.start $desktop.data $desktop.lab}
   elseif($dispatch -and $dispatch.status -in @('prepared','start_requested') -and [datetime]::UtcNow -ge $desktop.retryAt){
    $desktop.operation=Start-TelephonyDesktopOperation 'FaxAuthorize' @{DataRoot=$desktop.data;LabRoot=$desktop.lab};return
   }
  }
  if($desktop.syncConfirmed -and (Test-TelephonyAutomationAvailable $metadata) -and $metadata.state.pending_revision -and $metadata.state.pending_revision -ne $desktop.blockedRevision -and [datetime]::UtcNow -ge $desktop.retryAt -and -not $run.wantClose -and -not $desktop.operation){
   if(-not $run.session -or $run.session.Completed -or $run.session.Progress -eq 'waiting_ring'){Request-TelephonyDesktopApply;if($run.desktopBusy -or $run.pauseForConfiguration){return}}
  }
  if(Request-TelephonyDesktopHistory -Stamp $historyStamp){return}
  if([datetime]::UtcNow -ge $desktop.nextSync -and -not $desktop.operation -and -not $run.wantClose){
   $runtime=if($run.session -and -not $run.session.Completed){if($run.session.Progress -eq 'waiting_ring'){'ready'}else{'busy'}}else{'stopped'}
   $desktop.nextSync=[datetime]::UtcNow.AddSeconds(15);$desktop.connect.Enabled=$false;$desktop.sync.Enabled=$false
   $desktop.historyStamp=$historyStamp
   $desktop.operation=Start-TelephonyDesktopOperation 'Sync' @{DataRoot=$desktop.data;LabRoot=$desktop.lab;EngineDirectory=$desktop.engine;RuntimeState=$runtime}
  }
 })
 $Form.Add_FormClosing({
  param($sender,$event)
  $desktop=$script:Desktop;if($desktop -and $desktop.operation){$event.Cancel=$true;$desktop.run.wantClose=$true;$desktop.run.stopping=$true;$desktop.run.autoResumeAfterConfig=$false;$desktop.run.nextStart=$null;$desktop.status.Text='در حال پایان عملیات و حفظ تنظیمات؛ لطفاً صبر کنید.'}
 })
 $Form.Add_FormClosed({if($script:Desktop){if($script:Desktop.presenceOperation){$script:Desktop.presenceOperation.pipeline.Stop();$script:Desktop.presenceOperation.pipeline.Dispose()};Close-TelephonyLineRuntime $script:Desktop.run;$script:Desktop.timer.Stop();$script:Desktop.timer.Dispose();$script:Desktop=$null}})
 $timer.Start()
}
function Set-TelephonyIncomingIdentity($Sip){
 $desktop=$script:Desktop;if(-not $desktop -or -not $Sip){return}
 try{
  $directory=if($desktop.source -eq 'automation'){Get-TelephonyCallerDirectory -DataRoot $desktop.data}else{$null}
  if($directory){$Sip.SetCallerDirectory($directory.entries,$directory.country_code,[DateTimeOffset]::Parse($directory.expires_at))}
  else{$Sip.SetCallerDirectory([Collections.Generic.Dictionary[string,string]]::new(),'98',[DateTimeOffset]::UtcNow)}
 }catch{ } # Ring arrival can open the dialog between the timer observation and this optional refresh.
}
function Open-TelephonyDesktopPage([ValidateSet('extensions','ivr','faxes/dispatch')][string]$Page) {
 $desktop=$script:Desktop;$metadata=Get-TelephonyConnection -DataRoot $desktop.data
 if(-not $metadata.connected){$desktop.status.Text='ابتدا اتصال به اتوماسیون را برقرار کنید.';return}
 $uri=[uri]::new([uri]$metadata.server_url,('telephony/'+$Page))
 [Diagnostics.Process]::Start([Diagnostics.ProcessStartInfo]::new($uri.AbsoluteUri))|Out-Null
}
Export-ModuleMember -Function Set-TelephonyIncomingIdentity,Show-TelephonyConnectionDialog,Initialize-TelephonyDesktop,Start-TelephonyDesktopApply,Start-TelephonyDesktopOperation,Receive-TelephonyDesktopOperation,Get-TelephonyDesktopMessage
