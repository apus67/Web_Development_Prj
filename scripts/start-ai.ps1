$ErrorActionPreference = 'Stop'
$project = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$node = Get-Command node -ErrorAction SilentlyContinue
if (-not $node) { throw 'Install Node.js (including npm), reopen PowerShell, then run this script again.' }
if (-not (Test-Path (Join-Path $project 'ai/node_modules/@huggingface/transformers'))) {
    throw 'AI dependencies are missing. Follow doc/AI_DUPLICATE_DETECTION.md first.'
}
Push-Location $project
try { & $node.Source ai/service.mjs } finally { Pop-Location }

