# Beheerhandleiding NexR-website

Korte handleiding voor wie de website van NexR beheert. Je hoeft er geen code voor aan te passen.

## 1. Inloggen

| Wie | Waar | Wat je daarna ziet |
| --- | --- | --- |
| NexR-beheerders | `/wp-admin/` of de knop "Inloggen" rechtsboven | De **NexR-startpagina** in WordPress |
| Klanten | De knop "Inloggen" rechtsboven, of `/klantenportaal/` | Het **klantenportaal** op de website (nooit WordPress-beheer) |

Wachtwoord vergeten? Gebruik "Wachtwoord vergeten?" onder het inlogformulier. Je krijgt dan een e-mail met een link om een nieuw wachtwoord in te stellen. Die link is 24 uur geldig.

Lokaal is de site bereikbaar op `http://nexr.local`. Daar worden geen echte e-mails verstuurd (zie paragraaf 8).

## 2. De NexR-startpagina

Na het inloggen kom je op **NexR › Startpagina**. Daar staat:

- **Snelle acties:**
  - Artikel toevoegen
  - Aanvragen bekijken
  - Boekje beheren
  - Pagina aanpassen
  - Klant uitnodigen
  - Klantenportaal
  - Website-gegevens
- **Periode:** kies 7 dagen, 30 dagen, 90 dagen of 12 maanden. De gekozen periode geldt voor "Acties op de website".
- **Acties op de website:** het aantal aanvragen per soort in de gekozen periode. De soorten zijn contact, boekje, partner, de vragenlijst van The Predictive Index®, trainingen, merch en bevestigde nieuwsbriefinschrijvingen.
  - Bron: de aanvragen die in WordPress zijn opgeslagen.
  - Aanvragen die volgens de bewaartermijn automatisch zijn verwijderd, tellen niet meer mee.
- **Nieuwste aanvragen:** de laatste zes, met hun status.
- **Bezoekers, pagina's en verkeersbronnen:** zie paragraaf 3.
- **Kennisbank:** de laatst gewijzigde artikelen, met hun status (concept of gepubliceerd).

**Eenvoudige weergave.** In het menu staan standaard alleen de onderdelen die je voor dagelijks beheer nodig hebt. Onderaan de startpagina kun je kiezen voor "Toon alle menu's". Die keuze geldt per gebruiker. Je rechten veranderen er niet door.

## 3. Analytics: wat is gekoppeld?

| Bron | Status |
| --- | --- |
| Aanvragen in WordPress (formulieren, klantenportaal) | **Gekoppeld.** Dit zijn de cijfers bij "Acties op de website". |
| Bezoekers, sessies, populaire pagina's, verkeersbronnen | **Niet gekoppeld.** De site meet geen bezoekers. |
| Google Search Console | **Niet gekoppeld.** |
| Leesgegevens per artikel | **Niet gekoppeld.** Dit kan pas met een analyticsdienst. |

Daarom toont de startpagina bij bezoekers een lege status met uitleg. Er staan nergens voorbeeldcijfers.

**Bezoekersstatistieken koppelen (beslissing van NexR):**

1. Stel een cookie-/toestemmingstool in.
2. Kies een analyticsdienst. Dat kan *Site Kit by Google* zijn (Google Analytics 4 en Search Console), of een cookievrije dienst.
3. Pas de privacyverklaring aan.
4. De startpagina herkent deze plugins automatisch en toont dan de knop "Open statistieken":
   - Site Kit
   - MonsterInsights
   - Independent Analytics
   - Matomo
   - Jetpack Stats

De statistieken blijven dan in die plugin staan, alleen voor beheerders.

## 4. Inhoud beheren

### Menu NexR (overzicht)

Links in het zwarte menu staat onder **NexR**:

