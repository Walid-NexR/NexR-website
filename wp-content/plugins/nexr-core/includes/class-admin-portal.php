<?php
defined( 'ABSPATH' ) || exit;

/**
 * Beheerdersportaal: één eenvoudige startpagina in WordPress voor NexR.
 *
 * - Menu "NexR" bovenaan, met snelknoppen (artikel toevoegen, aanvragen bekijken, boekje beheren, pagina aanpassen,
 *   klant uitnodigen) en overzichten op basis van ECHTE gegevens uit deze WordPress-installatie.
 * - Bezoekersstatistieken alleen als er een analyticskoppeling bestaat; anders een lege status met uitleg.
 *   Er worden hier geen trackers toegevoegd en geen voorbeeldcijfers getoond.
 * - Eenvoudige weergave: verbergt menu's die beheerders voor dagelijks werk niet nodig hebben (per gebruiker uit te zetten).
 * - Rol "NexR-beheerder": redacteur + aanvragen + website-gegevens + klantaccounts (alleen klanten, nooit beheerders).
 * - Klanten uitnodigen, toegang intrekken en herstellen.
 * - Per artikel de oproep (CTA) onderaan kiezen.
 */
class Nexr_Admin_Portal {

	const SLUG    = 'nexr-start';
	const MANAGER = 'nexr_manager';

	/** Analyticsplugins die we herkennen (alleen herkennen en doorlinken; we lezen of verzinnen geen cijfers). */
	const ANALYTICS = [
		'google-site-kit/google-site-kit.php'                  => [ 'Site Kit by Google (Google Analytics en Search Console)', 'admin.php?page=googlesitekit-dashboard' ],
		'google-analytics-for-wordpress/googleanalytics.php'   => [ 'MonsterInsights (Google Analytics)', 'admin.php?page=monsterinsights_reports' ],
		'independent-analytics/iawp.php'                       => [ 'Independent Analytics', 'admin.php?page=independent-analytics' ],
		'matomo/matomo.php'                                    => [ 'Matomo', 'admin.php?page=matomo-summary' ],
		'jetpack/jetpack.php'                                  => [ 'Jetpack Stats', 'admin.php?page=stats' ],
	];

