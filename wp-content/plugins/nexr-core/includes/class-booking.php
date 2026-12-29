<?php
defined( 'ABSPATH' ) || exit;

/**
 * Boekingspagina "Plan een kennismaking": [nexr_booking]
 * - Is de Outlook-agenda verbonden (Aanvragen › Boekingsagenda), dan toont de pagina onze eigen agenda (Nexr_Agenda).
 * - Anders, met een boekingslink (NexR › Website-gegevens) toont de pagina de online agenda, bijvoorbeeld Microsoft Bookings.
 * - Zonder boekingslink toont de pagina het contactformulier, zodat de knoppen nooit doodlopen.
 * De agenda is van een externe partij en wordt daarom pas geladen als de bezoeker op de knop klikt.
 */
class Nexr_Booking {

	const SLUG = 'plan-een-kennismaking';

	/** Diensten waarvan de boekingspagina in de site zelf mag worden getoond. Andere links openen in een nieuw venster. */
	const EMBED_HOSTS = [ 'outlook.office365.com', 'outlook.office.com', 'bookings.cloud.microsoft', 'calendly.com' ];

	public static function init(): void {
		add_shortcode( 'nexr_booking', [ __CLASS__, 'shortcode' ] );
	}

	/** Adres van de boekingspagina; bestaat die (nog) niet, dan de contactpagina. */
	public static function page_url(): string {
		$page = get_page_by_path( self::SLUG );
		return $page && 'publish' === $page->post_status ? (string) get_permalink( $page ) : home_url( '/contact/' );
	}

	/** Accepteert een https-link of een geplakte insluitcode (iframe). Al het andere wordt leeg. */
	public static function clean_url( string $raw ): string {
		$raw = trim( $raw );
		if ( preg_match( '~<iframe[^>]+src=["\']([^"\']+)~i', $raw, $m ) ) {
			$raw = html_entity_decode( $m[1], ENT_QUOTES );
		}
		$url = esc_url_raw( $raw, [ 'https' ] );
		return str_contains( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' ) ? $url : '';
	}

	public static function can_embed( string $url ): bool {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		// Persoonlijke pagina's ("Bookings with me") openen we in een nieuw venster.
		return in_array( $host, self::EMBED_HOSTS, true ) && false === stripos( $url, 'bookwithme' );
	}

	public static function shortcode(): string {
		wp_enqueue_style( 'nexr-booking', NEXR_CORE_URL . 'assets/booking.css', [], (string) filemtime( NEXR_CORE_DIR . 'assets/booking.css' ) );
		$demo = isset( $_GET['voorbeeld'] ) && nexr_is_local();
		if ( $demo || Nexr_Agenda::is_connected() ) {
			return Nexr_Agenda::render( $demo );
		}
		$url = self::clean_url( (string) nexr_setting( 'booking_url', '' ) );
		if ( '' === $url ) {
			return '<div class="nx-booking nx-booking--form"><h2>Laat weten wanneer het jou uitkomt</h2>'
				. '<p>Noem in je bericht een paar momenten die jou goed uitkomen. We nemen contact met je op om de afspraak te maken.</p>'
				. Nexr_Forms::render( 'contact', [ 'id_suffix' => 'kennismaking', 'subject' => 'Kennismaken', 'submit' => 'Vraag een kennismaking aan' ] )
				. '</div>';
		}

		$new  = '<span class="screen-reader-text"> (opent in een nieuw venster)</span>';
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$name = str_contains( $host, 'calendly' ) ? 'Calendly' : ( preg_match( '/(office|office365)\.com$|\.microsoft$/', $host ) ? 'Microsoft Bookings' : $host );
		if ( ! self::can_embed( $url ) ) {
			return sprintf(
				'<div class="nx-booking"><h2>Kies een datum en tijd</h2><p>Je kiest zelf een vrij moment in onze online agenda. Die opent bij %1$s in een nieuw venster.</p><p><a class="nx-btn nx-btn--primary" href="%2$s" target="_blank" rel="noopener">Open de agenda%3$s</a></p></div>',
				esc_html( $name ), esc_url( $url ), $new
			);
		}

		$js = NEXR_CORE_DIR . 'assets/booking.js';
		wp_enqueue_script( 'nexr-booking', NEXR_CORE_URL . 'assets/booking.js', [], (string) filemtime( $js ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
		// Zonder JavaScript is de knop een gewone link naar de agenda.
		return sprintf(
			'<div class="nx-booking" data-nx-booking="%2$s"><div class="nx-booking__intro"><h2>Kies een datum en tijd</h2>'
			. '<p>De agenda is van %1$s. Als je hem opent, maakt je browser verbinding met die dienst en kan die cookies plaatsen.</p>'
			. '<p><a class="nx-btn nx-btn--primary" data-nx-booking-open href="%2$s" target="_blank" rel="noopener">Toon de agenda</a></p></div>'
			. '<div class="nx-booking__frame" tabindex="-1" hidden></div>'
			. '<p class="nx-small nx-booking__alt" hidden>Zie je de agenda niet goed? <a href="%2$s" target="_blank" rel="noopener">Open hem in een nieuw venster%3$s</a>.</p></div>',
			esc_html( $name ), esc_url( $url ), $new
		);
	}

}
