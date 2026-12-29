<?php
defined( 'ABSPATH' ) || exit;

/**
 * Veilige login, bovenop de ingebouwde WordPress-authenticatie (geen eigen wachtwoordopslag).
 *
 * - Brute-force-rem: na 5 mislukte pogingen per gebruikersnaam of per (gehasht) IP-adres 15 minuten geblokkeerd.
 *   IP-adressen worden niet opgeslagen: alleen een gezouten hash, als tijdelijke teller.
 * - Algemene foutmelding, zodat niet te achterhalen is welke accounts bestaan.
 * - Wachtwoordregels voor klanten en beheerders: minimaal 12 tekens, niet gelijk aan naam of e-mailadres.
 * - Ingetrokken klantaccounts kunnen niet inloggen.
 * - Klanten zijn na het instellen van een nieuw wachtwoord via de e-maillink meteen ingelogd.
 * - Kortere sessies voor klanten (8 uur, of 14 dagen met "Ingelogd blijven").
 * - Beveiligingsheaders en een loginpagina in NexR-stijl.
 * - Registratie staat uit: klanten worden uitgenodigd door NexR.
 *
 * Gebruikt de live-site al een beveiligingsplugin (bijv. Wordfence, Solid Security, Limit Login Attempts Reloaded),
 * dan neemt die de brute-force-rem over: de eigen teller schakelt zich dan uit.
 */
class Nexr_Login_Security {

	const MAX_TRIES  = 5;
	const LOCK_TIME  = 15 * MINUTE_IN_SECONDS;
	const MIN_LENGTH = 12;

