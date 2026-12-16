$ErrorActionPreference = 'Stop'

$phpExe = if (Test-Path 'C:\xampp\php\php.exe') { 'C:\xampp\php\php.exe' } else { 'php' }
$backendRoot = Resolve-Path (Join-Path $PSScriptRoot '..\..\backend')

Write-Host "Using PHP binary: $phpExe"
& $phpExe -v

$phpFiles = Get-ChildItem -Path $backendRoot -Recurse -Filter '*.php'
if ($phpFiles.Count -eq 0) {
    throw 'No PHP files found under backend/'
}

foreach ($file in $phpFiles) {
    & $phpExe -l $file.FullName
    if ($LASTEXITCODE -ne 0) {
        throw "Syntax error in $($file.FullName)"
    }
    $firstLine = Get-Content -Path $file.FullName -TotalCount 1
    if ($firstLine -notmatch 'declare\(strict_types=1\);') {
        throw "Missing strict_types=1 in $($file.FullName)"
    }
}

Write-Host "`nRunning foundation-check.php..."
& $phpExe (Join-Path $PSScriptRoot 'foundation-check.php')
if ($LASTEXITCODE -ne 0) {
    exit $LASTEXITCODE
}