	public static function init(): void {
		add_action( 'init', [ __CLASS__, 'ensure_role' ] );
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 5 );
		add_action( 'admin_menu', [ __CLASS__, 'simplify_menu' ], 999 );
		add_action( 'admin_post_nexr_admin', [ __CLASS__, 'handle' ] );
		add_filter( 'login_redirect', [ __CLASS__, 'login_redirect' ], 20, 3 );
		add_filter( 'editable_roles', [ __CLASS__, 'editable_roles' ] );
		add_filter( 'map_meta_cap', [ __CLASS__, 'limit_user_management' ], 10, 4 );
		add_action( 'add_meta_boxes_post', [ __CLASS__, 'cta_box' ] );
		add_action( 'save_post_post', [ __CLASS__, 'save_cta' ] );
		add_action( 'admin_bar_menu', [ __CLASS__, 'admin_bar' ], 31 );
		// Het standaard WordPress-dashboard opent in de eenvoudige weergave de NexR-startpagina.
		add_action( 'load-index.php', static function () {
			if ( self::simple_mode() && current_user_can( Nexr_Post_Types::CAP ) ) {
				wp_safe_redirect( self::url() );
				exit;
			}
		} );
	}

	/* ---------------------------------------------------------------------
	 * Rol en rechten
	 * ------------------------------------------------------------------- */

	public static function ensure_role(): void {
		if ( get_role( self::MANAGER ) || ! get_role( 'editor' ) ) {
			return;
		}
		$caps = get_role( 'editor' )->capabilities;
		$caps[ Nexr_Post_Types::CAP ] = true;
		foreach ( [ 'edit_theme_options', 'list_users', 'create_users', 'edit_users', 'promote_users', 'delete_users' ] as $cap ) {
			$caps[ $cap ] = true;
		}
		add_role( self::MANAGER, 'NexR-beheerder', $caps );
	}

	/** Wie geen volledige beheerder is, kan alleen de klantrol toekennen. */
	public static function editable_roles( array $roles ): array {
		if ( current_user_can( 'manage_options' ) ) {
			return $roles;
		}
		if ( current_user_can( Nexr_Post_Types::CAP ) && current_user_can( 'create_users' ) ) {
			return array_intersect_key( $roles, [ Nexr_Portal::ROLE => true ] );
		}
		return $roles;
	}

	/** Een NexR-beheerder mag alleen klantaccounts aanpassen of verwijderen, nooit andere beheerders. */
	public static function limit_user_management( array $caps, string $cap, int $user_id, array $args ): array {
		if ( ! in_array( $cap, [ 'edit_user', 'delete_user', 'promote_user', 'remove_user' ], true ) || empty( $args[0] ) ) {
			return $caps;
		}
		if ( user_can( $user_id, 'manage_options' ) || (int) $args[0] === $user_id ) {
			return $caps;
		}
		$target = get_userdata( (int) $args[0] );
		if ( $target && ! in_array( Nexr_Portal::ROLE, (array) $target->roles, true ) ) {
			$caps[] = 'do_not_allow';
		}
		return $caps;
	}

	/* ---------------------------------------------------------------------
	 * Menu en navigatie
	 * ------------------------------------------------------------------- */

	public static function url( array $args = [] ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	public static function menu(): void {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M2 9h11.2L9.1 4.9 10.5 3.5 17 10l-6.5 6.5-1.4-1.4 4.1-4.1H2z"/></svg>' );
		add_menu_page( 'NexR-startpagina', 'NexR', Nexr_Post_Types::CAP, self::SLUG, [ __CLASS__, 'render' ], $icon, 2 );
		add_submenu_page( self::SLUG, 'NexR-startpagina', 'Startpagina', Nexr_Post_Types::CAP, self::SLUG, [ __CLASS__, 'render' ] );
		$open = class_exists( 'Nexr_Admin_Extra' ) ? Nexr_Admin_Extra::open_questions_count() : 0;
		$bubble = $open ? ' <span class="awaiting-mod count-' . $open . '"><span class="pending-count">' . $open . '</span></span>' : '';
		add_submenu_page( self::SLUG, 'Klantvragen', 'Klantvragen' . $bubble, Nexr_Post_Types::CAP, 'nexr-vragen', [ 'Nexr_Admin_Extra', 'render_questions' ] );
		add_submenu_page( self::SLUG, 'Klanten', 'Klanten (CRM)', 'list_users', 'nexr-klanten', [ __CLASS__, 'render_clients' ] );
		add_submenu_page( self::SLUG, 'Trainingen', 'Trainingen', Nexr_Post_Types::CAP, 'nexr-trainingen', [ 'Nexr_Admin_Extra', 'render_trainings' ] );
		add_submenu_page( self::SLUG, 'E-mails', 'E-mails', 'edit_pages', 'nexr-emails', [ 'Nexr_Email_Templates', 'render_page' ] );
		add_submenu_page( self::SLUG, 'Website-gegevens', 'Website-inhoud', 'edit_theme_options', 'nexr-website', [ __CLASS__, 'render_site_settings' ] );
		add_submenu_page( self::SLUG, 'Medewerkers en logboek', 'Medewerkers en logboek', 'list_users', 'nexr-team', [ 'Nexr_Admin_Extra', 'render_team' ] );
	}

	public static function simple_mode(): bool {
		$v = get_user_meta( get_current_user_id(), 'nexr_simple_admin', true );
		return '' === $v ? true : '1' === $v;
	}

	/** Eenvoudige weergave: alleen wat voor dagelijks beheer nodig is. Rechten veranderen niet. */
	public static function simplify_menu(): void {
		if ( ! self::simple_mode() || ! current_user_can( Nexr_Post_Types::CAP ) ) {
			return;
		}
		foreach ( [ 'index.php', 'edit-comments.php', 'tools.php', 'options-general.php', 'plugins.php', 'themes.php', 'elementor', 'edit.php?post_type=elementor_library', 'elementor-home' ] as $slug ) {
			remove_menu_page( $slug );
		}
	}

	public static function login_redirect( $to, $requested, $user ) {
		if ( ! $user instanceof WP_User || ! user_can( $user, Nexr_Post_Types::CAP ) ) {
			return $to;
		}
		$default = [ '', admin_url(), admin_url( '/' ), admin_url( 'index.php' ) ];
		return in_array( (string) $requested, $default, true ) || in_array( (string) $to, $default, true ) ? self::url() : $to;
	}

	public static function admin_bar( WP_Admin_Bar $bar ): void {
		if ( current_user_can( Nexr_Post_Types::CAP ) ) {
			$bar->add_node( [ 'id' => 'nexr-start', 'title' => 'NexR-startpagina', 'href' => self::url(), 'parent' => 'site-name' ] );
		}
	}

	/* ---------------------------------------------------------------------
	 * Gegevens (alleen uit deze WordPress-installatie)
	 * ------------------------------------------------------------------- */

	private static function period(): int {
		$p = absint( $_GET['periode'] ?? 30 ); // phpcs:ignore
		return in_array( $p, [ 7, 30, 90, 365 ], true ) ? $p : 30;
	}

	private static function count_submissions( string $type, int $days, string $status = '' ): int {
		$meta = [ [ 'key' => 'nexr_type', 'value' => $type ] ];
		if ( $status ) {
			$meta[] = [ 'key' => 'nexr_status', 'value' => $status ];
		}
		$q = new WP_Query( [
			'post_type'      => 'nexr_submission',
			'post_status'    => 'private',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => false,
			'date_query'     => [ [ 'after' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ), 'column' => 'post_date_gmt' ] ],
			'meta_query'     => $meta, // phpcs:ignore
		] );
		return (int) $q->found_posts;
	}

	private static function active_analytics(): array {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$out = [];
		foreach ( self::ANALYTICS as $file => [ $label, $url ] ) {
			if ( is_plugin_active( $file ) ) {
				$out[] = [ $label, admin_url( $url ) ];
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Weergave
	 * ------------------------------------------------------------------- */

	public static function styles(): void {
		?>
		<style>
		.nx-admin{max-width:1180px;margin:20px 20px 40px 0;color:#111;font-size:14px}
		.nx-admin *{box-sizing:border-box}
		.nx-admin__head{display:flex;flex-wrap:wrap;gap:16px;align-items:center;justify-content:space-between;padding:24px 28px;border-radius:16px;background:#000;color:#fff}
		.nx-admin__head h1{margin:0;color:#fff;font-size:26px;line-height:1.2;font-weight:800}
		.nx-admin__head p{margin:6px 0 0;color:rgba(255,255,255,.8)}
		.nx-admin__head .nx-admin__eyebrow{margin:0 0 6px;color:#FF4FA8;font-size:12px;font-weight:800;letter-spacing:.12em;text-transform:uppercase}
		.nx-admin__actions{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px;margin:18px 0 8px}
		.nx-admin__action{display:flex;flex-direction:column;gap:6px;min-height:92px;padding:16px;border:1px solid #D5D5D5;border-radius:12px;background:#fff;color:#111;text-decoration:none}
		.nx-admin__action .dashicons{color:#E00D7C;font-size:22px;width:22px;height:22px}
		.nx-admin__action strong{font-size:15px}
		.nx-admin__action span.desc{color:#50575e;font-size:12.5px}
		.nx-admin__action:hover,.nx-admin__action:focus{border-color:#E00D7C;color:#111;box-shadow:0 0 0 1px #E00D7C}
		.nx-admin__action:focus{outline:2px solid #E00D7C;outline-offset:2px}
		.nx-admin__grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px;margin-top:16px}
		.nx-admin__card{padding:20px 22px;border:1px solid #D5D5D5;border-radius:12px;background:#fff}
		.nx-admin__card h2{margin:0 0 4px;font-size:17px}
		.nx-admin__src{margin:0 0 14px;color:#50575e;font-size:12.5px}
		.nx-admin__stats{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:10px;margin:0;padding:0;list-style:none}
		.nx-admin__stats li{padding:12px;border-radius:10px;background:#F6F6F6}
		.nx-admin__stats b{display:block;font-size:24px;line-height:1.1}
		.nx-admin__stats a{color:#111;text-decoration:none}
		.nx-admin__stats a:hover b,.nx-admin__stats a:focus b{color:#B80A66}
		.nx-admin__list{margin:0;padding:0;list-style:none}
		.nx-admin__list li{display:flex;gap:10px;justify-content:space-between;align-items:center;padding:9px 0;border-bottom:1px solid #F0F0F0}
		.nx-admin__list li:last-child{border-bottom:0}
		.nx-admin__list small{color:#50575e}
		.nx-admin__empty{padding:16px;border:1px dashed #A7AAAD;border-radius:10px;background:#FAFAFA}
		.nx-admin__empty p{margin:.3em 0 .6em}
		.nx-admin__empty ol{margin:.4em 0 .4em 1.3em}
		.nx-admin__period{display:flex;flex-wrap:wrap;gap:6px;margin:0}
		.nx-admin__period a{padding:6px 12px;border:1px solid rgba(255,255,255,.6);border-radius:999px;color:#fff;text-decoration:none;font-weight:600}
		.nx-admin__period a[aria-current="true"]{background:#E00D7C;border-color:#E00D7C}
		.nx-admin__period a:focus{outline:2px solid #fff;outline-offset:2px}
		.nx-admin__foot{margin-top:16px;color:#50575e}
		.nx-admin .button-primary{background:#E00D7C;border-color:#B80A66}
		.nx-admin .button-primary:hover,.nx-admin .button-primary:focus{background:#B80A66;border-color:#B80A66}
		.nx-admin .nexr-badge{display:inline-block;padding:2px 8px;border-radius:999px;background:#F0F0F0;font-size:12px;font-weight:600;white-space:nowrap}
		.nx-admin .nexr-badge--new,.nx-admin .nexr-badge--unconfirmed{background:#E00D7C;color:#fff}
		.nx-admin .nexr-badge--in_progress{background:#000;color:#fff}
		.nx-admin .nexr-badge--blocked{background:#000;color:#fff}
		.nx-admin__form{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px 18px}
		.nx-admin__form label{display:block;margin-bottom:4px;font-weight:600}
		.nx-admin__form input[type=text],.nx-admin__form input[type=email],.nx-admin__form input[type=url]{width:100%}
		.nx-admin table.widefat td,.nx-admin table.widefat th{vertical-align:middle}
		.nx-admin__kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin:16px 0 0;padding:0;list-style:none}
		.nx-admin__kpis a{display:flex;flex-direction:column;gap:4px;height:100%;padding:16px 18px;border:1px solid #D5D5D5;border-radius:14px;background:#fff;color:#111;text-decoration:none}
		.nx-admin__kpis span{color:#50575e;font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
		.nx-admin__kpis b{font-size:32px;line-height:1.1;font-weight:800}
		.nx-admin__kpis small{color:#50575e}
		.nx-admin__kpis .is-dark a{background:#000;border-color:#000;color:#fff}
		.nx-admin__kpis .is-dark span,.nx-admin__kpis .is-dark small{color:rgba(255,255,255,.75)}
		.nx-admin__kpis a:hover,.nx-admin__kpis a:focus{border-color:#E00D7C;box-shadow:0 0 0 1px #E00D7C}
		.nx-admin__kpis a:focus{outline:2px solid #E00D7C;outline-offset:2px}
		.nx-admin__chartcard{margin-top:16px}
		.nx-admin__cardhead{display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between;align-items:flex-start}
		.nx-admin__total{margin:0;color:#50575e}
		.nx-admin__total b{display:block;color:#111;font-size:24px;line-height:1.1;text-align:right}
		.nx-admin__chart{display:block;width:100%;height:180px;margin-top:6px}
		.nx-admin__chart rect{fill:#E00D7C}
		.nx-admin__chart rect.zero{fill:#E5E5E5}
		.nx-admin__chart rect:hover{fill:#B80A66}
		.nx-admin__chart .grid{stroke:#EEE;stroke-width:1}
		.nx-admin__axis{display:flex;justify-content:space-between;margin-top:6px;color:#50575e;font-size:12px}
		.nx-admin__tabledata{margin-top:10px}
		.nx-admin__tabledata summary{cursor:pointer;color:#B80A66;font-weight:600}
		.nx-admin__tabledata table{max-width:360px;margin-top:8px}
		.nx-admin__back{margin:16px 0 8px}
		.nx-admin__back a{text-decoration:none;font-weight:600}
		.nx-admin .nexr-badge--light{background:#fff;color:#111}
		.nx-admin__head .nexr-badge--blocked{background:#E00D7C}
		.nx-admin__facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin:12px 0 0;padding:0;list-style:none}
		.nx-admin__facts li{padding:12px 14px;border-radius:10px;background:#F6F6F6}
		.nx-admin__facts span{display:block;color:#50575e;font-size:12px}
		.nx-admin__notes{margin:14px 0 0;padding:0;list-style:none}
		.nx-admin__notes li{padding:10px 12px;margin-bottom:8px;border-left:3px solid #E00D7C;border-radius:0 8px 8px 0;background:#FFF8FB}
		.nx-admin__notes p{margin:0 0 4px}
		.nx-admin__notes small{color:#50575e}
		.nx-inline{display:inline}
		.nx-admin__row{margin-top:12px}
		.nx-admin__tabs{display:flex;flex-wrap:wrap;gap:6px;margin:12px 0 14px}
		.nx-admin__tabs a{padding:6px 14px;border:1px solid #D5D5D5;border-radius:999px;background:#fff;color:#111;text-decoration:none;font-weight:600}
		.nx-admin__tabs a[aria-current="page"]{background:#000;border-color:#000;color:#fff}
		.nx-admin__tabs a:focus{outline:2px solid #E00D7C;outline-offset:2px}
		.nx-admin__table td,.nx-admin__table th{padding:10px 12px}
		.nx-admin__thread{display:grid;gap:10px;max-width:760px;margin:14px 0 16px}
		.nx-admin__msg{padding:14px 16px;border:1px solid #D5D5D5;border-radius:12px;background:#fff}
		.nx-admin__msg.is-nexr{margin-left:40px;border-color:#F3B6D6;background:#FFF8FB}
		.nx-admin__msg header{display:flex;justify-content:space-between;gap:10px;margin-bottom:6px}
		.nx-admin__msg header small{color:#50575e}
		.nx-admin__msg p{margin:0}
		.nx-admin form.nx-admin__card{max-width:760px}
		.nx-admin__training{margin-top:16px}
		.nx-admin__session{margin-top:16px;padding-top:14px;border-top:1px solid #EEE}
		.nx-admin__session h3{margin:0 0 8px;font-size:15px}
		.nx-admin__counts{display:flex;flex-wrap:wrap;gap:10px;margin:0 0 10px}
		.nx-admin__counts span{padding:6px 12px;border-radius:999px;background:#F6F6F6;color:#50575e}
		.nx-admin__counts b{margin-right:4px;color:#111}
		.nx-admin__mailgrid{display:grid;grid-template-columns:minmax(220px,300px) 1fr;gap:16px;align-items:start;margin-top:12px}
		.nx-admin__maillist ul{margin:0;padding:0;list-style:none}
		.nx-admin__maillist li{padding:8px 0;border-bottom:1px solid #F0F0F0}
		.nx-admin__maillist li:last-child{border-bottom:0}
		.nx-admin__maillist a{font-weight:600;text-decoration:none}
		.nx-admin__maillist a[aria-current="page"]{color:#111}
		.nx-admin__maillist a[aria-current="page"]::before{content:"";display:inline-block;width:8px;height:8px;margin-right:6px;border-radius:50%;background:#E00D7C}
		.nx-admin__maillist small{display:block;color:#50575e}
		.nx-admin__preview{margin-top:16px}
		.nx-admin__mail{padding:16px 18px;border:1px solid #E5E5E5;border-radius:10px;background:#FAFAFA;font-family:Georgia,serif;line-height:1.6;white-space:normal}
		@media (max-width:782px){.nx-admin{margin-right:10px}.nx-admin__mailgrid{grid-template-columns:1fr}.nx-admin__grid{grid-template-columns:1fr}.nx-admin__msg.is-nexr{margin-left:16px}.nx-admin__table{display:block;overflow-x:auto}}
		</style>
		<?php
	}

	public static function notice(): void {
		$codes = [
			'saved'       => [ 'success', 'Opgeslagen.' ],
			'invited'     => [ 'success', 'De klant is toegevoegd en heeft een uitnodiging gekregen om een wachtwoord in te stellen.' ],
			'blocked'     => [ 'success', 'De toegang is ingetrokken. De klant is overal uitgelogd en kan niet meer inloggen.' ],
			'unblocked'   => [ 'success', 'De toegang is hersteld.' ],
			'reset'       => [ 'success', 'Er is een e-mail gestuurd waarmee de klant een nieuw wachtwoord kan instellen.' ],
			'exists'      => [ 'error', 'Er bestaat al een account met dit e-mailadres.' ],
			'invalid'     => [ 'error', 'Vul een naam en een geldig e-mailadres in.' ],
			'error'       => [ 'error', 'Er ging iets mis. Probeer het opnieuw.' ],
			'answered'    => [ 'success', 'Je antwoord is verstuurd naar de klant en staat in het portaal.' ],
			'invalid_answer' => [ 'error', 'Schrijf eerst een antwoord.' ],
			'status_mailed'  => [ 'success', 'Status gewijzigd. De klant heeft hierover een e-mail gekregen.' ],
			'staff_invited'  => [ 'success', 'De medewerker is toegevoegd en heeft een e-mail gekregen om een wachtwoord in te stellen.' ],
			'missing_var'    => [ 'error', 'Niet opgeslagen: deze e-mail moet het verplichte veld blijven bevatten (bijv. {link} of {antwoord}).' ],
		];
		$code = sanitize_key( $_GET['nx_msg'] ?? '' ); // phpcs:ignore
		if ( isset( $codes[ $code ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible" role="%s"><p>%s</p></div>', esc_attr( $codes[ $code ][0] ), 'error' === $codes[ $code ][0] ? 'alert' : 'status', esc_html( $codes[ $code ][1] ) );
		}
	}

	public static function render(): void {
		if ( ! current_user_can( Nexr_Post_Types::CAP ) ) {
			wp_die( 'Geen toegang.' );
		}
		$days  = self::period();
		$user  = wp_get_current_user();
		$since = wp_date( 'j F Y', time() - $days * DAY_IN_SECONDS );
		$now   = wp_date( 'j F Y' );
		self::styles();
		echo '<div class="wrap nx-admin">';
		echo '<h1 class="screen-reader-text">NexR-startpagina</h1>';
		self::notice();
		?>
		<header class="nx-admin__head">
			<div>
				<p class="nx-admin__eyebrow">NexR-startpagina</p>
				<p style="margin:0;color:#fff;font-size:26px;font-weight:800;line-height:1.2">Hoi <?php echo esc_html( $user->first_name ?: $user->display_name ); ?>, wat wil je doen?</p>
				<p>Alles voor het dagelijks beheer van de website op één plek.</p>
			</div>
			<nav class="nx-admin__period" aria-label="Periode voor de overzichten">
				<?php foreach ( [ 7 => '7 dagen', 30 => '30 dagen', 90 => '90 dagen', 365 => '12 maanden' ] as $d => $label ) : ?>
					<a href="<?php echo esc_url( self::url( [ 'periode' => $d ] ) ); ?>"<?php echo $d === $days ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		</header>

		<?php Nexr_Admin_Extra::kpis( $days ); Nexr_Admin_Extra::chart( $days ); ?>
		<h2 class="screen-reader-text">Snelle acties</h2>
		<div class="nx-admin__actions">
			<?php
			$actions = [
				[ 'edit_posts', 'admin.php?page=nexr-blog', 'welcome-write-blog', 'Blog schrijven', 'In vijf stappen, met foto en Google-check' ],
				[ 'edit_pages', 'admin.php?page=nexr-agenda', 'calendar-alt', 'Agenda', 'Afspraak inplannen voor een klant' ],
				[ Nexr_Post_Types::CAP, 'edit.php?post_type=nexr_submission', 'email-alt2', 'Aanvragen bekijken', 'Contact, boekjes, partners en meer' ],
				[ 'edit_pages', 'edit.php?post_type=nexr_booklet', 'book-alt', 'Boekje beheren', 'Titel, bestand en status' ],
				[ 'edit_pages', 'edit.php?post_type=page', 'admin-page', 'Pagina aanpassen', 'Openen in Elementor' ],
				[ 'create_users', 'admin.php?page=nexr-klanten', 'groups', 'Klant uitnodigen', 'Toegang tot het klantenportaal' ],
				[ 'edit_pages', 'edit.php?post_type=nexr_portal_item', 'portfolio', 'Klantenportaal', 'Materiaal, planning, trainingen' ],
				[ 'edit_theme_options', 'admin.php?page=nexr-website', 'admin-settings', 'Website-gegevens', 'Contactgegevens en knoptekst' ],
			];
			foreach ( $actions as [ $cap, $url, $icon, $title, $desc ] ) {
				if ( current_user_can( $cap ) ) {
					printf( '<a class="nx-admin__action" href="%s"><span class="dashicons dashicons-%s" aria-hidden="true"></span><strong>%s</strong><span class="desc">%s</span></a>', esc_url( admin_url( $url ) ), esc_attr( $icon ), esc_html( $title ), esc_html( $desc ) );
				}
			}
			?>
		</div>

		<div class="nx-admin__grid">
			<?php Nexr_Admin_Extra::dashboard_cards(); ?>
			<section class="nx-admin__card" aria-labelledby="nx-a-acties">
				<h2 id="nx-a-acties">Acties op de website</h2>
				<p class="nx-admin__src">Bron: aanvragen die in deze WordPress-site zijn opgeslagen. Periode: <?php echo esc_html( $since . ' t/m ' . $now ); ?>.</p>
				<ul class="nx-admin__stats">
					<?php
					$show = [
						'contact'    => 'Contactaanvragen',
						'booklet'    => 'Boekje-aanvragen',
						'partner'    => 'Partneraanmeldingen',
						'assessment' => 'Vragenlijst The Predictive Index®',
						'training'   => 'Trainingsaanmeldingen',
						'merch'      => 'Merchbestellingen',
					];
					$defs = Nexr_Forms::definitions();
					foreach ( $show as $type => $label ) {
						if ( ! isset( $defs[ $type ] ) ) {
							continue;
						}
						printf( '<li><a href="%s"><b>%d</b>%s</a></li>', esc_url( admin_url( 'edit.php?post_type=nexr_submission&nexr_type=' . $type ) ), self::count_submissions( $type, $days ), esc_html( $label ) );
					}
					if ( isset( $defs['newsletter'] ) ) {
						printf( '<li><a href="%s"><b>%d</b>Nieuwsbrief: bevestigd</a></li>', esc_url( admin_url( 'edit.php?post_type=nexr_submission&nexr_type=newsletter&nexr_status=confirmed' ) ), self::count_submissions( 'newsletter', $days, 'confirmed' ) );
					}
					?>
				</ul>
				<p class="nx-admin__foot"><small>Telt elke verstuurde aanvraag in de gekozen periode, ook als die later is gearchiveerd. Automatisch opgeschoonde aanvragen (bewaartermijn) tellen niet meer mee. Nieuwsbrief: alleen inschrijvingen die via de e-mail zijn bevestigd.</small></p>
			</section>

			<section class="nx-admin__card" aria-labelledby="nx-a-recent">
				<h2 id="nx-a-recent">Nieuwste aanvragen</h2>
				<p class="nx-admin__src">Bron: aanvragen in WordPress. De laatste 6, ongeacht de periode.</p>
				<?php
				$recent = get_posts( [ 'post_type' => 'nexr_submission', 'post_status' => 'private', 'posts_per_page' => 6 ] );
				if ( ! $recent ) {
					echo '<div class="nx-admin__empty"><p>Er zijn nog geen aanvragen binnengekomen.</p></div>';
				} else {
					echo '<ul class="nx-admin__list">';
					foreach ( $recent as $s ) {
						$type   = (string) get_post_meta( $s->ID, 'nexr_type', true );
						$status = (string) get_post_meta( $s->ID, 'nexr_status', true );
						$label  = $defs[ $type ]['label'] ?? $type;
						printf(
							'<li><span><a href="%s"><strong>%s</strong></a><br><small>%s</small></span><span class="nexr-badge nexr-badge--%s">%s</span></li>',
							esc_url( get_edit_post_link( $s->ID ) ),
							esc_html( $label ),
							esc_html( wp_date( 'j M Y, H:i', strtotime( $s->post_date_gmt . ' UTC' ) ) ),
							esc_attr( $status ),
							esc_html( Nexr_Forms::statuses( $type )[ $status ] ?? $status )
						);
					}
					echo '</ul>';
				}
				?>
				<p class="nx-admin__foot"><a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=nexr_submission' ) ); ?>">Alle aanvragen</a></p>
			</section>

			<section class="nx-admin__card" aria-labelledby="nx-a-verkeer">
				<h2 id="nx-a-verkeer">Bezoekers, pagina's en verkeersbronnen</h2>
				<?php
				$analytics = self::active_analytics();
				if ( $analytics ) {
					echo '<p class="nx-admin__src">Bron: een gekoppelde analyticsdienst. De cijfers en de periode kies je daar.</p><ul class="nx-admin__list">';
					foreach ( $analytics as [ $label, $url ] ) {
						printf( '<li><span>%s</span><a class="button" href="%s">Open statistieken</a></li>', esc_html( $label ), esc_url( $url ) );
					}
					echo '</ul>';
				} else {
					?>
					<p class="nx-admin__src">Bron: geen. Er is geen analyticsdienst gekoppeld.</p>
					<div class="nx-admin__empty">
						<p><strong>Nog geen bezoekersgegevens beschikbaar.</strong> Deze website meet bewust nog geen bezoekers, dus hier staan geen cijfers voor bezoekers, sessies, populaire pagina's of verkeersbronnen.</p>
						<p>Wil NexR dit wel zien? Laat de websitebeheerder dan:</p>
						<ol>
							<li>een cookie-/toestemmingstool instellen, zodat bezoekers eerst toestemming geven;</li>
							<li>een analyticsdienst koppelen, bijvoorbeeld <em>Site Kit by Google</em> (Google Analytics en Search Console) of een cookievrije dienst;</li>
							<li>de privacyverklaring aanpassen.</li>
						</ol>
						<p>Daarna verschijnt hier automatisch een knop naar die statistieken. Zie ook <code>docs/BEHEERHANDLEIDING.md</code>.</p>
					</div>
					<?php
				}
				?>
			</section>

			<section class="nx-admin__card" aria-labelledby="nx-a-blog">
				<h2 id="nx-a-blog">Kennisbank</h2>
				<p class="nx-admin__src">Bron: artikelen in WordPress. Leesgegevens per artikel zijn pas beschikbaar met een gekoppelde analyticsdienst.</p>
				<?php
				$posts = get_posts( [ 'post_type' => 'post', 'post_status' => [ 'publish', 'draft', 'pending', 'future' ], 'posts_per_page' => 6, 'orderby' => 'modified' ] );
				$state = [ 'publish' => 'Gepubliceerd', 'draft' => 'Concept', 'pending' => 'Ter review', 'future' => 'Gepland' ];
				if ( ! $posts ) {
					echo '<div class="nx-admin__empty"><p>Er zijn nog geen artikelen.</p></div>';
				} else {
					echo '<ul class="nx-admin__list">';
					foreach ( $posts as $p ) {
						printf(
							'<li><span><a href="%s"><strong>%s</strong></a><br><small>Laatst gewijzigd %s</small></span><span class="nexr-badge%s">%s</span></li>',
							esc_url( get_edit_post_link( $p->ID ) ),
							esc_html( get_the_title( $p ) ?: '(zonder titel)' ),
							esc_html( wp_date( 'j M Y', strtotime( $p->post_modified_gmt . ' UTC' ) ) ),
							'publish' === $p->post_status ? '' : ' nexr-badge--new',
							esc_html( $state[ $p->post_status ] ?? $p->post_status )
						);
					}
					echo '</ul>';
				}
				?>
				<p class="nx-admin__foot"><a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php' ) ); ?>">Artikel toevoegen</a> <a class="button" href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">Alle artikelen</a></p>
			</section>
		</div>

		<form class="nx-admin__foot" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="nexr_admin"><input type="hidden" name="nx_do" value="toggle_simple">
			<?php wp_nonce_field( 'nexr_admin_toggle_simple' ); ?>
			<?php if ( self::simple_mode() ) : ?>
				<p>Je ziet de <strong>eenvoudige weergave</strong>: menu's die je voor dagelijks beheer niet nodig hebt, zijn verborgen. <button type="submit" class="button-link">Toon alle menu's</button></p>
			<?php else : ?>
				<p>Je ziet alle menu's. <button type="submit" class="button-link">Terug naar de eenvoudige weergave</button></p>
			<?php endif; ?>
		</form>
		<?php
		echo '</div>';
	}

	/* ---------------------------------------------------------------------
	 * Klanten
	 * ------------------------------------------------------------------- */

	public static function is_blocked( int $user_id ): bool {
		return (bool) get_user_meta( $user_id, 'nexr_portal_blocked', true );
	}

	public static function render_clients(): void {
		if ( ! current_user_can( 'list_users' ) ) {
			wp_die( 'Geen toegang.' );
		}
		self::styles();
		$card = absint( $_GET['klant'] ?? 0 ); // phpcs:ignore
		if ( $card ) {
			Nexr_Admin_Extra::render_client_card( $card );
			return;
		}
		$clients = Nexr_Portal::clients();
		echo '<div class="wrap nx-admin"><h1>Klanten</h1>';
		self::notice();
		?>
		<p>Klanten loggen in via <a href="<?php echo esc_url( Nexr_Portal::url() ); ?>"><?php echo esc_html( Nexr_Portal::url() ); ?></a> (knop "Inloggen" rechtsboven op de website). Een klant ziet alleen het klantenportaal: nooit dit beheer, andere klanten of hun aanvragen.</p>

		<?php if ( current_user_can( 'create_users' ) ) : ?>
		<section class="nx-admin__card" aria-labelledby="nx-a-invite" style="margin:16px 0">
			<h2 id="nx-a-invite">Klant uitnodigen</h2>
			<p class="nx-admin__src">De klant krijgt een e-mail met een link om zelf een wachtwoord in te stellen (de link is 24 uur geldig). NexR ziet of kent het wachtwoord nooit.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="nexr_admin"><input type="hidden" name="nx_do" value="invite">
				<?php wp_nonce_field( 'nexr_admin_invite' ); ?>
				<div class="nx-admin__form">
					<p><label for="nx-first">Voornaam *</label><input type="text" id="nx-first" name="first_name" required autocomplete="off"></p>
					<p><label for="nx-last">Achternaam</label><input type="text" id="nx-last" name="last_name" autocomplete="off"></p>
					<p><label for="nx-email">E-mailadres *</label><input type="email" id="nx-email" name="email" required autocomplete="off"></p>
					<p><label for="nx-org">Organisatie</label><input type="text" id="nx-org" name="org" autocomplete="off"></p>
				</div>
				<p><button type="submit" class="button button-primary">Uitnodiging versturen</button></p>
			</form>
		</section>
		<?php endif; ?>

		<h2>Alle klanten (<?php echo count( $clients ); ?>)</h2>
		<?php if ( ! $clients ) : ?>
			<div class="nx-admin__empty"><p>Er zijn nog geen klantaccounts.</p></div>
		<?php else : ?>
		<table class="widefat striped">
			<thead><tr><th scope="col">Naam</th><th scope="col">Organisatie</th><th scope="col">E-mailadres</th><th scope="col">Toegang</th><th scope="col">Acties</th></tr></thead>
			<tbody>
			<?php foreach ( $clients as $c ) : $blocked = self::is_blocked( $c->ID ); ?>
				<tr>
					<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=nexr-klanten&klant=' . $c->ID ) ); ?>"><strong><?php echo esc_html( $c->display_name ); ?></strong></a><br><small>Laatst ingelogd: <?php echo esc_html( Nexr_Admin_Extra::last_login( $c->ID ) ); ?></small></td>
					<td><?php echo esc_html( (string) get_user_meta( $c->ID, 'nexr_org', true ) ); ?></td>
					<td><?php echo esc_html( $c->user_email ); ?></td>
					<td><span class="nexr-badge<?php echo $blocked ? ' nexr-badge--blocked' : ''; ?>"><?php echo $blocked ? 'Ingetrokken' : 'Actief'; ?></span></td>
					<td>
						<?php if ( current_user_can( 'edit_user', $c->ID ) ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
							<input type="hidden" name="action" value="nexr_admin"><input type="hidden" name="user" value="<?php echo (int) $c->ID; ?>">
							<?php wp_nonce_field( 'nexr_admin_client_' . $c->ID ); ?>
							<button class="button" name="nx_do" value="reset" type="submit"<?php disabled( $blocked ); ?>>Wachtwoordlink sturen<span class="screen-reader-text"> naar <?php echo esc_html( $c->display_name ); ?></span></button>
							<?php if ( $blocked ) : ?>
								<button class="button" name="nx_do" value="unblock" type="submit">Toegang herstellen<span class="screen-reader-text"> voor <?php echo esc_html( $c->display_name ); ?></span></button>
							<?php else : ?>
								<button class="button" name="nx_do" value="block" type="submit" onclick="return confirm('Toegang van deze klant intrekken? De klant wordt direct uitgelogd.');">Toegang intrekken<span class="screen-reader-text"> voor <?php echo esc_html( $c->display_name ); ?></span></button>
							<?php endif; ?>
						</form>
						<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=nexr-klanten&klant=' . $c->ID ) ); ?>">Klantkaart</a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
		<p class="nx-admin__foot"><small>Account helemaal verwijderen: Gebruikers › klant › Verwijderen. Gegevens exporteren of wissen op verzoek: Extra › Persoonsgegevens exporteren/wissen.</small></p>
		<?php
		echo '</div>';
	}

	/* ---------------------------------------------------------------------
	 * Website-gegevens (zelfde waarden als in Weergave › Customizer)
	 * ------------------------------------------------------------------- */

	private static function site_fields(): array {
		return [
			'nexr_header_cta_label' => [ 'Tekst van de knop rechtsboven', 'text' ],
			'nexr_header_cta_url'   => [ 'Link van de knop rechtsboven (leeg = pagina Plan een kennismaking)', 'url' ],
			'nexr_email'            => [ 'E-mailadres', 'email' ],
			'nexr_phone'            => [ 'Telefoonnummer', 'text' ],
			'nexr_street'           => [ 'Straat en huisnummer', 'text' ],
			'nexr_postcode'         => [ 'Postcode', 'text' ],
			'nexr_city'             => [ 'Plaats', 'text' ],
			'nexr_linkedin'         => [ 'LinkedIn', 'url' ],
			'nexr_facebook'         => [ 'Facebook', 'url' ],
			'nexr_instagram'        => [ 'Instagram', 'url' ],
			'nexr_footer_tagline'   => [ 'Korte tekst in de footer', 'text' ],
		];
	}

	public static function render_site_settings(): void {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( 'Geen toegang.' );
		}
		self::styles();
		echo '<div class="wrap nx-admin"><h1>Website-gegevens</h1>';
		self::notice();
		echo '<p>Deze gegevens staan op meerdere plekken op de website (header, footer, contactpagina). Wijzig ze hier één keer.</p>';
		echo '<form class="nx-admin__card" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nexr_admin"><input type="hidden" name="nx_do" value="site">';
		wp_nonce_field( 'nexr_admin_site' );
		echo '<div class="nx-admin__form">';
		foreach ( self::site_fields() as $key => [ $label, $type ] ) {
			$value = function_exists( 'nexr_mod' ) ? nexr_mod( $key ) : (string) get_theme_mod( $key, '' );
			if ( in_array( $key, [ 'nexr_linkedin', 'nexr_facebook', 'nexr_instagram', 'nexr_header_cta_url' ], true ) ) {
				$value = (string) get_theme_mod( $key, '' );
			}
			printf( '<p><label for="%1$s">%2$s</label><input type="%3$s" id="%1$s" name="%1$s" value="%4$s"></p>', esc_attr( $key ), esc_html( $label ), esc_attr( $type ), esc_attr( $value ) );
		}
		printf( '<p><label for="nexr_booking_url">Boekingslink voor een kennismaking (bijvoorbeeld van Microsoft Bookings)</label><input type="text" id="nexr_booking_url" name="nexr_booking_url" value="%s" placeholder="https://"><small>Leeg = bezoekers zien een aanvraagformulier in plaats van de agenda.</small></p>', esc_attr( (string) nexr_setting( 'booking_url', '' ) ) );
		echo '</div><p><button type="submit" class="button button-primary">Opslaan</button></p></form>';
		Nexr_Admin_Extra::announcement_form();
		if ( current_user_can( 'manage_options' ) ) {
			echo '<p class="nx-admin__foot">E-mailinstellingen, bewaartermijnen en bedankpagina\'s staan bij <a href="' . esc_url( admin_url( 'edit.php?post_type=nexr_submission&page=nexr-settings' ) ) . '">Aanvragen › Instellingen</a>.</p>';
		}
		echo '</div>';
	}

	/* ---------------------------------------------------------------------
	 * Verwerking
	 * ------------------------------------------------------------------- */

	private static function back( string $page, string $msg ): void {
		wp_safe_redirect( add_query_arg( 'nx_msg', $msg, admin_url( 'admin.php?page=' . $page ) ) );
		exit;
	}

	public static function handle(): void {
		$do = sanitize_key( wp_unslash( $_POST['nx_do'] ?? '' ) );
		switch ( $do ) {
			case 'toggle_simple':
				check_admin_referer( 'nexr_admin_toggle_simple' );
				update_user_meta( get_current_user_id(), 'nexr_simple_admin', self::simple_mode() ? '0' : '1' );
				wp_safe_redirect( self::url() );
				exit;

			case 'site':
				check_admin_referer( 'nexr_admin_site' );
				if ( ! current_user_can( 'edit_theme_options' ) ) {
					wp_die( 'Geen toegang.' );
				}
				foreach ( self::site_fields() as $key => [ , $type ] ) {
					$raw = wp_unslash( $_POST[ $key ] ?? '' );
					$val = 'url' === $type ? esc_url_raw( trim( (string) $raw ) ) : ( 'email' === $type ? sanitize_email( (string) $raw ) : sanitize_text_field( (string) $raw ) );
					set_theme_mod( $key, $val );
				}
				if ( isset( $_POST['nexr_booking_url'] ) ) {
					Nexr_Settings::update( [ 'booking_url' => Nexr_Booking::clean_url( (string) wp_unslash( $_POST['nexr_booking_url'] ) ) ] );
				}
				do_action( 'nexr/audit', 'Website-gegevens aangepast', '' );
				self::back( 'nexr-website', 'saved' );

			case 'invite':
				check_admin_referer( 'nexr_admin_invite' );
				if ( ! current_user_can( 'create_users' ) ) {
					wp_die( 'Geen toegang.' );
				}
				$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
				$first = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
				$last  = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
				if ( ! is_email( $email ) || '' === $first ) {
					self::back( 'nexr-klanten', 'invalid' );
				}
				if ( email_exists( $email ) ) {
					self::back( 'nexr-klanten', 'exists' );
				}
				$login = sanitize_user( strtolower( strtok( $email, '@' ) ), true ) ?: 'klant';
				$base  = $login;
				for ( $i = 2; username_exists( $login ); $i++ ) {
					$login = $base . $i;
				}
				$id = wp_insert_user( [
					'user_login'   => $login,
					'user_email'   => $email,
					'user_pass'    => wp_generate_password( 32, true, true ), // Niemand kent dit; de klant stelt zelf een wachtwoord in.
					'first_name'   => $first,
					'last_name'    => $last,
					'display_name' => trim( $first . ' ' . $last ),
					'role'         => Nexr_Portal::ROLE,
				] );
				if ( is_wp_error( $id ) ) {
					self::back( 'nexr-klanten', 'error' );
				}
				update_user_meta( $id, 'nexr_org', sanitize_text_field( wp_unslash( $_POST['org'] ?? '' ) ) );
				update_user_meta( $id, 'show_admin_bar_front', 'false' );
				self::send_password_link( get_userdata( $id ), 'client_invite' );
				do_action( 'nexr/audit', 'Klant uitgenodigd', trim( $first . ' ' . $last ) );
				self::back( 'nexr-klanten', 'invited' );

			case 'reset':
			case 'block':
			case 'unblock':
				$uid = absint( $_POST['user'] ?? 0 );
				check_admin_referer( 'nexr_admin_client_' . $uid );
				$u = get_userdata( $uid );
				if ( ! $u || ! in_array( Nexr_Portal::ROLE, (array) $u->roles, true ) || ! current_user_can( 'edit_user', $uid ) ) {
					wp_die( 'Geen toegang.' );
				}
				$page = 'card' === ( $_POST['nx_back'] ?? '' ) ? 'nexr-klanten&klant=' . $uid : 'nexr-klanten';
				if ( 'reset' === $do ) {
					self::send_password_link( $u, 'client_reset' );
					do_action( 'nexr/audit', 'Wachtwoordlink gestuurd', $u->display_name );
					self::back( $page, 'reset' );
				}
				if ( 'block' === $do ) {
					update_user_meta( $uid, 'nexr_portal_blocked', '1' );
					WP_Session_Tokens::get_instance( $uid )->destroy_all();
					do_action( 'nexr/audit', 'Toegang ingetrokken', $u->display_name );
					self::back( $page, 'blocked' );
				}
				delete_user_meta( $uid, 'nexr_portal_blocked' );
				do_action( 'nexr/audit', 'Toegang hersteld', $u->display_name );
				self::back( $page, 'unblocked' );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/** Uitnodiging of wachtwoordlink via de NexR-mailer (lokaal: alleen gelogd, met afgekorte link). */
	public static function send_password_link( WP_User $u, string $template ): void {
		$key = get_password_reset_key( $u );
		if ( is_wp_error( $key ) ) {
			return;
		}
		$link = network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $u->user_login ), 'login' );
		Nexr_Email_Templates::send( $template, $u->user_email, [
			'voornaam'       => $u->first_name ?: $u->display_name,
			'link'           => $link,
			'portaal'        => 'staff_invite' === $template ? admin_url() : Nexr_Portal::url(),
			'gebruikersnaam' => $u->user_login,
		] );
	}

	/* ---------------------------------------------------------------------
	 * Oproep (CTA) onder een artikel
	 * ------------------------------------------------------------------- */

	const CTAS = [
		''        => 'Automatisch (The Predictive Index-categorie: vragenlijst; anders: boekje en kennismaking)',
		'booklet' => 'Boekje aanvragen en kennismaking plannen',
		'pi'      => 'The Predictive Index: vragenlijst proberen',
		'contact' => 'Alleen: plan een kennismaking',
		'none'    => 'Geen oproep tonen',
	];

	public static function cta_box(): void {
		add_meta_box( 'nexr_post_cta', 'Oproep onderaan het artikel', static function ( WP_Post $post ) {
			wp_nonce_field( 'nexr_cta_save', 'nexr_cta_nonce' );
			$cur = (string) get_post_meta( $post->ID, '_nexr_cta', true );
			echo '<p><label for="nexr_cta" class="screen-reader-text">Oproep</label><select id="nexr_cta" name="nexr_cta" style="width:100%">';
			foreach ( self::CTAS as $k => $label ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $cur, $k, false ), esc_html( $label ) );
			}
			echo '</select></p><p class="description">Bepaalt welk blok onder het artikel staat.</p>';
		}, 'post', 'side' );
	}

	public static function save_cta( int $post_id ): void {
		if ( ! isset( $_POST['nexr_cta_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nexr_cta_nonce'] ), 'nexr_cta_save' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$v = sanitize_key( wp_unslash( $_POST['nexr_cta'] ?? '' ) );
		update_post_meta( $post_id, '_nexr_cta', array_key_exists( $v, self::CTAS ) ? $v : '' );
	}
}