	public static function init(): void {
		add_filter( 'authenticate', [ __CLASS__, 'check_lock' ], 30, 3 );
		add_action( 'wp_login_failed', [ __CLASS__, 'failed' ] );
		add_action( 'wp_login', [ __CLASS__, 'succeeded' ], 10, 2 );
		add_filter( 'login_errors', [ __CLASS__, 'generic_error' ] );
		add_action( 'validate_password_reset', [ __CLASS__, 'validate_reset' ], 10, 2 );
		add_action( 'after_password_reset', [ __CLASS__, 'login_after_reset' ], 99 ); // Als laatste: stuurt door naar het portaal.
		add_action( 'user_profile_update_errors', [ __CLASS__, 'validate_profile' ], 10, 3 );
		add_filter( 'auth_cookie_expiration', [ __CLASS__, 'cookie_expiration' ], 10, 3 );
		add_action( 'send_headers', [ __CLASS__, 'headers' ] );
		add_action( 'login_init', [ __CLASS__, 'headers' ] );
		add_action( 'admin_init', [ __CLASS__, 'admin_headers' ] );
		add_action( 'login_head', [ __CLASS__, 'login_style' ], 99 ); // Na de standaardstijl van WordPress.
		add_filter( 'login_headerurl', static fn() => home_url( '/' ) );
		add_filter( 'login_headertext', static fn() => 'NexR' );
		add_filter( 'login_message', [ __CLASS__, 'login_message' ] );
		add_filter( 'pre_option_users_can_register', static fn() => '0' );
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'lostpassword_redirect', static fn() => add_query_arg( 'checkemail', 'confirm', wp_login_url() ) );
	}

	/** Neemt een bestaande beveiligingsplugin de brute-force-bescherming al over? */
	private static function external_protection(): bool {
		return defined( 'WORDFENCE_VERSION' ) || class_exists( 'ITSEC_Core' ) || defined( 'LLA_PLUGIN_URL' ) || function_exists( 'limit_login_setup' );
	}

	private static function keys( string $username ): array {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return [
			'nexr_lf_u_' . substr( hash_hmac( 'sha256', strtolower( trim( $username ) ), wp_salt( 'auth' ) ), 0, 32 ),
			'nexr_lf_i_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 32 ),
		];
	}

	public static function check_lock( $user, $username, $password ) {
		if ( '' === (string) $username ) {
			return $user;
		}
		if ( ! self::external_protection() ) {
			foreach ( self::keys( (string) $username ) as $k ) {
				if ( (int) get_transient( $k ) >= self::MAX_TRIES ) {
					return new WP_Error( 'nexr_locked', 'Te veel mislukte pogingen. Wacht 15 minuten en probeer het dan opnieuw, of gebruik "Wachtwoord vergeten?".' );
				}
			}
		}
		if ( $user instanceof WP_User && class_exists( 'Nexr_Admin_Portal' ) && Nexr_Admin_Portal::is_blocked( $user->ID ) ) {
			return new WP_Error( 'nexr_blocked', 'Dit account heeft geen toegang (meer). Neem contact op met NexR als dit niet klopt.' );
		}
		return $user;
	}

	public static function failed( string $username ): void {
		if ( self::external_protection() ) {
			return;
		}
		foreach ( self::keys( $username ) as $k ) {
			set_transient( $k, (int) get_transient( $k ) + 1, self::LOCK_TIME );
		}
	}

	public static function succeeded( string $login, WP_User $user ): void {
		[ $u ] = self::keys( $login );
		delete_transient( $u );
	}

	public static function generic_error( string $error ): string {
		if ( str_contains( $error, 'Te veel mislukte pogingen' ) || str_contains( $error, 'geen toegang' ) ) {
			return $error;
		}
		global $errors;
		$codes = $errors instanceof WP_Error ? $errors->get_error_codes() : [];
		if ( array_intersect( $codes, [ 'invalid_username', 'invalid_email', 'incorrect_password', 'invalidcombo' ] ) ) {
			return '<strong>Inloggen lukt niet.</strong> De combinatie van gebruikersnaam (of e-mailadres) en wachtwoord klopt niet.';
		}
		return $error;
	}

	/** Gemeenschappelijke wachtwoordregels. */
	public static function password_problem( string $pass, ?WP_User $user ): string {
		if ( mb_strlen( $pass ) < self::MIN_LENGTH ) {
			return 'Kies een wachtwoord van minimaal ' . self::MIN_LENGTH . ' tekens. Een zin van een paar woorden werkt goed.';
		}
		if ( $user ) {
			$low = strtolower( $pass );
			foreach ( [ $user->user_login, $user->user_email, strtok( (string) $user->user_email, '@' ), $user->first_name ] as $bad ) {
				if ( $bad && mb_strlen( (string) $bad ) >= 4 && str_contains( $low, strtolower( (string) $bad ) ) ) {
					return 'Je wachtwoord mag je naam, gebruikersnaam of e-mailadres niet bevatten.';
				}
			}
		}
		return '';
	}

	public static function validate_reset( WP_Error $errors, $user ): void {
		$pass = isset( $_POST['pass1'] ) ? (string) wp_unslash( $_POST['pass1'] ) : ''; // phpcs:ignore
		if ( '' !== $pass && $user instanceof WP_User ) {
			$problem = self::password_problem( $pass, $user );
			if ( $problem ) {
				$errors->add( 'nexr_weak_password', $problem );
			}
		}
	}

	/**
	 * Klant heeft via de link uit de e-mail een wachtwoord ingesteld: meteen inloggen en naar het portaal.
	 * Alleen op het resetformulier zelf (WordPress heeft de link dan gecontroleerd). Beheerders loggen zelf in,
	 * en een ingetrokken account blijft buiten.
	 */
	public static function login_after_reset( $user ): void {
		if ( ! did_action( 'validate_password_reset' ) || headers_sent() || ! $user instanceof WP_User ) {
			return;
		}
		if ( ! Nexr_Portal::is_client( $user ) || user_can( $user, 'edit_posts' ) || Nexr_Admin_Portal::is_blocked( $user->ID ) ) {
			return;
		}
		WP_Session_Tokens::get_instance( $user->ID )->destroy_all(); // Oude sessies op andere apparaten beëindigen.
		$user = get_userdata( $user->ID ); // Met de nieuwe wachtwoordhash.
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, false );
		do_action( 'wp_login', $user->user_login, $user );
		nocache_headers();
		wp_safe_redirect( Nexr_Portal::url( [ 'nx_p' => 'login.pw_set' ] ) );
		exit;
	}

	public static function validate_profile( WP_Error $errors, bool $update, $user ): void {
		if ( ! empty( $user->user_pass ) ) {
			$existing = $update ? get_userdata( (int) $user->ID ) : null;
			$problem  = self::password_problem( (string) $user->user_pass, $existing ?: null );
			if ( $problem ) {
				$errors->add( 'nexr_weak_password', $problem );
			}
		}
	}

	public static function cookie_expiration( int $length, int $user_id, bool $remember ): int {
		$u = get_userdata( $user_id );
		if ( $u && in_array( Nexr_Portal::ROLE, (array) $u->roles, true ) ) {
			return $remember ? 14 * DAY_IN_SECONDS : 8 * HOUR_IN_SECONDS;
		}
		return $length;
	}

	public static function headers(): void {
		if ( headers_sent() ) {
			return;
		}
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(), interest-cohort=()' );
		if ( is_ssl() ) {
			header( 'Strict-Transport-Security: max-age=31536000' );
		}
	}

	public static function admin_headers(): void {
		if ( ! wp_doing_ajax() ) {
			self::headers();
		}
	}

	public static function login_message( string $message ): string {
		$action = sanitize_key( $_REQUEST['action'] ?? 'login' ); // phpcs:ignore
		if ( 'lostpassword' === $action ) {
			return '<p class="message">Vul je gebruikersnaam of e-mailadres in. Je krijgt een e-mail met een link om een nieuw wachtwoord in te stellen. Hoort het adres niet bij een account, dan krijg je geen e-mail.</p>';
		}
		if ( in_array( $action, [ 'rp', 'resetpass' ], true ) ) {
			return '<p class="message">Kies een nieuw wachtwoord van minimaal ' . self::MIN_LENGTH . ' tekens.</p>';
		}
		return $message;
	}

	public static function login_style(): void {
		$logo = function_exists( 'nexr_logo_svg' ) ? 'data:image/svg+xml;base64,' . base64_encode( preg_replace( '/class="[^"]*"/', '', nexr_logo_svg( '' ) ) ) : '';
		?>
		<style>
		body.login{background:#F0F0F0;font-family:"Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#111}
		.login h1 a,.login h1.wp-login-logo a{<?php echo $logo ? 'background-image:url(' . esc_attr( $logo ) . ');' : ''; ?>background-size:contain;background-position:center;width:180px;height:56px;margin-bottom:16px}
		.login form{border:0;border-radius:16px;box-shadow:0 12px 32px -12px rgba(0,0,0,.18);padding:28px}
		.login label{font-weight:600}
		.login form .input,.login input[type=text],.login input[type=password]{border:1.5px solid #8a8a8a;border-radius:10px;padding:6px 12px;font-size:18px}
		.login form .input:focus,.login input:focus{border-color:#111;box-shadow:0 0 0 3px #E00D7C;outline:0}
		.wp-core-ui .button-primary{background:#E00D7C;border-color:#E00D7C;border-radius:999px;padding:0 20px;font-weight:700;min-height:40px}
		.wp-core-ui .button-primary:hover,.wp-core-ui .button-primary:focus{background:#B80A66;border-color:#B80A66;box-shadow:0 0 0 2px #fff,0 0 0 4px #E00D7C}
		.login .message,.login .notice,.login .success{border-left-color:#E00D7C;border-radius:10px}
		.login #nav a,.login #backtoblog a{color:#111;text-decoration:underline;text-decoration-color:#E00D7C;text-underline-offset:3px}
		.login #nav a:focus,.login #backtoblog a:focus{box-shadow:0 0 0 2px #E00D7C}
		.login .language-switcher{display:none}
		</style>
		<?php
	}
}
