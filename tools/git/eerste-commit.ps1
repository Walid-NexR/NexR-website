<#
  Zet deze map onder Git op een feature-branch en maakt de eerste commit. Pusht NIET.
  Vereist: Git voor Windows (https://git-scm.com/download/win).
  Optioneel: -Remote <url van de bestaande NexR-repository> koppelt de remote "origin" (zonder te pushen).
  Heeft de bestaande repository al inhoud op main, clone die dan liever en kopieer deze map erin
  op een nieuwe branch; zo deelt de branch de geschiedenis van main en kan er een pull request van komen.
#>
param([string] $Remote = '', [string] $Branch = 'feature/nexr-wordpress-site')
$ErrorActionPreference = 'Stop'
$repo = Split-Path (Split-Path $PSScriptRoot)
Set-Location $repo
if (-not (Get-Command git -ErrorAction SilentlyContinue)) { Write-Error 'Git is niet geïnstalleerd.'; exit 1 }

if (-not (Test-Path (Join-Path $repo '.git'))) {
	git init -b main | Out-Null
	git commit --allow-empty -m "Start repository" | Out-Null
}
if ($Remote) {
	if (git remote) { Write-Host 'Remote bestaat al; niet gewijzigd.' } else { git remote add origin $Remote }
}
git checkout -B $Branch

git add -A
# Veiligheidscontrole: niets met persoonsgegevens, media of geheimen in de staging area.
$bad = git diff --cached --name-only | Where-Object { $_ -match '\.(sql|pdf|docx?|xlsx?|csv|jpe?g|png|zip|env|log)$|seed-inhoud|wp-config|uploads/' }
if ($bad) { git reset | Out-Null; Write-Error ("Geblokkeerd, deze bestanden horen niet in Git:`n" + ($bad -join "`n")); exit 1 }

git commit -m @'
NexR-website: thema, plugin, seed en documentatie

Eigen WordPress-thema en plugin voor de nieuwe NexR-website, met
Elementor-pagina's, formulieren met aanvragenbeheer, beveiligde
boekje-downloads, nieuwsbrief met dubbele opt-in, SEO-basis en
integratiepunten zonder ingebouwde sleutels.

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
'@
git log --oneline -n 3
Write-Host "Klaar. Pushen (na controle): git push -u origin $Branch"
