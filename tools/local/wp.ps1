<#
  WP-CLI uitvoeren tegen de LocalWP-site "NexR", met de PHP- en MySQL-instellingen van Local.
  Voorbeeld:  .\tools\local\wp.ps1 plugin list
  Pas $SiteId aan als je de site in Local opnieuw aanmaakt (zie %APPDATA%\Local\sites.json).
#>
param(
	[Parameter(ValueFromRemainingArguments = $true)] [string[]] $WpArgs
)
$SiteId   = if ($env:NEXR_LOCAL_SITE_ID) { $env:NEXR_LOCAL_SITE_ID } else { 'ZrGDwdTfjc' }
$SitePath = if ($env:NEXR_LOCAL_SITE_PATH) { $env:NEXR_LOCAL_SITE_PATH } else { "$env:USERPROFILE\Local Sites\nexr\app\public" }
$php  = Get-ChildItem "$env:APPDATA\Local\lightning-services" -Directory -Filter 'php-8*' | Sort-Object Name -Descending | Select-Object -First 1 | ForEach-Object { "$($_.FullName)\bin\win64\php.exe" }
$ini  = "$env:APPDATA\Local\run\$SiteId\conf\php\php.ini"
$phar = "$env:LOCALAPPDATA\Programs\local\resources\extraResources\bin\wp-cli\wp-cli.phar"
if (-not (Test-Path $ini)) { Write-Error "Start de site eerst in LocalWP (php.ini niet gevonden: $ini)"; exit 1 }
$env:PHPRC = Split-Path $ini
$env:MYSQL_HOME = "$env:APPDATA\Local\run\$SiteId\conf\mysql"
$env:WP_CLI_DISABLE_AUTO_CHECK_UPDATE = '1'
& $php -c $ini -d memory_limit=1024M -d display_startup_errors=0 $phar --path="$SitePath" @WpArgs
exit $LASTEXITCODE
