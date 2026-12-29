<?php
defined( 'ABSPATH' ) || exit;

add_action( 'after_setup_theme', static function () {
	load_theme_textdomain( 'nexr', NEXR_THEME_DIR . '/languages' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'align-wide' );
	add_theme_support( 'html5', [ 'search-form', 'gallery', 'caption', 'style', 'script', 'navigation-widgets' ] );
	add_theme_support( 'custom-logo', [ 'height' => 80, 'width' => 290, 'flex-height' => true, 'flex-width' => true ] );
	add_theme_support( 'editor-styles' );
	add_editor_style( 'assets/css/editor.css' );
	add_theme_support( 'editor-color-palette', [
		[ 'name' => 'NexR roze', 'slug' => 'nexr-pink', 'color' => '#E00D7C' ],
		[ 'name' => 'Zwart', 'slug' => 'nexr-black', 'color' => '#000000' ],
		[ 'name' => 'Donkergrijs', 'slug' => 'nexr-grey-dark', 'color' => '#404040' ],
		[ 'name' => 'Lichtgrijs', 'slug' => 'nexr-grey-light', 'color' => '#F0F0F0' ],
		[ 'name' => 'Wit', 'slug' => 'nexr-white', 'color' => '#FFFFFF' ],
	] );

	register_nav_menus( [
		'primary' => 'Hoofdmenu',
		'footer'  => 'Footermenu',
		'legal'   => 'Juridisch (onderaan)',
	] );

	set_post_thumbnail_size( 1200, 675, true );
	add_image_size( 'nexr-card', 720, 480, true );
	add_image_size( 'nexr-hero', 1920, 1080, false );
} );

/*
 * Staande foto's niet in het midden bijsnijden maar hoger: bij liggende uitsneden
 * (kaarten, uitgelichte afbeelding) vallen gezichten anders weg.
 */
add_filter( 'image_resize_dimensions', static function ( $out, $orig_w, $orig_h, $dest_w, $dest_h, $crop ) {
	if ( true !== $crop || $orig_h <= $orig_w || ! $dest_w || ! $dest_h || $dest_w > $orig_w || $dest_h > $orig_h ) {
		return $out;
	}
	$ratio  = max( $dest_w / $orig_w, $dest_h / $orig_h );
	$crop_w = (int) round( $dest_w / $ratio );
	$crop_h = (int) round( $dest_h / $ratio );
	if ( $crop_h >= $orig_h ) {
		return $out;
	}
	$src_x = (int) floor( ( $orig_w - $crop_w ) / 2 );
	$src_y = (int) floor( ( $orig_h - $crop_h ) * 0.2 );
	return [ 0, 0, $src_x, $src_y, (int) $dest_w, (int) $dest_h, $crop_w, $crop_h ];
}, 10, 6 );

/*
 * Tabblad-icoon: de vier NexR-iconen (cirkel in magenta). Een site-icoon dat in
 * WordPress (Weergave › Customizer › Site-identiteit) is gekozen, gaat voor.
 */
$nexr_favicon = static function () {
	if ( has_site_icon() ) {
		return;
	}
	$base  = get_template_directory_uri() . '/assets/img/';
	$dir   = get_template_directory() . '/assets/img/';
	$links = [
		'favicon.svg'     => '<link rel="icon" href="%s" type="image/svg+xml">',
		'favicon-32.png'  => '<link rel="icon" href="%s" sizes="32x32" type="image/png">',
		'favicon-180.png' => '<link rel="apple-touch-icon" href="%s">',
	];
	foreach ( $links as $file => $tag ) {
		if ( file_exists( $dir . $file ) ) {
			printf( $tag . "\n", esc_url( $base . $file ) );
		}
	}
};
add_action( 'wp_head', $nexr_favicon, 5 );
add_action( 'admin_head', $nexr_favicon, 5 );
add_action( 'login_head', $nexr_favicon, 5 );

$GLOBALS['content_width'] = 760;

/* Stijlen en scripts ------------------------------------------------------- */

