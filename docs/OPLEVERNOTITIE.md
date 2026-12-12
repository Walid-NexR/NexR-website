# Oplevernotitie NexR-website (lokaal)

*Stand: 12 december 2026. Alles staat lokaal in LocalWP; er is niets live gezet en de productiesite is niet aangeraakt.*

## In het kort

- **Lokale site:** http://nexr.local (LocalWP, site "NexR"). Beheer: http://nexr.local/wp-admin.
- **Inloggen:** gebruiker `nexr-admin`. Het wachtwoord staat in `%USERPROFILE%\Local Sites\nexr\LOKALE-BEHEERDER-LOGIN.txt` (buiten de repository). Verander het als je de site deelt.
- **Code:** `nexr-website\` in deze map (thema `nexr`, plugin `nexr-core`, tools, documentatie). Thema en plugin zijn via een koppeling (junction) actief in LocalWP, dus wijzigingen in deze map zie je direct op de site.
- **Inhoud met namen, citaten, foto's en artikelen:** `seed-inhoud\`, bewust buiten Git.

## Bewust weggelaten

- Het onderdeel **"persoonlijk advies"** uit het projectplan is volledig genegeerd. Er is dus geen maatwerk-React/Supabase/Vercel-site, geen klantportaal, geen Info-box en geen belofte over reactietijd gebouwd.
- **Geen verzonnen claims.** Teksten, citaten, partners en PI-informatie komen uit de huidige nexr.nl, het NexR-boekje, de PI-korte uitleg en de naamsbekendheid-map. Waar inhoud ontbrak, is het onderdeel weggelaten of als verborgen concept klaargezet.
- **Geen prijzen** uit het oude conceptdocument. Ook geen PI-marketingcijfers, behalve "sinds 1955".
- **Partnerfoto's niet gebruikt:** partners staan met voornaam, rol en tagline zoals op de live-site, met een monogram in plaats van een foto.
- **Artikel "Competentie- vs. talentmanagement":** staat als **concept**, omdat het claims bevat zonder bronvermelding. Eerst laten controleren, dan publiceren.
- **Artikel "Succesvolle leiders":** niet geplaatst, omdat het interne notities met klant- en persoonsnamen bevat.

## Pagina's

| Pagina | URL | Opmerking |
|---|---|---|
| Home | `/` | Why/How, NexR Optimum, aanpak, werkwijze, PI-teaser, klantervaringen, kennisbank, boekje-formulier, CTA |
| Wat we doen | `/wat-we-doen/` | Vier elementen, aanbod (Perspectief, Programma, Partnership), programma's, diagnose/intake, klantervaringen |
| The Predictive Index | `/the-predictive-index/` | Uitleg voor nieuwkomers, drie assessments, rol NexR, stappen, ervaringen, veelgestelde vragen (met FAQ-structured data), PI-boekje |
| Probeer de PI-vragenlijst | `/pi-vragenlijst/` | Formulier en daarna de bestaande PI-link |
| Wie zijn we | `/wie-zijn-we/` | Team, partners, "Partner worden" met formulier (`#partner-worden`) |
| Kennisbank (blog) | `/kennisbank/` | Categorieën, uitgelichte afbeeldingen, auteur/datum, leestijd, gerelateerde artikelen |
| Downloads | `/downloads/` | Twee boekjes, aanvraagformulier |
| Contact | `/contact/` | Formulier en contactgegevens |
| Privacyverklaring | `/privacyverklaring/` | **Laat juridisch controleren vóór livegang** |
| Bedankpagina's | `/bedankt/`, `/bedankt-boekje/`, `/bedankt-partner/`, `/bedankt-pi-vragenlijst/`, `/bedankt-nieuwsbrief/`, `/nieuwsbrief/` | Noindex, uitgesloten van de sitemap |
| Concepten (verborgen) | "Klantverhalen (concept)", "Agenda (concept)" | Pas publiceren als er goedgekeurde inhoud is |

## Inhoud bewerken