| Onderdeel | Wat je er doet |
|---|---|
| Startpagina | Kerncijfers (open klantvragen, nieuwe aanvragen, aangemelde deelnemers, actieve klanten), grafiek *aanvragen per dag* (bij 12 maanden: per maand; nieuwsbrief telt niet mee), open klantvragen en komende trainingen. |
| Klantvragen | Vragen en interesse (bijv. PIP-training) uit het portaal. Open een vraag, schrijf een antwoord: de klant krijgt een e-mail en ziet het antwoord in het portaal bij *Mijn aanvragen*. Het getal in het menu is het aantal open vragen. |
| Klanten (CRM) | Alle klanten. Klik een naam voor de **klantkaart**: materiaal en planning, alles wat de klant verstuurde, interne notities (nooit zichtbaar voor de klant; geen gevoelige gegevens noteren), gegevens wijzigen, wachtwoordlink, toegang intrekken. |
| Trainingen | Deelnemers per training en datum, met **Bevestigen**, **Wachtlijst** en **Annuleren**. Bij bevestigen en wachtlijst krijgt de klant automatisch een e-mail. Stel bij de training *Maximaal aantal deelnemers per datum* in; is een datum vol, dan ziet de klant "Vol: aanmelden voor de wachtlijst" en komt een nieuwe aanmelding op de wachtlijst. Knop *Afdrukken* geeft een printbare deelnemerslijst. |
| E-mails | Alle automatische e-mails van de website, het klantenportaal en voor medewerkers, met voorbeeld in de echte opmaak. Per e-mail pas je onderwerp, titel en tekst aan. Bij *Handtekening* pas je de groet, de naam en de regel onder het logo aan voor alle e-mails tegelijk. Velden zoals {voornaam} worden ingevuld. Opmaak: `## Tussenkop`, `1. Stap`, `- Punt`, `> Label: waarde` (grijs blok), `**vet**` en `[knop: Tekst \| {link}]`. E-mails met een link of antwoord kunnen niet zonder dat veld worden opgeslagen. *Standaardtekst terugzetten* herstelt de oorspronkelijke tekst. |
| Website-inhoud | Contactgegevens en knoptekst, plus de **mededeling bovenaan de website** (aan/uit, tekst, link, einddatum). Bezoekers kunnen de balk wegklikken. |
| Medewerkers en logboek | Wie het beheer kan gebruiken en wanneer die voor het laatst inlogde. Een administrator kan hier een medewerker (rol NexR-beheerder) uitnodigen. Het **logboek** bewaart de laatste 500 acties van medewerkers: publiceren, statuswijzigingen, notities, antwoorden, klanttoegang, rollen, plugins. Geen bezoekers, geen IP-adressen, geen inhoud van aanvragen. |

Het hele beheer heeft de NexR-uitstraling (zwart menu, roze accenten). `/wp-admin/` opent in de eenvoudige weergave direct de startpagina.

**Laatst ingelogd** wordt per account bijgehouden (alleen het tijdstip) voor de klantkaart en het medewerkersoverzicht.

### Kennisbankartikel

1. Ga naar **Artikel toevoegen**.
2. Vul het artikel in:
   - Titel en inhoud.
   - **Intro:** het samenvattingsveld (Samenvatting/Excerpt) in de zijbalk.
   - **Categorie** en **uitgelichte afbeelding:** in de zijbalk.
   - **SEO-titel en -omschrijving:** in het blok "SEO" onder de editor.
   - **Oproep (CTA):** in het blok "Oproep onderaan het artikel". Je kiest uit:
     - Automatisch
     - Boekje en kennismaking
     - The Predictive Index®
     - Alleen kennismaking
     - Geen
3. Kies **Concept opslaan** en daarna **Voorbeeld** om het artikel te bekijken.
4. Kies **Publiceren** als het klaar is.

### Pagina's

Ga naar **Pagina aanpassen**, kies de pagina en klik op **Bewerken met Elementor**. Teksten, afbeeldingen en knoppen pas je daar aan.

Formulieren, boekjes en teamleden staan als blok "NexR blok" in Elementor.

### Boekjes en downloads

Ga naar **Boekje beheren**. Per boekje stel je in:

- titel en beschrijving;
- het PDF-bestand. Dat staat buiten de publieke map, dus er is geen openbare link;
- of het boekje actief is.

De geldigheid van downloadlinks en het maximale aantal downloads stelt een WordPress-beheerder in onder **Aanvragen › Instellingen**.

### Aanvragen

Ga naar **Aanvragen bekijken**.

- **Filteren:** op soort en status.
- **Opvolgen:** open een aanvraag, kies een status en schrijf eventueel een interne notitie. De statussen zijn bijvoorbeeld:
  - Nieuw
  - In behandeling
  - Afgehandeld
  - Gearchiveerd
- **Aanvragen uit het klantenportaal** krijgen hun eigen statussen:
  - Aanmelding training: Bevestigd, Wachtlijst
  - Bestelling merch: In behandeling, Verzonden
  - Vraag uit het portaal: dezelfde statussen als hierboven

### Website-gegevens

Ga naar **NexR › Website-gegevens**. Daar pas je aan:

- de tekst en de link van de knop rechtsboven;
- de boekingslink voor een kennismaking (bijvoorbeeld van Microsoft Bookings). De pagina `/plan-een-kennismaking/` toont dan de online agenda. Is het veld leeg, dan staat daar een aanvraagformulier;
- e-mailadres, telefoonnummer en adres;
- de links naar social media;
- de korte tekst in de footer.

### Klantenportaal

Ga naar **Klantenportaal**:

