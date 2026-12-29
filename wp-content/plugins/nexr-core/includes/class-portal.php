<?php
defined( 'ABSPATH' ) || exit;

/**
 * Klantenportaal: klanten loggen in en zien alleen wat voor hen klaarstaat.
 *
 * - Rol "nexr_client" (alleen lezen). Klanten komen nooit in wp-admin; ze landen op de portaalpagina.
 * - Portaalmateriaal (rapporten, boekjes, verslagen, planning) per klant of voor alle klanten.
 *   Bestanden staan in de privémap buiten de webroot en zijn alleen te downloaden na inloggen.
 * - Trainingen (bijv. PIP-training en APiK) met data; klanten melden zich aan vanuit het portaal.
 * - Merch (stickers en andere NexR-artikelen): klanten doen een bestelaanvraag. Er is bewust geen
 *   betaalkoppeling ingebouwd; die komt later via WooCommerce met bijvoorbeeld Mollie.
 * - Aanmeldingen, bestellingen en vragen komen als aanvraag in "Aanvragen" en geven een melding aan NexR.
 *
 * Shortcode: [nexr_portal]
 */
class Nexr_Portal {

	const ROLE   = 'nexr_client';
	const ACTION = 'nexr_portal';
	const KINDS  = [
		'rapport'  => 'Rapport',
		'boekje'   => 'Boekje',
		'verslag'  => 'Verslag',
		'planning' => 'Afspraak',
	];

	public static function init(): void {
		add_action( 'init', [ __CLASS__, 'register' ] );
		add_action( 'init', [ __CLASS__, 'ensure_role' ] );
		add_filter( 'nexr/form_definitions', [ __CLASS__, 'form_definitions' ] );
		add_shortcode( 'nexr_portal', [ __CLASS__, 'render' ] );
		add_action( 'admin_post_' . self::ACTION, [ __CLASS__, 'handle' ] );
		add_action( 'admin_post_nopriv_' . self::ACTION, static function () {
			wp_safe_redirect( self::url() );
			exit;
		} );
		add_action( 'template_redirect', [ __CLASS__, 'maybe_download' ], 0 );
		add_action( 'template_redirect', [ __CLASS__, 'no_cache' ] );
		add_action( 'init', [ __CLASS__, 'keep_clients_out_of_admin' ], 1 ); // Vóór de rechtencontrole van wp-admin.
		add_filter( 'show_admin_bar', [ __CLASS__, 'admin_bar' ] );
		add_filter( 'login_redirect', [ __CLASS__, 'login_redirect' ], 10, 3 );
		add_action( 'add_meta_boxes', [ __CLASS__, 'meta_boxes' ] );
		add_action( 'post_edit_form_tag', [ __CLASS__, 'form_enctype' ] );
		add_action( 'save_post_nexr_portal_item', [ __CLASS__, 'save_item' ], 10, 2 );
		add_action( 'save_post_nexr_training', [ __CLASS__, 'save_training' ], 10, 2 );
		add_action( 'save_post_nexr_product', [ __CLASS__, 'save_product' ], 10, 2 );
		add_action( 'before_delete_post', [ __CLASS__, 'delete_file_with_post' ] );
		add_filter( 'manage_nexr_portal_item_posts_columns', [ __CLASS__, 'item_columns' ] );
		add_action( 'manage_nexr_portal_item_posts_custom_column', [ __CLASS__, 'item_column' ], 10, 2 );
		add_action( 'show_user_profile', [ __CLASS__, 'user_fields' ] );
		add_action( 'edit_user_profile', [ __CLASS__, 'user_fields' ] );
		add_action( 'personal_options_update', [ __CLASS__, 'save_user_fields' ] );
		add_action( 'edit_user_profile_update', [ __CLASS__, 'save_user_fields' ] );
		add_action( 'wp_enqueue_scripts', static function () {
			wp_register_style( 'nexr-portal', NEXR_CORE_URL . 'assets/portal.css', [], NEXR_CORE_VERSION . '.' . (int) @filemtime( NEXR_CORE_DIR . 'assets/portal.css' ) ); // phpcs:ignore
		} );
	}

	/* ---------------------------------------------------------------------
	 * Registratie
	 * ------------------------------------------------------------------- */

