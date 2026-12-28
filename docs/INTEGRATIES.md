# Integratiepunten NexR-website

De site bevat **geen** ingebouwde koppelingen met externe API's en **geen** sleutels. Er zijn drie nette aansluitpunten. Sleutels, webadressen van koppelingen en wachtwoorden horen in `wp-config.php` op de server of in de instellingen van een officiële plugin, nooit in de code, de repository of een chat.

## 1. Webhook (voor Power Automate, Zapier of Make)

Zet in `wp-config.php` van de live-site:

```php
define( 'NEXR_WEBHOOK_URL', 'https://...' );   // alleen https wordt geaccepteerd
define( 'NEXR_WEBHOOK_SECRET', '...' );        // optioneel, aanbevolen
```

Bij deze gebeurtenissen stuurt de site een JSON-bericht (POST):

| Gebeurtenis | Wanneer | Inhoud |
|---|---|---|
| `submission_created` | Er komt een aanvraag binnen (contact, boekje, partner, PI-vragenlijst, nieuwsbrief) | type en ingevulde velden |
| `newsletter_confirmed` | Iemand bevestigt de nieuwsbrief (dubbele opt-in) | e-mailadres en voornaam |
| `newsletter_unsubscribed` | Iemand schrijft zich uit | e-mailadres |
| `submission_status_changed` | Een beheerder wijzigt de status | type, oude en nieuwe status |

Met `NEXR_WEBHOOK_SECRET` krijgt elk bericht de header `X-NexR-Signature: sha256=<HMAC van de body>`, zodat de ontvanger kan controleren dat het bericht echt van de site komt.

Op een lokale omgeving (LocalWP) en in testmodus (Aanvragen › Instellingen › E-mail: alleen loggen) worden **geen** webhooks verstuurd. Alleen als je bewust `define( 'NEXR_WEBHOOK_ALLOW_LOCAL', true );` zet, gebeurt dat wel.

### Melding in Microsoft Teams bij een nieuwe aanvraag

Hiervoor is geen Power Automate Premium nodig: de Teams-app **Workflows** heeft een eigen webhook-trigger.

1. Open in Teams het kanaal waar de meldingen moeten komen, kies **⋯ › Workflows** en daarna de sjabloon **"Bericht in een kanaal plaatsen wanneer een webhookaanvraag wordt ontvangen"**.
2. Rond de wizard af en kopieer het webadres dat Teams aan het eind toont. Zet dat webadres nergens anders neer dan in `wp-config.php`.
3. Zet in `wp-config.php`:

```php
define( 'NEXR_WEBHOOK_URL', 'https://...' );   // het webadres uit stap 2
define( 'NEXR_WEBHOOK_FORMAT', 'teams' );
```

Met `NEXR_WEBHOOK_FORMAT` op `teams` stuurt de site bij elke nieuwe aanvraag een kaart naar het kanaal. Op die kaart staan de soort aanvraag, de naam, de organisatie en een knop "Bekijk in WordPress". E-mailadres, telefoonnummer en bericht gaan bewust niet mee; die blijven in WordPress. De andere gebeurtenissen (nieuwsbrief, statuswijziging) gaan in dit formaat niet naar Teams.

Op de testomgeving staat e-mail in testmodus. Daar komt pas een melding als je ook `define( 'NEXR_WEBHOOK_ALLOW_LOCAL', true );` zet.

## 2. Per systeem

| Systeem | Aanbevolen route | Wat er nog nodig is |
|---|---|---|
| **Microsoft 365** (e-mail) | Een SMTP-plugin met Microsoft 365-koppeling (bijv. WP Mail SMTP of FluentSMTP). Zet daarna bij Aanvragen › Instellingen de e-mail op "versturen". | Een beheerder van de Microsoft 365-omgeving die de koppeling autoriseert. |
| **Microsoft 365** (Teams, Lists, Outlook) | Webhook naar Power Automate. | Een flow die het JSON-bericht ontvangt. |
| **Mailchimp** | De officiële plugin "Mailchimp for WordPress", of de webhook bij `newsletter_confirmed`. | Mailchimp-account en lijst; de API-sleutel gaat alleen in de plugin-instellingen. |
| **Cirqll** (CRM) | Ingebouwd: Aanvragen › Cirqll. Gebruikt de officiële Cirqll API (OAuth2, https://docs.api.cirqll.nl/). Nieuwe aanvraag: relatie zoeken op e-mailadres, anders nieuwe relatie (plus contactpersoon bij een organisatie), daarna de aanvraag als notitie. Verzending op de achtergrond, met maximaal drie pogingen. | Een OAuth2-client in Cirqll (Instellingen › Marketplace) met de redirect-URL die de pagina toont. Client-ID en geheim vul je in op die pagina of als NEXR_CIRQLL_CLIENT_ID / NEXR_CIRQLL_CLIENT_SECRET in wp-config.php. Lokaal wordt niets verstuurd, tenzij NEXR_CIRQLL_ALLOW_LOCAL. |
| **Leadinfo** | De officiële trackingcode via een cookie-/consenttool, pas laden na toestemming. | Leadinfo-account en een consenttool (bijv. Complianz of Cookiebot). Niet in de code opgenomen. |

## 3. Voor ontwikkelaars: WordPress-actions

```php
do_action( 'nexr/submission_created', $id, $type, $fields );
do_action( 'nexr/newsletter_confirmed', $id, $email, $first_name );
do_action( 'nexr/newsletter_unsubscribed', $id, $email );
do_action( 'nexr/submission_status_changed', $id, $old_status, $new_status );
```

Formulieren uitbreiden kan met het filter `nexr/form_definitions`.
