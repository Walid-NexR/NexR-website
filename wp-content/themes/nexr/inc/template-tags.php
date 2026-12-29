<?php
defined( 'ABSPATH' ) || exit;

/** Woordmerk "nexr®" als inline SVG (kleur volgt currentColor; ® in roze). */
function nexr_logo_svg( string $class = '' ): string {
	return '<svg class="nx-logo ' . esc_attr( $class ) . '" viewBox="0 0 1568 434" role="img" aria-label="NexR" focusable="false" xmlns="http://www.w3.org/2000/svg"><g fill="currentColor">'
		. '<path d="M794.1,260.19C802.34,132.31,706.02,49.4,609.28,49.4c-101.9,0-184.8,82.9-184.8,184.8c0,101.9,82.9,184.8,184.8,184.8c51.02,0,98.51-20.34,133.74-57.26l-49.3-47.03c-22.24,23.32-52.23,36.16-84.44,36.16c-55.41,0-101.92-38.82-113.76-90.69L794.1,260.19z M500.47,192.06c16.94-43.57,59.32-74.54,108.81-74.54c49.12,0,91.8,30.83,108.81,74.54H500.47z"/>'
		. '<path d="M188.28,58.73H29v342.8h68.12V126.85h91.16c58.77,0,106.59,47.81,106.59,106.59v168.09H363V233.44C363,137.11,284.62,58.73,188.28,58.73z"/>'
		. '<polygon points="1151.51,55.36 1018.65,188.22 885.79,55.36 837.61,103.53 970.47,236.39 837.61,369.25 885.79,417.43 1018.65,284.57 1151.51,417.43 1199.68,369.25 1066.82,236.39 1199.68,103.53"/>'
		. '<path d="M1366.99,58.39h-81.87v345.61h68.12V126.51h13.74c30.23,0,63.24,12.56,88.31,33.61l43.8-52.18C1461.59,76.45,1413.44,58.39,1366.99,58.39z"/>'
		. '</g><g class="nx-logo__r" fill="currentColor">'
		. '<path d="M1522.59,13.24c-16.05,0-29.11,13.06-29.11,29.11c0,16.05,13.06,29.11,29.11,29.11c16.05,0,29.11-13.06,29.11-29.11C1551.7,26.3,1538.64,13.24,1522.59,13.24z M1522.59,66.3c-13.2,0-23.95-10.74-23.95-23.94s10.74-23.95,23.95-23.95s23.95,10.74,23.95,23.95S1535.79,66.3,1522.59,66.3z"/>'
		. '<path d="M1512.82,29.47h11.11c3.09,0,5.49,0.87,7.08,2.46c1.35,1.35,2.08,3.26,2.08,5.55v0.07c0,3.92-2.12,6.38-5.21,7.53l5.93,8.68h-6.25l-5.2-7.78h-4.2v7.78h-5.35V29.47z M1523.58,41.27c2.6,0,4.09-1.39,4.09-3.44v-0.07c0-2.29-1.6-3.47-4.2-3.47h-5.31v6.97H1523.58z"/>'
		. '</g></svg>';
}

/** Kleine set lijn-iconen (decoratief, aria-hidden). */
function nexr_icon( string $name ): string {
	$icons = [
		'arrow'     => '<path d="M5 12h14M13 6l6 6-6 6"/>',
		'mail'      => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
		'phone'     => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
		'pin'       => '<path d="M12 21s-7-6.1-7-11a7 7 0 0 1 14 0c0 4.9-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
		'download'  => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
		'check'     => '<path d="m5 12 4.5 4.5L19 7"/>',
		'menu'      => '<path d="M4 7h16M4 12h16M4 17h16"/>',
		'close'     => '<path d="M6 6l12 12M18 6 6 18"/>',
		'linkedin'  => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 10v7M8 7v.01M12 17v-4a2 2 0 0 1 4 0v4M12 10v7"/>',
		'facebook'  => '<path d="M14 8h3V4h-3a4 4 0 0 0-4 4v3H7v4h3v6h4v-6h3l1-4h-4V8z"/>',
		'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5v.01"/>',
		'clock'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'user'      => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/>',
	];
	if ( ! isset( $icons[ $name ] ) ) {
		return '';
	}
	return '<svg class="nx-icon nx-icon--' . esc_attr( $name ) . '" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[ $name ] . '</svg>';
}

