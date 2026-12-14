# Optimalisatie per pagina: klantreis en conversie (14 december 2026)

Vervolg op [README.md](README.md) (databronnen, eerdere verbeteringen) en
[heatmap-vergelijking.html](heatmap-vergelijking.html) (voorspelde aandacht).

**Lokale site:** http://nexr.local (LocalWP, WordPress 7.2, Elementor, plugin NexR Core, thema NexR).
**Branch:** `feature/meten-en-verbeteren`.

## 0. Databeschikbaarheid (geldt voor elke pagina)

| Bron | Status op 14-12-2026 | Gevolg |
|---|---|---|
| Nieuwe lokale site | Geen analytics, geen heatmap, `noindex`; niet live | Geen bezoekersdata |
| Lokale formulierinzendingen | Alleen testinzendingen (`@example.test`) tijdens de bouw | Niet gebruikt als bewijs |
| nexr.nl: GA4 (`G-RGVJWRJYT2`) via GTM (`GTM-TJ6C6Q2`), Complianz opt-in | Bestaat, maar geen toegang | Geen paginaweergaven, paden of conversies bekeken |
| nexr.nl: Google Search Console | Verificatietag aanwezig, geen toegang | Geen zoektermen of posities |
| Heatmap of sessieopname | Geen tool gevonden (live, demo en lokaal) | **Geen echte heatmap voor welke pagina dan ook** |

Daarom is per pagina hieronder **geen echte heatmap** opgenomen en zijn **geen** bezoekers, klikken, scrolls,
kijktijd of conversiepercentages genoemd. Het bewijs is steeds een van deze twee, en zo gelabeld:

- **[Feit]**: vastgesteld in de code, de inhoud of de browser (bijv. op welk scherm een blok staat).
- **[Expert]**: UX-beoordeling op basis van gepubliceerd onderzoek (Nielsen Norman Group: aandacht ligt vooral in de
  eerste twee schermen en links; koppen en het begin van regels worden eerst gescand).

De enige heatmap-achtige visual is de **voorspelde aandacht** voor de homepage
([heatmap-vergelijking.html](heatmap-vergelijking.html)): duidelijk gelabeld als hypothese, geen meting.

## 1. Home (Brand NexR: Why? How?)

- **Doel en volgende stap:** in één scherm laten zien wie NexR is en wat ze doen; daarna naar een dienst,
  kennismaking of het boekje.
- **Bewijs:**
  - [Feit] Het aanbod (de drie werkroutes) stond pas in scherm 4 op desktop en scherm 5 op mobiel.
  - [Feit] Klantervaringen stonden in scherm 7–9 en het boekje in scherm 9–13.
  - [Expert] Het voorspellingsmodel geeft het aanbod in de oude volgorde ca. 2 % van de aandacht. Dat is geen meting.
- **Visualisatie:**
  - [heatmap-vergelijking.html](heatmap-vergelijking.html), gelabeld als voorspelling.
  - [ideale-indeling.html](ideale-indeling.html), een wireframe.
- **Besluit en implementatie:**
  - Kop: de introductietekst noemt nu concreet de drie diensten. Er staat een bewijsregel bij: logo plus
    "Elite Associate partner van The Predictive Index", een bestaand feit.
  - Direct onder de kop staat nu **"Waar we je mee helpen"**: drie kaarten voor de drie diensten
    (Optimum Perspectief, Optimum Partnership, The Predictive Index®), elk met één tekstlink, zonder iconen.
  - Daarna komen klantervaringen, het NexR Optimum, The Predictive Index, het boekje (met
    formulier), de kennisbank en tot slot "Zullen we kennismaken?".
  - "Een mooiere wereld door sterke connecties" en "Samen, bedrijfskundig en vriendelijk rebels" zijn verplaatst
    naar Wie zijn we. Er is geen tekst verwijderd.
  - De herofoto op mobiel is zo uitgesneden dat de gezichten zichtbaar blijven.
