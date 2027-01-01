#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -DisableNameChecking
Import-Module (Join-Path $PSScriptRoot 'TelephonyHistory.psm1') -DisableNameChecking
function Resolve-TelephonyFaxRoot([string]$LabRoot){
 if(-not $LabRoot){$LabRoot=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/PbxLab'}
 $root=[IO.Path]::GetFullPath($LabRoot);if(-not(Test-Path -LiteralPath (Join-Path $root 'lab-state.json'))){throw 'fax_profile_missing'}
 return Initialize-TelephonyPrivateDirectory -Path (Join-Path $root 'storage/faxes')
}
function ConvertFrom-TelephonyFaxCdr([string]$Line){
 if($Line.Length -gt 2048){throw 'history_row_invalid'}
 $parts=$Line.TrimEnd([char]13).Split('|');if($parts.Count -in @(20,21,22,24)){$parts=$parts[0..18]};if($parts.Count -ne 19 -or -not $parts[13]){return $null}
 if($parts[0] -notmatch '\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z' -or $parts[13] -notin @('incoming','outgoing') -or ($parts[1] -and $parts[1] -notmatch '\A[a-f0-9]{64}\z') -or ($parts[18] -and $parts[18] -notmatch '\A[a-f0-9]{64}\z')){throw 'history_row_invalid'}
 if($parts[6] -notmatch '\A[0-9]{9,11}\z' -or ($parts[14] -and $parts[14] -notin @('0','1')) -or ($parts[15] -and $parts[15] -notmatch '\A[0-9]{1,4}\z') -or ($parts[16] -and $parts[16] -notmatch '\A[0-9]{1,3}\z') -or ($parts[17] -and $parts[17] -notmatch '\A[a-f0-9-]{36}\z')){throw 'history_row_invalid'}
 if($parts[13] -eq 'outgoing' -and $parts[4] -notmatch '\A[0-9]{3,20}\z'){throw 'history_row_invalid'}
 if($parts[13] -eq 'incoming' -and $parts[4] -and $parts[4] -notmatch '\A\+?[0-9]{3,20}\z'){throw 'history_row_invalid'}
 $time=[DateTimeOffset]::FromUnixTimeSeconds([long]$parts[6]);$pages=if($parts[16]){[int]$parts[16]}else{0}
 if($time -gt [DateTimeOffset]::UtcNow.AddMinutes(5) -or $pages -gt 100){throw 'history_row_invalid'}
 $code=if($parts[15]){[int]$parts[15]}else{9999}
 return [ordered]@{external_id=$parts[0];configuration_revision=$parts[1];device_binding=$parts[18];direction=$parts[13];success=($parts[14] -eq '1' -and $code -eq 0);result_code=$code;pages=$pages;source_number=if($parts[13] -eq 'incoming' -and $parts[4]){$parts[4]}else{$null};destination_number=if($parts[13] -eq 'outgoing'){$parts[4]}else{$null};occurred_at=$time.ToString('o');job_id=$parts[17]}
}
function Save-TelephonyFaxRow([string]$Line,[string]$LabRoot){
 $event=ConvertFrom-TelephonyFaxCdr $Line;if(-not $event){return 0}
 $directory=Resolve-TelephonyFaxRoot $LabRoot;$meta=Join-Path $directory ($event.external_id+'.json')
 if(Test-Path -LiteralPath $meta){
  if($event.job_id -and -not $event.configuration_revision){Import-Module (Join-Path $PSScriptRoot 'TelephonyFaxDispatch.psm1') -DisableNameChecking;Complete-TelephonyLocalFaxDispatch -LabRoot $LabRoot -Event ([pscustomobject]$event)}
  return 0
 }
 $source=Join-Path $LabRoot ('storage/fax-'+$event.external_id+'.tif')
 if(Test-Path -LiteralPath $source){
  if(([IO.File]::GetAttributes($source) -band [IO.FileAttributes]::ReparsePoint) -ne 0 -or (Get-Item -LiteralPath $source).Length -gt 20MB){throw 'fax_document_invalid'}
  $original=Join-Path $directory ($event.external_id+'.tif');$pdf=Join-Path $directory ($event.external_id+'.pdf')
  foreach($path in @($original,$pdf)){if((Test-Path -LiteralPath $path) -and (([IO.File]::GetAttributes($path) -band [IO.FileAttributes]::ReparsePoint) -ne 0)){throw 'fax_storage_redirected'}}
  $originalHash=(Get-FileHash -LiteralPath $source -Algorithm SHA256).Hash.ToLowerInvariant()
  if(-not(Test-Path -LiteralPath $original) -or (Get-FileHash -LiteralPath $original -Algorithm SHA256).Hash.ToLowerInvariant() -ne $originalHash){
   $temporary=$original+'.'+[guid]::NewGuid().ToString('N')+'.new';Copy-Item -LiteralPath $source -Destination $temporary
   if(Test-Path -LiteralPath $original){[IO.File]::Replace($temporary,$original,[System.Management.Automation.Language.NullString]::Value)}else{[IO.File]::Move($temporary,$original)}
  }
  if(-not ('OfficeAutomation.Telephony.FaxDocument' -as [type])){Add-Type -Path (Join-Path $PSScriptRoot 'FaxDocument.cs') -ReferencedAssemblies System.Drawing,System.IO.Compression}
  $temporary=$pdf+'.'+[guid]::NewGuid().ToString('N')+'.new'
  try{$documentPages=[OfficeAutomation.Telephony.FaxDocument]::ToPdf($original,$temporary)}catch{
   if(-not $event.success -and $event.pages -eq 0){$event['document_status']='incomplete_original_retained';Write-TelephonyPrivateJson $meta $event;return 1}
   throw
  }
  if($event.pages -gt $documentPages -or ($event.success -and $event.pages -ne $documentPages)){Remove-Item -LiteralPath $temporary -Force;throw 'fax_page_count_mismatch'}
  if(Test-Path -LiteralPath $pdf){[IO.File]::Replace($temporary,$pdf,[System.Management.Automation.Language.NullString]::Value)}else{[IO.File]::Move($temporary,$pdf)}
  $event['original_file']=$event.external_id+'.tif';$event['document_file']=$event.external_id+'.pdf';$event['original_sha256']=$originalHash;$event['document_sha256']=(Get-FileHash -LiteralPath $pdf -Algorithm SHA256).Hash.ToLowerInvariant();$event['document_pages']=$documentPages
 }elseif($event.success -or $event.pages -gt 0){throw 'fax_original_missing'}
 Write-TelephonyPrivateJson $meta $event
 if($event.job_id -and -not $event.configuration_revision){Import-Module (Join-Path $PSScriptRoot 'TelephonyFaxDispatch.psm1') -DisableNameChecking;Complete-TelephonyLocalFaxDispatch -LabRoot $LabRoot -Event ([pscustomobject]$event)}
 return 1
}
function Import-TelephonyFaxHistory {
 [CmdletBinding()]param([string]$LabRoot)
 $null=Resolve-TelephonyFaxRoot $LabRoot
 return Import-TelephonyCallHistory -LabRoot $LabRoot -Consumer fax -ReceiveRow {param($Line,$Root) Save-TelephonyFaxRow $Line $Root}
}
function Get-TelephonyFaxHistory {
 [CmdletBinding()]param([string]$LabRoot,[ValidateRange(1,500)][int]$Limit=100)
 $directory=Resolve-TelephonyFaxRoot $LabRoot
 return @(Get-ChildItem -LiteralPath $directory -File -Filter '*.json'|Where-Object Name -Match '\A[a-f0-9-]{36}\.json\z'|Sort-Object LastWriteTimeUtc -Descending|Select-Object -First $Limit|ForEach-Object {if(($_.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0 -or $_.Length -gt 16384){throw 'fax_record_invalid'};[IO.File]::ReadAllText($_.FullName)|ConvertFrom-Json})
}
function Sync-TelephonyFaxHistory {
 [CmdletBinding()]param([string]$LabRoot,[string]$ExpectedBinding,[Parameter(Mandatory=$true)][scriptblock]$Deliver)
 $directory=Resolve-TelephonyFaxRoot $LabRoot;$delivered=0;$failed=0;$attempted=0
 foreach($file in Get-ChildItem -LiteralPath $directory -File -Filter '*.json'|Where-Object Name -Match '\A[a-f0-9-]{36}\.json\z'|Sort-Object Name){
  if(Test-Path -LiteralPath ($file.FullName+'.delivered.json')){continue}
  if(($file.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0 -or $file.Length -gt 16384){throw 'fax_record_invalid'}
  $event=[IO.File]::ReadAllText($file.FullName)|ConvertFrom-Json
  if($event.external_id -ne $file.BaseName -or $event.external_id -notmatch '\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z'){throw 'fax_record_invalid'}
  if(-not $event.configuration_revision){continue}
  if($ExpectedBinding -and $event.device_binding -ne $ExpectedBinding){Write-TelephonyPrivateJson ($file.FullName+'.withheld.json') @{reason='different_connection'};continue}
  if(++$attempted -gt 2){break}
  try{
   $paths=@{}
   foreach($kind in @('original','document')){
    if($event.($kind+'_file')){
     $extension=if($kind -eq 'original'){'.tif'}else{'.pdf'}
     if($event.($kind+'_file') -ne ($event.external_id+$extension) -or $event.($kind+'_sha256') -notmatch '\A[a-f0-9]{64}\z'){throw 'fax_document_invalid'}
     $path=Join-Path $directory $event.($kind+'_file')
     if(([IO.File]::GetAttributes($path) -band [IO.FileAttributes]::ReparsePoint) -ne 0 -or (Get-Item -LiteralPath $path).Length -gt 20MB -or (Get-FileHash -LiteralPath $path -Algorithm SHA256).Hash.ToLowerInvariant() -ne $event.($kind+'_sha256')){throw 'fax_document_invalid'}
     $paths[$kind]=$path
    }
   }
   $ack=& $Deliver $event $paths
   if(-not $ack -or $ack.delivered -ne $true -or $ack.external_id -ne $event.external_id -or [long]$ack.fax_id -lt 1){throw 'fax_acknowledgement_missing'}
   Write-TelephonyPrivateJson ($file.FullName+'.delivered.json') @{fax_id=[long]$ack.fax_id;delivered_at=[DateTimeOffset]::UtcNow.ToString('o')};$delivered++
  }catch{Write-TelephonyPrivateJson ($file.FullName+'.error.json') @{error_code='fax_delivery_failed';attempted_at=[DateTimeOffset]::UtcNow.ToString('o')};$failed++;break}
 }
 return [pscustomobject]@{delivered=$delivered;failed=$failed}
}
function Update-TelephonyFaxView {
 $ui=$script:FaxUi;if(-not $ui){return}
 try{
  $directory=Resolve-TelephonyFaxRoot $ui.root;$ui.grid.Rows.Clear();$calendar=[Globalization.PersianCalendar]::new()
  foreach($event in @(Get-TelephonyFaxHistory -LabRoot $ui.root -Limit 500)){
   $number=if($event.direction -eq 'incoming'){$event.source_number}else{$event.destination_number};if(-not $number){$number='اعلام نشده'}
   if($ui.search.Text -and $number -notlike ('*'+[Management.Automation.WildcardPattern]::Escape($ui.search.Text)+'*')){continue}
   $time=[DateTimeOffset]::Parse($event.occurred_at).LocalDateTime;$date='{0:0000}/{1:00}/{2:00} {3:00}:{4:00}' -f $calendar.GetYear($time),$calendar.GetMonth($time),$calendar.GetDayOfMonth($time),$time.Hour,$time.Minute
   $base=Join-Path $directory ($event.external_id+'.json')
   $status=if(Test-Path -LiteralPath ($base+'.delivered.json')){'تحویل‌شده به دبیرخانه'}elseif(Test-Path -LiteralPath ($base+'.withheld.json')){'مربوط به اتصال دیگر؛ ارسال نشد'}elseif(Test-Path -LiteralPath ($base+'.error.json')){'تحویل ناموفق؛ تلاش مجدد'}elseif(-not $event.configuration_revision){'مستقل — فقط روی این کامپیوتر'}else{'در انتظار تحویل'}
   $row=$ui.grid.Rows.Add($date,$(if($event.direction -eq 'incoming'){'دریافتی'}else{'ارسالی'}),$number,[string]$event.pages,$(if($event.success){'انتقال کامل'}elseif($event.pages){'انتقال ناقص'}else{'ناموفق'}),$status);$ui.grid.Rows[$row].Tag=$event
  }
  $ui.message.Text='اصل TIFF و نسخه PDF پس از تحویل هم حفظ می‌شوند. آماده‌سازی و تحویل فایل‌ها در پس‌زمینه انجام می‌شود.'
  Update-TelephonyFaxSelection
 }catch{$ui.message.Text='خواندن فهرست فکس کامل نشد؛ فایل‌های محلی حفظ شده‌اند.'}
}
function Update-TelephonyFaxSelection {
 $ui=$script:FaxUi;if(-not $ui){return};$event=if($ui.grid.CurrentRow){$ui.grid.CurrentRow.Tag}else{$null}
 $ui.open.Enabled=[bool]($event -and $event.document_file);$ui.folder.Enabled=[bool]$event
}
function Open-TelephonyFaxDocument([switch]$Folder){
 $ui=$script:FaxUi;if(-not $ui -or -not $ui.grid.CurrentRow){return};$event=$ui.grid.CurrentRow.Tag
 try{
  if(-not $event -or $event.external_id -notmatch '\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z'){throw 'fax_record_invalid'}
  $directory=Resolve-TelephonyFaxRoot $ui.root;$path=Join-Path $directory ($event.external_id+'.pdf')
  if($Folder){
   $info=[Diagnostics.ProcessStartInfo]::new((Join-Path $env:WINDIR 'explorer.exe'));$info.UseShellExecute=$true;$info.Arguments='"'+$directory+'"';[void][Diagnostics.Process]::Start($info)
  }else{
   if($event.document_file -ne ($event.external_id+'.pdf') -or ([IO.File]::GetAttributes($path) -band [IO.FileAttributes]::ReparsePoint) -ne 0 -or (Get-FileHash -LiteralPath $path -Algorithm SHA256).Hash.ToLowerInvariant() -ne $event.document_sha256){throw 'fax_document_invalid'}
   $info=[Diagnostics.ProcessStartInfo]::new($path);$info.UseShellExecute=$true;[void][Diagnostics.Process]::Start($info)
  }
 }catch{$ui.message.Text='بازکردن فایل ممکن نشد. اصل مدرک و گزارش روی همین کامپیوتر حفظ شده‌اند.'}
}
function Show-TelephonyFaxHistory {
 [CmdletBinding()]param([Windows.Forms.Form]$Owner,[string]$LabRoot)
 $form=[Windows.Forms.Form]::new();$form.Text='صندوق فکس این کامپیوتر';$form.StartPosition='CenterParent';$form.RightToLeft='Yes';$form.RightToLeftLayout=$true;$form.Font=[OfficeAutomation.Telephony.DesktopFont]::Create(11,[Drawing.FontStyle]::Regular);$form.BackColor=[Drawing.Color]::FromArgb(248,250,252)
 $area=[Windows.Forms.Screen]::FromControl($Owner).WorkingArea;$form.Size=[Drawing.Size]::new([Math]::Min(1100,[int]($area.Width*.94)),[Math]::Min(720,[int]($area.Height*.94)))
 $layout=[Windows.Forms.TableLayoutPanel]::new();$layout.Dock='Fill';$layout.Padding=[Windows.Forms.Padding]::new(20);$layout.ColumnCount=1;$layout.RowCount=5
 foreach($height in @(65,55)){[void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,$height))};[void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Percent,100));foreach($height in @(60,65)){[void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,$height))}
 $title=[Windows.Forms.Label]::new();$title.Dock='Fill';$title.Text='فکس‌ها و وضعیت تحویل به دبیرخانه';$title.ForeColor=[Drawing.Color]::FromArgb(49,46,129)
 $searchRow=[Windows.Forms.TableLayoutPanel]::new();$searchRow.Dock='Fill';$searchRow.ColumnCount=2;[void]$searchRow.ColumnStyles.Add([Windows.Forms.ColumnStyle]::new([Windows.Forms.SizeType]::Absolute,180));[void]$searchRow.ColumnStyles.Add([Windows.Forms.ColumnStyle]::new([Windows.Forms.SizeType]::Percent,100));$label=[Windows.Forms.Label]::new();$label.Text='جست‌وجوی شماره';$label.Dock='Fill';$search=[Windows.Forms.TextBox]::new();$search.Dock='Fill';$search.MaxLength=50;$search.Name='faxSearch';[void]$searchRow.Controls.Add($label);[void]$searchRow.Controls.Add($search)
 $grid=[Windows.Forms.DataGridView]::new();$grid.Dock='Fill';$grid.ReadOnly=$true;$grid.AllowUserToAddRows=$false;$grid.AllowUserToDeleteRows=$false;$grid.RowHeadersVisible=$false;$grid.AutoSizeColumnsMode='Fill';$grid.BackgroundColor=[Drawing.Color]::White;$grid.RowTemplate.Height=44;$grid.BorderStyle='None';$grid.SelectionMode='FullRowSelect';$grid.MultiSelect=$false
 foreach($column in @(@('date','زمان شمسی'),@('direction','نوع'),@('number','شماره'),@('pages','صفحات منتقل‌شده'),@('result','نتیجه انتقال'),@('delivery','وضعیت تحویل'))){[void]$grid.Columns.Add($column[0],$column[1])}
 $grid.EnableHeadersVisualStyles=$false;$grid.ColumnHeadersHeight=52;$grid.ColumnHeadersHeightSizeMode='DisableResizing';$grid.ColumnHeadersDefaultCellStyle.BackColor=[Drawing.Color]::FromArgb(241,245,249);$grid.ColumnHeadersDefaultCellStyle.Alignment='MiddleCenter';$grid.DefaultCellStyle.Alignment='MiddleCenter';$grid.CellBorderStyle='SingleHorizontal';$grid.GridColor=[Drawing.Color]::FromArgb(226,232,240);$grid.Columns[0].FillWeight=140;$grid.Columns[5].FillWeight=180
 $buttons=[Windows.Forms.FlowLayoutPanel]::new();$buttons.Dock='Fill';$open=[Windows.Forms.Button]::new();$open.Text='مشاهده PDF انتخاب‌شده';$open.Name='openFaxPdf';$open.Size=[Drawing.Size]::new(220,44);$open.Enabled=$false;$open.Add_Click({Open-TelephonyFaxDocument})
 $folder=[Windows.Forms.Button]::new();$folder.Text='پوشه فایل‌های اصلی';$folder.Size=[Drawing.Size]::new(190,44);$folder.Enabled=$false;$folder.Add_Click({Open-TelephonyFaxDocument -Folder})
 $refresh=[Windows.Forms.Button]::new();$refresh.Text='تازه‌سازی فهرست';$refresh.Size=[Drawing.Size]::new(160,44);$refresh.Add_Click({Update-TelephonyFaxView})
 foreach($button in @($open,$folder,$refresh)){[void]$buttons.Controls.Add($button)}
 $message=[Windows.Forms.Label]::new();$message.Dock='Fill';$message.ForeColor=[Drawing.Color]::FromArgb(71,85,105)
 foreach($control in @($title,$searchRow,$grid,$buttons,$message)){[void]$layout.Controls.Add($control)};[void]$form.Controls.Add($layout)
 $script:FaxUi=@{form=$form;root=$LabRoot;grid=$grid;search=$search;open=$open;folder=$folder;message=$message};$search.Add_TextChanged({Update-TelephonyFaxView});$grid.Add_SelectionChanged({Update-TelephonyFaxSelection});$form.Add_Shown({Update-TelephonyFaxView})
 try{[void]$form.ShowDialog($Owner)}finally{$script:FaxUi=$null;$form.Dispose()}
}
Export-ModuleMember -Function Show-TelephonyFaxHistory,Import-TelephonyFaxHistory,Get-TelephonyFaxHistory,Sync-TelephonyFaxHistory
