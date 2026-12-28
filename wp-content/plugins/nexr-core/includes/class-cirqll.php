<?php
defined( 'ABSPATH' ) || exit;

/**
 * Koppeling met Cirqll (CRM) via de officiële Cirqll API (OAuth2).
 * Documentatie: https://docs.api.cirqll.nl/ (OAuth2, Customer, Contact, Note, Rate Limiting).
 *
 * - Client-ID en -geheim maakt NexR aan in Cirqll: Instellingen › Marketplace.
 *   Ze staan in de WordPress-database (of als constante in wp-config.php), nooit in de code of repository.
 * - Bij een nieuwe aanvraag zoekt de site de relatie op e-mailadres op. Bestaat die niet, dan maakt de site
 *   een nieuwe relatie aan (en bij een organisatie ook een contactpersoon). Daarna komt de aanvraag als notitie bij de relatie.
 * - Verzending gebeurt op de achtergrond (WP-Cron), zodat het formulier niet trager wordt.
 */
class Nexr_Cirqll {

	const API       = 'https://api.cirqll.nl/api';
	const AUTHORIZE = 'https://api.cirqll.nl/oauth/authorize';
	const TOKEN     = 'https://api.cirqll.nl/oauth/token';
	const SCOPE     = 'customer.read.all customer.create.all contact.create.all note.create.all';

