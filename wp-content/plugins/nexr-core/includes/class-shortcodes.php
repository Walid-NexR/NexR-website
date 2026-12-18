<?php
defined( 'ABSPATH' ) || exit;

/**
 * Shortcodes (ook bruikbaar via het Elementor-widget "NexR blok" of de Shortcode-widget):
 *  [nexr_form type="contact|booklet|partner|assessment|newsletter" booklet="ID" submit="Knoptekst" compact="1"]
 *  [nexr_thanks type="contact|booklet|partner|assessment|newsletter|newsletter_confirmed"]
 *  [nexr_people group="team|partners"]
 *  [nexr_testimonials limit="3" ids="1,2"]
 *  [nexr_booklets]
 *  [nexr_posts count="3" category="slug"]
 *  [nexr_optimum]
 *  [nexr_pi_link label="Probeer de vragenlijst"]
 */
class Nexr_Shortcodes {

	public static function init(): void {
		add_shortcode( 'nexr_form', [ __CLASS__, 'form' ] );
		add_shortcode( 'nexr_thanks', [ __CLASS__, 'thanks' ] );
		add_shortcode( 'nexr_people', [ __CLASS__, 'people' ] );
		add_shortcode( 'nexr_testimonials', [ __CLASS__, 'testimonials' ] );
		add_shortcode( 'nexr_booklets', [ __CLASS__, 'booklets' ] );
		add_shortcode( 'nexr_posts', [ __CLASS__, 'posts' ] );
		add_shortcode( 'nexr_optimum', [ __CLASS__, 'optimum' ] );
		add_shortcode( 'nexr_pi_link', [ __CLASS__, 'pi_link' ] );
		add_shortcode( 'nexr_pi_sim', [ __CLASS__, 'pi_sim' ] );
		add_shortcode( 'nexr_stats', [ __CLASS__, 'stats' ] );
	}

	public static function form( $atts ): string {
		$a = shortcode_atts( [ 'type' => 'contact', 'booklet' => '', 'submit' => '', 'compact' => '', 'hide' => '', 'id' => '' ], $atts, 'nexr_form' );
		$args = array_filter( [
			'booklet'   => $a['booklet'],
			'submit'    => $a['submit'],
			'compact'   => $a['compact'],
			'hide'      => $a['hide'],
			'id_suffix' => $a['id'],
		] );
		return Nexr_Forms::render( sanitize_key( $a['type'] ), $args );
	}

	public static function thanks( $atts ): string {
		$a       = shortcode_atts( [ 'type' => '' ], $atts, 'nexr_thanks' );
		$type    = sanitize_key( $a['type'] );
		$receipt = Nexr_Forms::receipt();
		$test    = Nexr_Mailer::is_test_mode();
		$out     = '';
		$note    = $test ? '<p class="nx-testnote"><strong>Testmodus:</strong> er is geen echte e-mail verstuurd. Het bericht staat in WordPress onder Aanvragen › Mail-log.</p>' : '';

		switch ( $type ) {
			case 'booklet':
				$b = $receipt['booklet'] ?? null;
				if ( $b && ! empty( $b['show'] ) && ! empty( $b['url'] ) ) {
					$out .= sprintf(
						'<div class="nx-thanks-box"><p>Je kunt <strong>%s</strong> ook direct downloaden:</p><p><a class="nx-btn nx-btn--primary" href="%s" rel="nofollow">Download het boekje (pdf)</a></p><p class="nx-small">Deze link is persoonlijk en werkt tijdelijk.</p></div>',
						esc_html( $b['title'] ),
						esc_url( $b['url'] )
					);
				}
				$out .= $note;
				break;

			case 'assessment':
				$out .= sprintf(
					'<p><a class="nx-btn nx-btn--primary" href="%s" target="_blank" rel="noopener">Start de PI-vragenlijst <span class="screen-reader-text">(opent in een nieuw venster)</span></a></p>',
					esc_url( nexr_setting( 'pi_assessment_url' ) )
				);
				$out .= $note;
				break;

			case 'newsletter_confirmed':
				$state = sanitize_key( wp_unslash( $_GET['nx_nl'] ?? '' ) );
				$msgs  = [
					'confirmed'    => [ 'Je inschrijving is bevestigd', 'Bedankt! Je ontvangt voortaan de nieuwsbrief van NexR. Uitschrijven kan altijd via de link in elke nieuwsbrief.' ],
					'unsubscribed' => [ 'Je bent uitgeschreven', 'Je ontvangt de nieuwsbrief niet meer. Jammer dat je gaat, en bedankt voor het lezen.' ],
					'expired'      => [ 'De bevestigingslink is verlopen', 'Schrijf je gerust opnieuw in; je ontvangt dan een nieuwe link.' ],
					'invalid'      => [ 'Deze link werkt niet (meer)', 'Misschien heb je al eerder op de link geklikt. Schrijf je gerust opnieuw in als je de nieuwsbrief wilt ontvangen.' ],
				];
				[ $title, $text ] = $msgs[ $state ] ?? [ 'Nieuwsbrief', 'Hier zie je de status van je inschrijving zodra je op de link in de e-mail hebt geklikt.' ];
				$out .= sprintf( '<div class="nx-thanks-box" role="status"><h2>%s</h2><p>%s</p></div>', esc_html( $title ), esc_html( $text ) );
				break;

			default:
				$out .= $note;
		}
		if ( ! empty( $receipt['newsletter'] ) && 'newsletter_confirmed' !== $type && 'newsletter' !== $type ) {
			$out .= '<p class="nx-small">Je hebt je ook aangemeld voor de nieuwsbrief. Bevestig dat via de link in de aparte e-mail die we je sturen.</p>';
		}
		return $out ? '<div class="nx-thanks">' . $out . '</div>' : '';
	}

