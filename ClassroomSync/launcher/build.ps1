
$ErrorActionPreference = "Stop"
$go = (Get-Command go -ErrorAction SilentlyContinue)
if (-not $go) { throw "Go is required (https://go.dev/dl/)" }

pushd (Join-Path $PSScriptRoot "..")
go build -o ClassroomSync.exe .\launcher\ClassroomSyncLauncher.go
popd

Write-Host "Built ClassroomSync.exe (console)"
