<?php
defined( 'ABSPATH' ) || exit;

/**
 * E-mailteksten die NexR zelf aanpast (NexR › E-mails), met voorbeeld.
 * Velden tussen accolades, zoals {voornaam}, worden bij het versturen ingevuld.
 * Verstuurd wordt altijd via Nexr_Mailer (lokaal: alleen gelogd).
 */
class Nexr_Email_Templates {

	const OPTION = 'nexr_email_templates';

	public static function init(): void {
		add_action( 'admin_post_nexr_email_templates', [ __CLASS__, 'save' ] );
	}

	/** Standaardteksten en de velden die erin kunnen. */
	public static function defaults(): array {
		$groet = "\n\nHartelijke groet,\nTeam NexR";
		return [
			'training_confirm' => [
				'label'   => 'Aanmelding training ontvangen',
				'when'    => 'Naar de klant, direct na aanmelden voor een training.',
				'vars'    => [ 'voornaam', 'training', 'datum', 'aantal' ],
				'subject' => 'Je aanmelding voor {training}',
				'body'    => "Hoi {voornaam},\n\nBedankt voor je aanmelding voor {training} op {datum} ({aantal}).\n\nWe bevestigen je plek zo snel mogelijk." . $groet,
			],
			'training_status' => [
				'label'   => 'Plek in training bevestigd',
				'when'    => 'Naar de klant, als je een aanmelding op "Bevestigd" zet.',
				'vars'    => [ 'voornaam', 'training', 'datum', 'aantal' ],
				'subject' => 'Je plek bij {training} is bevestigd',
				'body'    => "Hoi {voornaam},\n\nGoed nieuws: je plek bij {training} op {datum} ({aantal}) is bevestigd. Tot dan!" . $groet,
			],
			'training_waitlist' => [
				'label'   => 'Training: op de wachtlijst',
				'when'    => 'Naar de klant, als je een aanmelding op "Wachtlijst" zet.',
				'vars'    => [ 'voornaam', 'training', 'datum' ],
				'subject' => 'Je staat op de wachtlijst voor {training}',
				'body'    => "Hoi {voornaam},\n\n{training} op {datum} is vol. Je staat op de wachtlijst; zodra er een plek vrijkomt, hoor je van ons." . $groet,
			],
			'interest_confirm' => [
				'label'   => 'Interesse in training ontvangen',
				'when'    => 'Naar de klant, na "Interesse doorgeven" (bijv. PIP-training).',
				'vars'    => [ 'voornaam', 'training' ],
				'subject' => 'Bedankt voor je interesse in {training}',
				'body'    => "Hoi {voornaam},\n\nBedankt voor je interesse in {training}. We nemen contact met je op om de mogelijkheden te bespreken." . $groet,
			],
			'merch_confirm' => [
				'label'   => 'Bestelling merch ontvangen',
				'when'    => 'Naar de klant, direct na een bestelaanvraag.',
				'vars'    => [ 'voornaam', 'bestelling' ],
				'subject' => 'We hebben je bestelling ontvangen',
				'body'    => "Hoi {voornaam},\n\nBedankt voor je bestelling:\n{bestelling}\n\nWe nemen contact met je op over de levering." . $groet,
			],
			'question_confirm' => [
				'label'   => 'Vraag uit het portaal ontvangen',
				'when'    => 'Naar de klant, direct na het stellen van een vraag.',
				'vars'    => [ 'voornaam', 'onderwerp' ],
				'subject' => 'We hebben je vraag ontvangen',
				'body'    => "Hoi {voornaam},\n\nBedankt voor je vraag. We nemen zo snel mogelijk contact met je op." . $groet,
			],
			'question_answer' => [
				'label'   => 'Antwoord op een vraag',
				'when'    => 'Naar de klant, als je in het beheer een vraag beantwoordt.',
				'vars'    => [ 'voornaam', 'onderwerp', 'antwoord', 'portaal' ],
				'subject' => 'Antwoord op je vraag: {onderwerp}',
				'body'    => "Hoi {voornaam},\n\n{antwoord}\n\nJe vindt dit antwoord ook in het klantenportaal: {portaal}" . $groet,
			],
			'client_invite' => [
				'label'   => 'Uitnodiging klantenportaal',
				'when'    => 'Naar een nieuwe klant, bij "Klant uitnodigen".',
				'vars'    => [ 'voornaam', 'link', 'portaal', 'gebruikersnaam' ],
				'subject' => 'Je toegang tot het klantenportaal van NexR',
				'body'    => "Hoi {voornaam},\n\nNexR heeft een account voor je aangemaakt in het klantenportaal. Daar vind je je rapporten, verslagen en planning, en meld je je aan voor trainingen.\n\nStel via deze link zelf een wachtwoord in (24 uur geldig):\n{link}\n\nDaarna log je in via {portaal}\nJe gebruikersnaam is: {gebruikersnaam} (of gebruik je e-mailadres)." . $groet,
			],
			'staff_invite' => [
				'label'   => 'Uitnodiging medewerker',
				'when'    => 'Naar een nieuwe medewerker, bij "Medewerker toevoegen".',
				'vars'    => [ 'voornaam', 'link', 'portaal', 'gebruikersnaam' ],
				'subject' => 'Je account voor het beheer van de NexR-website',
				'body'    => "Hoi {voornaam},\n\nEr is een account voor je aangemaakt om de NexR-website te beheren.\n\nStel via deze link zelf een wachtwoord in (24 uur geldig):\n{link}\n\nDaarna log je in via {portaal}\nJe gebruikersnaam is: {gebruikersnaam}." . $groet,
			],
			'client_reset' => [
				'label'   => 'Nieuw wachtwoord instellen',
				'when'    => 'Naar de klant, bij "Wachtwoordlink sturen".',
				'vars'    => [ 'voornaam', 'link' ],
				'subject' => 'Stel een nieuw wachtwoord in voor het klantenportaal',
				'body'    => "Hoi {voornaam},\n\nVia deze link stel je een nieuw wachtwoord in voor het klantenportaal van NexR (24 uur geldig):\n{link}\n\nHeb je hier niet om gevraagd? Dan kun je deze e-mail negeren." . $groet,
			],
		];
	}

