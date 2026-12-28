<?php
defined( 'ABSPATH' ) || exit;

/**
 * Integratiepunten (bewust zonder ingebouwde koppelingen met externe API's).
 *
 * 1. Generieke uitgaande webhook: definieer in wp-config.php (NOOIT in de repository):
 *      define( 'NEXR_WEBHOOK_URL', 'https://...' );      // bijv. Power Automate (Microsoft 365), Zapier of Make
 *      define( 'NEXR_WEBHOOK_SECRET', '...' );           // optioneel: HMAC-SHA256-handtekening in header X-NexR-Signature
 *    Gebeurtenissen: submission_created, newsletter_confirmed, newsletter_unsubscribed, submission_status_changed.
 *    Vanuit die automatisering kun je doorzetten naar Cirqll, Mailchimp of Microsoft 365 (bijv. een Teams-bericht).
 * 2. WordPress-actions voor ontwikkelaars: 'nexr/submission_created', 'nexr/newsletter_confirmed', enz.
 * 3. Officiële plugins (aanbevolen route): Mailchimp for WordPress, een SMTP-plugin met Microsoft 365-koppeling,
 *    en de trackingcode van Leadinfo via een cookie-/consenttool. Zie docs/INTEGRATIES.md.
 */
class Nexr_Integrations {

	public static function init(): void {
		add_action( 'nexr/submission_created', static function ( $id, $type, $fields ) {
			self::webhook( 'submission_created', (int) $id, [ 'type' => $type, 'fields' => $fields ] );
		}, 10, 3 );
		add_action( 'nexr/newsletter_confirmed', static function ( $id, $email, $name ) {
			self::webhook( 'newsletter_confirmed', (int) $id, [ 'type' => 'newsletter', 'fields' => [ 'email' => $email, 'voornaam' => $name ] ] );
		}, 10, 3 );
		add_action( 'nexr/newsletter_unsubscribed', static function ( $id, $email ) {
			self::webhook( 'newsletter_unsubscribed', (int) $id, [ 'type' => 'newsletter', 'fields' => [ 'email' => $email ] ] );
		}, 10, 2 );
		add_action( 'nexr/submission_status_changed', static function ( $id, $old, $new ) {
			self::webhook( 'submission_status_changed', (int) $id, [ 'type' => get_post_meta( $id, 'nexr_type', true ), 'old_status' => $old, 'new_status' => $new ] );
		}, 10, 3 );
	}

	public static function webhook_url(): string {
		if ( ! defined( 'NEXR_WEBHOOK_URL' ) ) {
			return '';
		}
		$url = (string) NEXR_WEBHOOK_URL;
		return str_starts_with( $url, 'https://' ) ? $url : '';
	}

	private static function webhook( string $event, int $id, array $payload ): void {
		$url = self::webhook_url();
		// Lokaal (LocalWP) en in testmodus gaan er geen gegevens naar buiten, tenzij expliciet toegestaan.
		if ( ! $url || ( ( nexr_is_local() || Nexr_Mailer::is_test_mode() ) && ! ( defined( 'NEXR_WEBHOOK_ALLOW_LOCAL' ) && NEXR_WEBHOOK_ALLOW_LOCAL ) ) ) {
			return;
		}
		if ( self::is_teams_format() ) {
			if ( 'submission_created' !== $event ) {
				return; // Teams krijgt alleen een melding bij een nieuwe aanvraag.
			}
			$body = wp_json_encode( self::teams_card( $id, (string) ( $payload['type'] ?? '' ), (array) ( $payload['fields'] ?? [] ) ) );
		} else {
			$body = wp_json_encode( [
				'event'         => $event,
				'submission_id' => $id,
				'site'          => home_url( '/' ),
				'time'          => gmdate( 'c' ),
			] + $payload );
		}
		$headers = [ 'Content-Type' => 'application/json' ];
		if ( defined( 'NEXR_WEBHOOK_SECRET' ) && NEXR_WEBHOOK_SECRET ) {
			$headers['X-NexR-Signature'] = 'sha256=' . hash_hmac( 'sha256', (string) $body, (string) NEXR_WEBHOOK_SECRET );
		}
		wp_remote_post( $url, [
			'body'     => $body,
			'headers'  => $headers,
			'timeout'  => 5,
			'blocking' => false,
		] );
	}