- **Controle:**
  - Desktop en mobiel bekeken: geen kapotte afbeeldingen, geen horizontale scroll, één h1.
  - [Expert] Hetzelfde voorspellingsmodel op de nieuwe homepage:
    - Het aanbod begint nu op 931 px (desktop) en 1161 px (mobiel), dus aan het begin van scherm 2.
    - Voorspeld aandeel voor het aanbod: ca. 10 % (desktop) en 11 % (mobiel), tegen ca. 2 à 3 % eerst.
    - De lijnen staan in `img/heatmap-home-na-*.png` (lokaal).
    - Dit is een modeluitkomst, geen meting.
- **Na livegang meten:**
  - `nexr_cta_click` op de drie kaarten en de heroknoppen.
  - Vergelijk het aandeel bezoekers dat doorklikt naar Wat we doen of The Predictive Index, vóór en na.

## 2. Wat we doen

- **Doel:** begrijpen hoe NexR werkt (Optimum, drie routes, coaching en training) en dan een kennismaking plannen.
- **Bewijs:**
  - [Feit] Er is één primaire knop per sectie ("Plan een kennismaking"), met het boekje als tweede keus.
  - [Feit] De kopfoto is een andere foto dan op de homepage, met de focus op de gezichten (vorige ronde).
- **Implementatie in deze ronde:**
  - "Ons aanbod" beschrijft nu drie duidelijk verschillende diensten: Optimum Perspectief (onderzoek en advies),
    Optimum Partnership (kritische en kundige partner) en The Predictive Index® (inzicht & training van gedrag; anker `#aanbod`). De namen komen uit NexR's eigen
    merkmateriaal (map Naamsbekendheid); Optimum Programma is opgegaan in deze drie. Het dubbele blok "Van inzicht naar blijvende beweging" op de homepage is daarom vervallen.
  - Merkiconen worden alleen nog per betekenis gebruikt: vierkant = structuur, pijl = strategie, hart = mens &
    leiderschap, cirkel = bedoeling. Kopjesbolletjes, de roze ring bij foto's, pijltjes achter tekstlinks en ronde
    opsommingstekens zijn vervangen door neutrale vormen.
  - Het blok "Programma's / Waar we je mee helpen" heeft het anker `#programmas` gekregen. De homepagekaart
    "Team en leiderschap" linkt daar rechtstreeks naartoe.
- **Meten:** klikken op "Plan een kennismaking", en contactformulieren met de verwijzer Wat we doen.

## 3. PI-info (The Predictive Index)

- **Doel:** begrijpen wat PI is, en de vragenlijst starten of een demo aanvragen.
- **Bewijs:**
  - [Feit] De bestaande PI-video van nexr.nl staat er als responsive speler, met ondertitels in beeld (vorige ronde).
  - [Feit] Er is geen los ondertitel- of transcriptbestand gevonden.
  - [Feit] De primaire knop is "Probeer de vragenlijst".
- **Implementatie in deze ronde:**
  - Op de homepage heet de knop nu "Probeer gratis de PI-vragenlijst", zodat duidelijk is wat de bezoeker krijgt.
  - Kennisbankartikelen over PI sturen nu door naar de vragenlijst (zie 5).
- **Meten:**
  - `nexr_conversion` met `form_type=pi_vragenlijst`.
  - `video_start` kan later via de tagmanager worden toegevoegd.

## 4. Wie zijn we

- **Doel:** vertrouwen opbouwen (mensen, partners en werkwijze); daarna kennismaken of partner worden.
- **Bewijs:**
  - [Feit] Het team is Henk Koershuis (CEO & Founder), Linda Vels (steun en toeverlaat) en Walid Sabihi
    (succesmanager & technologie).
  - [Feit] Linda en Walid hebben nog geen goedgekeurde foto. Zij hebben een nette initialen-plek, die vervangbaar
    is via *Team & partners*. Er zijn geen verzonnen portretten gebruikt.
  - [Feit] De partnerfoto's komen van de teampagina van nexr.nl; de koppeling tussen naam en foto is gecontroleerd
    aan de hand van de paginavolgorde.
