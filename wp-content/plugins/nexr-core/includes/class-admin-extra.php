<?php
defined( 'ABSPATH' ) || exit;

/**
 * Uitbreidingen van het NexR-beheer:
 * - NexR-uitstraling voor wp-admin;
 * - dashboard: kerncijfers, grafiek aanvragen per dag, open klantvragen, komende trainingen;
 * - klantkaart met materiaal, aanvragen en interne notities;
 * - klantvragen beantwoorden (antwoord verschijnt in het portaal);
 * - deelnemers per training en datum, met bevestigen / wachtlijst / annuleren;
 * - mededeling bovenaan de website;
 * - medewerkers en logboek.
 *
 * Alle cijfers komen uit deze WordPress-installatie. Er wordt niets over bezoekers gemeten.
 */
class Nexr_Admin_Extra {

	const NOTES        = 'nexr_client_notes';
	const ANSWERS      = 'nexr_answers';
	const ANNOUNCEMENT = 'nexr_announcement';

	public static function init(): void {
		add_action( 'admin_head', [ __CLASS__, 'admin_skin' ] );
		add_action( 'admin_post_nexr_extra', [ __CLASS__, 'handle' ] );
		add_action( 'wp_login', [ __CLASS__, 'remember_login' ], 10, 2 );
		add_action( 'nexr/submission_status_changed', [ __CLASS__, 'status_mail' ], 20, 3 );
		add_action( 'wp_body_open', [ __CLASS__, 'announcement' ], 1 );
		add_action( 'wp_head', [ __CLASS__, 'announcement_css' ] );
	}

	/* ---------------------------------------------------------------------
	 * Hulpfuncties
	 * ------------------------------------------------------------------- */

	public static function remember_login( string $login, WP_User $user ): void {
		update_user_meta( $user->ID, 'nexr_last_login', time() );
	}

	public static function last_login( int $user_id ): string {
		$t = (int) get_user_meta( $user_id, 'nexr_last_login', true );
		return $t ? wp_date( 'j M Y, H:i', $t ) : 'Nog niet (sinds deze functie bestaat)';
	}

	private static function subs( array $meta, int $limit = 200, array $extra = [] ): array {
		return get_posts( $extra + [
			'post_type'      => 'nexr_submission',
			'post_status'    => 'private',
			'posts_per_page' => $limit,
			'meta_query'     => $meta, // phpcs:ignore
		] );
	}

	private static function f( int $id ): array {
		return (array) get_post_meta( $id, 'nexr_fields', true );
	}

	private static function badge( string $type, string $status ): string {
		return sprintf( '<span class="nexr-badge nexr-badge--%s">%s</span>', esc_attr( $status ), esc_html( Nexr_Forms::statuses( $type )[ $status ] ?? $status ) );
	}

	private static function when( WP_Post $p ): string {
		return wp_date( 'j M Y, H:i', strtotime( $p->post_date_gmt . ' UTC' ) );
	}

	private static function client_label( int $user_id, string $fallback = '' ): string {
		$u = $user_id ? get_userdata( $user_id ) : null;
		if ( ! $u ) {
			return $fallback ?: 'Onbekend';
		}
		$org = (string) get_user_meta( $u->ID, 'nexr_org', true );
		return $u->display_name . ( $org ? ' (' . $org . ')' : '' );
	}

	private static function client_link( int $user_id, string $fallback = '' ): string {
		$label = self::client_label( $user_id, $fallback );
		if ( $user_id && current_user_can( 'list_users' ) && get_userdata( $user_id ) ) {
			return '<a href="' . esc_url( admin_url( 'admin.php?page=nexr-klanten&klant=' . $user_id ) ) . '">' . esc_html( $label ) . '</a>';
		}
		return esc_html( $label );
	}

	public static function open_questions_count(): int {
		$q = new WP_Query( [
			'post_type'      => 'nexr_submission',
			'post_status'    => 'private',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => [ // phpcs:ignore
				[ 'key' => 'nexr_type', 'value' => 'portal_question' ],
				[ 'key' => 'nexr_status', 'value' => [ 'new', 'in_progress' ], 'compare' => 'IN' ],
			],
		] );
		return (int) $q->found_posts;
	}

	/* ---------------------------------------------------------------------
	 * Trainingen: plekken per datum
	 * ------------------------------------------------------------------- */