	/**
	 * Teams-formaat: define( 'NEXR_WEBHOOK_FORMAT', 'teams' ); in wp-config.php.
	 * Dan is het bericht een Adaptive Card die de Teams-workflow
	 * "Bericht in een kanaal plaatsen wanneer een webhookaanvraag wordt ontvangen" direct toont.
	 */
	public static function is_teams_format(): bool {
		return defined( 'NEXR_WEBHOOK_FORMAT' ) && 'teams' === NEXR_WEBHOOK_FORMAT;
	}

	/**
	 * Korte melding: soort aanvraag, naam en organisatie, plus een knop naar de aanvraag in het beheer.
	 * Bewust zonder e-mailadres, telefoonnummer of bericht; die staan alleen in WordPress.
	 */
	public static function teams_card( int $id, string $type, array $fields ): array {
		$defs  = class_exists( 'Nexr_Forms' ) ? Nexr_Forms::definitions() : [];
		$label = (string) ( $defs[ $type ]['label'] ?? $type );
		$name  = trim( (string) ( $fields['naam'] ?? trim( ( $fields['voornaam'] ?? '' ) . ' ' . ( $fields['achternaam'] ?? '' ) ) ) );
		$org   = trim( (string) ( $fields['organisatie'] ?? ( $fields['bedrijf'] ?? '' ) ) );
		$facts = [ [ 'title' => 'Soort', 'value' => $label ] ];
		if ( '' !== $name ) {
			$facts[] = [ 'title' => 'Naam', 'value' => $name ];
		}
		if ( '' !== $org ) {
			$facts[] = [ 'title' => 'Organisatie', 'value' => $org ];
		}
		$facts[] = [ 'title' => 'Website', 'value' => wp_parse_url( home_url(), PHP_URL_HOST ) ];
		return [
			'type'        => 'message',
			'attachments' => [ [
				'contentType' => 'application/vnd.microsoft.card.adaptive',
				'content'     => [
					'$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
					'type'    => 'AdaptiveCard',
					'version' => '1.4',
					'body'    => [
						[ 'type' => 'TextBlock', 'size' => 'Medium', 'weight' => 'Bolder', 'wrap' => true, 'text' => 'Nieuwe aanvraag: ' . $label ],
						[ 'type' => 'FactSet', 'facts' => $facts ],
					],
					'actions' => [ [
						'type'  => 'Action.OpenUrl',
						'title' => 'Bekijk in WordPress',
						'url'   => admin_url( 'post.php?post=' . $id . '&action=edit' ),
					] ],
				],
			] ],
		];
	}

	/** Statusoverzicht op de instellingenpagina. */
	public static function render_status(): void {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$smtp = is_plugin_active( 'wp-mail-smtp/wp_mail_smtp.php' ) || is_plugin_active( 'post-smtp/postman-smtp.php' ) || is_plugin_active( 'fluent-smtp/fluent-smtp.php' );
		$rows = [
			[ 'Webhook (Power Automate / Zapier / Make)', self::webhook_url() ? 'Ingesteld via wp-config.php' : 'Niet ingesteld', 'Zet NEXR_WEBHOOK_URL in wp-config.php. Gebruik dit om aanvragen door te zetten naar Cirqll, Microsoft 365 of Mailchimp.' ],
			[ 'Mailchimp', is_plugin_active( 'mailchimp-for-wp/mailchimp-for-wp.php' ) ? 'Plugin "Mailchimp for WordPress" actief' : 'Niet gekoppeld', 'Koppel via de officiële plugin of via de webhook bij "nieuwsbrief bevestigd".' ],
			[ 'Microsoft 365 (e-mail)', $smtp ? 'SMTP-plugin actief' : 'Geen SMTP-plugin', 'Voor betrouwbare verzending op de live-site: SMTP-plugin met Microsoft 365-koppeling.' ],
			[ 'Cirqll (CRM)', self::webhook_url() ? 'Via webhook mogelijk' : 'Niet gekoppeld', 'Vraag bij Cirqll na welke importroute zij ondersteunen; koppel via de webhook.' ],
			[ 'Leadinfo', 'Niet in de code opgenomen', 'Plaats de officiële Leadinfo-code via een cookie-/consenttool, pas na toestemming.' ],
		];
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Koppeling</th><th>Status</th><th>Hoe</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			printf( '<tr><td><strong>%s</strong></td><td>%s</td><td>%s</td></tr>', esc_html( $r[0] ), esc_html( $r[1] ), esc_html( $r[2] ) );
		}
		echo '</tbody></table><p class="description">Sleutels en webadressen van koppelingen horen in wp-config.php of in de instellingen van de officiële plugin, nooit in de code of de repository.</p>';
	}
}
