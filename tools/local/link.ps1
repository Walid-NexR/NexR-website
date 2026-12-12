<#
  Koppelt het thema en de plugin uit deze repository aan de LocalWP-site via directory junctions.
  Zo werk je in Git en zie je wijzigingen direct op http://nexr.local.
#>
$repo = Split-Path (Split-Path $PSScriptRoot)
$wpc  = if ($env:NEXR_LOCAL_SITE_PATH) { Join-Path $env:NEXR_LOCAL_SITE_PATH 'wp-content' } else { "$env:USERPROFILE\Local Sites\nexr\app\public\wp-content" }
foreach ($item in @('themes\nexr', 'plugins\nexr-core')) {
	$link = Join-Path $wpc $item
	if (Test-Path $link) { Write-Host "Bestaat al: $link"; continue }
	New-Item -ItemType Junction -Path $link -Target (Join-Path $repo "wp-content\$item") | Out-Null
	Write-Host "Gekoppeld: $link"
}