	/** Alle data van een training, ook voorbije: key => [ts, label]. */
	public static function all_sessions( int $tid ): array {
		$out = [];
		foreach ( preg_split( '/\R/', (string) get_post_meta( $tid, 'nexr_sessions', true ) ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $parts[0] ?? '' ) ) {
				continue;
			}
			$ts            = strtotime( $parts[0] . ' 12:00' );
			$out[ md5( $line ) ] = [
				'ts'    => $ts,
				'past'  => strtotime( $parts[0] . ' 23:59' ) < time(),
				'label' => wp_date( 'l j F Y', $ts ) . ( ! empty( $parts[1] ) ? ', ' . $parts[1] : '' ) . ( ! empty( $parts[2] ) ? ', ' . $parts[2] : '' ),
			];
		}
		uasort( $out, static fn( $a, $b ) => $a['ts'] <=> $b['ts'] );
		return $out;
	}

	/** Aanmeldingen voor één datum. */
	public static function signups( int $tid, string $session ): array {
		return self::subs( [
			[ 'key' => 'nexr_training_id', 'value' => $tid ],
			[ 'key' => 'nexr_session', 'value' => $session ],
		], 500, [ 'orderby' => 'date', 'order' => 'ASC' ] );
	}

	/** Deelnemers die een plek hebben (nieuw of bevestigd). */
	public static function taken( int $tid, string $session ): int {
		$n = 0;
		foreach ( self::signups( $tid, $session ) as $s ) {
			if ( in_array( (string) get_post_meta( $s->ID, 'nexr_status', true ), [ 'new', 'confirmed' ], true ) ) {
				$n += max( 1, (int) ( self::f( $s->ID )['deelnemers'] ?? 1 ) );
			}
		}
		return $n;
	}

	public static function capacity( int $tid ): int {
		return (int) get_post_meta( $tid, 'nexr_capacity', true );
	}

	/** Vrije plekken, of null als er geen maximum is. */
	public static function places_left( int $tid, string $session ): ?int {
		$cap = self::capacity( $tid );
		return $cap > 0 ? max( 0, $cap - self::taken( $tid, $session ) ) : null;
	}

	/** Bij bevestigen of wachtlijst krijgt de klant automatisch een e-mail. */
	public static function status_mail( int $id, string $old, string $new ): void {
		if ( 'training' !== get_post_meta( $id, 'nexr_type', true ) || $old === $new ) {
			return;
		}
		$key = [ 'confirmed' => 'training_status', 'waitlist' => 'training_waitlist' ][ $new ] ?? '';
		$to  = (string) get_post_meta( $id, 'nexr_email', true );
		if ( ! $key || ! is_email( $to ) ) {
			return;
		}
		$f    = self::f( $id );
		$u    = get_userdata( (int) get_post_meta( $id, 'nexr_user_id', true ) );
		$n    = max( 1, (int) ( $f['deelnemers'] ?? 1 ) );
		Nexr_Email_Templates::send( $key, $to, [
			'voornaam' => $u ? ( $u->first_name ?: $u->display_name ) : '',
			'training' => (string) ( $f['training'] ?? '' ),
			'datum'    => (string) ( $f['datum'] ?? '' ),
			'aantal'   => $n . ' ' . ( 1 === $n ? 'deelnemer' : 'deelnemers' ),
		] );
	}

	/* ---------------------------------------------------------------------
	 * NexR-uitstraling voor het beheer
	 * ------------------------------------------------------------------- */

	public static function admin_skin(): void {
		if ( ! current_user_can( Nexr_Post_Types::CAP ) ) {
			return;
		}
		?>
		<style id="nexr-admin-skin">
		#adminmenuback,#adminmenuwrap,#adminmenu{background:#000}
		#adminmenu a{color:#EDEDED}
		#adminmenu div.wp-menu-image:before{color:#A6A6A6}
		#adminmenu li.menu-top:hover,#adminmenu li.opensub>a.menu-top,#adminmenu li>a.menu-top:focus{background:#1A1A1A;color:#FF6DB8}
		#adminmenu li.menu-top:hover div.wp-menu-image:before,#adminmenu li>a.menu-top:focus div.wp-menu-image:before{color:#FF6DB8}
		#adminmenu li.wp-has-current-submenu a.wp-has-current-submenu,#adminmenu li.current a.menu-top,#adminmenu .wp-menu-arrow,#adminmenu .wp-menu-arrow div{background:#E00D7C;color:#fff}
		#adminmenu li.wp-has-current-submenu div.wp-menu-image:before,#adminmenu li.current div.wp-menu-image:before{color:#fff}
		#adminmenu .wp-submenu,#adminmenu .wp-has-current-submenu .wp-submenu,#adminmenu .wp-has-current-submenu.opensub .wp-submenu,#adminmenu a.wp-has-current-submenu:focus+.wp-submenu{background:#161616}
		#adminmenu .wp-submenu a{color:#CFCFCF}
		#adminmenu .wp-submenu a:hover,#adminmenu .wp-submenu a:focus{color:#FF6DB8}
		#adminmenu .wp-submenu li.current a,#adminmenu .wp-submenu li.current a:hover{color:#fff;font-weight:600}
		#adminmenu li.wp-has-submenu.wp-not-current-submenu.opensub:hover:after,#adminmenu li.wp-has-submenu.wp-not-current-submenu:focus-within:after{border-right-color:#161616}
		#adminmenu .awaiting-mod,#adminmenu .update-plugins{background:#E00D7C;color:#fff}
		#adminmenu li a.wp-has-current-submenu .update-plugins,#adminmenu li.current a .awaiting-mod{background:#000;color:#fff}
		#collapse-button{color:#A6A6A6}
		#collapse-button:hover,#collapse-button:focus{color:#FF6DB8}
		#wpadminbar{background:#000}
		#wpadminbar .ab-top-menu>li.hover>.ab-item,#wpadminbar .ab-top-menu>li>.ab-item:focus,#wpadminbar:not(.mobile) .ab-top-menu>li:hover>.ab-item{background:#1A1A1A;color:#FF6DB8}
		#wpadminbar .ab-submenu,#wpadminbar .quicklinks .menupop ul.ab-submenu{background:#161616}
		.wp-core-ui .button-primary{background:#E00D7C;border-color:#B80A66;color:#fff}
		.wp-core-ui .button-primary:hover,.wp-core-ui .button-primary:focus{background:#B80A66;border-color:#8F0850;color:#fff}
		.wp-core-ui .button-primary:focus{box-shadow:0 0 0 1px #fff,0 0 0 3px #E00D7C}
		.wp-core-ui .button:not(.button-primary):hover{border-color:#B80A66;color:#B80A66}
		a{color:#B80A66}
		a:hover,a:active{color:#8F0850}
		input[type=checkbox]:checked::before{filter:hue-rotate(110deg) saturate(1.4)}
		input[type=radio]:checked::before{background:#E00D7C}
		input:focus,select:focus,textarea:focus{border-color:#E00D7C!important;box-shadow:0 0 0 1px #E00D7C!important}
		.wrap h1{font-weight:800;letter-spacing:-.01em}
		@media print{#adminmenumain,#wpadminbar,#wpfooter,.nx-noprint,.notice{display:none!important}#wpcontent{margin:0!important}}
		</style>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Dashboard
	 * ------------------------------------------------------------------- */

	/** Kerncijfers bovenaan de startpagina. */
	public static function kpis( int $days ): void {
		$open    = self::open_questions_count();
		$new     = count( self::subs( [ [ 'key' => 'nexr_status', 'value' => [ 'new', 'unconfirmed' ], 'compare' => 'IN' ], [ 'key' => 'nexr_type', 'value' => 'newsletter', 'compare' => '!=' ] ], 500, [ 'fields' => 'ids' ] ) );
		$clients = Nexr_Portal::clients();
		$active  = count( array_filter( $clients, static fn( $c ) => ! Nexr_Admin_Portal::is_blocked( $c->ID ) ) );
		$logins  = count( array_filter( $clients, static fn( $c ) => (int) get_user_meta( $c->ID, 'nexr_last_login', true ) > time() - $days * DAY_IN_SECONDS ) );
		$places  = 0;
		$dates   = 0;
		foreach ( get_posts( [ 'post_type' => 'nexr_training', 'post_status' => 'publish', 'posts_per_page' => 50, 'fields' => 'ids' ] ) as $tid ) {
			foreach ( self::all_sessions( $tid ) as $key => $s ) {
				if ( ! $s['past'] ) {
					++$dates;
					$places += self::taken( $tid, $key );
				}
			}
		}
		$tiles = [
			[ 'Open klantvragen', $open, 'Nog niet afgehandeld', admin_url( 'admin.php?page=nexr-vragen' ), true ],
			[ 'Nieuwe aanvragen', $new, 'Status "Nieuw", alle formulieren', admin_url( 'edit.php?post_type=nexr_submission&nexr_status=new' ), false ],
			[ 'Aangemelde deelnemers', $places, $dates . ' komende trainingsdata', admin_url( 'admin.php?page=nexr-trainingen' ), false ],
			[ 'Actieve klanten', $active, $logins . ' ingelogd in deze periode', admin_url( 'admin.php?page=nexr-klanten' ), false ],
		];
		echo '<h2 class="screen-reader-text">Kerncijfers</h2><ul class="nx-admin__kpis">';
		foreach ( $tiles as [ $label, $value, $sub, $url, $dark ] ) {
			printf( '<li%s><a href="%s"><span>%s</span><b>%d</b><small>%s</small></a></li>', $dark ? ' class="is-dark"' : '', esc_url( $url ), esc_html( $label ), (int) $value, esc_html( $sub ) );
		}
		echo '</ul>';
	}

	/** Staafgrafiek: aanvragen per dag (of per maand bij 12 maanden). Nieuwsbrief telt niet mee. */
	public static function chart( int $days ): void {
		global $wpdb;
		$monthly = $days > 90;
		$since   = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$rows    = $wpdb->get_col( $wpdb->prepare( // phpcs:ignore
			"SELECT p.post_date FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'nexr_type'
			 WHERE p.post_type = 'nexr_submission' AND p.post_status = 'private' AND p.post_date_gmt >= %s AND ( m.meta_value IS NULL OR m.meta_value <> 'newsletter' )",
			$since
		) );
		$buckets = [];
		if ( $monthly ) {
			for ( $i = 11; $i >= 0; $i-- ) {
				$buckets[ wp_date( 'Y-m', strtotime( wp_date( 'Y-m-01' ) . " -{$i} months" ) ) ] = 0;
			}
		} else {
			for ( $i = $days - 1; $i >= 0; $i-- ) {
				$buckets[ wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = 0;
			}
		}
		foreach ( $rows as $d ) {
			$k = substr( (string) $d, 0, $monthly ? 7 : 10 );
			if ( isset( $buckets[ $k ] ) ) {
				++$buckets[ $k ];
			}
		}
		$total = array_sum( $buckets );
		$max   = max( 1, max( $buckets ) );
		$n     = count( $buckets );
		$w     = 720;
		$h     = 180;
		$gap   = $n > 60 ? 1 : 3;
		$bw    = ( $w - ( $n - 1 ) * $gap ) / $n;
		$fmt   = static fn( $k ) => $monthly ? wp_date( 'M Y', strtotime( $k . '-01' ) ) : wp_date( 'j M', strtotime( $k ) );
		echo '<section class="nx-admin__card nx-admin__chartcard" aria-labelledby="nx-a-chart">';
		printf( '<div class="nx-admin__cardhead"><div><h2 id="nx-a-chart">Aanvragen per %s</h2><p class="nx-admin__src">Bron: aanvragen in WordPress (alle formulieren behalve de nieuwsbrief).</p></div><p class="nx-admin__total"><b>%d</b> in deze periode</p></div>', $monthly ? 'maand' : 'dag', (int) $total );
		printf( '<svg class="nx-admin__chart" viewBox="0 0 %d %d" role="img" aria-label="%s" preserveAspectRatio="none">', $w, $h + 4, esc_attr( sprintf( '%d aanvragen in deze periode, hoogste aantal op één %s: %d.', $total, $monthly ? 'maand' : 'dag', max( $buckets ) ) ) );
		foreach ( [ 0.5, 1 ] as $line ) {
			printf( '<line x1="0" x2="%d" y1="%.1f" y2="%.1f" class="grid"/>', $w, $h - $h * $line, $h - $h * $line );
		}
		$x = 0;
		foreach ( $buckets as $k => $v ) {
			$bh = $v ? max( 3, $h * $v / $max ) : 0;
			printf( '<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="%d"><title>%s: %d</title></rect>', $x, $h - $bh, $bw, $bh, $bw > 6 ? 3 : 1, esc_html( $fmt( $k ) ), (int) $v );
			if ( ! $v ) {
				printf( '<rect class="zero" x="%.1f" y="%d" width="%.1f" height="2"/>', $x, $h - 2, $bw );
			}
			$x += $bw + $gap;
		}
		echo '</svg>';
		$keys = array_keys( $buckets );
		printf( '<div class="nx-admin__axis"><span>%s</span><span>max. %d</span><span>%s</span></div>', esc_html( $fmt( $keys[0] ) ), (int) max( $buckets ), esc_html( $fmt( end( $keys ) ) ) );
		echo '<details class="nx-admin__tabledata"><summary>Toon als tabel</summary><table class="widefat striped"><thead><tr><th scope="col">' . ( $monthly ? 'Maand' : 'Dag' ) . '</th><th scope="col">Aanvragen</th></tr></thead><tbody>';
		foreach ( array_reverse( $buckets, true ) as $k => $v ) {
			printf( '<tr><td>%s</td><td>%d</td></tr>', esc_html( $fmt( $k ) ), (int) $v );
		}
		echo '</tbody></table></details></section>';
	}

	/** Kaarten "Open klantvragen" en "Komende trainingen". */
	public static function dashboard_cards(): void {
		echo '<section class="nx-admin__card" aria-labelledby="nx-a-vragen"><h2 id="nx-a-vragen">Open klantvragen</h2><p class="nx-admin__src">Bron: vragen en interesse uit het klantenportaal.</p>';
		$open = self::subs( [ [ 'key' => 'nexr_type', 'value' => 'portal_question' ], [ 'key' => 'nexr_status', 'value' => [ 'new', 'in_progress' ], 'compare' => 'IN' ] ], 5 );
		if ( ! $open ) {
			echo '<div class="nx-admin__empty"><p>Geen open vragen. Alles is beantwoord.</p></div>';
		} else {
			echo '<ul class="nx-admin__list">';
			foreach ( $open as $q ) {
				$f = self::f( $q->ID );
				printf(
					'<li><span><a href="%s"><strong>%s</strong></a><br><small>%s · %s</small></span>%s</li>',
					esc_url( admin_url( 'admin.php?page=nexr-vragen&vraag=' . $q->ID ) ),
					esc_html( (string) ( $f['onderwerp'] ?? '' ) ?: 'Vraag zonder onderwerp' ),
					esc_html( self::client_label( (int) get_post_meta( $q->ID, 'nexr_user_id', true ), (string) $q->post_title ) ),
					esc_html( self::when( $q ) ),
					self::badge( 'portal_question', (string) get_post_meta( $q->ID, 'nexr_status', true ) ) // phpcs:ignore
				);
			}
			echo '</ul>';
		}
		echo '<p class="nx-admin__foot"><a class="button" href="' . esc_url( admin_url( 'admin.php?page=nexr-vragen' ) ) . '">Alle klantvragen</a></p></section>';

		echo '<section class="nx-admin__card" aria-labelledby="nx-a-train"><h2 id="nx-a-train">Komende trainingen</h2><p class="nx-admin__src">Bron: trainingen en aanmeldingen in het klantenportaal.</p>';
		$rows = [];
		foreach ( get_posts( [ 'post_type' => 'nexr_training', 'post_status' => 'publish', 'posts_per_page' => 50 ] ) as $t ) {
			foreach ( self::all_sessions( $t->ID ) as $key => $s ) {
				if ( ! $s['past'] ) {
					$rows[] = [ $s['ts'], $t, $key, $s['label'] ];
				}
			}
		}
		usort( $rows, static fn( $a, $b ) => $a[0] <=> $b[0] );
		if ( ! $rows ) {
			echo '<div class="nx-admin__empty"><p>Er zijn geen komende trainingsdata. Voeg data toe bij Klantenportaal › Trainingen.</p></div>';
		} else {
			echo '<ul class="nx-admin__list">';
			foreach ( array_slice( $rows, 0, 5 ) as [ , $t, $key, $label ] ) {
				$cap   = self::capacity( $t->ID );
				$taken = self::taken( $t->ID, $key );
				printf(
					'<li><span><a href="%s"><strong>%s</strong></a><br><small>%s</small></span><span class="nexr-badge%s">%s</span></li>',
					esc_url( admin_url( 'admin.php?page=nexr-trainingen#t-' . $t->ID . '-' . $key ) ),
					esc_html( get_the_title( $t ) ),
					esc_html( $label ),
					$cap && $taken >= $cap ? ' nexr-badge--new' : '',
					esc_html( $cap ? $taken . ' / ' . $cap . ' plekken' : $taken . ' ' . ( 1 === $taken ? 'deelnemer' : 'deelnemers' ) )
				);
			}
			echo '</ul>';
		}
		echo '<p class="nx-admin__foot"><a class="button" href="' . esc_url( admin_url( 'admin.php?page=nexr-trainingen' ) ) . '">Deelnemerslijsten</a></p></section>';
	}

	/* ---------------------------------------------------------------------
	 * Klantkaart
	 * ------------------------------------------------------------------- */

	public static function render_client_card( int $uid ): void {
		$u = get_userdata( $uid );
		if ( ! $u || ! in_array( Nexr_Portal::ROLE, (array) $u->roles, true ) ) {
			echo '<div class="wrap nx-admin"><h1>Klant niet gevonden</h1><p><a href="' . esc_url( admin_url( 'admin.php?page=nexr-klanten' ) ) . '">Terug naar Klanten</a></p></div>';
			return;
		}
		$blocked = Nexr_Admin_Portal::is_blocked( $uid );
		$org     = (string) get_user_meta( $uid, 'nexr_org', true );
		$can     = current_user_can( 'edit_user', $uid );
		$post    = esc_url( admin_url( 'admin-post.php' ) );
		echo '<div class="wrap nx-admin">';
		echo '<p class="nx-admin__back"><a href="' . esc_url( admin_url( 'admin.php?page=nexr-klanten' ) ) . '">‹ Alle klanten</a></p>';
		echo '<hr class="wp-header-end">';
		Nexr_Admin_Portal::notice();
		?>
		<header class="nx-admin__head">
			<div>
				<p class="nx-admin__eyebrow">Klantkaart</p>
				<h1><?php echo esc_html( $u->display_name ); ?></h1>
				<p><?php echo esc_html( trim( ( $org ? $org . ' · ' : '' ) . $u->user_email ) ); ?></p>
			</div>
			<span class="nexr-badge<?php echo $blocked ? ' nexr-badge--blocked' : ' nexr-badge--light'; ?>"><?php echo $blocked ? 'Toegang ingetrokken' : 'Actief'; ?></span>
		</header>
		<ul class="nx-admin__facts">
			<li><span>Klant sinds</span><b><?php echo esc_html( wp_date( 'j M Y', strtotime( $u->user_registered . ' UTC' ) ) ); ?></b></li>
			<li><span>Laatst ingelogd</span><b><?php echo esc_html( self::last_login( $uid ) ); ?></b></li>
			<li><span>Gebruikersnaam</span><b><?php echo esc_html( $u->user_login ); ?></b></li>
		</ul>
		<div class="nx-admin__grid">
		<?php
		// Materiaal.
		$items = Nexr_Portal::items_for_user( $u );
		echo '<section class="nx-admin__card" aria-labelledby="nx-k-mat"><h2 id="nx-k-mat">Materiaal en planning</h2><p class="nx-admin__src">Wat deze klant in het portaal ziet: alles wat voor deze klant is gedeeld, plus wat voor alle klanten is gedeeld.</p>';
		if ( ! $items ) {
			echo '<div class="nx-admin__empty"><p>Er staat nog niets voor deze klant klaar.</p></div>';
		} else {
			$kinds = Nexr_Portal::KINDS;
			echo '<ul class="nx-admin__list">';
			foreach ( $items as $p ) {
				$for  = array_filter( (array) get_post_meta( $p->ID, 'nexr_clients', true ) );
				$kind = (string) get_post_meta( $p->ID, 'nexr_kind', true );
				printf( '<li><span><a href="%s"><strong>%s</strong></a><br><small>%s</small></span><span class="nexr-badge">%s</span></li>', esc_url( (string) get_edit_post_link( $p->ID ) ), esc_html( get_the_title( $p ) ), esc_html( is_array( $kinds[ $kind ] ?? null ) ? ( $kinds[ $kind ][0] ?? $kind ) : ( $kinds[ $kind ] ?? $kind ) ), $for ? 'Alleen deze klant' . ( count( $for ) > 1 ? ' + ' . ( count( $for ) - 1 ) : '' ) : 'Alle klanten' );
			}
			echo '</ul>';
		}
		if ( current_user_can( 'edit_pages' ) ) {
			echo '<p class="nx-admin__foot"><a class="button button-primary" href="' . esc_url( admin_url( 'post-new.php?post_type=nexr_portal_item&nexr_for=' . $uid ) ) . '">Materiaal delen met deze klant</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=nexr-agenda&klant=' . $uid ) ) . '#nx-ag-form">Afspraak plannen</a></p>';
		}
		echo '</section>';

		// Aanvragen.
		$subs = self::subs( [ [ 'key' => 'nexr_user_id', 'value' => $uid ] ], 50 );
		echo '<section class="nx-admin__card" aria-labelledby="nx-k-req"><h2 id="nx-k-req">Aanvragen, aanmeldingen en vragen</h2><p class="nx-admin__src">Alles wat deze klant via het portaal heeft verstuurd.</p>';
		if ( ! $subs ) {
			echo '<div class="nx-admin__empty"><p>Deze klant heeft nog niets verstuurd.</p></div>';
		} else {
			$defs = Nexr_Forms::definitions();
			echo '<ul class="nx-admin__list">';
			foreach ( $subs as $s ) {
				$type = (string) get_post_meta( $s->ID, 'nexr_type', true );
				$f    = self::f( $s->ID );
				$what = match ( $type ) {
					'training' => trim( ( $f['training'] ?? '' ) . ', ' . ( $f['datum'] ?? '' ), ', ' ),
					'merch'    => str_replace( "\n", ', ', (string) ( $f['bestelling'] ?? '' ) ),
					default    => (string) ( $f['onderwerp'] ?? '' ),
				};
				$url = 'portal_question' === $type ? admin_url( 'admin.php?page=nexr-vragen&vraag=' . $s->ID ) : (string) get_edit_post_link( $s->ID );
				printf( '<li><span><a href="%s"><strong>%s</strong></a><br><small>%s · %s</small></span>%s</li>', esc_url( $url ), esc_html( $defs[ $type ]['label'] ?? $type ), esc_html( $what ), esc_html( self::when( $s ) ), self::badge( $type, (string) get_post_meta( $s->ID, 'nexr_status', true ) ) ); // phpcs:ignore
			}
			echo '</ul>';
		}
		echo '</section>';

		// Notities.
		$notes = array_reverse( (array) get_user_meta( $uid, self::NOTES, true ) );
		echo '<section class="nx-admin__card" aria-labelledby="nx-k-notes"><h2 id="nx-k-notes">Interne notities</h2><p class="nx-admin__src">Alleen zichtbaar voor NexR-medewerkers, nooit voor de klant. Noteer geen gevoelige persoonsgegevens (zoals gezondheid of testuitslagen).</p>';
		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="nexr_extra"><input type="hidden" name="nx_do" value="note_add"><input type="hidden" name="user" value="' . (int) $uid . '">';
		wp_nonce_field( 'nexr_extra_note_' . $uid );
		echo '<p><label for="nx-note" class="screen-reader-text">Nieuwe notitie</label><textarea id="nx-note" name="note" rows="3" class="large-text" maxlength="2000" placeholder="Bijv. afspraak gemaakt over het vervolgtraject" required></textarea></p><p><button class="button button-primary" type="submit">Notitie toevoegen</button></p></form>';
		if ( $notes ) {
			echo '<ul class="nx-admin__notes">';
			foreach ( $notes as $i => $n ) {
				$idx    = count( $notes ) - 1 - $i;
				$author = get_userdata( (int) ( $n['u'] ?? 0 ) );
				printf( '<li><p>%s</p><small>%s · %s</small>', nl2br( esc_html( (string) ( $n['text'] ?? '' ) ) ), esc_html( $author ? $author->display_name : 'Onbekend' ), esc_html( wp_date( 'j M Y, H:i', (int) ( $n['t'] ?? 0 ) ) ) );
				if ( (int) ( $n['u'] ?? 0 ) === get_current_user_id() || current_user_can( 'manage_options' ) ) {
					echo ' <form method="post" action="' . $post . '" class="nx-inline"><input type="hidden" name="action" value="nexr_extra"><input type="hidden" name="nx_do" value="note_delete"><input type="hidden" name="user" value="' . (int) $uid . '"><input type="hidden" name="note" value="' . (int) $idx . '">';
					wp_nonce_field( 'nexr_extra_note_' . $uid );
					echo '<button class="button-link button-link-delete" type="submit" onclick="return confirm(\'Notitie verwijderen?\');">Verwijderen</button></form>';
				}
				echo '</li>';
			}
			echo '</ul>';
		}
		echo '</section>';

		// Gegevens en toegang.
		if ( $can ) {
			echo '<section class="nx-admin__card" aria-labelledby="nx-k-data"><h2 id="nx-k-data">Gegevens en toegang</h2><p class="nx-admin__src">Wijzigingen zijn direct zichtbaar in het portaal van de klant.</p>';
			echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="nexr_extra"><input type="hidden" name="nx_do" value="client_save"><input type="hidden" name="user" value="' . (int) $uid . '">';
			wp_nonce_field( 'nexr_extra_client_' . $uid );
			echo '<div class="nx-admin__form">';
			foreach ( [ 'first_name' => [ 'Voornaam', $u->first_name, 'text' ], 'last_name' => [ 'Achternaam', $u->last_name, 'text' ], 'org' => [ 'Organisatie', $org, 'text' ], 'email' => [ 'E-mailadres', $u->user_email, 'email' ] ] as $k => [ $label, $val, $type ] ) {
				printf( '<p><label for="nx-c-%1$s">%2$s</label><input type="%3$s" id="nx-c-%1$s" name="%1$s" value="%4$s"%5$s></p>', esc_attr( $k ), esc_html( $label ), esc_attr( $type ), esc_attr( (string) $val ), 'email' === $k || 'first_name' === $k ? ' required' : '' );
			}
			echo '</div><p><button class="button button-primary" type="submit">Gegevens opslaan</button></p></form>';
			echo '<form method="post" action="' . $post . '" class="nx-admin__row"><input type="hidden" name="action" value="nexr_admin"><input type="hidden" name="user" value="' . (int) $uid . '"><input type="hidden" name="nx_back" value="card">';
			wp_nonce_field( 'nexr_admin_client_' . $uid );
			printf( '<button class="button" name="nx_do" value="reset" type="submit"%s>Wachtwoordlink sturen</button> ', disabled( $blocked, true, false ) );
			echo $blocked
				? '<button class="button" name="nx_do" value="unblock" type="submit">Toegang herstellen</button>'
				: '<button class="button" name="nx_do" value="block" type="submit" onclick="return confirm(\'Toegang van deze klant intrekken? De klant wordt direct uitgelogd.\');">Toegang intrekken</button>';
			echo '</form></section>';
		}
		echo '</div></div>';
	}

	/* ---------------------------------------------------------------------
	 * Klantvragen
	 * ------------------------------------------------------------------- */

	public static function render_questions(): void {
		if ( ! current_user_can( Nexr_Post_Types::CAP ) ) {
			wp_die( 'Geen toegang.' );
		}
		Nexr_Admin_Portal::styles();
		$id = absint( $_GET['vraag'] ?? 0 ); // phpcs:ignore
		if ( $id && 'portal_question' === get_post_meta( $id, 'nexr_type', true ) ) {
			self::render_question( $id );
			return;
		}
		$view  = sanitize_key( $_GET['toon'] ?? 'open' ); // phpcs:ignore
		$meta  = [ [ 'key' => 'nexr_type', 'value' => 'portal_question' ] ];
		$views = [ 'open' => [ 'new', 'in_progress' ], 'done' => [ 'done' ], 'all' => [] ];
		$view  = isset( $views[ $view ] ) ? $view : 'open';
		if ( $views[ $view ] ) {
			$meta[] = [ 'key' => 'nexr_status', 'value' => $views[ $view ], 'compare' => 'IN' ];
		}
		$qs = self::subs( $meta, 100 );
		echo '<div class="wrap nx-admin"><h1>Klantvragen</h1>';
		Nexr_Admin_Portal::notice();
		echo '<p>Vragen en interesse (bijvoorbeeld voor de PIP-training) uit het klantenportaal. Je antwoord gaat per e-mail naar de klant en staat ook in het portaal bij "Mijn aanvragen".</p>';
		echo '<nav class="nx-admin__tabs" aria-label="Filter">';
		foreach ( [ 'open' => 'Open (' . self::open_questions_count() . ')', 'done' => 'Afgehandeld', 'all' => 'Alles' ] as $k => $label ) {
			printf( '<a href="%s"%s>%s</a>', esc_url( admin_url( 'admin.php?page=nexr-vragen&toon=' . $k ) ), $k === $view ? ' aria-current="page"' : '', esc_html( $label ) );
		}
		echo '</nav>';
		if ( ! $qs ) {
			echo '<div class="nx-admin__empty"><p>' . ( 'open' === $view ? 'Geen open vragen. Alles is beantwoord.' : 'Geen vragen gevonden.' ) . '</p></div></div>';
			return;
		}
		echo '<table class="widefat striped nx-admin__table"><thead><tr><th scope="col">Onderwerp</th><th scope="col">Klant</th><th scope="col">Ontvangen</th><th scope="col">Antwoorden</th><th scope="col">Status</th></tr></thead><tbody>';
		foreach ( $qs as $q ) {
			$f = self::f( $q->ID );
			printf(
				'<tr><td><a href="%s"><strong>%s</strong></a><br><small>%s</small></td><td>%s</td><td>%s</td><td>%d</td><td>%s</td></tr>',
				esc_url( admin_url( 'admin.php?page=nexr-vragen&vraag=' . $q->ID ) ),
				esc_html( (string) ( $f['onderwerp'] ?? '' ) ?: 'Vraag zonder onderwerp' ),
				esc_html( wp_trim_words( (string) ( $f['bericht'] ?? '' ), 14 ) ),
				self::client_link( (int) get_post_meta( $q->ID, 'nexr_user_id', true ), (string) $q->post_title ), // phpcs:ignore
				esc_html( self::when( $q ) ),
				count( (array) get_post_meta( $q->ID, self::ANSWERS, true ) ),
				self::badge( 'portal_question', (string) get_post_meta( $q->ID, 'nexr_status', true ) ) // phpcs:ignore
			);
		}
		echo '</tbody></table></div>';
	}

	private static function render_question( int $id ): void {
		$q       = get_post( $id );
		$f       = self::f( $id );
		$uid     = (int) get_post_meta( $id, 'nexr_user_id', true );
		$status  = (string) get_post_meta( $id, 'nexr_status', true );
		$answers = array_filter( (array) get_post_meta( $id, self::ANSWERS, true ) );
		echo '<div class="wrap nx-admin"><p class="nx-admin__back"><a href="' . esc_url( admin_url( 'admin.php?page=nexr-vragen' ) ) . '">‹ Alle klantvragen</a></p>';
		Nexr_Admin_Portal::notice();
		printf( '<h1>%s</h1>', esc_html( (string) ( $f['onderwerp'] ?? '' ) ?: 'Vraag zonder onderwerp' ) );
		printf( '<p>Van %s · %s · %s</p>', self::client_link( $uid, (string) $q->post_title ), esc_html( self::when( $q ) ), self::badge( 'portal_question', $status ) ); // phpcs:ignore
		echo '<div class="nx-admin__thread">';
		printf( '<article class="nx-admin__msg"><header><strong>%s</strong><small>%s</small></header><p>%s</p></article>', esc_html( self::client_label( $uid, (string) $q->post_title ) ), esc_html( self::when( $q ) ), nl2br( esc_html( (string) ( $f['bericht'] ?? '' ) ) ) );
		foreach ( $answers as $a ) {
			$by = get_userdata( (int) ( $a['u'] ?? 0 ) );
			printf( '<article class="nx-admin__msg is-nexr"><header><strong>%s (NexR)</strong><small>%s</small></header><p>%s</p></article>', esc_html( $by ? $by->display_name : 'NexR' ), esc_html( wp_date( 'j M Y, H:i', (int) ( $a['t'] ?? 0 ) ) ), nl2br( esc_html( (string) ( $a['text'] ?? '' ) ) ) );
		}
		echo '</div>';
		echo '<form class="nx-admin__card" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nexr_extra"><input type="hidden" name="nx_do" value="answer"><input type="hidden" name="vraag" value="' . (int) $id . '">';
		wp_nonce_field( 'nexr_extra_answer_' . $id );
		echo '<h2><label for="nx-answer">Beantwoorden</label></h2><p class="nx-admin__src">De klant krijgt je antwoord per e-mail (tekst aanpassen bij NexR › E-mails) en ziet het in het portaal.</p>';
		echo '<p><textarea id="nx-answer" name="answer" rows="6" class="large-text" maxlength="5000" required></textarea></p>';
		echo '<p><label><input type="checkbox" name="keep_open" value="1"> Vraag openhouden (status "In behandeling")</label></p>';
		echo '<p><button class="button button-primary" type="submit">Antwoord versturen</button></p></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nx-admin__row"><input type="hidden" name="action" value="nexr_extra"><input type="hidden" name="nx_do" value="q_status"><input type="hidden" name="vraag" value="' . (int) $id . '">';
		wp_nonce_field( 'nexr_extra_answer_' . $id );
		echo 'Zonder antwoord de status wijzigen: ';
		foreach ( [ 'in_progress' => 'In behandeling', 'done' => 'Afgehandeld' ] as $k => $label ) {
			printf( '<button class="button" name="status" value="%s" type="submit"%s>%s</button> ', esc_attr( $k ), disabled( $status, $k, false ), esc_html( $label ) );
		}
		echo '</form></div>';
	}

	/* ---------------------------------------------------------------------
	 * Trainingen: deelnemerslijsten
	 * ------------------------------------------------------------------- */

	public static function render_trainings(): void {
		if ( ! current_user_can( Nexr_Post_Types::CAP ) ) {
			wp_die( 'Geen toegang.' );
		}
		Nexr_Admin_Portal::styles();
		$past = ! empty( $_GET['voorbij'] ); // phpcs:ignore
		echo '<div class="wrap nx-admin"><h1>Trainingen</h1>';
		Nexr_Admin_Portal::notice();
		echo '<p class="nx-noprint">Aanmeldingen per training en datum. Bij <strong>Bevestigen</strong> of <strong>Wachtlijst</strong> krijgt de klant automatisch een e-mail. Data, prijs en maximaal aantal deelnemers pas je aan bij de training zelf.</p>';
		echo '<p class="nx-noprint"><a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=nexr_training' ) ) . '">Trainingen bewerken</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=nexr-trainingen' . ( $past ? '' : '&voorbij=1' ) ) ) . '">' . ( $past ? 'Alleen komende data' : 'Ook voorbije data tonen' ) . '</a> <button type="button" class="button" onclick="window.print()">Afdrukken</button></p>';
		$trainings = get_posts( [ 'post_type' => 'nexr_training', 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => 'menu_order title', 'order' => 'ASC' ] );
		if ( ! $trainings ) {
			echo '<div class="nx-admin__empty"><p>Er zijn nog geen gepubliceerde trainingen.</p></div></div>';
			return;
		}
		foreach ( $trainings as $t ) {
			$mode = (string) get_post_meta( $t->ID, 'nexr_mode', true ) ?: 'signup';
			$cap  = self::capacity( $t->ID );
			echo '<section class="nx-admin__card nx-admin__training" aria-labelledby="nx-t-' . (int) $t->ID . '">';
			printf( '<div class="nx-admin__cardhead"><div><h2 id="nx-t-%d">%s</h2><p class="nx-admin__src">%s</p></div><a class="button nx-noprint" href="%s">Bewerken</a></div>', (int) $t->ID, esc_html( get_the_title( $t ) ), esc_html( 'contact' === $mode ? 'Interesse doorgeven: aanvragen komen binnen bij Klantvragen.' : ( $cap ? 'Maximaal ' . $cap . ' deelnemers per datum. Daarna komen aanmeldingen op de wachtlijst.' : 'Geen maximum aantal deelnemers ingesteld.' ) ), esc_url( (string) get_edit_post_link( $t->ID ) ) );
			if ( 'contact' === $mode ) {
				$interest = self::subs( [ [ 'key' => 'nexr_type', 'value' => 'portal_question' ], [ 'key' => 'nexr_training_id', 'value' => $t->ID ] ], 50 );
				if ( $interest ) {
					echo '<ul class="nx-admin__list">';
					foreach ( $interest as $q ) {
						printf( '<li><span><a href="%s"><strong>%s</strong></a><br><small>%s</small></span>%s</li>', esc_url( admin_url( 'admin.php?page=nexr-vragen&vraag=' . $q->ID ) ), esc_html( self::client_label( (int) get_post_meta( $q->ID, 'nexr_user_id', true ), (string) $q->post_title ) ), esc_html( self::when( $q ) ), self::badge( 'portal_question', (string) get_post_meta( $q->ID, 'nexr_status', true ) ) ); // phpcs:ignore
					}
					echo '</ul>';
				} else {
					echo '<div class="nx-admin__empty"><p>Nog geen interesse ontvangen.</p></div>';
				}
				echo '</section>';
				continue;
			}
			$sessions = array_filter( self::all_sessions( $t->ID ), static fn( $s ) => $past || ! $s['past'] );
			if ( ! $sessions ) {
				echo '<div class="nx-admin__empty"><p>Geen ' . ( $past ? '' : 'komende ' ) . 'data. Voeg data toe bij de training.</p></div></section>';
				continue;
			}
			foreach ( $sessions as $key => $s ) {
				$subs  = self::signups( $t->ID, $key );
				$taken = self::taken( $t->ID, $key );
				$conf  = 0;
				$wait  = 0;
				foreach ( $subs as $x ) {
					$st = (string) get_post_meta( $x->ID, 'nexr_status', true );
					$n  = max( 1, (int) ( self::f( $x->ID )['deelnemers'] ?? 1 ) );
					$conf += 'confirmed' === $st ? $n : 0;
					$wait += 'waitlist' === $st ? $n : 0;
				}
				printf( '<div class="nx-admin__session" id="t-%d-%s"><h3>%s%s</h3>', (int) $t->ID, esc_attr( $key ), esc_html( ucfirst( $s['label'] ) ), $s['past'] ? ' <span class="nexr-badge">Voorbij</span>' : '' );
				printf( '<p class="nx-admin__counts"><span><b>%d</b>%s</span><span><b>%d</b>bevestigd</span><span><b>%d</b>op de wachtlijst</span></p>', $taken, $cap ? ' / ' . $cap . ' plekken bezet' : ' aangemeld', $conf, $wait );
				if ( ! $subs ) {
					echo '<p class="nx-admin__src">Nog geen aanmeldingen voor deze datum.</p></div>';
					continue;
				}
				echo '<table class="widefat striped nx-admin__table"><thead><tr><th scope="col">Klant</th><th scope="col">Deelnemers</th><th scope="col">Namen en opmerking</th><th scope="col">Status</th><th scope="col" class="nx-noprint">Acties</th></tr></thead><tbody>';
				foreach ( $subs as $x ) {
					$f  = self::f( $x->ID );
					$st = (string) get_post_meta( $x->ID, 'nexr_status', true );
					echo '<tr><td>' . self::client_link( (int) get_post_meta( $x->ID, 'nexr_user_id', true ), (string) $x->post_title ) . '<br><small>' . esc_html( self::when( $x ) ) . '</small></td>'; // phpcs:ignore
					echo '<td>' . (int) ( $f['deelnemers'] ?? 1 ) . '</td>';
					echo '<td>' . nl2br( esc_html( trim( (string) ( $f['namen'] ?? '' ) ) ) ) . ( ! empty( $f['opmerking'] ) ? '<br><em>' . esc_html( (string) $f['opmerking'] ) . '</em>' : '' ) . '</td>';
					echo '<td>' . self::badge( 'training', $st ) . '</td><td class="nx-noprint">'; // phpcs:ignore
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nx-inline"><input type="hidden" name="action" value="nexr_extra"><input type="hidden" name="nx_do" value="t_status"><input type="hidden" name="sub" value="' . (int) $x->ID . '">';
					wp_nonce_field( 'nexr_extra_t_' . $x->ID );
					foreach ( [ 'confirmed' => 'Bevestigen', 'waitlist' => 'Wachtlijst', 'cancelled' => 'Annuleren' ] as $k => $label ) {
						if ( $k !== $st ) {
							printf( '<button class="button button-small%s" name="status" value="%s" type="submit"%s>%s</button> ', 'confirmed' === $k ? ' button-primary' : '', esc_attr( $k ), 'cancelled' === $k ? ' onclick="return confirm(\'Aanmelding annuleren?\');"' : '', esc_html( $label ) );
						}
					}
					echo '</form></td></tr>';
				}
				echo '</tbody></table></div>';
			}
			echo '</section>';
		}
		echo '</div>';
	}

	/* ---------------------------------------------------------------------
	 * Mededeling bovenaan de website
	 * ------------------------------------------------------------------- */

	public static function announcement_data(): array {
		return wp_parse_args( (array) get_option( self::ANNOUNCEMENT, [] ), [ 'on' => '', 'text' => '', 'label' => '', 'url' => '', 'until' => '' ] );
	}

	private static function announcement_live(): bool {
		$a = self::announcement_data();
		return $a['on'] && '' !== trim( $a['text'] ) && ( ! $a['until'] || strtotime( $a['until'] . ' 23:59:59' ) >= current_time( 'timestamp' ) );
	}

	public static function announcement_form(): void {
		$a = self::announcement_data();
		echo '<form class="nx-admin__card" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:16px"><input type="hidden" name="action" value="nexr_extra"><input type="hidden" name="nx_do" value="announcement">';
		wp_nonce_field( 'nexr_extra_announcement' );
		echo '<h2>Mededeling bovenaan de website</h2><p class="nx-admin__src">Een smalle balk boven de menubalk op elke pagina, bijvoorbeeld voor een nieuwe trainingsdatum of een vakantiesluiting. Status: <strong>' . ( self::announcement_live() ? 'zichtbaar' : 'niet zichtbaar' ) . '</strong>.</p>';
		printf( '<p><label><input type="checkbox" name="on" value="1"%s> Mededeling tonen</label></p>', checked( (bool) $a['on'], true, false ) );
		echo '<div class="nx-admin__form">';
		printf( '<p style="grid-column:1/-1"><label for="nx-an-text">Tekst (max. 140 tekens)</label><input type="text" id="nx-an-text" name="text" maxlength="140" value="%s"></p>', esc_attr( $a['text'] ) );
		printf( '<p><label for="nx-an-label">Linktekst (optioneel)</label><input type="text" id="nx-an-label" name="label" maxlength="40" value="%s" placeholder="Bijv. Lees meer"></p>', esc_attr( $a['label'] ) );
		printf( '<p><label for="nx-an-url">Link (optioneel)</label><input type="url" id="nx-an-url" name="url" value="%s"></p>', esc_attr( $a['url'] ) );
		printf( '<p><label for="nx-an-until">Tonen tot en met (optioneel)</label><input type="date" id="nx-an-until" name="until" value="%s"></p>', esc_attr( $a['until'] ) );
		echo '</div><p><button type="submit" class="button button-primary">Mededeling opslaan</button></p></form>';
	}

	public static function announcement(): void {
		if ( ! self::announcement_live() || is_admin() ) {
			return;
		}
		$a = self::announcement_data();
		$h = substr( md5( $a['text'] . $a['url'] ), 0, 8 );
		echo '<div class="nx-announce" role="region" aria-label="Mededeling" data-nx-announce="' . esc_attr( $h ) . '"><p>' . esc_html( $a['text'] );
		if ( $a['url'] ) {
			echo ' <a href="' . esc_url( $a['url'] ) . '">' . esc_html( $a['label'] ?: 'Lees meer' ) . '</a>';
		}
		echo '</p><button type="button" aria-label="Mededeling sluiten">&times;</button></div>';
		echo "<script>(function(){var b=document.querySelector('[data-nx-announce]');if(!b)return;var k='nx-announce-'+b.dataset.nxAnnounce;try{if(sessionStorage.getItem(k)){b.remove();return}}catch(e){}b.querySelector('button').addEventListener('click',function(){try{sessionStorage.setItem(k,'1')}catch(e){}b.remove()})})();</script>";
	}

	public static function announcement_css(): void {
		if ( self::announcement_live() ) {
			echo '<style>.nx-announce{position:relative;z-index:60;display:flex;align-items:center;justify-content:center;gap:.75rem;padding:.55rem 3rem;background:#000;color:#fff;font-size:.92rem;text-align:center}.nx-announce p{margin:0}.nx-announce a{color:#fff;font-weight:700;text-decoration:underline;text-decoration-color:#E00D7C;text-underline-offset:3px}.nx-announce a:focus-visible,.nx-announce button:focus-visible{outline:2px solid #FF4FA8;outline-offset:2px}.nx-announce button{position:absolute;right:.75rem;top:50%;transform:translateY(-50%);width:2rem;height:2rem;border:0;border-radius:999px;background:transparent;color:#fff;font-size:1.3rem;line-height:1;cursor:pointer}.nx-announce button:hover{background:rgba(255,255,255,.15)}</style>';
		}
	}

	/* ---------------------------------------------------------------------
	 * Medewerkers en logboek
	 * ------------------------------------------------------------------- */

	public static function render_team(): void {
		if ( ! current_user_can( 'list_users' ) ) {
			wp_die( 'Geen toegang.' );
		}
		Nexr_Admin_Portal::styles();
		$staff = get_users( [ 'role__in' => [ 'administrator', Nexr_Admin_Portal::MANAGER, 'editor' ], 'orderby' => 'display_name' ] );
		$roles = wp_roles()->get_names();
		echo '<div class="wrap nx-admin"><h1>Medewerkers en logboek</h1>';
		Nexr_Admin_Portal::notice();
		echo '<p>Wie het beheer kan gebruiken, en wie wat heeft gedaan. Klanten staan hier niet bij; die vind je bij Klanten.</p>';
		echo '<section class="nx-admin__card" aria-labelledby="nx-team"><h2 id="nx-team">Medewerkers (' . count( $staff ) . ')</h2><p class="nx-admin__src"><strong>NexR-beheerder</strong>: inhoud, aanvragen, klanten en website-gegevens. <strong>Administrator</strong>: daarnaast plugins, thema en alle instellingen. Geef iemand alleen de rol die nodig is.</p>';
		echo '<table class="widefat striped nx-admin__table"><thead><tr><th scope="col">Naam</th><th scope="col">E-mailadres</th><th scope="col">Rol</th><th scope="col">Laatst ingelogd</th></tr></thead><tbody>';
		foreach ( $staff as $s ) {
			$r = array_map( static fn( $x ) => translate_user_role( $roles[ $x ] ?? $x ), (array) $s->roles );
			printf( '<tr><td><strong>%s</strong>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( $s->display_name ), get_current_user_id() === $s->ID ? ' <small>(jij)</small>' : '', esc_html( $s->user_email ), esc_html( implode( ', ', $r ) ), esc_html( self::last_login( $s->ID ) ) );
		}
		echo '</tbody></table>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:18px"><input type="hidden" name="action" value="nexr_extra"><input type="hidden" name="nx_do" value="staff_invite">';
			wp_nonce_field( 'nexr_extra_staff' );
			echo '<h3>Medewerker toevoegen</h3><p class="nx-admin__src">Wordt aangemaakt als <strong>NexR-beheerder</strong> en krijgt een e-mail om zelf een wachtwoord in te stellen. Een andere rol geef je bij Gebruikers.</p><div class="nx-admin__form">';
			echo '<p><label for="nx-s-first">Voornaam *</label><input type="text" id="nx-s-first" name="first_name" required autocomplete="off"></p><p><label for="nx-s-last">Achternaam</label><input type="text" id="nx-s-last" name="last_name" autocomplete="off"></p><p><label for="nx-s-email">E-mailadres *</label><input type="email" id="nx-s-email" name="email" required autocomplete="off"></p>';
			echo '</div><p><button class="button button-primary" type="submit">Uitnodiging versturen</button></p></form>';
		}
		echo '</section>';

		$log = Nexr_Audit_Log::entries( 150 );
		echo '<section class="nx-admin__card" aria-labelledby="nx-log" style="margin-top:16px"><h2 id="nx-log">Logboek</h2><p class="nx-admin__src">De laatste acties van medewerkers in het beheer (bewaart de laatste ' . (int) Nexr_Audit_Log::MAX . '). Geen bezoekers, geen IP-adressen en geen inhoud van aanvragen.</p>';
		if ( ! $log ) {
			echo '<div class="nx-admin__empty"><p>Nog geen acties vastgelegd.</p></div>';
		} else {
			echo '<table class="widefat striped nx-admin__table"><thead><tr><th scope="col">Wanneer</th><th scope="col">Wie</th><th scope="col">Wat</th><th scope="col">Waarover</th></tr></thead><tbody>';
			foreach ( $log as $e ) {
				$who = get_userdata( (int) ( $e['u'] ?? 0 ) );
				printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( wp_date( 'j M Y, H:i', (int) ( $e['t'] ?? 0 ) ) ), esc_html( $who ? $who->display_name : 'Verwijderde gebruiker' ), esc_html( (string) ( $e['a'] ?? '' ) ), esc_html( (string) ( $e['d'] ?? '' ) ) );
			}
			echo '</tbody></table>';
		}
		echo '</section></div>';
	}

	/* ---------------------------------------------------------------------
	 * Verwerking
	 * ------------------------------------------------------------------- */

	private static function go( string $url, string $msg ): void {
		wp_safe_redirect( add_query_arg( 'nx_msg', $msg, $url ) );
		exit;
	}

	public static function handle(): void {
		$do = sanitize_key( wp_unslash( $_POST['nx_do'] ?? '' ) );
		switch ( $do ) {
			case 'note_add':
			case 'note_delete':
				$uid = absint( $_POST['user'] ?? 0 );
				check_admin_referer( 'nexr_extra_note_' . $uid );
				$u = get_userdata( $uid );
				if ( ! $u || ! in_array( Nexr_Portal::ROLE, (array) $u->roles, true ) || ! current_user_can( 'list_users' ) ) {
					wp_die( 'Geen toegang.' );
				}
				$notes = array_values( (array) get_user_meta( $uid, self::NOTES, true ) );
				$notes = array_values( array_filter( $notes ) );
				if ( 'note_add' === $do ) {
					$text = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ), 0, 2000 );
					if ( '' !== trim( $text ) ) {
						$notes[] = [ 't' => time(), 'u' => get_current_user_id(), 'text' => $text ];
						do_action( 'nexr/audit', 'Notitie toegevoegd', 'Klant: ' . $u->display_name );
					}
				} else {
					$i = absint( $_POST['note'] ?? -1 );
					if ( isset( $notes[ $i ] ) && ( (int) $notes[ $i ]['u'] === get_current_user_id() || current_user_can( 'manage_options' ) ) ) {
						array_splice( $notes, $i, 1 );
						do_action( 'nexr/audit', 'Notitie verwijderd', 'Klant: ' . $u->display_name );
					}
				}
				update_user_meta( $uid, self::NOTES, $notes );
				self::go( admin_url( 'admin.php?page=nexr-klanten&klant=' . $uid ) . '#nx-k-notes', 'saved' );

			case 'client_save':
				$uid = absint( $_POST['user'] ?? 0 );
				check_admin_referer( 'nexr_extra_client_' . $uid );
				$u = get_userdata( $uid );
				if ( ! $u || ! in_array( Nexr_Portal::ROLE, (array) $u->roles, true ) || ! current_user_can( 'edit_user', $uid ) ) {
					wp_die( 'Geen toegang.' );
				}
				$back  = admin_url( 'admin.php?page=nexr-klanten&klant=' . $uid );
				$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
				$first = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
				$last  = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
				if ( ! is_email( $email ) || '' === $first ) {
					self::go( $back, 'invalid' );
				}
				$other = email_exists( $email );
				if ( $other && (int) $other !== $uid ) {
					self::go( $back, 'exists' );
				}
				$r = wp_update_user( [ 'ID' => $uid, 'user_email' => $email, 'first_name' => $first, 'last_name' => $last, 'display_name' => trim( $first . ' ' . $last ) ] );
				if ( is_wp_error( $r ) ) {
					self::go( $back, 'error' );
				}
				update_user_meta( $uid, 'nexr_org', sanitize_text_field( wp_unslash( $_POST['org'] ?? '' ) ) );
				do_action( 'nexr/audit', 'Klantgegevens gewijzigd', trim( $first . ' ' . $last ) );
				self::go( $back, 'saved' );

			case 'answer':
			case 'q_status':
				$id = absint( $_POST['vraag'] ?? 0 );
				check_admin_referer( 'nexr_extra_answer_' . $id );
				if ( ! current_user_can( Nexr_Post_Types::CAP ) || 'portal_question' !== get_post_meta( $id, 'nexr_type', true ) ) {
					wp_die( 'Geen toegang.' );
				}
				$back = admin_url( 'admin.php?page=nexr-vragen&vraag=' . $id );
				if ( 'q_status' === $do ) {
					$st = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) );
					if ( in_array( $st, [ 'in_progress', 'done' ], true ) ) {
						Nexr_Submissions_Admin::set_status( $id, $st );
					}
					self::go( $back, 'saved' );
				}
				$text = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['answer'] ?? '' ) ), 0, 5000 );
				if ( '' === trim( $text ) ) {
					self::go( $back, 'invalid_answer' );
				}
				$answers   = array_values( array_filter( (array) get_post_meta( $id, self::ANSWERS, true ) ) );
				$answers[] = [ 't' => time(), 'u' => get_current_user_id(), 'text' => $text ];
				update_post_meta( $id, self::ANSWERS, $answers );
				Nexr_Submissions_Admin::set_status( $id, empty( $_POST['keep_open'] ) ? 'done' : 'in_progress' );
				$f  = self::f( $id );
				$to = (string) get_post_meta( $id, 'nexr_email', true );
				$u  = get_userdata( (int) get_post_meta( $id, 'nexr_user_id', true ) );
				if ( is_email( $to ) ) {
					Nexr_Email_Templates::send( 'question_answer', $to, [
						'voornaam'  => $u ? ( $u->first_name ?: $u->display_name ) : '',
						'onderwerp' => (string) ( $f['onderwerp'] ?? 'je vraag' ),
						'antwoord'  => $text,
						'portaal'   => Nexr_Portal::url( [], 'aanvragen' ),
					] );
				}
				do_action( 'nexr/audit', 'Klantvraag beantwoord', (string) ( $f['onderwerp'] ?? '' ) . ' #' . $id );
				self::go( $back, 'answered' );

			case 't_status':
				$id = absint( $_POST['sub'] ?? 0 );
				check_admin_referer( 'nexr_extra_t_' . $id );
				if ( ! current_user_can( Nexr_Post_Types::CAP ) || 'training' !== get_post_meta( $id, 'nexr_type', true ) ) {
					wp_die( 'Geen toegang.' );
				}
				$st = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) );
				if ( in_array( $st, [ 'confirmed', 'waitlist', 'cancelled' ], true ) ) {
					Nexr_Submissions_Admin::set_status( $id, $st );
				}
				$tid = (int) get_post_meta( $id, 'nexr_training_id', true );
				self::go( admin_url( 'admin.php?page=nexr-trainingen' ) . '#t-' . $tid . '-' . sanitize_key( (string) get_post_meta( $id, 'nexr_session', true ) ), 'confirmed' === $st || 'waitlist' === $st ? 'status_mailed' : 'saved' );

			case 'announcement':
				check_admin_referer( 'nexr_extra_announcement' );
				if ( ! current_user_can( 'edit_theme_options' ) ) {
					wp_die( 'Geen toegang.' );
				}
				$until = sanitize_text_field( wp_unslash( $_POST['until'] ?? '' ) );
				update_option( self::ANNOUNCEMENT, [
					'on'    => empty( $_POST['on'] ) ? '' : '1',
					'text'  => mb_substr( sanitize_text_field( wp_unslash( $_POST['text'] ?? '' ) ), 0, 140 ),
					'label' => mb_substr( sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ), 0, 40 ),
					'url'   => esc_url_raw( trim( (string) wp_unslash( $_POST['url'] ?? '' ) ) ),
					'until' => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $until ) ? $until : '',
				] );
				do_action( 'nexr/audit', 'Mededeling op de website aangepast', empty( $_POST['on'] ) ? 'uit' : 'aan' );
				self::go( admin_url( 'admin.php?page=nexr-website' ), 'saved' );

			case 'staff_invite':
				check_admin_referer( 'nexr_extra_staff' );
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( 'Geen toegang.' );
				}
				$back  = admin_url( 'admin.php?page=nexr-team' );
				$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
				$first = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
				$last  = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
				if ( ! is_email( $email ) || '' === $first ) {
					self::go( $back, 'invalid' );
				}
				if ( email_exists( $email ) ) {
					self::go( $back, 'exists' );
				}
				$login = sanitize_user( strtolower( strtok( $email, '@' ) ), true ) ?: 'medewerker';
				$base  = $login;
				for ( $i = 2; username_exists( $login ); $i++ ) {
					$login = $base . $i;
				}
				$id = wp_insert_user( [ 'user_login' => $login, 'user_email' => $email, 'user_pass' => wp_generate_password( 32, true, true ), 'first_name' => $first, 'last_name' => $last, 'display_name' => trim( $first . ' ' . $last ), 'role' => Nexr_Admin_Portal::MANAGER ] );
				if ( is_wp_error( $id ) ) {
					self::go( $back, 'error' );
				}
				Nexr_Admin_Portal::send_password_link( get_userdata( $id ), 'staff_invite' );
				do_action( 'nexr/audit', 'Medewerker toegevoegd', trim( $first . ' ' . $last ) . ' (NexR-beheerder)' );
				self::go( $back, 'staff_invited' );
		}
		wp_safe_redirect( Nexr_Admin_Portal::url() );
		exit;
	}
}
