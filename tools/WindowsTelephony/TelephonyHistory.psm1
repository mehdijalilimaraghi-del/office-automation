#requires -Version 5.1
$ErrorActionPreference='Stop'
function Assert-TelephonyHistoryPath([string]$Path){
 for($part=[IO.Path]::GetFullPath($Path);$part;$part=[IO.Path]::GetDirectoryName($part)){if((Test-Path -LiteralPath $part) -and (([IO.File]::GetAttributes($part) -band [IO.FileAttributes]::ReparsePoint) -ne 0)){throw 'history_storage_redirected'}}
}
function Resolve-TelephonyHistoryRoot([string]$LabRoot){
 if(-not $LabRoot){$LabRoot=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/PbxLab'}
 $root=[IO.Path]::GetFullPath($LabRoot)
 if($root.StartsWith('\\')){throw 'history_requires_local_storage'}
 for($path=$root;$path;$path=[IO.Path]::GetDirectoryName($path)){if((Test-Path -LiteralPath $path) -and (([IO.File]::GetAttributes($path) -band [IO.FileAttributes]::ReparsePoint) -ne 0)){throw 'history_storage_redirected'}}
 if(-not(Test-Path -LiteralPath (Join-Path $root 'lab-state.json'))){throw 'history_profile_missing'}
 $directory=Join-Path $root 'storage/calls'
 foreach($path in @((Join-Path $root 'storage'),$directory)){if(Test-Path -LiteralPath $path){if(([IO.File]::GetAttributes($path) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'history_storage_redirected'}}else{[void][IO.Directory]::CreateDirectory($path)}}
 return $directory
}
function Write-TelephonyHistoryJson([string]$Path,$Value){
 if((Test-Path -LiteralPath $Path) -and (([IO.File]::GetAttributes($Path) -band [IO.FileAttributes]::ReparsePoint) -ne 0)){throw 'history_storage_redirected'}
 $temporary=$Path+'.'+[guid]::NewGuid().ToString('N')+'.new'
 try{[IO.File]::WriteAllText($temporary,($Value|ConvertTo-Json -Depth 8 -Compress),[Text.UTF8Encoding]::new($false));if(Test-Path -LiteralPath $Path){[IO.File]::Replace($temporary,$Path,[System.Management.Automation.Language.NullString]::Value)}else{[IO.File]::Move($temporary,$Path)}}finally{if(Test-Path -LiteralPath $temporary){Remove-Item -LiteralPath $temporary -Force}}
}
function ConvertFrom-TelephonyCdr([string]$Line){
 if($Line.Length -gt 2048){throw 'history_row_invalid'}
 $parts=$Line.TrimEnd([char]13).Split('|')
 $binding='';$participants=@();$bridgeCause='';$callback='';$closed='';$agentAnswered=''
 if($parts.Count -eq 24){$closed=$parts[22];$agentAnswered=$parts[23];foreach($flag in @($closed,$agentAnswered)){if($flag -and $flag -notin @('true','false')){throw 'history_row_invalid'}};$parts=$parts[0..21]}
 if($parts.Count -eq 22){$callback=$parts[21];$parts=$parts[0..20]}
 if($parts.Count -eq 21){$bridgeCause=$parts[20];if($bridgeCause -and $bridgeCause -notmatch '\A[A-Z_]{1,64}\z'){throw 'history_row_invalid'};$parts=$parts[0..19]}
 if($parts.Count -eq 20){
  if($parts[19]){if($parts[19] -notmatch '\A[1-9][0-9]{2,5}(?:;[1-9][0-9]{2,5}){0,9}\z'){throw 'history_row_invalid'};$participants=@($parts[19].Split(';')|Select-Object -Unique)}
  $parts=$parts[0..18]
 }
 if($parts.Count -eq 19){
  $binding=$parts[18];if($binding -and $binding -notmatch '\A[a-f0-9]{64}\z'){throw 'history_row_invalid'}
  if($parts[13]){return $null};$parts=$parts[0..12]
 }
 if($parts.Count -eq 12){$parts+=@('')};if($parts.Count -ne 13){throw 'history_row_invalid'}
 $id=[guid]::Empty
 if(-not[guid]::TryParseExact($parts[0],'D',[ref]$id) -or $id -eq [guid]::Empty){throw 'history_row_invalid'}
 if($parts[1] -and $parts[1] -notmatch '\A[a-f0-9]{64}\z'){throw 'history_row_invalid'}
 if($parts[2] -notmatch '\A(?:[1-9][0-9]{2,5}|office_modem)\z'){return $null}
 if($parts[3] -and $parts[3] -notmatch '\A[1-9][0-9]{2,5}\z'){throw 'history_row_invalid'}
 if($parts[4] -and $parts[4] -notmatch '\A\+?[0-9]{3,20}\z'){throw 'history_row_invalid'}
 foreach($index in @(5,6)){if($parts[$index] -notmatch '\A[0-9]{9,11}\z'){throw 'history_row_invalid'}}
 if($parts[7] -and $parts[7] -notmatch '\A[0-9]{1,11}\z'){throw 'history_row_invalid'}
 if($parts[8] -notmatch '\A[A-Z_]{1,64}\z'){throw 'history_row_invalid'}
 foreach($index in @(9,10,11,12)){if($parts[$index] -and $parts[$index] -notin @('true','false')){throw 'history_row_invalid'}}
 if($parts[11] -eq 'true'){return $null}
 $start=[DateTimeOffset]::FromUnixTimeSeconds([long]$parts[5]);$end=[DateTimeOffset]::FromUnixTimeSeconds([long]$parts[6])
 $duration=[long]$parts[6]-[long]$parts[5]
 if($duration -lt 0 -or $duration -gt 86400 -or $end -gt [DateTimeOffset]::UtcNow.AddMinutes(5)){throw 'history_row_invalid'}
 $bridge=if($parts[7]){[long]$parts[7]}else{0}
 if($bridge -ne 0 -and ($bridge -lt [long]$parts[5] -or $bridge -gt [long]$parts[6])){throw 'history_row_invalid'}
 $direction=if($parts[2] -eq 'office_modem'){'incoming'}elseif($parts[9] -eq 'true'){'outgoing'}else{'internal'}
 if($direction -eq 'outgoing' -and $parts[4] -notmatch '\A[0-9]{3,20}\z'){throw 'history_row_invalid'}
 if($direction -eq 'internal' -and -not $parts[3]){return $null} # Echo/menu tests are not organizational calls.
 # A later announcement/hangup must not overwrite the actual extension attempt's cause.
 $cause=if($bridgeCause){$bridgeCause}else{$parts[8]}
 $result=if($direction -ne 'outgoing' -and ($bridge -gt 0 -or $agentAnswered -eq 'true')){'answered'}elseif($direction -eq 'incoming' -and $closed -eq 'true'){'closed'}elseif($cause -eq 'USER_BUSY'){'busy'}elseif($cause -in @('ORIGINATOR_CANCEL','LOSE_RACE')){'cancelled'}elseif($direction -eq 'outgoing'){if($parts[10] -eq 'true'){'dialed'}else{'failed'}}elseif($cause -eq 'CALL_REJECTED'){'failed'}elseif(-not $parts[3]){'abandoned'}else{'missed'}
 $fact=[ordered]@{external_id=$id.ToString('D');configuration_revision=$parts[1];device_binding=$binding;direction=$direction;result=$result;source_extension=if($direction -ne 'incoming'){$parts[2]}else{$null};target_extension=if($direction -ne 'outgoing'){$parts[3]}else{$null};caller_number=if($direction -eq 'incoming' -and $parts[4]){$parts[4]}else{$null};dialed_number=if($direction -eq 'outgoing'){$parts[4]}else{$null};started_at=$start.ToString('o');ended_at=$end.ToString('o');connected_seconds=if($bridge -gt 0){[long]$parts[6]-$bridge}else{0};voicemail_selected=($parts[12] -eq 'true')}
 if($direction -eq 'incoming' -and -not $parts[4] -and $callback -match '\A0[1-9][0-9]{9}\z'){$fact.callback_number=$callback}
 if($participants.Count -gt 1 -and $direction -ne 'outgoing'){$fact.participant_extensions=$participants}
 return $fact
}
function Get-TelephonyMessageSeconds([byte[]]$Bytes){
 if($Bytes.Length -lt 44 -or $Bytes.Length -gt 4MB -or [Text.Encoding]::ASCII.GetString($Bytes,0,4) -ne 'RIFF' -or [Text.Encoding]::ASCII.GetString($Bytes,8,4) -ne 'WAVE'){throw 'history_audio_invalid'}
 $position=12;$rate=0;$data=0
 while($position+8 -le $Bytes.Length){
  $name=[Text.Encoding]::ASCII.GetString($Bytes,$position,4);$size=[BitConverter]::ToUInt32($Bytes,$position+4);$position+=8
  if($position+$size -gt $Bytes.Length){throw 'history_audio_invalid'}
  if($name -eq 'fmt '){if($size -lt 16 -or [BitConverter]::ToUInt16($Bytes,$position) -ne 1 -or [BitConverter]::ToUInt16($Bytes,$position+2) -ne 1 -or [BitConverter]::ToUInt16($Bytes,$position+14) -ne 16){throw 'history_audio_invalid'};$rate=[BitConverter]::ToUInt32($Bytes,$position+4);if($rate -notin @(8000,16000)){throw 'history_audio_invalid'}}
  if($name -eq 'data'){$data=$size}
  $position+=$size+($size%2)
 }
 if($rate -eq 0 -or $data -eq 0){return 0};return $data/($rate*2.0)
}
function Import-TelephonyCallHistory {
 [CmdletBinding()]param([string]$LabRoot,[ValidateSet('calls','fax')][string]$Consumer='calls',[scriptblock]$ReceiveRow)
 $directory=Resolve-TelephonyHistoryRoot $LabRoot;$root=[IO.Path]::GetFullPath((Join-Path $directory '../..'))
 $cdrDirectory=Join-Path $root 'log/cdr-csv';$processed=0;$rejected=0;$readFiles=0
 if(-not(Test-Path -LiteralPath $cdrDirectory)){return [pscustomobject]@{imported=0;rejected=0}}
 Assert-TelephonyHistoryPath $cdrDirectory
 foreach($file in @(Get-ChildItem -LiteralPath $cdrDirectory -File -Filter 'Master.csv*'|Sort-Object LastWriteTimeUtc)){
  if($file.Name -notmatch '\AMaster\.csv(?:\.[0-9-]{19})?\z' -or ($file.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0){continue}
  $cursorPath=Join-Path $directory ($(if($Consumer -eq 'fax'){'fax.'}else{''})+$file.Name+'.cursor.json');$offset=0L
  Assert-TelephonyHistoryPath $cursorPath
  if(Test-Path -LiteralPath $cursorPath){$cursor=[IO.File]::ReadAllText($cursorPath)|ConvertFrom-Json;$offset=[long]$cursor.offset;if($offset -lt 0 -or $offset -gt $file.Length){$offset=0}}
  $stream=[IO.File]::Open($file.FullName,[IO.FileMode]::Open,[IO.FileAccess]::Read,[IO.FileShare]::ReadWrite -bor [IO.FileShare]::Delete)
  try{
   $prefix=[byte[]]::new(64);$prefixLength=$stream.Read($prefix,0,64);$fingerprint=[Convert]::ToBase64String($prefix,0,$prefixLength)
   if($cursor -and $cursor.fingerprint -ne $fingerprint){$offset=0};$cursor=$null
   if($offset -ge $stream.Length){continue};if(++$readFiles -gt 8){break}
   [void]$stream.Seek($offset,[IO.SeekOrigin]::Begin);$buffer=[byte[]]::new(65536);$length=$stream.Read($buffer,0,$buffer.Length);$lineStart=0
   for($i=0;$i -lt $length;$i++){
    if($buffer[$i] -ne 10){continue}
    $line=[Text.Encoding]::ASCII.GetString($buffer,$lineStart,$i-$lineStart);$lineStart=$i+1
    if($ReceiveRow){try{$processed+=[int](& $ReceiveRow $line $root)}catch{if($_.Exception.Message -ne 'history_row_invalid'){throw};$rejected++};continue}
    try{$event=ConvertFrom-TelephonyCdr $line}catch{if($_.Exception.Message -ne 'history_row_invalid'){throw};$rejected++;continue}
    if($event){
     $path=Join-Path $directory ($event.external_id+'.json')
     if(-not(Test-Path -LiteralPath $path)){
      if($event.voicemail_selected){
       $source=Join-Path $root ('recordings/voicemail-'+$event.external_id+'.wav');Assert-TelephonyHistoryPath $source
       if(Test-Path -LiteralPath $source){
        $seconds=$null
        try{
         if((Get-Item -LiteralPath $source).Length -gt 4MB){throw 'history_audio_invalid'}
         $bytes=[IO.File]::ReadAllBytes($source);$seconds=Get-TelephonyMessageSeconds $bytes
        }catch{
         if($_.Exception.Message -ne 'history_audio_invalid'){throw}
         # Retain the original recording for diagnosis; invalid audio must not erase the call facts.
         $empty=(Get-Item -LiteralPath $source).Length -eq 0
         $event.result=if($empty){'abandoned'}else{'failed'};$event['message_status']=if($empty){'empty'}else{'invalid_audio'}
        }
        if($null -ne $seconds){
        if($seconds -ge 2 -and $seconds -le 120){
         $audioPath=Join-Path $directory ($event.external_id+'.wav');Assert-TelephonyHistoryPath $audioPath
         $temporary=$audioPath+'.'+[guid]::NewGuid().ToString('N')+'.new';[IO.File]::WriteAllBytes($temporary,$bytes)
         if(Test-Path -LiteralPath $audioPath){[IO.File]::Replace($temporary,$audioPath,[System.Management.Automation.Language.NullString]::Value)}else{[IO.File]::Move($temporary,$audioPath)}
         $event.result='voicemail';$event['caller_selected_voicemail']=$true;$event['audio_file']=$event.external_id+'.wav';$event['audio_sha256']=(Get-FileHash -LiteralPath $audioPath -Algorithm SHA256).Hash.ToLowerInvariant();$event['voicemail_seconds']=[int][Math]::Floor($seconds)
        }else{$event.result='abandoned';$event['message_status']='too_short'}
        }
       }else{$event.result='failed';$event['message_status']='file_missing'}
      }
      Write-TelephonyHistoryJson $path $event;$processed++
     }
    }
   }
   if($lineStart -gt 0){Write-TelephonyHistoryJson $cursorPath @{offset=($offset+$lineStart);fingerprint=$fingerprint}}elseif($length -eq $buffer.Length){throw 'history_row_limit'}
  }finally{$stream.Dispose()}
 }
 return [pscustomobject]@{imported=$processed;rejected=$rejected}
}
function Get-TelephonyHistoryStamp([string]$LabRoot){
 if(-not $LabRoot){$LabRoot=Join-Path $env:LOCALAPPDATA 'OfficeAutomation/Telephony/PbxLab'}
 try{
  $path=Join-Path $LabRoot 'log/cdr-csv/Master.csv';Assert-TelephonyHistoryPath $path
  if(-not(Test-Path -LiteralPath $path -PathType Leaf)){return ''}
  $file=Get-Item -LiteralPath $path
  return ('{0}:{1}:{2}' -f $file.CreationTimeUtc.Ticks,$file.LastWriteTimeUtc.Ticks,$file.Length)
 }catch{return ''} # An unavailable optional hint never interrupts telephone reception; periodic sync still retries.
}
function Get-TelephonyCallHistory {
 [CmdletBinding()]param([string]$LabRoot,[ValidateRange(1,500)][int]$Limit=100)
 $directory=Resolve-TelephonyHistoryRoot $LabRoot
 return @(Get-ChildItem -LiteralPath $directory -File -Filter '*.json'|Where-Object Name -Match '\A[a-f0-9-]{36}\.json\z'|Sort-Object LastWriteTimeUtc -Descending|Select-Object -First $Limit|ForEach-Object {if(($_.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'history_storage_redirected'};[IO.File]::ReadAllText($_.FullName)|ConvertFrom-Json})
}
function Sync-TelephonyCallHistory {
 [CmdletBinding()]param([string]$LabRoot,[Parameter(Mandatory=$true)][scriptblock]$Deliver,[string]$ExpectedBinding)
 $directory=Resolve-TelephonyHistoryRoot $LabRoot;$sent=0;$failed=0;$attempted=0
 foreach($file in Get-ChildItem -LiteralPath $directory -File -Filter '*.json'|Where-Object Name -Match '\A[a-f0-9-]{36}\.json\z'|Sort-Object @{Expression={$errorFile=$_.FullName+'.error.json';Assert-TelephonyHistoryPath $errorFile;if(Test-Path -LiteralPath $errorFile){(Get-Item -LiteralPath $errorFile).LastWriteTimeUtc}else{[DateTime]::MinValue}}},Name){
  $ackPath=$file.FullName+'.delivered.json';Assert-TelephonyHistoryPath $file.FullName;Assert-TelephonyHistoryPath $ackPath
  if(Test-Path -LiteralPath $ackPath){continue}
  if($file.Length -gt 16384){throw 'history_event_invalid'}
  $event=[IO.File]::ReadAllText($file.FullName)|ConvertFrom-Json
  if($event.external_id -ne $file.BaseName -or $event.external_id -notmatch '\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z'){throw 'history_event_invalid'}
  if(-not $event.configuration_revision){continue} # Independent calls never acquire a later owner's identity.
  if($ExpectedBinding -and $event.device_binding -ne $ExpectedBinding){Write-TelephonyHistoryJson ($file.FullName+'.withheld.json') @{reason='different_connection'};continue}
  if(++$attempted -gt 2){break}
  try{
   $audioPath=$null
   if($event.audio_file){
    if($event.audio_file -ne ($event.external_id+'.wav') -or $event.audio_sha256 -notmatch '\A[a-f0-9]{64}\z'){throw 'history_audio_invalid'}
    $audioPath=Join-Path $directory $event.audio_file;Assert-TelephonyHistoryPath $audioPath
    if((Get-Item -LiteralPath $audioPath).Length -gt 4MB -or (Get-FileHash -LiteralPath $audioPath -Algorithm SHA256).Hash.ToLowerInvariant() -ne $event.audio_sha256){throw 'history_audio_invalid'}
   }
   $ack=& $Deliver $event $audioPath
   if(-not $ack -or $ack.delivered -ne $true -or $ack.external_id -ne $event.external_id -or [long]$ack.record_id -le 0){throw 'history_acknowledgement_missing'}
   Write-TelephonyHistoryJson $ackPath @{record_id=[long]$ack.record_id;delivered_at=[DateTimeOffset]::UtcNow.ToString('o')};$sent++
   $errorPath=$file.FullName+'.error.json';Assert-TelephonyHistoryPath $errorPath;if(Test-Path -LiteralPath $errorPath){Remove-Item -LiteralPath $errorPath -Force}
  }catch{
   $code='delivery_failed';if($_.Exception.Message -match '\Ahistory_delivery_http_([45][0-9]{2})\z'){$code='delivery_http_'+$Matches[1]};if($_.Exception.Response){$status=[int]$_.Exception.Response.StatusCode;if($status -ge 400 -and $status -le 599){$code='delivery_http_'+$status}}
   Write-TelephonyHistoryJson ($file.FullName+'.error.json') @{error_code=$code;attempted_at=[DateTimeOffset]::UtcNow.ToString('o')}
   $failed++;continue
  } # Bounded retry; preserve every local report on any failure.
 }
 return [pscustomobject]@{delivered=$sent;failed=$failed}
}
function Update-TelephonyHistoryView {
 $ui=$script:HistoryUi;if(-not $ui){return}
 try{
  $null=Import-TelephonyCallHistory -LabRoot $ui.root;$records=@(Get-TelephonyCallHistory -LabRoot $ui.root -Limit 500)
  $ui.grid.Rows.Clear();$calendar=[Globalization.PersianCalendar]::new()
  $labels=@{answered='پاسخ داده شد';missed='پاسخ نداد';busy='اشغال بود';cancelled='لغو شد';failed='ناموفق';abandoned='پایان بدون مکالمه';dialed='شماره‌گیری شد';voicemail='پیام صوتی'}
  foreach($record in $records){
   $source=if($record.direction -eq 'incoming'){if($record.caller_number){[regex]::Replace([string]$record.caller_number,'\A(?:\+|00)?98([1-9][0-9]{9})\z','0$1')}else{'شماره نامشخص'}}else{$record.source_extension};$target=if($record.direction -eq 'outgoing'){$record.dialed_number}else{$record.target_extension}
   if($ui.search.Text -and ($source+' '+$target) -notlike ('*'+[Management.Automation.WildcardPattern]::Escape($ui.search.Text)+'*')){continue}
   $date=[DateTimeOffset]::Parse($record.started_at).LocalDateTime;$formatted='{0:0000}/{1:00}/{2:00}  {3:00}:{4:00}' -f $calendar.GetYear($date),$calendar.GetMonth($date),$calendar.GetDayOfMonth($date),$date.Hour,$date.Minute
   $delivered=Test-Path -LiteralPath (Join-Path (Resolve-TelephonyHistoryRoot $ui.root) ($record.external_id+'.json.delivered.json'))
   $delivery=if($delivered){'ارسال‌شده به سامانه'}elseif(Test-Path -LiteralPath (Join-Path (Resolve-TelephonyHistoryRoot $ui.root) ($record.external_id+'.json.error.json'))){'ارسال ناموفق؛ تلاش مجدد'}elseif($record.configuration_revision){'در انتظار ارسال'}else{'محلی — حالت مستقل'}
   $row=$ui.grid.Rows.Add($formatted,$source,$target,$labels[$record.result],[string]$record.connected_seconds,$delivery);$ui.grid.Rows[$row].Tag=$record
  }
  $ui.message.Text='سوابق این کامپیوتر — حداکثر ۵۰۰ تماس اخیر. «شماره‌گیری شد» تأیید پاسخ مخاطب بیرونی نیست.'
  Update-TelephonyHistorySelection
 }catch{$ui.message.Text='دریافت سوابق کامل نشد؛ اطلاعات محلی حفظ شده است.'}
}
function Update-TelephonyHistorySelection {
 $ui=$script:HistoryUi;if(-not $ui -or -not $ui.listen){return}
 $record=if($ui.grid.CurrentRow){$ui.grid.CurrentRow.Tag}else{$null}
 $ui.listen.Enabled=[bool]($record -and $record.audio_file)
}
function Play-TelephonyHistoryMessage {
 $ui=$script:HistoryUi;if(-not $ui -or -not $ui.grid.CurrentRow){return};$record=$ui.grid.CurrentRow.Tag
 try{
  if(-not $record -or $record.audio_file -ne ($record.external_id+'.wav') -or $record.external_id -notmatch '\A[a-f0-9-]{36}\z'){throw 'history_audio_invalid'}
  $path=Join-Path (Resolve-TelephonyHistoryRoot $ui.root) $record.audio_file;Assert-TelephonyHistoryPath $path
  if((Get-Item -LiteralPath $path).Length -gt 4MB -or (Get-FileHash -LiteralPath $path -Algorithm SHA256).Hash.ToLowerInvariant() -ne $record.audio_sha256){throw 'history_audio_invalid'}
  if($ui.player){$ui.player.Stop();$ui.player.Dispose();$ui.stream.Dispose()}
  $ui.stream=[IO.MemoryStream]::new([IO.File]::ReadAllBytes($path),$false);$ui.player=[Media.SoundPlayer]::new($ui.stream);$ui.player.Play();$ui.message.Text='در حال پخش پیام انتخاب‌شده؛ برای پایان «توقف پخش» را بزنید.'
 }catch{$ui.message.Text='پخش پیام ممکن نشد؛ فایل محلی و سوابق حفظ شده‌اند.'}
}
function Show-TelephonyCallHistory {
 [CmdletBinding()]param([Windows.Forms.Form]$Owner,[string]$LabRoot)
 $form=[Windows.Forms.Form]::new();$form.Text='سوابق تماس‌های این کامپیوتر';$form.StartPosition='CenterParent';$form.RightToLeft='Yes';$form.RightToLeftLayout=$true;$form.Font=[OfficeAutomation.Telephony.DesktopFont]::Create(11,[Drawing.FontStyle]::Regular);$form.BackColor=[Drawing.Color]::FromArgb(248,250,252)
 $area=[Windows.Forms.Screen]::FromControl($Owner).WorkingArea;$form.Size=[Drawing.Size]::new([Math]::Min(1050,[int]($area.Width*.94)),[Math]::Min(680,[int]($area.Height*.94)))
 $layout=[Windows.Forms.TableLayoutPanel]::new();$layout.Dock='Fill';$layout.Padding=[Windows.Forms.Padding]::new(20);$layout.ColumnCount=1;$layout.RowCount=5
 foreach($height in @(55,55)){[void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,$height))};[void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Percent,100));[void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,55))
 $title=[Windows.Forms.Label]::new();$title.Text='تاریخچه تماس — نگهداری خصوصی روی همین حساب ویندوز';$title.Dock='Fill';$title.ForeColor=[Drawing.Color]::FromArgb(49,46,129)
 $search=[Windows.Forms.TextBox]::new();$search.Dock='Fill';$search.Name='historySearch';$search.MaxLength=50;$search.AccessibleName='جست‌وجوی شماره تلفن یا داخلی'
 $searchPanel=[Windows.Forms.TableLayoutPanel]::new();$searchPanel.Dock='Fill';$searchPanel.ColumnCount=2;[void]$searchPanel.ColumnStyles.Add([Windows.Forms.ColumnStyle]::new([Windows.Forms.SizeType]::Absolute,190));[void]$searchPanel.ColumnStyles.Add([Windows.Forms.ColumnStyle]::new([Windows.Forms.SizeType]::Percent,100));$searchLabel=[Windows.Forms.Label]::new();$searchLabel.Text='جست‌وجوی تلفن یا داخلی';$searchLabel.Dock='Fill';[void]$searchPanel.Controls.Add($searchLabel);[void]$searchPanel.Controls.Add($search)
 $grid=[Windows.Forms.DataGridView]::new();$grid.Name='historyGrid';$grid.Dock='Fill';$grid.ReadOnly=$true;$grid.AllowUserToAddRows=$false;$grid.AllowUserToDeleteRows=$false;$grid.RowHeadersVisible=$false;$grid.AutoSizeColumnsMode='Fill';$grid.BackgroundColor=[Drawing.Color]::White;$grid.RowTemplate.Height=42;$grid.BorderStyle='None';$grid.SelectionMode='FullRowSelect';$grid.MultiSelect=$false
 foreach($column in @(@('time','زمان شمسی'),@('source','مبدأ'),@('target','مقصد'),@('result','نتیجه'),@('duration','مکالمه (ثانیه)'),@('delivery','وضعیت نگهداری'))){[void]$grid.Columns.Add($column[0],$column[1])}
 $grid.EnableHeadersVisualStyles=$false;$grid.ColumnHeadersHeight=48;$grid.ColumnHeadersHeightSizeMode='DisableResizing';$grid.ColumnHeadersDefaultCellStyle.BackColor=[Drawing.Color]::FromArgb(241,245,249);$grid.ColumnHeadersDefaultCellStyle.ForeColor=[Drawing.Color]::FromArgb(51,65,85);$grid.ColumnHeadersDefaultCellStyle.Alignment='MiddleCenter';$grid.DefaultCellStyle.Alignment='MiddleCenter';$grid.CellBorderStyle='SingleHorizontal';$grid.GridColor=[Drawing.Color]::FromArgb(226,232,240);$grid.Columns[0].FillWeight=125;$grid.Columns[5].FillWeight=145
 [void]$layout.RowStyles.Add([Windows.Forms.RowStyle]::new([Windows.Forms.SizeType]::Absolute,55))
 $playback=[Windows.Forms.FlowLayoutPanel]::new();$playback.Dock='Fill'
 $listen=[Windows.Forms.Button]::new();$listen.Text='شنیدن پیام انتخاب‌شده';$listen.Name='listenVoicemail';$listen.Size=[Drawing.Size]::new(220,42);$listen.Enabled=$false;$listen.Add_Click({Play-TelephonyHistoryMessage})
 $stop=[Windows.Forms.Button]::new();$stop.Text='توقف پخش';$stop.Size=[Drawing.Size]::new(140,42);$stop.Add_Click({if($script:HistoryUi.player){$script:HistoryUi.player.Stop()}})
 [void]$playback.Controls.Add($listen);[void]$playback.Controls.Add($stop)
 $message=[Windows.Forms.Label]::new();$message.Dock='Fill';$message.ForeColor=[Drawing.Color]::FromArgb(71,85,105)
 foreach($control in @($title,$searchPanel,$grid,$playback,$message)){[void]$layout.Controls.Add($control)};[void]$form.Controls.Add($layout)
 $script:HistoryUi=@{form=$form;root=$LabRoot;grid=$grid;search=$search;message=$message;listen=$listen;player=$null;stream=$null};$search.Add_TextChanged({Update-TelephonyHistoryView});$grid.Add_SelectionChanged({Update-TelephonyHistorySelection});$form.Add_Shown({Update-TelephonyHistoryView})
 try{[void]$form.ShowDialog($Owner)}finally{if($script:HistoryUi.player){$script:HistoryUi.player.Stop();$script:HistoryUi.player.Dispose();$script:HistoryUi.stream.Dispose()};$script:HistoryUi=$null;$form.Dispose()}
}
Export-ModuleMember -Function Get-TelephonyHistoryStamp,Show-TelephonyCallHistory,Import-TelephonyCallHistory,Get-TelephonyCallHistory,Sync-TelephonyCallHistory