	public static function ensure_role(): void {
		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, 'Klant (portaal)', [ 'read' => true ] );
		}
	}

	public static function register(): void {
		$base = [
			'public'             => false,
			'publicly_queryable' => false,
			'exclude_from_search' => true,
			'show_ui'            => true,
			'show_in_rest'       => false,
			'rewrite'            => false,
			'capability_type'    => 'page',
			'map_meta_cap'       => true,
		];
		register_post_type( 'nexr_portal_item', $base + [
			'labels'        => [
				'name'          => 'Klantenportaal',
				'singular_name' => 'Portaalmateriaal',
				'menu_name'     => 'Klantenportaal',
				'all_items'     => 'Materiaal en planning',
				'add_new'       => 'Nieuw materiaal',
				'add_new_item'  => 'Nieuw materiaal of afspraak',
				'edit_item'     => 'Materiaal bewerken',
				'not_found'     => 'Nog geen materiaal',
			],
			'show_in_menu'  => true,
			'menu_position' => 27,
			'menu_icon'     => 'dashicons-groups',
			'supports'      => [ 'title', 'excerpt' ],
		] );
		register_post_type( 'nexr_training', $base + [
			'labels'       => [
				'name'          => 'Trainingen',
				'singular_name' => 'Training',
				'all_items'     => 'Trainingen',
				'add_new_item'  => 'Nieuwe training',
				'edit_item'     => 'Training bewerken',
			],
			'show_in_menu' => 'edit.php?post_type=nexr_portal_item',
			'supports'     => [ 'title', 'excerpt', 'editor' ],
		] );
		register_post_type( 'nexr_product', $base + [
			'labels'       => [
				'name'          => 'Merch',
				'singular_name' => 'Artikel',
				'all_items'     => 'Merch',
				'add_new_item'  => 'Nieuw artikel',
				'edit_item'     => 'Artikel bewerken',
			],
			'show_in_menu' => 'edit.php?post_type=nexr_portal_item',
			'supports'     => [ 'title', 'excerpt', 'thumbnail' ],
		] );
	}

	/** Aanmeldingen, bestellingen en vragen uit het portaal verschijnen in "Aanvragen". */
	public static function form_definitions( array $defs ): array {
		$defs['training'] = [
			'label'    => 'Aanmelding training',
			'submit'   => 'Aanmelden',
			'thanks'   => '',
			'fields'   => [
				'training'    => [ 'type' => 'text', 'label' => 'Training' ],
				'datum'       => [ 'type' => 'text', 'label' => 'Datum en plaats' ],
				'deelnemers'  => [ 'type' => 'text', 'label' => 'Aantal deelnemers' ],
				'namen'       => [ 'type' => 'textarea', 'label' => 'Namen van de deelnemers' ],
				'opmerking'   => [ 'type' => 'textarea', 'label' => 'Opmerking' ],
				'organisatie' => [ 'type' => 'text', 'label' => 'Organisatie' ],
			],
			'statuses' => [ 'new' => 'Nieuw', 'confirmed' => 'Bevestigd', 'waitlist' => 'Wachtlijst', 'cancelled' => 'Geannuleerd', 'archived' => 'Gearchiveerd' ],
		];
		$defs['merch'] = [
			'label'    => 'Bestelling merch',
			'submit'   => 'Bestelling aanvragen',
			'thanks'   => '',
			'fields'   => [
				'bestelling'  => [ 'type' => 'textarea', 'label' => 'Bestelling' ],
				'adres'       => [ 'type' => 'textarea', 'label' => 'Bezorgadres' ],
				'opmerking'   => [ 'type' => 'textarea', 'label' => 'Opmerking' ],
				'organisatie' => [ 'type' => 'text', 'label' => 'Organisatie' ],
			],
			'statuses' => [ 'new' => 'Nieuw', 'in_progress' => 'In behandeling', 'sent' => 'Verzonden', 'cancelled' => 'Geannuleerd', 'archived' => 'Gearchiveerd' ],
		];
		$defs['portal_question'] = [
			'label'    => 'Vraag uit het portaal',
			'submit'   => 'Verstuur je vraag',
			'thanks'   => '',
			'fields'   => [
				'onderwerp'   => [ 'type' => 'text', 'label' => 'Onderwerp' ],
				'bericht'     => [ 'type' => 'textarea', 'label' => 'Bericht' ],
				'organisatie' => [ 'type' => 'text', 'label' => 'Organisatie' ],
			],
			'statuses' => Nexr_Forms::default_statuses(),
		];
		return $defs;
	}

	/* ---------------------------------------------------------------------
	 * Toegang
	 * ------------------------------------------------------------------- */

	public static function url( array $args = [], string $anchor = '' ): string {
		$id   = (int) get_option( 'nexr_portal_page_id' );
		$base = $id ? (string) get_permalink( $id ) : home_url( '/klantenportaal/' );
		return add_query_arg( $args, $base ) . ( $anchor ? '#' . $anchor : '' );
	}

	public static function is_client( ?WP_User $user = null ): bool {
		$user = $user ?: wp_get_current_user();
		return $user && $user->exists() && in_array( self::ROLE, (array) $user->roles, true );
	}

	/** NexR-medewerkers (beheer) zien het portaal ook, met alle materiaal. */
	private static function is_staff(): bool {
		return current_user_can( 'edit_pages' );
	}

	public static function keep_clients_out_of_admin(): void {
		if ( ! is_admin() || wp_doing_ajax() || ! self::is_client() || current_user_can( 'edit_posts' ) ) {
			return;
		}
		if ( in_array( $GLOBALS['pagenow'] ?? '', [ 'admin-post.php' ], true ) ) {
			return; // Portaalformulieren versturen mag; wachtwoord en gegevens beheert de klant in het portaal zelf.
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function admin_bar( bool $show ): bool {
		return self::is_client() && ! current_user_can( 'edit_posts' ) ? false : $show;
	}

	public static function login_redirect( $to, $requested, $user ) {
		if ( $user instanceof WP_User && self::is_client( $user ) && ! user_can( $user, 'edit_posts' ) ) {
			return self::url();
		}
		return $to;
	}

	/** De portaalpagina toont persoonlijke inhoud: niet laten cachen of indexeren. */
	public static function no_cache(): void {
		$id = (int) get_option( 'nexr_portal_page_id' );
		if ( $id && is_page( $id ) ) {
			nocache_headers();
			header( 'X-Robots-Tag: noindex, nofollow', true );
		}
	}

	/** Mag deze gebruiker dit materiaal zien? */
	public static function can_see( int $item_id, ?WP_User $user = null ): bool {
		$user = $user ?: wp_get_current_user();
		if ( ! $user->exists() || 'publish' !== get_post_status( $item_id ) || 'nexr_portal_item' !== get_post_type( $item_id ) ) {
			return false;
		}
		if ( user_can( $user, 'edit_pages' ) ) {
			return true;
		}
		if ( ! self::is_client( $user ) ) {
			return false;
		}
		$clients = array_map( 'intval', (array) get_post_meta( $item_id, 'nexr_clients', true ) );
		return ! $clients || in_array( (int) $user->ID, $clients, true );
	}

	/** Materiaal voor de huidige gebruiker. */
	public static function items_for_user( WP_User $user ): array {
		$all = get_posts( [
			'post_type'      => 'nexr_portal_item',
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'orderby'        => 'date',
			'order'          => 'DESC',
		] );
		return array_values( array_filter( $all, static fn( $p ) => self::can_see( $p->ID, $user ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Bestanden (privémap, alleen na inloggen)
	 * ------------------------------------------------------------------- */

	public static function private_dir(): string {
		return dirname( Nexr_Booklets::private_dir() ) . '/portal';
	}

	private static function ensure_private_dir(): bool {
		$dir = self::private_dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			@file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			@file_put_contents( $dir . '/index.php', "<?php // Silence.\n" ); // phpcs:ignore
		}
		return true;
	}

	public static function file_path( int $item_id ): string {
		$file = (string) get_post_meta( $item_id, 'nexr_portal_file', true );
		if ( '' === $file || str_contains( $file, '/' ) || str_contains( $file, '\\' ) || str_contains( $file, '..' ) ) {
			// Geen eigen bestand: een gekoppeld boekje mag ook.
			$booklet = (int) get_post_meta( $item_id, 'nexr_booklet_id', true );
			return $booklet ? Nexr_Booklets::file_path( $booklet ) : '';
		}
		$path = self::private_dir() . '/' . $file;
		return is_readable( $path ) ? $path : '';
	}

	private static function allowed_types(): array {
		return [
			'pdf'  => 'application/pdf',
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
		];
	}

	public static function store_file( int $item_id, string $source, string $original, bool $is_upload = false ): bool {
		if ( ! self::ensure_private_dir() ) {
			return false;
		}
		$target_name = wp_generate_password( 16, false, false ) . '-' . sanitize_file_name( $original );
		$target      = self::private_dir() . '/' . $target_name;
		$ok          = $is_upload ? move_uploaded_file( $source, $target ) : copy( $source, $target );
		if ( ! $ok ) {
			return false;
		}
		$old = (string) get_post_meta( $item_id, 'nexr_portal_file', true );
		if ( $old && ! str_contains( $old, '/' ) && is_file( self::private_dir() . '/' . $old ) ) {
			wp_delete_file( self::private_dir() . '/' . $old );
		}
		update_post_meta( $item_id, 'nexr_portal_file', $target_name );
		update_post_meta( $item_id, 'nexr_portal_original', sanitize_file_name( $original ) );
		return true;
	}

	public static function delete_file_with_post( int $post_id ): void {
		if ( 'nexr_portal_item' !== get_post_type( $post_id ) ) {
			return;
		}
		$file = (string) get_post_meta( $post_id, 'nexr_portal_file', true );
		if ( $file && ! str_contains( $file, '/' ) && is_file( self::private_dir() . '/' . $file ) ) {
			wp_delete_file( self::private_dir() . '/' . $file );
		}
	}

	public static function download_url( int $item_id ): string {
		return wp_nonce_url( add_query_arg( 'nexr_portal_file', $item_id, home_url( '/' ) ), 'nexr_portal_file_' . $item_id );
	}

	public static function maybe_download(): void {
		if ( empty( $_GET['nexr_portal_file'] ) ) {
			return;
		}
		$item_id = absint( $_GET['nexr_portal_file'] );
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'nexr_portal_file_' . $item_id ) || ! self::can_see( $item_id ) ) {
			wp_die( '<h1>Geen toegang</h1><p>Dit bestand is niet voor jouw account beschikbaar. <a href="' . esc_url( self::url() ) . '">Terug naar het klantenportaal</a>.</p>', 'Geen toegang', [ 'response' => 403 ] );
		}
		$path = self::file_path( $item_id );
		if ( ! $path ) {
			wp_die( '<h1>Bestand niet gevonden</h1><p>Dit bestand is er (nog) niet. <a href="' . esc_url( self::url() ) . '">Terug naar het klantenportaal</a>.</p>', 'Niet gevonden', [ 'response' => 404 ] );
		}
		// Bijhouden wie wat heeft geopend (zichtbaar voor NexR in het beheer).
		$seen = (array) get_post_meta( $item_id, 'nexr_portal_seen', true );
		$seen[ get_current_user_id() ] = time();
		update_post_meta( $item_id, 'nexr_portal_seen', $seen );

		$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$mime = self::allowed_types()[ $ext ] ?? 'application/octet-stream';
		$name = sanitize_file_name( sanitize_title( get_the_title( $item_id ) ) . '.' . $ext );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: ' . ( 'pdf' === $ext ? 'inline' : 'attachment' ) . '; filename="' . $name . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );
		readfile( $path ); // phpcs:ignore
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Beheer: velden
	 * ------------------------------------------------------------------- */

	public static function form_enctype( WP_Post $post ): void {
		if ( 'nexr_portal_item' === $post->post_type ) {
			echo ' enctype="multipart/form-data"';
		}
	}

	public static function meta_boxes(): void {
		add_meta_box( 'nexr_portal_item', 'Voor wie en wat', [ __CLASS__, 'item_box' ], 'nexr_portal_item', 'normal', 'high' );
		add_meta_box( 'nexr_portal_seen', 'Geopend door', [ __CLASS__, 'seen_box' ], 'nexr_portal_item', 'side' );
		add_meta_box( 'nexr_training_meta', 'Data en plaats', [ __CLASS__, 'training_box' ], 'nexr_training', 'normal', 'high' );
		add_meta_box( 'nexr_product_meta', 'Artikel', [ __CLASS__, 'product_box' ], 'nexr_product', 'normal', 'high' );
	}

	public static function clients(): array {
		return get_users( [ 'role' => self::ROLE, 'orderby' => 'display_name', 'number' => 500 ] );
	}

	public static function item_box( WP_Post $post ): void {
		wp_nonce_field( 'nexr_portal_item_save', 'nexr_portal_nonce' );
		$kind    = (string) get_post_meta( $post->ID, 'nexr_kind', true ) ?: 'rapport';
		$chosen  = array_map( 'intval', (array) get_post_meta( $post->ID, 'nexr_clients', true ) );
		if ( 'auto-draft' === $post->post_status && ! empty( $_GET['nexr_for'] ) ) { // phpcs:ignore
			$chosen = [ absint( $_GET['nexr_for'] ) ]; // phpcs:ignore
		}
		$date    = (string) get_post_meta( $post->ID, 'nexr_date', true );
		$time    = (string) get_post_meta( $post->ID, 'nexr_time', true );
		$place   = (string) get_post_meta( $post->ID, 'nexr_place', true );
		$booklet = (int) get_post_meta( $post->ID, 'nexr_booklet_id', true );
		$path    = self::file_path( $post->ID );

		echo '<p><label for="nexr_kind"><strong>Soort</strong></label><br><select id="nexr_kind" name="nexr_kind">';
		foreach ( self::KINDS as $k => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $kind, $k, false ), esc_html( $label ) );
		}
		echo '</select></p>';

		echo '<fieldset><legend><strong>Voor welke klanten?</strong></legend><p class="description">Kies niemand om het voor alle klanten zichtbaar te maken.</p>';
		$clients = self::clients();
		if ( ! $clients ) {
			echo '<p>Er zijn nog geen klanten. Maak een gebruiker aan met de rol "Klant (portaal)".</p>';
		}
		foreach ( $clients as $c ) {
			$org = (string) get_user_meta( $c->ID, 'nexr_org', true );
			printf( '<label style="display:block"><input type="checkbox" name="nexr_clients[]" value="%d"%s> %s%s</label>', (int) $c->ID, checked( in_array( (int) $c->ID, $chosen, true ), true, false ), esc_html( $c->display_name ), $org ? ' (' . esc_html( $org ) . ')' : '' );
		}
		echo '</fieldset>';

		printf( '<p><label for="nexr_date"><strong>Datum</strong></label><br><input type="date" id="nexr_date" name="nexr_date" value="%s"> <span class="description">Verplicht voor een afspraak, optioneel voor documenten.</span></p>', esc_attr( $date ) );
		printf( '<p><label for="nexr_time">Tijd</label><br><input type="text" id="nexr_time" name="nexr_time" value="%s" placeholder="09:30 - 12:00"></p>', esc_attr( $time ) );
		printf( '<p><label for="nexr_place">Plaats of link</label><br><input type="text" class="widefat" id="nexr_place" name="nexr_place" value="%s" placeholder="Bijv. kantoor NexR, Enschede of Teams"></p>', esc_attr( $place ) );

		echo '<hr><p><strong>Bestand</strong></p>';
		if ( $path ) {
			printf( '<p>Huidig bestand: <strong>%s</strong> (%s)</p>', esc_html( (string) get_post_meta( $post->ID, 'nexr_portal_original', true ) ?: basename( $path ) ), esc_html( size_format( filesize( $path ) ) ) );
		}
		echo '<p><label for="nexr_portal_upload">' . ( $path ? 'Vervangen door' : 'Uploaden' ) . ' (PDF, Word, Excel, PowerPoint of afbeelding, max. 50 MB)</label><br><input type="file" id="nexr_portal_upload" name="nexr_portal_upload" accept=".pdf,.docx,.xlsx,.pptx,.jpg,.jpeg,.png"></p>';
		$booklets = Nexr_Booklets::available();
		if ( $booklets ) {
			echo '<p><label for="nexr_booklet_id">Of koppel een bestaand boekje</label><br><select id="nexr_booklet_id" name="nexr_booklet_id"><option value="0">Geen</option>';
			foreach ( $booklets as $bid => $title ) {
				printf( '<option value="%d"%s>%s</option>', (int) $bid, selected( $booklet, (int) $bid, false ), esc_html( $title ) );
			}
			echo '</select></p>';
		}
		echo '<p class="description">Bestanden worden buiten de publieke map van de website opgeslagen en zijn alleen te openen door ingelogde klanten die ze mogen zien. Upload ze dus niet via de Mediabibliotheek. Gebruik de samenvatting voor een korte toelichting.</p>';
	}

	public static function seen_box( WP_Post $post ): void {
		$seen = (array) get_post_meta( $post->ID, 'nexr_portal_seen', true );
		if ( ! $seen ) {
			echo '<p>Nog door niemand geopend.</p>';
			return;
		}
		echo '<ul>';
		foreach ( $seen as $uid => $t ) {
			$u = get_userdata( (int) $uid );
			printf( '<li>%s: %s</li>', esc_html( $u ? $u->display_name : 'Verwijderde gebruiker' ), esc_html( wp_date( 'j M Y, H:i', (int) $t ) ) );
		}
		echo '</ul>';
	}

	public static function save_item( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['nexr_portal_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nexr_portal_nonce'] ), 'nexr_portal_item_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$kind = sanitize_key( wp_unslash( $_POST['nexr_kind'] ?? 'rapport' ) );
		update_post_meta( $post_id, 'nexr_kind', array_key_exists( $kind, self::KINDS ) ? $kind : 'rapport' );
		$valid   = wp_list_pluck( self::clients(), 'ID' );
		$clients = array_values( array_intersect( array_map( 'intval', (array) ( $_POST['nexr_clients'] ?? [] ) ), array_map( 'intval', $valid ) ) );
		update_post_meta( $post_id, 'nexr_clients', $clients );
		$date = sanitize_text_field( wp_unslash( $_POST['nexr_date'] ?? '' ) );
		update_post_meta( $post_id, 'nexr_date', preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '' );
		update_post_meta( $post_id, 'nexr_time', sanitize_text_field( wp_unslash( $_POST['nexr_time'] ?? '' ) ) );
		update_post_meta( $post_id, 'nexr_place', sanitize_text_field( wp_unslash( $_POST['nexr_place'] ?? '' ) ) );
		$booklet = absint( $_POST['nexr_booklet_id'] ?? 0 );
		update_post_meta( $post_id, 'nexr_booklet_id', array_key_exists( $booklet, Nexr_Booklets::available() ) ? $booklet : 0 );

		if ( ! empty( $_FILES['nexr_portal_upload']['tmp_name'] ) && is_uploaded_file( $_FILES['nexr_portal_upload']['tmp_name'] ) ) {
			$file  = $_FILES['nexr_portal_upload']; // phpcs:ignore
			$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], self::allowed_types() );
			if ( ! $check['ext'] || $file['size'] > 50 * MB_IN_BYTES ) {
				set_transient( 'nexr_booklet_err_' . get_current_user_id(), 'Dit bestandstype of deze grootte is niet toegestaan. Gebruik PDF, Word, Excel, PowerPoint, JPG of PNG tot 50 MB.', 60 );
				return;
			}
			self::store_file( $post_id, $file['tmp_name'], sanitize_file_name( $file['name'] ), true );
		}
	}

	public static function item_columns( array $cols ): array {
		$date = $cols['date'] ?? null;
		unset( $cols['date'] );
		$cols['nexr_kind']    = 'Soort';
		$cols['nexr_clients'] = 'Voor';
		$cols['nexr_file']    = 'Bestand';
		if ( $date ) {
			$cols['date'] = $date;
		}
		return $cols;
	}

	public static function item_column( string $col, int $post_id ): void {
		switch ( $col ) {
			case 'nexr_kind':
				echo esc_html( self::KINDS[ get_post_meta( $post_id, 'nexr_kind', true ) ] ?? '' );
				break;
			case 'nexr_clients':
				$ids = array_map( 'intval', (array) get_post_meta( $post_id, 'nexr_clients', true ) );
				if ( ! $ids ) {
					echo 'Alle klanten';
					break;
				}
				echo esc_html( implode( ', ', array_map( static function ( $id ) {
					$u = get_userdata( $id );
					return $u ? $u->display_name : '?';
				}, $ids ) ) );
				break;
			case 'nexr_file':
				echo self::file_path( $post_id ) ? '✓' : '–';
				break;
		}
	}

	/** Trainingsdata: één regel per datum, "JJJJ-MM-DD | tijd | plaats". */
	public static function sessions( int $training_id ): array {
		$out = [];
		foreach ( preg_split( '/\R/', (string) get_post_meta( $training_id, 'nexr_sessions', true ) ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $parts[0] ?? '' ) ) {
				continue;
			}
			if ( strtotime( $parts[0] . ' 23:59' ) < time() ) {
				continue; // Voorbij.
			}
			$label = wp_date( 'l j F Y', strtotime( $parts[0] . ' 12:00' ) ) . ( ! empty( $parts[1] ) ? ', ' . $parts[1] : '' ) . ( ! empty( $parts[2] ) ? ', ' . $parts[2] : '' );
			$out[ md5( $line ) ] = $label;
		}
		return $out;
	}

	public static function training_box( WP_Post $post ): void {
		wp_nonce_field( 'nexr_training_save', 'nexr_training_nonce' );
		printf(
			'<p><label for="nexr_sessions"><strong>Data</strong>: één per regel, als <code>2027-03-10 | 09:00 - 16:30 | Enschede</code></label><br><textarea id="nexr_sessions" name="nexr_sessions" rows="5" class="widefat">%s</textarea></p>',
			esc_textarea( (string) get_post_meta( $post->ID, 'nexr_sessions', true ) )
		);
		$mode = (string) get_post_meta( $post->ID, 'nexr_mode', true ) ?: 'signup';
		echo '<p><strong>Hoe meldt een klant zich aan?</strong><br><label><input type="radio" name="nexr_mode" value="signup"' . checked( $mode, 'signup', false ) . '> Direct aanmelden voor een datum</label><br><label><input type="radio" name="nexr_mode" value="contact"' . checked( $mode, 'contact', false ) . '> Interesse doorgeven, NexR neemt contact op (bijv. bij een betaalde training)</label></p>';
		printf( '<p><label for="nexr_price_note">Kosten (zoals getoond)</label><br><input type="text" id="nexr_price_note" name="nexr_price_note" class="regular-text" value="%s" placeholder="Bijv. Gratis of Op aanvraag"></p>', esc_attr( (string) get_post_meta( $post->ID, 'nexr_price_note', true ) ) );
		printf( '<p><label for="nexr_capacity">Maximaal aantal deelnemers per datum</label><br><input type="number" min="0" max="500" id="nexr_capacity" name="nexr_capacity" value="%s" class="small-text"> <span class="description">Leeg of 0 = geen maximum. Is een datum vol, dan komen nieuwe aanmeldingen op de wachtlijst.</span></p>', esc_attr( (string) ( get_post_meta( $post->ID, 'nexr_capacity', true ) ?: '' ) ) );
		printf( '<p><label for="nexr_duration">Duur (kort)</label><br><input type="text" id="nexr_duration" name="nexr_duration" class="regular-text" value="%s" placeholder="Bijv. 2 dagdelen"></p>', esc_attr( (string) get_post_meta( $post->ID, 'nexr_duration', true ) ) );
		echo '<p class="description">Voorbije data verdwijnen vanzelf uit het portaal. Gebruik de samenvatting voor de korte omschrijving op de kaart en het tekstvak voor de volledige uitleg.</p>';
	}

	public static function save_training( int $post_id ): void {
		if ( ! isset( $_POST['nexr_training_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nexr_training_nonce'] ), 'nexr_training_save' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, 'nexr_sessions', sanitize_textarea_field( wp_unslash( $_POST['nexr_sessions'] ?? '' ) ) );
		update_post_meta( $post_id, 'nexr_duration', sanitize_text_field( wp_unslash( $_POST['nexr_duration'] ?? '' ) ) );
		update_post_meta( $post_id, 'nexr_mode', 'contact' === ( $_POST['nexr_mode'] ?? '' ) ? 'contact' : 'signup' );
		update_post_meta( $post_id, 'nexr_price_note', sanitize_text_field( wp_unslash( $_POST['nexr_price_note'] ?? '' ) ) );
		update_post_meta( $post_id, 'nexr_capacity', min( 500, absint( $_POST['nexr_capacity'] ?? 0 ) ) ?: '' );
	}

	public static function product_box( WP_Post $post ): void {
		wp_nonce_field( 'nexr_product_save', 'nexr_product_nonce' );
		printf( '<p><label for="nexr_price">Prijs (zoals getoond)</label><br><input type="text" id="nexr_price" name="nexr_price" class="regular-text" value="%s" placeholder="Bijv. € 4,95 of Gratis"> <span class="description">Leeg laten = geen prijs tonen.</span></p>', esc_attr( (string) get_post_meta( $post->ID, 'nexr_price', true ) ) );
		printf( '<p><label for="nexr_max">Maximaal per bestelling</label><br><input type="number" min="1" max="100" id="nexr_max" name="nexr_max" value="%d"></p>', (int) ( get_post_meta( $post->ID, 'nexr_max', true ) ?: 10 ) );
		printf( '<p><label><input type="checkbox" name="nexr_soldout" value="1"%s> Tijdelijk niet leverbaar</label></p>', checked( (bool) get_post_meta( $post->ID, 'nexr_soldout', true ), true, false ) );
		echo '<p class="description">Gebruik de samenvatting voor de omschrijving en de uitgelichte afbeelding voor de foto.</p>';
	}

	public static function save_product( int $post_id ): void {
		if ( ! isset( $_POST['nexr_product_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nexr_product_nonce'] ), 'nexr_product_save' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, 'nexr_price', sanitize_text_field( wp_unslash( $_POST['nexr_price'] ?? '' ) ) );
		update_post_meta( $post_id, 'nexr_max', max( 1, min( 100, absint( $_POST['nexr_max'] ?? 10 ) ) ) );
		update_post_meta( $post_id, 'nexr_soldout', empty( $_POST['nexr_soldout'] ) ? '' : '1' );
	}

	public static function user_fields( WP_User $user ): void {
		if ( ! current_user_can( 'edit_users' ) && ! self::is_client( $user ) ) {
			return;
		}
		echo '<h2>Klantenportaal</h2><table class="form-table"><tr><th><label for="nexr_org">Organisatie</label></th><td>';
		printf( '<input type="text" id="nexr_org" name="nexr_org" class="regular-text" value="%s"%s>', esc_attr( (string) get_user_meta( $user->ID, 'nexr_org', true ) ), current_user_can( 'edit_users' ) ? '' : ' readonly' );
		echo '</td></tr></table>';
	}

	public static function save_user_fields( int $user_id ): void {
		if ( current_user_can( 'edit_users' ) && isset( $_POST['nexr_org'] ) ) {
			check_admin_referer( 'update-user_' . $user_id );
			update_user_meta( $user_id, 'nexr_org', sanitize_text_field( wp_unslash( $_POST['nexr_org'] ) ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Verwerking: aanmelden, bestellen, vraag stellen
	 * ------------------------------------------------------------------- */

	public static function handle(): void {
		$what = sanitize_key( wp_unslash( $_POST['nx_what'] ?? '' ) );
		$user = wp_get_current_user();
		if ( ! in_array( $what, [ 'training', 'merch', 'portal_question', 'password' ], true ) || ! ( self::is_client() || self::is_staff() ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nx_nonce'] ?? '' ) ), 'nexr_portal_' . $what ) ) {
			self::back( $what, 'expired' );
		}
		if ( 'password' === $what ) {
			self::change_password( $user );
		}
		$org    = (string) get_user_meta( $user->ID, 'nexr_org', true );
		$fields = [ 'organisatie' => $org ];

		switch ( $what ) {
			case 'training':
				$tid      = absint( $_POST['training'] ?? 0 );
				$sessions = 'nexr_training' === get_post_type( $tid ) && 'publish' === get_post_status( $tid ) ? self::sessions( $tid ) : [];
				$session  = sanitize_key( wp_unslash( $_POST['sessie'] ?? '' ) );
				if ( ! isset( $sessions[ $session ] ) ) {
					self::back( 'training', 'choose_date', 'training-' . $tid );
				}
				$n = max( 1, min( 20, absint( $_POST['deelnemers'] ?? 1 ) ) );
				$fields += [
					'training'   => get_the_title( $tid ),
					'datum'      => $sessions[ $session ],
					'deelnemers' => (string) $n,
					'namen'      => mb_substr( sanitize_textarea_field( wp_unslash( $_POST['namen'] ?? '' ) ), 0, 2000 ),
					'opmerking'  => mb_substr( sanitize_textarea_field( wp_unslash( $_POST['opmerking'] ?? '' ) ), 0, 2000 ),
				];
				$left     = Nexr_Admin_Extra::places_left( $tid, $session );
				$waitlist = null !== $left && $n > $left;
				$mail     = [ $waitlist ? 'training_waitlist' : 'training_confirm', [ 'training' => $fields['training'], 'datum' => $fields['datum'], 'aantal' => $n . ' ' . ( 1 === $n ? 'deelnemer' : 'deelnemers' ) ] ];
				$meta     = [ 'nexr_training_id' => $tid, 'nexr_session' => $session ];
				break;

			case 'merch':
				$lines = [];
				foreach ( self::products() as $p ) {
					$max = (int) ( get_post_meta( $p->ID, 'nexr_max', true ) ?: 10 );
					$q   = min( $max, absint( $_POST['aantal'][ $p->ID ] ?? 0 ) ); // phpcs:ignore
					if ( $q > 0 && ! get_post_meta( $p->ID, 'nexr_soldout', true ) ) {
						$lines[] = $q . ' x ' . get_the_title( $p );
					}
				}
				$adres = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['adres'] ?? '' ) ), 0, 600 );
				if ( ! $lines ) {
					self::back( 'merch', 'empty_order' );
				}
				if ( '' === trim( $adres ) ) {
					self::back( 'merch', 'no_address' );
				}
				$fields += [
					'bestelling' => implode( "\n", $lines ),
					'adres'      => $adres,
					'opmerking'  => mb_substr( sanitize_textarea_field( wp_unslash( $_POST['opmerking'] ?? '' ) ), 0, 2000 ),
				];
				$mail = [ 'merch_confirm', [ 'bestelling' => $fields['bestelling'] ] ];
				break;

			default: // portal_question
				$bericht = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['bericht'] ?? '' ) ), 0, 3000 );
				$interest = absint( $_POST['interesse'] ?? 0 );
				if ( $interest && 'nexr_training' === get_post_type( $interest ) ) {
					$_POST['onderwerp'] = 'Interesse in ' . get_the_title( $interest );
					$bericht            = 'Ik heb interesse in ' . get_the_title( $interest ) . '.' . ( '' !== trim( $bericht ) ? "\n\n" . $bericht : '' );
				}
				if ( '' === trim( $bericht ) ) {
					self::back( 'portal_question', 'no_message' );
				}
				$fields += [
					'onderwerp' => mb_substr( sanitize_text_field( wp_unslash( $_POST['onderwerp'] ?? '' ) ), 0, 160 ),
					'bericht'   => $bericht,
				];
				$mail = $interest && 'nexr_training' === get_post_type( $interest )
					? [ 'interest_confirm', [ 'training' => get_the_title( $interest ) ] ]
					: [ 'question_confirm', [ 'onderwerp' => $fields['onderwerp'] ] ];
				if ( $interest && 'nexr_training' === get_post_type( $interest ) ) {
					$meta = [ 'nexr_training_id' => $interest ];
				}
		}

		$sub_id = Nexr_Forms::create_submission( $what, $fields, (string) $user->user_email, (string) $user->display_name );
		if ( ! $sub_id ) {
			self::back( $what, 'error' );
		}
		update_post_meta( $sub_id, 'nexr_user_id', (int) $user->ID );
		foreach ( $meta ?? [] as $mk => $mv ) {
			update_post_meta( $sub_id, $mk, $mv );
		}
		if ( ! empty( $waitlist ) ) {
			update_post_meta( $sub_id, 'nexr_status', 'waitlist' );
		}
		$label = Nexr_Forms::definitions()[ $what ]['label'] ?? $what;
		Nexr_Mailer::notify_admins(
			'Nieuw in het klantenportaal: ' . $label,
			"Er is een nieuwe {$label} binnengekomen via het klantenportaal.\n\nBekijk de aanvraag in WordPress. Je moet hiervoor ingelogd zijn.\n\n[knop: Bekijk de aanvraag | " . admin_url( 'post.php?post=' . $sub_id . '&action=edit' ) . ']'
		);
		Nexr_Email_Templates::send( $mail[0], (string) $user->user_email, $mail[1] + [ 'voornaam' => $user->first_name ?: $user->display_name ] );
		do_action( 'nexr/submission_created', $sub_id, $what, $fields );

		if ( ! empty( $interest ) ) {
			self::back( 'interest', 'ok', 'trainingen' );
		}
		if ( ! empty( $waitlist ) ) {
			self::back( 'training', 'waitlist' );
		}
		self::back( $what, 'ok', 'training' === $what ? 'trainingen' : ( 'merch' === $what ? 'merch' : 'contact' ) );
	}

	private static function back( string $what, string $code, string $anchor = '' ): void {
		$anchor = $anchor ?: ( 'training' === $what ? 'trainingen' : ( 'merch' === $what ? 'merch' : 'contact' ) );
		wp_safe_redirect( self::url( [ 'nx_p' => $what . '.' . $code ], $anchor ) );
		exit;
	}

	private static function notice( string $what ): string {
		$code = isset( $_GET['nx_p'] ) ? sanitize_text_field( wp_unslash( $_GET['nx_p'] ) ) : '';
		if ( ! str_starts_with( $code, $what . '.' ) ) {
			return '';
		}
		$code = substr( $code, strlen( $what ) + 1 );
		$ok   = in_array( $code, [ 'ok', 'pw_ok', 'pw_set', 'waitlist' ], true );
		$msg  = match ( $code ) {
			'ok'          => match ( $what ) {
				'training' => 'Je aanmelding is ontvangen. Je krijgt een bevestiging per e-mail en wij bevestigen je plek.',
				'merch'    => 'Je bestelling is ontvangen. Je krijgt een bevestiging per e-mail.',
				'interest' => 'Bedankt voor je interesse. We nemen contact met je op.',
				default    => 'Je vraag is verstuurd. We nemen zo snel mogelijk contact met je op.',
			},
			'waitlist'    => 'Deze datum is vol. Je staat op de wachtlijst; zodra er een plek vrijkomt, hoor je van ons.',
			'choose_date' => 'Kies een datum om je aan te melden.',
			'empty_order' => 'Kies bij minstens één artikel een aantal.',
			'no_address'  => 'Vul een bezorgadres in.',
			'no_message'  => 'Schrijf je vraag in het berichtveld.',
			'pw_ok'       => 'Je wachtwoord is gewijzigd.',
			'pw_set'      => 'Je nieuwe wachtwoord is ingesteld en je bent ingelogd.',
			'pw_wrong'    => 'Je huidige wachtwoord klopt niet.',
			'pw_match'    => 'De twee nieuwe wachtwoorden zijn niet gelijk.',
			'pw_weak'     => 'Kies een wachtwoord van minimaal 12 tekens, zonder je naam of e-mailadres.',
			'expired'     => 'De pagina was te lang open. Probeer het opnieuw.',
			default       => 'Er ging iets mis. Probeer het later opnieuw of neem contact met ons op.',
		};
		return sprintf( '<div class="nx-portal__notice%s" role="%s" tabindex="-1" data-nx-portal-notice>%s</div>', $ok ? ' is-ok' : ' is-error', $ok ? 'status' : 'alert', esc_html( $msg ) );
	}

	/* ---------------------------------------------------------------------
	 * Weergave
	 * ------------------------------------------------------------------- */

	private static function products(): array {
		return get_posts( [ 'post_type' => 'nexr_product', 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => 'menu_order title', 'order' => 'ASC' ] );
	}

	private static function trainings(): array {
		return get_posts( [ 'post_type' => 'nexr_training', 'post_status' => 'publish', 'posts_per_page' => 20, 'orderby' => 'menu_order title', 'order' => 'ASC' ] );
	}

	public static function render(): string {
		wp_enqueue_style( 'nexr-portal' );
		if ( ! is_user_logged_in() ) {
			return self::render_login();
		}
		if ( ! self::is_client() && ! self::is_staff() ) {
			return '<div class="nx-portal nx-portal--login"><p>Je account heeft geen toegang tot het klantenportaal. <a href="' . esc_url( nexr_page_url( 'page_contact', home_url( '/contact/' ) ) ) . '">Neem contact met ons op</a> als dit niet klopt.</p></div>';
		}
		$user  = wp_get_current_user();
		$items = self::items_for_user( $user );
		$docs  = array_filter( $items, static fn( $p ) => 'planning' !== get_post_meta( $p->ID, 'nexr_kind', true ) );
		$plan  = array_filter( $items, static fn( $p ) => 'planning' === get_post_meta( $p->ID, 'nexr_kind', true ) );
		$org   = (string) get_user_meta( $user->ID, 'nexr_org', true );
		$first = $user->first_name ?: $user->display_name;

		ob_start();
		?>
		<div class="nx-portal" data-nx-portal>
			<header class="nx-portal__head">
				<div>
					<p class="nx-portal__hello">Welkom<?php echo $first ? ', ' . esc_html( $first ) : ''; ?></p>
					<?php if ( $org ) : ?><p class="nx-portal__org"><?php echo esc_html( $org ); ?></p><?php endif; ?>
					<?php if ( self::is_staff() ) : ?><p class="nx-portal__staff">Je bent ingelogd als NexR-beheerder en ziet al het materiaal. <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=nexr_portal_item' ) ); ?>">Portaal beheren</a></p><?php endif; ?>
				</div>
				<a class="nx-btn nx-btn--ghost nx-portal__logout" href="<?php echo esc_url( wp_logout_url( self::url() ) ); ?>">Uitloggen</a>
			</header>
			<?php echo self::notice( 'login' ); // phpcs:ignore ?>

			<nav class="nx-portal__nav" aria-label="Onderdelen van het portaal">
				<a href="#materiaal">Materiaal</a>
				<a href="#planning">Planning</a>
				<a href="#trainingen">Trainingen</a>
				<a href="#merch">Merch</a>
				<a href="#aanvragen">Mijn aanvragen</a>
				<a href="#gegevens">Mijn gegevens</a>
				<a href="#contact">Contact</a>
			</nav>

			<section class="nx-portal__section" id="materiaal" aria-labelledby="nx-p-materiaal">
				<h2 id="nx-p-materiaal">Jouw materiaal</h2>
				<?php echo self::render_docs( $docs ); // phpcs:ignore ?>
			</section>

			<section class="nx-portal__section" id="planning" aria-labelledby="nx-p-planning">
				<h2 id="nx-p-planning">Planning</h2>
				<?php echo self::render_planning( $plan ); // phpcs:ignore ?>
			</section>

			<section class="nx-portal__section" id="trainingen" aria-labelledby="nx-p-trainingen">
				<h2 id="nx-p-trainingen">Trainingen</h2>
				<p class="nx-portal__intro">Meld jezelf of je collega's aan voor een training over The Predictive Index®. Je krijgt een bevestiging per e-mail.</p>
				<?php echo self::notice( 'training' ) . self::notice( 'interest' ); // phpcs:ignore ?>
				<?php echo self::render_trainings(); // phpcs:ignore ?>
			</section>

			<section class="nx-portal__section" id="merch" aria-labelledby="nx-p-merch">
				<h2 id="nx-p-merch">Stickers en merch</h2>
				<p class="nx-portal__intro">Kies wat je wilt hebben. We nemen contact met je op over de levering.</p>
				<?php echo self::notice( 'merch' ); // phpcs:ignore ?>
				<?php echo self::render_merch(); // phpcs:ignore ?>
			</section>

			<section class="nx-portal__section" id="aanvragen" aria-labelledby="nx-p-aanvragen">
				<h2 id="nx-p-aanvragen">Mijn aanvragen</h2>
				<p class="nx-portal__intro">Je aanmeldingen, bestellingen en vragen via dit portaal, met de stand van zaken.</p>
				<?php echo self::render_requests( $user ); // phpcs:ignore ?>
			</section>

			<section class="nx-portal__section" id="gegevens" aria-labelledby="nx-p-gegevens">
				<h2 id="nx-p-gegevens">Mijn gegevens</h2>
				<?php echo self::notice( 'password' ); // phpcs:ignore ?>
				<?php echo self::render_profile( $user, $org ); // phpcs:ignore ?>
			</section>

			<section class="nx-portal__section nx-portal__section--contact" id="contact" aria-labelledby="nx-p-contact">
				<h2 id="nx-p-contact">Vraag of contact</h2>
				<?php echo self::notice( 'portal_question' ); // phpcs:ignore ?>
				<div class="nx-portal__contact">
					<div>
						<p>Heb je een vraag over je traject, een document of een afspraak? Stel hem hier, dan zien we meteen bij welke organisatie hij hoort.</p>
						<p><a class="nx-btn nx-btn--primary" href="mailto:info@nexr.nl">Mail ons</a> <a class="nx-btn nx-btn--ghost" href="tel:+31851307956">Bel 085 130 79 56</a></p>
					</div>
					<form class="nx-portal__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php echo self::hidden( 'portal_question' ); // phpcs:ignore ?>
						<p class="nx-portal__field"><label for="nx-p-onderwerp">Onderwerp</label><input type="text" id="nx-p-onderwerp" name="onderwerp" maxlength="160"></p>
						<p class="nx-portal__field"><label for="nx-p-bericht">Je vraag <span aria-hidden="true">*</span></label><textarea id="nx-p-bericht" name="bericht" rows="4" maxlength="3000" required aria-required="true"></textarea></p>
						<button type="submit" class="nx-btn nx-btn--primary">Verstuur je vraag</button>
					</form>
				</div>
			</section>
			<p class="nx-portal__privacy">Wat je hier verstuurt, bewaren we bij je account, zodat NexR het kan opvolgen. We gebruiken het nergens anders voor. Lees meer in de <a href="<?php echo esc_url( nexr_page_url( 'page_privacy', home_url( '/privacyverklaring/' ) ) ); ?>">privacyverklaring</a>.</p>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	private static function render_login(): string {
		$contact = nexr_page_url( 'page_contact', home_url( '/contact/' ) );
		$form    = wp_login_form( [
			'echo'           => false,
			'redirect'       => self::url(),
			'form_id'        => 'nx-portal-login',
			'label_username' => 'E-mailadres of gebruikersnaam',
			'label_password' => 'Wachtwoord',
			'label_remember' => 'Ingelogd blijven',
			'label_log_in'   => 'Inloggen',
			'remember'       => true,
		] );
		$form = str_replace( 'class="button button-primary"', 'class="nx-btn nx-btn--primary"', $form );
		return '<div class="nx-portal nx-portal--login"><div class="nx-portal__login">'
			. '<h2>Inloggen</h2><p>Log in met het account dat je van NexR hebt gekregen.</p>' . $form
			. '<p class="nx-portal__small"><a href="' . esc_url( wp_lostpassword_url( self::url() ) ) . '">Wachtwoord vergeten?</a></p>'
			. '<p class="nx-portal__small nx-portal__muted">Na het inloggen zetten we alleen een noodzakelijke cookie om je ingelogd te houden. Na 8 uur (of 14 dagen met "Ingelogd blijven") log je opnieuw in.</p></div>'
			. '<div class="nx-portal__login-aside"><h2>Nog geen toegang?</h2><p>Het klantenportaal is er voor organisaties met wie NexR samenwerkt. Je vindt er je rapporten, boekjes, verslagen en planning, en je meldt je er aan voor trainingen.</p><p><a class="nx-btn nx-btn--ghost" href="' . esc_url( $contact ) . '">Plan een kennismaking</a></p></div></div>';
	}

	private static function change_password( WP_User $user ): void {
		$current = (string) wp_unslash( $_POST['huidig'] ?? '' ); // phpcs:ignore
		$new     = (string) wp_unslash( $_POST['nieuw'] ?? '' ); // phpcs:ignore
		$again   = (string) wp_unslash( $_POST['nieuw2'] ?? '' ); // phpcs:ignore
		if ( ! wp_check_password( $current, $user->user_pass, $user->ID ) ) {
			self::back( 'password', 'pw_wrong', 'gegevens' );
		}
		if ( $new !== $again ) {
			self::back( 'password', 'pw_match', 'gegevens' );
		}
		if ( class_exists( 'Nexr_Login_Security' ) && Nexr_Login_Security::password_problem( $new, $user ) ) {
			self::back( 'password', 'pw_weak', 'gegevens' );
		}
		wp_set_password( $new, $user->ID );
		WP_Session_Tokens::get_instance( $user->ID )->destroy_all(); // Overal uitloggen, daarna opnieuw inloggen op dit apparaat.
		wp_set_auth_cookie( $user->ID, false );
		self::back( 'password', 'pw_ok', 'gegevens' );
	}

	private static function render_requests( WP_User $user ): string {
		$subs = get_posts( [
			'post_type'      => 'nexr_submission',
			'post_status'    => 'private',
			'posts_per_page' => 30,
			'meta_query'     => [ [ 'key' => 'nexr_user_id', 'value' => (int) $user->ID ] ], // phpcs:ignore
		] );
		if ( ! $subs ) {
			return '<p class="nx-portal__empty">Je hebt nog geen aanmeldingen, bestellingen of vragen verstuurd.</p>';
		}
		$defs = Nexr_Forms::definitions();
		$out  = '<ul class="nx-portal__requests" role="list">';
		foreach ( $subs as $s ) {
			$type   = (string) get_post_meta( $s->ID, 'nexr_type', true );
			$status = (string) get_post_meta( $s->ID, 'nexr_status', true );
			$f      = (array) get_post_meta( $s->ID, 'nexr_fields', true );
			$what   = match ( $type ) {
				'training' => trim( ($f['training'] ?? '') . ', ' . ($f['datum'] ?? ''), ', ' ),
				'merch'    => str_replace( "
", ', ', (string) ( $f['bestelling'] ?? '' ) ),
				default    => (string) ( $f['onderwerp'] ?? '' ),
			};
			$out .= '<li><div><p class="nx-portal__tag">' . esc_html( $defs[ $type ]['label'] ?? 'Aanvraag' ) . '</p>'
				. ( $what ? '<p>' . esc_html( $what ) . '</p>' : '' )
				. '<p class="nx-portal__meta">Verstuurd op ' . esc_html( wp_date( 'j F Y', strtotime( $s->post_date_gmt . ' UTC' ) ) ) . '</p>'
				. self::render_answers( $s->ID ) . '</div>'
				. '<p class="nx-portal__status nx-portal__status--' . esc_attr( $status ) . '"><span class="screen-reader-text">Status: </span>' . esc_html( Nexr_Forms::statuses( $type )[ $status ] ?? $status ) . '</p></li>';
		}
		return $out . '</ul>';
	}

	private static function render_answers( int $id ): string {
		$out = '';
		foreach ( array_filter( (array) get_post_meta( $id, Nexr_Admin_Extra::ANSWERS, true ) ) as $a ) {
			$out .= '<div class="nx-portal__answer"><p class="nx-portal__answer-head">Antwoord van NexR · ' . esc_html( wp_date( 'j F Y', (int) ( $a['t'] ?? 0 ) ) ) . '</p>' . wpautop( esc_html( (string) ( $a['text'] ?? '' ) ) ) . '</div>';
		}
		return $out;
	}

	private static function render_profile( WP_User $user, string $org ): string {
		$out = '<div class="nx-portal__profile"><dl class="nx-portal__dl-list">'
			. '<dt>Naam</dt><dd>' . esc_html( $user->display_name ) . '</dd>'
			. '<dt>Organisatie</dt><dd>' . esc_html( $org ?: '–' ) . '</dd>'
			. '<dt>E-mailadres</dt><dd>' . esc_html( $user->user_email ) . '</dd>'
			. '<dt>Gebruikersnaam</dt><dd>' . esc_html( $user->user_login ) . '</dd></dl>'
			. '<p class="nx-portal__meta">Klopt er iets niet? <a href="#contact">Laat het ons weten</a>, dan passen wij het aan.</p></div>';
		$out .= '<form class="nx-portal__form nx-portal__password" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . self::hidden( 'password' )
			. '<h3>Wachtwoord wijzigen</h3>'
			. '<input type="text" name="username" value="' . esc_attr( $user->user_login ) . '" autocomplete="username" hidden>'
			. '<p class="nx-portal__field"><label for="nx-p-pw0">Huidig wachtwoord</label><input type="password" id="nx-p-pw0" name="huidig" required autocomplete="current-password"></p>'
			. '<p class="nx-portal__field"><label for="nx-p-pw1">Nieuw wachtwoord</label><input type="password" id="nx-p-pw1" name="nieuw" required minlength="12" autocomplete="new-password" aria-describedby="nx-p-pwhelp"></p>'
			. '<p class="nx-portal__field"><label for="nx-p-pw2">Herhaal nieuw wachtwoord</label><input type="password" id="nx-p-pw2" name="nieuw2" required minlength="12" autocomplete="new-password"></p>'
			. '<p class="nx-portal__meta" id="nx-p-pwhelp">Minimaal 12 tekens, zonder je naam of e-mailadres. Een zin van een paar woorden werkt goed.</p>'
			. '<button type="submit" class="nx-btn nx-btn--primary">Wachtwoord wijzigen</button></form>';
		return '<div class="nx-portal__account">' . $out . '</div>';
	}

	private static function hidden( string $what ): string {
		return '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="nx_what" value="' . esc_attr( $what ) . '">' . wp_nonce_field( 'nexr_portal_' . $what, 'nx_nonce', true, false );
	}

	private static function render_docs( array $docs ): string {
		if ( ! $docs ) {
			return '<p class="nx-portal__empty">Er staat nog geen materiaal voor je klaar. Zodra NexR iets deelt, vind je het hier.</p>';
		}
		$out = '<ul class="nx-portal__docs" role="list">';
		foreach ( $docs as $p ) {
			$kind  = (string) get_post_meta( $p->ID, 'nexr_kind', true );
			$date  = (string) get_post_meta( $p->ID, 'nexr_date', true );
			$shown = $date ? wp_date( 'j F Y', strtotime( $date . ' 12:00' ) ) : wp_date( 'j F Y', strtotime( $p->post_date ) );
			$path  = self::file_path( $p->ID );
			$ext   = $path ? strtoupper( pathinfo( $path, PATHINFO_EXTENSION ) ) : '';
			$out  .= '<li class="nx-portal__doc nx-portal__doc--' . esc_attr( $kind ) . '">'
				. '<span class="nx-portal__tag">' . esc_html( self::KINDS[ $kind ] ?? 'Document' ) . '</span>'
				. '<h3>' . esc_html( get_the_title( $p ) ) . '</h3>'
				. '<p class="nx-portal__meta">' . esc_html( $shown ) . ( $ext ? ' · ' . esc_html( $ext ) . ', ' . esc_html( size_format( filesize( $path ) ) ) : '' ) . '</p>'
				. ( $p->post_excerpt ? '<p>' . esc_html( $p->post_excerpt ) . '</p>' : '' )
				. ( $path ? '<a class="nx-portal__dl" href="' . esc_url( self::download_url( $p->ID ) ) . '">Openen<span class="screen-reader-text">: ' . esc_html( get_the_title( $p ) ) . '</span></a>' : '<p class="nx-portal__meta">Bestand volgt.</p>' )
				. '</li>';
		}
		return $out . '</ul>';
	}

	private static function render_planning( array $plan ): string {
		$today    = wp_date( 'Y-m-d' );
		$upcoming = array_filter( $plan, static fn( $p ) => (string) get_post_meta( $p->ID, 'nexr_date', true ) >= $today );
		usort( $upcoming, static fn( $a, $b ) => strcmp( (string) get_post_meta( $a->ID, 'nexr_date', true ), (string) get_post_meta( $b->ID, 'nexr_date', true ) ) );
		if ( ! $upcoming ) {
			return '<p class="nx-portal__empty">Er staan geen afspraken gepland.</p>';
		}
		$out = '<ol class="nx-portal__plan" role="list">';
		foreach ( $upcoming as $p ) {
			$ts    = strtotime( get_post_meta( $p->ID, 'nexr_date', true ) . ' 12:00' );
			$time  = (string) get_post_meta( $p->ID, 'nexr_time', true );
			$place = (string) get_post_meta( $p->ID, 'nexr_place', true );
			$out  .= '<li class="nx-portal__event"><p class="nx-portal__date" aria-hidden="true"><span>' . esc_html( wp_date( 'j', $ts ) ) . '</span>' . esc_html( wp_date( 'M', $ts ) ) . '</p>'
				. '<div><h3>' . esc_html( get_the_title( $p ) ) . '</h3>'
				. '<p class="nx-portal__meta"><span class="screen-reader-text">Datum: </span>' . esc_html( wp_date( 'l j F Y', $ts ) ) . ( $time ? ' · ' . esc_html( $time ) : '' ) . ( $place ? ' · ' . esc_html( $place ) : '' ) . '</p>'
				. ( $p->post_excerpt ? '<p>' . esc_html( $p->post_excerpt ) . '</p>' : '' )
				. ( self::file_path( $p->ID ) ? '<a class="nx-portal__dl" href="' . esc_url( self::download_url( $p->ID ) ) . '">Bijlage openen</a>' : '' )
				. '</div></li>';
		}
		return $out . '</ol>';
	}

	/** "Nog 4 plekken" of "Vol: wachtlijst"; niets als er geen maximum is. */
	private static function places_label( ?int $left ): string {
		if ( null === $left ) {
			return '';
		}
		if ( 0 === $left ) {
			return '<span class="nx-places is-full">Vol: aanmelden voor de wachtlijst</span>';
		}
		return '<span class="nx-places' . ( $left <= 3 ? ' is-low' : '' ) . '">Nog ' . $left . ' ' . ( 1 === $left ? 'plek' : 'plekken' ) . '</span>';
	}

	/** Komende data als losse onderdelen, voor de weergave. */
	public static function session_parts( int $training_id ): array {
		$out = [];
		foreach ( preg_split( '/\R/', (string) get_post_meta( $training_id, 'nexr_sessions', true ) ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $parts[0] ?? '' ) || strtotime( $parts[0] . ' 23:59' ) < time() ) {
				continue;
			}
			$ts = strtotime( $parts[0] . ' 12:00' );
			$out[ md5( $line ) ] = [
				'day'     => wp_date( 'j', $ts ),
				'month'   => wp_date( 'M', $ts ),
				'weekday' => wp_date( 'l', $ts ),
				'date'    => wp_date( 'j F Y', $ts ),
				'time'    => $parts[1] ?? '',
				'place'   => $parts[2] ?? '',
				'left'    => Nexr_Admin_Extra::places_left( $training_id, md5( $line ) ),
			];
		}
		return $out;
	}

	private static function render_trainings(): string {
		$trainings = self::trainings();
		if ( ! $trainings ) {
			return '<p class="nx-portal__empty">Er staan op dit moment geen trainingen open.</p>';
		}
		$user  = wp_get_current_user();
		$out   = '<div class="nx-portal__trainings">';
		$forms = '';
		foreach ( $trainings as $t ) {
			$sessions = self::session_parts( $t->ID );
			$duration = (string) get_post_meta( $t->ID, 'nexr_duration', true );
			$id       = 'training-' . $t->ID;
			$mode     = (string) get_post_meta( $t->ID, 'nexr_mode', true ) ?: 'signup';
			$price    = (string) get_post_meta( $t->ID, 'nexr_price_note', true );
			$title    = get_the_title( $t );
			$free     = 0 === strcasecmp( $price, 'gratis' );
			$dlg      = $id . '-dialog';

			// Kaart.
			$out .= '<article class="nx-tcard' . ( 'contact' === $mode ? ' nx-tcard--contact' : '' ) . '" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id ) . '-t">'
				. '<div class="nx-tcard__top">'
				. ( $price ? '<span class="nx-tcard__badge' . ( $free ? ' is-free' : '' ) . '">' . esc_html( $price ) . '</span>' : '' )
				. ( $duration ? '<span class="nx-tcard__dur">' . esc_html( $duration ) . '</span>' : '' )
				. '</div>'
				. '<h3 class="nx-tcard__title" id="' . esc_attr( $id ) . '-t">' . esc_html( $title ) . '</h3>'
				. ( $t->post_excerpt ? '<p class="nx-tcard__text">' . esc_html( $t->post_excerpt ) . '</p>' : '' )
				. ( trim( $t->post_content ) ? '<details class="nx-portal__more"><summary>Meer over deze training</summary>' . wp_kses_post( wpautop( $t->post_content ) ) . '</details>' : '' );

			if ( 'contact' === $mode ) {
				$out .= '<div class="nx-tcard__dates"><p class="nx-tcard__label">Data</p><p class="nx-tcard__none">In overleg, op een moment dat jullie uitkomt.</p></div>';
			} elseif ( $sessions ) {
				$out .= '<div class="nx-tcard__dates"><p class="nx-tcard__label">Eerstvolgende data</p><ul class="nx-tcard__list" role="list">';
				foreach ( array_slice( $sessions, 0, 3 ) as $s ) {
					$out .= '<li><span class="nx-tcard__cal" aria-hidden="true"><b>' . esc_html( $s['day'] ) . '</b>' . esc_html( $s['month'] ) . '</span><span><strong>' . esc_html( ucfirst( $s['weekday'] ) . ' ' . $s['date'] ) . '</strong><small>' . esc_html( implode( ' · ', array_filter( [ $s['time'], $s['place'] ] ) ) ) . '</small>' . self::places_label( $s['left'] ) . '</span></li>';
				}
				$out .= '</ul></div>';
			} else {
				$out .= '<div class="nx-tcard__dates"><p class="nx-tcard__label">Data</p><p class="nx-tcard__none">Nog geen nieuwe data gepland.</p></div>';
			}

			$button = 'contact' === $mode || ! $sessions ? 'Interesse doorgeven' : 'Aanmelden';
			$out   .= '<div class="nx-tcard__foot"><button type="button" class="nx-btn nx-btn--primary" data-nx-open="' . esc_attr( $dlg ) . '" aria-haspopup="dialog">' . esc_html( $button ) . '<span class="screen-reader-text"> voor ' . esc_html( $title ) . '</span></button></div></article>';

			// Formulier in een venster.
			$head = '<header class="nx-dlg__head"><div><p class="nx-dlg__eyebrow">' . esc_html( $button ) . '</p><h2 class="nx-dlg__title" id="' . esc_attr( $dlg ) . '-t">' . esc_html( $title ) . '</h2>'
				. ( $duration || $price ? '<p class="nx-dlg__meta">' . esc_html( implode( ' · ', array_filter( [ $duration, $price ] ) ) ) . '</p>' : '' )
				. '</div><button type="button" class="nx-dlg__close" data-nx-close aria-label="Sluiten">&times;</button></header>';
			$who  = '<p class="nx-dlg__who">Je meldt je aan als <strong>' . esc_html( $user->display_name ) . '</strong>' . ( get_user_meta( $user->ID, 'nexr_org', true ) ? ' (' . esc_html( (string) get_user_meta( $user->ID, 'nexr_org', true ) ) . ')' : '' ) . '. De bevestiging gaat naar ' . esc_html( $user->user_email ) . '.</p>';

			if ( 'contact' === $mode || ! $sessions ) {
				$forms .= '<dialog class="nx-dlg" id="' . esc_attr( $dlg ) . '" aria-labelledby="' . esc_attr( $dlg ) . '-t"><form class="nx-dlg__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . self::hidden( 'portal_question' )
					. '<input type="hidden" name="interesse" value="' . (int) $t->ID . '">' . $head
					. '<div class="nx-dlg__body"><p>' . ( 'contact' === $mode ? 'Geef je interesse door. We nemen contact met je op om de mogelijkheden, de planning en de kosten te bespreken.' : 'Er zijn nog geen nieuwe data. Geef je interesse door, dan laten we het je weten zodra er een datum is.' ) . '</p>'
					. '<p class="nx-portal__field"><label for="' . esc_attr( $dlg ) . '-msg">Wil je iets meegeven? <span class="nx-dlg__opt">(optioneel)</span></label><textarea id="' . esc_attr( $dlg ) . '-msg" name="bericht" rows="3" maxlength="3000" placeholder="Bijv. met hoeveel mensen, of welke periode jullie uitkomt"></textarea></p>'
					. $who . '</div>'
					. '<footer class="nx-dlg__foot"><button type="button" class="nx-btn nx-btn--ghost" data-nx-close>Annuleren</button><button type="submit" class="nx-btn nx-btn--primary">Interesse versturen</button></footer></form></dialog>';
				continue;
			}

			$opts = '';
			foreach ( $sessions as $key => $s ) {
				$opts .= '<label class="nx-dlg__date"><input type="radio" name="sessie" value="' . esc_attr( $key ) . '" required>'
					. '<span class="nx-dlg__cal" aria-hidden="true"><b>' . esc_html( $s['day'] ) . '</b>' . esc_html( $s['month'] ) . '</span>'
					. '<span class="nx-dlg__when"><strong>' . esc_html( ucfirst( $s['weekday'] ) . ' ' . $s['date'] ) . '</strong><small>' . esc_html( implode( ' · ', array_filter( [ $s['time'], $s['place'] ] ) ) ) . '</small>' . self::places_label( $s['left'] ) . '</span>'
					. '<span class="nx-dlg__check" aria-hidden="true"></span></label>';
			}
			$forms .= '<dialog class="nx-dlg" id="' . esc_attr( $dlg ) . '" aria-labelledby="' . esc_attr( $dlg ) . '-t"><form class="nx-dlg__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . self::hidden( 'training' )
				. '<input type="hidden" name="training" value="' . (int) $t->ID . '">' . $head
				. '<div class="nx-dlg__body">'
				. '<fieldset class="nx-dlg__set"><legend>1. Kies een datum</legend><div class="nx-dlg__dates">' . $opts . '</div></fieldset>'
				. '<fieldset class="nx-dlg__set"><legend>2. Met hoeveel personen?</legend><div class="nx-dlg__stepper"><button type="button" data-nx-step="-1" aria-label="Eén persoon minder">&minus;</button>'
				. '<label class="screen-reader-text" for="' . esc_attr( $dlg ) . '-n">Aantal deelnemers</label><input type="number" id="' . esc_attr( $dlg ) . '-n" name="deelnemers" min="1" max="20" value="1" inputmode="numeric">'
				. '<button type="button" data-nx-step="1" aria-label="Eén persoon meer">+</button><span class="nx-dlg__unit">deelnemer(s)</span></div>'
				. '<p class="nx-portal__field nx-dlg__names"><label for="' . esc_attr( $dlg ) . '-namen">Namen van de deelnemers <span class="nx-dlg__opt">(optioneel)</span></label><textarea id="' . esc_attr( $dlg ) . '-namen" name="namen" rows="2" maxlength="2000" placeholder="Eén naam per regel"></textarea></p></fieldset>'
				. '<details class="nx-dlg__extra"><summary>Opmerking toevoegen</summary><p class="nx-portal__field"><label class="screen-reader-text" for="' . esc_attr( $dlg ) . '-opm">Opmerking</label><textarea id="' . esc_attr( $dlg ) . '-opm" name="opmerking" rows="2" maxlength="2000" placeholder="Bijv. dieetwensen of toegankelijkheid"></textarea></p></details>'
				. $who . '</div>'
				. '<footer class="nx-dlg__foot"><button type="button" class="nx-btn nx-btn--ghost" data-nx-close>Annuleren</button><button type="submit" class="nx-btn nx-btn--primary">Aanmelding versturen</button></footer></form></dialog>';
		}
		$out .= '</div>' . $forms;
		$out .= <<<'JS'
<script>
(function () {
	if (window.nxPortalDialogs) { return; }
	window.nxPortalDialogs = true;
	var last = null;
	document.addEventListener('click', function (e) {
		var open = e.target.closest('[data-nx-open]');
		if (open) {
			var d = document.getElementById(open.getAttribute('data-nx-open'));
			if (d && d.showModal) { last = open; d.showModal(); var f = d.querySelector('input[type=radio], textarea'); if (f) { f.focus(); } e.preventDefault(); }
			return;
		}
		var close = e.target.closest('[data-nx-close]');
		if (close) { var dc = close.closest('dialog'); if (dc) { dc.close(); } return; }
		if (e.target.matches && e.target.matches('dialog.nx-dlg')) { e.target.close(); } // klik naast het venster
		var step = e.target.closest('[data-nx-step]');
		if (step) {
			var input = step.parentNode.querySelector('input[type=number]');
			var v = Math.min(20, Math.max(1, (parseInt(input.value, 10) || 1) + parseInt(step.getAttribute('data-nx-step'), 10)));
			input.value = v;
		}
	});
	document.addEventListener('close', function (e) { if (e.target.matches && e.target.matches('dialog.nx-dlg') && last) { last.focus(); } }, true);
})();
</script>
JS;
		return $out;
	}

	private static function render_merch(): string {
		$products = self::products();
		if ( ! $products ) {
			return '<p class="nx-portal__empty">Er is op dit moment geen merch beschikbaar.</p>';
		}
		$out = '<form class="nx-portal__form nx-portal__shop" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . self::hidden( 'merch' ) . '<ul class="nx-portal__products" role="list">';
		foreach ( $products as $p ) {
			$max     = (int) ( get_post_meta( $p->ID, 'nexr_max', true ) ?: 10 );
			$price   = (string) get_post_meta( $p->ID, 'nexr_price', true );
			$soldout = (bool) get_post_meta( $p->ID, 'nexr_soldout', true );
			$fid     = 'nx-p-q-' . $p->ID;
			$img     = has_post_thumbnail( $p ) ? get_the_post_thumbnail( $p, 'medium', [ 'alt' => '', 'loading' => 'lazy' ] ) : '<span class="nx-portal__noimg" aria-hidden="true">' . nexr_optimum_icon( 'strategie' ) . '</span>';
			$out    .= '<li class="nx-portal__product' . ( $soldout ? ' is-soldout' : '' ) . '"><div class="nx-portal__pimg">' . $img . '</div>'
				. '<h3>' . esc_html( get_the_title( $p ) ) . '</h3>'
				. ( $p->post_excerpt ? '<p>' . esc_html( $p->post_excerpt ) . '</p>' : '' )
				. ( $price ? '<p class="nx-portal__price">' . esc_html( $price ) . '</p>' : '' )
				. ( $soldout ? '<p class="nx-portal__meta">Tijdelijk niet leverbaar</p>' : '<p class="nx-portal__field nx-portal__field--small"><label for="' . esc_attr( $fid ) . '">Aantal</label><input type="number" id="' . esc_attr( $fid ) . '" name="aantal[' . (int) $p->ID . ']" min="0" max="' . $max . '" value="0" inputmode="numeric"></p>' )
				. '</li>';
		}
		$out .= '</ul><div class="nx-portal__shop-foot">'
			. '<p class="nx-portal__field"><label for="nx-p-adres">Bezorgadres <span aria-hidden="true">*</span></label><textarea id="nx-p-adres" name="adres" rows="3" maxlength="600" required aria-required="true" autocomplete="street-address"></textarea></p>'
			. '<p class="nx-portal__field"><label for="nx-p-merch-opm">Opmerking</label><textarea id="nx-p-merch-opm" name="opmerking" rows="3" maxlength="2000"></textarea></p>'
			. '<button type="submit" class="nx-btn nx-btn--primary">Bestelling aanvragen</button></div></form>';
		return $out;
	}
}
