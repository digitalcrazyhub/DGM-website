param(
    [switch]$RunRuntimeCheck
)

$ErrorActionPreference = 'Stop'
$ProjectRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)

$PhpExe = 'C:\xampp\php\php.exe'
if (-not (Test-Path $PhpExe)) {
    $PhpExe = 'php'
}

Write-Host "Using PHP binary: $PhpExe"
& $PhpExe -v

$PhpFiles = Get-ChildItem -Path (Join-Path $ProjectRoot 'backend') -Recurse -Filter '*.php'
$PhpFiles += Get-Item (Join-Path $ProjectRoot 'backend\tests\database-check.php')

foreach ($File in $PhpFiles) {
    & $PhpExe -l $File.FullName
    if ($LASTEXITCODE -ne 0) {
        throw "PHP syntax lint failed for $($File.FullName)"
    }
}

Write-Host "`n[OK] PHP syntax lint passed for $($PhpFiles.Count) files."

if ($RunRuntimeCheck) {
    Write-Host "`nRunning migrate.php --status..."
    & $PhpExe (Join-Path $ProjectRoot 'backend\database\migrate.php') --status
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

    Write-Host "`nRunning migrate.php (first pass)..."
    & $PhpExe (Join-Path $ProjectRoot 'backend\database\migrate.php')
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

    Write-Host "`nRunning migrate.php (idempotency pass)..."
    & $PhpExe (Join-Path $ProjectRoot 'backend\database\migrate.php')
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

    Write-Host "`nRunning backend/tests/database-check.php..."
    & $PhpExe (Join-Path $ProjectRoot 'backend\tests\database-check.php')
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
}
