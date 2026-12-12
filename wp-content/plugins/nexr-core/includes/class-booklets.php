<?php
defined( 'ABSPATH' ) || exit;

/**
 * Boekjes: veilige levering na aanvraag.
 *
 * - PDF's staan in een privémap BUITEN de webroot (standaard: map naast de WordPress-installatie,
 *   te wijzigen met de constante NEXR_PRIVATE_DIR in wp-config.php). Ze hebben dus geen publieke URL.
 * - Elke aanvraag krijgt een willekeurig token (192 bit). Alleen de SHA-256-hash staat in de database.
 * - De link verloopt na X dagen en werkt maximaal Y keer (instelbaar).
 */
class Nexr_Booklets {

	const QUERY_VAR = 'nexr_dl';

	public static function init(): void {
		add_action( 'init', [ __CLASS__, 'add_rewrite' ] );
		add_filter( 'query_vars', static fn( $v ) => array_merge( $v, [ self::QUERY_VAR ] ) );
		add_action( 'template_redirect', [ __CLASS__, 'maybe_download' ], 0 );
		add_action( 'add_meta_boxes_nexr_booklet', [ __CLASS__, 'meta_box' ] );
		add_action( 'post_edit_form_tag', [ __CLASS__, 'form_enctype' ] );
		add_action( 'save_post_nexr_booklet', [ __CLASS__, 'save' ], 10, 2 );
		add_action( 'before_delete_post', [ __CLASS__, 'delete_file_with_post' ] );
		add_filter( 'manage_nexr_booklet_posts_columns', [ __CLASS__, 'columns' ] );
		add_action( 'manage_nexr_booklet_posts_custom_column', [ __CLASS__, 'column' ], 10, 2 );
		add_action( 'admin_notices', static function () {
			$key = 'nexr_booklet_err_' . get_current_user_id();
			$msg = get_transient( $key );
			if ( $msg ) {
				delete_transient( $key );
				echo '<div class="notice notice-error"><p>' . esc_html( $msg ) . '</p></div>';
			}
		} );
	}

	public static function add_rewrite(): void {
		add_rewrite_rule( '^download/([A-Za-z0-9]{40,64})/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	public static function private_dir(): string {
		$base = defined( 'NEXR_PRIVATE_DIR' ) ? NEXR_PRIVATE_DIR : dirname( untrailingslashit( ABSPATH ) ) . '/nexr-private';
		return trailingslashit( wp_normalize_path( $base ) ) . 'booklets';
	}

	public static function ensure_private_dir(): bool {
		$dir = self::private_dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		// Extra slot op de deur, voor het geval de map toch in de webroot staat.
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			@file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			@file_put_contents( $dir . '/index.php', "<?php // Silence.\n" ); // phpcs:ignore
		}
		if ( ! file_exists( $dir . '/web.config' ) ) {
			@file_put_contents( $dir . '/web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' ); // phpcs:ignore
		}
		return true;
	}

	public static function file_path( int $booklet_id ): string {
		$file = (string) get_post_meta( $booklet_id, 'nexr_booklet_file', true );
		if ( '' === $file || str_contains( $file, '/' ) || str_contains( $file, '\\' ) || str_contains( $file, '..' ) ) {
			return '';
		}
		$path = self::private_dir() . '/' . $file;
		return is_readable( $path ) ? $path : '';
	}

	/** Gepubliceerde boekjes mét bestand: [id => titel]. */
	public static function available(): array {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache = [];
		$posts = get_posts( [
			'post_type'      => 'nexr_booklet',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'orderby'        => [ 'menu_order' => 'ASC', 'title' => 'ASC' ],
		] );
		foreach ( $posts as $p ) {
			if ( self::file_path( $p->ID ) ) {
				$cache[ $p->ID ] = get_the_title( $p );
			}
		}
		return $cache;
	}

