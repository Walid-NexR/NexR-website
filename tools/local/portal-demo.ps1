<#
  Zet fictieve voorbeelddata in het klantenportaal van de LOKALE site (accounts, materiaal, trainingen, merch).
  De wachtwoorden van de testaccounts komen in PORTAAL-TESTACCOUNTS.txt naast de LocalWP-site, nooit in Git.
  Verwijderen: tools\local\portal-demo.ps1 -Remove
#>
param([switch] $Remove)
if ($Remove) { $env:NEXR_DEMO_REMOVE = '1' } else { Remove-Item Env:NEXR_DEMO_REMOVE -ErrorAction SilentlyContinue }
& (Join-Path $PSScriptRoot 'wp.ps1') eval-file (Join-Path (Split-Path $PSScriptRoot) 'seed\portal-demo.php')
