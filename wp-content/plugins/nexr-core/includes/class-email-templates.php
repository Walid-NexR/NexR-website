<?php
defined( 'ABSPATH' ) || exit;

/**
 * E-mailteksten die NexR zelf aanpast (NexR › E-mails), met voorbeeld.
 * Velden tussen accolades, zoals {voornaam}, worden bij het versturen ingevuld.
 * De vormgeving en de opmaaktekens staan in Nexr_Mail_Layout.
 * Verstuurd wordt altijd via Nexr_Mailer (lokaal: alleen gelogd).
 */
class Nexr_Email_Templates {

	const OPTION = 'nexr_email_templates';

	/** Naam van de handtekening in het beheerscherm (geen e-mail). */
	const SIGNATURE_KEY = 'handtekening';

	public static function init(): void {
		add_action( 'admin_post_nexr_email_templates', [ __CLASS__, 'save' ] );
		add_filter( 'retrieve_password_notification_email', [ __CLASS__, 'lost_password' ], 10, 4 );
	}

	/** Standaardteksten en de velden die erin kunnen. */
	public static function defaults(): array {
		$form   = 'Je krijgt deze e-mail omdat je een formulier op de website van NexR hebt ingevuld.';
		$portal = 'Je krijgt deze e-mail omdat je een account hebt in het klantenportaal van NexR.';
		$help   = "\n\nHeb je een vraag? Beantwoord dan deze e-mail of bel ons op {telefoon}.";
		return [
			// Formulieren op de website.
			'contact_confirm' => [
				'group'   => 'Website',
				'label'   => 'Contactformulier ontvangen',
				'when'    => 'Naar de afzender, direct na het contactformulier.',
				'vars'    => [ 'voornaam', 'onderwerp', 'contactwijze' ],
				'eyebrow' => 'Contact',
				'reason'  => $form,
				'subject' => 'We hebben je bericht ontvangen',
				'heading' => 'Bedankt voor je bericht',
				'body'    => "Hoi {voornaam},\n\nBedankt voor je bericht aan NexR. We hebben het goed ontvangen.\n\n> Onderwerp: {onderwerp}\n> We nemen contact op: {contactwijze}\n\n## Wat gebeurt er nu?\n\n1. We lezen je bericht.\n2. We nemen {contactwijze} contact met je op.\n3. Is een gesprek handig? Dan plannen we samen een moment.\n\nWil je nog iets toevoegen? Beantwoord dan deze e-mail. Liever direct bellen? Dat kan op {telefoon}.\n\nIn onze kennisbank lees je alvast meer over leiderschap, teams en The Predictive Index®.\n\n[knop: Naar de kennisbank | {kennisbank}]",
			],
			'booklet_link' => [
				'group'   => 'Website',
				'label'   => 'Boekje aangevraagd',
				'when'    => 'Naar de aanvrager, met de persoonlijke downloadlink.',
				'vars'    => [ 'voornaam', 'boekje', 'link', 'geldig_tot', 'aantal_downloads' ],
				'eyebrow' => 'Boekje',
				'reason'  => $form,
				'subject' => 'Je boekje van NexR: {boekje}',
				'heading' => 'Je boekje staat klaar',
				'body'    => "Hoi {voornaam},\n\nLeuk dat je ons boekje wilt lezen. Met de knop hieronder download je het direct.\n\n> Boekje: {boekje}\n> Te downloaden tot en met: {geldig_tot}\n> Aantal keer te downloaden: {aantal_downloads}\n\n[knop: Download het boekje | {link}]\n\nDe link is persoonlijk, dus deel hem liever niet. Is de link verlopen? Vraag het boekje dan gerust opnieuw aan op onze website.\n\n## Verder praten?\n\nRoept het boekje iets op over je eigen team of organisatie? Beantwoord deze e-mail of bel ons op {telefoon}. We denken graag met je mee.\n\nVeel leesplezier!",
			],
			'partner_confirm' => [
				'group'   => 'Website',
				'label'   => 'Aanmelding als partner ontvangen',
				'when'    => 'Naar de aanmelder, direct na het formulier "Partner worden".',
				'vars'    => [ 'voornaam' ],
				'eyebrow' => 'Partner worden',
				'reason'  => $form,
				'subject' => 'Je aanmelding als NexR-partner',
				'heading' => 'Bedankt voor je aanmelding',
				'body'    => "Hoi {voornaam},\n\nLeuk dat je partner van NexR wilt worden. We hebben je aanmelding goed ontvangen.\n\n## Wat gebeurt er nu?\n\n1. We lezen je aanmelding met aandacht.\n2. Lijkt er een match? Dan nemen we contact met je op voor een kennismakingsgesprek.\n3. In dat gesprek verkennen we samen of en hoe we kunnen samenwerken.\n\nWil je nog iets toevoegen aan je aanmelding? Beantwoord dan deze e-mail.\n\n[knop: Bekijk onze website | {website}]",
			],
			'assessment_link' => [
				'group'   => 'Website',
				'label'   => 'Vragenlijst The Predictive Index®',
				'when'    => 'Naar de aanmelder, met de link naar de vragenlijst.',
				'vars'    => [ 'voornaam', 'link' ],
				'eyebrow' => 'The Predictive Index®',
				'reason'  => $form,
				'subject' => 'Je aanmelding voor de vragenlijst van The Predictive Index®',
				'heading' => 'Start de vragenlijst',
				'body'    => "Hoi {voornaam},\n\nLeuk dat je zelf wilt ervaren hoe The Predictive Index® werkt. Heb je de vragenlijst nog niet ingevuld? Dan open je hem met deze knop.\n\n[knop: Start de vragenlijst | {link}]\n\n## Zo werkt het\n\n1. Je vult de vragenlijst online in, op de website van The Predictive Index®.\n2. Wij nemen contact met je op om de uitkomst toe te lichten.\n3. Je stelt al je vragen. Je zit nergens aan vast." . $help,
			],
			'newsletter_confirm' => [
				'group'   => 'Website',
				'label'   => 'Nieuwsbrief: inschrijving bevestigen',
				'when'    => 'Naar de aanmelder, met de knop om de inschrijving te bevestigen.',
				'vars'    => [ 'voornaam', 'link' ],
				'eyebrow' => 'Nieuwsbrief',
				'reason'  => 'Je krijgt deze e-mail omdat dit adres is ingevuld bij de nieuwsbrief van NexR.',
				'subject' => 'Bevestig je inschrijving voor de nieuwsbrief van NexR',
				'heading' => 'Nog één klik',
				'body'    => "Hoi {voornaam},\n\nJe hebt je aangemeld voor de nieuwsbrief van NexR. Bevestig je inschrijving met de knop hieronder. De link werkt 7 dagen.\n\n[knop: Bevestig mijn inschrijving | {link}]\n\nDaarna krijg je af en toe inspiratie over teams, leiderschap en The Predictive Index® in je mailbox. Uitschrijven kan altijd.\n\nHeb je je niet aangemeld? Dan hoef je niets te doen. Zonder bevestiging krijg je geen nieuwsbrief en verwijderen we je gegevens automatisch.",
			],
			'newsletter_welcome' => [
				'group'   => 'Website',
				'label'   => 'Nieuwsbrief: welkom',
				'when'    => 'Naar de abonnee, direct na het bevestigen.',
				'vars'    => [ 'voornaam', 'uitschrijflink' ],
				'eyebrow' => 'Nieuwsbrief',
				'reason'  => 'Je krijgt deze e-mail omdat je je hebt ingeschreven voor de nieuwsbrief van NexR.',
				'subject' => 'Je bent ingeschreven voor de nieuwsbrief van NexR',
				'heading' => 'Welkom, leuk dat je meeleest',
				'body'    => "Hoi {voornaam},\n\nJe inschrijving is bevestigd. Vanaf nu krijg je af en toe inspiratie over teams, leiderschap en The Predictive Index® in je mailbox.\n\nNiet wachten op de eerste nieuwsbrief? In onze kennisbank vind je nu al artikelen om mee aan de slag te gaan.\n\n[knop: Naar de kennisbank | {kennisbank}]\n\nWil je je later uitschrijven? Dat kan altijd via de link in elke nieuwsbrief, of via deze link:\n{uitschrijflink}",
			],

			// Klantenportaal.
			'training_confirm' => [
				'group'   => 'Klantenportaal',
				'label'   => 'Aanmelding training ontvangen',
				'when'    => 'Naar de klant, direct na aanmelden voor een training.',
				'vars'    => [ 'voornaam', 'training', 'datum', 'aantal' ],
				'eyebrow' => 'Training',
				'reason'  => $portal,
				'subject' => 'Je aanmelding voor {training}',
				'heading' => 'We hebben je aanmelding ontvangen',
				'body'    => "Hoi {voornaam},\n\nBedankt voor je aanmelding. Dit hebben we van je ontvangen:\n\n> Training: {training}\n> Datum: {datum}\n> Aantal: {aantal}\n\n## Wat gebeurt er nu?\n\n1. We bekijken je aanmelding.\n2. Je krijgt een e-mail zodra je plek is bevestigd.\n\nIn het klantenportaal zie je bij Mijn aanvragen altijd de actuele status.\n\n[knop: Bekijk mijn aanvragen | {portaal}]\n\nKlopt er iets niet of wil je iets wijzigen? Beantwoord dan deze e-mail of bel ons op {telefoon}.",
			],
			'training_status' => [
				'group'   => 'Klantenportaal',
				'label'   => 'Plek in training bevestigd',
				'when'    => 'Naar de klant, als je een aanmelding op "Bevestigd" zet.',
				'vars'    => [ 'voornaam', 'training', 'datum', 'aantal' ],
				'eyebrow' => 'Training',
				'reason'  => $portal,
				'subject' => 'Je plek bij {training} is bevestigd',
				'heading' => 'Je plek is bevestigd',
				'body'    => "Hoi {voornaam},\n\nGoed nieuws: je plek is bevestigd. Zet je hem meteen in je agenda?\n\n> Training: {training}\n> Datum: {datum}\n> Aantal: {aantal}\n\n[knop: Bekijk het in het portaal | {portaal}]\n\nKun je toch niet? Laat het ons dan zo snel mogelijk weten. Beantwoord deze e-mail of bel ons op {telefoon}.\n\nTot dan!",
			],
			'training_waitlist' => [
				'group'   => 'Klantenportaal',
				'label'   => 'Training: op de wachtlijst',
				'when'    => 'Naar de klant, als je een aanmelding op "Wachtlijst" zet.',
				'vars'    => [ 'voornaam', 'training', 'datum' ],
				'eyebrow' => 'Training',
				'reason'  => $portal,
				'subject' => 'Je staat op de wachtlijst voor {training}',
				'heading' => 'Je staat op de wachtlijst',
				'body'    => "Hoi {voornaam},\n\nBedankt voor je aanmelding. Deze datum is op dit moment vol, daarom staat je naam op de wachtlijst.\n\n> Training: {training}\n> Datum: {datum}\n\nKomt er een plek vrij? Dan hoor je dat van ons. Je hoeft zelf niets te doen.\n\nLiever een andere datum? Kijk in het klantenportaal welke data er nog zijn.\n\n[knop: Bekijk de trainingen | {portaal}]" . $help,
			],
			'interest_confirm' => [
				'group'   => 'Klantenportaal',
				'label'   => 'Interesse in training ontvangen',
				'when'    => 'Naar de klant, na "Interesse doorgeven" (bijv. PIP-training).',
				'vars'    => [ 'voornaam', 'training' ],
				'eyebrow' => 'Training',
				'reason'  => $portal,
				'subject' => 'Bedankt voor je interesse in {training}',
				'heading' => 'Bedankt voor je interesse',
				'body'    => "Hoi {voornaam},\n\nLeuk dat je interesse hebt in {training}. We hebben je bericht goed ontvangen.\n\n## Wat gebeurt er nu?\n\n1. We nemen contact met je op.\n2. Samen bespreken we wat je zoekt en wat de mogelijkheden zijn.\n3. Daarna beslis je zelf of je meedoet. Je zit nu nog nergens aan vast.\n\nWeet je al welke vragen je hebt? Beantwoord deze e-mail, dan nemen we ze mee in het gesprek. Bellen kan ook, op {telefoon}.",
			],
			'merch_confirm' => [
				'group'   => 'Klantenportaal',
				'label'   => 'Bestelling merch ontvangen',
				'when'    => 'Naar de klant, direct na een bestelaanvraag.',
				'vars'    => [ 'voornaam', 'bestelling' ],
				'eyebrow' => 'Bestelling',
				'reason'  => $portal,
				'subject' => 'We hebben je bestelling ontvangen',
				'heading' => 'Bedankt voor je bestelling',
				'body'    => "Hoi {voornaam},\n\nWe hebben je bestelling goed ontvangen. Dit heb je aangevraagd:\n\n> {bestelling}\n\nWe nemen contact met je op over de levering. Je hoeft nu niets te betalen.\n\nIn het klantenportaal zie je bij Mijn aanvragen de status van je bestelling.\n\n[knop: Bekijk mijn aanvragen | {portaal}]\n\nKlopt er iets niet? Beantwoord dan deze e-mail of bel ons op {telefoon}.",
			],
			'question_confirm' => [
				'group'   => 'Klantenportaal',
				'label'   => 'Vraag uit het portaal ontvangen',
				'when'    => 'Naar de klant, direct na het stellen van een vraag.',
				'vars'    => [ 'voornaam', 'onderwerp' ],
				'eyebrow' => 'Klantenportaal',
				'reason'  => $portal,
				'subject' => 'We hebben je vraag ontvangen',
				'heading' => 'We hebben je vraag ontvangen',
				'body'    => "Hoi {voornaam},\n\nBedankt voor je vraag. We hebben hem goed ontvangen en nemen zo snel mogelijk contact met je op.\n\n> Onderwerp: {onderwerp}\n\nZodra we in het portaal antwoorden, krijg je een e-mail. Het antwoord vind je daarna ook terug bij Mijn aanvragen.\n\n[knop: Naar het klantenportaal | {portaal}]\n\nHeeft je vraag haast? Bel ons dan op {telefoon}.",
			],
			'question_answer' => [
				'group'   => 'Klantenportaal',
				'label'   => 'Antwoord op een vraag',
				'when'    => 'Naar de klant, als je in het beheer een vraag beantwoordt.',
				'vars'    => [ 'voornaam', 'onderwerp', 'antwoord', 'portaal' ],
				'eyebrow' => 'Klantenportaal',
				'reason'  => $portal,
				'subject' => 'Antwoord op je vraag: {onderwerp}',
				'heading' => 'Antwoord op je vraag',
				'body'    => "Hoi {voornaam},\n\nJe stelde ons een vraag over: {onderwerp}. Dit is ons antwoord.\n\n{antwoord}\n\nJe vindt dit antwoord ook terug in het klantenportaal.\n\n[knop: Bekijk het in het portaal | {portaal}]\n\nIs je vraag hiermee nog niet beantwoord? Beantwoord dan deze e-mail of bel ons op {telefoon}.",
			],
			'client_invite' => [
				'group'   => 'Klantenportaal',
				'label'   => 'Uitnodiging klantenportaal',
				'when'    => 'Naar een nieuwe klant, bij "Klant uitnodigen".',
				'vars'    => [ 'voornaam', 'link', 'portaal', 'gebruikersnaam' ],
				'eyebrow' => 'Klantenportaal',
				'reason'  => 'Je krijgt deze e-mail omdat NexR een account voor je heeft aangemaakt.',
				'subject' => 'Je toegang tot het klantenportaal van NexR',
				'heading' => 'Welkom in het klantenportaal',
				'body'    => "Hoi {voornaam},\n\nWe hebben een account voor je aangemaakt in het klantenportaal van NexR. Kies eerst zelf een wachtwoord. De link werkt 24 uur.\n\n[knop: Stel je wachtwoord in | {link}]\n\n## Dit vind je in het portaal\n\n- Je rapporten, boekjes en verslagen\n- Je planning\n- Trainingen, waarvoor je je direct aanmeldt\n- Een plek om ons een vraag te stellen\n\n## Zo log je in\n\n> Inloggen: {portaal}\n> Gebruikersnaam: {gebruikersnaam}\n\nInloggen met je e-mailadres kan ook. Is de link verlopen? Kies dan op de inlogpagina voor Wachtwoord vergeten." . $help,
			],
			'client_reset' => [
				'group'   => 'Klantenportaal',
				'label'   => 'Nieuw wachtwoord instellen',
				'when'    => 'Bij "Wachtwoordlink sturen" en bij "Wachtwoord vergeten?" op de inlogpagina.',
				'vars'    => [ 'voornaam', 'link' ],
				'eyebrow' => 'Je account',
				'reason'  => 'Je krijgt deze e-mail omdat er een nieuw wachtwoord is aangevraagd voor je account bij NexR.',
				'subject' => 'Stel een nieuw wachtwoord in voor je account bij NexR',
				'heading' => 'Stel een nieuw wachtwoord in',
				'body'    => "Hoi {voornaam},\n\nMet de knop hieronder kies je een nieuw wachtwoord voor je account bij NexR. De link werkt 24 uur.\n\n[knop: Kies een nieuw wachtwoord | {link}]\n\nGebruik minimaal 12 tekens. Een zin van een paar woorden werkt goed.\n\nHeb je hier niet om gevraagd? Dan kun je deze e-mail negeren. Je huidige wachtwoord blijft gewoon werken.",
			],

			// Medewerkers.
			'staff_invite' => [
				'group'   => 'Medewerkers',
				'label'   => 'Uitnodiging medewerker',
				'when'    => 'Naar een nieuwe medewerker, bij "Medewerker toevoegen".',
				'vars'    => [ 'voornaam', 'link', 'portaal', 'gebruikersnaam' ],
				'eyebrow' => 'Beheer van de website',
				'reason'  => 'Je krijgt deze e-mail omdat NexR een account voor je heeft aangemaakt.',
				'subject' => 'Je account voor het beheer van de NexR-website',
				'heading' => 'Je account staat klaar',
				'body'    => "Hoi {voornaam},\n\nEr is een account voor je aangemaakt om de NexR-website te beheren. Kies eerst zelf een wachtwoord. De link werkt 24 uur.\n\n[knop: Stel je wachtwoord in | {link}]\n\n## Zo log je in\n\n> Inloggen: {portaal}\n> Gebruikersnaam: {gebruikersnaam}\n\nIs de link verlopen? Kies dan op de inlogpagina voor Wachtwoord vergeten.",
			],
		];
	}