	/** Verplichte velden: zonder deze werkt de mail niet. */
	private static function required( string $key ): array {
		return match ( $key ) {
			'client_invite', 'client_reset', 'staff_invite' => [ 'link' ],
			'question_answer'               => [ 'antwoord' ],
			default                         => [],
		};
	}

	public static function get( string $key ): array {
		$d     = self::defaults()[ $key ] ?? [ 'subject' => '', 'body' => '' ];
		$saved = (array) ( get_option( self::OPTION, [] )[ $key ] ?? [] );
		return [
			'subject' => (string) ( $saved['subject'] ?? '' ) ?: $d['subject'],
			'body'    => (string) ( $saved['body'] ?? '' ) ?: $d['body'],
		];
	}

	/** [onderwerp, tekst] met ingevulde velden. */
	public static function render( string $key, array $vars ): array {
		$t    = self::get( $key );
		$map  = [];
		foreach ( $vars as $k => $v ) {
			$map[ '{' . $k . '}' ] = (string) $v;
		}
		return [ strtr( $t['subject'], $map ), strtr( $t['body'], $map ) ];
	}

	public static function send( string $key, string $to, array $vars ): bool {
		[ $subject, $body ] = self::render( $key, $vars );
		return Nexr_Mailer::send( $to, $subject, $body );
	}

	/* ---------------------------------------------------------------------
	 * Beheer
	 * ------------------------------------------------------------------- */