	const OPT_CLIENT = 'nexr_cirqll_client';
	const OPT_TOKENS = 'nexr_cirqll_tokens';
	const OPT_CONFIG = 'nexr_cirqll_config';
	const OPT_LOG    = 'nexr_cirqll_log';
	const PAGE       = 'nexr-cirqll';

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 30 );
		add_action( 'admin_post_nexr_cirqll_save', [ __CLASS__, 'handle_save' ] );
		add_action( 'admin_post_nexr_cirqll_connect', [ __CLASS__, 'handle_connect' ] );
		add_action( 'admin_post_nexr_cirqll_callback', [ __CLASS__, 'handle_callback' ] );
		add_action( 'admin_post_nexr_cirqll_disconnect', [ __CLASS__, 'handle_disconnect' ] );
		add_action( 'admin_post_nexr_cirqll_test', [ __CLASS__, 'handle_test' ] );
		add_action( 'admin_post_nexr_cirqll_retry', [ __CLASS__, 'handle_retry' ] );

		add_action( 'nexr/submission_created', [ __CLASS__, 'queue' ], 20, 3 );
		add_action( 'nexr_cirqll_push', [ __CLASS__, 'push' ], 10, 2 );
		add_action( 'nexr_cirqll_daily', [ __CLASS__, 'keep_alive' ] );
		if ( ! wp_next_scheduled( 'nexr_cirqll_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nexr_cirqll_daily' );
		}
	}

	/* Instellingen ---------------------------------------------------------- */

	public static function config(): array {
		$c = get_option( self::OPT_CONFIG, [] );
		return [
			'enabled' => ! empty( $c['enabled'] ),
			'types'   => isset( $c['types'] ) && is_array( $c['types'] ) ? $c['types'] : [ 'contact', 'booklet', 'partner', 'assessment' ],
		];
	}

	private static function client(): array {
		$c = get_option( self::OPT_CLIENT, [] );
		return [
			'id'     => defined( 'NEXR_CIRQLL_CLIENT_ID' ) ? (string) NEXR_CIRQLL_CLIENT_ID : (string) ( $c['id'] ?? '' ),
			'secret' => defined( 'NEXR_CIRQLL_CLIENT_SECRET' ) ? (string) NEXR_CIRQLL_CLIENT_SECRET : (string) ( $c['secret'] ?? '' ),
		];
	}

	public static function redirect_uri(): string {
		return admin_url( 'admin-post.php?action=nexr_cirqll_callback' );
	}

	public static function is_connected(): bool {
		$t = get_option( self::OPT_TOKENS, [] );
		return ! empty( $t['refresh'] );
	}

	/* Beheerpagina ---------------------------------------------------------- */

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=nexr_submission', 'Koppeling met Cirqll', 'Cirqll', 'manage_options', self::PAGE, [ __CLASS__, 'render' ] );
	}

	private static function back( string $msg, string $kind = 'success' ): void {
		wp_safe_redirect( add_query_arg( [ 'page' => self::PAGE, 'nx_msg' => rawurlencode( $msg ), 'nx_kind' => $kind ], admin_url( 'edit.php?post_type=nexr_submission' ) ) );
		exit;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$client = self::client();
		$cfg    = self::config();
		$tokens = get_option( self::OPT_TOKENS, [] );
		$types  = Nexr_Forms::definitions();
		$msg    = isset( $_GET['nx_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['nx_msg'] ) ) : '';
		$kind   = ( isset( $_GET['nx_kind'] ) && 'error' === $_GET['nx_kind'] ) ? 'error' : 'success';
		$post   = admin_url( 'admin-post.php' );
		?>
		<div class="wrap">
			<h1>Koppeling met Cirqll</h1>
			<?php if ( $msg ) : ?><div class="notice notice-<?php echo esc_attr( $kind ); ?>"><p><?php echo esc_html( $msg ); ?></p></div><?php endif; ?>
			<p>Nieuwe aanvragen van de website komen automatisch als relatie met een notitie in Cirqll. Bestaat de relatie al (zelfde e-mailadres), dan komt er alleen een notitie bij.</p>

			<h2>1. Status</h2>
			<p>
				<?php if ( self::is_connected() ) : ?>
					<strong style="color:#008a20">Verbonden met Cirqll</strong>
					<?php if ( ! empty( $tokens['name'] ) ) : ?> als <?php echo esc_html( $tokens['name'] ); ?><?php endif; ?>
					<?php if ( ! empty( $tokens['since'] ) ) : ?> sinds <?php echo esc_html( wp_date( 'j F Y', (int) $tokens['since'] ) ); ?><?php endif; ?>.
				<?php else : ?>
					<strong>Nog niet verbonden.</strong>
				<?php endif; ?>
				Automatisch versturen staat <strong><?php echo $cfg['enabled'] ? 'aan' : 'uit'; ?></strong>.
			</p>

			<h2>2. Client aanmaken in Cirqll</h2>
			<ol>
				<li>Ga in Cirqll naar <a href="https://app.cirqll.nl/settings/marketplace" target="_blank" rel="noopener">Instellingen › Marketplace</a> en maak een nieuwe OAuth2-client.</li>
				<li>Vul als <em>redirect URL</em> dit adres in:<br><code style="user-select:all"><?php echo esc_html( self::redirect_uri() ); ?></code></li>
				<li>Plak hieronder het client-ID en het geheim, en sla op. Het geheim wordt daarna niet meer getoond.</li>
			</ol>

			<form method="post" action="<?php echo esc_url( $post ); ?>">
				<input type="hidden" name="action" value="nexr_cirqll_save">
				<?php wp_nonce_field( 'nexr_cirqll_save' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="nx_cid">Client-ID</label></th><td>
						<?php if ( defined( 'NEXR_CIRQLL_CLIENT_ID' ) ) : ?>Ingesteld in wp-config.php<?php else : ?>
						<input type="text" id="nx_cid" name="client_id" class="regular-text" value="<?php echo esc_attr( $client['id'] ); ?>" autocomplete="off"><?php endif; ?>
					</td></tr>
					<tr><th scope="row"><label for="nx_csec">Client-geheim</label></th><td>
						<?php if ( defined( 'NEXR_CIRQLL_CLIENT_SECRET' ) ) : ?>Ingesteld in wp-config.php<?php else : ?>
						<input type="password" id="nx_csec" name="client_secret" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo $client['secret'] ? 'Opgeslagen (leeg laten om te behouden)' : ''; ?>"><?php endif; ?>
					</td></tr>
					<tr><th scope="row">Automatisch versturen</th><td>
						<label><input type="checkbox" name="enabled" value="1" <?php checked( $cfg['enabled'] ); ?>> Nieuwe aanvragen naar Cirqll sturen</label>
					</td></tr>
					<tr><th scope="row">Welke aanvragen</th><td>
						<?php foreach ( $types as $key => $def ) : ?>
							<label style="display:block"><input type="checkbox" name="types[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $cfg['types'], true ) ); ?>> <?php echo esc_html( $def['label'] ?? $key ); ?></label>
						<?php endforeach; ?>
						<p class="description">Nieuwsbriefinschrijvingen staan standaard uit; die horen eerder in Mailchimp.</p>
					</td></tr>
				</table>
				<?php submit_button( 'Opslaan' ); ?>
			</form>

			<h2>3. Verbinden</h2>
			<p>Je logt in bij Cirqll en geeft de website toestemming om relaties, contactpersonen en notities aan te maken.</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'action', 'nexr_cirqll_connect', $post ), 'nexr_cirqll_connect' ) ); ?>"><?php echo self::is_connected() ? 'Opnieuw verbinden' : 'Verbinden met Cirqll'; ?></a>
				<?php if ( self::is_connected() ) : ?>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'action', 'nexr_cirqll_test', $post ), 'nexr_cirqll_test' ) ); ?>">Verbinding testen</a>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'action', 'nexr_cirqll_disconnect', $post ), 'nexr_cirqll_disconnect' ) ); ?>">Verbinding verbreken</a>
				<?php endif; ?>
			</p>

			<h2>4. Laatste verzendingen</h2>
			<?php $log = get_option( self::OPT_LOG, [] ); ?>
			<?php if ( ! $log ) : ?>
				<p>Nog niets verstuurd.</p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:900px"><thead><tr><th>Tijd</th><th>Aanvraag</th><th>Resultaat</th></tr></thead><tbody>
				<?php foreach ( $log as $row ) : ?>
					<tr>
						<td><?php echo esc_html( wp_date( 'j-n-Y H:i', (int) $row['time'] ) ); ?></td>
						<td><a href="<?php echo esc_url( admin_url( 'post.php?post=' . (int) $row['id'] . '&action=edit' ) ); ?>">#<?php echo (int) $row['id']; ?></a> <?php echo esc_html( $row['type'] ); ?></td>
						<td><?php echo esc_html( $row['result'] ); ?>
							<?php if ( str_starts_with( (string) $row['result'], 'Mislukt' ) && get_post( (int) $row['id'] ) ) : ?>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nexr_cirqll_retry&id=' . (int) $row['id'] ), 'nexr_cirqll_retry_' . (int) $row['id'] ) ); ?>">Opnieuw versturen</a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'nexr_cirqll_save' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$client = get_option( self::OPT_CLIENT, [] );
		if ( isset( $_POST['client_id'] ) ) {
			$client['id'] = sanitize_text_field( wp_unslash( $_POST['client_id'] ) );
		}
		$secret = isset( $_POST['client_secret'] ) ? trim( (string) wp_unslash( $_POST['client_secret'] ) ) : '';
		if ( '' !== $secret ) {
			$client['secret'] = $secret;
		}
		update_option( self::OPT_CLIENT, $client, false );

		$known = array_keys( Nexr_Forms::definitions() );
		$types = array_values( array_intersect( $known, array_map( 'sanitize_key', (array) ( $_POST['types'] ?? [] ) ) ) );
		update_option( self::OPT_CONFIG, [ 'enabled' => ! empty( $_POST['enabled'] ), 'types' => $types ], false );
		self::back( 'Instellingen opgeslagen.' );
	}

	public static function handle_connect(): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'nexr_cirqll_connect' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$client = self::client();
		if ( ! $client['id'] || ! $client['secret'] ) {
			self::back( 'Vul eerst het client-ID en het geheim in en sla op.', 'error' );
		}
		$state = wp_generate_password( 32, false, false );
		set_transient( 'nexr_cirqll_state_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS );
		$url = add_query_arg( [
			'client_id'     => rawurlencode( $client['id'] ),
			'redirect_uri'  => rawurlencode( self::redirect_uri() ),
			'scope'         => rawurlencode( self::SCOPE ),
			'response_type' => 'code',
			'state'         => $state,
		], self::AUTHORIZE );
		wp_redirect( $url ); // Extern adres van Cirqll.
		exit;
	}

	public static function handle_callback(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$key      = 'nexr_cirqll_state_' . get_current_user_id();
		$expected = (string) get_transient( $key );
		delete_transient( $key );
		$state = isset( $_GET['state'] ) ? (string) wp_unslash( $_GET['state'] ) : '';
		if ( ! $expected || ! hash_equals( $expected, $state ) ) {
			self::back( 'De verbinding kon niet worden gecontroleerd. Probeer het opnieuw.', 'error' );
		}
		if ( empty( $_GET['code'] ) ) {
			self::back( 'Cirqll gaf geen toestemming. Probeer het opnieuw.', 'error' );
		}
		$client = self::client();
		$res    = self::token_request( [
			'grant_type'    => 'authorization_code',
			'code'          => (string) wp_unslash( $_GET['code'] ),
			'client_id'     => $client['id'],
			'client_secret' => $client['secret'],
			'redirect_uri'  => self::redirect_uri(),
		] );
		if ( is_wp_error( $res ) ) {
			self::back( 'Verbinden mislukt: ' . $res->get_error_message(), 'error' );
		}
		$me = self::request( 'GET', '/auth/me' );
		if ( ! is_wp_error( $me ) ) {
			$tokens         = get_option( self::OPT_TOKENS, [] );
			$tokens['name'] = (string) ( $me['data']['name'] ?? ( $me['name'] ?? '' ) );
			update_option( self::OPT_TOKENS, $tokens, false );
		}
		self::back( 'Verbonden met Cirqll.' );
	}

	public static function handle_disconnect(): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'nexr_cirqll_disconnect' ) ) {
			wp_die( 'Geen toegang.' );
		}
		delete_option( self::OPT_TOKENS );
		self::back( 'De verbinding met Cirqll is verbroken.' );
	}

	public static function handle_test(): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'nexr_cirqll_test' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$me = self::request( 'GET', '/auth/me' );
		if ( is_wp_error( $me ) ) {
			self::back( 'De verbinding werkt niet: ' . $me->get_error_message(), 'error' );
		}
		self::back( 'De verbinding met Cirqll werkt.' );
	}

	public static function handle_retry(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		if ( ! $id || ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'nexr_cirqll_retry_' . $id ) ) {
			wp_die( 'Geen toegang.' );
		}
		if ( ! self::is_connected() ) {
			self::back( 'Er is geen verbinding met Cirqll.', 'error' );
		}
		self::push( $id, 3 );
		self::back( 'Aanvraag #' . $id . ' is opnieuw verstuurd. Zie het resultaat hieronder.' );
	}

	/* Tokens ---------------------------------------------------------------- */

	private static function token_request( array $body ) {
		$r = wp_remote_post( self::TOKEN, [
			'timeout' => 15,
			'headers' => [ 'Accept' => 'application/json' ],
			'body'    => $body,
		] );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$code = wp_remote_retrieve_response_code( $r );
		$data = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( $code >= 300 || empty( $data['access_token'] ) ) {
			return new WP_Error( 'nexr_cirqll_token', 'Cirqll antwoordde met code ' . $code . '.' );
		}
		$old = get_option( self::OPT_TOKENS, [] );
		update_option( self::OPT_TOKENS, [
			'access'  => (string) $data['access_token'],
			'refresh' => (string) ( $data['refresh_token'] ?? ( $old['refresh'] ?? '' ) ),
			'expires' => time() + (int) ( $data['expires_in'] ?? 15 * DAY_IN_SECONDS ),
			'since'   => (int) ( $old['since'] ?? time() ),
			'name'    => (string) ( $old['name'] ?? '' ),
		], false );
		return true;
	}

	private static function refresh() {
		$t      = get_option( self::OPT_TOKENS, [] );
		$client = self::client();
		if ( empty( $t['refresh'] ) ) {
			return new WP_Error( 'nexr_cirqll_auth', 'Niet verbonden met Cirqll.' );
		}
		return self::token_request( [
			'grant_type'    => 'refresh_token',
			'client_id'     => $client['id'],
			'client_secret' => $client['secret'],
			'refresh_token' => $t['refresh'],
		] );
	}

	/** Dagelijks: ververs het token ruim voor het verloopt, zodat de verbinding niet vanzelf vervalt. */
	public static function keep_alive(): void {
		$t = get_option( self::OPT_TOKENS, [] );
		if ( ! empty( $t['refresh'] ) && (int) ( $t['expires'] ?? 0 ) < time() + 7 * DAY_IN_SECONDS ) {
			self::refresh();
		}
	}

	/* API ------------------------------------------------------------------- */

	private static function request( string $method, string $path, ?array $body = null, bool $retry = true ) {
		$t = get_option( self::OPT_TOKENS, [] );
		if ( empty( $t['access'] ) ) {
			return new WP_Error( 'nexr_cirqll_auth', 'Niet verbonden met Cirqll.' );
		}
		if ( (int) ( $t['expires'] ?? 0 ) < time() + HOUR_IN_SECONDS ) {
			$ok = self::refresh();
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			$t = get_option( self::OPT_TOKENS, [] );
		}
		$args = [
			'method'  => $method,
			'timeout' => 15,
			'headers' => [
				'Accept'        => 'application/json',
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $t['access'],
			],
		];
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$r = wp_remote_request( self::API . $path, $args );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		if ( 401 === $code && $retry ) {
			$ok = self::refresh();
			return is_wp_error( $ok ) ? $ok : self::request( $method, $path, $body, false );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( $code >= 300 ) {
			$err = new WP_Error( 'nexr_cirqll_http', 'Cirqll antwoordde met code ' . $code . ( ! empty( $data['message'] ) ? ': ' . $data['message'] : '' ) . '.' );
			$err->add_data( [ 'status' => $code ] );
			return $err;
		}
		return is_array( $data ) ? $data : [];
	}

	/* Aanvragen doorzetten -------------------------------------------------- */

	public static function queue( $id, $type, $fields ): void {
		$cfg = self::config();
		if ( ! $cfg['enabled'] || ! self::is_connected() || ! in_array( (string) $type, $cfg['types'], true ) ) {
			return;
		}
		// Lokaal (LocalWP) gaan er geen gegevens naar buiten, tenzij expliciet toegestaan.
		if ( nexr_is_local() && ! ( defined( 'NEXR_CIRQLL_ALLOW_LOCAL' ) && NEXR_CIRQLL_ALLOW_LOCAL ) ) {
			return;
		}
		wp_schedule_single_event( time(), 'nexr_cirqll_push', [ (int) $id, 1 ] );
	}

	public static function push( int $id, int $attempt = 1 ): void {
		$type   = (string) get_post_meta( $id, 'nexr_type', true );
		$fields = (array) get_post_meta( $id, 'nexr_fields', true );
		if ( empty( $fields['email'] ) && get_post_meta( $id, 'nexr_email', true ) ) {
			$fields['email'] = (string) get_post_meta( $id, 'nexr_email', true );
		}
		if ( empty( $fields['naam'] ) && empty( $fields['voornaam'] ) && get_post_meta( $id, 'nexr_name', true ) ) {
			$fields['naam'] = (string) get_post_meta( $id, 'nexr_name', true );
		}
		if ( ! $fields ) {
			self::log( $id, $type, 'Geen gegevens gevonden (al verwijderd?).' );
			return;
		}
		$result = self::send( $id, $type, $fields );
		if ( is_wp_error( $result ) ) {
			$status = (int) ( $result->get_error_data()['status'] ?? 0 );
			$again  = $attempt < 3 && ( 0 === $status || 429 === $status || $status >= 500 );
			if ( $again ) {
				wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS * $attempt, 'nexr_cirqll_push', [ $id, $attempt + 1 ] );
			}
			self::log( $id, $type, 'Mislukt: ' . $result->get_error_message() . ( $again ? ' Wordt later opnieuw geprobeerd.' : '' ) );
			return;
		}
		update_post_meta( $id, 'nexr_cirqll_customer', (int) $result['customer'] );
		self::log( $id, $type, $result['new'] ? 'Nieuwe relatie aangemaakt in Cirqll, met notitie.' : 'Notitie toegevoegd aan bestaande relatie.' );
	}

	/** @return array{customer:int,new:bool}|WP_Error */
	private static function send( int $id, string $type, array $f ) {
		$email = sanitize_email( (string) ( $f['email'] ?? '' ) );
		$name  = trim( (string) ( $f['naam'] ?? trim( ( $f['voornaam'] ?? '' ) . ' ' . ( $f['achternaam'] ?? '' ) ) ) );
		$org   = trim( (string) ( $f['organisatie'] ?? '' ) );
		$phone = trim( (string) ( $f['telefoon'] ?? '' ) );

		$customer = 0;
		$new      = false;
		if ( $email ) {
			$found = self::request( 'GET', '/customer?' . http_build_query( [ 'filter' => 'email:eq:"' . str_replace( '"', '', $email ) . '"', 'limit' => 1 ] ) );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			$customer = (int) ( $found['data'][0]['id'] ?? 0 );
		}
		if ( ! $customer ) {
			$body = array_filter( [
				'name'  => mb_substr( $org ?: ( $name ?: ( $email ?: 'Aanvraag via website' ) ), 0, 191 ),
				'email' => $email ?: null,
				'phone' => $phone ? mb_substr( $phone, 0, 191 ) : null,
			] );
			$created = self::request( 'POST', '/customer', $body );
			if ( is_wp_error( $created ) ) {
				return $created;
			}
			$customer = (int) ( $created['data']['id'] ?? ( $created['id'] ?? 0 ) );
			if ( ! $customer ) {
				return new WP_Error( 'nexr_cirqll_http', 'Cirqll gaf geen relatienummer terug.' );
			}
			$new = true;
			// Bij een organisatie: de persoon als contactpersoon toevoegen.
			if ( $org && $name ) {
				$parts = preg_split( '/\s+/', $name, 2 );
				self::request( 'POST', '/contact', array_filter( [
					'customer_id' => $customer,
					'first_name'  => mb_substr( $parts[0], 0, 191 ),
					'last_name'   => mb_substr( $parts[1] ?? '-', 0, 191 ),
					'email'       => $email ?: null,
					'phone'       => $phone ?: null,
				] ) );
			}
		}

		$note = self::request( 'POST', '/note', [
			'customer_id' => $customer,
			'description' => self::note_text( $id, $type, $f ),
			'date'        => wp_date( 'Y-m-d H:i:s', (int) get_post_time( 'U', true, $id ) ?: time() ),
		] );
		if ( is_wp_error( $note ) ) {
			return $note;
		}
		return [ 'customer' => $customer, 'new' => $new ];
	}

	private static function note_text( int $id, string $type, array $f ): string {
		$defs   = Nexr_Forms::definitions();
		$def    = $defs[ $type ] ?? [];
		$lines  = [ 'Aanvraag via de website: ' . ( $def['label'] ?? $type ) ];
		$skip   = [ 'email', 'toestemming', 'nieuwsbrief' ];
		foreach ( $f as $key => $value ) {
			if ( in_array( $key, $skip, true ) || '' === $value || null === $value || is_array( $value ) ) {
				continue;
			}
			if ( 'booklet' === $key && is_numeric( $value ) ) {
				$value = get_the_title( (int) $value );
			}
			$label   = (string) ( $def['fields'][ $key ]['label'] ?? ucfirst( (string) $key ) );
			$lines[] = $label . ': ' . wp_strip_all_tags( (string) $value );
		}
		$lines[] = 'In WordPress: ' . admin_url( 'post.php?post=' . $id . '&action=edit' );
		return implode( "\n", $lines );
	}

	/** Logboek zonder persoonsgegevens: alleen tijd, aanvraagnummer, soort en resultaat. */
	private static function log( int $id, string $type, string $result ): void {
		$log = get_option( self::OPT_LOG, [] );
		array_unshift( $log, [ 'time' => time(), 'id' => $id, 'type' => $type, 'result' => $result ] );
		update_option( self::OPT_LOG, array_slice( $log, 0, 25 ), false );
	}
}
