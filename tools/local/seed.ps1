<#
  Bouwt de lokale NexR-site op met het seed-script.
  De inhoud met namen, de artikelen en de foto's staan bewust BUITEN Git, in de map "seed-inhoud"
  naast deze repository. De boekje-pdf's komen uit de map "NexR Partners - 1. Naamsbekendheid".
#>
param(
	[string] $Content = (Join-Path (Split-Path (Split-Path (Split-Path $PSScriptRoot))) 'seed-inhoud'),
	[string] $Sources = (Join-Path (Split-Path (Split-Path (Split-Path $PSScriptRoot))) 'NexR Partners - 1. Naamsbekendheid')
)
$env:NEXR_SEED_CONTENT = $Content
$env:NEXR_SEED_IMG     = Join-Path $Content 'afbeeldingen'
$env:NEXR_SEED_SOURCES = $Sources
& (Join-Path $PSScriptRoot 'wp.ps1') eval-file (Join-Path (Split-Path $PSScriptRoot) 'seed\seed.php')
