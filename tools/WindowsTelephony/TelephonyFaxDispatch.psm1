#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyOperations.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'FaxPreparation.psm1') -DisableNameChecking
function Resolve-TelephonyDispatchRoot([string]$LabRoot){
 if(-not $LabRoot){$LabRoot=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/PbxLab'}
 if(-not(Test-Path -LiteralPath (Join-Path $LabRoot 'lab-state.json'))){throw 'fax_profile_missing'}
 return Initialize-TelephonyPrivateDirectory -Path (Join-Path $LabRoot 'storage/fax-jobs')
}
function Read-TelephonyFaxDispatch {
 [CmdletBinding()]param([string]$LabRoot)
 $root=Resolve-TelephonyDispatchRoot $LabRoot;$path=Join-Path $root 'dispatch.json'
 if(-not(Test-Path -LiteralPath $path)){return $null}
 if((Get-Item -LiteralPath $path).Length -gt 16384 -or ([IO.File]::GetAttributes($path) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'fax_dispatch_invalid'}
 return [IO.File]::ReadAllText($path)|ConvertFrom-Json
}
function Receive-TelephonyFaxDispatch {
 [CmdletBinding()]param([string]$DataRoot,[string]$LabRoot)
 $root=Resolve-TelephonyDispatchRoot $LabRoot;$path=Join-Path $root 'dispatch.json';$binding=Get-TelephonyConnectionBinding -DataRoot $DataRoot
 $state=Read-TelephonyFaxDispatch -LabRoot $LabRoot
 if($state -and $state.binding -ne $binding){return [pscustomobject]@{status='different_connection'}}
 if($state -and ($state.origin -eq 'local' -or $state.status -eq 'authorized')){return $state}
 if(-not $state){
  $state=[pscustomobject]@{binding=$binding;claim_key=[guid]::NewGuid().ToString('D');status='claiming';job=$null;attempt_id=[guid]::NewGuid().ToString('D');prepared_sha256=$null;prepared_file=$null}
  Write-TelephonyPrivateJson $path $state
 }
 $response=Invoke-TelephonyFaxJob -DataRoot $DataRoot -Action claim -ClaimKey ([guid]$state.claim_key)
 if(-not $response.job){return $state}
 $job=$response.job
 if([long]$job.id -lt 1 -or $job.public_id -notmatch '\A[a-fA-F0-9-]{36}\z' -or $job.destination_number -notmatch '\A[0-9]{3,20}\z' -or $job.source_sha256 -notmatch '\A[a-f0-9]{64}\z' -or $job.source_kind -notin @('pdf','tif','png','jpg','bmp')){throw 'fax_dispatch_invalid'}
 if($state.job -and [long]$state.job.id -ne [long]$job.id){throw 'fax_dispatch_changed'}
 $state.job=$job
 if($job.status -ne 'preparing'){
  $state.status=if($job.status -eq 'sending' -and $state.status -eq 'start_requested'){'start_requested'}elseif($job.status -eq 'sending' -and $state.status -in @('dialing','sending')){$state.status}elseif($job.status -in @('succeeded','failed','cancelled','reviewed')){'completed'}else{'needs_review'}
  Write-TelephonyPrivateJson $path $state
  if($state.status -eq 'completed'){
   Write-TelephonyPrivateJson (Join-Path $root ('completed-'+([guid]$job.public_id).ToString('D')+'.json')) $state
   Remove-Item -LiteralPath $path -Force
  }
  return $state
 }
 if($state.status -in @('prepared','start_requested')){return $state}
 Write-TelephonyPrivateJson $path $state
 $directory=Initialize-TelephonyPrivateDirectory -Path (Join-Path $root ([string]$job.id))
 $source=Join-Path $directory ('source.'+$job.source_kind);$prepared=Join-Path $directory 'prepared.tif'
 if(-not(Test-Path -LiteralPath $source)){
  $temporary=Join-Path $directory ('download-'+[guid]::NewGuid().ToString('N')+'.new')
  try{
   Invoke-TelephonyFaxJob -DataRoot $DataRoot -Action source -JobId $job.id -ClaimKey ([guid]$state.claim_key) -OutputPath $temporary
   if((Get-Item -LiteralPath $temporary).Length -gt 20MB -or (Get-FileHash -LiteralPath $temporary -Algorithm SHA256).Hash.ToLowerInvariant() -ne $job.source_sha256){throw 'fax_source_hash_mismatch'}
   [IO.File]::Move($temporary,$source)
  }finally{if(Test-Path -LiteralPath $temporary){Remove-Item -LiteralPath $temporary -Force}}
 }
 if(([IO.File]::GetAttributes($source) -band [IO.FileAttributes]::ReparsePoint) -ne 0 -or (Get-FileHash -LiteralPath $source -Algorithm SHA256).Hash.ToLowerInvariant() -ne $job.source_sha256){throw 'fax_source_hash_mismatch'}
 if(-not(Test-Path -LiteralPath $prepared)){$null=ConvertTo-TelephonyFaxTiff -Source $source -Destination $prepared -WorkingDirectory $directory}
 if(([IO.File]::GetAttributes($prepared) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'fax_storage_redirected'}
 $state.prepared_file=Join-Path ([string]$job.id) 'prepared.tif';$state.prepared_sha256=(Get-FileHash -LiteralPath $prepared -Algorithm SHA256).Hash.ToLowerInvariant();$state.status='prepared'
 Write-TelephonyPrivateJson $path $state;return $state
}
function Authorize-TelephonyFaxDispatch {
 [CmdletBinding()]param([string]$DataRoot,[string]$LabRoot)
 $root=Resolve-TelephonyDispatchRoot $LabRoot;$state=Read-TelephonyFaxDispatch -LabRoot $LabRoot
 if(-not $state -or $state.status -notin @('prepared','start_requested') -or $state.binding -ne (Get-TelephonyConnectionBinding -DataRoot $DataRoot)){throw 'fax_dispatch_not_ready'}
 if($state.prepared_file -ne (Join-Path ([string]$state.job.id) 'prepared.tif')){throw 'fax_dispatch_invalid'}
 $prepared=Join-Path $root $state.prepared_file
 if(([IO.File]::GetAttributes($prepared) -band [IO.FileAttributes]::ReparsePoint) -ne 0 -or (Get-FileHash -LiteralPath $prepared -Algorithm SHA256).Hash.ToLowerInvariant() -ne $state.prepared_sha256){throw 'fax_source_hash_mismatch'}
 $state.status='start_requested';Write-TelephonyPrivateJson (Join-Path $root 'dispatch.json') $state
 $response=Invoke-TelephonyFaxJob -DataRoot $DataRoot -Action start -JobId $state.job.id -ClaimKey ([guid]$state.claim_key) -Body @{attempt_id=$state.attempt_id;prepared_sha256=$state.prepared_sha256}
 if($response.job.status -ne 'sending'){throw 'fax_dispatch_not_authorized'}
 $state.status='authorized';Write-TelephonyPrivateJson (Join-Path $root 'dispatch.json') $state
 return $state
}
function Enter-TelephonyFaxDispatch {
 [CmdletBinding()]param([string]$DataRoot,[string]$LabRoot)
 $root=Resolve-TelephonyDispatchRoot $LabRoot;$state=Read-TelephonyFaxDispatch -LabRoot $LabRoot
 if(-not $state -or $state.status -ne 'authorized'){throw 'fax_dispatch_not_ready'}
 if($state.origin -ne 'local' -and $state.binding -ne (Get-TelephonyConnectionBinding -DataRoot $DataRoot)){throw 'fax_dispatch_not_ready'}
 # Persist before touching the modem. A crash after this boundary requires a result/review, never a redial.
 $state.status='dialing';Write-TelephonyPrivateJson (Join-Path $root 'dispatch.json') $state
 return $state
}
function New-TelephonyLocalFaxDispatch {
 [CmdletBinding()]param([string]$LabRoot,[Parameter(Mandatory=$true)][string]$Source,[Parameter(Mandatory=$true)][string]$Number,[Parameter(Mandatory=$true)][string]$Subject,[string]$DestinationExtension='',[ValidateRange(1,60)][int]$ExtensionWaitSeconds=5)
 if($DestinationExtension -and $DestinationExtension -notmatch '\A[0-9*#]{1,20}\z'){throw 'fax_extension_invalid'}
 $root=Resolve-TelephonyDispatchRoot $LabRoot
 if(Read-TelephonyFaxDispatch -LabRoot $LabRoot){throw 'fax_dispatch_already_pending'}
 if($Number -notmatch '\A[0-9]{3,20}\z' -or -not $Subject.Trim() -or $Subject.Length -gt 150){throw 'fax_dispatch_invalid'}
 if(-not(Test-Path -LiteralPath $Source) -or (Get-Item -LiteralPath $Source).Length -gt 20MB){throw 'fax_source_invalid'}
 $extension=[IO.Path]::GetExtension($Source).ToLowerInvariant();if($extension -notin @('.pdf','.tif','.tiff','.png','.jpg','.jpeg','.bmp')){throw 'fax_source_invalid'}
 $id=[guid]::NewGuid().ToString('D');$folder='local-'+$id;$directory=Initialize-TelephonyPrivateDirectory -Path (Join-Path $root $folder)
 $copy=Join-Path $directory ('source'+$extension);Copy-Item -LiteralPath $Source -Destination $copy
 $prepared=Join-Path $directory 'prepared.tif';$null=ConvertTo-TelephonyFaxTiff -Source $copy -Destination $prepared -WorkingDirectory $directory
 $state=[ordered]@{origin='local';binding='';claim_key=$null;status='authorized';job=@{id=$folder;public_id=$id;subject=$Subject.Trim();destination_number=$Number;destination_extension=$DestinationExtension;extension_wait_seconds=$ExtensionWaitSeconds};attempt_id=[guid]::NewGuid().ToString('D');prepared_file=(Join-Path $folder 'prepared.tif');prepared_sha256=(Get-FileHash -LiteralPath $prepared -Algorithm SHA256).Hash.ToLowerInvariant()}
 Write-TelephonyPrivateJson (Join-Path $root 'dispatch.json') $state
 return [pscustomobject]$state
}
function Complete-TelephonyLocalFaxDispatch {
 [CmdletBinding()]param([string]$LabRoot,$Event)
 if(-not $Event.job_id){return}
 $root=Resolve-TelephonyDispatchRoot $LabRoot;$state=Read-TelephonyFaxDispatch -LabRoot $LabRoot
 if(-not $state -or $state.origin -ne 'local' -or [string]$state.job.public_id -ne [string]$Event.job_id){return}
 $state.status=if($Event.success){'succeeded'}else{'failed'}
 Write-TelephonyPrivateJson (Join-Path $root ('completed-'+([guid]$Event.job_id).ToString('D')+'.json')) $state
 Remove-Item -LiteralPath (Join-Path $root 'dispatch.json') -Force
}
function Complete-TelephonyFaxDispatch {
 [CmdletBinding()]param([string]$DataRoot,[string]$LabRoot,$Event,$Acknowledgement)
 if(-not $Event.job_id){return}
 if($Event.job_id -notmatch '\A[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}\z'){throw 'fax_dispatch_result_unmatched'}
 $root=Resolve-TelephonyDispatchRoot $LabRoot;$state=Read-TelephonyFaxDispatch -LabRoot $LabRoot
 $archive=Join-Path $root ('completed-'+([string]$Event.job_id).ToLowerInvariant()+'.json')
 if(( -not $state -or [string]$state.job.public_id -ne [string]$Event.job_id) -and (Test-Path -LiteralPath $archive)){
  if((Get-Item -LiteralPath $archive).Length -gt 16384 -or ([IO.File]::GetAttributes($archive) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'fax_dispatch_invalid'}
  $state=[IO.File]::ReadAllText($archive)|ConvertFrom-Json
 }
 if(-not $state -or -not $state.job -or [string]$state.job.public_id -ne [string]$Event.job_id -or $state.binding -ne (Get-TelephonyConnectionBinding -DataRoot $DataRoot)){throw 'fax_dispatch_result_unmatched'}
 $response=Invoke-TelephonyFaxJob -DataRoot $DataRoot -Action complete -JobId $state.job.id -ClaimKey ([guid]$state.claim_key) -Body @{attempt_id=$state.attempt_id;fax_id=$Acknowledgement.fax_id}
 if($response.job.status -notin @('succeeded','failed')){throw 'fax_dispatch_result_unconfirmed'}
 $state.status='completed';Write-TelephonyPrivateJson $archive $state
 $current=Read-TelephonyFaxDispatch -LabRoot $LabRoot
 if($current -and [string]$current.job.public_id -eq [string]$Event.job_id){Remove-Item -LiteralPath (Join-Path $root 'dispatch.json') -Force}
}
function Close-TelephonyLocalFaxReview {
 [CmdletBinding()]param([string]$LabRoot,[Parameter(Mandatory=$true)][guid]$AttemptId)
 $root=Resolve-TelephonyDispatchRoot $LabRoot;$state=Read-TelephonyFaxDispatch -LabRoot $LabRoot
 if(-not $state -or $state.origin -ne 'local' -or [guid]$state.attempt_id -ne $AttemptId -or $state.status -notin @('dialing','needs_review')){throw 'fax_review_unavailable'}
 $state.status='reviewed';Write-TelephonyPrivateJson (Join-Path $root ('completed-'+([guid]$state.job.public_id).ToString('D')+'.json')) $state
 Remove-Item -LiteralPath (Join-Path $root 'dispatch.json') -Force
}
function Show-TelephonyFaxCompose {
 [CmdletBinding()]param([Windows.Forms.Form]$Owner,[string]$LabRoot,[switch]$CanResolve)
 $form=[Windows.Forms.Form]::new();$form.Text='ارسال فکس مستقل';$form.RightToLeft='Yes';$form.RightToLeftLayout=$true;$form.StartPosition='CenterParent';$form.Size=[Drawing.Size]::new(700,720);$form.MinimumSize=[Drawing.Size]::new(520,420);$form.Font=[OfficeAutomation.Telephony.DesktopFont]::Create(11,[Drawing.FontStyle]::Regular);$form.BackColor=[Drawing.Color]::White
 $area=[Windows.Forms.Screen]::FromControl($Owner).WorkingArea;$form.Size=[Drawing.Size]::new([Math]::Min(700,[int]($area.Width*.94)),[Math]::Min(720,[int]($area.Height*.94)))
 $layout=[Windows.Forms.TableLayoutPanel]::new();$layout.Dock='Fill';$layout.Padding=[Windows.Forms.Padding]::new(24);$layout.ColumnCount=2;$layout.AutoScroll=$true
 [void]$layout.ColumnStyles.Add([Windows.Forms.ColumnStyle]::new([Windows.Forms.SizeType]::Absolute,140));[void]$layout.ColumnStyles.Add([Windows.Forms.ColumnStyle]::new([Windows.Forms.SizeType]::Percent,100))
 foreach($height in @(60,60,60,60,100,100,60)){[void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,$height))}
 $title=[Windows.Forms.TextBox]::new();$title.Dock='Fill';$title.MaxLength=150;$title.Name='faxSubject'
 $number=[Windows.Forms.TextBox]::new();$number.Dock='Fill';$number.MaxLength=20;$number.RightToLeft='No';$number.Name='faxNumber'
 foreach($entry in @(@('عنوان مدرک',$title),@('شماره کامل مقصد',$number))){$row=if($entry[1] -eq $title){0}else{1};$label=[Windows.Forms.Label]::new();$label.Text=$entry[0];$label.Dock='Fill';$layout.Controls.Add($label,0,$row);$layout.Controls.Add($entry[1],1,$row)}
 $destinationExtension=[Windows.Forms.TextBox]::new();$destinationExtension.Dock='Fill';$destinationExtension.MaxLength=20;$destinationExtension.RightToLeft='No';$destinationExtension.Name='faxDestinationExtension'
 $extensionWait=[Windows.Forms.NumericUpDown]::new();$extensionWait.Minimum=1;$extensionWait.Maximum=60;$extensionWait.Value=5;$extensionWait.Dock='Fill';$extensionWait.Name='faxExtensionWait'
 foreach($entry in @(@('داخلی مقصد (اختیاری)',$destinationExtension,2),@('انتظار داخلی؛ ثانیه',$extensionWait,3))){$label=[Windows.Forms.Label]::new();$label.Text=$entry[0];$label.Dock='Fill';$layout.Controls.Add($label,0,[int]$entry[2]);$layout.Controls.Add($entry[1],1,[int]$entry[2])}
 $files=[Windows.Forms.FlowLayoutPanel]::new();$files.Dock='Fill';$path=[Windows.Forms.TextBox]::new();$path.ReadOnly=$true;$path.Width=370;$path.RightToLeft='No';$path.Name='faxSource'
 $browse=[Windows.Forms.Button]::new();$browse.Text='انتخاب PDF یا تصویر';$browse.Size=[Drawing.Size]::new(200,40);$files.Controls.Add($path);$files.Controls.Add($browse);$layout.Controls.Add($files,0,4);$layout.SetColumnSpan($files,2)
 $preview=[Windows.Forms.Button]::new();$preview.Text='مشاهده فایل';$preview.Size=[Drawing.Size]::new(150,40);$files.Controls.Add($preview)
 $preview.Add_Click({try{$path=$script:FaxCompose.path.Text;if([IO.Path]::GetExtension($path).ToLowerInvariant() -notin @('.pdf','.tif','.tiff','.png','.jpg','.jpeg','.bmp') -or -not(Test-Path -LiteralPath $path)){throw 'invalid_document'};$open=[Diagnostics.ProcessStartInfo]::new($path);$open.UseShellExecute=$true;[void][Diagnostics.Process]::Start($open)}catch{$script:FaxCompose.message.Text='ابتدا یک فایل PDF یا تصویر معتبر انتخاب کنید.'}})
 $message=[Windows.Forms.Label]::new();$message.Dock='Fill';$message.Text='شماره را با کد شهر و ارقام انگلیسی، بدون پیش‌شماره داخلی وارد کنید. فایل تا ۲۰ مگابایت و ۱۰۰ صفحه پذیرفته می‌شود. ارسال پس از فعال‌کردن پاسخ‌گویی و آزادشدن خط انجام می‌شود.';$layout.Controls.Add($message,0,5);$layout.SetColumnSpan($message,2)
 $buttons=[Windows.Forms.FlowLayoutPanel]::new();$buttons.Dock='Fill';$send=[Windows.Forms.Button]::new();$send.Text='ثبت برای ارسال';$send.Size=[Drawing.Size]::new(170,42);$send.BackColor=[Drawing.Color]::FromArgb(67,56,202);$send.ForeColor=[Drawing.Color]::White;$send.FlatStyle='Flat';$send.Name='queueFax'
 $close=[Windows.Forms.Button]::new();$close.Text='بستن';$close.Size=[Drawing.Size]::new(100,42);$buttons.Controls.Add($send);$buttons.Controls.Add($close);$layout.Controls.Add($buttons,0,6);$layout.SetColumnSpan($buttons,2);$form.Controls.Add($layout)
 $timer=[Windows.Forms.Timer]::new();$timer.Interval=200;$script:FaxCompose=@{form=$form;root=$LabRoot;number=$number;destinationExtension=$destinationExtension;extensionWait=$extensionWait;title=$title;path=$path;message=$message;send=$send;close=$close;operation=$null;timer=$timer}
 $browse.Add_Click({$dialog=[Windows.Forms.OpenFileDialog]::new();$dialog.Filter='Fax documents|*.pdf;*.tif;*.tiff;*.png;*.jpg;*.jpeg;*.bmp';try{if($dialog.ShowDialog($script:FaxCompose.form) -eq 'OK'){$script:FaxCompose.path.Text=$dialog.FileName}}finally{$dialog.Dispose()}})
 $send.Add_Click({
  $ui=$script:FaxCompose
  if(($ui.destinationExtension.Text -and $ui.destinationExtension.Text -notmatch '\A[0-9*#]{1,20}\z') -or $ui.number.Text.Trim() -notmatch '\A[0-9]{3,20}\z' -or -not $ui.title.Text.Trim() -or -not(Test-Path -LiteralPath $ui.path.Text)){$ui.message.Text='عنوان، شماره معتبر و فایل مدرک را انتخاب کنید.';return}
  $ui.send.Enabled=$false;$ui.close.Enabled=$false;$ui.message.Text='در حال آماده‌سازی فایل؛ تماس‌های جاری ادامه دارند…'
  $ui.operation=Start-TelephonyDesktopOperation 'LocalFaxPrepare' @{LabRoot=$ui.root;FaxSource=$ui.path.Text;FaxNumber=$ui.number.Text.Trim();FaxSubject=$ui.title.Text.Trim();FaxDestinationExtension=$ui.destinationExtension.Text;FaxExtensionWaitSeconds=[int]$ui.extensionWait.Value};$ui.timer.Start()
 })
 $timer.Add_Tick({$ui=$script:FaxCompose;if(-not $ui.operation -or -not $ui.operation.handle.IsCompleted){return};$result=Receive-TelephonyDesktopOperation $ui.operation;$ui.operation=$null;$ui.timer.Stop();$ui.close.Enabled=$true;if($result.success){$ui.message.Text='فکس آمادهٔ ارسال است. نتیجهٔ انتقال در صندوق فکس نمایش داده می‌شود.';$ui.send.Enabled=$false}else{$ui.message.Text='فایل آماده نشد؛ وضعیت صف و قالب فایل را بررسی کنید. فایل اصلی حفظ شده است.';$ui.send.Enabled=$true}})
 $close.Add_Click({$script:FaxCompose.form.Close()});$form.Add_FormClosing({param($sender,$event) if($script:FaxCompose.operation){$event.Cancel=$true}})
 $pending=Read-TelephonyFaxDispatch -LabRoot $LabRoot;if($pending){$send.Enabled=$false;$message.Text=if($pending.status -in @('dialing','sending','needs_review')){'درخواست قبلی شروع شده است؛ نتیجه را در صندوق فکس بررسی کنید. برای جلوگیری از ارسال تکراری، درخواست دیگری ثبت نشد.'}else{'یک درخواست در انتظار آزادشدن خط است. برای ارسال، پاسخ‌گویی را فعال نگه دارید.'}}
 if($CanResolve -and $pending -and $pending.origin -eq 'local' -and $pending.status -in @('dialing','needs_review')){
  $review=[Windows.Forms.Button]::new();$review.Text='پایان بررسی درخواست';$review.Size=[Drawing.Size]::new(210,42);$review.Tag=$pending.attempt_id;$buttons.Controls.Add($review)
  $review.Add_Click({param($sender,$event) $ui=$script:FaxCompose;if([Windows.Forms.MessageBox]::Show($ui.form,'دریافت مدرک را با مقصد بررسی کرده‌اید؟ درخواست بسته می‌شود؛ هیچ ارسال مجددی انجام نمی‌شود.','پایان بررسی فکس','YesNo','Question') -ne 'Yes'){return};try{Close-TelephonyLocalFaxReview -LabRoot $ui.root -AttemptId ([guid]$sender.Tag);$sender.Enabled=$false;$ui.send.Enabled=$true;$ui.message.Text='بررسی پایان یافت؛ فایل‌ها حفظ شدند. در صورت نیاز یک درخواست تازه ثبت کنید.'}catch{$ui.message.Text='وضعیت درخواست تغییر کرده است؛ پنجره را ببندید و دوباره بررسی کنید.'}})
 }
 try{[void]$form.ShowDialog($Owner)}finally{$timer.Stop();$timer.Dispose();$form.Dispose();$script:FaxCompose=$null}
}
Export-ModuleMember -Function Close-TelephonyLocalFaxReview,Show-TelephonyFaxCompose,New-TelephonyLocalFaxDispatch,Complete-TelephonyLocalFaxDispatch,Read-TelephonyFaxDispatch,Receive-TelephonyFaxDispatch,Authorize-TelephonyFaxDispatch,Enter-TelephonyFaxDispatch,Complete-TelephonyFaxDispatch
