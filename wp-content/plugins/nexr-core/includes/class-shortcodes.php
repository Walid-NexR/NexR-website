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
		$a    = shortcode_atts( [ 'limit' => 3, 'ids' => '' ], $atts, 'nexr_testimonials' );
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
			$out .= '<blockquote class="nx-quote__text">' . wp_kses_post( wpautop( $p->post_content ) ) . '</blockquote>';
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
		$a  = shortcode_atts( [ 'heading' => 'h3' ], $atts, 'nexr_optimum' );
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
		$out .= '</ul><ul class="nx-optimum__links" role="list" aria-label="Verbindingen tussen de elementen">';
		foreach ( $links as [ $word, $pair ] ) {
			$out .= sprintf( '<li><strong>%s</strong> <span>%s</span></li>', esc_html( $word ), esc_html( $pair ) );
		}
		return $out . '</ul></div>';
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
}