	/**
	 * Maak een persoonlijke downloadlink en mail die.
	 * @return array{title:string,url:string,show:bool,sent:bool}
	 */
	public static function issue( int $sub_id, int $booklet_id, string $email, string $first_name ): array {
		$token   = bin2hex( random_bytes( 24 ) ); // 48 tekens
		$days    = (int) nexr_setting( 'booklet_link_days', 7 );
		$max     = (int) nexr_setting( 'booklet_max_downloads', 5 );
		$expires = time() + $days * DAY_IN_SECONDS;

		update_post_meta( $sub_id, 'nexr_booklet_id', $booklet_id );
		update_post_meta( $sub_id, 'nexr_token_hash', hash( 'sha256', $token ) );
		update_post_meta( $sub_id, 'nexr_token_expires', $expires );
		update_post_meta( $sub_id, 'nexr_downloads', 0 );

		$url   = self::download_url( $token );
		$title = get_the_title( $booklet_id );
		$hi    = $first_name ? 'Hoi ' . $first_name . ',' : 'Hoi,';
		$until = wp_date( 'j F Y', $expires );

		$sent = Nexr_Mailer::send(
			$email,
			'Je boekje van NexR: ' . $title,
			"{$hi}\n\nBedankt voor je aanvraag. Via deze persoonlijke link download je het boekje \"{$title}\":\n\n{$url}\n\nDe link werkt tot en met {$until} en maximaal {$max} keer. Deel hem liever niet; vraag het boekje gerust opnieuw aan als de link is verlopen.\n\nVeel leesplezier!\nTeam NexR"
		);

		return [
			'title' => $title,
			'url'   => $url,
			'show'  => Nexr_Mailer::is_test_mode() || (bool) nexr_setting( 'booklet_show_link_on_thanks', 0 ),
			'sent'  => $sent,
		];
	}

