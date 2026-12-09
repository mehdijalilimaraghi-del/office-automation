#requires -Version 5.1
# Run on the IIS server in Administrator PowerShell. No credentials are stored.
$ErrorActionPreference='Stop'
$expectedArtifact='54e72db3be846104d871a4775048497fdc7c0a12'
$expectedMaster='2c00ec2c758f47276901621c0f46cbcb704dc952'
$scriptPath='E:\Deploy\OfficeAutomation\Scripts\Deploy-OfficeAutomation-Server.ps1'
$approvalPath='E:\Deploy\OfficeAutomation\Scripts\approved-production-migrations.txt'
$identity=[Security.Principal.WindowsIdentity]::GetCurrent()
if(-not ([Security.Principal.WindowsPrincipal]::new($identity)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){throw 'Run this helper in Administrator PowerShell on the IIS server.'}
if(-not (Test-Path -LiteralPath $scriptPath -PathType Leaf)){throw 'Server deployment script not found. Run this helper on the IIS server.'}
$share=Get-SmbShare -Name 'OfficeAutomationGit$' -ErrorAction Stop
$repo=[IO.Path]::GetFullPath([string]$share.Path)
$git=Get-Command git.exe -ErrorAction SilentlyContinue
$gitPath=if($git){$git.Source}else{@('C:\Program Files\Git\cmd\git.exe','C:\Program Files\Git\bin\git.exe')|Where-Object {Test-Path -LiteralPath $_}|Select-Object -First 1}
if(-not $gitPath){throw 'Git executable was not found on the server.'}
$actual=(& $gitPath --git-dir $repo rev-parse 'refs/heads/release-a65fa1c-build2').Trim()
if($LASTEXITCODE -ne 0 -or $actual -ne $expectedArtifact){throw 'Server artifact differs from the reviewed December 9 package; nothing was approved or activated.'}
$title=(& $gitPath --git-dir $repo log -1 --format=%s $expectedArtifact).Trim()
if($LASTEXITCODE -ne 0 -or $title -ne ('Deploy master '+$expectedMaster.Substring(0,12))){throw 'Artifact source master identity does not match the reviewed release.'}
# Exact reviewed bytes only. LF and CRLF represent the same reviewed PHP source;
# no wildcard approval and no automatic approval of other pending migrations.
$approved=@(
 '54e72db3be846104d871a4775048497fdc7c0a12|2026_12_09_090000_add_destination_extension_to_fax_jobs|0fca49c239188f6de3476fa6a394d34eade0011312818cbef45406da5ef207bc',
 '54e72db3be846104d871a4775048497fdc7c0a12|2026_12_09_090000_add_destination_extension_to_fax_jobs|503fb0af2e54e7f0b2a15830599a38bd1a9d690296e0f9ba50adc1a441ed2e15',
 '54e72db3be846104d871a4775048497fdc7c0a12|2026_12_09_120000_create_unit_email_tables|01fccf94e312038eeaafc1505107f9e11d5e24e802dd6c5a2b8e35e403a5a570',
 '54e72db3be846104d871a4775048497fdc7c0a12|2026_12_09_120000_create_unit_email_tables|9b86e4ecfb2a9e2c5b29b391e22f5c6046f7be3bd3f2cfd1cf4d60f21b6629b6'
)
# Select only the actual prepared release bytes from the reviewed hash whitelist.
$reviewed=$approved
$releaseRoot=Join-Path 'E:\Deploy\OfficeAutomation\Releases' $expectedArtifact.Substring(0,12)
# The permanent deployment script prepares the release before its approval gate.
# If it is not prepared, allow only its exact reviewed-migration refusal, then retry.
if(-not (Test-Path -LiteralPath (Join-Path $releaseRoot 'database/migrations/2026_12_09_120000_create_unit_email_tables.php'))){
 try{ & $scriptPath; return }
 catch{
  if($_.Exception.Message -notmatch '^Pending migration is not explicitly approved for this exact commit/hash: 2026_12_09_(090000_add_destination_extension_to_fax_jobs|120000_create_unit_email_tables)\b'){throw}
  Write-Host 'Release prepared; validating exact reviewed migration bytes before approval.'
 }
}
$approved=@(foreach($name in @($reviewed|ForEach-Object {$_.Split('|')[1]}|Select-Object -Unique)){
 $migration=Join-Path $releaseRoot ('database/migrations/'+$name+'.php')
 if(-not (Test-Path -LiteralPath $migration -PathType Leaf)){throw 'Prepared reviewed migration is missing; no approvals changed.'}
 $row=$expectedArtifact+'|'+$name+'|'+(Get-FileHash -LiteralPath $migration -Algorithm SHA256).Hash.ToLowerInvariant()
 if($row -notin $reviewed){throw 'Prepared migration bytes are not in the reviewed whitelist; no approvals changed.'}
 $row
})
$previous=if(Test-Path -LiteralPath $approvalPath){
 if(([IO.File]::GetAttributes($approvalPath) -band [IO.FileAttributes]::ReparsePoint) -ne 0){throw 'Redirected migration approval file refused.'}
 [IO.File]::ReadAllText($approvalPath)
}else{''}
# The server reader uses one hash per commit/name (last row wins).
# Preserve unrelated approvals, replace only these reviewed keys, retaining a backup.
$keys=@($approved|ForEach-Object {($_.Split('|')[0..1] -join '|')})
$existing=@($previous -split '\r?\n')
$kept=@($existing|Where-Object { $parts=$_.Trim().Split('|'); ($parts.Count -ne 3) -or (($parts[0..1] -join '|') -notin $keys) })
$updated=($kept -join [Environment]::NewLine).TrimEnd([char]13,[char]10)+[Environment]::NewLine+($approved -join [Environment]::NewLine)+[Environment]::NewLine
if($updated -ne $previous){
 $temp=$approvalPath+'.dec09-'+[guid]::NewGuid().ToString('N')+'.new'
 $bytes=[Text.UTF8Encoding]::new($false).GetBytes($updated)
 try{
  $file=[IO.FileStream]::new($temp,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None)
  try{$file.Write($bytes,0,$bytes.Length);$file.Flush($true)}finally{$file.Dispose()}
  if(Test-Path -LiteralPath $approvalPath){$backup=$approvalPath+'.before-dec09-'+[guid]::NewGuid().ToString('N')+'.bak';[IO.File]::Replace($temp,$approvalPath,$backup)}else{[IO.File]::Move($temp,$approvalPath)}
 }finally{if(Test-Path -LiteralPath $temp){Remove-Item -LiteralPath $temp -Force}}
}
$persisted=@(Get-Content -LiteralPath $approvalPath)
$verified=@($approved|Where-Object {$_ -in $persisted})
$reader=@(Get-Content -LiteralPath $scriptPath|Select-String -Pattern 'approv|Get-Content|HashSet|Ordinal|ReadAllLines|Split\(|Trim\(' |ForEach-Object {@{line=$_.LineNumber;code=$_.Line}})
$diagnostic=@{schema_version=1;observed_at=[DateTimeOffset]::UtcNow.ToString('o');helper_sha256=(Get-FileHash -LiteralPath $PSCommandPath).Hash;expected_artifact=$expectedArtifact;approval_path=$approvalPath;persisted_matches=$verified;reader=$reader}
$reportPath='\\edarii\مدارک شرکت\OfficeAutomation\OfficeAutomation-Telephony-V4-RC3-20261201\server-migration-approval-20261209.json'
try{[IO.File]::WriteAllText($reportPath,($diagnostic|ConvertTo-Json -Depth 6),[Text.UTF8Encoding]::new($false))}catch{Write-Host 'Could not copy approval diagnostics to the shared folder.'}
if($verified.Count -ne $approved.Count){throw 'Reviewed artifact approvals were not read back from the target file. Deployment was not started.'}
Write-Host ('December 9 approval helper: verified '+$verified.Count+' exact artifact approval rows at '+$approvalPath) -ForegroundColor Cyan
Write-Host ('Verified source master '+$expectedMaster+'. Starting the existing backup/migration/IIS deployment checks.') -ForegroundColor Cyan
& $scriptPath
Write-Host 'Deployment script returned. Check its backup, migration and HTTP health results; then test telephone features.' -ForegroundColor Cyan
