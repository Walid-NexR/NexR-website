# Nieuwe website als testomgeving op nexr.nl

Doel: de nieuwe site draait volledig werkend (formulieren, e-mail, klantenportaal, beheer, webhooks) op een apart adres, terwijl de huidige nexr.nl ongewijzigd blijft. De testomgeving is niet openbaar en niet vindbaar in Google.

## Keuze: subdomein, niet een submap

**Aanbevolen: `nieuw.nexr.nl`** met een eigen WordPress-installatie en een eigen database.

- De huidige site op nexr.nl wordt niet aangeraakt: geen gedeelde database, plugins of `.htaccess`.
- Bij livegang verhuist de site in één stap van het subdomein naar nexr.nl, en het subdomein kan daarna weg.
- Een submap (`nexr.nl/nieuwe-website`) zit in de map van de huidige site. Dat geeft kans op botsende rewrite-regels en caching, en bij livegang veranderen alle adressen van `/nieuwe-website/...` naar `/...`.

## Huidige hosting (vastgesteld 23-12-2026)

- nexr.nl wordt beheerd door **Mooi Online** (webbureau). De site draait op hun server `server10.ersitehosting.com` met LiteSpeed en het hostingpaneel **DirectAdmin**.
- De e-mail van nexr.nl loopt via **Microsoft 365** (MX: `nexr-nl.mail.protection.outlook.com`). Dat sluit aan op de SMTP-koppeling met Microsoft 365 hieronder.
- De DNS van nexr.nl staat ook bij die server. Daar komt dus ook het subdomein.

## Wat er op de hosting nodig is

| Onderdeel | Eis |
|---|---|
| PHP | 8.5 (getest met 8.5.14 op 23-12-2026; 8.2 is eind 2026 niet meer ondersteund). 8.4 kan ook. |
| Database | MySQL 8 of MariaDB 10.6+, een nieuwe, lege database |
| Subdomein | `nieuw.nexr.nl`, met een eigen map |
| SSL | Een (gratis) Let's Encrypt-certificaat voor het subdomein |
| Ruimte | ± 300 MB (uploads ± 85 MB, plus WordPress en plugins) |
| Toegang | Inloggen op het hostingpaneel; liefst ook SFTP of SSH |

## Wat er meegaat

- Thema `nexr` en plugin `nexr-core` (uit deze repository).
- Plugins: Elementor en Yoast SEO (gratis versies, opnieuw te installeren).
- Alle pagina's, berichten, boekjes, trainingen, mensen, ervaringen en menu's (database).
- Uploads (afbeeldingen inclusief WebP-versies, pdf's).

## Wat er níet meegaat

- Testaanvragen, de mail-log, het logboek en de lokale testaccounts van het klantenportaal.
- Het lokale beheerwachtwoord: op de testomgeving maak je een nieuw beheeraccount aan.
- Geheimen: die komen alleen in `wp-config.php` op de server of in de plugin-instellingen.

## Afscherming tijdens het testen

1. **Instellingen › Lezen › Zoekmachines ontmoedigen** blijft aan (noindex).
2. **Afgeschermd met een wachtwoord**, via de "beveiligde map" (basic auth) in het hostingpaneel. Zo ziet alleen wie het wachtwoord heeft de site. Dat wachtwoord deel je niet via de chat.
3. Geen links vanaf de huidige nexr.nl.

## Automatiseringen laten werken

| Automatisering | Wat er nodig is |
|---|---|
| **E-mail** (bevestigingen, uitnodigingen, wachtwoordlinks, meldingen aan NexR) | Een SMTP-plugin met Microsoft 365 (WP Mail SMTP of FluentSMTP). Een Microsoft 365-beheerder keurt de koppeling goed. Zet daarna **Aanvragen › Instellingen › E-mail** op "versturen". Eerst testen met eigen adressen. |
| **Formulieren en aanvragen** | Werken direct. Kies bij Aanvragen › Instellingen welke adressen een melding krijgen. |
| **Klantenportaal en beheer** | Werken direct. Maak echte klantaccounts pas aan als de e-mail werkt, want de uitnodiging gaat per mail. |
| **Dagelijkse opschoning** (bewaartermijnen) | Loopt via WP-Cron. Beter: een echte cronjob in het hostingpaneel die elke 15 minuten `wp-cron.php` aanroept, en in `wp-config.php` `define( 'DISABLE_WP_CRON', true );`. |
| **Webhook** (Power Automate, Zapier of Make) | `NEXR_WEBHOOK_URL` en eventueel `NEXR_WEBHOOK_SECRET` in `wp-config.php`. Zie [INTEGRATIES.md](INTEGRATIES.md). |
| **Mailchimp, Cirqll, Leadinfo** | Zie [INTEGRATIES.md](INTEGRATIES.md). Leadinfo en analytics alleen met een cookie-/consenttool. |

Let op: de **nieuwsbrief**, **downloadlinks** en **wachtwoordlinks** bevatten het adres van de testomgeving. Na de livegang werken die links naar `nieuw.nexr.nl` niet meer. Gebruik de testomgeving dus voor tests, niet voor echte inschrijvingen.

## Stappen

1. Hosting: subdomein, lege database en SSL aanmaken; map afschermen met een wachtwoord.
2. WordPress installeren op het subdomein (via de installer van de hosting, of handmatig).
3. Database van nexr.local exporteren met de adressen omgezet naar `https://nieuw.nexr.nl` en zonder testgegevens; importeren.
4. Thema, `nexr-core`, uploads en de plugins Elementor en Yoast SEO plaatsen.
5. Nieuw beheeraccount aanmaken, het lokale account verwijderen.
6. Permalinks opslaan, Elementor-css opnieuw genereren (Elementor › Hulpmiddelen).
7. SMTP koppelen en testen, daarna de e-mail op "versturen" zetten.
8. Rondgang: alle pagina's, alle formulieren, inloggen in portaal en beheer, en een test-e-mail.

## Bij livegang (later)

Domein `nexr.nl` naar de nieuwe installatie laten wijzen (of de site verhuizen), adressen omzetten met search-replace, "Zoekmachines ontmoedigen" uitzetten, afscherming eraf, en 301-redirects van oude adressen van de huidige site naar de nieuwe.

## Stand op 23-12-2026

- Subdomein `nieuw.nexr.nl` aangemaakt in DirectAdmin (map `domains/nieuw.nexr.nl/public_html`, buiten de huidige site).
- Bestanden geüpload via File Manager en uitgepakt; rechten op 755 (mappen) en 644/755 (bestanden).
- Database `nexrnl_nieuw` geïmporteerd (aparte database; de database van de huidige site is niet aangeraakt).
- Map afgeschermd met een wachtwoord (basic auth). Gegevens staan alleen lokaal, buiten de repository.
- **Nog open:** SSL-certificaat voor `nieuw.nexr.nl`. Er is één certificaat voor heel nexr.nl (nexr.nl, www, mail); de automatische aanvraag (ACME) staat op de server uit. Een nieuw certificaat aanvragen vervangt dat van de live site, dus alleen in overleg met de hostingpartij.
- Daarna: permalinks opslaan, Elementor-css opnieuw genereren, rondgang.