	public static function download_url( string $token ): string {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/download/' . $token . '/' );
		}
		return add_query_arg( self::QUERY_VAR, $token, home_url( '/' ) );
	}

	public static function maybe_download(): void {
		$token = (string) get_query_var( self::QUERY_VAR );
		if ( '' === $token ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );

		if ( ! preg_match( '/^[A-Za-z0-9]{40,64}$/', $token ) ) {
			self::deny( 'Deze downloadlink is ongeldig.' );
		}
		$subs = get_posts( [
			'post_type'      => 'nexr_submission',
			'post_status'    => 'private',
			'posts_per_page' => 1,
			'meta_key'       => 'nexr_token_hash', // phpcs:ignore
			'meta_value'     => hash( 'sha256', $token ), // phpcs:ignore
			'fields'         => 'ids',
			'no_found_rows'  => true,
		] );
		if ( ! $subs ) {
			self::deny( 'Deze downloadlink is ongeldig of verlopen.' );
		}
		$sub_id  = (int) $subs[0];
		$expires = (int) get_post_meta( $sub_id, 'nexr_token_expires', true );
		$count   = (int) get_post_meta( $sub_id, 'nexr_downloads', true );
		$max     = (int) nexr_setting( 'booklet_max_downloads', 5 );
		if ( time() > $expires ) {
			self::deny( 'Deze downloadlink is verlopen.' );
		}
		if ( $count >= $max ) {
			self::deny( 'Deze downloadlink is al het maximale aantal keren gebruikt.' );
		}
		$booklet_id = (int) get_post_meta( $sub_id, 'nexr_booklet_id', true );
		$path       = self::file_path( $booklet_id );
		if ( ! $path ) {
			self::deny( 'Dit boekje is op dit moment niet beschikbaar. Neem gerust contact met ons op.' );
		}

		update_post_meta( $sub_id, 'nexr_downloads', $count + 1 );
		if ( 'new' === get_post_meta( $sub_id, 'nexr_status', true ) ) {
			update_post_meta( $sub_id, 'nexr_status', 'downloaded' );
		}

		$name = sanitize_file_name( sanitize_title( get_the_title( $booklet_id ) ) . '.pdf' );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore
		exit;
	}

	private static function deny( string $msg ): void {
		$page = (int) get_option( 'nexr_booklets_page_id' );
		$link = $page ? get_permalink( $page ) : home_url( '/downloads/' );
		wp_die(
			'<h1>Link werkt niet (meer)</h1><p>' . esc_html( $msg ) . '</p><p><a href="' . esc_url( $link ) . '">Vraag het boekje opnieuw aan</a> of ga naar de <a href="' . esc_url( home_url( '/' ) ) . '">homepage</a>.</p>',
			'Downloadlink werkt niet',
			[ 'response' => 410 ]
		);
	}

	/* ---------------------------------------------------------------------
	 * Beheer: PDF uploaden naar de privémap
	 * ------------------------------------------------------------------- */

	public static function form_enctype( WP_Post $post ): void {
		if ( 'nexr_booklet' === $post->post_type ) {
			echo ' enctype="multipart/form-data"';
		}
	}

	public static function meta_box(): void {
		add_meta_box( 'nexr_booklet_file', 'PDF-bestand (beveiligd)', [ __CLASS__, 'render_box' ], 'nexr_booklet', 'normal', 'high' );
	}

	public static function render_box( WP_Post $post ): void {
		wp_nonce_field( 'nexr_booklet_save', 'nexr_booklet_nonce' );
		$path = self::file_path( $post->ID );
		if ( $path ) {
			printf( '<p>Huidig bestand: <strong>%s</strong> (%s)</p>', esc_html( (string) get_post_meta( $post->ID, 'nexr_booklet_original', true ) ?: basename( $path ) ), esc_html( size_format( filesize( $path ) ) ) );
		} else {
			echo '<p><strong>Nog geen bestand.</strong> Zonder bestand verschijnt dit boekje niet in het aanvraagformulier.</p>';
		}
		echo '<p><label for="nexr_booklet_upload">' . ( $path ? 'Vervangen door nieuwe PDF' : 'PDF uploaden' ) . '</label><br><input type="file" id="nexr_booklet_upload" name="nexr_booklet_upload" accept="application/pdf,.pdf"></p>';
		echo '<p class="description">Het bestand wordt opgeslagen buiten de publieke map van de website en is alleen te downloaden via de persoonlijke link uit de e-mail. Upload het boekje dus <em>niet</em> via de Mediabibliotheek. Gebruik de samenvatting voor de korte omschrijving en de uitgelichte afbeelding voor de cover.</p>';
	}

	public static function save( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['nexr_booklet_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nexr_booklet_nonce'] ), 'nexr_booklet_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( empty( $_FILES['nexr_booklet_upload']['tmp_name'] ) || ! is_uploaded_file( $_FILES['nexr_booklet_upload']['tmp_name'] ) ) {
			return;
		}
		$file  = $_FILES['nexr_booklet_upload']; // phpcs:ignore
		$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], [ 'pdf' => 'application/pdf' ] );
		if ( 'pdf' !== $check['ext'] || $file['size'] > 50 * MB_IN_BYTES ) {
			set_transient( 'nexr_booklet_err_' . get_current_user_id(), 'Alleen PDF-bestanden tot 50 MB zijn toegestaan.', 60 );
			return;
		}
		self::store_file( $post_id, $file['tmp_name'], sanitize_file_name( $file['name'] ), true );
	}

	/** Bestand in de privémap zetten (ook gebruikt door het seed-script). */
	public static function store_file( int $post_id, string $source, string $original_name, bool $is_upload = false ): bool {
		if ( ! self::ensure_private_dir() ) {
			return false;
		}
		$target_name = wp_generate_password( 16, false, false ) . '-' . sanitize_file_name( $original_name );
		$target      = self::private_dir() . '/' . $target_name;
		$ok          = $is_upload ? move_uploaded_file( $source, $target ) : copy( $source, $target );
		if ( ! $ok ) {
			return false;
		}
		$old = self::file_path( $post_id );
		if ( $old ) {
			wp_delete_file( $old );
		}
		update_post_meta( $post_id, 'nexr_booklet_file', $target_name );
		update_post_meta( $post_id, 'nexr_booklet_original', sanitize_file_name( $original_name ) );
		return true;
	}

	public static function delete_file_with_post( int $post_id ): void {
		if ( 'nexr_booklet' !== get_post_type( $post_id ) ) {
			return;
		}
		$path = self::file_path( $post_id );
		if ( $path ) {
			wp_delete_file( $path );
		}
	}

	public static function columns( array $cols ): array {
		$cols['nexr_file'] = 'Bestand';
		return $cols;
	}

	public static function column( string $col, int $post_id ): void {
		if ( 'nexr_file' === $col ) {
			echo self::file_path( $post_id ) ? '✓ Beschikbaar' : '<span style="color:#b32d2e">Geen bestand</span>';
		}
	}
}