- **Materiaal en planning:** rapporten, boekjes, verslagen en afspraken. Per item kies je voor welke klant het is. Kies je niemand, dan is het voor alle klanten.
- **Trainingen:** per training kies je "Direct aanmelden" (bijv. APiK) of "Interesse doorgeven" (bijv. de betaalde PIP-training).
- **Merch:** artikelen voor de bestelaanvraag. Er is (nog) geen betaling ingebouwd.

## 5. Klantaccounts

| Taak | Hoe |
| --- | --- |
| **Klant toevoegen** | NexR › Klanten › "Klant uitnodigen". De klant krijgt een e-mail met een link om zelf een wachtwoord in te stellen (24 uur geldig). NexR kent het wachtwoord nooit. |
| **Wachtwoordreset ondersteunen** | NexR › Klanten › "Wachtwoordlink sturen". De klant kan ook zelf "Wachtwoord vergeten?" gebruiken. |
| **Toegang intrekken** | NexR › Klanten › "Toegang intrekken". De klant wordt meteen overal uitgelogd en kan niet meer inloggen. Het account en de aanvragen blijven bestaan. |
| **Toegang herstellen** | NexR › Klanten › "Toegang herstellen". |
| **Account verwijderen** | Gebruikers › klant › Verwijderen. |
| **Gegevens exporteren of wissen** | Extra › Persoonsgegevens exporteren / Persoonsgegevens wissen. Accountgegevens en aanvragen worden meegenomen. |

Open registratie staat uit. Alleen NexR kan klanten toevoegen.

## 6. Rollen en rechten

| Rol | Mag |
| --- | --- |
| **Beheerder** (WordPress) | Alles, inclusief plugins, instellingen en e-mailinstellingen. |
| **NexR-beheerder** | Artikelen en pagina's (ook met Elementor), media, boekjes, aanvragen, klantenportaal, website-gegevens en menu's. Klantaccounts aanmaken en beheren, **alleen met de rol Klant**. Andere beheerders kan deze rol niet aanpassen. Geen plugins of WordPress-instellingen. |
| **Redacteur** | Inhoud en aanvragen. |
| **Klant (portaal)** | Alleen lezen. |

Wat een klant **niet** kan:

- **Geen WordPress-beheer:** elke `/wp-admin/`-URL stuurt een klant terug naar het portaal.
- **Geen analytics of aanvragen van anderen.**
- **Niets van andere klanten:** geen gegevens en geen bestanden. Een directe downloadlink van andermans document geeft "Geen toegang".

Resultaten van assessments van The Predictive Index® staan **niet** in het portaal. Daarvoor bestaat geen goedgekeurde koppeling.

Wat de klant in het portaal ziet:

- **Mijn gegevens:** naam, organisatie, e-mailadres en gebruikersnaam.
- **Wachtwoord wijzigen.**
- **Mijn aanvragen:** alleen de eigen aanmeldingen, bestellingen en vragen, met de status.
- **Materiaal:** alleen het materiaal dat voor die klant is gedeeld.

## 7. Beveiligingskeuzes

- **Inloggen:** gebruikt de standaard WordPress-inlog en -wachtwoordopslag. Er is geen eigen wachtwoordopslag gebouwd.
- **Mislukte pogingen:**
  - Na 5 mislukte pogingen (per gebruikersnaam of per IP-adres) is inloggen 15 minuten geblokkeerd.
  - Een IP-adres wordt alleen als gezouten hash in een tijdelijke teller bewaard, niet als adres.
  - Is op de live-site al een beveiligingsplugin actief (Wordfence, Solid Security, Limit Login Attempts Reloaded), dan neemt die plugin dit over.
- **Foutmelding:** die is algemeen ("de combinatie klopt niet"), zodat niet te achterhalen is welke accounts bestaan.
- **Wachtwoordregels:** minimaal 12 tekens, zonder naam, gebruikersnaam of e-mailadres. Dit geldt bij resetten, bij wijzigen in het portaal en in het beheer.
- **Sessies van klanten:** 8 uur, of 14 dagen met "Ingelogd blijven". Wie zijn wachtwoord wijzigt, wordt overal uitgelogd.
- **Na een nieuw wachtwoord via de e-maillink:** klanten zijn meteen ingelogd en komen in het portaal. Beheerders loggen daarna zelf in. Een ingetrokken account wordt niet ingelogd.
- **Headers:**
  - `X-Content-Type-Options`
  - `Referrer-Policy`
  - `X-Frame-Options: SAMEORIGIN`
  - `Permissions-Policy`
  - `Strict-Transport-Security` (op https)
- **Overig:**
  - XML-RPC staat uit.
  - Het klantenportaal wordt niet gecachet en staat op noindex.
- **Mail-log:** wachtwoord- en downloadlinks zijn erin afgekort, zodat de log geen bruikbare links bevat.
- **Formulieren:** beschermd met een nonce, een honeypot, een minimale invultijd en rate limiting (bestond al). Formulieren in het portaal werken alleen voor ingelogde klanten.

