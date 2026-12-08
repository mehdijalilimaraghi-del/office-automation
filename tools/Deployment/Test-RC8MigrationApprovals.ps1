#requires -Version 5.1
$ErrorActionPreference='Stop'
$errors=$null;$ast=[Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot 'Deploy-RC8-OnServer.ps1'),[ref]$null,[ref]$errors)
if($errors){throw $errors[0]}
$assignment=$ast.Find({param($n)$n -is [Management.Automation.Language.AssignmentStatementAst] -and $n.Left.Extent.Text -eq '$approved'},$true)
$rows=@(& ([scriptblock]::Create($assignment.Right.Extent.Text)))
$artifact='fea0d6c2cb61a6987e67ea32f89adfc0b64b5459'
$names=@('2026_12_07_090000_allow_independent_phonebook_contacts','2026_12_07_100000_create_telephony_call_participants')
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

$source=[IO.File]::ReadAllText((Join-Path $PSScriptRoot 'Deploy-RC8-OnServer.ps1'))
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