function nexr_is_elementor_page( ?int $id = null ): bool {
	$id = $id ?: get_the_ID();
	return $id && did_action( 'elementor/loaded' ) && 'builder' === get_post_meta( $id, '_elementor_edit_mode', true );
}

function nexr_reading_time( ?int $post_id = null ): int {
	$content = get_post_field( 'post_content', $post_id ?: get_the_ID() );
	$words   = str_word_count( wp_strip_all_tags( (string) $content ) );
	return max( 1, (int) ceil( $words / 220 ) );
}

function nexr_post_meta(): void {
	$cats = get_the_category();
	echo '<ul class="nx-post-meta" role="list">';
	printf( '<li><span class="screen-reader-text">Geschreven door </span>%s</li>', esc_html( get_the_author() ) );
	printf( '<li>%s %d min lezen</li>', nexr_icon( 'clock' ), (int) nexr_reading_time() );
	if ( $cats ) {
		printf( '<li><a href="%s">%s</a></li>', esc_url( get_category_link( $cats[0] ) ), esc_html( $cats[0]->name ) );
	}
	echo '</ul>';
}

/** Verwante berichten: zelfde categorie, anders nieuwste. */
function nexr_related_posts( int $count = 3 ): void {
	$cats = wp_get_post_categories( get_the_ID() );
	$args = [
		'post_type'           => 'post',
		'posts_per_page'      => $count,
		'post__not_in'        => [ get_the_ID() ],
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
	];
	if ( $cats ) {
		$args['category__in'] = $cats;
	}
	$q = new WP_Query( $args );
	if ( $q->post_count < $count ) {
		unset( $args['category__in'] );
		$q = new WP_Query( $args );
	}
	if ( ! $q->have_posts() ) {
		return;
	}
	echo '<section class="nx-related" aria-labelledby="nx-related-title"><div class="nx-container">';
	echo '<h2 id="nx-related-title" class="nx-related__title">Lees ook</h2><ul class="nx-cards" role="list">';
	while ( $q->have_posts() ) {
		$q->the_post();
		get_template_part( 'template-parts/card', 'post' );
	}
	wp_reset_postdata();
	echo '</ul></div></section>';
}

function nexr_page_link( string $setting, string $fallback_path ): string {
	if ( function_exists( 'nexr_page_url' ) ) {
		return nexr_page_url( $setting, home_url( $fallback_path ) );
	}
	return home_url( $fallback_path );
}

/** URL van een pagina op slug, met fallback. */
function nexr_url( string $slug ): string {
	$page = get_page_by_path( $slug );
	return $page ? get_permalink( $page ) : home_url( '/' . $slug . '/' );
}

/** Adres achter 'Plan een kennismaking': de boekingspagina, of de contactpagina als die er niet is. */
function nexr_meet_url(): string {
	return class_exists( 'Nexr_Booking' ) ? Nexr_Booking::page_url() : nexr_url( 'contact' );
}

