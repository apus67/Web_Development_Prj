$ErrorActionPreference = 'Stop'
$project = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$public = Join-Path $project 'public'
$target = 'C:\xampp\htdocs\uit-fixed'
if (-not (Test-Path (Join-Path $public 'index.php'))) { throw 'Missing public/index.php' }
if (Test-Path $target) {
    $item = Get-Item -LiteralPath $target
    if ($item.LinkType -ne 'Junction' -or [IO.Path]::GetFullPath(@($item.Target)[0]) -ne $public) { throw 'Destination already exists and is not this project. No files changed.' }
} else {
    New-Item -ItemType Junction -Path $target -Target $public | Out-Null
}
$response = Invoke-WebRequest 'http://localhost:8080/uit-fixed/' -UseBasicParsing
Write-Output ('HTTP '+$response.StatusCode+' http://localhost:8080/uit-fixed/')
