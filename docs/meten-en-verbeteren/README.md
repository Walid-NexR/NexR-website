# Meten, visualiseren en verbeteren: NexR-website

Verbeterronde van 14 december 2026 op de lokale WordPress-site (`http://nexr.local`).
Volgorde van werken: eerst vaststellen welke echte data er is, dan bevindingen met beredenering en visualisatie
(als tussenstap voorgelegd), daarna pas wijzigen.

> **Alles in dit rapport over aandacht, leesvolgorde of verwacht gedrag is een UX-expertbeoordeling (hypothese).
> Het is géén gemeten bezoekersdata.**

---

## 1. Databronnen, periode, dekking en beperkingen

| Bron | Wat er is | Gebruikt? | Beperking |
|---|---|---|---|
| Live nexr.nl: broncode en Google Tag Manager-container | GA4 (`G-RGVJWRJYT2`) via GTM (`GTM-TJ6C6Q2`); in de container ook Leadinfo en LinkedIn Insight | Alleen vastgesteld dát deze tags er zijn | Geen toegang tot de GA4-property: er zijn **geen** bezoekcijfers, paden of conversies bekeken |
| Live nexr.nl: toestemming | Complianz cookiebanner (opt-in; functioneel, voorkeuren, marketing) | Ja, als randvoorwaarde voor meten | Hoeveel bezoekers toestemming geven is onbekend |
| Google Search Console | Niet beschikbaar in deze werkplek | Nee | Zoektermen, vertoningen en posities onbekend |
| Heatmap / sessie-opnames | Geen tool gevonden (geen Hotjar, Microsoft Clarity of vergelijkbaar) | n.v.t. | Zie hoofdstuk 2 |
| Nieuwe lokale site | Geen analytics, geen trackers (bewust) | n.v.t. | Lokaal; er zijn geen echte bezoekers |
| Inhoud | Beide boekje-pdf's, de PI-video, de live teampagina, de eigen fotomappen | Ja | Beoordeeld door een expert, niet door gebruikers |

**Periode:** momentopname van 14 december 2026. **Dekking:** de pagina's Home, Wat we doen, The Predictive Index,
Wie zijn we, Kennisbank en Downloads, op 1440 px (desktop) en 390 px (mobiel).

Er zijn **geen** bezoekersaantallen, klikpercentages, scrolldieptes, zoekvolumes of populariteitscijfers gebruikt
of verzonnen.

## 2. Heatmapbevindingen

**Geen echte heatmapdata beschikbaar.** Op nexr.nl draait geen heatmap- of sessie-opnametool, en de nieuwe site meet
nog niets. Daarom staat er in dit rapport bewust geen heatmap: een gesimuleerde heatmap zou de indruk wekken dat er
gedrag is gemeten. Hoe je dat wél kunt meten, staat in hoofdstuk 6.

### 2b. Voorspelde aandacht (onderzoeksgebaseerd, géén meting)

Op verzoek is daarnaast een **voorspellingsheatmap** gemaakt: een model dat gepubliceerd eye-trackingonderzoek toepast
op de echte opbouw van de pagina (posities van koppen, tekst, knoppen en beeld). Zie
[`heatmap-vergelijking.html`](heatmap-vergelijking.html) en de wireframe [`ideale-indeling.html`](ideale-indeling.html).

