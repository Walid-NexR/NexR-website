# NexR-website (WordPress + Elementor)

Eigen thema en plugin voor de nieuwe website van NexR, gebouwd voor WordPress met Elementor (Pro).

| Map | Inhoud |
|---|---|
| `wp-content/themes/nexr/` | Thema: huisstijl, header/footer, blog (archief, artikel, gerelateerde artikelen), 404, Elementor-ondersteuning (ook Theme Builder-locaties). |
| `wp-content/plugins/nexr-core/` | Plugin: formulieren (contact, boekje, partner worden, PI-vragenlijst, nieuwsbrief), beheer van aanvragen, beveiligde boekje-downloads, nieuwsbrief met dubbele opt-in, privacy (bewaartermijnen, export/verwijderen), SEO-basis, Elementor-widget "NexR blok", integratiepunten. |
| `tools/local/` | PowerShell-hulpjes voor LocalWP: `wp.ps1` (WP-CLI), `link.ps1` (thema en plugin koppelen), `seed.ps1` (site opbouwen). |
| `tools/seed/seed.php` | Bouwt pagina's (Elementor), menu's, blog, boekjes, team en instellingen op. Herhaalbaar. |
| `docs/` | `INTEGRATIES.md` en de oplevernotitie. |

## Lokaal opzetten

1. Maak in LocalWP een site (nginx, PHP 8.2+), installeer Elementor (en Elementor Pro als je de licentie hebt).
2. `.\tools\local\link.ps1` koppelt thema en plugin uit deze map aan de site.
3. Activeer thema **NexR** en plugin **NexR Core** (of `.\tools\local\wp.ps1 theme activate nexr`).
4. Zet de map `seed-inhoud` (niet in Git: namen, citaten, foto's, artikelen) naast deze repository en draai `.\tools\local\seed.ps1`.

## Wat bewust niet in Git staat

Persoonsgegevens, inhoud met namen, foto's, pdf's, databases, uploads, `wp-config.php`, sleutels en cache. Zie `.gitignore`.

## Lettertype

Plus Jakarta Sans (SIL Open Font License, zie `assets/fonts/OFL.txt`). De lettertypen uit het huisstijlhandboek (TT Norms, Helvetica) zijn commercieel gelicenseerd en zitten daarom niet in het thema.
