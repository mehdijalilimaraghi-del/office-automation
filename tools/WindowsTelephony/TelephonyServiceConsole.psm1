#requires -Version 5.1
$ErrorActionPreference='Stop'
$pbxModulePath=Join-Path $PSScriptRoot 'PbxLab.psm1'
if(-not (Test-Path -LiteralPath $pbxModulePath)){$pbxModulePath=Join-Path $PSScriptRoot 'PbxLab/PbxLab.psm1'}
Import-Module $pbxModulePath -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyDesktop.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyLocalSettings.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyFaxDispatch.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyServiceData.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyConfiguration.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyMaintenance.psm1') -DisableNameChecking
function Get-TelephonyServiceRegistration {
 $key='HKLM:\SOFTWARE\OfficeAutomation\Telephony'
 if(Test-Path -LiteralPath $key){return Get-ItemProperty -LiteralPath $key}
 return $null
}
function Read-TelephonyServiceStatus([string]$Root){
 $file=Join-Path $Root 'service-status.json'
 try{$value=[IO.File]::ReadAllText($file)|ConvertFrom-Json;if($value.schema_version -ne 1 -or ([DateTimeOffset]::UtcNow-[DateTimeOffset]::Parse($value.observed_at)).TotalSeconds -gt 6){return $null};return $value}catch{return $null}
}
function Stop-TelephonyServiceSafely([string]$Root){
 $service=Get-Service -Name OfficeAutomationTelephony -ErrorAction Stop
 if($service.Status -eq 'Stopped'){return}
 $status=Read-TelephonyServiceStatus $Root
 if(-not $status -or $status.runtime_state -eq 'busy'){throw 'پیش از توقف، تماس‌ها را پایان دهید و تا آماده‌شدن خط منتظر بمانید.'}
 $lab=Join-Path $Root 'PbxLab'
 if(Test-Path -LiteralPath (Join-Path $lab 'lab-state.json')){
  $profile=Read-PbxLabState $lab
  $calls=$null
  try{$calls=Invoke-PbxLabCommand $profile 'show calls as json'|ConvertFrom-Json}catch{if($status.error_code -notin @('service_configuration_required','service_modem_not_ready')){throw 'بی‌کاربودن مرکز تلفن تأیید نشد؛ وضعیت تماس‌ها را بررسی کنید.'}}
  if($calls -and ($null -eq $calls.row_count -or [int]$calls.row_count -gt 0)){throw 'ابتدا تماس‌های داخلی را پایان دهید.'}
 }
 Request-TelephonyServiceMaintenance $Root
 $service.Stop();$service.WaitForStatus('Stopped',[timespan]::FromSeconds(60))
}
function Initialize-TelephonyServiceProfile($Registration){
 $root=[string]$Registration.StateRoot;$lab=Join-Path $root 'PbxLab'
 if(Test-Path -LiteralPath (Join-Path $lab 'lab-state.json')){return}
 if(Test-Path -LiteralPath $lab){if([IO.Directory]::GetFileSystemEntries($lab).Length){throw 'پوشهٔ تنظیمات قبلی نیاز به بررسی دارد؛ اطلاعات موجود جایگزین نشد.'};[IO.Directory]::Delete($lab)}
 $null=New-PbxLabProfile -Root $lab -BindAddress (Get-PbxLabLocalAddress)
 $config=[IO.File]::ReadAllText((Join-Path $root 'service.json'))|ConvertFrom-Json
 Set-TelephonyServiceAcl $lab $config.owner_sid $config.service_sid
 $profile=Read-PbxLabState $lab;Set-PbxModemGateway -Root $lab -Destination ([string]$profile.accounts[0].extension)
}
function Show-TelephonyServicePresence([Windows.Forms.Form]$Owner,[string]$LabRoot){
 $form=[Windows.Forms.Form]::new();$form.Text='وضعیت داخلی‌ها';$form.Size=[Drawing.Size]::new(720,520);$form.MinimumSize=[Drawing.Size]::new(560,360);$form.StartPosition='CenterParent';$form.RightToLeft='Yes';$form.RightToLeftLayout=$true;$form.Font=[OfficeAutomation.Telephony.DesktopFont]::Create(11,[Drawing.FontStyle]::Regular)
 $list=[Windows.Forms.ListView]::new();$list.Dock='Fill';$list.View='Details';$list.FullRowSelect=$true;$list.GridLines=$false;$list.HeaderStyle='Nonclickable'
 [void]$list.Columns.Add('داخلی',100);[void]$list.Columns.Add('نام شخص / واحد',330);[void]$list.Columns.Add('وضعیت',210);$form.Controls.Add($list)
 $items=@{};$profile=Read-PbxLabState $LabRoot
 foreach($account in $profile.accounts){$item=[Windows.Forms.ListViewItem]::new([string]$account.extension);[void]$item.SubItems.Add($(if($account.caller_display_name){$account.caller_display_name}elseif($account.label){$account.label}else{'داخلی '+$account.extension}));[void]$item.SubItems.Add('وضعیت نامشخص');[void]$list.Items.Add($item);$items[[string]$account.extension]=$item}
 $state=@{operation=$null;next=[datetime]::MinValue};$labels=@{available='متصل';ringing='در حال زنگ‌خوردن';busy='در حال مکالمه';offline='قطع ارتباط';unknown='وضعیت نامشخص'}
 $timer=[Windows.Forms.Timer]::new();$timer.Interval=300
 $timer.Add_Tick({
  if($state.operation -and $state.operation.handle.IsCompleted){$result=Receive-TelephonyDesktopOperation $state.operation;$state.operation=$null;foreach($item in $items.Values){$item.SubItems[2].Text='وضعیت نامشخص'};if($result.success){foreach($entry in $result.presence.extensions){if($items.ContainsKey([string]$entry.number)){$items[[string]$entry.number].SubItems[2].Text=$labels[[string]$entry.state]}}}}
  if(-not $state.operation -and [datetime]::UtcNow -ge $state.next){$state.next=[datetime]::UtcNow.AddSeconds(3);$state.operation=Start-TelephonyDesktopOperation 'LocalPresence' @{LabRoot=$LabRoot}}
 })
 try{$timer.Start();[void]$form.ShowDialog($Owner)}finally{$timer.Stop();$timer.Dispose();if($state.operation){$state.operation.pipeline.Stop();$state.operation.pipeline.Dispose()};$form.Dispose()}
}
function Show-TelephonyServiceConsole {
 [CmdletBinding()]param([switch]$Startup)
 if($Startup){return} # Background reception belongs to SCM; no login-time window is needed.
 $registration=Get-TelephonyServiceRegistration;if(-not $registration){throw 'تنظیمات سرویس نصب‌شده پیدا نشد.'}
 $root=Assert-TelephonyServicePath ([string]$registration.StateRoot);$lab=Join-Path $root 'PbxLab';$data=Join-Path $root 'Connection';$engine=Join-Path $PSScriptRoot 'Engine'
 $mutex=[Threading.Mutex]::new($false,'Local\OfficeAutomation.Telephony.Desktop');$owned=$false;try{$owned=$mutex.WaitOne(0)}catch [Threading.AbandonedMutexException]{$owned=$true}
 if(-not $owned){$mutex.Dispose();return}
 $form=[Windows.Forms.Form]::new();$form.Text='تلفن سازمانی';$form.RightToLeft='Yes';$form.RightToLeftLayout=$true;$form.StartPosition='CenterScreen';$form.AutoScaleMode='Dpi';$form.Font=[OfficeAutomation.Telephony.DesktopFont]::Create(11,[Drawing.FontStyle]::Regular);$form.BackColor=[Drawing.Color]::FromArgb(248,250,252)
 $area=[Windows.Forms.Screen]::PrimaryScreen.WorkingArea;$form.Size=[Drawing.Size]::new([Math]::Min(920,$area.Width-40),[Math]::Min(720,$area.Height-60));$form.MinimumSize=[Drawing.Size]::new(680,500)
 $layout=[Windows.Forms.FlowLayoutPanel]::new();$layout.Dock='Fill';$layout.FlowDirection='TopDown';$layout.WrapContents=$false;$layout.AutoScroll=$true;$layout.Padding=[Windows.Forms.Padding]::new(24);$form.Controls.Add($layout)
 $versionFile=Join-Path $PSScriptRoot 'OfficeAutomation.Telephony.exe';$version=if(Test-Path -LiteralPath $versionFile){[Diagnostics.FileVersionInfo]::GetVersionInfo($versionFile).ProductVersion}else{'نسخهٔ توسعه'}
 if(Test-Path -LiteralPath $versionFile){$form.Icon=[Drawing.Icon]::ExtractAssociatedIcon($versionFile);$form.ShowIcon=$true}
 $title=[Windows.Forms.Label]::new();$title.Text='تلفن سازمانی — '+[char]0x200e+$version+[char]0x200e;$title.Font=[OfficeAutomation.Telephony.DesktopFont]::Create(17,[Drawing.FontStyle]::Bold);$title.Size=[Drawing.Size]::new(820,55);$form.Text=$title.Text;$layout.Controls.Add($title)
 $intro=[Windows.Forms.Label]::new();$intro.Text='پاسخ‌گویی در پس‌زمینه و پیش از ورود به ویندوز اجرا می‌شود. بستن این پنجره تماس‌ها را متوقف نمی‌کند.';$intro.Size=[Drawing.Size]::new(820,65);$intro.ForeColor=[Drawing.Color]::FromArgb(71,85,105);$layout.Controls.Add($intro)
 $status=[Windows.Forms.Label]::new();$status.Size=[Drawing.Size]::new(820,90);$status.Padding=[Windows.Forms.Padding]::new(16);$status.BackColor=[Drawing.Color]::White;$layout.Controls.Add($status)
 $controls=[Windows.Forms.FlowLayoutPanel]::new();$controls.FlowDirection='RightToLeft';$controls.WrapContents=$true;$controls.Size=[Drawing.Size]::new(820,110);$layout.Controls.Add($controls)
 $settings=[Windows.Forms.FlowLayoutPanel]::new();$settings.FlowDirection='RightToLeft';$settings.WrapContents=$true;$settings.Size=[Drawing.Size]::new(820,220);$layout.Controls.Add($settings)
 function Add-ServiceButton($Panel,[string]$Text,[scriptblock]$Action){$button=[Windows.Forms.Button]::new();$button.Text=$Text;$button.Size=[Drawing.Size]::new(245,48);$button.Margin=[Windows.Forms.Padding]::new(5);$button.FlatStyle='Flat';$button.BackColor=[Drawing.Color]::White;$button.ForeColor=[Drawing.Color]::FromArgb(49,46,129);$button.Add_Click($Action);$Panel.Controls.Add($button);return $button}
 $start=Add-ServiceButton $controls 'شروع پاسخ‌گویی' {try{Initialize-TelephonyServiceProfile $registration;Start-Service OfficeAutomationTelephony}catch{[Windows.Forms.MessageBox]::Show($_.Exception.Message,'شروع پاسخ‌گویی ممکن نشد')|Out-Null}}
 $halt=Add-ServiceButton $controls 'توقف پاسخ‌گویی' {try{Stop-TelephonyServiceSafely $root}catch{[Windows.Forms.MessageBox]::Show($_.Exception.Message,'توقف انجام نشد')|Out-Null}}
 $presenceButton=Add-ServiceButton $controls 'وضعیت داخلی‌ها' {try{Show-TelephonyServicePresence $form $lab}catch{[Windows.Forms.MessageBox]::Show('گزارش داخلی‌ها در دسترس نیست؛ آماده‌بودن مرکز تلفن را بررسی کنید.','وضعیت داخلی‌ها')|Out-Null}}
 $null=Add-ServiceButton $settings 'اتصال به اتوماسیون' {try{$resume=(Get-Service OfficeAutomationTelephony).Status -eq 'Running';Stop-TelephonyServiceSafely $root;Initialize-TelephonyServiceProfile $registration;if(Show-TelephonyConnectionDialog -Owner $form -DataRoot $data -LabRoot $lab -EngineDirectory $engine){[IO.File]::WriteAllText((Join-Path $lab 'desktop-source.txt'),'automation');$resume=$true};if($resume){Start-Service OfficeAutomationTelephony}}catch{[Windows.Forms.MessageBox]::Show($_.Exception.Message,'اتصال کامل نشد')|Out-Null}}
 $null=Add-ServiceButton $settings 'مدیریت داخلی‌ها و سناریوها' {try{$sourceFile=Join-Path $lab 'desktop-source.txt';if((Test-Path -LiteralPath $sourceFile) -and [IO.File]::ReadAllText($sourceFile).Trim() -eq 'automation'){$connection=Get-TelephonyConnection -DataRoot $data;$uri=[uri]::new([uri]$connection.server_url,'telephony/scenarios');$open=[Diagnostics.ProcessStartInfo]::new($uri.AbsoluteUri);$open.UseShellExecute=$true;[void][Diagnostics.Process]::Start($open)}else{$resume=(Get-Service OfficeAutomationTelephony).Status -eq 'Running';Stop-TelephonyServiceSafely $root;Initialize-TelephonyServiceProfile $registration;[void](Show-TelephonyLocalSettings -Owner $form -LabRoot $lab -DataRoot $data -EngineDirectory $engine);if($resume){Start-Service OfficeAutomationTelephony}}}catch{[Windows.Forms.MessageBox]::Show($_.Exception.Message,'تنظیمات باز نشد')|Out-Null}}
 $null=Add-ServiceButton $settings 'فعال‌کردن حالت مستقل' {try{$resume=(Get-Service OfficeAutomationTelephony).Status -eq 'Running';Stop-TelephonyServiceSafely $root;Initialize-TelephonyServiceProfile $registration;[IO.File]::WriteAllText((Join-Path $lab 'desktop-source.txt'),'local');if($resume){Start-Service OfficeAutomationTelephony};[Windows.Forms.MessageBox]::Show('حالت مستقل فعال شد. اطلاعات اتصال اتوماسیون محفوظ است.','حالت مستقل')|Out-Null}catch{[Windows.Forms.MessageBox]::Show($_.Exception.Message,'تغییر حالت انجام نشد')|Out-Null}}
 $null=Add-ServiceButton $settings 'نام کاربری و رمز داخلی‌ها' {try{Show-TelephonyLocalAccounts -Owner $form -LabRoot $lab}catch{[Windows.Forms.MessageBox]::Show('ابتدا مرکز تلفن را راه‌اندازی کنید.','حساب داخلی‌ها')|Out-Null}}
 $null=Add-ServiceButton $settings 'سوابق تماس‌ها' {try{Show-TelephonyCallHistory -LabRoot $lab}catch{[Windows.Forms.MessageBox]::Show('سوابق تماس در دسترس نیست.','سوابق تماس')|Out-Null}}
 $null=Add-ServiceButton $settings 'ارسال فکس' {try{$source=Join-Path $lab 'desktop-source.txt';if((Test-Path -LiteralPath $source) -and [IO.File]::ReadAllText($source).Trim() -eq 'automation'){$connection=Get-TelephonyConnection -DataRoot $data;$open=[Diagnostics.ProcessStartInfo]::new(([uri]::new([uri]$connection.server_url,'telephony/faxes/dispatch')).AbsoluteUri);$open.UseShellExecute=$true;[void][Diagnostics.Process]::Start($open)}else{Show-TelephonyFaxCompose -Owner $form -LabRoot $lab -CanResolve}}catch{[Windows.Forms.MessageBox]::Show('ارسال فکس در دسترس نیست؛ تنظیمات فکس را بررسی کنید.','ارسال فکس')|Out-Null}}
 $null=Add-ServiceButton $settings 'راهنمای استفاده' {$open=[Diagnostics.ProcessStartInfo]::new((Join-Path $PSScriptRoot 'USER-GUIDE.fa.html'));$open.UseShellExecute=$true;[void][Diagnostics.Process]::Start($open)}
 $portPanel=[Windows.Forms.FlowLayoutPanel]::new();$portPanel.FlowDirection='RightToLeft';$portPanel.Size=[Drawing.Size]::new(820,70);$layout.Controls.Add($portPanel)
 $portLabel=[Windows.Forms.Label]::new();$portLabel.Text='درگاه مودم';$portLabel.AutoSize=$true;$portLabel.Margin=[Windows.Forms.Padding]::new(8,15,4,0);$portPanel.Controls.Add($portLabel)
 $ports=[Windows.Forms.ComboBox]::new();$ports.DropDownStyle='DropDownList';$ports.Width=170;foreach($port in @([IO.Ports.SerialPort]::GetPortNames()|Sort-Object)){[void]$ports.Items.Add($port)};$portPanel.Controls.Add($ports)
 $configFile=Join-Path $root 'service.json';$configuration=[IO.File]::ReadAllText($configFile)|ConvertFrom-Json;if($ports.Items.Contains([string]$configuration.modem_port)){$ports.SelectedItem=[string]$configuration.modem_port}
 $null=Add-ServiceButton $portPanel 'ذخیره درگاه مودم' {try{if(-not $ports.SelectedItem){throw 'یک درگاه مودم انتخاب کنید.'};$resume=(Get-Service OfficeAutomationTelephony).Status -eq 'Running';Stop-TelephonyServiceSafely $root;$configuration.modem_port=[string]$ports.SelectedItem;& (Get-Module TelephonyHistory) {param($path,$value) Write-TelephonyHistoryJson $path $value} $configFile $configuration;if($resume){Start-Service OfficeAutomationTelephony};[Windows.Forms.MessageBox]::Show('درگاه مودم ذخیره شد.','تنظیمات مودم')|Out-Null}catch{[Windows.Forms.MessageBox]::Show($_.Exception.Message,'ذخیره انجام نشد')|Out-Null}}
 $errors=@{service_configuration_required='ابتدا داخلی‌ها و سناریوی تماس را تنظیم کنید.';service_modem_not_ready='درگاه مودم آماده نیست؛ درگاه درست را انتخاب کنید.';service_startup_waiting='شبکهٔ محلی یا موتور تلفن آماده نیست؛ شروع خودکار دوباره تلاش می‌شود. اتصال به سرور برای پاسخ‌گویی با تنظیمات قبلی لازم نیست.';service_pbx_unavailable='موتور تلفن هنوز آماده نیست؛ شروع خودکار دوباره بررسی می‌شود.';service_line_requires_inspection='آزادشدن خط تأیید نشده است؛ گزارش خط را بررسی کنید.';service_runtime_failed='اجرای پس‌زمینه کامل نشد؛ گزارش سرویس را بررسی کنید.'}
 $timer=[Windows.Forms.Timer]::new();$timer.Interval=1000
 $timer.Add_Tick({try{$service=Get-Service OfficeAutomationTelephony;$record=Read-TelephonyServiceStatus $root;$start.Enabled=$service.Status -eq 'Stopped';$halt.Enabled=$service.Status -eq 'Running';$presenceButton.Enabled=$service.Status -eq 'Running';$status.Text=if($service.Status -eq 'Stopped'){'پاسخ‌گویی متوقف است. «شروع پاسخ‌گویی» را بزنید؛ اگر توقف تکرار شد، گزارش سرویس را بررسی کنید.'}elseif(-not $record){'در حال دریافت وضعیت سرویس…'}elseif($record.runtime_state -eq 'busy'){'خط در حال تماس است؛ پاسخ‌گویی در پس‌زمینه فعال است.'}elseif($record.runtime_state -eq 'ready'){'مرکز تلفن آماده است.'+[Environment]::NewLine+$(if($record.connected){'متصل به اتوماسیون'}elseif($record.automation_mode){'سرور در دسترس نیست؛ پاسخ‌گویی با تنظیمات قبلی فعال است و اتصال خودکار دوباره بررسی می‌شود.'}else{'حالت مستقل'})}elseif($record.error_code -and $errors.ContainsKey([string]$record.error_code)){$errors[[string]$record.error_code]}else{'در حال آماده‌سازی سرویس…'}}catch{$status.Text='وضعیت سرویس در دسترس نیست؛ نصب سرویس را بررسی کنید.'}})
 $fit={$width=[Math]::Max(580,$form.ClientSize.Width-70);foreach($control in @($title,$intro,$status,$controls,$settings,$portPanel)){$control.Width=$width};$columns=[Math]::Max(1,[Math]::Floor($width/255));$controls.Height=[int]([Math]::Ceiling($controls.Controls.Count/$columns)*58+10);$settings.Height=[int]([Math]::Ceiling($settings.Controls.Count/$columns)*58+10)}
 $form.Add_Resize($fit);& $fit
 try{$timer.Start();[void]$form.ShowDialog()}finally{$timer.Stop();$timer.Dispose();$form.Dispose();$mutex.ReleaseMutex();$mutex.Dispose()}
}
Export-ModuleMember -Function Get-TelephonyServiceRegistration,Show-TelephonyServiceConsole