	private static function example_vars(): array {
		return [
			'voornaam'       => 'Sanne',
			'training'       => 'APiK',
			'datum'          => 'woensdag 3 maart 2027, 13:00 - 14:00, Enschede',
			'aantal'         => '2 deelnemers',
			'bestelling'     => "2 x Stickervel\n1 x Notitieboek",
			'onderwerp'      => 'Vraag over het verslag',
			'antwoord'       => 'Dank voor je vraag. Het verslag staat nu in je portaal.',
			'link'           => home_url( '/wp-login.php?action=rp&key=•••' ),
			'portaal'        => Nexr_Portal::url(),
			'gebruikersnaam' => 'sanne',
		];
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$all  = self::defaults();
		$cur  = sanitize_key( $_GET['mail'] ?? array_key_first( $all ) ); // phpcs:ignore
		$cur  = isset( $all[ $cur ] ) ? $cur : array_key_first( $all );
		$def  = $all[ $cur ];
		$tpl  = self::get( $cur );
		[ $ps, $pb ] = self::render( $cur, self::example_vars() );
		Nexr_Admin_Portal::styles();
		echo '<div class="wrap nx-admin"><h1>E-mails</h1>';
		Nexr_Admin_Portal::notice();
		echo '<p>Pas hier de teksten aan die de website automatisch verstuurt. Velden tussen accolades worden ingevuld bij het versturen.';
		if ( Nexr_Mailer::is_test_mode() ) {
			echo ' <strong>Let op:</strong> e-mail staat in testmodus. Berichten worden alleen gelogd in <a href="' . esc_url( admin_url( 'edit.php?post_type=nexr_submission&page=nexr-mail-log' ) ) . '">Mail-log</a>.';
		}
		echo '</p><div class="nx-admin__mailgrid"><nav class="nx-admin__card nx-admin__maillist" aria-label="E-mails"><ul>';
		foreach ( $all as $k => $d ) {
			printf( '<li><a href="%s"%s>%s</a><small>%s</small></li>', esc_url( admin_url( 'admin.php?page=nexr-emails&mail=' . $k ) ), $k === $cur ? ' aria-current="page"' : '', esc_html( $d['label'] ), esc_html( $d['when'] ) );
		}
		echo '</ul></nav><div>';
		echo '<form class="nx-admin__card" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nexr_email_templates"><input type="hidden" name="mail" value="' . esc_attr( $cur ) . '">';
		wp_nonce_field( 'nexr_email_templates' );
		printf( '<h2>%s</h2><p class="nx-admin__src">%s</p>', esc_html( $def['label'] ), esc_html( $def['when'] ) );
		printf( '<p><label for="nx-subj"><strong>Onderwerp</strong></label><br><input type="text" id="nx-subj" name="subject" class="large-text" value="%s"></p>', esc_attr( $tpl['subject'] ) );
		printf( '<p><label for="nx-body"><strong>Tekst</strong></label><br><textarea id="nx-body" name="body" rows="12" class="large-text">%s</textarea></p>', esc_textarea( $tpl['body'] ) );
		echo '<p class="nx-admin__src">Beschikbare velden: ' . implode( ' ', array_map( static fn( $v ) => '<code>{' . esc_html( $v ) . '}</code>', $def['vars'] ) ) . '</p>';
		echo '<p><button class="button button-primary" type="submit" name="do" value="save">Opslaan</button> <button class="button" type="submit" name="do" value="reset" onclick="return confirm(\'Standaardtekst terugzetten?\');">Standaardtekst terugzetten</button></p></form>';
		echo '<section class="nx-admin__card nx-admin__preview" aria-labelledby="nx-prev"><h2 id="nx-prev">Voorbeeld</h2><p class="nx-admin__src">Met fictieve gegevens. Sla eerst op om je wijziging hier te zien.</p>';
		printf( '<p><strong>Onderwerp:</strong> %s</p><div class="nx-admin__mail">%s</div></section>', esc_html( $ps ), nl2br( esc_html( $pb ) ) );
		echo '</div></div></div>';
	}

	public static function save(): void {
		check_admin_referer( 'nexr_email_templates' );
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$key = sanitize_key( wp_unslash( $_POST['mail'] ?? '' ) );
		if ( ! isset( self::defaults()[ $key ] ) ) {
			wp_die( 'Onbekende e-mail.' );
		}
		$all = (array) get_option( self::OPTION, [] );
		$msg = 'saved';
		if ( 'reset' === ( $_POST['do'] ?? '' ) ) {
			unset( $all[ $key ] );
		} else {
			$body = sanitize_textarea_field( wp_unslash( $_POST['body'] ?? '' ) );
			foreach ( self::required( $key ) as $var ) {
				if ( ! str_contains( $body, '{' . $var . '}' ) ) {
					wp_safe_redirect( admin_url( 'admin.php?page=nexr-emails&mail=' . $key . '&nx_msg=missing_var' ) );
					exit;
				}
			}
			$all[ $key ] = [ 'subject' => sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) ), 'body' => $body ];
		}
		update_option( self::OPTION, $all, false );
		do_action( 'nexr/audit', 'reset' === ( $_POST['do'] ?? '' ) ? 'E-mailtekst teruggezet' : 'E-mailtekst aangepast', self::defaults()[ $key ]['label'] );
		wp_safe_redirect( admin_url( 'admin.php?page=nexr-emails&mail=' . $key . '&nx_msg=' . $msg ) );
		exit;
	}
}