- **Implementatie in deze ronde:**
  - Missie ("Een mooiere wereld door sterke connecties") en werkwijze ("Samen, bedrijfskundig en vriendelijk
    rebels") staan nu hier, vóór "Partner worden".
  - De werkwijze heeft één knop: "Plan een kennismaking".
- **Partneraanvraag:** het formulier staat onderaan (`#partner-worden`).
  - Inzendingen staan in WordPress onder *Aanvragen* (type partner).
  - Getest met testdata: de bezoeker gaat naar `/bedankt-partner/`.

## 5. Kennisbank (overzicht en artikelen)

- **Doel:** vertrouwen via kennis; daarna een passende vervolgstap.
- **Bewijs:**
  - [Feit] Er zijn 2 gepubliceerde artikelen.
  - [Feit] Er staan 4 nieuwe artikelen als concept, op basis van bronnen en NexR-materiaal: assessment bij werving
    en selectie, wat The Predictive Index is, fasen van teamontwikkeling, en talentontwikkeling en drijfveren.
  - [Feit] Onder elk artikel stond dezelfde vervolgstap (boekje of gesprek), ook bij artikelen over PI.
- **Implementatie in deze ronde:**
  - De vervolgstap onder een artikel past nu bij het onderwerp:
    - Staat het artikel in de categorie The Predictive Index, dan is de primaire knop "Probeer de PI-vragenlijst", met
      "Meer over The Predictive Index" als tweede keus.
    - Anders blijven het boekje en een kennismaking de vervolgstap.
  - Onder elke vervolgstap staat nu een rustige link naar de nieuwsbrief.
- **Beheer:**
  - Artikelen beheer je onder *Berichten*. De concepten staan klaar om te reviewen; zet ze pas op Publiceren na
    inhoudelijke goedkeuring.
- **Meten:**
  - Search Console per artikel: vertoningen, klikken en positie.
  - `nexr_cta_click` op de knoppen in de vervolgstap.

## 6. Downloads, boekjes en bedankpagina's

- **Doel:** vooraf duidelijk maken wat je krijgt; daarna veilig afleveren en een logische vervolgstap bieden.
- **Bewijs:**
  - [Feit] Elk boekje heeft een beschrijving en de kop "Wat je erin vindt", gebaseerd op de pdf (vorige ronde).
  - [Feit] De nieuwsbrief is een aparte, niet-aangevinkte keuze in het boekjeformulier.
  - [Feit] Er wordt alleen gevraagd wat nodig is: voornaam en e-mailadres.
- **Controle:**
  - Aanvragen leidt naar `/bedankt-boekje/` en daarna naar een persoonlijke downloadlink.
  - De pdf wordt correct geleverd (vorige ronde gecontroleerd; in deze ronde opnieuw doorlopen).
- **Bedankpagina's:**
  - Elke bedankpagina heeft één vervolgstap: Wat we doen, Kennisbank, Meer over PI of Lees meer over NexR.
  - Na een echte, opgeslagen inzending zet de pagina het meetevent `nexr_conversion` klaar (zie 8).

## 7. Contact en overige pagina's

- **Contact:**
  - Het formulier vraagt alleen naam, e-mail en bericht als verplichte velden. De rest is optioneel.
  - Zichtbare foutmeldingen per veld. Na versturen gaat de bezoeker naar `/bedankt/`.
- **Privacyverklaring:** bekeken op desktop en mobiel.
- **Nieuwsbrief (`/nieuwsbrief/`):** de statuspagina voor de dubbele opt-in.
  - Je schrijft je in via de footer of via de optionele keuze bij het boekje.
- **Spambeveiliging:** een snelheidslimiet per verbinding werkt.
  - Bij de testronde gaf hij na zes inzendingen binnen 10 minuten netjes de melding "Er zijn net veel formulieren vanaf jouw
    verbinding verstuurd. Probeer het over een paar minuten opnieuw."
  - Met wat tussentijd zijn de mobiele tests daarna wel geslaagd (zie 9).

## 8. Meetbare acties (events)

Het thema zet events alleen in `window.dataLayer`.

- **Wat de code zelf doet:**
  - Er wordt **niets verstuurd**.
  - Er worden geen cookies gezet.
  - Er gaan geen persoonsgegevens mee: geen namen, e-mailadressen of tokens. De URL-parameter `nx_r` wordt niet
    doorgegeven.
- **Wanneer de events wel doorgestuurd worden:**
  - Pas als er een tagmanager met toestemmingsbeheer staat, zoals de bestaande GTM-container met Complianz en
    Consent Mode op nexr.nl.
  - Die stuurt de events alleen na opt-in door naar GA4.

| Event | Wanneer | Velden |
|---|---|---|
| `nexr_cta_click` | Klik op een knop of tekstlink in de pagina-inhoud (inclusief boekjekaarten en de vervolgstap onder artikelen) | `cta_text`, `cta_target` (pad of domein), `page_path` |
| `nexr_conversion` | Bedankpagina na een geslaagde, opgeslagen inzending (`nx_r` in de URL). Niet bij een los bezoek of een spaminzending | `form_type` (`contact`, `boekje`, `pi_vragenlijst`, `partner`, `nieuwsbrief`), `page_path` |

**Nodig om te meten na livegang:**
1. Neem de GTM-container en Complianz mee naar de nieuwe site.
2. Maak in GTM triggers op deze twee events en stuur ze door naar GA4 als `generate_lead` en `select_content`.
3. Koppel Search Console aan het domein.
4. Optioneel: een heatmap (bijvoorbeeld Microsoft Clarity), alleen na toestemming en met gemaskeerde formuliervelden.

Pas dan bestaan er echte heatmaps en conversiecijfers. Meet minimaal 4 weken vóór je conclusies trekt.
Er worden hier geen conversiepercentages of verwachte stijgingen genoemd.

## 9. Controles in deze ronde

- **16 pagina's op 1440 px en 390 px** (headless Microsoft Edge): alle pagina's geven 200, geen kapotte
  afbeeldingen, geen horizontale scroll en precies één h1 per pagina.
- **Klantreis met testdata (`@example.test`):**
  - Getest: contact, boekje (`?boekje=33`), PI-vragenlijst, partneraanmelding en nieuwsbrief.
  - Elk formulier gaat naar de juiste bedankpagina, en het juiste `nexr_conversion`-event staat klaar.
  - Op een bedankpagina die je los opent, staat géén conversie-event.
- **E-mail:** Mailpit heeft na alle tests 0 berichten. Er is geen echte e-mail verstuurd en er is geen externe
  koppeling actief.
- **Inzendingen:** te vinden in WordPress onder *Aanvragen*. Het zijn alleen lokale testdata; niets daarvan staat in Git.

## 10. Git, Vercel en open punten

- **Vercel:** het project `nexr-demo` is **niet gekoppeld aan een Git-repository** (gecontroleerd met `vercel project
  inspect`: "Git Repository: Not connected").
  - Een push naar GitHub start daarom geen Vercel-deployment.
  - Er is in deze ronde **niets** naar Vercel gedeployd en er zijn geen Vercel-instellingen gewijzigd.
  - De demo op nexr-demo.vercel.app is nog de versie van 12 december.
- **Niet in Git:** foto's, video, pdf's, de database, uploads, testinzendingen en schermafbeeldingen.
- **Open punten:**
  - Toegang tot of een export van GA4 en Search Console, als je echte cijfers wilt.
  - Foto's van Linda en Walid.
  - Inhoudelijke review van de 4 conceptartikelen.
  - Een transcript of .vtt-bestand voor de PI-video, als die bestaat.
  - De echte koppelingen (Leadinfo, Cirqll, Microsoft 365, Mailchimp) bij livegang, via hun eigen plugins of GTM,
    zonder sleutels in de code.