	/** Verplichte velden: zonder deze werkt de mail niet. */
	private static function required( string $key ): array {
		return match ( $key ) {
			'client_invite', 'client_reset', 'staff_invite', 'booklet_link', 'assessment_link', 'newsletter_confirm' => [ 'link' ],
			'newsletter_welcome' => [ 'uitschrijflink' ],
			'question_answer'    => [ 'antwoord' ],
			default              => [],
		};
	}

	public static function get( string $key ): array {
		$d     = self::defaults()[ $key ] ?? [];
		$saved = (array) ( get_option( self::OPTION, [] )[ $key ] ?? [] );
		$out   = [];
		foreach ( [ 'subject', 'heading', 'body' ] as $f ) {
			$out[ $f ] = (string) ( $saved[ $f ] ?? '' ) ?: (string) ( $d[ $f ] ?? '' );
		}
		return $out;
	}

	/** @return array{subject:string,text:string,html:string} Ingevulde e-mail. */
	public static function render( string $key, array $vars ): array {
		$t    = self::get( $key );
		$d    = self::defaults()[ $key ] ?? [];
		$vars += Nexr_Mail_Layout::global_vars();
		// Een "naam" met een webadres erin is geen naam: dan alleen "Hoi,".
		if ( preg_match( '~[/@<>\[\]|]|www\.|\.\p{L}{2,}~u', (string) ( $vars['voornaam'] ?? '' ) ) ) {
			$vars['voornaam'] = '';
		}
		$map = [];
		foreach ( $vars as $k => $v ) {
			$map[ '{' . $k . '}' ] = trim( (string) $v );
		}
		$subject = strtr( $t['subject'], $map );
		return [
			'subject' => $subject,
			'text'    => Nexr_Mail_Layout::to_text( $t['body'], $vars ),
			'html'    => Nexr_Mail_Layout::page( Nexr_Mail_Layout::to_html( $t['body'], $vars ), [
				'subject' => $subject,
				'heading' => strtr( $t['heading'], $map ),
				'eyebrow' => $d['eyebrow'] ?? '',
				'reason'  => $d['reason'] ?? '',
			] ),
		];
	}

