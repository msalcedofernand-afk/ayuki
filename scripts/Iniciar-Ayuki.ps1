param(
    [ValidateRange(1, 65535)][int]$Puerto = 8091,
    [string]$Php
)

$ErrorActionPreference = 'Stop'
if (-not $Php) {
    $command = Get-Command php -CommandType Application -ErrorAction SilentlyContinue
    if ($command) { $Php = $command.Source }
    else { $Php = 'C:\xampp\php\php.exe' }
}

$public = Join-Path (Split-Path $PSScriptRoot -Parent) 'public'
Write-Host "Ayuki: http://127.0.0.1:$Puerto/"
& $Php -S "127.0.0.1:$Puerto" -t $public
exit $LASTEXITCODE
