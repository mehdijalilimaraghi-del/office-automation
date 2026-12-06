#requires -Version 5.1
param([switch]$SelfTest)
$ErrorActionPreference='Stop'
function Select-SafeModemCommands([string]$Text){
 # Only configuration commands, never dialled digits, caller records, usernames, registration keys or audio.
 foreach($m in [regex]::Matches($Text,'(?i)(\+(?:VCID|FCLASS|VDR|VEM|VLS|VSM|GCI|IFC|VCDT)(?:\?|=\?|=[0-9A-Fa-f,() .-]{1,48})|AT(?:Z[01]?|&F[01]?|&D[0-3]|&C[01]|S0=[0-9]{1,3}))')){
  $value=$m.Value.Trim();if($value.StartsWith('+')){$value='AT'+$value};  $value=$value.ToUpperInvariant()
  if($value.StartsWith('AT+VCID') -and $value -notmatch '^AT\+VCID(?:\?|=[012?])$'){continue}
  if($value.StartsWith('AT+GCI') -and $value -notmatch '^AT\+GCI(?:\?|=\?|=[0-9A-F]{2})$'){continue}
  $value
 }
}
if($SelfTest){
 $found=@(Select-SafeModemCommands "Init=AT&F E1 V1 +VCID=1`nATD09351234567`nAT+VCID=09351234567`nNMBR=09351234567`nPassword=private`nAT+GCI=B5")
 if($found -notcontains 'AT+VCID=1' -or $found -notcontains 'AT+GCI=B5' -or ($found -join ' ').Contains('09351234567') -or ($found -join ' ').Contains('private')){throw 'Whitelist failed'}
 'PASS: configuration command whitelist omits dialled numbers, caller content and credentials.';exit 0
}
$report=[ordered]@{schema_version=2;computer=$env:COMPUTERNAME;created_utc=[DateTime]::UtcNow.ToString('o');read_only=$true;caller_content_recorded=$false;products=@();modems=@();drivers=@();inspected_roots=@();setting_flags=@();setting_names=@();candidate_commands=@();files_checked=0;registry_entries_checked=0}
$paths=[Collections.Generic.HashSet[string]]::new([StringComparer]::OrdinalIgnoreCase)
$commands=[Collections.Generic.HashSet[string]]::new([StringComparer]::OrdinalIgnoreCase)
function Add-Root([string]$Path){if($Path -and [IO.Path]::IsPathRooted($Path) -and (Test-Path -LiteralPath $Path -PathType Container)){$full=[IO.Path]::GetFullPath($Path).TrimEnd('\');$blocked=@([IO.Path]::GetPathRoot($full).TrimEnd('\'),$env:ProgramFiles,${env:ProgramFiles(x86)},$env:ProgramData,$env:APPDATA,$env:LOCALAPPDATA,$env:USERPROFILE,$env:WINDIR);if($full -notin $blocked){[void]$paths.Add($full)}}}
function Add-Commands([string]$Text){foreach($command in @(Select-SafeModemCommands $Text)){[void]$commands.Add($command)}}
foreach($key in @('HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\*','HKLM:\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall\*','HKCU:\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\*')){
 foreach($item in Get-ItemProperty $key -ErrorAction SilentlyContinue|Where-Object DisplayName -Match 'VentaFax'){
  $report.products+=@([ordered]@{name=$item.DisplayName;version=$item.DisplayVersion});Add-Root $item.InstallLocation
  if($item.DisplayIcon){$icon=($item.DisplayIcon -replace ',\s*[0-9]+$','').Trim('"');if(Test-Path -LiteralPath $icon -PathType Leaf){Add-Root ([IO.Path]::GetDirectoryName($icon))}}
 }
}
foreach($process in Get-Process -ErrorAction SilentlyContinue|Where-Object ProcessName -Match '^(venta|vfax|vfservice)'){try{if($process.Path){Add-Root ([IO.Path]::GetDirectoryName($process.Path))}}catch{}}
foreach($base in @($env:ProgramData,$env:APPDATA,$env:LOCALAPPDATA)){
 if($base -and (Test-Path -LiteralPath $base)){foreach($dir in Get-ChildItem -LiteralPath $base -Directory -ErrorAction SilentlyContinue|Where-Object Name -Match '^Venta'){Add-Root $dir.FullName}}
}
try{$report.modems=@(Get-CimInstance Win32_POTSModem -ErrorAction Stop|ForEach-Object {[ordered]@{name=$_.Name;port=$_.AttachedTo;status=$_.Status}})}catch{}
$report.inspected_roots=@($paths)
foreach($path in $paths){
 foreach($file in Get-ChildItem -LiteralPath $path -File -Recurse -Depth 3 -ErrorAction SilentlyContinue|Where-Object {$_.Extension -in @('.ini','.cfg','.conf','.mdm','.mod','.xml','.log') -and $_.Length -le 1MB}|Select-Object -First 200){
  if(($file.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0){continue}
  try{Add-Commands ([IO.File]::ReadAllText($file.FullName));$report.files_checked++}catch{}
 }
}
foreach($path in @('HKCU:\SOFTWARE\Venta','HKCU:\SOFTWARE\VentaFax','HKLM:\SOFTWARE\Venta','HKLM:\SOFTWARE\WOW6432Node\Venta')){
 if(Test-Path -LiteralPath $path){foreach($key in @((Get-Item -LiteralPath $path)) + @(Get-ChildItem -LiteralPath $path -Recurse -ErrorAction SilentlyContinue|Select-Object -First 100)){
  try{$values=Get-ItemProperty -LiteralPath $key.PSPath;$report.registry_entries_checked++
   foreach($property in $values.PSObject.Properties|Where-Object {$_.Name -match 'cid|aon|modem|device|tapi|init|config|setting|param|profile|port' -and $_.Name -notmatch 'password|pass|key|license|token|user|login|serial|mail|phone|number'}){
    $report.setting_names+=@($property.Name)
    if(($property.Value -is [int] -and $property.Value -ge 0 -and $property.Value -le 65535) -or ([string]$property.Value -match '^(true|false|yes|no|on|off|FSK|DTMF|AON|CID|TAPI|Unimodem|Direct|COM[1-9][0-9]{0,3}|ETSI|Bell202|V\.23|Russian)$')){$report.setting_flags+=@([ordered]@{name=$property.Name;value=[string]$property.Value})}
   }
   foreach($property in $values.PSObject.Properties|Where-Object {$_.Name -match 'init|modem|device|caller.?id|^cid' -and $_.Name -notmatch 'password|pass|key|license|token|user|login|serial|mail|phone'}){if($property.Value -is [string]){Add-Commands $property.Value}}
  }catch{}
 }}
}
foreach($file in Get-ChildItem -LiteralPath $env:WINDIR -Filter 'ModemLog*.txt' -File -ErrorAction SilentlyContinue|Select-Object -First 8){try{Add-Commands ((Get-Content -LiteralPath $file.FullName -Tail 2000) -join "`n");$report.files_checked++}catch{}}
try{
 foreach($driver in Get-CimInstance Win32_PnPSignedDriver -Filter "DeviceClass='MODEM'" -ErrorAction Stop){
  $report.drivers+=@([ordered]@{name=$driver.DeviceName;version=$driver.DriverVersion;inf=$driver.InfName})
  if($driver.InfName -match '^[a-zA-Z0-9_.-]+\.inf$'){$inf=Join-Path $env:WINDIR ('INF/'+$driver.InfName);if(Test-Path -LiteralPath $inf){Add-Commands ([IO.File]::ReadAllText($inf));$report.files_checked++}}
 }
}catch{}
$report.setting_names=@($report.setting_names|Sort-Object -Unique)
$report.candidate_commands=@($commands|Sort-Object)
$file=Join-Path $PSScriptRoot ('venta-caller-settings-'+[DateTime]::Now.ToString('yyyyMMdd-HHmmss')+'-'+[guid]::NewGuid().ToString('N').Substring(0,6)+'.json')
[IO.File]::WriteAllText($file,($report|ConvertTo-Json -Depth 6),[Text.UTF8Encoding]::new($false))
Write-Host ('Products found: '+$report.products.Count+'; configuration/log files checked: '+$report.files_checked)
Write-Host ('Report saved: '+$file)