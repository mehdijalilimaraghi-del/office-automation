#requires -Version 5.1
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'TelephonyConnection.psm1') -Force -DisableNameChecking
Add-Type -Path (Join-Path $PSScriptRoot 'MultipartUpload.Tests.cs')
$id=[guid]::NewGuid().ToString('D');$path=Join-Path $env:TEMP ('office-upload-'+[guid]::NewGuid().ToString('N')+'.wav')
$bytes=[Text.Encoding]::ASCII.GetBytes('RIFF'+('x'*32000));[IO.File]::WriteAllBytes($path,$bytes)
try{
 foreach($status in @(200,302,422,500)){$redirect=$status -eq 302;
  $fixture=[MultipartUploadFixture]::new($id,$redirect,$(if($status -ge 400){$status}else{0}))
  try{
   $connection=[pscustomobject]@{server=[uri]('http://127.0.0.1:'+$fixture.Port+'/');token=('a'*64)}
   $payload=@{external_id=$id;caller_selected_voicemail=$true;result='voicemail';participant_extensions=@('1001','1002')};$rejected=$false
   try{$ack=& (Get-Module TelephonyConnection) {param($Connection,$Payload,$Path) Send-TelephonyPrivateAudio $Connection $Payload $Path} $connection $payload $path}catch{if($status -eq 200){throw};if($_.Exception.Message -ne ('history_delivery_http_'+$status)){throw 'HTTP status was lost'};$rejected=$true}
   if(-not $fixture.Result.Wait(5000) -or -not $fixture.Result.Result){throw 'Multipart loopback server did not validate the upload'}
   if($status -ne 200){if(-not $rejected){throw 'Redirect accepted for private audio'}}elseif($ack.external_id -ne $id -or -not $ack.delivered){throw 'Upload acknowledgement was not parsed'}
  }finally{$fixture.Dispose()}
 }
 Write-Output 'PASS: actual loopback multipart upload, scoped authorization, explicit choice field, binary audio, acknowledgement and no redirect following.'
}finally{Remove-Item -LiteralPath $path -Force}