	public static function send( string $key, string $to, array $vars ): bool {
		$mail = self::render( $key, $vars );
		return Nexr_Mailer::send( $to, $mail['subject'], $mail['text'], [
			'html'     => $mail['html'],
			'reply_to' => Nexr_Mail_Layout::contact_email(), // De teksten nodigen uit om te antwoorden.
		] );
	}

	/** "Wachtwoord vergeten?" van WordPress in dezelfde stijl. */
	public static function lost_password( $email, $key, $user_login, $user ) {
		if ( ! is_array( $email ) || ! $user instanceof WP_User ) {
			return $email;
		}
		$mail = self::render( 'client_reset', [
			'voornaam' => $user->first_name,
			'link'     => network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $user_login ), 'login' ),
		] );
		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];
		$from    = nexr_setting( 'from_email', '' );
		if ( $from ) {
			$headers[] = sprintf( 'From: %s <%s>', nexr_setting( 'from_name', 'NexR' ), $from );
		}
		$email['subject'] = $mail['subject'];
		$email['message'] = $mail['html'];
		$email['headers'] = $headers;
		return $email;
	}

	/* ---------------------------------------------------------------------
	 * Beheer
	 * ------------------------------------------------------------------- */

	private static function example_vars(): array {
		return [
			'voornaam'         => 'Sanne',
			'training'         => 'APiK',
			'datum'            => 'woensdag 3 maart 2027, 13:00 - 14:00, Enschede',
			'aantal'           => '2 deelnemers',
			'bestelling'       => "2 x Stickervel\n1 x Notitieboek",
			'onderwerp'        => 'Vraag over het verslag',
			'contactwijze'     => 'per e-mail',
			'antwoord'         => 'Dank voor je vraag. Het verslag staat nu in je portaal.',
			'boekje'           => 'Durf te connecten',
			'geldig_tot'       => wp_date( 'j F Y', time() + (int) nexr_setting( 'booklet_link_days', 7 ) * DAY_IN_SECONDS ),
			'aantal_downloads' => (string) nexr_setting( 'booklet_max_downloads', 5 ),
			'link'             => home_url( '/voorbeeldlink/' ),
			'uitschrijflink'   => home_url( '/voorbeeldlink/' ),
			'gebruikersnaam'   => 'sanne',
		];
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$all    = self::defaults();
		$cur    = sanitize_key( $_GET['mail'] ?? array_key_first( $all ) ); // phpcs:ignore
		$is_sig = self::SIGNATURE_KEY === $cur;
		$cur    = $is_sig || isset( $all[ $cur ] ) ? $cur : array_key_first( $all );
		$link   = static fn( string $k, string $label, string $when ) => sprintf( '<li><a href="%s"%s>%s</a><small>%s</small></li>', esc_url( admin_url( 'admin.php?page=nexr-emails&mail=' . $k ) ), $k === $cur ? ' aria-current="page"' : '', esc_html( $label ), esc_html( $when ) );

		Nexr_Admin_Portal::styles();
		echo '<div class="wrap nx-admin"><h1>E-mails</h1>';
		Nexr_Admin_Portal::notice();
		echo '<p>Pas hier de teksten aan die de website automatisch verstuurt. Velden tussen accolades worden ingevuld bij het versturen.';
		if ( Nexr_Mailer::is_test_mode() ) {
			echo ' <strong>Let op:</strong> e-mail staat in testmodus. Berichten worden alleen gelogd in <a href="' . esc_url( admin_url( 'edit.php?post_type=nexr_submission&page=nexr-mail-log' ) ) . '">Mail-log</a>.';
		}
		echo '</p><div class="nx-admin__mailgrid"><nav class="nx-admin__card nx-admin__maillist" aria-label="E-mails">';
		echo '<h2>Onder elke e-mail</h2><ul>' . $link( self::SIGNATURE_KEY, 'Handtekening', 'Groet, naam en logo onder alle e-mails.' ) . '</ul>'; // phpcs:ignore
		$group = '';
		foreach ( $all as $k => $d ) {
			if ( $d['group'] !== $group ) {
				echo ( $group ? '</ul>' : '' ) . '<h2 style="margin-top:20px">' . esc_html( $d['group'] ) . '</h2><ul>';
				$group = $d['group'];
			}
			echo $link( $k, $d['label'], $d['when'] ); // phpcs:ignore
		}
		echo '</ul></nav><div>';
		echo '<form class="nx-admin__card" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nexr_email_templates"><input type="hidden" name="mail" value="' . esc_attr( $cur ) . '">';
		wp_nonce_field( 'nexr_email_templates' );
		$field = static fn( string $id, string $name, string $label, string $value ) => printf( '<p><label for="%1$s"><strong>%3$s</strong></label><br><input type="text" id="%1$s" name="%2$s" class="large-text" value="%4$s"></p>', esc_attr( $id ), esc_attr( $name ), esc_html( $label ), esc_attr( $value ) );

		if ( $is_sig ) {
			$s = Nexr_Mail_Layout::signature();
			echo '<h2>Handtekening</h2><p class="nx-admin__src">Staat onder elke e-mail aan klanten en aanvragers. Telefoon, e-mail, adres en sociale media komen uit Weergave › Customizer.</p>';
			$field( 'nx-sig-groet', 'groet', 'Groet', $s['groet'] );
			$field( 'nx-sig-naam', 'naam', 'Naam', $s['naam'] );
			$field( 'nx-sig-regel', 'regel', 'Regel onder het logo (mag leeg)', $s['regel'] );
			$preview = self::render( 'contact_confirm', self::example_vars() );
		} else {
			$def = $all[ $cur ];
			$tpl = self::get( $cur );
			printf( '<h2>%s</h2><p class="nx-admin__src">%s</p>', esc_html( $def['label'] ), esc_html( $def['when'] ) );
			$field( 'nx-subj', 'subject', 'Onderwerp', $tpl['subject'] );
			$field( 'nx-head', 'heading', 'Titel bovenin de e-mail', $tpl['heading'] );
			printf( '<p><label for="nx-body"><strong>Tekst</strong></label><br><textarea id="nx-body" name="body" rows="20" class="large-text" aria-describedby="nx-body-help">%s</textarea></p>', esc_textarea( $tpl['body'] ) );
			$codes = static fn( array $names ) => implode( ' ', array_map( static fn( $v ) => '<code>{' . esc_html( $v ) . '}</code>', $names ) );
			echo '<div id="nx-body-help" class="nx-admin__src"><p>Velden voor deze e-mail: ' . $codes( $def['vars'] ) . '<br>Velden voor elke e-mail: ' . $codes( array_keys( Nexr_Mail_Layout::global_vars() ) ) . '</p>'; // phpcs:ignore
			echo '<p>Opmaak: <code>## Tussenkop</code> <code>1. Stap</code> <code>- Punt</code> <code>&gt; Label: waarde</code> (grijs blok) <code>**vet**</code> <code>[knop: Tekst | {website}]</code><br>De groet en de handtekening komen er vanzelf onder.</p></div>';
			$preview = self::render( $cur, self::example_vars() );
		}
		echo '<p><button class="button button-primary" type="submit" name="do" value="save">Opslaan</button> <button class="button" type="submit" name="do" value="reset" onclick="return confirm(\'Standaardtekst terugzetten?\');">Standaardtekst terugzetten</button></p></form>';
		echo '<section class="nx-admin__card nx-admin__preview" aria-labelledby="nx-prev"><h2 id="nx-prev">Voorbeeld</h2><p class="nx-admin__src">Met fictieve gegevens. Sla eerst op om je wijziging hier te zien.</p>';
		printf( '<p><strong>Onderwerp:</strong> %s</p><iframe title="Voorbeeld van de e-mail" sandbox="" srcdoc="%s" style="display:block;width:100%%;height:1000px;border:1px solid #E5E5E5;border-radius:10px;background:#F0F0F0"></iframe></section>', esc_html( $preview['subject'] ), esc_attr( $preview['html'] ) );
		echo '</div></div></div>';
	}

	public static function save(): void {
		check_admin_referer( 'nexr_email_templates' );
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$key   = sanitize_key( wp_unslash( $_POST['mail'] ?? '' ) );
		$reset = 'reset' === ( $_POST['do'] ?? '' );
		$text  = static fn( string $f ) => sanitize_text_field( wp_unslash( $_POST[ $f ] ?? '' ) ); // phpcs:ignore
		$back  = admin_url( 'admin.php?page=nexr-emails&mail=' . $key . '&nx_msg=' );

		if ( self::SIGNATURE_KEY === $key ) {
			if ( $reset ) {
				delete_option( Nexr_Mail_Layout::SIGNATURE );
			} else {
				update_option( Nexr_Mail_Layout::SIGNATURE, [ 'groet' => $text( 'groet' ), 'naam' => $text( 'naam' ), 'regel' => $text( 'regel' ) ], false );
			}
			$label = 'Handtekening';
		} else {
			if ( ! isset( self::defaults()[ $key ] ) ) {
				wp_die( 'Onbekende e-mail.' );
			}
			$all = (array) get_option( self::OPTION, [] );
			if ( $reset ) {
				unset( $all[ $key ] );
			} else {
				$body = sanitize_textarea_field( wp_unslash( $_POST['body'] ?? '' ) );
				foreach ( self::required( $key ) as $var ) {
					if ( '' !== trim( $body ) && ! str_contains( $body, '{' . $var . '}' ) ) {
						wp_safe_redirect( $back . 'missing_var' );
						exit;
					}
				}
				$all[ $key ] = [ 'subject' => $text( 'subject' ), 'heading' => $text( 'heading' ), 'body' => $body ];
			}
			update_option( self::OPTION, $all, false );
			$label = self::defaults()[ $key ]['label'];
		}
		do_action( 'nexr/audit', $reset ? 'E-mailtekst teruggezet' : 'E-mailtekst aangepast', $label );
		wp_safe_redirect( $back . 'saved' );
		exit;
	}
}