- **Pagina's:** Pagina's › kies een pagina › **Bewerken met Elementor**. Secties gebruiken vaste CSS-klassen (zoals `nx-section`, `nx-split`, `nx-card-box`, `nx-grid-3`), zodat alles in huisstijl blijft. Kopieer een bestaande sectie om een nieuwe te maken.
- **Widget "NexR blok"** (in Elementor, groep NexR): formulieren, boekjes, team, partners, klantervaringen, kennisbank-artikelen en het NexR Optimum. Kies het blok en de opties; codes zijn niet nodig.
- **Team en partners:** menu **Team & partners**. Groep "Team" of "Partners", met rol, tagline en volgorde.
- **Klantervaringen:** menu **Klantervaringen**. Neem alleen citaten op waarvoor toestemming is.
- **Boekjes:** Aanvragen › **Boekjes**. Titel, korte tekst, omslag en pdf-upload. De pdf komt in een afgeschermde map buiten de website.
- **Contactgegevens, knoppen en socials:** Weergave › Customizer › "NexR: contact en knoppen".
- **Menu's:** Weergave › Menu's (Hoofdmenu, Footermenu, Juridisch).
- **Blog:** Berichten › Nieuw bericht. Kies een categorie en een uitgelichte afbeelding, en vul onderaan de **SEO-titel en metabeschrijving** in. Gerelateerde artikelen verschijnen automatisch.

## Aanvragen beheren

Alles staat onder het menu **Aanvragen**, met een teller voor nieuwe aanvragen.

- **Wat er binnenkomt:** contact, boekje, partner worden, PI-vragenlijst en nieuwsbrief.
- **Wat je kunt doen:** filteren op soort en status, zoeken op e-mailadres, de status zetten (nieuw, in behandeling, afgehandeld), een interne notitie toevoegen en een aanvraag definitief verwijderen. Bij boekje-aanvragen zie je de downloads.
- **Rechten:** alleen beheerders en redacteuren kunnen aanvragen zien.
- **Bewaartermijnen** (Aanvragen › Instellingen, aanpasbaar): de dagelijkse opschoning verwijdert aanvragen automatisch.

  | Soort | Bewaartermijn |
  |---|---|
  | Boekje | 90 dagen |
  | Contact, partner, PI-vragenlijst | 365 dagen |
  | Onbevestigde of uitgeschreven nieuwsbrief | 30 dagen |

- **Persoonsgegevens:** export en verwijderen op verzoek via Extra › Persoonlijke gegevens exporteren/wissen.
- **Downloadlinks:** persoonlijk en onvoorspelbaar. Standaard 7 dagen geldig en maximaal 5 downloads, allebei instelbaar.
- **E-mail:** staat op **"alleen loggen"**, dus er wordt niets verstuurd. Je ziet de berichten bij Aanvragen › **Mail-log**. Zet dit pas op "versturen" op de live-site, met een SMTP-koppeling (Microsoft 365).
- **Meldingen:** beheerders krijgen een melding met alleen een link naar de aanvraag, zonder persoonsgegevens in de mail.

## Elementor Pro

De site werkt met **gratis Elementor** (4.4.3 lokaal). Alle pagina's zijn daarin bewerkbaar. Er is geen Pro-licentie geïnstalleerd en er is ook niet om gevraagd.

Met **Elementor Pro** komt er bij:
- **Theme Builder:** het thema heeft alle Pro-locaties geregistreerd. Maak je in Theme Builder een header, footer, single- of archieftemplate, dan neemt Elementor het over van de thema-header en -footer. Zonder Pro blijven de nette thema-versies actief.
- **Pro-widgets** zoals Posts en Forms. Die zijn niet nodig: de NexR-formulieren zijn beter afgeschermd en slaan op in Aanvragen.

Installeer Pro via je Elementor-account (Plugins › Nieuwe plugin › Uploaden) en activeer de licentie in Elementor › Licentie.

## Integraties

Zie `nexr-website\docs\INTEGRATIES.md`.

- Er zijn geen nep-koppelingen en geen sleutels.
- Er is een webhook-aansluiting voor Power Automate, Zapier of Make. Die stel je in via `wp-config.php` en hij staat lokaal en in testmodus uit.
- Overzicht per systeem:

  | Systeem | Route |
  |---|---|
  | Microsoft 365 | SMTP-plugin en Power Automate |
  | Mailchimp | Officiële plugin, of de webhook na bevestiging |
  | Cirqll | Via de webhook (eerst bij Cirqll navragen welke route zij ondersteunen) |
  | Leadinfo | Officiële code via een consenttool |

