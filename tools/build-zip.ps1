# Builds releases/biz-forms-<version>.zip for upload under Plugins > Add New > Upload Plugin.
# Only files tracked by git go in, under a top folder "biz-forms/", with forward slashes
# (Windows PowerShell's Compress-Archive writes backslashes, which break on Linux hosts).
# Usage: powershell -File tools\build-zip.ps1 [-Git <path to git.exe>]
param([string]$Git = 'git')

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$version = (Select-String -Path 'biz-forms.php' -Pattern "define\( 'BIZFORMS_VERSION', '([^']+)'" ).Matches[0].Groups[1].Value
$files = & $Git ls-files | Where-Object { $_ -notmatch '^(\.gitignore|\.gitattributes|tools/|releases/)' }

New-Item -ItemType Directory -Force 'releases' | Out-Null
$zipPath = Join-Path $root "releases\biz-forms-$version.zip"
if (Test-Path $zipPath) { Remove-Item $zipPath }

Add-Type -AssemblyName System.IO.Compression, System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::Open($zipPath, 'Create')
try {
	foreach ($f in $files) {
		[System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, (Join-Path $root $f), "biz-forms/$f", 'Optimal') | Out-Null
	}
} finally {
	$zip.Dispose()
}
"$zipPath  ($([math]::Round((Get-Item $zipPath).Length / 1KB)) KB, $($files.Count) files)"
