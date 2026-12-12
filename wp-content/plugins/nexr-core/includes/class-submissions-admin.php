<?php
defined( 'ABSPATH' ) || exit;

/**
 * Beheer van aanvragen: overzicht met filters, status en interne notitie, mail-log en dashboardwidget.
 * Toegang: capability 'nexr_manage_submissions' (beheerder en redacteur).
 */
class Nexr_Submissions_Admin {

	public static function init(): void {
		add_filter( 'manage_nexr_submission_posts_columns', [ __CLASS__, 'columns' ] );
		add_action( 'manage_nexr_submission_posts_custom_column', [ __CLASS__, 'column' ], 10, 2 );
		add_filter( 'manage_edit-nexr_submission_sortable_columns', static fn( $c ) => $c + [ 'nexr_date' => 'date' ] );
		add_action( 'restrict_manage_posts', [ __CLASS__, 'filters' ] );
		add_action( 'pre_get_posts', [ __CLASS__, 'apply_filters' ] );
		add_filter( 'post_row_actions', [ __CLASS__, 'row_actions' ], 10, 2 );
		add_filter( 'bulk_actions-edit-nexr_submission', [ __CLASS__, 'bulk_actions' ] );
		add_filter( 'handle_bulk_actions-edit-nexr_submission', [ __CLASS__, 'handle_bulk' ], 10, 3 );
		add_action( 'add_meta_boxes_nexr_submission', [ __CLASS__, 'meta_boxes' ] );
		add_action( 'save_post_nexr_submission', [ __CLASS__, 'save' ], 10, 2 );
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'admin_head', [ __CLASS__, 'css' ] );
		add_action( 'wp_dashboard_setup', [ __CLASS__, 'dashboard' ] );
		add_filter( 'views_edit-nexr_submission', [ __CLASS__, 'views' ] );
		add_action( 'admin_notices', [ __CLASS__, 'notices' ] );
	}

	public static function type_label( string $type ): string {
		$defs = Nexr_Forms::definitions();
		return $defs[ $type ]['label'] ?? $type;
	}

	public static function status_label( string $type, string $status ): string {
		$s = Nexr_Forms::statuses( $type );
		return $s[ $status ] ?? $status;
	}

	/* --- Overzicht -------------------------------------------------------- */

	public static function columns( array $cols ): array {
		return [
			'cb'          => $cols['cb'] ?? '',
			'title'       => 'Aanvraag',
			'nexr_type'   => 'Soort',
			'nexr_person' => 'Naam',
			'nexr_status' => 'Status',
			'nexr_date'   => 'Ontvangen',
		];
	}

	public static function column( string $col, int $id ): void {
		$type = (string) get_post_meta( $id, 'nexr_type', true );
		switch ( $col ) {
			case 'nexr_type':
				printf( '<a href="%s">%s</a>', esc_url( add_query_arg( [ 'post_type' => 'nexr_submission', 'nexr_type' => $type ], admin_url( 'edit.php' ) ) ), esc_html( self::type_label( $type ) ) );
				break;
			case 'nexr_person':
				echo esc_html( (string) get_post_meta( $id, 'nexr_name', true ) ?: '—' );
				break;
			case 'nexr_status':
				$st = (string) get_post_meta( $id, 'nexr_status', true );
				printf( '<span class="nexr-badge nexr-badge--%s">%s</span>', esc_attr( $st ), esc_html( self::status_label( $type, $st ) ) );
				break;
			case 'nexr_date':
				echo esc_html( get_the_date( 'j M Y, H:i', $id ) );
				break;
		}
	}

	public static function filters( string $post_type ): void {
		if ( 'nexr_submission' !== $post_type ) {
			return;
		}
		$cur_t = sanitize_key( wp_unslash( $_GET['nexr_type'] ?? '' ) );
		$cur_s = sanitize_key( wp_unslash( $_GET['nexr_status'] ?? '' ) );
		echo '<label class="screen-reader-text" for="nexr_type_filter">Filter op soort</label><select name="nexr_type" id="nexr_type_filter"><option value="">Alle soorten</option>';
		foreach ( Nexr_Forms::definitions() as $key => $def ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $cur_t, $key, false ), esc_html( $def['label'] ) );
		}
		echo '</select>';
		$all = [];
		foreach ( Nexr_Forms::definitions() as $key => $def ) {
			if ( $cur_t && $cur_t !== $key ) {
				continue;
			}
			$all += $def['statuses'];
		}
		echo '<label class="screen-reader-text" for="nexr_status_filter">Filter op status</label><select name="nexr_status" id="nexr_status_filter"><option value="">Alle statussen</option>';
		foreach ( $all as $key => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $cur_s, $key, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	public static function apply_filters( WP_Query $q ): void {
		if ( ! is_admin() || ! $q->is_main_query() || 'nexr_submission' !== $q->get( 'post_type' ) ) {
			return;
		}
		$mq = [];
		foreach ( [ 'nexr_type', 'nexr_status' ] as $k ) {
			$v = sanitize_key( wp_unslash( $_GET[ $k ] ?? '' ) );
			if ( $v ) {
				$mq[] = [ 'key' => $k, 'value' => $v ];
			}
		}
		if ( $mq ) {
			$q->set( 'meta_query', $mq );
		}
		// Zoeken op e-mail/naam (staan in meta, niet in de titel).
		$s = $q->get( 's' );
		if ( $s && is_email( $s ) ) {
			$q->set( 's', '' );
			$mq[] = [ 'key' => 'nexr_email', 'value' => strtolower( $s ) ];
			$q->set( 'meta_query', $mq );
		}
	}

	public static function views( array $views ): array {
		// "Gepubliceerd/Privé" zegt beheerders niets; toon alleen Alle + Prullenbak.
		return array_intersect_key( $views, array_flip( [ 'all', 'trash' ] ) );
	}

	public static function row_actions( array $actions, WP_Post $post ): array {
		if ( 'nexr_submission' !== $post->post_type ) {
			return $actions;
		}
		unset( $actions['inline hide-if-no-js'], $actions['view'] );
		if ( isset( $actions['edit'] ) ) {
			$actions['edit'] = sprintf( '<a href="%s">Bekijken</a>', esc_url( get_edit_post_link( $post->ID ) ) );
		}
		return $actions;
	}

	public static function bulk_actions( array $actions ): array {
		unset( $actions['edit'] );
		$actions['nexr_mark_done'] = 'Markeer als afgehandeld';
		return $actions;
	}

	public static function handle_bulk( string $redirect, string $action, array $ids ): string {
		if ( 'nexr_mark_done' !== $action || ! current_user_can( Nexr_Post_Types::CAP ) ) {
			return $redirect;
		}
		$n = 0;
		foreach ( $ids as $id ) {
			$type     = (string) get_post_meta( $id, 'nexr_type', true );
			$statuses = Nexr_Forms::statuses( $type );
			$target   = isset( $statuses['done'] ) ? 'done' : ( isset( $statuses['followed_up'] ) ? 'followed_up' : ( isset( $statuses['archived'] ) ? 'archived' : '' ) );
			if ( $target ) {
				self::set_status( (int) $id, $target );
				++$n;
			}
		}
		return add_query_arg( 'nexr_done', $n, $redirect );
	}

	public static function notices(): void {
		if ( isset( $_GET['nexr_done'] ) ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%d aanvraag/aanvragen gemarkeerd als afgehandeld.</p></div>', absint( $_GET['nexr_done'] ) );
		}
	}

	/* --- Detailscherm ---------------------------------------------------- */

	public static function meta_boxes( WP_Post $post ): void {
		remove_meta_box( 'submitdiv', 'nexr_submission', 'side' );
		remove_meta_box( 'slugdiv', 'nexr_submission', 'normal' );
		add_meta_box( 'nexr_sub_data', 'Gegevens van de aanvraag', [ __CLASS__, 'box_data' ], 'nexr_submission', 'normal', 'high' );
		add_meta_box( 'nexr_sub_status', 'Status en opvolging', [ __CLASS__, 'box_status' ], 'nexr_submission', 'side', 'high' );
	}

	public static function box_data( WP_Post $post ): void {
		$type   = (string) get_post_meta( $post->ID, 'nexr_type', true );
		$fields = (array) get_post_meta( $post->ID, 'nexr_fields', true );
		$defs   = Nexr_Forms::definitions();
		$labels = [];
		foreach ( $defs[ $type ]['fields'] ?? [] as $k => $f ) {
			$labels[ $k ] = $f['label'];
		}
		$labels['bron'] = 'Aangemeld via';

		echo '<table class="widefat striped nexr-sub-table"><tbody>';
		printf( '<tr><th scope="row">Soort</th><td>%s</td></tr>', esc_html( self::type_label( $type ) ) );
		printf( '<tr><th scope="row">Ontvangen</th><td>%s</td></tr>', esc_html( get_the_date( 'l j F Y, H:i', $post ) ) );
		foreach ( $fields as $k => $v ) {
			if ( '' === $v || null === $v ) {
				continue;
			}
			$label = $labels[ $k ] ?? ucfirst( (string) $k );
			if ( 'booklet' === $k ) {
				$v = get_the_title( (int) $v ) ?: '(verwijderd boekje)';
			} elseif ( '1' === (string) $v && isset( $defs[ $type ]['fields'][ $k ]['type'] ) && 'checkbox' === $defs[ $type ]['fields'][ $k ]['type'] ) {
				$v = 'Ja';
			}
			if ( 'email' === $k ) {
				$cell = sprintf( '<a href="mailto:%1$s">%1$s</a>', esc_attr( (string) $v ) );
			} elseif ( 'website' === $k ) {
				$cell = sprintf( '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>', esc_url( (string) $v ), esc_html( (string) $v ) );
			} elseif ( 'telefoon' === $k ) {
				$cell = sprintf( '<a href="tel:%s">%s</a>', esc_attr( preg_replace( '/[^0-9+]/', '', (string) $v ) ), esc_html( (string) $v ) );
			} else {
				$cell = nl2br( esc_html( (string) $v ) );
			}
			printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html( $label ), $cell ); // $cell is escaped above.
		}

		if ( 'booklet' === $type ) {
			$exp = (int) get_post_meta( $post->ID, 'nexr_token_expires', true );
			printf(
				'<tr><th scope="row">Downloadlink</th><td>%d keer gedownload · %s</td></tr>',
				(int) get_post_meta( $post->ID, 'nexr_downloads', true ),
				esc_html( $exp ? ( time() > $exp ? 'verlopen op ' : 'geldig tot ' ) . wp_date( 'j F Y', $exp ) : 'onbekend' )
			);
		}
		if ( 'newsletter' === $type ) {
			$c = (int) get_post_meta( $post->ID, 'nexr_nl_confirmed_at', true );
			printf( '<tr><th scope="row">Bevestigd</th><td>%s</td></tr>', esc_html( $c ? wp_date( 'j F Y, H:i', $c ) : 'Nog niet' ) );
		}
		$consents = (array) get_post_meta( $post->ID, 'nexr_consents', true );
		foreach ( array_filter( $consents ) as $c ) {
			printf( '<tr><th scope="row">Toestemming</th><td>“%s”<br><small>gegeven op %s</small></td></tr>', esc_html( $c['text'] ?? '' ), esc_html( wp_date( 'j F Y, H:i', (int) ( $c['time'] ?? 0 ) ) ) );
		}
		$src = (string) get_post_meta( $post->ID, 'nexr_source_page', true );
		if ( $src ) {
			printf( '<tr><th scope="row">Verstuurd vanaf</th><td><a href="%1$s" target="_blank" rel="noopener">%2$s</a></td></tr>', esc_url( $src ), esc_html( wp_make_link_relative( $src ) ) );
		}
		echo '</tbody></table>';

		$history = (array) get_post_meta( $post->ID, 'nexr_history', true );
		$history = array_filter( $history );
		if ( $history ) {
			echo '<h3>Geschiedenis</h3><ul class="nexr-history">';
			foreach ( array_reverse( $history ) as $h ) {
				printf( '<li>%s — %s (%s)</li>', esc_html( wp_date( 'j M Y, H:i', (int) $h['time'] ) ), esc_html( self::status_label( $type, (string) $h['status'] ) ), esc_html( (string) $h['user'] ) );
			}
			echo '</ul>';
		}
		$days = (int) nexr_setting( 'retention_' . $type, 0 );
		if ( $days ) {
			printf( '<p class="description">Deze aanvraag wordt automatisch verwijderd %d dagen na ontvangst (bewaartermijn, aan te passen bij Instellingen).</p>', $days );
		}
	}

	public static function box_status( WP_Post $post ): void {
		wp_nonce_field( 'nexr_sub_save', 'nexr_sub_nonce' );
		$type = (string) get_post_meta( $post->ID, 'nexr_type', true );
		$cur  = (string) get_post_meta( $post->ID, 'nexr_status', true );
		echo '<input type="hidden" name="post_status" value="private">';
		echo '<p><label for="nexr_status"><strong>Status</strong></label><br><select name="nexr_status" id="nexr_status" class="widefat">';
		foreach ( Nexr_Forms::statuses( $type ) as $k => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $cur, $k, false ), esc_html( $label ) );
		}
		echo '</select></p>';
		printf(
			'<p><label for="nexr_note"><strong>Interne notitie</strong></label><br><textarea name="nexr_note" id="nexr_note" rows="5" class="widefat">%s</textarea><span class="description">Alleen zichtbaar voor beheerders. Noteer geen gevoelige gegevens.</span></p>',
			esc_textarea( (string) get_post_meta( $post->ID, 'nexr_note', true ) )
		);
		echo '<p><button type="submit" name="save" class="button button-primary button-large">Opslaan</button></p>';
		if ( current_user_can( 'delete_post', $post->ID ) ) {
			printf(
				'<p><a class="submitdelete" style="color:#b32d2e" href="%s" onclick="return confirm(\'Deze aanvraag definitief verwijderen? Dit kan niet ongedaan worden gemaakt.\');">Definitief verwijderen</a></p>',
				esc_url( get_delete_post_link( $post->ID, '', true ) )
			);
		}
	}

	public static function save( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['nexr_sub_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nexr_sub_nonce'] ), 'nexr_sub_save' ) ) {
			return;
		}
		if ( ! current_user_can( Nexr_Post_Types::CAP ) ) {
			return;
		}
		$type     = (string) get_post_meta( $post_id, 'nexr_type', true );
		$new      = sanitize_key( wp_unslash( $_POST['nexr_status'] ?? '' ) );
		if ( array_key_exists( $new, Nexr_Forms::statuses( $type ) ) ) {
			self::set_status( $post_id, $new );
		}
		update_post_meta( $post_id, 'nexr_note', sanitize_textarea_field( wp_unslash( $_POST['nexr_note'] ?? '' ) ) );
	}

	public static function set_status( int $post_id, string $new ): void {
		$old = (string) get_post_meta( $post_id, 'nexr_status', true );
		if ( $old === $new ) {
			return;
		}
		update_post_meta( $post_id, 'nexr_status', $new );
		$history   = array_filter( (array) get_post_meta( $post_id, 'nexr_history', true ) );
		$user      = wp_get_current_user();
		$history[] = [ 'time' => time(), 'status' => $new, 'user' => $user->exists() ? $user->display_name : 'systeem' ];
		update_post_meta( $post_id, 'nexr_history', array_slice( $history, -30 ) );
		do_action( 'nexr/submission_status_changed', $post_id, $old, $new );
	}

	/* --- Menu, mail-log, dashboard --------------------------------------- */

	public static function menu(): void {
		global $menu;
		$count = self::count_new();
		if ( $count && is_array( $menu ) ) {
			foreach ( $menu as $i => $item ) {
				if ( 'edit.php?post_type=nexr_submission' === ( $item[2] ?? '' ) ) {
					$menu[ $i ][0] .= sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%1$d</span><span class="screen-reader-text">%1$d nieuw</span></span>', $count ); // phpcs:ignore
				}
			}
		}
		add_submenu_page( 'edit.php?post_type=nexr_submission', 'Mail-log', 'Mail-log', Nexr_Post_Types::CAP, 'nexr-mail-log', [ __CLASS__, 'render_log' ] );
	}

	public static function count_new(): int {
		$q = new WP_Query( [
			'post_type'      => 'nexr_submission',
			'post_status'    => 'private',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => [ [ 'key' => 'nexr_status', 'value' => [ 'new' ], 'compare' => 'IN' ] ], // phpcs:ignore
		] );
		return (int) $q->found_posts;
	}

	public static function render_log(): void {
		if ( ! current_user_can( Nexr_Post_Types::CAP ) ) {
			return;
		}
		if ( isset( $_POST['nexr_clear_log'] ) && check_admin_referer( 'nexr_clear_log' ) ) {
			Nexr_Mailer::clear_log();
			echo '<div class="notice notice-success"><p>De mail-log is geleegd.</p></div>';
		}
		$log = Nexr_Mailer::get_log();
		echo '<div class="wrap nexr-admin"><h1>Mail-log</h1>';
		printf(
			'<p>Huidige modus: <strong>%s</strong>. De laatste %d berichten staan hieronder. Ontvangers zijn gemaskeerd en persoonlijke links ingekort.</p>',
			Nexr_Mailer::is_test_mode() ? 'testmodus (er wordt niets verstuurd)' : 'versturen',
			(int) Nexr_Mailer::LOG_MAX
		);
		if ( ! $log ) {
			echo '<p><em>Nog geen berichten.</em></p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>Tijd</th><th>Aan</th><th>Onderwerp</th><th>Resultaat</th><th>Inhoud (ingekort)</th></tr></thead><tbody>';
			foreach ( $log as $row ) {
				printf(
					'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
					esc_html( wp_date( 'j M Y, H:i', (int) $row['time'] ) ),
					esc_html( $row['to'] ),
					esc_html( $row['subject'] ),
					esc_html( $row['result'] ),
					esc_html( $row['excerpt'] )
				);
			}
			echo '</tbody></table>';
			echo '<form method="post" style="margin-top:1em">';
			wp_nonce_field( 'nexr_clear_log' );
			echo '<button class="button" name="nexr_clear_log" value="1">Log legen</button></form>';
		}
		echo '</div>';
	}

	public static function dashboard(): void {
		if ( current_user_can( Nexr_Post_Types::CAP ) ) {
			wp_add_dashboard_widget( 'nexr_dashboard', 'Aanvragen via de website', [ __CLASS__, 'render_dashboard' ] );
		}
	}

	public static function render_dashboard(): void {
		echo '<ul class="nexr-dash">';
		foreach ( Nexr_Forms::definitions() as $type => $def ) {
			$first = (string) array_key_first( $def['statuses'] );
			$q     = new WP_Query( [
				'post_type'      => 'nexr_submission',
				'post_status'    => 'private',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => [ [ 'key' => 'nexr_type', 'value' => $type ], [ 'key' => 'nexr_status', 'value' => $first ] ], // phpcs:ignore
			] );
			printf(
				'<li><a href="%s"><strong>%d</strong> %s</a> <span>(%s)</span></li>',
				esc_url( add_query_arg( [ 'post_type' => 'nexr_submission', 'nexr_type' => $type, 'nexr_status' => $first ], admin_url( 'edit.php' ) ) ),
				(int) $q->found_posts,
				esc_html( $def['label'] ),
				esc_html( strtolower( $def['statuses'][ $first ] ) )
			);
		}
		echo '</ul>';
		if ( Nexr_Mailer::is_test_mode() ) {
			echo '<p><span class="dashicons dashicons-info"></span> E-mail staat in testmodus: berichten worden alleen gelogd.</p>';
		}
	}

	public static function css(): void {
		$screen = get_current_screen();
		if ( ! $screen || ( 'nexr_submission' !== $screen->post_type && 'dashboard' !== $screen->id ) ) {
			return;
		}
		echo '<style>
		.nexr-badge{display:inline-block;padding:2px 8px;border-radius:999px;background:#F0F0F0;color:#000;font-size:12px;font-weight:600}
		.nexr-badge--new,.nexr-badge--unconfirmed{background:#E00D7C;color:#fff}
		.nexr-badge--in_progress,.nexr-badge--in_review,.nexr-badge--invited{background:#000;color:#fff}
		.nexr-badge--done,.nexr-badge--accepted,.nexr-badge--confirmed,.nexr-badge--downloaded,.nexr-badge--followed_up{background:#D5D5D5}
		.nexr-sub-table th{width:28%;font-weight:600}
		.nexr-history{margin-left:1em;list-style:disc}
		.nexr-dash li{display:flex;gap:.5em;align-items:baseline}
		.nexr-dash strong{font-size:1.3em;color:#E00D7C}
		</style>';
	}
}
