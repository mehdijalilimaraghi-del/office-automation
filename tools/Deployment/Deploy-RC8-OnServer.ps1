#requires -Version 5.1
# Run on the IIS server in Administrator PowerShell. No credentials are stored.
$ErrorActionPreference='Stop'
$expectedArtifact='fea0d6c2cb61a6987e67ea32f89adfc0b64b5459'
$expectedMaster='22d893755262da7932a93c828935f196f53a2710'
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
if($LASTEXITCODE -ne 0 -or $actual -ne $expectedArtifact){throw 'Server artifact differs from the reviewed RC8 package; nothing was approved or activated.'}
$title=(& $gitPath --git-dir $repo log -1 --format=%s $expectedArtifact).Trim()
if($LASTEXITCODE -ne 0 -or $title -ne ('Deploy master '+$expectedMaster.Substring(0,12))){throw 'Artifact source master identity does not match RC8.'}
# Exact reviewed bytes only. LF and CRLF represent the same reviewed PHP source;
# no wildcard approval and no automatic approval of other pending migrations.
$approved=@(
 'fea0d6c2cb61a6987e67ea32f89adfc0b64b5459|2026_12_07_090000_allow_independent_phonebook_contacts|22ec83bcc2846e49c3d2e4dea263b604b0d594c32aadb5a3da30ee8a3b8c0d24',
 'fea0d6c2cb61a6987e67ea32f89adfc0b64b5459|2026_12_07_090000_allow_independent_phonebook_contacts|ba6fd0aa8356569d27f7c469c8602daae8218b864e9079190ae0846751bc6c4e',
 'fea0d6c2cb61a6987e67ea32f89adfc0b64b5459|2026_12_07_100000_create_telephony_call_participants|8ff4472ccee9ff34c5441a3a960c7b8cb5539595d67b336d9dbb1cf28f6fbd3e',
 'fea0d6c2cb61a6987e67ea32f89adfc0b64b5459|2026_12_07_100000_create_telephony_call_participants|5f38d2b8aeff2cef3dd1c203418d2f25fe2c27d45f227d9896e4494ef6478048'
)
# Select only the actual prepared release bytes from the reviewed hash whitelist.
$reviewed=$approved
$releaseRoot=Join-Path 'E:\Deploy\OfficeAutomation\Releases' $expectedArtifact.Substring(0,12)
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
 $temp=$approvalPath+'.rc8-'+[guid]::NewGuid().ToString('N')+'.new'
 $bytes=[Text.UTF8Encoding]::new($false).GetBytes($updated)
 try{
  $file=[IO.FileStream]::new($temp,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None)
  try{$file.Write($bytes,0,$bytes.Length);$file.Flush($true)}finally{$file.Dispose()}
  if(Test-Path -LiteralPath $approvalPath){$backup=$approvalPath+'.before-rc8-'+[guid]::NewGuid().ToString('N')+'.bak';[IO.File]::Replace($temp,$approvalPath,$backup)}else{[IO.File]::Move($temp,$approvalPath)}
 }finally{if(Test-Path -LiteralPath $temp){Remove-Item -LiteralPath $temp -Force}}
}
$persisted=@(Get-Content -LiteralPath $approvalPath)
$verified=@($approved|Where-Object {$_ -in $persisted})
$reader=@(Get-Content -LiteralPath $scriptPath|Select-String -Pattern 'approv|Get-Content|HashSet|Ordinal|ReadAllLines|Split\(|Trim\(' |ForEach-Object {@{line=$_.LineNumber;code=$_.Line}})
$diagnostic=@{schema_version=1;observed_at=[DateTimeOffset]::UtcNow.ToString('o');helper_sha256=(Get-FileHash -LiteralPath $PSCommandPath).Hash;expected_artifact=$expectedArtifact;approval_path=$approvalPath;persisted_matches=$verified;reader=$reader}
$reportPath='\\edarii\مدارک شرکت\OfficeAutomation\OfficeAutomation-Telephony-V4-RC3-20261201\server-migration-approval-diagnostic.json'
try{[IO.File]::WriteAllText($reportPath,($diagnostic|ConvertTo-Json -Depth 6),[Text.UTF8Encoding]::new($false))}catch{Write-Host 'Could not copy approval diagnostics to the shared folder.'}
if($verified.Count -ne $approved.Count){throw 'Reviewed artifact approvals were not read back from the target file. Deployment was not started.'}
Write-Host ('RC8 approval helper v3: verified '+$verified.Count+' exact artifact approval rows at '+$approvalPath) -ForegroundColor Cyan
Write-Host ('Verified RC8 master '+$expectedMaster+'. Starting the existing backup/migration/IIS deployment checks.') -ForegroundColor Cyan
& $scriptPath
Write-Host 'Deployment script returned. Check its backup, migration and HTTP health results; then test telephone features.' -ForegroundColor Cyan
