#requires -Version 5.1
$ErrorActionPreference='Stop'
$errors=$null;$ast=[Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'Deploy-20261209-OnServer.ps1'),[ref]$null,[ref]$errors)
if($errors){throw $errors[0]}
$assignment=$ast.Find({param($n)$n -is [Management.Automation.Language.AssignmentStatementAst] -and $n.Left.Extent.Text -eq '$approved'},$true)
$rows=@(& ([scriptblock]::Create($assignment.Right.Extent.Text)))
$artifact='54e72db3be846104d871a4775048497fdc7c0a12'
$names=@('2026_12_09_090000_add_destination_extension_to_fax_jobs','2026_12_09_120000_create_unit_email_tables')
if($rows.Count -ne 4){throw 'Expected exact LF/CRLF approvals for two reviewed migrations'}
foreach($row in $rows){
 $parts=$row.Split('|');if($parts.Count -ne 3 -or $parts[0] -ne $artifact -or $parts[1] -notin $names){throw 'Approval identity is not the deployed artifact/exact reviewed migration'}
 $file=Join-Path (Join-Path $PSScriptRoot '../../database/migrations') ($parts[1]+'.php')
 $lf=[IO.File]::ReadAllText($file).Replace("`r`n","`n");$hashes=@()
 foreach($text in @($lf,$lf.Replace("`n","`r`n"))){$hash=[Security.Cryptography.SHA256]::Create();try{$hashes+=[BitConverter]::ToString($hash.ComputeHash([Text.Encoding]::UTF8.GetBytes($text))).Replace('-','').ToLowerInvariant()}finally{$hash.Dispose()}}
 if($parts[2] -notin $hashes){throw 'Migration byte hash was not reviewed'}
}
foreach($name in $names){if(@($rows|Where-Object {$_.Split('|')[1] -eq $name}).Count -ne 2){throw 'Migration approval pair missing'}}
'PASS: exact artifact commit, both reviewed migration byte hashes and LF/CRLF variants; no server or database operation.'

$source=[IO.File]::ReadAllText((Join-Path $PSScriptRoot 'Deploy-20261209-OnServer.ps1'))
$begin=$source.IndexOf('$previous=if(');$end=$source.IndexOf('$persisted=@(',$begin)
$append=[scriptblock]::Create($source.Substring($begin,$end-$begin))
foreach($encoding in @([Text.UTF8Encoding]::new($false),[Text.UnicodeEncoding]::new($false,$true))){
 $approvalPath=Join-Path $env:TEMP ('office-approval-test-'+[guid]::NewGuid().ToString('N')+'.txt')
 $old='22d893755262da7932a93c828935f196f53a2710|previous-reviewed-entry|retained'
 [IO.File]::WriteAllText($approvalPath,($old+"`r`n"+($rows -join "`r`n")+"`r`n"),$encoding);$approved=@($rows[0],$rows[2])
 . $append
 $actual=@(Get-Content -LiteralPath $approvalPath)
 if($old -notin $actual -or @($approved|Where-Object {$_ -notin $actual}).Count){throw 'Actual append/readback did not preserve/approve exact rows'}
 # Reproduce the actual server reader: duplicate keys overwrite earlier hashes.
 $approvals=@{}
 foreach($line in Get-Content -LiteralPath $approvalPath){$parts=$line.Trim().Split('|');if($parts.Count -eq 3){$approvals[($parts[0]+'|'+$parts[1])]=$parts[2].ToLowerInvariant()}}
 foreach($row in $approved){$parts=$row.Split('|');if($approvals[($parts[0]+'|'+$parts[1])] -ne $parts[2]){throw 'Actual server last-row-wins reader rejected approved hash'}}
 foreach($name in $names){if(@($actual|Where-Object {$_ -like ($artifact+'|'+$name+'|*')}).Count -ne 1){throw 'Conflicting duplicate approval remains'}}
 $hash=(Get-FileHash $approvalPath).Hash;. $append
 if((Get-FileHash $approvalPath).Hash -ne $hash){throw 'Repeat approval write was not idempotent'}
}
'PASS: actual helper append/readback preserves existing entries for UTF8/UTF16 files and is idempotent; no production files changed.'

# Exercise only the preparation/refusal block against synthetic local scripts.
$prepAst=$ast.Find({param($n) $n -is [Management.Automation.Language.IfStatementAst] -and $n.Extent.Text.StartsWith('if(-not (Test-Path -LiteralPath (Join-Path $releaseRoot')},$true)
if(-not $prepAst){throw 'Preparation gate missing'}
$prepare=[scriptblock]::Create($prepAst.Extent.Text)
$releaseRoot=Join-Path $env:TEMP ('office-prepare-test-'+[guid]::NewGuid().ToString('N'))
[void][IO.Directory]::CreateDirectory($releaseRoot)
$scriptPath=Join-Path $releaseRoot 'fake-deploy.ps1'
[IO.File]::WriteAllText($scriptPath,"throw 'Pending migration is not explicitly approved for this exact commit/hash: 2026_12_09_090000_add_destination_extension_to_fax_jobs (SHA256 fake)'")
& $prepare
foreach($failure in @('Backup verification failed','Pending migration is not explicitly approved for this exact commit/hash: 2026_12_07_090000_unreviewed')){
 [IO.File]::WriteAllText($scriptPath,('throw '+[char]39+$failure+[char]39))
 $caught=$false;try{& $prepare}catch{if($_.Exception.Message -ne $failure){throw};$caught=$true}
 if(-not $caught){throw 'Unrelated failure was swallowed'}
}
[void][IO.Directory]::CreateDirectory((Join-Path $releaseRoot 'database/migrations'))
[IO.File]::WriteAllText((Join-Path $releaseRoot 'database/migrations/2026_12_09_120000_create_unit_email_tables.php'),'fixture')
& $prepare # Prepared release must not run the failing fake deployment.
'PASS: preparation retries only exact reviewed approval refusals; unrelated failures preserved; prepared release skips invocation.'
