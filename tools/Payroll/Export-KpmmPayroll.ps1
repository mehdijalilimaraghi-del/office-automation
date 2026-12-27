param(
    [Parameter(Mandatory = $true)][string]$Source,
    [Parameter(Mandatory = $true)][string]$Output,
    [Security.SecureString]$Password = (Read-Host 'Access database password' -AsSecureString)
)
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Data
if (Test-Path -LiteralPath $Output) { throw 'Output already exists. Choose a new private file.' }
$plain = [System.Net.NetworkCredential]::new('', $Password).Password
$builder = [System.Data.OleDb.OleDbConnectionStringBuilder]::new()
$builder.Provider = 'Microsoft.ACE.OLEDB.12.0'
$builder['Data Source'] = (Resolve-Path -LiteralPath $Source).Path
$builder['Jet OLEDB:Database Password'] = $plain
$builder['Mode'] = 'Read'
$connection = [System.Data.OleDb.OleDbConnection]::new($builder.ConnectionString)
$names = @('Employee','Data','Working','WorkingTime','Loan','Pardakhti_Hoqoq','Tarakonesh','Tax','Min_wage','Holiday','BalanceEndYear')
$result = @{ version = 1; tables = @{} }
try {
    $connection.Open()
    foreach ($name in $names) {
        $command = $connection.CreateCommand()
        $command.CommandText = "SELECT * FROM [$name]"
        $reader = $command.ExecuteReader()
        try {
            $rows = [System.Collections.Generic.List[object]]::new()
            while ($reader.Read()) {
                $row = [ordered]@{}
                for ($i = 0; $i -lt $reader.FieldCount; $i++) {
                    $value = $reader.GetValue($i)
                    if ($value -is [DBNull]) { $value = $null }
                    elseif ($value -is [DateTime]) { $value = $value.ToString('o', [Globalization.CultureInfo]::InvariantCulture) }
                    elseif ($value -is [bool]) { $value = [int]$value }
                    elseif ($value -is [byte[]]) { throw 'Binary payroll fields are unsupported.' }
                    $row[$reader.GetName($i)] = $value
                }
                $rows.Add($row)
            }
            $result.tables[$name] = $rows.ToArray()
        } finally { $reader.Dispose(); $command.Dispose() }
    }
    $json = ConvertTo-Json -InputObject $result -Depth 10 -Compress
    $stream = [IO.File]::Open($Output, [IO.FileMode]::CreateNew, [IO.FileAccess]::Write, [IO.FileShare]::None)
    try {
        $bytes = [Text.UTF8Encoding]::new($false).GetBytes($json)
        $stream.Write($bytes, 0, $bytes.Length)
    } finally { $stream.Dispose() }
} finally {
    $connection.Dispose()
    $plain = $null
}
Write-Output 'Payroll export saved. This file contains private employee data; keep it outside Git.'