Modelregels en bronnen (Nielsen Norman Group):
- 57 % van de kijktijd in het eerste scherm, 74 % in de eerste twee; boven de vouw ruim 65 % in de bovenste helft
  ([Scrolling and attention](https://www.nngroup.com/articles/scrolling-and-attention/)).
- Linkerhelft ca. 69 % van de kijktijd ([Horizontal attention leans left](https://www.nngroup.com/articles/horizontal-attention-leans-left/)).
- Koppen en begin van regels worden eerst gescand ([F-pattern](https://www.nngroup.com/articles/f-shaped-pattern-reading-web-content/),
  [text scanning patterns](https://www.nngroup.com/articles/text-scanning-patterns-eyetracking/)).
- Knoppen en beeld krijgen extra gewicht (aanname van het model).

Uitkomst (model, desktop): op de huidige homepage valt het aanbod (3 routes) in scherm 4 met ca. 2 % van de
voorspelde aandacht, klantervaringen en het boekje elk onder 1 %. In de ideale indeling (aanbod direct na de kop,
dan één klantervaring, Optimum, boekje, kennisbank, kennismaken) stijgt het aanbod naar ca. 24 %, de klantervaring
naar ca. 6 % en het boekje naar ca. 4 %. Dit zijn modeluitkomsten om keuzes te onderbouwen; pas meting na livegang
(hoofdstuk 6) laat zien of het klopt.

## 3. Beredenering (bevinding → bewijs → betekenis → voorstel → hoe meten)

Feiten zijn vastgesteld in code, pdf of op de live site. "Betekenis" is interpretatie, "Voorstel" is aanbeveling.

| # | Bevinding (feit) | Bewijs | Betekenis (interpretatie) | Voorstel (aanbeveling) | Hoe meten |
|---|---|---|---|---|---|
| 1 | Kopfoto Wie zijn we toont een romp zonder hoofd, desktop en mobiel | `img/voor-wie-zijn-we-hero.jpg`, `img/voor-wie-zijn-we-mobiel.jpg`; bronfoto staand in liggend kader | Afstandelijk op een pagina over mensen | Liggende groepsfoto uit de eigen PI-eventshoot (okt. 2024), beeldfocus boven | Visuele controle 1440/1024/768/390 px |
| 2 | "Diagnose en intake" op Wat we doen hergebruikt de homepagefoto, hoofd valt weg | Seed: beide blokken gebruikten `nexr-presentatie.jpg`; `img/voor-wat-we-doen-diagnose.jpg` | Herhaling oogt als gebrek aan beeld; afgesneden hoofd leidt af van de oproep | Eigen foto van een tafelgesprek (fotoshoot januari) | Visuele controle; later klikratio "Plan een kennismaking" (GA4-event) |
| 3 | Liggende kaders met staande foto's geven onvoorspelbare uitsnedes | CSS `nx-img-wide` = 16:10 | Risico bij elke nieuwe foto | Liggende foto's kiezen voor liggende kaders; klasse `nx-focus-top` voor beeldfocus | Visuele controle bij nieuwe foto's |
| 4 | Linda en Walid hebben geen foto | Geen aangeleverde portretten | Plaatshouder nodig | Bestaande monogram-plaatshouder behouden; géén gegenereerde portretten | n.v.t. |
| 5 | Zes partners stonden als letter, terwijl nexr.nl foto's toont | Live teampagina: elke foto direct boven de eigen naam | Een netwerk zonder gezichten is moeilijk te vertrouwen | Foto's van nexr.nl overnemen met dezelfde koppeling naam ↔ foto; voornamen zoals live | Visuele controle; naam/foto-koppeling handmatig nagelopen |
| 6 | Boekjekaarten zeiden wat erin staat, niet voor wie of waarom | Beide pdf's gelezen (zie hoofdstuk 5) | Bezoeker moet zelf de waarde bedenken | Per boekje: voor wie, wat je erin vindt, één knop die het formulier met dat boekje voorinvult | GA4-events: klik op kaartknop → formulier verzonden |
| 7 | Nieuwe PI-pagina miste de uitlegvideo van nexr.nl | Live PI-pagina: eigen mp4 (ca. 55 MB, 4:18) | Video is de snelste uitleg van PI | Dezelfde video responsief insluiten met de bestaande introzin | GA4 video-events (start, 50 %, voltooid) |
| 8 | Kennisbank: 2 gepubliceerde artikelen + 1 concept | WordPress | Weinig instappunten via zoekmachines voor kernthema's | Vier nieuwe artikelen op kernthema's, als concept met bronnen | Search Console: vertoningen/klikken per artikel na publicatie |

Verwachte leesvolgorde (hypothese, niet gemeten): grote kop → intro → knoppen → beeld. Gebaseerd op algemene
ontwerpprincipes; alleen meting kan dit bevestigen.

## 4. Gelabelde visualisatie

- [`visualisatie.html`](visualisatie.html), ook als afbeelding: [`visualisatie.png`](visualisatie.png).
  Label bovenaan: **"UX-expertbeoordeling / hypothese — geen gemeten bezoekersdata"**.
- Genummerde bevindingen op schermafbeeldingen van vóór de wijziging, een vergelijkingstabel en lijsten "Weghalen"
  en "Vermijden", in de stijl van de aangeleverde voorbeelden. Geen heatmap (zie hoofdstuk 2).
- Na-situatie: `img/na-*.jpg`.
- De afbeeldingen staan alleen lokaal (zie hoofdstuk 7); `visualisatie.html` toont ze als de map `img/` ernaast staat.

## 5. Wijzigingen per pagina

Alle wijzigingen zitten in het seed-script en de plugin/het thema, en blijven bewerkbaar in WordPress/Elementor.

**Wat we doen**
- "Begin met een goed gesprek": nieuwe foto `nexr-kennismaking-gesprek.jpg` (eigen fotoshoot januari) in plaats van
  de homepagefoto. Klasse `nx-focus-top` voor een voorspelbare uitsnede. → `img/na-wat-we-doen-diagnose.jpg`

**Wie zijn we**
- Kopfoto: `nexr-pi-event-gesprek.jpg` (eigen PI-eventshoot oktober 2024), liggend, gezichten in beeld.
  → `img/na-wie-zijn-we-hero.jpg`
- Partners Kathy, Jorian, Liz, Roos, Suzanne en Oreona: foto's overgenomen van nexr.nl/nexr-team/, gekoppeld zoals
  op de live site (elke foto staat daar direct boven de naam). Namen ongewijzigd (voornamen, zoals live).
  → `img/na-wie-zijn-we-partners.jpg`
- Linda en Walid: monogram als plaatshouder. Vervangen in WordPress via *Team & partners › [naam] › Uitgelichte
  afbeelding*; het monogram verdwijnt dan vanzelf.

**Downloads (boekjes)**
- Kaarten tonen de echte voorkant van het boekje (pagina 1 van de pdf) in plaats van een sfeerfoto.
- Per boekje een korte "voor wie" (samenvatting) en "Wat je erin vindt" (3 punten), uitsluitend op basis van de pdf:
  - *Durf te connecten* (16 pagina's): NexR Optimum; individuele coaching, teamcoaching, organisatieadvies;
    twee praktijkverhalen (CODE14, Toelevering Online) en een korte PI-introductie.
  - *The Predictive Index in het kort* (12 pagina's): de drie assessments; waarvoor organisaties PI inzetten;
    ervaringen van Leger des Heils, AMI Kappers en NLC.
  - Bewust níet overgenomen: de cijferclaims uit de PI-pdf (bijv. "50 % minder verloop", "8x betere beslissingen"),
    omdat de bron daarvan niet in de pdf staat.
- Knop per kaart: "Stuur mij dit boekje" (primair), opent het formulier met dat boekje al gekozen.
- Ongewijzigd: veilige, tijdelijke downloadlink; alleen e-mailadres verplicht; nieuwsbrief apart en optioneel.
- Bewerkbaar via *Aanvragen › Boekjes* (samenvatting = Samenvatting-veld, lijst = Inhoud-veld; editor nu aan).
- Let op: het teamoverzicht in het NexR-boekje (pagina 15) wijkt af van de huidige teampagina op nexr.nl.
  Dat staat in de pdf zelf; overweeg een nieuwe versie van het boekje.

**The Predictive Index**
- Nieuw blok "Wil je meer weten over The Predictive Index?" met de bestaande video van nexr.nl (Elementor-widget
  Video, zelf gehost, 16:9, `preload=metadata`, start op 1 s zodat er een eerste beeld zichtbaar is, geen
  downloadknop). Introzin overgenomen van de live pagina; de inhoud van de video is niet samengevat of aangevuld.
- Ondertiteling: de video heeft **ingebrande** Nederlandse ondertitels (zichtbaar in beeld). Er is geen apart
  ondertitelbestand (.vtt) en geen transcript gevonden; die zijn dus niet toegevoegd. Open punt: een transcript of
  .vtt-bestand laten maken helpt toegankelijkheid en vindbaarheid.
- → `img/na-pi-video.jpg`, `img/na-pi-video-mobiel.jpg`

**Kennisbank** (vier nieuwe artikelen, status **concept**)

Zoekintentie bepaald door de zoekresultaten per thema te bekijken (welke vragen en invalshoeken er ranken), níet
op basis van zoekvolumes: die zijn niet beschikbaar en niet verzonnen.

| Artikel | Thema / intentie | Interne links | Externe bronnen |
|---|---|---|---|
| Assessments bij werving en selectie: wanneer zet je ze in en waar let je op? | werving en selectie, HR-assessment (informatief/oriënterend) | PI-artikel, talentartikel, PI-pagina, PI-vragenlijst, contact | Rendement; The Predictive Index |
| Wat is The Predictive Index? De drie assessments uitgelegd | The Predictive Index (informatief) | alle drie andere artikelen, PI-pagina, vragenlijst, downloads | predictiveindex.com (geschiedenis, vier factoren); NexR-boekje |
| Teamontwikkeling: in welke fase zit jouw team? | teamontwikkeling, Tuckman (informatief) | Wat we doen (NexR Optimum), PI-artikel, contact, downloads | Tuckman (1965); Tuckman & Jensen (1977); University of Windsor |
| Talentontwikkeling: begin bij wat iemand drijft | talentontwikkeling (informatief/praktisch) | PI-artikel, team- en assessmentartikel, Wat we doen, vragenlijst, contact | NexR-boekje; The Predictive Index |

Elk artikel heeft een CTA, interne links en een bronnenlijst. Ze staan als concept omdat NexR de inhoud eerst
moet goedkeuren. Na publicatie kloppen de interne links vanzelf (ze verwijzen al naar het definitieve adres).
Het seed-script overschrijft deze vier artikelen niet meer zodra ze gepubliceerd zijn.

**Beeldrechten**
- Nieuwe foto's komen uit NexR's eigen fotomappen (*Fotoshoot Marloes Sahin okt 2024* en *Fotoshoot January*).
  Aangenomen is dat dit eigen opdrachtfotografie is; **bevestig het gebruiksrecht voor de website** bij twijfel.
- Partnerfoto's en de PI-video staan nu al op nexr.nl en zijn ongewijzigd overgenomen.
- Er zijn geen gegenereerde portretten gebruikt.

## 6. Hoe meten (met toestemming)

Er is **niets** aangezet: geen trackers, geen nieuwe dataverzameling. Voorstel voor ná livegang:

1. **Toestemming eerst.** Neem Complianz (of het bestaande CMP) mee naar de nieuwe site, met Google Consent Mode v2.
   Analytics en marketing pas na opt-in; functionele cookies zonder.
2. **GA4 (bestaande property)** via de bestaande GTM-container, met events:
   `booklet_card_click`, `form_submit` (type: contact/booklet/partner/assessment/newsletter, zonder persoonsgegevens),
   `booklet_download`, `video_start` / `video_progress` / `video_complete`, `cta_click` (knoptekst + pagina).
   Geen e-mailadressen, namen of tokens in events of URL's.
3. **Search Console** koppelen aan het nieuwe domein; na publicatie van de artikelen per artikel vertoningen,
   klikken en gemiddelde positie volgen.
4. **Heatmap (optioneel)**: bijv. Microsoft Clarity of Hotjar, alleen na marketing/statistiek-toestemming, met
   maskering van alle formuliervelden en zonder sessie-opnames van formulieren. Pas dan is een echte heatmap
   beschikbaar. Vermeld de tool in de privacyverklaring.
5. **Meetperiode**: minimaal 4 weken na livegang voordat je conclusies trekt; vergelijk dezelfde periode vóór/na.
6. **Rapport**: per pagina instappen, scrollen (alleen met heatmaptool), klikken op primaire CTA, verzonden
   formulieren. Exporteer geen herkenbare sessies of persoonsgegevens.

## 7. Controles, git-status en blokkades

**Browsercontrole (headless Microsoft Edge, 1440 px en 390 px)**
- Wie zijn we, Wat we doen, The Predictive Index, Downloads: desktop en mobiel bekeken; foto's tonen gezichten,
  partnerfoto's kloppen met de naam, boekjekaarten stapelen netjes op mobiel, video schaalt mee.
- Beperking: in de mobiele schermafbeelding (iframe in headless Edge) toont de videospeler geen eerste beeld;
  op desktop wel. In een gewone mobiele browser start de video met het eerste beeld (start op 1 s).

**Klantreis met testdata (`@example.test`)**
- Downloads `?boekje=34` kiest het juiste boekje voor; kaartknoppen linken naar `?boekje=33` en `?boekje=34`.
- Boekje aanvragen → bedankpagina → persoonlijke downloadlink → pdf (200, `application/pdf`).
- Contactformulier → `/bedankt/`; PI-vragenlijst → `/bedankt-pi-vragenlijst/`.
- Er is geen echte e-mail verstuurd (testmodus; Mailpit leeg).
- Testaanvragen staan alleen in de lokale database, niet in Git.

**WordPress-beheer**: *Boekjes* (lijst en bewerken, met editor), *Team & partners*, conceptartikelen, Mediabibliotheek
en de PI-pagina in Elementor openen zonder fouten (HTTP 200). PHP-lint zonder fouten.

**Git**: branch `feature/meten-en-verbeteren` (vanaf `feature/nexr-wordpress-site`). Niet in Git: foto's, video,
pdf's, artikelteksten met namen (map `seed-inhoud`, buiten de repository), database, uploads en testinzendingen.
Wel in Git: code, seed-script, dit rapport en `visualisatie.html`. De schermafbeeldingen (`visualisatie.png`,
`img/`) tonen herkenbare mensen en blijven daarom bewust buiten Git (`.gitignore` sluit afbeeldingen uit); ze staan
lokaal in deze map en zijn als bijlage in de projectthread gedeeld.

**Open punten / blokkades**
- Geen toegang tot GA4 en Search Console: lever een export of geef toegang als je echte cijfers wilt meenemen.
- Gebruiksrecht nieuwe foto's bevestigen.
- Foto's van Linda en Walid aanleveren.
- Conceptartikelen nakijken en publiceren.
- Transcript of .vtt-bestand voor de PI-video (optioneel).
- Boekje "Durf te connecten": teampagina in de pdf is verouderd ten opzichte van nexr.nl.