	public static function initials( string $name ): string {
		$parts = preg_split( '/\s+/', trim( $name ) );
		$first = mb_substr( $parts[0] ?? '', 0, 1 );
		$last  = count( $parts ) > 1 ? mb_substr( end( $parts ), 0, 1 ) : '';
		return mb_strtoupper( $first . $last );
	}

	public static function people( $atts ): string {
		$a     = shortcode_atts( [ 'group' => 'team', 'heading' => 'h3' ], $atts, 'nexr_people' );
		$tag   = in_array( $a['heading'], [ 'h2', 'h3', 'h4' ], true ) ? $a['heading'] : 'h3';
		$posts = get_posts( [
			'post_type'      => 'nexr_person',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'orderby'        => [ 'menu_order' => 'ASC', 'title' => 'ASC' ],
			'tax_query'      => [ [ 'taxonomy' => 'nexr_group', 'field' => 'slug', 'terms' => sanitize_title( $a['group'] ) ] ], // phpcs:ignore
		] );
		if ( ! $posts ) {
			return '';
		}
		$out = '<ul class="nx-people nx-people--' . esc_attr( sanitize_title( $a['group'] ) ) . '" role="list">';
		foreach ( $posts as $p ) {
			$name    = get_the_title( $p );
			$role    = (string) get_post_meta( $p->ID, 'nexr_role', true );
			$tagline = (string) get_post_meta( $p->ID, 'nexr_tagline', true );
			$li      = (string) get_post_meta( $p->ID, 'nexr_linkedin', true );
			$photo   = has_post_thumbnail( $p ) ? get_the_post_thumbnail( $p, 'medium_large', [ 'class' => 'nx-person__img', 'alt' => 'Portret van ' . $name, 'loading' => 'lazy' ] ) : '<span class="nx-person__mono" aria-hidden="true">' . esc_html( self::initials( $name ) ) . '</span>';
			$out    .= '<li class="nx-person">';
			$out    .= '<div class="nx-person__media">' . $photo . '</div>';
			$out    .= '<div class="nx-person__body">';
			$out    .= sprintf( '<%1$s class="nx-person__name">%2$s</%1$s>', $tag, esc_html( $name ) );
			if ( $role ) {
				$out .= '<p class="nx-person__role">' . esc_html( $role ) . '</p>';
			}
			if ( $tagline ) {
				$out .= '<p class="nx-person__tagline">“' . esc_html( $tagline ) . '”</p>';
			}
			$content = trim( (string) $p->post_content );
			if ( $content ) {
				$out .= '<div class="nx-person__bio">' . wp_kses_post( wpautop( $content ) ) . '</div>';
			}
			if ( $li ) {
				$out .= sprintf( '<p class="nx-person__links"><a href="%s" target="_blank" rel="noopener">LinkedIn<span class="screen-reader-text"> van %s (opent in een nieuw venster)</span></a></p>', esc_url( $li ), esc_html( $name ) );
			}
			$out .= '</div></li>';
		}
		return $out . '</ul>';
	}

