<?php
defined( 'ABSPATH' ) || exit;

/**
 * Eigen boekingsagenda in NexR-stijl, gekoppeld aan één Outlook-agenda via Microsoft Graph (OAuth2, gedelegeerd).
 * - Degene van wie de agenda is, logt één keer in. De site kan daarna alleen bij die agenda.
 * - De site leest alleen begin, eind en beschikbaarheid van afspraken, nooit titels of deelnemers.
 * - Een boeking wordt een afspraak in Outlook; Microsoft stuurt de bezoeker de uitnodiging.
 * - Zonder werkende verbinding valt de pagina terug op de Microsoft-link of het formulier (zie Nexr_Booking).
 * Client-ID en -geheim staan in de database of in wp-config.php, nooit in de code.
 */
class Nexr_Agenda {

	const GRAPH      = 'https://graph.microsoft.com/v1.0';
	const LOGIN      = 'https://login.microsoftonline.com/';
	const SCOPE      = 'offline_access User.Read Calendars.ReadWrite';
	const OPT_CLIENT = 'nexr_agenda_client';
	const OPT_TOKENS = 'nexr_agenda_tokens';
	const OPT_CONFIG = 'nexr_agenda_config';
	const PAGE       = 'nexr-boekingsagenda';
	const TZ         = 'Europe/Amsterdam';
	const COOKIE     = 'nexr_agenda_state';

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 31 );
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
		foreach ( [ 'save', 'connect', 'disconnect', 'test' ] as $a ) {
			add_action( 'admin_post_nexr_agenda_' . $a, [ __CLASS__, 'handle_' . $a ] );
		}
		add_action( 'nexr_agenda_daily', [ __CLASS__, 'keep_alive' ] );
		if ( ! wp_next_scheduled( 'nexr_agenda_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nexr_agenda_daily' );
		}
	}

	/* Instellingen ---------------------------------------------------------- */

	/** Standaard gelijk aan Henks pagina in Microsoft Bookings (29-12-2026): ma-vr, 8.00-17.00 uur, 30 minuten. */
	public static function config(): array {
		return wp_parse_args( (array) get_option( self::OPT_CONFIG, [] ), [
			'days' => [ 1, 2, 3, 4, 5 ], 'start' => '08:00', 'end' => '17:00', 'minutes' => 30, 'lead' => 4, 'horizon' => 60, 'teams' => 1, 'person' => 'Henk',
		] );
	}

	private static function client(): array {
		$c = (array) get_option( self::OPT_CLIENT, [] );
		return [
			'tenant' => defined( 'NEXR_AGENDA_TENANT_ID' ) ? (string) NEXR_AGENDA_TENANT_ID : (string) ( $c['tenant'] ?? '' ),
			'id'     => defined( 'NEXR_AGENDA_CLIENT_ID' ) ? (string) NEXR_AGENDA_CLIENT_ID : (string) ( $c['id'] ?? '' ),
			'secret' => defined( 'NEXR_AGENDA_CLIENT_SECRET' ) ? (string) NEXR_AGENDA_CLIENT_SECRET : (string) ( $c['secret'] ?? '' ),
		];
	}

	public static function is_connected(): bool {
		$t = (array) get_option( self::OPT_TOKENS, [] );
		return ! empty( $t['refresh'] ) && empty( $t['error'] );
	}

	public static function redirect_uri(): string {
		return rest_url( 'nexr/v1/agenda-verbinden' );
	}

	/* Tijden ---------------------------------------------------------------- */

	/** Vrije tijden per dag tussen twee momenten. $busy = lijst van [ begin, eind ] als unix-tijd. */
	public static function slots( int $from, int $to, array $busy, int $now ): array {
		$c    = self::config();
		$tz   = new DateTimeZone( self::TZ );
		$len  = max( 10, (int) $c['minutes'] ) * 60;
		$min  = $now + (int) $c['lead'] * HOUR_IN_SECONDS;
		$max  = $now + (int) $c['horizon'] * DAY_IN_SECONDS;
		$day  = ( new DateTimeImmutable( '@' . $from ) )->setTimezone( $tz )->setTime( 0, 0 );
		$out  = [];
		for ( ; $day->getTimestamp() < $to; $day = $day->modify( '+1 day' ) ) {
			if ( ! in_array( (int) $day->format( 'N' ), array_map( 'intval', $c['days'] ), true ) ) {
				continue;
			}
			$end = $day->modify( $c['end'] )->getTimestamp();
			for ( $s = $day->modify( $c['start'] )->getTimestamp(); $s + $len <= $end; $s += $len ) {
				if ( $s < $min || $s > $max || $s < $from || $s >= $to ) {
					continue;
				}
				foreach ( $busy as [ $b, $e ] ) {
					if ( $s < $e && $s + $len > $b ) {
						continue 2;
					}
				}
				$out[ $day->format( 'Y-m-d' ) ][] = ( new DateTimeImmutable( '@' . $s ) )->setTimezone( $tz )->format( 'H:i' );
			}
		}
		return $out;
	}

	/** @return array|WP_Error Bezette blokken uit Outlook. */
	private static function busy( int $from, int $to ) {
		$url = self::GRAPH . '/me/calendarView?' . http_build_query( [
			'startDateTime' => gmdate( 'Y-m-d\TH:i:s\Z', $from ),
			'endDateTime'   => gmdate( 'Y-m-d\TH:i:s\Z', $to ),
			'$select'       => 'start,end,showAs,isCancelled',
			'$top'          => 200,
		], '', '&', PHP_QUERY_RFC3986 );
		$busy = [];
		for ( $i = 0; $url; $i++ ) {
			// Liever geen tijden dan tijden die misschien bezet zijn.
			if ( $i >= 10 || ! str_starts_with( $url, self::GRAPH . '/' ) ) {
				return new WP_Error( 'nexr_agenda', 'De agenda kon niet volledig worden gelezen.' );
			}
			$r = self::request( 'GET', $url );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			foreach ( $r['value'] ?? [] as $ev ) {
				if ( ! empty( $ev['isCancelled'] ) || in_array( $ev['showAs'] ?? '', [ 'free', 'workingElsewhere' ], true ) ) {
					continue;
				}
				$b = strtotime( substr( (string) ( $ev['start']['dateTime'] ?? '' ), 0, 19 ) . ' UTC' );
				$e = strtotime( substr( (string) ( $ev['end']['dateTime'] ?? '' ), 0, 19 ) . ' UTC' );
				if ( ! $b || ! $e ) {
					return new WP_Error( 'nexr_agenda', 'Een afspraak kon niet worden gelezen.' );
				}
				$busy[] = [ $b, $e ];
			}
			$url = (string) ( $r['@odata.nextLink'] ?? '' );
		}
		return $busy;
	}

	/** Voorbeeld met verzonnen tijden: alleen op de lokale site, via ?voorbeeld=1. Er wordt niets geboekt. */
	private static function demo_busy( int $from, int $to ): array {
		$busy = [];
		for ( $d = $from; $d < $to; $d += DAY_IN_SECONDS ) {
			$n      = (int) gmdate( 'z', $d );
			$busy[] = [ $d + ( 8 + $n % 4 ) * 3600, $d + ( 10 + $n % 4 ) * 3600 ];
			$busy[] = [ $d + ( 13 + $n % 3 ) * 3600, $d + ( 14 + $n % 3 ) * 3600 ];
		}
		return $busy;
	}

	/* Publieke eindpunten --------------------------------------------------- */

	public static function routes(): void {
		register_rest_route( 'nexr/v1', '/agenda', [
			[ 'methods' => 'GET', 'callback' => [ __CLASS__, 'rest_slots' ], 'permission_callback' => '__return_true' ],
			[ 'methods' => 'POST', 'callback' => [ __CLASS__, 'rest_book' ], 'permission_callback' => '__return_true' ],
		] );
		register_rest_route( 'nexr/v1', '/agenda-verbinden', [ 'methods' => 'GET', 'callback' => [ __CLASS__, 'callback' ], 'permission_callback' => '__return_true' ] );
	}

	private static function reply( array $data, int $status = 200 ): WP_REST_Response {
		$r = new WP_REST_Response( $data, $status );
		$r->header( 'Cache-Control', 'no-store, private' );
		$r->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		return $r;
	}

	private static function sign( int $t ): string {
		return $t . '.' . substr( hash_hmac( 'sha256', 'agenda' . $t, wp_salt( 'nonce' ) ), 0, 24 );
	}

	public static function rest_slots( WP_REST_Request $q ): WP_REST_Response {
		$demo = '1' === (string) $q['voorbeeld'] && nexr_is_local();
		$m    = (string) $q['maand'];
		if ( ! preg_match( '/^20\d\d-(0[1-9]|1[0-2])$/', $m ) ) {
			return self::reply( [ 'fout' => 'Ongeldige maand.' ], 400 );
		}
		$first = new DateTimeImmutable( $m . '-01', new DateTimeZone( self::TZ ) );
		$from  = max( $first->getTimestamp(), time() );
		$to    = min( $first->modify( '+1 month' )->getTimestamp(), time() + (int) self::config()['horizon'] * DAY_IN_SECONDS );
		$days  = [];
		if ( $from < $to ) {
			$key  = 'nexr_agenda_' . ( $demo ? 'v_' : '' ) . $m;
			$busy = get_transient( $key );
			if ( ! is_array( $busy ) ) {
				$busy = $demo ? self::demo_busy( $first->getTimestamp(), $to ) : self::busy( $from, $to );
				if ( is_wp_error( $busy ) ) {
					return self::reply( [ 'fout' => 'De agenda is even niet bereikbaar.' ], 503 );
				}
				set_transient( $key, $busy, MINUTE_IN_SECONDS );
			}
			$days = self::slots( $from, $to, $busy, time() );
		}
		return self::reply( [ 'dagen' => (object) $days, 'sleutel' => self::sign( time() ) ] );
	}

	public static function rest_book( WP_REST_Request $q ): WP_REST_Response {
		$f   = [];
		$max = [ 'naam' => 80, 'email' => 190, 'telefoon' => 40, 'organisatie' => 160, 'bericht' => 2000 ];
		foreach ( $max as $k => $n ) {
			$v       = is_scalar( $q[ $k ] ) ? (string) $q[ $k ] : '';
			$f[ $k ] = mb_substr( 'bericht' === $k ? sanitize_textarea_field( $v ) : sanitize_text_field( $v ), 0, $n );
		}
		$errors = [];
		// De naam komt in de uitnodiging te staan: geen webadressen, zodat niemand via ons spam kan versturen.
		if ( '' === $f['naam'] || preg_match( '~https?:|www\.|[/<>@]|\.[a-z]{2,}(\s|$)~i', $f['naam'] ) ) {
			$errors['naam'] = 'Vul je naam in.';
		}
		if ( ! is_email( $f['email'] ) ) {
			$errors['email'] = 'Vul een geldig e-mailadres in, bijvoorbeeld naam@organisatie.nl.';
		}
		$day  = is_scalar( $q['dag'] ) ? (string) $q['dag'] : '';
		$time = is_scalar( $q['tijd'] ) ? (string) $q['tijd'] : '';
		if ( ! preg_match( '/^20\d\d-\d\d-\d\d$/', $day ) || ! preg_match( '/^\d\d:\d\d$/', $time ) ) {
			$errors['tijd'] = 'Kies een datum en tijd.';
		}
		if ( $errors ) {
			return self::reply( [ 'fouten' => $errors ], 422 );
		}
		$t = (int) strtok( (string) $q['sleutel'], '.' );
		if ( ! empty( $q['nx_hp'] ) || ! hash_equals( self::sign( $t ), (string) $q['sleutel'] ) || time() - $t < 3 || time() - $t > DAY_IN_SECONDS ) {
			return self::reply( [ 'fout' => 'De pagina stond te lang open. Vernieuw de pagina en probeer het opnieuw.' ], 400 );
		}

		$demo = '1' === (string) $q['voorbeeld'] && nexr_is_local();
		if ( ! $demo && ! self::rate_ok() ) {
			return self::reply( [ 'fout' => 'Er zijn net meerdere afspraken vanaf jouw verbinding gemaakt. Probeer het later opnieuw of bel ons.' ], 429 );
		}
		$tz    = new DateTimeZone( self::TZ );
		$start = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', "$day $time", $tz );
		if ( ! $start || $start->format( 'Y-m-d H:i' ) !== "$day $time" ) {
			return self::reply( [ 'fouten' => [ 'tijd' => 'Kies een datum en tijd.' ] ], 422 );
		}
		$end  = $start->getTimestamp() + (int) self::config()['minutes'] * 60;
		$lock = 'nexr_agenda_slot_' . $start->getTimestamp();
		if ( ! $demo ) {
			// Twee bezoekers tegelijk: add_option lukt maar voor één van beiden.
			if ( (int) get_option( $lock, 0 ) && (int) get_option( $lock ) < time() - 60 ) {
				delete_option( $lock );
			}
			if ( ! add_option( $lock, time(), '', false ) ) {
				return self::reply( [ 'bezet' => true, 'fout' => 'Deze tijd is net gekozen door iemand anders. Kies een andere tijd.' ], 409 );
			}
		}
		$result = self::book( $start, $end, $f, $demo );
		if ( ! $demo ) {
			delete_option( $lock );
			delete_transient( 'nexr_agenda_' . $start->format( 'Y-m' ) );
		}
		return $result;
	}

	private static function book( DateTimeImmutable $start, int $end, array $f, bool $demo ): WP_REST_Response {
		$c     = self::config();
		$from  = $start->setTime( 0, 0 )->getTimestamp();
		$busy  = $demo ? self::demo_busy( $start->modify( 'first day of this month' )->setTime( 0, 0 )->getTimestamp(), $end ) : self::busy( $start->getTimestamp(), $end );
		$error = self::reply( [ 'fout' => 'Het boeken lukt nu niet. Probeer het later opnieuw of bel ons.' ], 503 );
		if ( is_wp_error( $busy ) ) {
			return $error;
		}
		$free = self::slots( $from, $from + DAY_IN_SECONDS + HOUR_IN_SECONDS, $busy, time() );
		if ( ! in_array( $start->format( 'H:i' ), $free[ $start->format( 'Y-m-d' ) ] ?? [], true ) ) {
			return self::reply( [ 'bezet' => true, 'fout' => 'Deze tijd is niet meer vrij. Kies een andere tijd.' ], 409 );
		}
		if ( $demo ) {
			return self::reply( [ 'gelukt' => true, 'voorbeeld' => true ] );
		}

		$event = [
			'subject'       => 'Kennismaking NexR: ' . $f['naam'],
			'body'          => [ 'contentType' => 'HTML', 'content' => '<p>Hoi,</p><p>Je kennismaking met ' . esc_html( $c['person'] ) . ' van NexR staat gepland.' . ( $c['teams'] ? ' Je neemt deel via de Teams-link in deze uitnodiging.' : ' We nemen contact met je op over de locatie.' ) . '</p><p>Komt het toch niet uit? Wijs de uitnodiging dan af of beantwoord deze e-mail.</p><p>Tot dan!<br>NexR</p>' ],
			'start'         => [ 'dateTime' => gmdate( 'Y-m-d\TH:i:s', $start->getTimestamp() ), 'timeZone' => 'UTC' ],
			'end'           => [ 'dateTime' => gmdate( 'Y-m-d\TH:i:s', $end ), 'timeZone' => 'UTC' ],
			'attendees'     => [ [ 'type' => 'required', 'emailAddress' => [ 'address' => $f['email'], 'name' => $f['naam'] ] ] ],
			'transactionId' => wp_generate_uuid4(),
		];
		if ( $c['teams'] ) {
			$event += [ 'isOnlineMeeting' => true, 'onlineMeetingProvider' => 'teamsForBusiness' ];
		}
		$r = self::request( 'POST', self::GRAPH . '/me/events', $event );
		if ( is_wp_error( $r ) ) {
			return $error;
		}

		// Ook bewaren bij Aanvragen, zodat bewaartermijn, privacyverzoeken en Cirqll gewoon werken.
		$when   = wp_date( 'l j F Y \o\m H.i \u\u\r', $start->getTimestamp(), $start->getTimezone() );
		$fields = [ 'naam' => $f['naam'], 'email' => $f['email'], 'telefoon' => $f['telefoon'], 'organisatie' => $f['organisatie'], 'onderwerp' => 'Kennismaken', 'bericht' => trim( "Kennismaking met {$c['person']} geboekt op {$when}.\n\n" . $f['bericht'] ), 'voorkeur' => 'E-mail' ];
		$id     = Nexr_Forms::create_submission( 'contact', $fields, $f['email'], $f['naam'] );
		if ( $id ) {
			$link = admin_url( 'post.php?post=' . $id . '&action=edit' );
			Nexr_Mailer::notify_admins( 'Nieuwe kennismaking geboekt via de website', "Er is een kennismaking met {$c['person']} geboekt op {$when}. De afspraak staat in Outlook.\n\nBekijk de gegevens in WordPress. Je moet hiervoor ingelogd zijn.\n\n[knop: Bekijk de aanvraag | {$link}]" );
			do_action( 'nexr/submission_created', $id, 'contact', $fields );
		}
		return self::reply( [ 'gelukt' => true ] );
	}

	private static function rate_ok(): bool {
		$key = 'nexr_agenda_rl_' . substr( hash_hmac( 'sha256', (string) ( $_SERVER['REMOTE_ADDR'] ?? 'x' ), wp_salt( 'auth' ) ), 0, 24 );
		$n   = (int) get_transient( $key );
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return $n < 5;
	}

	/* Weergave -------------------------------------------------------------- */

	public static function render( bool $demo ): string {
		$c   = self::config();
		$ver = static fn( $f ) => (string) filemtime( NEXR_CORE_DIR . $f );
		wp_enqueue_style( 'nexr-forms' );
		wp_enqueue_script( 'nexr-agenda', NEXR_CORE_URL . 'assets/agenda.js', [], $ver( 'assets/agenda.js' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );

		$photo = '';
		foreach ( get_posts( [ 'post_type' => 'nexr_person', 'post_status' => 'publish', 'posts_per_page' => 50 ] ) as $p ) {
			if ( 0 === stripos( $p->post_title, $c['person'] ) && has_post_thumbnail( $p ) ) {
				$photo = get_the_post_thumbnail( $p, 'medium', [ 'class' => 'nx-agenda__photo', 'alt' => $p->post_title ] );
				break;
			}
		}
		$field = static fn( string $n, string $l, string $type, string $auto, bool $req = false, int $max = 160 ) => sprintf(
			'<div class="nx-field"><label class="nx-field__label" for="nx-ag-%1$s">%2$s%6$s</label><input type="%3$s" id="nx-ag-%1$s" name="%1$s" autocomplete="%4$s" maxlength="%5$d"%7$s aria-describedby="nx-ag-%1$s-error"><p class="nx-field__error" id="nx-ag-%1$s-error" hidden></p></div>',
			$n, $l, $type, $auto, $max, $req ? ' <span class="nx-field__req" aria-hidden="true">*</span>' : '', $req ? ' required' : ''
		);
		$link = Nexr_Booking::clean_url( (string) nexr_setting( 'booking_url', '' ) );
		$alt  = $link ? '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">Open de agenda bij Microsoft<span class="screen-reader-text"> (opent in een nieuw venster)</span></a> of bel ' : 'Bel ';
		$alt .= '<a href="tel:0851307956">085 130 79 56</a>.';

		return ( $demo ? '<p class="nx-agenda__demo"><strong>Voorbeeld:</strong> deze tijden zijn verzonnen en er wordt niets geboekt.</p>' : '' )
			. '<div class="nx-booking nx-agenda" data-nx-agenda="' . esc_url( rest_url( 'nexr/v1/agenda' ) ) . '" data-voorbeeld="' . ( $demo ? '1' : '' ) . '">'
			. '<div class="nx-agenda__who">' . $photo . '<div><h2>Kennismaken met ' . esc_html( $c['person'] ) . '</h2><p>' . (int) $c['minutes'] . ' minuten' . ( $c['teams'] ? ', online via Teams' : '' ) . '. Vrijblijvend.</p></div></div>'
			. '<noscript><p>Voor deze agenda is JavaScript nodig. ' . $alt . '</p></noscript>'
			. '<p class="nx-agenda__error" role="alert" hidden></p><p class="nx-agenda__alt" hidden>' . $alt . '</p>'
			. '<div class="nx-agenda__pick" hidden><div class="nx-agenda__cal"><div class="nx-agenda__nav"><button type="button" data-prev aria-label="Vorige maand">&#8592;</button><h3 aria-live="polite"></h3><button type="button" data-next aria-label="Volgende maand">&#8594;</button></div><div class="nx-agenda__week" aria-hidden="true"><span>ma</span><span>di</span><span>wo</span><span>do</span><span>vr</span><span>za</span><span>zo</span></div><div class="nx-agenda__days"></div></div>'
			. '<div class="nx-agenda__times"><h3 tabindex="-1" aria-live="polite">Kies eerst een dag</h3><div class="nx-agenda__slots"></div><p class="nx-small">Tijden in Nederland.</p></div></div>'
			. '<form class="nx-form nx-agenda__form" novalidate hidden><h3 tabindex="-1"></h3><p><button type="button" class="nx-agenda__back" data-back>Andere tijd kiezen</button></p>'
			. $field( 'naam', 'Naam', 'text', 'name', true, 80 ) . $field( 'email', 'E-mailadres', 'email', 'email', true, 190 ) . $field( 'organisatie', 'Organisatie (optioneel)', 'text', 'organization' ) . $field( 'telefoon', 'Telefoonnummer (optioneel)', 'tel', 'tel', false, 40 )
			. '<div class="nx-field"><label class="nx-field__label" for="nx-ag-bericht">Waar wil je het over hebben? (optioneel)</label><textarea id="nx-ag-bericht" name="bericht" rows="3" maxlength="2000"></textarea></div>'
			. '<div class="nx-hp" aria-hidden="true"><label for="nx-ag-hp">Laat dit veld leeg</label><input type="text" id="nx-ag-hp" name="nx_hp" tabindex="-1" autocomplete="off"></div>'
			. '<p class="nx-form__privacy">We gebruiken je gegevens om de afspraak te maken. <a href="' . esc_url( nexr_page_url( 'page_privacy', home_url( '/privacyverklaring/' ) ) ) . '">Lees onze privacyverklaring</a>.</p>'
			. '<button type="submit" class="nx-btn nx-btn--primary">Bevestig de afspraak</button></form>'
			. '<div class="nx-agenda__done" hidden><h3 tabindex="-1">Je afspraak staat</h3><p data-when></p><p>' . ( $demo ? 'Dit was een voorbeeld: er is geen afspraak gemaakt.' : 'Je ontvangt een uitnodiging per e-mail.' ) . '</p></div></div>';
	}

	/* Microsoft-verbinding --------------------------------------------------- */

	private static function token_request( array $body ) {
		$c = self::client();
		$r = wp_remote_post( self::LOGIN . rawurlencode( $c['tenant'] ) . '/oauth2/v2.0/token', [
			'timeout' => 15,
			'body'    => $body + [ 'client_id' => $c['id'], 'client_secret' => $c['secret'], 'scope' => self::SCOPE ],
		] );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$d   = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		$old = (array) get_option( self::OPT_TOKENS, [] );
		if ( empty( $d['access_token'] ) ) {
			$code = sanitize_key( $d['error'] ?? 'onbekend' );
			if ( 'refresh_token' === $body['grant_type'] && in_array( $code, [ 'invalid_grant', 'invalid_client', 'unauthorized_client' ], true ) ) {
				if ( empty( $old['error'] ) ) {
					Nexr_Mailer::notify_admins( 'De boekingsagenda is niet meer verbonden', "De website kan niet meer bij de Outlook-agenda. Bezoekers zien nu de Microsoft-link of het formulier.\n\nVerbind de agenda opnieuw in WordPress.\n\n[knop: Naar de boekingsagenda | " . self::admin_url() . ']' );
				}
				update_option( self::OPT_TOKENS, [ 'error' => $code ] + $old, false );
			}
			return new WP_Error( 'nexr_agenda_token', 'Microsoft gaf geen toegang (' . $code . ').' );
		}
		update_option( self::OPT_TOKENS, [
			'access'    => (string) $d['access_token'],
			'refresh'   => (string) ( $d['refresh_token'] ?? ( $old['refresh'] ?? '' ) ),
			'expires'   => time() + (int) ( $d['expires_in'] ?? 3600 ),
			'refreshed' => time(),
			'name'      => (string) ( $old['name'] ?? '' ),
		], false );
		return true;
	}

	private static function refresh() {
		$t = (array) get_option( self::OPT_TOKENS, [] );
		return empty( $t['refresh'] ) ? new WP_Error( 'nexr_agenda_auth', 'Niet verbonden.' ) : self::token_request( [ 'grant_type' => 'refresh_token', 'refresh_token' => $t['refresh'] ] );
	}

	public static function keep_alive(): void {
		$t = (array) get_option( self::OPT_TOKENS, [] );
		if ( self::is_connected() && (int) ( $t['refreshed'] ?? 0 ) < time() - 7 * DAY_IN_SECONDS ) {
			self::refresh();
		}
	}

	private static function request( string $method, string $url, ?array $body = null ) {
		if ( ! self::is_connected() ) {
			return new WP_Error( 'nexr_agenda_auth', 'Niet verbonden.' );
		}
		$t = (array) get_option( self::OPT_TOKENS, [] );
		if ( (int) ( $t['expires'] ?? 0 ) < time() + 120 ) {
			$ok = self::refresh();
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			$t = (array) get_option( self::OPT_TOKENS, [] );
		}
		$args = [ 'method' => $method, 'timeout' => 15, 'headers' => [ 'Authorization' => 'Bearer ' . $t['access'], 'Content-Type' => 'application/json', 'Prefer' => 'outlook.timezone="UTC"' ] ];
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$r = wp_remote_request( $url, $args );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$d    = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( $code >= 300 || ! is_array( $d ) ) {
			return new WP_Error( 'nexr_agenda_http', 'Microsoft antwoordde met code ' . $code . '.' );
		}
		return $d;
	}

	/* Beheer ---------------------------------------------------------------- */

	private static function admin_url( array $args = [] ): string {
		return add_query_arg( [ 'page' => self::PAGE ] + $args, admin_url( 'edit.php?post_type=nexr_submission' ) );
	}

	private static function back( string $msg, string $kind = 'success' ): void {
		wp_safe_redirect( self::admin_url( [ 'nx_msg' => rawurlencode( $msg ), 'nx_kind' => $kind ] ) );
		exit;
	}

	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'nexr_agenda_' . $action ) ) {
			wp_die( 'Geen toegang.' );
		}
	}

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=nexr_submission', 'Boekingsagenda', 'Boekingsagenda', 'manage_options', self::PAGE, [ __CLASS__, 'render_admin' ] );
	}

	public static function render_admin(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$c    = self::config();
		$cl   = self::client();
		$t    = (array) get_option( self::OPT_TOKENS, [] );
		$url  = static fn( $a ) => esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nexr_agenda_' . $a ), 'nexr_agenda_' . $a ) );
		$msg  = isset( $_GET['nx_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['nx_msg'] ) ) : '';
		$kind = 'error' === ( $_GET['nx_kind'] ?? '' ) ? 'error' : 'success';
		echo '<div class="wrap"><h1>Boekingsagenda</h1>';
		if ( $msg ) {
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $kind ), esc_html( $msg ) );
		}
		echo '<p>Bezoekers kiezen op de pagina Plan een kennismaking een vrije tijd uit de gekoppelde Outlook-agenda. De website leest alleen welke tijden bezet zijn, geen titels of deelnemers.</p><h2>1. Status</h2><p>';
		if ( self::is_connected() ) {
			echo '<strong style="color:#008a20">Verbonden</strong> met de agenda van ' . esc_html( $t['name'] ?? '' ) . '.';
		} else {
			echo '<strong>' . ( empty( $t['error'] ) ? 'Nog niet verbonden.' : 'De verbinding is verlopen. Verbind opnieuw.' ) . '</strong> Bezoekers zien nu de Microsoft-link of het formulier.';
		}
		echo '</p><h2>2. App-registratie in Microsoft</h2><p>Maak in Microsoft Entra een app-registratie voor alleen jullie organisatie, met deze redirect-URI (type Web):<br><code style="user-select:all">' . esc_html( self::redirect_uri() ) . '</code></p><p>Gedelegeerde machtigingen van Microsoft Graph: <code>Calendars.ReadWrite</code>, <code>User.Read</code> en <code>offline_access</code>.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nexr_agenda_save">';
		wp_nonce_field( 'nexr_agenda_save' );
		echo '<table class="form-table" role="presentation">';
		$row = static function ( $id, $label, $input ) { printf( '<tr><th scope="row"><label for="%s">%s</label></th><td>%s</td></tr>', esc_attr( $id ), esc_html( $label ), $input ); }; // phpcs:ignore -- invoer is hieronder ge-escaped.
		$row( 'ag_tenant', 'Tenant-ID (map-id)', '<input class="regular-text" id="ag_tenant" name="tenant" value="' . esc_attr( $cl['tenant'] ) . '" autocomplete="off">' );
		$row( 'ag_id', 'Client-ID (toepassings-id)', '<input class="regular-text" id="ag_id" name="client_id" value="' . esc_attr( $cl['id'] ) . '" autocomplete="off">' );
		$row( 'ag_secret', 'Clientgeheim', '<input class="regular-text" type="password" id="ag_secret" name="client_secret" autocomplete="new-password" placeholder="' . ( $cl['secret'] ? 'Opgeslagen (leeg laten om te behouden)' : '' ) . '">' );
		$row( 'ag_person', 'Voornaam op de pagina', '<input id="ag_person" name="person" value="' . esc_attr( $c['person'] ) . '">' );
		$days = '';
		foreach ( [ 1 => 'ma', 'di', 'wo', 'do', 'vr', 'za', 'zo' ] as $n => $l ) {
			$days .= '<label style="margin-right:1em"><input type="checkbox" name="days[]" value="' . $n . '"' . checked( in_array( $n, array_map( 'intval', $c['days'] ), true ), true, false ) . '> ' . $l . '</label>';
		}
		$row( 'ag_start', 'Dagen', $days );
		$row( 'ag_start', 'Van en tot', '<input type="time" id="ag_start" name="start" value="' . esc_attr( $c['start'] ) . '"> <input type="time" name="end" aria-label="Tot" value="' . esc_attr( $c['end'] ) . '">' );
		$row( 'ag_min', 'Duur (minuten)', '<input type="number" min="10" max="240" class="small-text" id="ag_min" name="minutes" value="' . (int) $c['minutes'] . '">' );
		$row( 'ag_lead', 'Minimaal vooraf boeken (uren)', '<input type="number" min="0" max="336" class="small-text" id="ag_lead" name="lead" value="' . (int) $c['lead'] . '">' );
		$row( 'ag_hor', 'Hoe ver vooruit (dagen)', '<input type="number" min="7" max="180" class="small-text" id="ag_hor" name="horizon" value="' . (int) $c['horizon'] . '">' );
		$row( 'ag_teams', 'Teams', '<label><input type="checkbox" id="ag_teams" name="teams" value="1"' . checked( ! empty( $c['teams'] ), true, false ) . '> Zet een Teams-link in de uitnodiging</label>' );
		echo '</table>';
		submit_button( 'Opslaan' );
		echo '</form><h2>3. Verbinden</h2><p>Log hierna in met het Microsoft-account <strong>van de persoon van wie de agenda is</strong>. De website krijgt alleen toegang tot die agenda.</p><p><a class="button button-primary" href="' . $url( 'connect' ) . '">' . ( self::is_connected() ? 'Opnieuw verbinden' : 'Verbinden met Outlook' ) . '</a> '; // phpcs:ignore
		if ( self::is_connected() ) {
			echo '<a class="button" href="' . $url( 'test' ) . '">Verbinding testen</a> <a class="button" href="' . $url( 'disconnect' ) . '">Verbinding verbreken</a>'; // phpcs:ignore
		}
		echo '</p></div>';
	}

	public static function handle_save(): void {
		self::guard( 'save' );
		$p  = wp_unslash( $_POST );
		$cl = (array) get_option( self::OPT_CLIENT, [] );
		$cl['tenant'] = preg_replace( '/[^A-Za-z0-9.\-]/', '', (string) ( $p['tenant'] ?? '' ) );
		$cl['id']     = preg_replace( '/[^A-Za-z0-9\-]/', '', (string) ( $p['client_id'] ?? '' ) );
		if ( '' !== trim( (string) ( $p['client_secret'] ?? '' ) ) ) {
			$cl['secret'] = trim( (string) $p['client_secret'] );
		}
		update_option( self::OPT_CLIENT, $cl, false );
		$time = static fn( $v, $d ) => preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v ) ? (string) $v : $d;
		update_option( self::OPT_CONFIG, [
			'days'    => array_values( array_intersect( range( 1, 7 ), array_map( 'intval', (array) ( $p['days'] ?? [] ) ) ) ),
			'start'   => $time( $p['start'] ?? '', '08:00' ),
			'end'     => $time( $p['end'] ?? '', '17:00' ),
			'minutes' => max( 10, min( 240, (int) ( $p['minutes'] ?? 30 ) ) ),
			'lead'    => max( 0, min( 336, (int) ( $p['lead'] ?? 4 ) ) ),
			'horizon' => max( 7, min( 180, (int) ( $p['horizon'] ?? 60 ) ) ),
			'teams'   => empty( $p['teams'] ) ? 0 : 1,
			'person'  => sanitize_text_field( $p['person'] ?? '' ) ?: 'Henk',
		], false );
		self::back( 'Instellingen opgeslagen.' );
	}

	public static function handle_connect(): void {
		self::guard( 'connect' );
		$c = self::client();
		if ( ! $c['tenant'] || ! $c['id'] || ! $c['secret'] ) {
			self::back( 'Vul eerst het tenant-ID, het client-ID en het clientgeheim in en sla op.', 'error' );
		}
		$state = wp_generate_password( 40, false, false );
		set_transient( 'nexr_agenda_state_' . $state, 1, 15 * MINUTE_IN_SECONDS );
		setcookie( self::COOKIE, $state, [ 'expires' => time() + 900, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ] );
		wp_redirect( self::LOGIN . rawurlencode( $c['tenant'] ) . '/oauth2/v2.0/authorize?' . http_build_query( [
			'client_id' => $c['id'], 'response_type' => 'code', 'redirect_uri' => self::redirect_uri(), 'response_mode' => 'query', 'scope' => self::SCOPE, 'state' => $state, 'prompt' => 'select_account',
		], '', '&', PHP_QUERY_RFC3986 ) ); // Extern adres van Microsoft.
		exit;
	}

	/** Terug van Microsoft. De state is eenmalig, door een beheerder aangemaakt en hoort bij deze browser (cookie). */
	public static function callback( WP_REST_Request $q ): void {
		$state = preg_replace( '/[^A-Za-z0-9]/', '', (string) $q['state'] );
		$ok    = $state && get_transient( 'nexr_agenda_state_' . $state ) && hash_equals( $state, (string) ( $_COOKIE[ self::COOKIE ] ?? '' ) );
		delete_transient( 'nexr_agenda_state_' . $state );
		if ( ! $ok ) {
			self::back( 'De verbinding kon niet worden gecontroleerd. Probeer het opnieuw.', 'error' );
		}
		if ( empty( $q['code'] ) ) {
			self::back( 'Microsoft gaf geen toestemming. Mogelijk moet een beheerder van Microsoft 365 de app eerst goedkeuren.', 'error' );
		}
		$r = self::token_request( [ 'grant_type' => 'authorization_code', 'code' => (string) $q['code'], 'redirect_uri' => self::redirect_uri() ] );
		if ( is_wp_error( $r ) ) {
			self::back( 'Verbinden mislukt: ' . $r->get_error_message(), 'error' );
		}
		$me = self::request( 'GET', self::GRAPH . '/me?$select=displayName' );
		$t  = (array) get_option( self::OPT_TOKENS, [] );
		$t['name'] = is_wp_error( $me ) ? '' : sanitize_text_field( $me['displayName'] ?? '' );
		update_option( self::OPT_TOKENS, $t, false );
		self::back( 'Verbonden met de agenda van ' . ( $t['name'] ?: 'het gekozen account' ) . '.' );
	}

	public static function handle_test(): void {
		self::guard( 'test' );
		$b = self::busy( time(), time() + 14 * DAY_IN_SECONDS );
		is_wp_error( $b ) ? self::back( 'De verbinding werkt niet: ' . $b->get_error_message(), 'error' ) : self::back( 'De verbinding werkt.' );
	}

	public static function handle_disconnect(): void {
		self::guard( 'disconnect' );
		delete_option( self::OPT_TOKENS );
		self::back( 'De verbinding is verbroken.' );
	}
}