add_action( 'wp_enqueue_scripts', static function () {
	$css = NEXR_THEME_DIR . '/assets/css/main.css';
	$js  = NEXR_THEME_DIR . '/assets/js/main.js';
	wp_enqueue_style( 'nexr-main', NEXR_THEME_URI . '/assets/css/main.css', [], NEXR_THEME_VERSION . '.' . ( file_exists( $css ) ? filemtime( $css ) : 0 ) );
	wp_enqueue_script( 'nexr-main', NEXR_THEME_URI . '/assets/js/main.js', [], NEXR_THEME_VERSION . '.' . ( file_exists( $js ) ? filemtime( $js ) : 0 ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
	// Meetbare conversies (verbeterronde dec. 2026): op een bedankpagina geeft het thema het formuliertype door
	// aan main.js, dat alleen een event in window.dataLayer zet. Er wordt hier niets verstuurd: pas een
	// tagmanager met toestemmingsbeheer (zoals op nexr.nl) kan het event na opt-in doorsturen.
	if ( is_page() && function_exists( 'nexr_setting' ) ) {
		$thanks = [
			'page_thanks_contact'    => 'contact',
			'page_thanks_booklet'    => 'boekje',
			'page_thanks_partner'    => 'partner',
			'page_thanks_assessment' => 'pi_vragenlijst',
			'page_thanks_newsletter' => 'nieuwsbrief',
		];
		foreach ( $thanks as $key => $type ) {
			if ( (int) nexr_setting( $key, 0 ) === get_queried_object_id() ) {
				wp_add_inline_script( 'nexr-main', 'window.nexrConversion = ' . wp_json_encode( $type ) . ';', 'before' );
				break;
			}
		}
	}
	// Formulierstijlen altijd beschikbaar (footer bevat het nieuwsbriefformulier).
	if ( wp_style_is( 'nexr-forms', 'registered' ) ) {
		wp_enqueue_style( 'nexr-forms' );
	}
	// Geen blok-CSS nodig op pagina's die volledig met Elementor zijn gebouwd.
	if ( is_singular() && ! has_blocks() ) {
		wp_dequeue_style( 'wp-block-library' );
		wp_dequeue_style( 'global-styles' );
		wp_dequeue_style( 'classic-theme-styles' );
	}
}, 20 );

add_action( 'wp_head', static function () {
	echo "<script>document.documentElement.classList.add('nx-js');</script>\n";
	printf(
		'<link rel="preload" href="%s" as="font" type="font/ttf" crossorigin>' . "\n",
		esc_url( NEXR_THEME_URI . '/assets/fonts/PlusJakartaSans-Variable.ttf' )
	);
	echo '<meta name="theme-color" content="#000000">' . "\n";
}, 2 );

/* Opschonen ---------------------------------------------------------------- */

remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
remove_action( 'admin_print_styles', 'print_emoji_styles' );
remove_action( 'wp_head', 'wp_generator' );
remove_action( 'wp_head', 'wlwmanifest_link' );
remove_action( 'wp_head', 'rsd_link' );

/*
 * Reacties staan uit: de site heeft geen reactiefunctie nodig, en zo verzamelen we geen extra persoonsgegevens
 * en voorkomen we spam. Wil je ze later toch? Verwijder dan dit blok.
 */
add_filter( 'comments_open', '__return_false', 20 );
add_filter( 'pings_open', '__return_false', 20 );
add_filter( 'comments_array', '__return_empty_array', 10 );
add_action( 'admin_menu', static function () {
	remove_menu_page( 'edit-comments.php' );
} );
add_action( 'init', static function () {
	remove_post_type_support( 'post', 'comments' );
	remove_post_type_support( 'page', 'comments' );
	remove_post_type_support( 'post', 'trackbacks' );
} );
add_action( 'wp_before_admin_bar_render', static function () {
	global $wp_admin_bar;
	$wp_admin_bar->remove_menu( 'comments' );
} );

/* Kleine aanpassingen ------------------------------------------------------- */

// Downloads hoort bij de Kennisbank: markeer dat menu-item ook op de pagina Downloads.
add_filter( 'nav_menu_css_class', static function ( $classes, $item ) {
	$downloads = (int) get_option( 'nexr_booklets_page_id' );
	if ( $downloads && is_page( $downloads ) && 'page' === $item->object && (int) $item->object_id === (int) get_option( 'page_for_posts' ) ) {
		$classes[] = 'current-page-ancestor';
	}
	return $classes;
}, 10, 2 );

add_filter( 'excerpt_length', static fn() => 26 );
add_filter( 'excerpt_more', static fn() => '…' );

add_filter( 'body_class', static function ( array $classes ) {
	if ( is_singular() && function_exists( 'nexr_is_elementor_page' ) && nexr_is_elementor_page() ) {
		$classes[] = 'nx-is-elementor';
	}
	return $classes;
} );

// Auteursarchief alleen bij gepubliceerde berichten; gebruikersnamen niet tonen.
add_filter( 'author_link', static function ( $link, $author_id ) {
	return count_user_posts( $author_id, 'post', true ) ? $link : home_url( '/' );
}, 10, 2 );

// REST-gebruikerslijst niet publiek (voorkomt het uitlezen van gebruikersnamen).
add_filter( 'rest_endpoints', static function ( $endpoints ) {
	if ( ! is_user_logged_in() ) {
		unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
	}
	return $endpoints;
} );

/**
 * Auteursarchieven en ?author=1 verwijzen naar de Kennisbank: zo lekken inlognamen niet via de URL.
 */
add_action( 'template_redirect', static function () {
	if ( is_author() || ( isset( $_GET['author'] ) && ! is_admin() ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$target = get_option( 'page_for_posts' ) ? get_permalink( (int) get_option( 'page_for_posts' ) ) : home_url( '/' );
		wp_safe_redirect( $target, 301 );
		exit;
	}
}, 1 );