## Uitgevoerde controles

- **Pagina's in beeld:** alle hoofdpagina's bekeken op desktop (1440 px) en mobiel (390 px).
- **Toegankelijkheid:** op elke pagina precies één H1, alle formuliervelden hebben een label, alle afbeeldingen hebben een alt-tekst (leeg bij decoratieve kaartafbeeldingen), en `lang="nl-NL"` staat ingesteld. Verder zichtbare focusstijl, skip-link, toetsenbordmenu (Escape), ondersteuning voor verminderde beweging en hoog contrast.
- **Formulieren getest:** contact (eerst met fouten, dan geldig), boekje met nieuwsbrief, partner, PI-vragenlijst en nieuwsbrief.
  - Alle vijf leiden naar de juiste bedankpagina.
  - De aanvragen staan in de admin met status.
  - De downloadlink levert de pdf en weigert na 5 downloads (410). Een verzonnen link geeft ook 410.
  - Nieuwsbrief-bevestiging werkt en de link is maar één keer bruikbaar.
- **Geen echte e-mail:** Mail-log toont 10 gelogde berichten. Mailpit van LocalWP heeft geen formulierberichten ontvangen.
- **SEO:**
  - Titels en metabeschrijvingen per pagina, Open Graph en JSON-LD (Organization, WebSite, BlogPosting, FAQPage).
  - De sitemap bevat alleen inhoudspagina's; bedankpagina's zijn noindex.
  - De lokale site staat op "zoekmachines ontmoedigen". **Zet dit live uit** bij Instellingen › Lezen.
- **Beveiliging:**
  - Pdf's liggen buiten de webroot en de uploadmap geeft geen lijst.
  - Auteursarchieven en de gebruikers-REST-API zijn dicht, zodat inlognamen niet uitlekken.
  - Formulieren hebben een nonce, honeypot, tijdcontrole en limiet per verbinding.
- **Code:** alle PHP-bestanden zonder syntaxfouten (PHP 8.2).
- **Testaanvragen:** in de lokale database staan 6 testaanvragen met `@example.test`-adressen. Verwijder ze gerust via Aanvragen.

## Git-status en wat er nodig is

- **Git is niet geïnstalleerd** op deze pc. Installatie via winget vroeg om beheerdersrechten en is niet doorgegaan, dus er is **nog geen commit** gemaakt.
- **Alles staat klaar:**
  - `.gitignore` sluit persoonsgegevens, media, pdf's, databases, `wp-config.php`, sleutels en cache uit.
  - `README.md` en `docs/` zijn geschreven.
  - `tools\git\eerste-commit.ps1` maakt de branch `feature/nexr-wordpress-site` en de eerste commit. Het controleert vooraf op verboden bestanden en pusht niet.
- **Nodig van jou:**
  1. Installeer Git voor Windows (vraagt om beheerdersrechten).
  2. Laat weten wat de URL van de bestaande NexR-repository is, en zorg dat je op deze pc bij GitHub bent ingelogd (bijv. via Git Credential Manager of GitHub Desktop).
  3. Run daarna in `nexr-website`:

     ```powershell
     .\tools\git\eerste-commit.ps1
     ```

     Pushen naar de feature-branch kan pas na jouw controle. Er wordt niet geforceerd en main wordt niet gewijzigd.

## Open punten vóór livegang

1. Privacyverklaring juridisch laten controleren. Daarna een cookie-/consenttool kiezen als Leadinfo of analytics wordt toegevoegd.
2. E-mail via een SMTP-plugin met Microsoft 365 en daarna Aanvragen › Instellingen op "versturen" zetten.
3. Toestemming controleren voor de genoemde klanten en citaten (bron: de huidige site).
4. Het talentmanagement-artikel inhoudelijk laten checken, en de conceptpagina's "Klantverhalen" en "Agenda" vullen of laten staan.
5. Eventueel Elementor Pro installeren voor Theme Builder.
6. Bij livegang: zoekmachines toestaan (Instellingen › Lezen) en een eigen beheerwachtwoord instellen.
