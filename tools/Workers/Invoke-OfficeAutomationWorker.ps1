[CmdletBinding()]
param([Parameter(Mandatory)][string]$ApplicationPath,[Parameter(Mandatory)][string]$PhpPath,[Parameter(Mandatory)][string]$LogPath)
$ErrorActionPreference='Stop'
$application=(Resolve-Path -LiteralPath $ApplicationPath).Path;$php=(Resolve-Path -LiteralPath $PhpPath).Path
if(-not(Test-Path -LiteralPath (Join-Path $application 'artisan') -PathType Leaf)){throw 'Invalid application directory.'}
$directory=Split-Path -Parent $LogPath;if(-not(Test-Path -LiteralPath $directory)){New-Item -ItemType Directory -Path $directory -Force|Out-Null}
Push-Location -LiteralPath $application
try {while($true){& $php artisan queue:work --sleep=3 --tries=3 --timeout=60 --max-time=3600 --no-interaction 2>&1|Out-File -LiteralPath $LogPath -Append -Encoding utf8;$exit=$LASTEXITCODE;Add-Content -LiteralPath $LogPath -Value ("[{0:o}] worker_exit={1}" -f (Get-Date),$exit);Start-Sleep -Seconds 5}} finally {Pop-Location}
