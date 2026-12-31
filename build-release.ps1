# Builds the WordPress.org release zip for Tested Up To.
# Run from the plugin folder:  .\build-release.ps1
# Output: ..\tested-up-to.zip  (top-level folder "tested-up-to", forward-slash paths)

$ErrorActionPreference = 'Stop'

$Slug       = 'tested-up-to'
$Project    = $PSScriptRoot
$IgnoreFile = Join-Path $Project '.distignore'
$OutputZip  = Join-Path (Split-Path $Project -Parent) "$Slug.zip"

if (-not (Test-Path $IgnoreFile)) {
    Write-Host '.distignore not found in the plugin folder.' -ForegroundColor Red
    exit 1
}

# Read the ignore rules (skip comments and blank lines).
$Rules = Get-Content $IgnoreFile |
    ForEach-Object { $_.Trim() } |
    Where-Object { $_ -ne '' -and -not $_.StartsWith('#') }

function Test-Ignored {
    param([string]$RelativePath)

    $Path = $RelativePath.Replace('\', '/')
    $Name = Split-Path $Path -Leaf

    foreach ($Rule in $Rules) {
        $Clean = $Rule.TrimEnd('/')
        if ($Path -like $Clean -or $Name -like $Clean) { return $true }
        # A rule that names a folder ignores everything inside it.
        if ($Path -like "$Clean/*" -or $Path -like "*/$Clean/*") { return $true }
    }
    return $false
}

if (Test-Path $OutputZip) { Remove-Item $OutputZip -Force }

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

$Zip   = [System.IO.Compression.ZipFile]::Open($OutputZip, 'Create')
$Count = 0

try {
    Get-ChildItem -Path $Project -Recurse -File -Force | ForEach-Object {
        $Relative = $_.FullName.Substring($Project.Length + 1)

        if (Test-Ignored $Relative) { return }

        $EntryName = "$Slug/" + $Relative.Replace('\', '/')
        [void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
            $Zip, $_.FullName, $EntryName, 'Optimal'
        )
        $Count++
    }
}
finally {
    $Zip.Dispose()
}

Write-Host "`nRelease zip created." -ForegroundColor Green
Write-Host "Location: $OutputZip"
Write-Host "Files included: $Count"
Write-Host 'Check the contents before uploading. Expect about 37 files: build, includes, src, readme.txt, tested-up-to.php and uninstall.php.'