## 8. Privacy en bewaartermijnen

- **Formulieren:** bij elk formulier staat welke gegevens worden bewaard en waarom. Nieuwsbrieftoestemming is altijd een aparte keuze, los van een download of accounttoegang.
- **Portaal:** aanvragen uit het portaal worden bij het klantaccount bewaard, zodat NexR ze kan opvolgen. Dit staat in het portaal vermeld.
- **Bewaartermijnen** stel je in onder **Aanvragen › Instellingen**.
  - Voor trainingsaanmeldingen, merchbestellingen en portaalvragen staat de termijn op 0 (niet automatisch verwijderen). **NexR moet deze termijnen nog bepalen.**
  - Ook de termijn voor klantaccounts na afloop van een samenwerking moet NexR nog bepalen.
- **E-mail:** lokaal staat e-mail in **testmodus**. Berichten worden alleen gelogd onder Aanvragen › Mail-log en niet verstuurd.
  - Op de live-site: koppel een SMTP-plugin (bijv. Microsoft 365) en zet de modus op "Versturen".
  - De standaardmail van WordPress bij "Wachtwoord vergeten?" gaat via de mailinstelling van de server. Lokaal komt die alleen in Mailpit van LocalWP terecht.

## 9. Controles en status (21 december 2026)

### Lokaal uitgevoerd op `http://nexr.local`

De controles zijn gedaan met fictieve testaccounts (`*@voorbeeld.example`), op desktop (1440 px) en mobiel (390 px). Er staat geen horizontale scroll op de startpagina of in het portaal.

**Beheerder**

1. Een NexR-beheerder komt na het inloggen op de NexR-startpagina, met de vereenvoudigde navigatie.
2. Een artikel is als concept gemaakt, aangepast, met een voorbeeld bekeken en gepubliceerd. Het testartikel is daarna verwijderd.
3. **Pagina's:** de overzichten Aanvragen, Boekjes, Klantenportaal en Klanten openen.
4. **Website-gegevens:** zijn opgeslagen en zichtbaar op de website. Daarna zijn ze teruggezet.
5. **Klanten:** de uitnodiging, het intrekken en het herstellen van toegang werken.
   - Met ingetrokken toegang wordt een klant geweigerd.
   - De link in de uitnodiging is in de mail-log afgekort.
6. **Rechten:** een NexR-beheerder kan geen beheerdersaccount bewerken en kan alleen de rol Klant toekennen.
7. **Analytics:** de lege status verschijnt, omdat er geen koppeling is.
8. **Elementor:** de editor van de homepage opent voor de NexR-beheerder.
   - Lokaal draait de gratis Elementor (4.4.3). Elementor Pro is niet geïnstalleerd, dus Pro is niet getest.
   - Er zit niets in dit maatwerk dat Pro in de weg zit.

**Klant**

1. **Inloggen en uitloggen:** werkt.
2. **Wachtwoord vergeten:** werkt.
3. **Wachtwoord wijzigen:** een te zwak wachtwoord wordt geweigerd; een sterk wachtwoord wordt geaccepteerd.
4. **Foutmelding en blokkade:** een fout wachtwoord geeft een algemene melding. Na 5 pogingen volgt een blokkade.
5. **Geen toegang tot beheer:**
   - Directe URL's naar beheer, aanvragen, de startpagina, Klanten, Instellingen, Profiel en Gebruikers sturen terug naar het portaal.
   - Beheeracties via `admin-post` geven 403.
   - De REST-endpoints voor gebruikers en aanvragen zijn niet bereikbaar.
6. **Andere klanten:**
   - Klant B ziet de aanvragen van klant A niet.
   - Klant B kan een document van klant A niet openen.
7. **Lege toestand:** een nieuwe klant zonder materiaal ziet nette lege toestanden.

### Back-up

Vóór deze wijzigingen is een databaseback-up gemaakt: `Local Sites\nexr\backups\nexr-voor-beheerportaal-20261221-1532.sql`. Die staat buiten Git.

### GitHub en Vercel

- Het Vercel-project `nexr-demo` is **niet aan GitHub gekoppeld** (Vercel: "Git Repository: Not connected"). Een push naar GitHub start dus geen deployment.
- Er is **niet naar Vercel gedeployed** voor dit werk.
- Branch, commit en push staan in de oplevering in de projectthread.

### Nog open

- Bewaartermijnen voor portaalaanvragen en klantaccounts bepalen.
- Kiezen of en hoe bezoekersstatistieken worden gekoppeld (paragraaf 3).
- Op de live-site: SMTP koppelen en controleren dat er een beveiligingsplugin of deze ingebouwde blokkade actief is.