	public static function testimonials( $atts ): string {
		$a    = shortcode_atts( [ 'limit' => 3, 'ids' => '', 'merknaam' => '' ], $atts, 'nexr_testimonials' );
		$args = [
			'post_type'      => 'nexr_testimonial',
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, (int) $a['limit'] ),
			'orderby'        => [ 'menu_order' => 'ASC', 'date' => 'DESC' ],
		];
		if ( $a['ids'] ) {
			$args['post__in']       = array_map( 'absint', explode( ',', $a['ids'] ) );
			$args['orderby']        = 'post__in';
			$args['posts_per_page'] = count( $args['post__in'] );
		}
		$posts = get_posts( $args );
		if ( ! $posts ) {
			return '';
		}
		$out = '<div class="nx-quotes">';
		foreach ( $posts as $p ) {
			$name = (string) get_post_meta( $p->ID, 'nexr_person_name', true );
			$role = (string) get_post_meta( $p->ID, 'nexr_person_role', true );
			$org  = (string) get_post_meta( $p->ID, 'nexr_organisation', true ) ?: get_the_title( $p );
			$cite = implode( ', ', array_filter( [ $role, $org ] ) );
			$out .= '<figure class="nx-quote">';
			$quote = $p->post_content;
			if ( $a['merknaam'] ) {
				// Op de pagina over The Predictive Index schrijven we de merknaam voluit. In citaten staat de
				// aanvulling tussen blokhaken, zodat zichtbaar blijft dat het een redactionele wijziging is.
				$quote = (string) preg_replace( '/\bPI\b/', '[The Predictive Index]', $quote );
			}
			$out .= '<blockquote class="nx-quote__text">' . wp_kses_post( wpautop( $quote ) ) . '</blockquote>';
			$out .= '<figcaption class="nx-quote__cite">' . ( $name ? '<strong>' . esc_html( $name ) . '</strong>' : '' ) . ( $cite ? '<span>' . esc_html( $cite ) . '</span>' : '' ) . '</figcaption>';
			$out .= '</figure>';
		}
		return $out . '</div>';
	}

	public static function booklets( $atts ): string {
		$items = Nexr_Booklets::available();
		if ( ! $items ) {
			return current_user_can( 'edit_posts' ) ? '<p><em>Nog geen boekjes met bestand. Voeg ze toe via Aanvragen › Boekjes.</em></p>' : '';
		}
		$out = '<ul class="nx-booklets" role="list">';
		foreach ( $items as $id => $title ) {
			$out .= '<li class="nx-booklet">';
			if ( has_post_thumbnail( $id ) ) {
				$out .= '<div class="nx-booklet__cover">' . get_the_post_thumbnail( $id, 'medium_large', [ 'alt' => '', 'loading' => 'lazy' ] ) . '</div>';
			}
			$out .= '<div class="nx-booklet__body"><h3 class="nx-booklet__title">' . esc_html( $title ) . '</h3>';
			$excerpt = get_the_excerpt( $id );
			if ( $excerpt ) {
				$out .= '<p>' . esc_html( $excerpt ) . '</p>';
			}
			// Inhoud van het boekje (bewerkbaar via Aanvragen › Boekjes): wat je erin vindt.
			$content = trim( (string) get_post_field( 'post_content', $id ) );
			if ( '' !== $content ) {
				$out .= '<p class="nx-booklet__label">Wat je erin vindt</p><div class="nx-booklet__content">' . wp_kses_post( $content ) . '</div>';
			}
			$out .= sprintf(
				'<p class="nx-booklet__cta"><a class="nx-btn nx-btn--primary" href="%s">Stuur mij dit boekje<span class="screen-reader-text">: %s</span></a></p>',
				esc_url( add_query_arg( 'boekje', $id, get_permalink() ) . '#nexr-form-booklet' ),
				esc_html( $title )
			);
			$out .= '</div></li>';
		}
		return $out . '</ul>';
	}

	public static function posts( $atts ): string {
		$a    = shortcode_atts( [ 'count' => 3, 'category' => '', 'exclude' => '' ], $atts, 'nexr_posts' );
		$args = [
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => max( 1, min( 12, (int) $a['count'] ) ),
			'ignore_sticky_posts' => true,
		];
		if ( $a['category'] ) {
			$args['category_name'] = sanitize_title( $a['category'] );
		}
		if ( $a['exclude'] ) {
			$args['post__not_in'] = array_map( 'absint', explode( ',', $a['exclude'] ) );
		}
		$q = new WP_Query( $args );
		if ( ! $q->have_posts() ) {
			return '';
		}
		$out = '<ul class="nx-cards nx-cards--posts" role="list">';
		while ( $q->have_posts() ) {
			$q->the_post();
			$cats = get_the_category();
			$out .= '<li class="nx-card nx-card--post">';
			if ( has_post_thumbnail() ) {
				$out .= '<div class="nx-card__media">' . get_the_post_thumbnail( null, 'medium_large', [ 'alt' => '', 'loading' => 'lazy' ] ) . '</div>';
			}
			$out .= '<div class="nx-card__body">';
			if ( $cats ) {
				$out .= '<p class="nx-card__eyebrow">' . esc_html( $cats[0]->name ) . '</p>';
			}
			$out .= sprintf( '<h3 class="nx-card__title"><a href="%s">%s</a></h3>', esc_url( get_permalink() ), esc_html( get_the_title() ) );
			$out .= '<p class="nx-card__text">' . esc_html( wp_trim_words( get_the_excerpt(), 22 ) ) . '</p>';
			$out .= sprintf( '<p class="nx-card__meta"><time datetime="%s">%s</time></p>', esc_attr( get_the_date( 'c' ) ), esc_html( get_the_date() ) );
			$out .= '</div></li>';
		}
		wp_reset_postdata();
		return $out . '</ul>';
	}

	/** Het NexR Optimum: vier elementen en hun verbindingen (uit het NexR-boekje). */
	public static function optimum( $atts ): string {
		$a  = shortcode_atts( [ 'heading' => 'h3', 'links' => '1' ], $atts, 'nexr_optimum' );
		$h  = in_array( $a['heading'], [ 'h2', 'h3', 'h4' ], true ) ? $a['heading'] : 'h3';
		$el = [
			'bedoeling' => [ 'Bedoeling', 'Het ideaal dat de organisatie nastreeft. Waarom wil je er zijn, en wat maakt dat medewerkers er elke dag voor gaan?' ],
			'strategie' => [ 'Strategie', 'De doelen en strategieën voor de korte en middellange termijn. Hoe positioneer je je organisatie en hoe bereik je je doelen?' ],
			'structuur' => [ 'Structuur', 'De verdeling van taken en verantwoordelijkheden in primaire en ondersteunende processen.' ],
			'mens'      => [ 'Mens & Leiderschap', 'Hoe leiderschap, samenwerking, communicatie en besluitvorming in de organisatie verlopen.' ],
		];
		$links = [
			[ 'Contingent', 'Bedoeling en strategie' ],
			[ 'Logisch', 'Strategie en structuur' ],
			[ 'Consistent', 'Structuur en mens' ],
			[ 'Betrokken', 'Mens en bedoeling' ],
		];
		$out = '<div class="nx-optimum"><ul class="nx-optimum__elements" role="list">';
		foreach ( $el as $key => [ $title, $text ] ) {
			$out .= sprintf(
				'<li class="nx-optimum__el nx-optimum__el--%1$s">%2$s<%3$s class="nx-optimum__title">%4$s</%3$s><p>%5$s</p></li>',
				esc_attr( $key ),
				nexr_optimum_icon( $key ),
				$h,
				esc_html( $title ),
				esc_html( $text )
			);
		}
		$out .= '</ul>';
		// links="0" laat de verbindingen (Contingent, Logisch, Consistent, Betrokken) weg, zoals op de homepage.
		if ( '0' !== (string) $a['links'] ) {
			$out .= '<ul class="nx-optimum__links" role="list" aria-label="Verbindingen tussen de elementen">';
			foreach ( $links as [ $word, $pair ] ) {
				$out .= sprintf( '<li><strong>%s</strong> <span>%s</span></li>', esc_html( $word ), esc_html( $pair ) );
			}
			$out .= '</ul>';
		}
		return $out . '</div>';
	}

	public static function pi_link( $atts ): string {
		$a = shortcode_atts( [ 'label' => 'Start de PI-vragenlijst', 'class' => 'nx-btn nx-btn--primary' ], $atts, 'nexr_pi_link' );
		return sprintf(
			'<a class="%s" href="%s" target="_blank" rel="noopener">%s<span class="screen-reader-text"> (opent in een nieuw venster)</span></a>',
			esc_attr( $a['class'] ),
			esc_url( nexr_setting( 'pi_assessment_url' ) ),
			esc_html( $a['label'] )
		);
	}

	/**
	 * Grote cijfers met een rustige telleranimatie (alleen als beweging is toegestaan).
	 * Gebruik: [nexr_stats items="10000|+|klanten;2500000|+|assessments"]
	 * De eindwaarde staat altijd in de HTML; zonder JavaScript of bij beperkte beweging is er geen animatie.
	 */
	public static function stats( $atts ): string {
		$a   = shortcode_atts( [ 'items' => '', 'label' => '' ], $atts, 'nexr_stats' );
		$out = '<dl class="nx-stats"' . ( $a['label'] ? ' aria-label="' . esc_attr( $a['label'] ) . '"' : '' ) . '>';
		foreach ( array_filter( explode( ';', (string) $a['items'] ) ) as $item ) {
			[ $num, $suffix, $label ] = array_pad( explode( '|', $item ), 3, '' );
			$num   = (int) $num;
			$shown = number_format( $num, 0, ',', '.' ) . $suffix;
			$out  .= '<div class="nx-stat"><dt class="nx-stat__label">' . esc_html( $label ) . '</dt>'
				. '<dd class="nx-stat__num"><span class="nx-stat__value" data-count="' . $num . '" data-suffix="' . esc_attr( $suffix ) . '" aria-hidden="true">' . esc_html( $shown ) . '</span>'
				. '<span class="screen-reader-text">' . esc_html( $shown ) . '</span></dd></div>';
		}
		return $out . '</dl>';
	}

	/**
	 * Klikbare simulatie van een resultaatpagina van The Predictive Index, in de stijl en kleuren van de
	 * echte omgeving (zoals op de schermopname van NexR), met uitsluitend fictieve gegevens.
	 * Drie onderdelen zijn open; de overige tonen een overlay met een uitnodiging voor een kennismaking.
	 * Werkt met toetsenbord (pijltjestoetsen, Home/End, Escape) en schermlezer; logica in het thema (main.js).
	 */
	public static function pi_sim( $atts ): string {
		$a   = shortcode_atts( [ 'cta' => '' ], $atts, 'nexr_pi_sim' );
		$cta = $a['cta'] ? $a['cta'] : home_url( '/contact/' );
		$uid = 'nx-sim-' . wp_unique_id();

		// Fictieve gegevens in standaarddeviaties (-3 tot +3); zone = gedragsdoel van de fictieve functie.
		$factors = [
			[ 'A', 'Meewerkend', 'Onafhankelijk', 0.8, 0.2, 1.4 ],
			[ 'B', 'Gereserveerd', 'Sociaal', 0.3, -0.3, 0.9 ],
			[ 'C', 'Voortvarend', 'Onverstoorbaar', -1.0, -1.6, -0.4 ],
			[ 'D', 'Flexibel', 'Precies', 1.2, 0.6, 1.8 ],
		];

		$chart = static function ( bool $zones ) use ( $factors, $uid ): string {
			$x0 = 170; $x1 = 590; $u = ( $x1 - $x0 ) / 6; $X = static fn( float $s ): float => round( $x0 + ( $s + 3 ) * $u, 1 );
			$svg = '<svg class="nx-pisim__chart" viewBox="0 0 760 250" focusable="false" aria-hidden="true">'
				. '<line class="nx-pisim__mid" x1="' . $X( 0 ) . '" y1="14" x2="' . $X( 0 ) . '" y2="168"/>';
			$pts = [];
			foreach ( $factors as $i => [ $l, $left, $right, $v, $zmin, $zmax ] ) {
				$y = 30 + $i * 40;
				$svg .= '<text class="nx-pisim__pole' . ( $v < 0 ? ' is-strong' : '' ) . '" x="' . ( $x0 - 14 ) . '" y="' . ( $y + 5 ) . '" text-anchor="end">' . esc_html( $left ) . '</text>'
					. '<rect class="nx-pisim__track" x="' . $x0 . '" y="' . ( $y - 11 ) . '" width="' . ( $x1 - $x0 ) . '" height="22" rx="11"/>'
					. ( $zones ? '<rect class="nx-pisim__zone" x="' . $X( $zmin ) . '" y="' . ( $y - 11 ) . '" width="' . round( ( $zmax - $zmin ) * $u, 1 ) . '" height="22" rx="11"/>' : '' )
					. '<text class="nx-pisim__pole' . ( $v >= 0 ? ' is-strong' : '' ) . '" x="' . ( $x1 + 14 ) . '" y="' . ( $y + 5 ) . '">' . esc_html( $right ) . '</text>';
				$pts[] = [ $X( $v ), $y, $l ];
			}
			$svg .= '<polyline class="nx-pisim__link" points="' . implode( ' ', array_map( static fn( $p ) => $p[0] . ',' . $p[1], $pts ) ) . '"/>';
			foreach ( $pts as [ $px, $py, $l ] ) {
				$svg .= '<circle class="nx-pisim__dot" cx="' . $px . '" cy="' . $py . '" r="11"/><text class="nx-pisim__letter" x="' . $px . '" y="' . ( $py + 4.5 ) . '" text-anchor="middle">' . $l . '</text>';
			}
			foreach ( [ -3, -2, -1, 0, 1, 2, 3 ] as $s ) {
				$svg .= '<text class="nx-pisim__tick" x="' . $X( $s ) . '" y="196" text-anchor="middle">' . ( 0 === $s ? '0' : ( $s > 0 ? '+' : '−' ) . abs( $s ) . 'σ' ) . '</text>';
			}
			$svg .= '<text class="nx-pisim__pole" x="' . ( $x0 - 14 ) . '" y="231" text-anchor="end">Subjectief</text>'
				. '<line class="nx-pisim__axis" x1="' . $x0 . '" y1="226" x2="' . $x1 . '" y2="226"/>'
				. '<text class="nx-pisim__pole is-strong" x="' . ( $x1 + 14 ) . '" y="231">Objectief</text>'
				. '<circle class="nx-pisim__dot" cx="' . $X( 0.4 ) . '" cy="226" r="11"/><text class="nx-pisim__letter" x="' . $X( 0.4 ) . '" y="230.5" text-anchor="middle">E</text>'
				. '</svg>';
			$sr = '<ul class="screen-reader-text">';
			foreach ( $factors as [ $l, $left, $right, $v, $zmin, $zmax ] ) {
				$sr .= '<li>' . esc_html( sprintf( '%s, %s tegenover %s: Lotte staat %s.%s', $l, $left, $right, $v >= 0 ? 'aan de kant van ' . strtolower( $right ) : 'aan de kant van ' . strtolower( $left ), $zones ? ' Dat valt binnen het gedragsdoel.' : '' ) ) . '</li>';
			}
			$sr .= '</ul>';
			$legend = '<p class="nx-pisim__legend" aria-hidden="true"><span class="nx-pisim__key-dot"></span> = Lotte' . ( $zones ? ' <span class="nx-pisim__key-zone"></span> = Gedragsdoel voor deze functie' : '' ) . '</p>';
			return $legend . '<div class="nx-pisim__scroll" tabindex="-1">' . $svg . '</div><p class="nx-pisim__swipe" aria-hidden="true">Schuif opzij voor de hele grafiek</p>' . $sr;
		};

		$open = [
			'gedrag'       => [ 'Over Lotte', 'Gedragsrapport', '<div class="nx-pisim__card"><h4>Gedragspatroon</h4><p class="nx-pisim__intro">Lotte werkt het liefst zelfstandig en nauwkeurig. Ze legt makkelijk contact en houdt van tempo.</p>' . $chart( false ) . '</div>'
				. '<div class="nx-pisim__card"><h4>Sterke gedragskenmerken</h4><ul class="nx-pisim__list"><li>Neemt zelf het initiatief en hakt knopen door</li><li>Brengt mensen bij elkaar en overlegt graag</li><li>Werkt zorgvuldig en volgens duidelijke afspraken</li></ul></div>' ],
			'geschiktheid' => [ 'Geschiktheid voor de functie', 'Geschiktheid gedragsdoel', '<div class="nx-pisim__card"><div class="nx-pisim__cardhead"><h4>Geschiktheid gedragsdoel</h4><span class="nx-pisim__score">Geschiktheidsscore: <strong>Hoog</strong></span></div><p class="nx-pisim__intro">Bekijk hoe de natuurlijke neigingen van Lotte overeenkomen met het gedragsdoel van de functie.</p>' . $chart( true ) . '</div>' ],
			'cognitief'    => [ '', 'Geschiktheid van cognitief doel', '<div class="nx-pisim__note"><strong>Onthoud:</strong> cognitieve resultaten behandel je vertrouwelijk.</div><div class="nx-pisim__card"><div class="nx-pisim__cardhead"><h4>Cognitief Assessment</h4><span class="nx-pisim__score">Binnen het doel</span></div><p class="nx-pisim__intro">Hoe snel en juist verwerkt Lotte nieuwe informatie, vergeleken met andere mensen?</p>' . self::bell_curve( 62, 45, 75 ) . '</div>' ],
		];
		$locked = [ 'momentopname' => [ 'Over Lotte', 'Momentopname' ], 'interview' => [ 'Interviewbouwer', 'Interviewvragen' ], 'relatie' => [ 'Werkdynamiek', 'Relatiehandleiding' ] ];
		$lock_svg = '<svg class="nx-pisim__lock" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 10V8a5 5 0 0 1 10 0v2" fill="none" stroke="currentColor" stroke-width="2"/><rect x="5" y="10" width="14" height="10" rx="2" fill="currentColor"/></svg>';

		// Volgorde in het menu, zoals in de omgeving: Over Lotte, Geschiktheid voor de functie, Interviewbouwer, Werkdynamiek.
		$order  = [ [ 'L', 'momentopname' ], [ 'O', 'gedrag' ], [ 'O', 'geschiktheid' ], [ 'O', 'cognitief' ], [ 'L', 'interview' ], [ 'L', 'relatie' ] ];
		$tabs   = '';
		$panels = '';
		$group  = '';
		foreach ( $order as [ $kind, $key ] ) {
			[ $g, $label ] = 'O' === $kind ? [ $open[ $key ][0] ?: $group, $open[ $key ][1] ] : $locked[ $key ];
			if ( $g !== $group ) {
				$tabs .= '<span class="nx-pisim__group" aria-hidden="true">' . esc_html( $g ) . '</span>';
				$group = $g;
			}
			if ( 'O' === $kind ) {
				$sel     = 'geschiktheid' === $key;
				$tabs   .= sprintf( '<button type="button" role="tab" class="nx-sim__tab" id="%1$s-tab-%2$s" aria-controls="%1$s-panel-%2$s" aria-selected="%3$s" tabindex="%4$s">%5$s</button>', $uid, $key, $sel ? 'true' : 'false', $sel ? '0' : '-1', esc_html( $label ) );
				$panels .= sprintf( '<div role="tabpanel" class="nx-sim__panel" id="%1$s-panel-%2$s" aria-labelledby="%1$s-tab-%2$s" tabindex="0"%3$s>%4$s</div>', $uid, $key, $sel ? '' : ' hidden', $open[ $key ][2] );
			} else {
				$tabs .= sprintf( '<button type="button" role="tab" class="nx-sim__tab nx-sim__tab--locked" id="%1$s-tab-%2$s" aria-selected="false" tabindex="-1" aria-haspopup="dialog" aria-controls="%1$s-lock" data-locked="1">%3$s%4$s<span class="screen-reader-text"> (na een kennismaking)</span></button>', $uid, $key, esc_html( $label ), $lock_svg );
			}
		}

		return '<div class="nx-sim nx-pisim" id="' . esc_attr( $uid ) . '" data-nx-sim>'
			. '<div class="nx-pisim__bar"><span class="nx-pisim__brand">The Predictive Index</span><span class="nx-pisim__badge">Dit is een fictief voorbeeld.</span></div>'
			. '<div class="nx-pisim__stripe" aria-hidden="true"></div>'
			. '<div class="nx-pisim__person"><p class="nx-pisim__crumb" aria-hidden="true"><span>Vacatures</span> › Projectcoördinator</p>'
			. '<div class="nx-pisim__who"><span class="nx-pisim__avatar" aria-hidden="true">LJ</span><div><p class="nx-pisim__name">Lotte Jansen</p>'
			. '<p class="nx-pisim__meta"><span><strong>Referentieprofiel:</strong> Specialist</span><span><strong>Functie:</strong> Projectcoördinator</span></p></div></div></div>'
			. '<div class="nx-sim__body nx-pisim__body"><div class="nx-sim__tabs nx-pisim__nav"><div class="nx-sim__tablist" role="tablist" aria-label="Onderdelen van het resultaat">' . $tabs . '</div>'
			. '<p class="nx-pisim__hint">' . $lock_svg . ' Te zien na een kennismaking</p></div>'
			. '<div class="nx-sim__content nx-pisim__content">' . $panels
			. '<div class="nx-sim__lock-layer" id="' . esc_attr( $uid ) . '-lock" role="dialog" aria-modal="false" aria-labelledby="' . esc_attr( $uid ) . '-lock-title" hidden>'
			. '<div class="nx-sim__lock-box"><button type="button" class="nx-sim__close" data-close>Sluiten<span aria-hidden="true"> ×</span></button>'
			. '<p class="nx-sim__lock-title" id="' . esc_attr( $uid ) . '-lock-title" tabindex="-1">Wil je ook deze resultaten bekijken? Plan een kennismaking met NexR.</p>'
			. '<a class="nx-btn nx-btn--primary" href="' . esc_url( $cta ) . '">Plan een kennismaking</a></div></div>'
			. '</div></div></div>';
	}

	/** Normaalverdeling (SVG) met de zone van het cognitief doel en een lijn waar de persoon staat. */
	private static function bell_curve( int $pct, int $zmin, int $zmax ): string {
		$w = 600; $h = 236; $base = 190; $top = 34;
		$ppf = static function ( float $p ): float {
			$p = min( 0.999, max( 0.001, $p ) );
			$t = sqrt( -2 * log( $p < 0.5 ? $p : 1 - $p ) );
			$z = $t - ( 2.515517 + 0.802853 * $t + 0.010328 * $t * $t ) / ( 1 + 1.432788 * $t + 0.189269 * $t * $t + 0.001308 * $t * $t * $t );
			return $p < 0.5 ? -$z : $z;
		};
		$x  = static fn( float $z ): float => $w / 2 + $z * ( $w / 6.4 );
		$y  = static fn( float $z ): float => $base - ( $base - $top ) * exp( -$z * $z / 2 );
		$pt = static fn( float $z ): string => round( $x( $z ), 1 ) . ',' . round( $y( $z ), 1 );
		$curve = [];
		for ( $z = -3.2; $z <= 3.2001; $z += 0.1 ) { $curve[] = $pt( $z ); }
		$z1 = $ppf( $zmin / 100 ); $z2 = $ppf( $zmax / 100 ); $zp = $ppf( $pct / 100 );
		$zone = [ round( $x( $z1 ), 1 ) . ',' . $base ];
		for ( $z = $z1; $z < $z2; $z += 0.05 ) { $zone[] = $pt( $z ); }
		$zone[] = $pt( $z2 );
		$zone[] = round( $x( $z2 ), 1 ) . ',' . $base;
		$lx  = round( $x( $zp ), 1 );
		$svg = '<svg class="nx-pisim__bell" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . esc_attr( sprintf( 'Normaalverdeling. Lotte scoort hoger dan %d procent van de mensen. Het cognitief doel van de functie ligt tussen %d en %d procent.', $pct, $zmin, $zmax ) ) . '" focusable="false">'
			. '<polygon class="nx-pisim__bell-zone" points="' . implode( ' ', $zone ) . '"/>'
			. '<polyline class="nx-pisim__bell-line" points="' . implode( ' ', $curve ) . '"/>'
			. '<line class="nx-pisim__axis" x1="0" y1="' . $base . '" x2="' . $w . '" y2="' . $base . '"/>'
			. '<line class="nx-pisim__bell-me" x1="' . $lx . '" y1="' . ( $top - 6 ) . '" x2="' . $lx . '" y2="' . $base . '"/>'
			. '<circle class="nx-pisim__dot" cx="' . $lx . '" cy="' . ( $top - 14 ) . '" r="11"/><text class="nx-pisim__letter" x="' . $lx . '" y="' . ( $top - 9.5 ) . '" text-anchor="middle">L</text>'
			. '<text class="nx-pisim__tick" x="4" y="' . ( $base + 26 ) . '">Lager</text>'
			. '<text class="nx-pisim__tick" x="' . ( $w / 2 ) . '" y="' . ( $base + 26 ) . '" text-anchor="middle">Gemiddeld</text>'
			. '<text class="nx-pisim__tick" x="' . ( $w - 4 ) . '" y="' . ( $base + 26 ) . '" text-anchor="end">Hoger</text>'
			. '</svg>';
		return '<p class="nx-pisim__legend" aria-hidden="true"><span class="nx-pisim__key-dot"></span> = Lotte <span class="nx-pisim__key-zone"></span> = Cognitief doel voor deze functie</p><div class="nx-pisim__scroll">' . $svg . '</div>';
	}
}
