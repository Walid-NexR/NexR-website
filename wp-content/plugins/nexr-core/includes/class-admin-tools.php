<?php
/**
 * Beheerhulpmiddelen: klantagenda en blogwizard.
 *
 * Agenda: afspraken zijn portaalitems van het soort "planning". Wat je hier
 * toevoegt, staat direct in het klantenportaal (Elementor-pagina) van die klant.
 * Blogwizard: een artikel in vijf stappen, zonder de WordPress-editor.
 *
 * @package NexR_Core
 */

defined( 'ABSPATH' ) || exit;

class Nexr_Admin_Tools {

	const AGENDA = 'nexr-agenda';
	const BLOG   = 'nexr-blog';
	const DRAFT  = '✎';

	/** Herkenbare kleuren per klant (voldoende contrast met witte tekst). */
	const COLORS = [ '#B80A66', '#1F5FAD', '#0F7B6C', '#8A4B08', '#6B3FA0', '#9C2B2B', '#2F6B2F', '#455A64' ];

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 6 );
		add_action( 'admin_post_nexr_agenda', [ __CLASS__, 'save_appointment' ] );
		add_action( 'admin_post_nexr_blog', [ __CLASS__, 'save_blog' ] );
		add_filter( 'post_row_actions', [ __CLASS__, 'row_action' ], 10, 2 );
	}

	public static function menu(): void {
		add_submenu_page( Nexr_Admin_Portal::SLUG, 'Agenda', 'Agenda', 'edit_pages', self::AGENDA, [ __CLASS__, 'render_agenda' ], 1 );
		$hook = add_submenu_page( Nexr_Admin_Portal::SLUG, 'Blog schrijven', 'Blog schrijven', 'edit_posts', self::BLOG, [ __CLASS__, 'render_blog' ], 2 );
		add_action( 'load-' . $hook, static function () {
			wp_enqueue_media();
			wp_enqueue_editor();
		} );
	}

	public static function row_action( array $actions, WP_Post $post ): array {
		if ( 'post' === $post->post_type && current_user_can( 'edit_post', $post->ID ) ) {
			$actions['nexr_blog'] = sprintf( '<a href="%s">Openen in blogwizard</a>', esc_url( self::blog_url( $post->ID ) ) );
		}
		return $actions;
	}

	private static function blog_url( int $id = 0, array $args = [] ): string {
		return add_query_arg( array_merge( $id ? [ 'post' => $id ] : [], $args ), admin_url( 'admin.php?page=' . self::BLOG ) );
	}

	private static function agenda_url( array $args = [] ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::AGENDA ) );
	}

	private static function msg(): void {
		$m = sanitize_key( wp_unslash( $_GET['nx_msg'] ?? '' ) ); // phpcs:ignore
		$texts = [
			'added'     => [ 'success', 'De afspraak is toegevoegd en staat nu in het klantenportaal van de klant.' ],
			'updated'   => [ 'success', 'De afspraak is bijgewerkt.' ],
			'deleted'   => [ 'success', 'De afspraak is verwijderd (naar de prullenbak).' ],
			'invalid'   => [ 'error', 'Vul in elk geval een titel en een geldige datum in.' ],
			'draft'     => [ 'success', 'Het artikel is opgeslagen als concept. Alleen beheerders kunnen het zien.' ],
			'published' => [ 'success', 'Het artikel is gepubliceerd en staat in de kennisbank.' ],
			'unfinished'=> [ 'warning', 'Het artikel is als concept opgeslagen: er staat nog voorbeeldtekst (✎) in. Vervang die en publiceer opnieuw.' ],
			'notitle'   => [ 'error', 'Geef het artikel eerst een titel.' ],
		];
		if ( isset( $texts[ $m ] ) ) {
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $texts[ $m ][0] ), esc_html( $texts[ $m ][1] ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Agenda
	 * ------------------------------------------------------------------- */

	public static function color( int $client_id ): string {
		return $client_id ? self::COLORS[ $client_id % count( self::COLORS ) ] : '#111111';
	}

	/** "Organisatie (naam)" of "Alle klanten". */
	public static function client_name( int $client_id, bool $short = false ): string {
		if ( ! $client_id ) {
			return 'Alle klanten';
		}
		$u = get_userdata( $client_id );
		if ( ! $u ) {
			return 'Verwijderde klant';
		}
		$org = (string) get_user_meta( $client_id, 'nexr_org', true );
		if ( $short ) {
			return $org ?: $u->display_name;
		}
		return $org ? $org . ' (' . $u->display_name . ')' : $u->display_name;
	}

	/** Afspraken tussen twee datums (Y-m-d), gesorteerd op datum en tijd. */
	private static function appointments( string $from, string $to ): array {
		$posts = get_posts( [
			'post_type'      => 'nexr_portal_item',
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'meta_query'     => [ // phpcs:ignore
				'relation' => 'AND',
				[ 'key' => 'nexr_kind', 'value' => 'planning' ],
				[ 'key' => 'nexr_date', 'value' => [ $from, $to ], 'compare' => 'BETWEEN', 'type' => 'DATE' ],
			],
		] );
		$out = [];
		foreach ( $posts as $p ) {
			$clients = array_map( 'intval', (array) get_post_meta( $p->ID, 'nexr_clients', true ) );
			$out[]   = [
				'post'    => $p,
				'date'    => (string) get_post_meta( $p->ID, 'nexr_date', true ),
				'time'    => (string) get_post_meta( $p->ID, 'nexr_time', true ),
				'place'   => (string) get_post_meta( $p->ID, 'nexr_place', true ),
				'clients' => $clients ?: [ 0 ],
			];
		}
		usort( $out, static fn( $a, $b ) => strcmp( $a['date'] . $a['time'], $b['date'] . $b['time'] ) );
		return $out;
	}

	public static function render_agenda(): void {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$month = sanitize_text_field( wp_unslash( $_GET['maand'] ?? '' ) ); // phpcs:ignore
		if ( ! preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
			$month = wp_date( 'Y-m' );
		}
		$first   = new DateTimeImmutable( $month . '-01', wp_timezone() );
		$last    = $first->modify( 'last day of this month' );
		$today   = wp_date( 'Y-m-d' );
		$items   = self::appointments( $first->format( 'Y-m-d' ), $last->format( 'Y-m-d' ) );
		$by_day  = [];
		foreach ( $items as $it ) {
			$by_day[ $it['date'] ][] = $it;
		}
		$clients = Nexr_Portal::clients();
		$filter  = absint( $_GET['klant'] ?? 0 ); // phpcs:ignore

		// Formulier: nieuw of bewerken.
		$edit = absint( $_GET['bewerk'] ?? 0 ); // phpcs:ignore
		$ep   = $edit ? get_post( $edit ) : null;
		if ( $ep && ( 'nexr_portal_item' !== $ep->post_type || 'planning' !== get_post_meta( $ep->ID, 'nexr_kind', true ) ) ) {
			$ep = null;
		}
		$f = [
			'title'  => $ep ? $ep->post_title : '',
			'date'   => $ep ? (string) get_post_meta( $ep->ID, 'nexr_date', true ) : sanitize_text_field( wp_unslash( $_GET['dag'] ?? '' ) ), // phpcs:ignore
			'time'   => $ep ? (string) get_post_meta( $ep->ID, 'nexr_time', true ) : '',
			'place'  => $ep ? (string) get_post_meta( $ep->ID, 'nexr_place', true ) : '',
			'note'   => $ep ? $ep->post_excerpt : '',
			'client' => $ep ? (int) ( array_values( (array) get_post_meta( $ep->ID, 'nexr_clients', true ) )[0] ?? 0 ) : $filter,
		];
		[ $t_from, $t_to ] = array_pad( array_map( 'trim', explode( '-', $f['time'], 2 ) ), 2, '' );

		Nexr_Admin_Portal::styles();
		self::styles();
		echo '<div class="wrap nx-admin nx-ag">';
		echo '<h1 class="screen-reader-text">Agenda</h1>';
		self::msg();
		?>
		<header class="nx-admin__head">
			<div>
				<p class="nx-admin__eyebrow">Agenda</p>
				<p style="margin:0;color:#fff;font-size:26px;font-weight:800;line-height:1.2">Afspraken met klanten</p>
				<p>Wat je hier toevoegt, ziet de klant meteen onder "Planning" in het klantenportaal.</p>
			</div>
			<a class="button button-primary button-hero" href="#nx-ag-form">+ Afspraak toevoegen</a>
		</header>

		<div class="nx-ag__layout">
			<section class="nx-admin__card nx-ag__cal" aria-labelledby="nx-ag-month">
				<div class="nx-ag__bar">
					<a class="button" href="<?php echo esc_url( self::agenda_url( [ 'maand' => $first->modify( '-1 month' )->format( 'Y-m' ), 'klant' => $filter ?: null ] ) ); ?>" aria-label="Vorige maand">&larr;</a>
					<h2 id="nx-ag-month"><?php echo esc_html( ucfirst( wp_date( 'F Y', $first->getTimestamp() ) ) ); ?></h2>
					<a class="button" href="<?php echo esc_url( self::agenda_url( [ 'maand' => $first->modify( '+1 month' )->format( 'Y-m' ), 'klant' => $filter ?: null ] ) ); ?>" aria-label="Volgende maand">&rarr;</a>
					<a class="button-link" href="<?php echo esc_url( self::agenda_url() ); ?>">Vandaag</a>
					<form method="get" class="nx-ag__filter">
						<input type="hidden" name="page" value="<?php echo esc_attr( self::AGENDA ); ?>">
						<input type="hidden" name="maand" value="<?php echo esc_attr( $month ); ?>">
						<label for="nx-ag-klant" class="screen-reader-text">Toon klant</label>
						<select id="nx-ag-klant" name="klant" onchange="this.form.submit()">
							<option value="0">Alle klanten tonen</option>
							<?php foreach ( $clients as $c ) : ?>
								<option value="<?php echo (int) $c->ID; ?>"<?php selected( $filter, (int) $c->ID ); ?>><?php echo esc_html( self::client_name( (int) $c->ID ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<noscript><button class="button">Toon</button></noscript>
					</form>
				</div>

				<div class="nx-ag__grid" role="table" aria-labelledby="nx-ag-month">
					<div class="nx-ag__row nx-ag__row--head" role="row">
						<?php foreach ( [ 'ma', 'di', 'wo', 'do', 'vr', 'za', 'zo' ] as $d ) : ?>
							<div role="columnheader"><?php echo esc_html( $d ); ?></div>
						<?php endforeach; ?>
					</div>
					<?php
					$day   = $first->modify( '-' . ( (int) $first->format( 'N' ) - 1 ) . ' days' );
					$end   = $last->modify( '+' . ( 7 - (int) $last->format( 'N' ) ) . ' days' );
					while ( $day <= $end ) {
						echo '<div class="nx-ag__row" role="row">';
						for ( $i = 0; $i < 7; $i++ ) {
							$key   = $day->format( 'Y-m-d' );
							$other = $day->format( 'Y-m' ) !== $month;
							$cls   = 'nx-ag__day' . ( $other ? ' is-other' : '' ) . ( $key === $today ? ' is-today' : '' ) . ( $i > 4 ? ' is-weekend' : '' );
							printf( '<div class="%s" role="cell"><a class="nx-ag__num" href="%s" title="Afspraak toevoegen op %s">%s</a>', esc_attr( $cls ), esc_url( self::agenda_url( [ 'maand' => $month, 'dag' => $key, 'klant' => $filter ?: null ] ) . '#nx-ag-form' ), esc_attr( wp_date( 'l j F', $day->getTimestamp() ) ), esc_html( $day->format( 'j' ) ) );
							foreach ( $by_day[ $key ] ?? [] as $it ) {
								if ( $filter && ! in_array( $filter, $it['clients'], true ) ) {
									continue;
								}
								foreach ( $it['clients'] as $cid ) {
									if ( $filter && $cid !== $filter ) {
										continue;
									}
									printf(
										'<a class="nx-ag__ev" style="--c:%s" href="%s"><strong>%s</strong><span>%s%s</span></a>',
										esc_attr( self::color( $cid ) ),
										esc_url( self::agenda_url( [ 'maand' => $month, 'bewerk' => $it['post']->ID ] ) . '#nx-ag-form' ),
										esc_html( self::client_name( $cid, true ) ),
										$it['time'] ? esc_html( $it['time'] ) . ' · ' : '',
										esc_html( get_the_title( $it['post'] ) )
									);
								}
							}
							echo '</div>';
							$day = $day->modify( '+1 day' );
						}
						echo '</div>';
					}
					?>
				</div>
				<p class="nx-admin__src">Klik op een dag om daar een afspraak te maken, of op een afspraak om hem te wijzigen. Elke klant heeft een eigen kleur.</p>
			</section>

			<div class="nx-ag__side">
				<form id="nx-ag-form" class="nx-admin__card nx-ag__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<h2><?php echo $ep ? 'Afspraak wijzigen' : 'Afspraak toevoegen'; ?></h2>
					<?php wp_nonce_field( 'nexr_agenda' ); ?>
					<input type="hidden" name="action" value="nexr_agenda">
					<input type="hidden" name="id" value="<?php echo $ep ? (int) $ep->ID : 0; ?>">
					<input type="hidden" name="maand" value="<?php echo esc_attr( $month ); ?>">
					<p><label for="nx-ag-c"><strong>Klant</strong></label>
						<select id="nx-ag-c" name="client" required>
							<option value="">Kies een klant</option>
							<?php foreach ( $clients as $c ) : ?>
								<option value="<?php echo (int) $c->ID; ?>"<?php selected( $f['client'], (int) $c->ID ); ?>><?php echo esc_html( self::client_name( (int) $c->ID ) ); ?></option>
							<?php endforeach; ?>
							<option value="all"<?php selected( $ep && ! $f['client'] ); ?>>Alle klanten</option>
						</select>
						<?php if ( ! $clients ) : ?><span class="description">Er zijn nog geen klanten. <a href="<?php echo esc_url( admin_url( 'admin.php?page=nexr-klanten' ) ); ?>">Nodig eerst een klant uit.</a></span><?php endif; ?>
					</p>
					<p><label for="nx-ag-t"><strong>Wat</strong></label><input type="text" id="nx-ag-t" name="title" value="<?php echo esc_attr( $f['title'] ); ?>" placeholder="Bijv. Teamsessie 2: samenwerking" required maxlength="140"></p>
					<div class="nx-ag__cols">
						<p><label for="nx-ag-d"><strong>Datum</strong></label><input type="date" id="nx-ag-d" name="date" value="<?php echo esc_attr( $f['date'] ); ?>" required></p>
						<p><label for="nx-ag-f">Van</label><input type="time" id="nx-ag-f" name="from" value="<?php echo esc_attr( $t_from ); ?>"></p>
						<p><label for="nx-ag-u">Tot</label><input type="time" id="nx-ag-u" name="to" value="<?php echo esc_attr( $t_to ); ?>"></p>
					</div>
					<p><label for="nx-ag-p">Waar</label><input type="text" id="nx-ag-p" name="place" value="<?php echo esc_attr( $f['place'] ); ?>" placeholder="Bijv. op locatie bij de klant, of Teams" maxlength="200"></p>
					<p><label for="nx-ag-n">Toelichting voor de klant</label><textarea id="nx-ag-n" name="note" rows="3" maxlength="600" placeholder="Bijv. neem je PI-profiel mee"><?php echo esc_textarea( $f['note'] ); ?></textarea></p>
					<p class="nx-ag__btns">
						<button type="submit" class="button button-primary button-large"><?php echo $ep ? 'Wijziging opslaan' : 'Toevoegen aan agenda'; ?></button>
						<?php if ( $ep ) : ?>
							<a class="button-link" href="<?php echo esc_url( self::agenda_url( [ 'maand' => $month ] ) ); ?>">Annuleren</a>
							<a class="button-link nx-ag__del" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nexr_agenda&verwijder=' . $ep->ID . '&maand=' . $month ), 'nexr_agenda_del_' . $ep->ID ) ); ?>" onclick="return confirm('Deze afspraak verwijderen? Hij verdwijnt ook uit het portaal van de klant.')">Verwijderen</a>
						<?php endif; ?>
					</p>
					<p class="description">De klant ziet de titel, datum, tijd, plaats en toelichting. Een bijlage toevoegen kan via <?php echo $ep ? '<a href="' . esc_url( get_edit_post_link( $ep->ID ) ) . '">uitgebreid bewerken</a>' : 'uitgebreid bewerken, na het opslaan'; ?>.</p>
				</form>

				<section class="nx-admin__card" aria-labelledby="nx-ag-next">
					<h2 id="nx-ag-next">Komende afspraken</h2>
					<?php
					$next = self::appointments( $today, wp_date( 'Y-m-d', time() + 60 * DAY_IN_SECONDS ) );
					if ( ! $next ) {
						echo '<p>Geen afspraken in de komende 60 dagen.</p>';
					} else {
						echo '<ul class="nx-ag__list">';
						foreach ( array_slice( $next, 0, 12 ) as $it ) {
							$ts = strtotime( $it['date'] . ' 12:00' );
							foreach ( $it['clients'] as $cid ) {
								printf(
									'<li style="--c:%s"><span class="nx-ag__dot" aria-hidden="true"></span><div><strong>%s</strong><br>%s<br><small>%s%s%s</small></div><a href="%s">Wijzig</a></li>',
									esc_attr( self::color( $cid ) ),
									esc_html( self::client_name( $cid ) ),
									esc_html( get_the_title( $it['post'] ) ),
									esc_html( wp_date( 'D j M', $ts ) ),
									$it['time'] ? ' · ' . esc_html( $it['time'] ) : '',
									$it['place'] ? ' · ' . esc_html( $it['place'] ) : '',
									esc_url( self::agenda_url( [ 'maand' => substr( $it['date'], 0, 7 ), 'bewerk' => $it['post']->ID ] ) . '#nx-ag-form' )
								);
							}
						}
						echo '</ul>';
					}
					?>
				</section>
			</div>
		</div>
		</div>
		<?php
	}

	public static function save_appointment(): void {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$month = sanitize_text_field( wp_unslash( $_REQUEST['maand'] ?? '' ) );
		$back  = static function ( string $msg, array $extra = [] ) use ( $month ) {
			wp_safe_redirect( self::agenda_url( array_merge( [ 'maand' => preg_match( '/^\d{4}-\d{2}$/', $month ) ? $month : null, 'nx_msg' => $msg ], $extra ) ) );
			exit;
		};

		if ( ! empty( $_GET['verwijder'] ) ) {
			$id = absint( $_GET['verwijder'] );
			check_admin_referer( 'nexr_agenda_del_' . $id );
			if ( 'nexr_portal_item' === get_post_type( $id ) && current_user_can( 'delete_post', $id ) ) {
				wp_trash_post( $id );
				do_action( 'nexr/audit', 'Afspraak verwijderd', get_the_title( $id ) );
			}
			$back( 'deleted' );
		}

		check_admin_referer( 'nexr_agenda' );
		$id    = absint( $_POST['id'] ?? 0 );
		$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		$date  = sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) );
		if ( '' === $title || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$back( 'invalid' );
		}
		$raw     = sanitize_text_field( wp_unslash( $_POST['client'] ?? '' ) );
		$valid   = array_map( 'intval', wp_list_pluck( Nexr_Portal::clients(), 'ID' ) );
		$clients = 'all' === $raw ? [] : array_values( array_intersect( [ absint( $raw ) ], $valid ) );
		if ( 'all' !== $raw && ! $clients ) {
			$back( 'invalid' );
		}
		$from = preg_match( '/^\d{2}:\d{2}$/', (string) ( $_POST['from'] ?? '' ) ) ? $_POST['from'] : ''; // phpcs:ignore
		$to   = preg_match( '/^\d{2}:\d{2}$/', (string) ( $_POST['to'] ?? '' ) ) ? $_POST['to'] : ''; // phpcs:ignore
		$time = $from && $to ? $from . ' - ' . $to : $from;

		$data = [
			'post_type'    => 'nexr_portal_item',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_excerpt' => sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ),
		];
		if ( $id && 'nexr_portal_item' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ) {
			$data['ID'] = $id;
			wp_update_post( wp_slash( $data ) );
			$msg = 'updated';
		} else {
			$id  = (int) wp_insert_post( wp_slash( $data ) );
			$msg = 'added';
		}
		if ( ! $id ) {
			$back( 'invalid' );
		}
		update_post_meta( $id, 'nexr_kind', 'planning' );
		update_post_meta( $id, 'nexr_clients', $clients );
		update_post_meta( $id, 'nexr_date', $date );
		update_post_meta( $id, 'nexr_time', $time );
		update_post_meta( $id, 'nexr_place', sanitize_text_field( wp_unslash( $_POST['place'] ?? '' ) ) );
		do_action( 'nexr/audit', 'added' === $msg ? 'Afspraak toegevoegd' : 'Afspraak gewijzigd', $title . ' · ' . self::client_name( $clients[0] ?? 0 ) . ' · ' . $date );
		wp_safe_redirect( self::agenda_url( [ 'maand' => substr( $date, 0, 7 ), 'nx_msg' => $msg ] ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Blogwizard
	 * ------------------------------------------------------------------- */

	private static function starter(): string {
		$d = self::DRAFT;
		return "<p>{$d} Begin met een korte inleiding: welke vraag of situatie herkent de lezer? Twee of drie zinnen.</p>\n"
			. "<h2>{$d} Eerste kopje: wat speelt er?</h2>\n<p>{$d} Leg het onderwerp uit in gewone taal.</p>\n"
			. "<h2>{$d} Tweede kopje: hoe pak je het aan?</h2>\n<p>{$d} Geef concrete stappen of tips. Een opsomming leest prettig.</p>\n"
			. "<h2>{$d} Hoe NexR hierbij helpt</h2>\n<p>{$d} Vertel kort hoe jullie dit aanpakken, met een voorbeeld uit de praktijk.</p>\n"
			. "<h2>Veelgestelde vragen</h2>\n<h3>{$d} Een vraag die mensen in Google typen?</h3>\n<p>{$d} Een kort en direct antwoord.</p>\n";
	}

	public static function render_blog(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$id   = absint( $_GET['post'] ?? 0 ); // phpcs:ignore
		$post = $id ? get_post( $id ) : null;
		if ( $post && ( 'post' !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) ) {
			$post = null;
		}
		$id      = $post ? $post->ID : 0;
		$title   = $post ? $post->post_title : '';
		$excerpt = $post ? $post->post_excerpt : '';
		$content = $post ? $post->post_content : self::starter();
		$thumb   = $id ? (int) get_post_thumbnail_id( $id ) : 0;
		$cats    = $id ? wp_get_post_categories( $id ) : [];
		$seo_t   = $id ? (string) get_post_meta( $id, '_yoast_wpseo_title', true ) : '';
		$seo_d   = $id ? (string) get_post_meta( $id, '_yoast_wpseo_metadesc', true ) : '';
		$focus   = $id ? (string) get_post_meta( $id, '_yoast_wpseo_focuskw', true ) : '';
		$cta     = $id ? (string) get_post_meta( $id, '_nexr_cta', true ) : '';
		$status  = $post ? $post->post_status : 'new';

		Nexr_Admin_Portal::styles();
		self::styles();
		echo '<div class="wrap nx-admin nx-bw">';
		echo '<h1 class="screen-reader-text">Blog schrijven</h1>';
		self::msg();
		?>
		<header class="nx-admin__head">
			<div>
				<p class="nx-admin__eyebrow">Blog schrijven</p>
				<p style="margin:0;color:#fff;font-size:26px;font-weight:800;line-height:1.2"><?php echo $post ? esc_html( $title ) : 'Nieuw artikel voor de kennisbank'; ?></p>
				<p><?php echo 'publish' === $status ? 'Gepubliceerd. Wijzigingen zijn zichtbaar zodra je opnieuw publiceert.' : ( 'draft' === $status ? 'Concept: nog niet zichtbaar voor bezoekers.' : 'In vijf stappen van idee naar gepubliceerd artikel. Je kunt altijd tussendoor opslaan.' ); ?></p>
			</div>
			<?php if ( $post ) : ?>
				<p><a class="button" href="<?php echo esc_url( 'publish' === $status ? get_permalink( $id ) : get_preview_post_link( $id ) ); ?>" target="_blank" rel="noopener"><?php echo 'publish' === $status ? 'Bekijk artikel' : 'Bekijk voorbeeld'; ?></a>
				<a class="button" href="<?php echo esc_url( self::blog_url() ); ?>">Nieuw artikel</a></p>
			<?php endif; ?>
		</header>

		<form class="nx-bw__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-nx-bw>
			<?php wp_nonce_field( 'nexr_blog' ); ?>
			<input type="hidden" name="action" value="nexr_blog">
			<input type="hidden" name="id" value="<?php echo (int) $id; ?>">

			<ol class="nx-bw__steps" role="tablist" aria-label="Stappen">
				<?php foreach ( [ 'Onderwerp', 'Foto', 'Tekst', 'Vindbaar in Google', 'Controleren' ] as $i => $label ) : ?>
					<li role="presentation"><button type="button" role="tab" id="nx-bw-tab-<?php echo $i + 1; ?>" aria-controls="nx-bw-step-<?php echo $i + 1; ?>" aria-selected="<?php echo 0 === $i ? 'true' : 'false'; ?>" data-step="<?php echo $i + 1; ?>"><span><?php echo $i + 1; ?></span><?php echo esc_html( $label ); ?></button></li>
				<?php endforeach; ?>
			</ol>

			<section class="nx-admin__card nx-bw__step" id="nx-bw-step-1" role="tabpanel" aria-labelledby="nx-bw-tab-1">
				<h2>1. Waar gaat het artikel over?</h2>
				<p><label for="nx-bw-title"><strong>Titel</strong></label>
					<input type="text" id="nx-bw-title" name="title" value="<?php echo esc_attr( $title ); ?>" maxlength="120" required placeholder="Bijv. Teamontwikkeling: zo haal je meer uit je team">
					<span class="description">Tip: begin met het woord waarop mensen zoeken, zoals "Leiderschap" of "Assessment".</span></p>
				<fieldset><legend><strong>Categorie</strong></legend>
					<div class="nx-bw__cats">
					<?php foreach ( get_categories( [ 'hide_empty' => false, 'exclude' => [ (int) get_option( 'default_category' ) ] ] ) as $c ) : ?>
						<label><input type="checkbox" name="cats[]" value="<?php echo (int) $c->term_id; ?>"<?php checked( in_array( (int) $c->term_id, $cats, true ) ); ?>> <?php echo esc_html( $c->name ); ?></label>
					<?php endforeach; ?>
					</div>
				</fieldset>
				<p><label for="nx-bw-excerpt"><strong>Korte samenvatting</strong></label>
					<textarea id="nx-bw-excerpt" name="excerpt" rows="3" maxlength="300" placeholder="Eén of twee zinnen. Deze tekst staat op het kaartje in de kennisbank."><?php echo esc_textarea( $excerpt ); ?></textarea></p>
			</section>

			<section class="nx-admin__card nx-bw__step" id="nx-bw-step-2" role="tabpanel" aria-labelledby="nx-bw-tab-2">
				<h2>2. Kies een foto</h2>
				<p>Deze foto staat bovenaan het artikel en op het kaartje in de kennisbank. Kies een liggende foto van minimaal 1200 pixels breed.</p>
				<input type="hidden" name="thumb" id="nx-bw-thumb" value="<?php echo (int) $thumb; ?>">
				<div class="nx-bw__photo" id="nx-bw-photo"><?php echo $thumb ? wp_get_attachment_image( $thumb, 'medium_large' ) : '<span>Nog geen foto gekozen</span>'; ?></div>
				<p><button type="button" class="button button-primary button-large" id="nx-bw-pick">Foto kiezen of uploaden</button>
					<button type="button" class="button-link" id="nx-bw-unpick"<?php echo $thumb ? '' : ' hidden'; ?>>Foto weghalen</button></p>
				<p class="description">Geef in de mediabibliotheek bij "Alternatieve tekst" kort aan wat er op de foto staat. Dat helpt mensen met een schermlezer, en Google.</p>
			</section>

			<section class="nx-admin__card nx-bw__step" id="nx-bw-step-3" role="tabpanel" aria-labelledby="nx-bw-tab-3">
				<h2>3. Schrijf de tekst</h2>
				<p>Er staat al een opzet klaar. Vervang alles met een ✎ door je eigen tekst. Gebruik kopjes (Kop 2) om de tekst op te delen, en voeg een link toe naar een dienst of naar contact.</p>
				<?php
				wp_editor( $content, 'nx_content', [
					'textarea_name' => 'content',
					'textarea_rows' => 22,
					'media_buttons' => true,
					'tinymce'       => [ 'block_formats' => 'Alinea=p;Kop 2=h2;Kop 3=h3', 'toolbar1' => 'formatselect,bold,italic,bullist,numlist,blockquote,link,unlink,undo,redo' ],
					'quicktags'     => false,
				] );
				?>
				<p class="nx-bw__count" aria-live="polite"></p>
			</section>

			<section class="nx-admin__card nx-bw__step" id="nx-bw-step-4" role="tabpanel" aria-labelledby="nx-bw-tab-4">
				<h2>4. Vindbaar in Google</h2>
				<p><label for="nx-bw-focus"><strong>Zoekwoord</strong></label>
					<input type="text" id="nx-bw-focus" name="focus" value="<?php echo esc_attr( $focus ); ?>" maxlength="60" placeholder="Bijv. teamontwikkeling">
					<span class="description">Het woord of de woorden waarop je gevonden wilt worden. Gebruik het in de titel, de eerste alinea en een kopje.</span></p>
				<p><label for="nx-bw-seot"><strong>Titel in Google</strong> <span class="nx-bw__len" data-for="nx-bw-seot" data-max="60"></span></label>
					<input type="text" id="nx-bw-seot" name="seo_title" value="<?php echo esc_attr( $seo_t ); ?>" maxlength="80" placeholder="Laat leeg om de titel van het artikel te gebruiken"></p>
				<p><label for="nx-bw-seod"><strong>Omschrijving in Google</strong> <span class="nx-bw__len" data-for="nx-bw-seod" data-max="155"></span></label>
					<textarea id="nx-bw-seod" name="seo_desc" rows="3" maxlength="200" placeholder="Wat leest iemand in dit artikel? Maximaal ongeveer 155 tekens."><?php echo esc_textarea( $seo_d ); ?></textarea></p>
				<div class="nx-bw__serp" aria-label="Voorbeeld in Google">
					<small><?php echo esc_html( preg_replace( '#^https?://#', '', home_url( '/' ) ) ); ?> › kennisbank</small>
					<strong id="nx-bw-serp-t"></strong>
					<span id="nx-bw-serp-d"></span>
				</div>
				<p><label for="nx-bw-cta"><strong>Oproep onderaan het artikel</strong></label>
					<select id="nx-bw-cta" name="cta">
						<?php foreach ( Nexr_Admin_Portal::CTAS as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>"<?php selected( $cta, $k ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></p>
			</section>

			<section class="nx-admin__card nx-bw__step" id="nx-bw-step-5" role="tabpanel" aria-labelledby="nx-bw-tab-5">
				<h2>5. Controleren en publiceren</h2>
				<ul class="nx-bw__checks" id="nx-bw-checks" aria-live="polite"></ul>
				<p class="description">Groen is klaar, oranje is een tip. Je kunt ook publiceren als niet alles groen is, behalve als er nog voorbeeldtekst (✎) in staat.</p>
			</section>

			<div class="nx-bw__foot">
				<button type="button" class="button button-large" data-bw-prev>&larr; Vorige</button>
				<button type="button" class="button button-large" data-bw-next>Volgende &rarr;</button>
				<span class="nx-bw__spacer"></span>
				<button type="submit" name="status" value="draft" class="button button-large">Opslaan als concept</button>
				<?php if ( current_user_can( 'publish_posts' ) ) : ?>
					<button type="submit" name="status" value="publish" class="button button-primary button-large"><?php echo 'publish' === $status ? 'Wijzigingen publiceren' : 'Publiceren'; ?></button>
				<?php endif; ?>
			</div>
		</form>
		</div>
		<?php self::blog_script(); ?>
		<?php
	}

	public static function save_blog(): void {
		check_admin_referer( 'nexr_blog' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Geen toegang.' );
		}
		$id    = absint( $_POST['id'] ?? 0 );
		$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		if ( '' === $title ) {
			wp_safe_redirect( self::blog_url( $id, [ 'nx_msg' => 'notitle' ] ) );
			exit;
		}
		if ( $id && ( 'post' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) ) {
			wp_die( 'Geen toegang.' );
		}
		$content = wp_kses_post( wp_unslash( $_POST['content'] ?? '' ) );
		$want    = 'publish' === ( $_POST['status'] ?? '' ) && current_user_can( 'publish_posts' ) ? 'publish' : 'draft';
		$msg     = 'publish' === $want ? 'published' : 'draft';
		if ( 'publish' === $want && str_contains( $content . $title, self::DRAFT ) ) {
			$want = 'publish' === get_post_status( $id ) ? 'publish' : 'draft';
			$msg  = 'unfinished';
			if ( 'publish' === $want ) { // Gepubliceerd artikel niet overschrijven met onaf werk.
				wp_safe_redirect( self::blog_url( $id, [ 'nx_msg' => 'unfinished' ] ) );
				exit;
			}
		}
		$cats = array_values( array_filter( array_map( 'absint', (array) ( $_POST['cats'] ?? [] ) ), static fn( $c ) => term_exists( $c, 'category' ) ) );
		$data = [
			'post_type'     => 'post',
			'post_title'    => $title,
			'post_excerpt'  => sanitize_textarea_field( wp_unslash( $_POST['excerpt'] ?? '' ) ),
			'post_content'  => $content,
			'post_status'   => $want,
			'post_category' => $cats,
		];
		if ( $id ) {
			$data['ID'] = $id;
			wp_update_post( wp_slash( $data ) );
		} else {
			$id = (int) wp_insert_post( wp_slash( $data ) );
		}
		$thumb = absint( $_POST['thumb'] ?? 0 );
		if ( $thumb && wp_attachment_is_image( $thumb ) ) {
			set_post_thumbnail( $id, $thumb );
		} else {
			delete_post_thumbnail( $id );
		}
		update_post_meta( $id, '_yoast_wpseo_title', sanitize_text_field( wp_unslash( $_POST['seo_title'] ?? '' ) ) );
		update_post_meta( $id, '_yoast_wpseo_metadesc', sanitize_textarea_field( wp_unslash( $_POST['seo_desc'] ?? '' ) ) );
		update_post_meta( $id, '_yoast_wpseo_focuskw', sanitize_text_field( wp_unslash( $_POST['focus'] ?? '' ) ) );
		$cta = sanitize_key( wp_unslash( $_POST['cta'] ?? '' ) );
		update_post_meta( $id, '_nexr_cta', array_key_exists( $cta, Nexr_Admin_Portal::CTAS ) ? $cta : '' );
		do_action( 'nexr/audit', 'published' === $msg ? 'Artikel gepubliceerd' : 'Artikel opgeslagen', $title );
		wp_safe_redirect( self::blog_url( $id, [ 'nx_msg' => $msg ] ) );
		exit;
	}

	private static function blog_script(): void {
		?>
		<script>
		(function () {
			var form = document.querySelector('[data-nx-bw]');
			if (!form) { return; }
			var tabs = form.querySelectorAll('.nx-bw__steps [role=tab]');
			var steps = form.querySelectorAll('.nx-bw__step');
			var cur = 1;
			var $ = function (id) { return document.getElementById(id); };
			function content() {
				var ed = window.tinymce && tinymce.get('nx_content');
				return ed && !ed.isHidden() ? ed.getContent() : ($('nx_content') || {}).value || '';
			}
			function words(html) { var t = html.replace(/<[^>]+>/g, ' ').trim(); return t ? t.split(/\s+/).length : 0; }
			function show(n) {
				cur = Math.max(1, Math.min(steps.length, n));
				steps.forEach(function (s, i) { s.hidden = i + 1 !== cur; });
				tabs.forEach(function (t, i) { t.setAttribute('aria-selected', i + 1 === cur ? 'true' : 'false'); t.tabIndex = i + 1 === cur ? 0 : -1; });
				form.querySelector('[data-bw-prev]').disabled = cur === 1;
				form.querySelector('[data-bw-next]').hidden = cur === steps.length;
				if (cur === 4) { serp(); }
				if (cur === 5) { checks(); }
				if (cur === 3) { count(); }
				form.scrollIntoView({ behavior: 'smooth', block: 'start' });
			}
			tabs.forEach(function (t) { t.addEventListener('click', function () { show(+t.dataset.step); }); });
			form.querySelector('[data-bw-prev]').addEventListener('click', function () { show(cur - 1); });
			form.querySelector('[data-bw-next]').addEventListener('click', function () { show(cur + 1); });

			// Foto
			var frame;
			$('nx-bw-pick').addEventListener('click', function () {
				if (!frame) {
					frame = wp.media({ title: 'Kies een foto voor het artikel', button: { text: 'Deze foto gebruiken' }, library: { type: 'image' }, multiple: false });
					frame.on('select', function () {
						var a = frame.state().get('selection').first().toJSON();
						var src = (a.sizes && (a.sizes.medium_large || a.sizes.large || a.sizes.full) || a).url;
						$('nx-bw-thumb').value = a.id;
						$('nx-bw-photo').innerHTML = '';
						var img = document.createElement('img'); img.src = src; img.alt = a.alt || '';
						$('nx-bw-photo').appendChild(img);
						$('nx-bw-unpick').hidden = false;
					});
				}
				frame.open();
			});
			$('nx-bw-unpick').addEventListener('click', function () {
				$('nx-bw-thumb').value = 0; $('nx-bw-photo').innerHTML = '<span>Nog geen foto gekozen</span>'; this.hidden = true;
			});

			// Tellers en Google-voorbeeld
			function lens() {
				form.querySelectorAll('.nx-bw__len').forEach(function (s) {
					var f = $(s.dataset.for), n = f.value.length || (s.dataset.for === 'nx-bw-seot' ? $('nx-bw-title').value.length + 7 : 0), max = +s.dataset.max;
					s.textContent = n + ' / ' + max + ' tekens';
					s.className = 'nx-bw__len ' + (n > max ? 'is-bad' : n > max * 0.6 ? 'is-good' : '');
				});
			}
			function serp() {
				var t = $('nx-bw-seot').value || ($('nx-bw-title').value + ' | NexR');
				var d = $('nx-bw-seod').value || $('nx-bw-excerpt').value || 'Vul een omschrijving in, anders kiest Google zelf een stukje tekst.';
				$('nx-bw-serp-t').textContent = t.length > 60 ? t.slice(0, 58) + '…' : t;
				$('nx-bw-serp-d').textContent = d.length > 158 ? d.slice(0, 155) + '…' : d;
				lens();
			}
			['nx-bw-seot', 'nx-bw-seod', 'nx-bw-title', 'nx-bw-excerpt'].forEach(function (id) { $(id).addEventListener('input', serp); });
			function count() { var n = words(content()); form.querySelector('.nx-bw__count').textContent = n + ' woorden' + (n < 600 ? ' · voor Google werkt 600 tot 1.200 woorden meestal goed' : ''); }

			function checks() {
				var c = content(), title = $('nx-bw-title').value, kw = $('nx-bw-focus').value.trim().toLowerCase(), n = words(c);
				var list = [
					[title.length > 0, 'Titel ingevuld', 'Geef het artikel een titel (stap 1)'],
					[form.querySelectorAll('[name="cats[]"]:checked').length > 0, 'Categorie gekozen', 'Kies een categorie (stap 1)'],
					[$('nx-bw-excerpt').value.trim().length > 20, 'Samenvatting ingevuld', 'Schrijf een korte samenvatting (stap 1)'],
					[+$('nx-bw-thumb').value > 0, 'Foto gekozen', 'Kies een foto (stap 2)'],
					[c.indexOf('✎') === -1 && title.indexOf('✎') === -1, 'Geen voorbeeldtekst meer', 'Er staat nog voorbeeldtekst met ✎ (stap 3)', true],
					[n >= 600, n + ' woorden', 'Nog maar ' + n + ' woorden; 600 of meer helpt in Google (stap 3)'],
					[/<h2/i.test(c), 'Tekst heeft kopjes', 'Voeg kopjes (Kop 2) toe (stap 3)'],
					[new RegExp('href="(' + location.origin.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '|/)', 'i').test(c), 'Link naar een andere pagina van NexR', 'Voeg een link toe naar een dienst of contact (stap 3)'],
					[kw && title.toLowerCase().indexOf(kw) !== -1, 'Zoekwoord staat in de titel', kw ? 'Zet het zoekwoord in de titel' : 'Kies een zoekwoord (stap 4)'],
					[$('nx-bw-seod').value.length >= 80 && $('nx-bw-seod').value.length <= 160, 'Omschrijving voor Google is goed', 'Schrijf een omschrijving van 80 tot 160 tekens (stap 4)']
				];
				var ul = $('nx-bw-checks'); ul.innerHTML = '';
				list.forEach(function (r) {
					var li = document.createElement('li');
					li.className = r[0] ? 'is-ok' : (r[3] ? 'is-bad' : 'is-tip');
					li.textContent = r[0] ? r[1] : r[2];
					ul.appendChild(li);
				});
			}
			form.addEventListener('submit', function (e) {
				if (window.tinymce) { tinymce.triggerSave(); }
				if (e.submitter && e.submitter.value === 'publish' && content().indexOf('✎') !== -1) {
					e.preventDefault(); show(5); alert('Er staat nog voorbeeldtekst met ✎ in het artikel. Vervang die eerst, of sla op als concept.');
				}
			});
			// Stappen pas verbergen als de editor klaar is, anders krijgt hij geen hoogte.
			window.addEventListener('load', function () { show(1); serp(); });
		})();
		</script>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Opmaak
	 * ------------------------------------------------------------------- */

	private static function styles(): void {
		?>
		<style>
		.nx-ag__layout{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:18px;margin-top:18px;align-items:start}
		@media (max-width:1200px){.nx-ag__layout{grid-template-columns:1fr}}
		.nx-ag__bar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:14px}
		.nx-ag__bar h2{margin:0 6px;font-size:20px;min-width:170px;text-align:center}
		.nx-ag__filter{margin-left:auto}
		.nx-ag__grid{border:1px solid #D5D5D5;border-radius:10px;overflow:hidden}
		.nx-ag__row{display:grid;grid-template-columns:repeat(7,minmax(0,1fr))}
		.nx-ag__row--head div{padding:8px;background:#000;color:#fff;font-weight:700;font-size:12px;text-transform:uppercase;letter-spacing:.06em}
		.nx-ag__day{min-height:112px;padding:6px;border-top:1px solid #E6E6E6;border-left:1px solid #E6E6E6;display:flex;flex-direction:column;gap:4px;background:#fff}
		.nx-ag__day:first-child{border-left:0}
		.nx-ag__day.is-weekend{background:#FAFAFA}
		.nx-ag__day.is-other{background:#F3F3F3}
		.nx-ag__day.is-other .nx-ag__num{color:#8c8f94}
		.nx-ag__num{align-self:flex-start;display:inline-grid;place-items:center;min-width:28px;height:28px;border-radius:999px;color:#111;font-weight:700;text-decoration:none}
		.nx-ag__num:hover,.nx-ag__num:focus{background:#FDE7F2;color:#B80A66}
		.nx-ag__day.is-today .nx-ag__num{background:#E00D7C;color:#fff}
		.nx-ag__ev{display:block;padding:5px 7px;border-radius:6px;background:var(--c);color:#fff;text-decoration:none;font-size:12px;line-height:1.3;overflow:hidden}
		.nx-ag__ev strong{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
		.nx-ag__ev span{display:block;opacity:.92;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
		.nx-ag__ev:hover,.nx-ag__ev:focus{color:#fff;box-shadow:0 0 0 2px #fff,0 0 0 4px var(--c)}
		.nx-ag__side{display:grid;gap:18px}
		.nx-ag__form label{display:block;margin-bottom:4px}
		.nx-ag__form input[type=text],.nx-ag__form input[type=date],.nx-ag__form input[type=time],.nx-ag__form select,.nx-ag__form textarea{width:100%;max-width:none}
		.nx-ag__cols{display:grid;grid-template-columns:1.4fr 1fr 1fr;gap:8px}
		.nx-ag__btns{display:flex;flex-wrap:wrap;gap:12px;align-items:center}
		.nx-ag__del{color:#b32d2e!important}
		.nx-ag__list{margin:0;padding:0;list-style:none}
		.nx-ag__list li{display:grid;grid-template-columns:12px 1fr auto;gap:10px;align-items:start;padding:10px 0;border-top:1px solid #EEE}
		.nx-ag__list li:first-child{border-top:0}
		.nx-ag__dot{width:12px;height:12px;margin-top:4px;border-radius:999px;background:var(--c)}
		.nx-ag__list small{color:#50575e}
		.nx-bw__steps{display:flex;flex-wrap:wrap;gap:8px;margin:18px 0;padding:0;list-style:none;counter-reset:s}
		.nx-bw__steps button{display:flex;align-items:center;gap:8px;padding:10px 16px;border:1px solid #D5D5D5;border-radius:999px;background:#fff;color:#111;font-size:14px;font-weight:600;cursor:pointer}
		.nx-bw__steps button span{display:inline-grid;place-items:center;width:24px;height:24px;border-radius:999px;background:#EEE;font-size:12px}
		.nx-bw__steps button[aria-selected=true]{border-color:#E00D7C;box-shadow:0 0 0 1px #E00D7C}
		.nx-bw__steps button[aria-selected=true] span{background:#E00D7C;color:#fff}
		.nx-bw__step{max-width:900px}
		.nx-bw__step h2{font-size:20px;margin-bottom:14px}
		.nx-bw__step label{display:block;margin-bottom:4px}
		.nx-bw__step input[type=text],.nx-bw__step textarea,.nx-bw__step select{width:100%;max-width:none;font-size:15px}
		.nx-bw__cats{display:flex;flex-wrap:wrap;gap:8px 18px;margin:6px 0 14px}
		.nx-bw__cats label{display:inline-flex;gap:6px;align-items:center;margin:0}
		.nx-bw__photo{display:grid;place-items:center;max-width:640px;aspect-ratio:16/9;border:2px dashed #D5D5D5;border-radius:12px;overflow:hidden;background:#FAFAFA;color:#50575e}
		.nx-bw__photo img{width:100%;height:100%;object-fit:cover}
		.nx-bw__count{color:#50575e}
		.nx-bw__len{font-weight:400;color:#50575e;font-size:12px}
		.nx-bw__len.is-good{color:#0F7B6C}.nx-bw__len.is-bad{color:#b32d2e}
		.nx-bw__serp{display:grid;gap:2px;max-width:600px;margin:4px 0 18px;padding:14px 16px;border:1px solid #E6E6E6;border-radius:10px;font-family:arial,sans-serif}
		.nx-bw__serp small{color:#202124}
		.nx-bw__serp strong{color:#1a0dab;font-size:19px;font-weight:400}
		.nx-bw__serp span{color:#4d5156;font-size:14px}
		.nx-bw__checks{margin:0;padding:0;list-style:none;display:grid;gap:6px}
		.nx-bw__checks li{padding:8px 12px 8px 36px;border-radius:8px;position:relative}
		.nx-bw__checks li::before{position:absolute;left:12px;font-weight:800}
		.nx-bw__checks .is-ok{background:#E7F5EF}.nx-bw__checks .is-ok::before{content:"✓";color:#0F7B6C}
		.nx-bw__checks .is-tip{background:#FFF4E5}.nx-bw__checks .is-tip::before{content:"!";color:#8A4B08}
		.nx-bw__checks .is-bad{background:#FBEAEA}.nx-bw__checks .is-bad::before{content:"×";color:#b32d2e}
		.nx-bw__foot{position:sticky;bottom:0;z-index:5;display:flex;flex-wrap:wrap;gap:10px;align-items:center;max-width:900px;margin-top:14px;padding:12px 0;background:#f0f0f1}
		.nx-bw__spacer{flex:1}
		</style>
		<?php
	}
}