/** CTA-blok onder blogberichten: boekje + gesprek. */
function nexr_post_cta(): void {
	// Verbeterronde dec. 2026: de vervolgstap sluit aan op het onderwerp van het artikel.
	// Staat het artikel in de categorie The Predictive Index, dan is de vragenlijst de logische eerste stap.
	// (De categorie kies je in de editor; een losse vermelding van PI in de tekst telt bewust niet.)
	// In de editor kan per artikel een andere oproep worden gekozen (metabox 'Oproep onderaan het artikel').
	$choice = (string) get_post_meta( get_the_ID(), '_nexr_cta', true );
	if ( 'none' === $choice ) {
		return;
	}
	$pi = 'pi' === $choice || ( '' === $choice && has_category( 'the-predictive-index', get_the_ID() ) );
	$contact_only = 'contact' === $choice;
	?>
	<aside class="nx-post-cta" aria-labelledby="nx-post-cta-title">
		<p class="nx-eyebrow">Verder praten?</p>
		<?php if ( $pi ) : ?>
			<h2 id="nx-post-cta-title" class="nx-post-cta__title">Ervaar zelf hoe The Predictive Index werkt</h2>
			<p>Vul de PI-gedragsvragenlijst in. Daarna lichten we de uitkomst persoonlijk toe. Vrijblijvend: je zit nergens aan vast.</p>
			<p class="nx-btn-row">
				<a class="nx-btn nx-btn--primary" href="<?php echo esc_url( nexr_url( 'pi-vragenlijst' ) ); ?>">Probeer de vragenlijst</a>
				<a class="nx-btn nx-btn--ghost" href="<?php echo esc_url( nexr_url( 'the-predictive-index' ) ); ?>">Meer over The Predictive Index</a>
			</p>
		<?php elseif ( $contact_only ) : ?>
			<h2 id="nx-post-cta-title" class="nx-post-cta__title">Benieuwd wat dit voor jouw team of organisatie betekent?</h2>
			<p>Plan een vrijblijvend kennismakingsgesprek. We denken graag met je mee.</p>
			<p class="nx-btn-row"><a class="nx-btn nx-btn--primary" href="<?php echo esc_url( nexr_meet_url() ); ?>">Plan een kennismaking</a></p>
		<?php else : ?>
			<h2 id="nx-post-cta-title" class="nx-post-cta__title">Benieuwd wat dit voor jouw team of organisatie betekent?</h2>
			<p>Vraag gratis het NexR-boekje aan, of plan een vrijblijvend kennismakingsgesprek.</p>
			<p class="nx-btn-row">
				<a class="nx-btn nx-btn--primary" href="<?php echo esc_url( nexr_url( 'downloads' ) ); ?>">Vraag het boekje aan</a>
				<a class="nx-btn nx-btn--ghost" href="<?php echo esc_url( nexr_meet_url() ); ?>">Plan een kennismaking</a>
			</p>
		<?php endif; ?>
		<p class="nx-post-cta__more">Liever nieuwe artikelen in je mailbox? <a href="#nexr-form-newsletter-footer">Schrijf je in voor de nieuwsbrief</a>.</p>
	</aside>
	<?php
}

function nexr_social_links( string $class = '' ): void {
	$links = array_filter( [
		'linkedin'  => get_theme_mod( 'nexr_linkedin', 'https://www.linkedin.com/company/nexr%C2%AE/' ),
		'facebook'  => get_theme_mod( 'nexr_facebook', 'https://www.facebook.com/connectnexr/' ),
		'instagram' => get_theme_mod( 'nexr_instagram', 'https://www.instagram.com/nexr.bv/' ),
	] );
	if ( ! $links ) {
		return;
	}
	$names = [ 'linkedin' => 'LinkedIn', 'facebook' => 'Facebook', 'instagram' => 'Instagram' ];
	echo '<ul class="nx-social ' . esc_attr( $class ) . '" role="list">';
	foreach ( $links as $key => $url ) {
		printf(
			'<li><a href="%s" target="_blank" rel="noopener">%s<span class="screen-reader-text">NexR op %s (opent in een nieuw venster)</span></a></li>',
			esc_url( $url ),
			nexr_icon( $key ),
			esc_html( $names[ $key ] )
		);
	}
	echo '</ul>';
}

/** Terugvalmenu als er (nog) geen menu is toegewezen. */
function nexr_fallback_menu(): void {
	$items = [
		'wat-we-doen'          => 'Wat we doen',
		'the-predictive-index' => 'The Predictive Index',
		'wie-zijn-we'          => 'Wie zijn we',
		'kennisbank'           => 'Kennisbank',
	];
	echo '<ul id="nx-primary-menu" class="nx-menu">';
	foreach ( $items as $slug => $label ) {
		printf( '<li class="menu-item"><a href="%s">%s</a></li>', esc_url( nexr_url( $slug ) ), esc_html( $label ) );
	}
	echo '</ul>';
}
