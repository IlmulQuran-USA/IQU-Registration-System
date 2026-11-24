# Builds the WordPress upload zip without the Claude/dev files listed in .distignore.
# Run from the plugin folder:  powershell -ExecutionPolicy Bypass -File .\make-release.ps1
$ErrorActionPreference = "Stop"
$root = (Get-Location).Path
if (-not (Test-Path "$root\iqu-registration.php")) { Write-Host "Run inside the plugin folder." -ForegroundColor Red; exit 1 }

$ver = (Select-String -Path "$root\iqu-registration.php" -Pattern "define\('IQU_VERSION',\s*'([^']+)'").Matches[0].Groups[1].Value
$ignore = Get-Content "$root\.distignore" | ForEach-Object { $_.Trim() } | Where-Object { $_ -and -not $_.StartsWith("#") }
$out = Join-Path (Split-Path $root) "iqu-registration-$ver.zip"
if (Test-Path $out) { Remove-Item $out -Force }

# .NET ZipFile with forward-slash entry names (Compress-Archive on PowerShell 5 writes backslashes,
# which break on Linux hosts).
Add-Type -AssemblyName System.IO.Compression, System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::Open($out, "Create")
$count = 0
try {
  Get-ChildItem -Path $root -Recurse -File -Force | ForEach-Object {
    $rel = $_.FullName.Substring($root.Length + 1)
    $skip = $false
    foreach ($part in ($rel -split '[\\/]')) { foreach ($pat in $ignore) { if ($part -like $pat) { $skip = $true } } }
    if (-not $skip) {
      $entry = "iqu-registration/" + ($rel -replace '\\', '/')
      [void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $_.FullName, $entry)
      $count++
    }
  }
} finally { $zip.Dispose() }
Write-Host "Built $out ($count files)" -ForegroundColor Green
