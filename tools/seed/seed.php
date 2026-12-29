<?php
/**
 * NexR seed-script: bouwt de complete lokale site op (pagina's in Elementor, menu's, blog, boekjes, team, instellingen).
 *
 * Gebruik (zie tools/local/seed.ps1):
 *   wp eval-file tools/seed/seed.php
 * Omgevingsvariabelen:
 *   NEXR_SEED_CONTENT  map "seed-inhoud" (BUITEN Git): personen-en-citaten.json + artikelen/*.txt
 *   NEXR_SEED_IMG      map met geoptimaliseerde foto's (BUITEN Git)
 *   NEXR_SEED_SOURCES  map "NexR Partners - 1. Naamsbekendheid" (voor de boekje-pdf's)
 *
 * Het script is herhaalbaar: bestaande pagina's (op slug) worden bijgewerkt, niet gedupliceerd.
 * Er worden GEEN aanvragen of testpersonen aangemaakt.
 */

defined( 'ABSPATH' ) || exit;
if ( ! class_exists( 'Nexr_Forms' ) || ! did_action( 'elementor/loaded' ) ) {
	WP_CLI::error( 'Activeer eerst de plugin NexR Core en Elementor.' );
}

// wp eval-file draait binnen een functie: gebruik constanten in plaats van globale variabelen.
define( 'NXS_CONTENT_DIR', rtrim( (string) getenv( 'NEXR_SEED_CONTENT' ), '\\/' ) );
define( 'NXS_IMG_DIR', rtrim( (string) getenv( 'NEXR_SEED_IMG' ), '\\/' ) );
$content_dir = NXS_CONTENT_DIR;
$src_dir     = rtrim( (string) getenv( 'NEXR_SEED_SOURCES' ), '\\/' );

$private = [];
if ( $content_dir && is_readable( $content_dir . '/personen-en-citaten.json' ) ) {
	$raw     = file_get_contents( $content_dir . '/personen-en-citaten.json' );
	$private = json_decode( preg_replace( '/^\xEF\xBB\xBF/', '', $raw ), true ) ?: [];
} else {
	WP_CLI::warning( 'Geen personen-en-citaten.json gevonden: team, partners en klantervaringen worden overgeslagen.' );
}

$admins = get_users( [ 'role' => 'administrator', 'number' => 1 ] );
if ( $admins ) {
	wp_set_current_user( $admins[0]->ID );
	// Auteursnaam bij blogartikelen: geen inlognaam tonen.
	if ( $admins[0]->display_name === $admins[0]->user_login ) {
		wp_update_user( [ 'ID' => $admins[0]->ID, 'display_name' => 'Team NexR', 'nickname' => 'Team NexR' ] );
	}
}

/* -------------------------------------------------------------------------
 * Hulpfuncties
 * ---------------------------------------------------------------------- */

function nxs_id(): string {
	return substr( bin2hex( random_bytes( 4 ) ), 0, 7 );
}
function nxs_con( array $children, string $classes = '', array $extra = [] ): array {
	return [ 'id' => nxs_id(), 'elType' => 'container', 'isInner' => true, 'settings' => array_merge( [ 'content_width' => 'full', 'css_classes' => $classes ], $extra ), 'elements' => $children ];
}
function nxs_section( string $classes, array $children, array $extra = [] ): array {
	return [ 'id' => nxs_id(), 'elType' => 'container', 'isInner' => false, 'settings' => array_merge( [ 'content_width' => 'boxed', 'css_classes' => trim( 'nx-section ' . $classes ), 'html_tag' => 'section' ], $extra ), 'elements' => $children ];
}
function nxs_w( string $type, array $settings ): array {
	return [ 'id' => nxs_id(), 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => [] ];
}
function nxs_h( string $text, string $tag = 'h2', string $cls = '' ): array {
	return nxs_w( 'heading', [ 'title' => $text, 'header_size' => $tag, '_css_classes' => $cls ] );
}
function nxs_eyebrow( string $text ): array {
	return nxs_h( $text, 'p', 'nx-eyebrow-w' );
}
function nxs_text( string $html, string $cls = '' ): array {
	return nxs_w( 'text-editor', [ 'editor' => $html, '_css_classes' => $cls ] );
}
function nxs_lead( string $text ): array {
	return nxs_text( '<p>' . $text . '</p>', 'nx-lead-w' );
}
function nxs_btn( string $text, string $url, string $variant = 'primary' ): array {
	return nxs_w( 'button', [ 'text' => $text, 'link' => [ 'url' => $url, 'is_external' => '', 'nofollow' => '' ], '_css_classes' => 'nx-ebtn nx-ebtn--' . $variant ] );
}
function nxs_btns( array $buttons ): array {
	return nxs_con( $buttons, 'nx-btns' );
}
function nxs_img( int $id, string $cls = 'nx-img-rounded', string $size = 'large' ): array {
	if ( ! $id ) {
		return nxs_text( '' );
	}
	return nxs_w( 'image', [ 'image' => [ 'id' => $id, 'url' => wp_get_attachment_url( $id ) ], 'image_size' => $size, '_css_classes' => $cls ] );
}
function nxs_block( string $block, array $extra = [] ): array {
	return nxs_w( 'nexr_block', array_merge( [ 'block' => $block ], $extra ) );
}
function nxs_sc( string $code ): array {
	return nxs_w( 'shortcode', [ 'shortcode' => $code ] );
}
function nxs_html( string $html ): array {
	return nxs_w( 'html', [ 'html' => $html ] );
}
function nxs_card( array $children, string $extra = '' ): array {
	return nxs_con( $children, trim( 'nx-card-box nx-reveal ' . $extra ) );
}
function nxs_textlink( string $text, string $url ): array {
	return nxs_text( '<p><a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a></p>', 'nx-textlink-w' );
}
function nxs_icon_html( string $name ): array {
	return nxs_html( '<div class="nx-card-icon">' . nexr_optimum_icon( $name ) . '</div>' );
}
function nxs_ul( array $items, string $cls = 'nx-checklist' ): string {
	return '<ul class="' . esc_attr( $cls ) . '">' . implode( '', array_map( static fn( $i ) => '<li>' . $i . '</li>', $items ) ) . '</ul>';
}

/** Pagina aanmaken of bijwerken (op slug). */
function nxs_page( string $slug, string $title, array $args = [] ): int {
	$existing = get_page_by_path( $slug, OBJECT, 'page' );
	$data     = [
		'post_type'    => 'page',
		'post_name'    => $slug,
		'post_title'   => $title,
		'post_status'  => $args['status'] ?? 'publish',
		'post_excerpt' => $args['excerpt'] ?? '',
		'post_content' => $args['content'] ?? '',
		'post_parent'  => $args['parent'] ?? 0,
		'menu_order'   => $args['order'] ?? 0,
	];
	if ( $existing ) {
		$data['ID'] = $existing->ID;
		$id         = wp_update_post( $data, true );
	} else {
		$id = wp_insert_post( $data, true );
	}
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( $id->get_error_message() );
	}
	if ( isset( $args['seo_title'] ) ) {
		update_post_meta( $id, '_nexr_seo_title', $args['seo_title'] );
	}
	if ( isset( $args['seo_desc'] ) ) {
		update_post_meta( $id, '_nexr_seo_desc', $args['seo_desc'] );
	}
	return (int) $id;
}

/** Elementor-inhoud opslaan via de officiële document-API. */
function nxs_elementor( int $post_id, array $elements ): void {
	update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
	update_post_meta( $post_id, '_elementor_template_type', 'wp-page' );
	update_post_meta( $post_id, '_elementor_version', ELEMENTOR_VERSION );
	$doc = \Elementor\Plugin::$instance->documents->get( $post_id, false );
	if ( ! $doc ) {
		WP_CLI::error( 'Elementor-document niet gevonden voor ' . $post_id );
	}
	$doc->save( [
		'elements' => $elements,
		'settings' => [ 'template' => 'elementor_header_footer', 'hide_title' => 'yes' ],
	] );
	update_post_meta( $post_id, '_wp_page_template', 'elementor_header_footer' );
}

/** Afbeelding importeren in de mediabibliotheek (eenmalig, op bestandsnaam). */
function nxs_image( string $file, string $alt ): int {
	$img_dir = NXS_IMG_DIR;
	if ( ! $img_dir || ! is_readable( $img_dir . '/' . $file ) ) {
		return 0;
	}
	$existing = get_posts( [ 'post_type' => 'attachment', 'meta_key' => '_nexr_seed_file', 'meta_value' => $file, 'posts_per_page' => 1, 'fields' => 'ids' ] ); // phpcs:ignore
	if ( $existing ) {
		update_post_meta( $existing[0], '_wp_attachment_image_alt', $alt );
		return (int) $existing[0];
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( $file );
	copy( $img_dir . '/' . $file, $tmp );
	$id = media_handle_sideload( [ 'name' => $file, 'tmp_name' => $tmp ], 0, $alt );
	if ( is_wp_error( $id ) ) {
		WP_CLI::warning( 'Afbeelding ' . $file . ': ' . $id->get_error_message() );
		return 0;
	}
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	update_post_meta( $id, '_nexr_seed_file', $file );
	return (int) $id;
}

/**
 * Video importeren in de mediabibliotheek (eenmalig, op bestandsnaam).
 * Bron: seed-inhoud/video/ (buiten Git). Geeft [ id, url ] terug, of [ 0, '' ] als het bestand ontbreekt.
 */
function nxs_video( string $file, string $title ): array {
	$dir = NXS_CONTENT_DIR ? NXS_CONTENT_DIR . '/video' : '';
	$existing = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_nexr_seed_file', 'meta_value' => $file, 'posts_per_page' => 1, 'fields' => 'ids' ] ); // phpcs:ignore
	if ( $existing ) {
		return [ (int) $existing[0], (string) wp_get_attachment_url( $existing[0] ) ];
	}
	if ( ! $dir || ! is_readable( $dir . '/' . $file ) ) {
		WP_CLI::warning( 'Video niet gevonden: ' . $dir . '/' . $file );
		return [ 0, '' ];
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( $file );
	copy( $dir . '/' . $file, $tmp );
	$id = media_handle_sideload( [ 'name' => $file, 'tmp_name' => $tmp ], 0, $title );
	if ( is_wp_error( $id ) ) {
		WP_CLI::warning( 'Video ' . $file . ': ' . $id->get_error_message() );
		return [ 0, '' ];
	}
	update_post_meta( $id, '_nexr_seed_file', $file );
	return [ (int) $id, (string) wp_get_attachment_url( $id ) ];
}

/** Platte tekst (uit Word) naar nette HTML: korte regels zonder leesteken worden tussenkoppen. */
function nxs_txt_to_html( string $path ): array {
	$raw   = preg_replace( '/^\xEF\xBB\xBF/', '', (string) file_get_contents( $path ) );
	$lines = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $raw ) ), 'strlen' ) );
	$title = array_shift( $lines );
	$html  = '';
	foreach ( $lines as $l ) {
		$is_heading = mb_strlen( $l ) < 95 && ! preg_match( '/[.!?:;,]$/u', $l ) && ! preg_match( '/^\d+\.\s+\S.*[.!?]$/u', $l );
		$html      .= $is_heading ? '<h2>' . esc_html( $l ) . "</h2>\n" : '<p>' . esc_html( $l ) . "</p>\n";
	}
	return [ $title, $html ];
}

function nxs_term( string $name, string $slug, string $desc ): int {
	$t = get_term_by( 'slug', $slug, 'category' );
	if ( $t ) {
		wp_update_term( $t->term_id, 'category', [ 'name' => $name, 'description' => $desc ] );
		return (int) $t->term_id;
	}
	$r = wp_insert_term( $name, 'category', [ 'slug' => $slug, 'description' => $desc ] );
	return is_wp_error( $r ) ? 0 : (int) $r['term_id'];
}

/* -------------------------------------------------------------------------
 * 1. Algemene instellingen
 * ---------------------------------------------------------------------- */

update_option( 'blogname', 'NexR' );
update_option( 'blogdescription', 'Durf te connecten' );
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'default_comment_status', 'closed' );
update_option( 'default_ping_status', 'closed' );
update_option( 'posts_per_page', 9 );
update_option( 'blog_public', 0 ); // Lokaal: zoekmachines niet uitnodigen. Zet live aan bij Instellingen › Lezen.

// Elementor: geen eigen kleuren/lettertypen, geen Google Fonts, containers aan.
update_option( 'elementor_disable_color_schemes', 'yes' );
update_option( 'elementor_disable_typography_schemes', 'yes' );
update_option( 'elementor_google_font', '0' );
update_option( 'elementor_font_display', 'swap' );
update_option( 'elementor_cpt_support', [ 'page', 'post' ] );
update_option( 'elementor_load_fa4_shim', '' );
update_option( 'elementor_unfiltered_files_upload', '' );

$kit_id = (int) get_option( 'elementor_active_kit' );
if ( $kit_id ) {
	$kit = (array) get_post_meta( $kit_id, '_elementor_page_settings', true );
	$kit = array_merge( $kit, [
		'container_width'       => [ 'unit' => 'px', 'size' => 1200, 'sizes' => [] ],
		'container_padding'     => [ 'unit' => 'px', 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0', 'isLinked' => true ],
		'space_between_widgets' => [ 'column' => '16', 'row' => '16', 'isLinked' => true, 'unit' => 'px', 'size' => 16 ],
		'system_colors'         => [
			[ '_id' => 'primary', 'title' => 'Primair (zwart)', 'color' => '#000000' ],
			[ '_id' => 'secondary', 'title' => 'NexR roze', 'color' => '#E00D7C' ],
			[ '_id' => 'text', 'title' => 'Tekst', 'color' => '#111111' ],
			[ '_id' => 'accent', 'title' => 'Accent (roze)', 'color' => '#E00D7C' ],
		],
		'custom_colors'         => [
			[ '_id' => 'nxpinkd', 'title' => 'Roze (tekst op wit)', 'color' => '#B80A66' ],
			[ '_id' => 'nxgrey4', 'title' => 'Donkergrijs', 'color' => '#404040' ],
			[ '_id' => 'nxgreyl', 'title' => 'Lichtgrijs', 'color' => '#F0F0F0' ],
			[ '_id' => 'nxwhite', 'title' => 'Wit', 'color' => '#FFFFFF' ],
		],
		'system_typography'     => [],
		'viewport_md'           => 768,
		'viewport_lg'           => 1025,
	] );
	update_post_meta( $kit_id, '_elementor_page_settings', $kit );
}

/* -------------------------------------------------------------------------
 * 2. Afbeeldingen
 * ---------------------------------------------------------------------- */

$alt_private = $private['image_alt'] ?? [];
$img         = [
	'tafel'    => nxs_image( 'nexr-tafel-optimum.jpg', 'Tafel met een zwart kleed waarop de vier NexR-iconen staan: vierkant, pijl, hart en cirkel' ),
	'spreker'  => nxs_image( 'nexr-presentatie.jpg', $alt_private['nexr-presentatie.jpg'] ?? 'Spreker van NexR vertelt tijdens een bijeenkomst' ),
	'zaal'     => nxs_image( 'nexr-pi-event-zaal.jpg', 'Deelnemers aan een NexR-bijeenkomst over The Predictive Index aan een lange tafel' ),
	'sessie'   => nxs_image( 'nexr-sessie-2.jpg', 'Twee deelnemers in gesprek tijdens een NexR-bijeenkomst' ),
	'event'    => nxs_image( 'nexr-pi-event.jpg', 'Deelnemers luisteren aandachtig tijdens een NexR-bijeenkomst' ),
	'tas'      => nxs_image( 'nexr-detail-tas.jpg', 'Zwarte tas met het roze NexR-logo' ),
	'portret'  => nxs_image( 'team-portret-1.jpg', $alt_private['team-portret-1.jpg'] ?? 'Portret' ),
	'pi_elite' => nxs_image( 'pi-elite-associate-partner.png', 'Elite Associate Partner van The Predictive Index' ),
	'pi_used'  => nxs_image( 'pi-used-here.png', 'Logo: The Predictive Index used here' ),
	// Verbeterronde december 2026: eigen foto's in plaats van hergebruik en afgesneden hoofden.
	'gesprek'  => nxs_image( 'nexr-pi-event-gesprek.jpg', 'Twee deelnemers lachen samen aan tafel tijdens een NexR-bijeenkomst' ),
	'kennis'   => nxs_image( 'nexr-kennismaking-gesprek.jpg', 'Twee mensen in gesprek aan tafel, met een laptop en aantekeningen' ),
	'cover_nexr' => nxs_image( 'boekje-durf-te-connecten-cover.png', 'Voorkant van het boekje Durf te connecten' ),
	'boekje_p1'  => nxs_image( 'boekje-durf-te-connecten-pagina-1.png', 'Voorkant van het boekje Durf te connecten' ),
	'boekje_p4'  => nxs_image( 'boekje-durf-te-connecten-pagina-4.png', 'Binnenpagina van het boekje over structuur, strategie, mens en leiderschap en bedoeling' ),
	'boekje_p5'  => nxs_image( 'boekje-durf-te-connecten-pagina-5.png', 'Binnenpagina van het boekje met het verhaal van klant CODE14' ),
	'cover_pi'   => nxs_image( 'boekje-pi-in-het-kort-cover.png', 'Voorkant van het boekje The Predictive Index in het kort' ),
];
update_option( 'nexr_seed_images', $img );

/* -------------------------------------------------------------------------
 * 3. Pagina's (eerst aanmaken, zodat links kloppen)
 * ---------------------------------------------------------------------- */

$p = [];
$p['home']       = nxs_page( 'home', 'Home', [ 'seo_title' => 'NexR | Sterke connecties in teams en organisaties', 'seo_desc' => 'NexR helpt ambitieuze organisaties met organisatieontwikkeling, teamontwikkeling, leiderschap en The Predictive Index. Durf te connecten.' ] );
$p['wat']        = nxs_page( 'wat-we-doen', 'Wat we doen', [ 'order' => 1, 'seo_title' => 'Wat we doen: organisatie- en teamontwikkeling | NexR', 'seo_desc' => 'Adviseren, coachen en trainen: NexR brengt bedoeling, strategie, structuur en mens & leiderschap met elkaar in balans.' ] );
$p['pi']         = nxs_page( 'the-predictive-index', 'The Predictive Index', [ 'order' => 2, 'seo_title' => 'The Predictive Index: HR assessment voor werving en selectie | NexR', 'seo_desc' => 'Wat is The Predictive Index? Uitleg over de assessments voor werving en selectie, talentontwikkeling en teamontwikkeling. Klik door een voorbeeld of probeer de vragenlijst.' ] );
$p['wie']        = nxs_page( 'wie-zijn-we', 'Wie zijn we', [ 'order' => 3, 'seo_title' => 'Wie zijn we: team en partners | NexR', 'seo_desc' => 'Maak kennis met het team en de partners van NexR. Word je zelf partner? Lees hoe dat werkt.' ] );
$p['blog']       = nxs_page( 'kennisbank', 'Kennisbank', [ 'order' => 4, 'excerpt' => 'Artikelen en gratis boekjes over leiderschap, teams, organisatieontwikkeling en The Predictive Index.', 'seo_desc' => 'Artikelen en gratis boekjes van NexR over leiderschap, samenwerking, organisatiecultuur en The Predictive Index.' ] );
$p['downloads']  = nxs_page( 'downloads', 'Downloads', [ 'order' => 5, 'seo_title' => 'Gratis downloads: boekjes van NexR', 'seo_desc' => 'Vraag gratis het NexR-boekje of de korte uitleg over The Predictive Index aan. Je ontvangt een persoonlijke downloadlink per e-mail.' ] );
$p['contact']    = nxs_page( 'contact', 'Contact', [ 'order' => 6, 'seo_title' => 'Contact | NexR in Enschede', 'seo_desc' => 'Neem contact op met NexR voor een vrijblijvende kennismaking. Hulsmaatstraat 60, Enschede.' ] );
$p['meet']       = nxs_page( 'plan-een-kennismaking', 'Plan een kennismaking', [ 'order' => 6, 'seo_title' => 'Plan een kennismaking | NexR', 'seo_desc' => 'Plan een vrijblijvende kennismaking met NexR. In een gesprek verkennen we samen waar je team of organisatie staat.' ] );
$p['pivragen']   = nxs_page( 'pi-vragenlijst', 'Probeer de PI-vragenlijst', [ 'order' => 7, 'seo_title' => 'Probeer de PI-vragenlijst | NexR', 'seo_desc' => 'Vul je gegevens in en ga door naar de gedragsvragenlijst van The Predictive Index. NexR licht de uitkomst daarna toe.' ] );
$p['privacy']    = nxs_page( 'privacyverklaring', 'Privacyverklaring', [ 'order' => 20, 'seo_desc' => 'Hoe NexR omgaat met persoonsgegevens die via deze website worden verzameld: welke gegevens, waarom, hoe lang en wat je rechten zijn.' ] );
$p['portaal']    = nxs_page( 'klantenportaal', 'Klantenportaal', [ 'order' => 21, 'seo_title' => 'Klantenportaal | NexR', 'seo_desc' => 'Inloggen in het klantenportaal van NexR.' ] );
update_post_meta( $p['portaal'], '_nexr_noindex', '1' );
update_option( 'nexr_portal_page_id', $p['portaal'] );
$p['t_contact']  = nxs_page( 'bedankt', 'Bedankt voor je bericht', [ 'order' => 30 ] );
$p['t_booklet']  = nxs_page( 'bedankt-boekje', 'Je boekje is onderweg', [ 'order' => 31 ] );
$p['t_partner']  = nxs_page( 'bedankt-partner', 'Bedankt voor je aanmelding', [ 'order' => 32 ] );
$p['t_assess']   = nxs_page( 'bedankt-pi-vragenlijst', 'Start de PI-vragenlijst', [ 'order' => 33 ] );
$p['t_news']     = nxs_page( 'bedankt-nieuwsbrief', 'Check je mailbox', [ 'order' => 34 ] );
$p['t_newsconf'] = nxs_page( 'nieuwsbrief', 'Nieuwsbrief', [ 'order' => 35 ] );
// Verborgen concepten voor inhoud die nog ontbreekt.
$p['d_cases']    = nxs_page( 'klantverhalen', 'Klantverhalen (concept)', [ 'status' => 'draft', 'order' => 40, 'content' => "<!-- wp:paragraph -->\n<p><strong>Concept, niet gepubliceerd.</strong> Hier komen uitgewerkte klantverhalen (bijvoorbeeld uit het NexR-boekje), zodra de betrokken klanten akkoord hebben gegeven op tekst, naam en foto.</p>\n<!-- /wp:paragraph -->" ] );
$p['d_agenda']   = nxs_page( 'agenda', 'Agenda (concept)', [ 'status' => 'draft', 'order' => 41, 'content' => "<!-- wp:paragraph -->\n<p><strong>Concept, niet gepubliceerd.</strong> Op de huidige site staat 'Nieuws &amp; agenda'. Vul hier actuele bijeenkomsten in (datum, locatie, aanmelden) en publiceer de pagina pas als er een geplande activiteit is.</p>\n<!-- /wp:paragraph -->" ] );

$u = array_map( 'get_permalink', $p );

update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $p['home'] );
update_option( 'page_for_posts', $p['blog'] );
update_option( 'wp_page_for_privacy_policy', $p['privacy'] );
update_option( 'nexr_booklets_page_id', $p['downloads'] );

Nexr_Settings::update( [
	'page_privacy'              => $p['privacy'],
	'page_thanks_contact'       => $p['t_contact'],
	'page_thanks_booklet'       => $p['t_booklet'],
	'page_thanks_partner'       => $p['t_partner'],
	'page_thanks_assessment'    => $p['t_assess'],
	'page_thanks_newsletter'    => $p['t_news'],
	'page_newsletter_confirmed' => $p['t_newsconf'],
	'mail_mode'                 => 'log',
	'notify_emails'             => get_option( 'admin_email' ),
	'retention_booklet'         => 90,
] );

/* -------------------------------------------------------------------------
 * 4. Boekjes (pdf's naar de privémap)
 * ---------------------------------------------------------------------- */

function nxs_booklet( string $slug, string $title, string $excerpt, string $pdf, int $cover, int $order, string $content = '' ): int {
	$existing = get_page_by_path( $slug, OBJECT, 'nexr_booklet' );
	$data     = [ 'post_type' => 'nexr_booklet', 'post_name' => $slug, 'post_title' => $title, 'post_excerpt' => $excerpt, 'post_content' => $content, 'post_status' => 'publish', 'menu_order' => $order ];
	if ( $existing ) {
		$data['ID'] = $existing->ID;
	}
	$id = (int) wp_insert_post( $data );
	if ( $cover ) {
		set_post_thumbnail( $id, $cover );
	}
	if ( ! Nexr_Booklets::file_path( $id ) ) {
		if ( is_readable( $pdf ) ) {
			Nexr_Booklets::store_file( $id, $pdf, basename( $pdf ) );
		} else {
			WP_CLI::warning( 'Boekje-pdf niet gevonden: ' . $pdf );
		}
	}
	return $id;
}
// Teksten gebaseerd op de inhoud van de pdf's zelf (gelezen december 2026), zonder beloftes die er niet in staan.
$b_nexr = nxs_booklet(
	'durf-te-connecten',
	'Durf te connecten: het NexR-boekje',
	'Voor wie wil weten hoe NexR werkt voordat je een gesprek plant. In 16 korte pagina\'s: het NexR-model, wat we doen en hoe dat er bij klanten uitzag.',
	$src_dir . '/2. Content/Boekje NexR def.pdf',
	$img['cover_nexr'] ?: $img['tafel'],
	1,
	'<ul><li>Het NexR-model: bedoeling, strategie, structuur en mens &amp; leiderschap, en hoe ze samenhangen</li><li>Individuele coaching, teamcoaching en organisatieadvies op een rij</li><li>Twee praktijkverhalen en een korte introductie van The Predictive Index</li></ul>'
);
$b_pi   = nxs_booklet(
	'the-predictive-index-in-het-kort',
	'The Predictive Index in het kort',
	'Voor wie PI overweegt bij werving en selectie of ontwikkeling. Een kort overzicht van 12 pagina\'s om intern mee te delen.',
	$src_dir . '/2. Content/Short info PI.pdf',
	$img['cover_pi'] ?: $img['zaal'],
	2,
	'<ul><li>Wat het Gedrags-, Cognitief en Job Assessment elk meten</li><li>Waarvoor organisaties PI inzetten: werven, ontwikkelen, teams samenstellen</li><li>Ervaringen van drie organisaties die PI gebruiken</li></ul>'
);

/* -------------------------------------------------------------------------
 * 5. Team, partners en klantervaringen (uit het privébestand)
 * ---------------------------------------------------------------------- */

foreach ( [ 'team' => 'Team', 'partners' => 'Partners' ] as $slug => $name ) {
	if ( ! term_exists( $slug, 'nexr_group' ) ) {
		wp_insert_term( $name, 'nexr_group', [ 'slug' => $slug ] );
	}
}
foreach ( [ 'team', 'partners' ] as $group ) {
	foreach ( $private[ $group ] ?? [] as $person ) {
		$existing = get_posts( [ 'post_type' => 'nexr_person', 'title' => $person['name'], 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids' ] );
		$data     = [ 'post_type' => 'nexr_person', 'post_title' => $person['name'], 'post_content' => $person['bio'], 'post_status' => 'publish', 'menu_order' => (int) $person['order'] ];
		if ( $existing ) {
			$data['ID'] = $existing[0];
		}
		$id = (int) wp_insert_post( $data );
		wp_set_object_terms( $id, $group, 'nexr_group' );
		update_post_meta( $id, 'nexr_role', $person['role'] );
		update_post_meta( $id, 'nexr_tagline', $person['tagline'] );
		// Foto alleen zetten als er een echte, aangeleverde foto is. Geen foto = nette plaatshouder (monogram),
		// die je in WordPress vervangt door een uitgelichte afbeelding toe te voegen.
		if ( ! empty( $person['photo'] ) ) {
			$photo_id = 'team-portret-1.jpg' === $person['photo'] ? $img['portret'] : nxs_image( $person['photo'], 'Portret van ' . $person['name'] );
			if ( $photo_id ) {
				set_post_thumbnail( $id, $photo_id );
			}
		}
	}
}

$tids = [];
foreach ( $private['testimonials'] ?? [] as $t ) {
	$existing = get_posts( [ 'post_type' => 'nexr_testimonial', 'meta_key' => 'nexr_seed_key', 'meta_value' => $t['key'], 'posts_per_page' => 1, 'post_status' => 'any', 'fields' => 'ids' ] ); // phpcs:ignore
	$data     = [ 'post_type' => 'nexr_testimonial', 'post_title' => $t['organisation'], 'post_content' => $t['quote'], 'post_status' => 'publish', 'menu_order' => (int) $t['order'] ];
	if ( $existing ) {
		$data['ID'] = $existing[0];
	}
	$id = (int) wp_insert_post( $data );
	update_post_meta( $id, 'nexr_seed_key', $t['key'] );
	update_post_meta( $id, 'nexr_person_name', $t['person'] );
	update_post_meta( $id, 'nexr_person_role', $t['role'] );
	update_post_meta( $id, 'nexr_organisation', $t['organisation'] );
	update_post_meta( $id, 'nexr_source', $t['source'] );
	$tids[ $t['key'] ] = $id;
}
$tq = static function ( array $keys ) use ( $tids ): string {
	return implode( ',', array_filter( array_map( static fn( $k ) => $tids[ $k ] ?? 0, $keys ) ) );
};

/* -------------------------------------------------------------------------
 * 6. Blog: categorieën en artikelen
 * ---------------------------------------------------------------------- */

$cat = [
	'org'    => nxs_term( 'Organisatieontwikkeling', 'organisatieontwikkeling', 'Over bedoeling, strategie, structuur en cultuur: hoe organisaties vandaag goed presteren en morgen relevant blijven.' ),
	'lead'   => nxs_term( 'Leiderschap en samenwerking', 'leiderschap-en-samenwerking', 'Over leiderschap, besluitvorming en samenwerken in teams.' ),
	'team'   => nxs_term( 'Teamontwikkeling', 'teamontwikkeling', 'Over teams die met en van elkaar leren.' ),
	'pi'     => nxs_term( 'The Predictive Index', 'the-predictive-index', 'Over The Predictive Index en het gebruik van people data bij werving, selectie en ontwikkeling.' ),
];
// Standaardcategorie "Geen categorie" netjes hernoemen.
wp_update_term( (int) get_option( 'default_category' ), 'category', [ 'name' => 'Algemeen', 'slug' => 'algemeen' ] );
// WordPress-voorbeeldinhoud verwijderen (alleen als die nog bestaat).
foreach ( [ 'hello-world' => 'post', 'sample-page' => 'page', 'voorbeeld-pagina' => 'page', 'hallo-wereld' => 'post' ] as $slug => $type ) {
	$old = get_page_by_path( $slug, OBJECT, $type );
	if ( $old ) {
		wp_delete_post( $old->ID, true );
	}
}

function nxs_post( string $slug, string $file, array $cats, int $thumb, string $excerpt, string $status, string $date ): int {
	$path = NXS_CONTENT_DIR . '/artikelen/' . $file;
	if ( ! is_readable( $path ) ) {
		WP_CLI::warning( 'Artikel niet gevonden: ' . $path );
		return 0;
	}
	[ $title, $html ] = nxs_txt_to_html( $path );
	$existing = get_page_by_path( $slug, OBJECT, 'post' );
	$data     = [
		'post_type'    => 'post',
		'post_name'    => $slug,
		'post_title'   => $title,
		'post_content' => $html,
		'post_excerpt' => $excerpt,
		'post_status'  => $status,
		'post_date'    => $date,
		'post_author'  => get_current_user_id(),
	];
	if ( $existing ) {
		$data['ID'] = $existing->ID;
	}
	$id = (int) wp_insert_post( $data );
	wp_set_post_categories( $id, $cats );
	if ( $thumb ) {
		set_post_thumbnail( $id, $thumb );
	}
	return $id;
}
nxs_post( 'waarom-connecties-de-sleutel-zijn-tot-succesvolle-organisaties', 'connecties.txt', [ $cat['lead'], $cat['org'] ], $img['sessie'], 'Sterke connecties op betrekkings- én inhoudsniveau maken het verschil voor teams en organisaties. Waarom dat zo is, en waar je begint.', 'publish', '2025-09-15 09:00:00' );
nxs_post( 'organisatiecultuur-vier-typen', 'cultuur.txt', [ $cat['org'] ], $img['tafel'], 'De vier cultuurtypen van Cameron & Quinn, hoe je bepaalt welke cultuur bij jouw organisatie past en hoe je naar de gewenste cultuur toewerkt.', 'publish', '2025-06-02 09:00:00' );
// Inhoudelijk sterk, maar bevat claims zonder bronvermelding: eerst laten controleren.
nxs_post( 'van-competentiemanagement-naar-talentmanagement', 'talentmanagement.txt', [ $cat['pi'], $cat['team'] ], $img['event'], 'Wat is het verschil tussen competentie- en talentmanagement, en hoe zet je de stap? Met zes stappen en de rol van The Predictive Index.', 'draft', '2026-01-10 09:00:00' );

/*
 * Kennisbank-uitbreiding (december 2026): vier artikelen op basis van zoekintentie rond
 * werving en selectie, HR-assessment, The Predictive Index, teamontwikkeling en talentontwikkeling.
 * Bewust als CONCEPT: externe feiten staan met bron in het artikel, maar NexR keurt de tekst eerst goed.
 * Bron: seed-inhoud/artikelen/*.html (eerste regel = titel). Plaatshouders: {{pi}}, {{contact}}, {{post:slug}} enz.
 */
$nxs_html_posts = [
	[ 'assessment-werving-en-selectie', 'assessment-werving-en-selectie.html', [ $cat['pi'] ], $img['kennis'] ?: $img['sessie'], 'Wanneer zet je een assessment in bij werving en selectie, en waar let je op? Over functieprofielen, het juiste moment en zorgvuldig gebruik van de uitkomsten.' ],
	[ 'wat-is-the-predictive-index', 'wat-is-the-predictive-index.html', [ $cat['pi'] ], $img['zaal'], 'Wat meet The Predictive Index? Uitleg over het Gedrags-, Cognitief en Job Assessment en waarvoor organisaties PI inzetten.' ],
	[ 'teamontwikkeling-fasen', 'teamontwikkeling-fasen.html', [ $cat['team'] ], $img['gesprek'] ?: $img['sessie'], 'De fasen van Tuckman helpen je zien waar je team staat en wat het nu nodig heeft. Met per fase concrete aandachtspunten.' ],
	[ 'talentontwikkeling-drijfveren', 'talentontwikkeling-drijfveren.html', [ $cat['team'], $cat['lead'] ], $img['event'], 'Talentontwikkeling begint bij wat iemand drijft. Vier vragen voor een ontwikkelgesprek en hoe inzicht in gedrag het gesprek concreet maakt.' ],
	[ 'werkdruk-in-je-team', 'werkdruk-in-je-team.html', [ $cat['team'], $cat['lead'] ], $img['kennis'] ?: $img['sessie'], 'Structurele werkdruk los je niet op met harder werken. Lees waar de druk vandaan komt en hoe je die met je team in vijf stappen aanpakt.' ],
];
$nxs_html_ids = [];
foreach ( $nxs_html_posts as $hp ) {
	$path = NXS_CONTENT_DIR . '/artikelen/' . $hp[1];
	if ( ! is_readable( $path ) ) {
		WP_CLI::warning( 'Artikel niet gevonden: ' . $path );
		continue;
	}
	$raw      = preg_replace( '/^\xEF\xBB\xBF/', '', (string) file_get_contents( $path ) );
	[ $title, $body ] = array_map( 'trim', explode( "\n", $raw, 2 ) );
	$existing = get_page_by_path( $hp[0], OBJECT, 'post' );
	// Bestaat het artikel al en is het niet meer in concept, dan niet overschrijven (redactie gaat voor).
	if ( $existing && 'draft' !== $existing->post_status ) {
		$nxs_html_ids[ $hp[0] ] = [ $existing->ID, null ];
		continue;
	}
	$data = [ 'post_type' => 'post', 'post_name' => $hp[0], 'post_title' => $title, 'post_excerpt' => $hp[4], 'post_status' => 'draft', 'post_author' => get_current_user_id(), 'post_content' => '' ];
	if ( $existing ) {
		$data['ID'] = $existing->ID;
	}
	$id = (int) wp_insert_post( $data );
	wp_set_post_categories( $id, $hp[2] );
	if ( $hp[3] ) {
		set_post_thumbnail( $id, $hp[3] );
	}
	$nxs_html_ids[ $hp[0] ] = [ $id, $body ];
}
// Mooie links, ook naar concepten (die krijgen hun definitieve adres zodra ze gepubliceerd worden).
$nxs_pretty = static function ( int $id ): string {
	$post = get_post( $id );
	$post->post_status = 'publish';
	return get_permalink( $post );
};
foreach ( $nxs_html_ids as $slug => [ $id, $body ] ) {
	if ( null === $body ) {
		continue;
	}
	$body = preg_replace_callback(
		'/\{\{(post:)?([a-z0-9_-]+)\}\}/',
		static function ( $m ) use ( $u, $nxs_html_ids, $nxs_pretty ) {
			if ( $m[1] ) {
				return isset( $nxs_html_ids[ $m[2] ] ) ? esc_url( $nxs_pretty( $nxs_html_ids[ $m[2] ][0] ) ) : esc_url( $u['blog'] );
			}
			return esc_url( $u[ $m[2] ] ?? $u['home'] );
		},
		$body
	);
	wp_update_post( [ 'ID' => $id, 'post_content' => $body ] );
}

/* -------------------------------------------------------------------------
 * 7. Pagina-inhoud in Elementor
 * ---------------------------------------------------------------------- */

$icons_html = '<div class="nx-hero-icons" aria-hidden="true">' . nexr_optimum_icon( 'structuur' ) . nexr_optimum_icon( 'strategie' ) . nexr_optimum_icon( 'mens' ) . nexr_optimum_icon( 'bedoeling' ) . '</div>';

// HOME ----------------------------------------------------------------------
// Logo-carrousel in de kop met klantlogo's (dec. 2026). Alleen de officiële logobestanden uit de NexR-map
// "Klantenlogo's" / "7.logo klanten" of de eigen site van de klant (seed-inhoud/afbeeldingen/klant-*).
// carrousel-*.png zijn dezelfde logo's zonder witrand en op één maat, zodat ze even groot ogen.
// Aanvullen of weghalen: pas deze lijst aan en draai de seed opnieuw (of bewerk de HTML-widget in Elementor).
$client_logos = [
	[ 'carrousel-installect.png', 'Installect' ],
	[ 'carrousel-hubs.png', 'Hubs' ],
	[ 'carrousel-vp-capital.png', 'VP Capital' ],
	[ 'carrousel-acer.png', 'Acer' ],
	[ 'carrousel-carthago-ict.png', 'Carthago ICT' ],
	[ 'carrousel-alpina.png', 'Alpina Group' ],
	[ 'carrousel-de-monnik-dranken.png', 'De Monnik Dranken' ],
	[ 'carrousel-ambiq.png', 'Ambiq' ],
	[ 'carrousel-ami-kappers.png', 'Ami Kappers' ],
	[ 'carrousel-beweging-3-0.png', 'Beweging 3.0' ],
	[ 'carrousel-here.png', 'HERE Technologies' ],
	[ 'carrousel-big-bazar.png', 'Big Bazar' ],
	[ 'carrousel-blokker.png', 'Blokker' ],
	[ 'carrousel-bryder.png', 'Bryder' ],
	[ 'carrousel-sigmax.png', 'Sigmax', 'donker' ],
	[ 'carrousel-diezit.png', 'Diezit' ],
	[ 'carrousel-differit.png', 'Differit' ],
	[ 'carrousel-dole.png', 'Dole' ],
	[ 'carrousel-hoshizaki.png', 'Hoshizaki' ],
	[ 'carrousel-drukwerkdeal.png', 'Drukwerkdeal.nl' ],
	[ 'carrousel-dumocom.png', 'Dumocom' ],
	[ 'carrousel-engie.png', 'ENGIE' ],
	[ 'carrousel-promi.png', 'Promi', 'donker' ],
	[ 'carrousel-ggd-noord-en-oost-gelderland.png', 'GGD Noord- en Oost-Gelderland' ],
	[ 'carrousel-heerze-nieland.png', 'Heerze + Nieland' ],
	[ 'carrousel-hendriksen.png', 'Hendriksen Accountants en Adviseurs' ],
	[ 'carrousel-moekotte.png', 'Moekotte' ],
	[ 'carrousel-ikt.png', 'IKT' ],
	[ 'carrousel-ignite-group.png', 'Ignite Group' ],
	[ 'carrousel-infotopics.png', 'Infotopics' ],
	[ 'carrousel-negen.png', 'Negen', 'donker' ],
	[ 'carrousel-lanserstrio.png', 'Lansers Trio' ],
	[ 'carrousel-mad.png', 'MAD Media Art Design' ],
	[ 'carrousel-mirage-retail-group.png', 'Mirage Retail Group' ],
	[ 'carrousel-code14.png', 'CODE14' ],
	[ 'carrousel-nx-filtration.png', 'NX Filtration' ],
	[ 'carrousel-nijhuis-bouw.png', 'Nijhuis Bouw' ],
	[ 'carrousel-roc-nijmegen.png', 'ROC Nijmegen' ],
	[ 'carrousel-cosis.png', 'Cosis' ],
	[ 'carrousel-soweco.png', 'SOWECO' ],
	[ 'carrousel-stichting-carmelcollege.png', 'Stichting Carmelcollege' ],
	[ 'carrousel-swung.png', 'Swung' ],
	[ 'carrousel-zero-motorcycles.png', 'Zero Motorcycles', 'donker' ],
	[ 'carrousel-toelevering-online.png', 'Toelevering Online' ],
	[ 'carrousel-nlc.png', 'NLC' ],
	[ 'carrousel-djopzz.png', 'Djopzz' ],
	[ 'carrousel-tuinte.png', 'Tuinte' ],
	[ 'carrousel-engineero.png', 'Engineero' ],
	[ 'carrousel-ds-it.png', 'DS-IT' ],
	[ 'carrousel-felloo.png', 'Felloo' ],
	[ 'carrousel-veneta.png', 'Veneta' ],
	[ 'carrousel-forque.png', 'Forque' ],
	[ 'carrousel-geurtsen.png', 'Geurtsen' ],
	[ 'carrousel-leger-des-heils.png', 'Leger des Heils' ],
	[ 'carrousel-gemeente-staphorst.png', 'Gemeente Staphorst' ],
	[ 'carrousel-saxion.png', 'Saxion' ],
	[ 'carrousel-tmz.png', 'TMZ' ],
	[ 'carrousel-van-der-valk-international.png', 'Van der Valk International' ],
	[ 'carrousel-viacomcbs.png', 'ViacomCBS' ],
	[ 'carrousel-welstee.png', 'Welstee' ],
	[ 'carrousel-eijsink.png', 'Eijsink' ],
	[ 'carrousel-synsel-techniek.png', 'Synsel Techniek' ],
];
$logo_items = '';
$logo_count = 0;
foreach ( $client_logos as $l ) {
	[ $lfile, $lname ] = $l;
	$ldonker = isset( $l[2] ) ? ' nx-logos__item--donker' : ''; // Witte logo's op een donker vlak.
	$lid = nxs_image( $lfile, 'Logo van ' . $lname );
	if ( ! $lid ) {
		continue;
	}
	$src = wp_get_attachment_image_src( $lid, 'medium' );
	if ( ! $src ) {
		continue;
	}
	$logo_count++;
	// Vaste breedte/hoogte voorkomt dat de band verspringt terwijl logo's laden; niet lazy, omdat logo's
	// buiten beeld (rechts in de band) anders pas laden als ze al zichtbaar zijn en dan leeg binnenschuiven.
	$logo_items .= sprintf( '<li class="nx-logos__item%s"><img src="%s" width="%d" height="%d" alt="%s" decoding="async" fetchpriority="low"></li>', $ldonker, esc_url( $src[0] ), (int) $src[1], (int) $src[2], esc_attr( 'Logo van ' . $lname ) );
}
// De lijst staat er twee keer in voor een naadloze lus; de tweede kopie is voor schermlezers verborgen.
$logos_html = $logo_count ? '<div class="nx-logos-wrap"><p class="nx-logos__label" id="nx-logos-label">Deze organisaties gingen je voor</p><div class="nx-logos" role="region" aria-labelledby="nx-logos-label" tabindex="0" style="--nx-logos-duration:' . max( 30, $logo_count * 3 ) . 's"><div class="nx-logos__track"><ul class="nx-logos__list" role="list">' . $logo_items . '</ul><ul class="nx-logos__list" aria-hidden="true">' . str_replace( 'alt="', 'alt="" data-alt="', $logo_items ) . '</ul></div></div></div>' : '';

// Nieuwe secties uit de tweede feedbackronde (dec. 2026).
// <ronde2>
$sec_stappen = nxs_section( 'nx-stappen-sectie', [
	nxs_con( [ nxs_eyebrow( 'Stap voor stap' ), nxs_h( 'Zo helpen we je vooruit' ) ], 'nx-narrow' ),
	// Stappen komen uit bestaande teksten op 'Wat we doen': kennismakingsgesprek, Perspectief, Programma en Partnership.
	nxs_html( '<ol class="nx-stappen">'
		. '<li><h3>Kennismaken</h3><p>In een vrijblijvend gesprek verkennen we samen waar je organisatie staat.</p></li>'
		. '<li><h3>In kaart brengen</h3><p>We zeggen eerlijk wat we zien en geven je een concrete route vooruit.</p></li>'
		. '<li><h3>Aan de slag</h3><p>Je werkt aan wat nodig is met training, coaching en advies op maat.</p></li>'
		. '<li><h3>Aangehaakt blijven</h3><p>We blijven je volgen en geven gevraagd én ongevraagd feedback.</p></li>'
		. '</ol>' ),
] );

// Echte Google-reviews van NexR, letterlijk overgenomen op 29-12-2026 (inkorting is zichtbaar met […]).
// Bijwerken: controleer score, aantal en teksten op Google. Per review: id in de link, tekst, naam. Verzin hier niets.
$g_icon    = '<svg class="nx-g" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path fill="#4285F4" d="M45.1 24.5c0-1.6-.1-3.1-.4-4.5H24v8.5h11.8c-.5 2.8-2.1 5.1-4.4 6.7v5.5h7.1c4.2-3.8 6.6-9.5 6.6-16.2z"/><path fill="#34A853" d="M24 46c5.9 0 10.9-2 14.5-5.3l-7.1-5.5c-2 1.3-4.5 2.1-7.4 2.1-5.7 0-10.5-3.9-12.3-9.1H4.4v5.7C8 41.1 15.4 46 24 46z"/><path fill="#FBBC05" d="M11.7 28.2c-.4-1.3-.7-2.7-.7-4.2s.3-2.9.7-4.2v-5.7H4.4C2.9 17.1 2 20.4 2 24s.9 6.9 2.4 9.9l7.3-5.7z"/><path fill="#EA4335" d="M24 10.7c3.2 0 6.1 1.1 8.4 3.3l6.3-6.3C34.9 4.2 29.9 2 24 2 15.4 2 8 6.9 4.4 14.1l7.3 5.7c1.8-5.2 6.6-9.1 12.3-9.1z"/></svg>';
$g_stars   = '<span class="nx-stars" role="img" aria-label="5 van de 5 sterren">★★★★★</span>';
$g_new     = '<span class="screen-reader-text"> (opent in een nieuw venster)</span>';
$g_reviews = [
	[ 'ChdDSUhNMG9nS0VJQ0FnSURoanRqTnVRRRAB', 'Al geruim een jaar werkt Toelevering Online samen met NexR. Zowel op individuele basis (coaching) als een bedrijfsbreed programma in het kader van ontwikkeling van persoonlijk leiderschap. De samenwerking bevalt uitstekend. Het is snel schakelen met elkaar, NexR staat open én vraagt actief naar feedback om het elke keer weer een stapje beter te doen.', 'Daan Bol' ],
	[ 'ChZDSUhNMG9nS0VJQ0FnSURCbjltaGJBEAE', 'Nexr verzorgt voor DIFFERIT enerzijds de softskills trainingen voor onze Consultants en anderzijds is ons HR team getraind om als Practitioner aan de slag te gaan. Niets anders dan lovende woorden voor hoe Nexr deze trainingen verzorgd. Iedere medewerker van DIFFERIT ervaart de trainingen als zeer waardevol.', 'Rick Waanders' ],
	[ 'ChdDSUhNMG9nS0VJQ0FnSUNKMl9TMXFBRRAB', 'Samen met collega\'s heb ik deelgenomen aan het Persoonlijk Leiderschap Traject verzorgd door NexR. Ik wil het omschrijven als ontzettend leerzaam, confronterend en bovenal erg waardevol. Je leert omgaan met jezelf en omgaan met anderen. […]', 'Yvette Prinsen' ],
];
$g_cards = '';
foreach ( $g_reviews as [ $rid, $rtext, $rname ] ) {
	$rurl     = 'https://www.google.com/maps/reviews/data=!4m6!14m5!1m4!2m3!1s' . $rid . '!2m1!1s0x0:0xc9e18dfc2ae1e85d?hl=nl';
	$g_cards .= '<figure class="nx-quote nx-quote--google"><p class="nx-quote__source">' . $g_icon . '<span>Google-review</span>' . $g_stars . '</p>'
		. '<blockquote class="nx-quote__text"><p>“' . esc_html( $rtext ) . '”</p></blockquote>'
		. '<figcaption class="nx-quote__cite"><strong>' . esc_html( $rname ) . '</strong><a href="' . esc_url( $rurl ) . '" target="_blank" rel="noopener">Bekijk deze review op Google<span class="screen-reader-text"> van ' . esc_html( $rname ) . '</span>' . $g_new . '</a></figcaption></figure>';
}
$sec_reviews = nxs_section( 'nx-section--soft', [
	nxs_con( [ nxs_eyebrow( 'Klantervaringen' ), nxs_h( 'Wat klanten over ons zeggen' ) ], 'nx-narrow' ),
	nxs_html( '<div class="nx-greviews"><a class="nx-gscore" href="https://search.google.com/local/reviews?placeid=ChIJhxw4MMAVuEcRXejhKvyN4ck&amp;hl=nl" target="_blank" rel="noopener">' . $g_icon . '<strong>5,0</strong>' . $g_stars . '<span>25 reviews op Google' . $g_new . '</span></a><div class="nx-quotes">' . $g_cards . '</div></div>' ),
] );

$sec_team = nxs_section( '', [
	nxs_con( [ nxs_eyebrow( 'Het team' ), nxs_h( 'De mensen achter NexR' ) ], 'nx-narrow' ),
	nxs_sc( '[nexr_people group="team" roles="Henk:Groeistrateeg|Linda:Steun en toeverlaat|Walid:Succes & schaalbaarheid"]' ),
	nxs_textlink( 'Lees meer over wie we zijn', $u['wie'] ),
] );

$b_img = static function ( int $id, string $alt ): string {
	$src = $id ? wp_get_attachment_image_src( $id, 'medium_large' ) : false;
	return $src ? sprintf( '<img src="%s" width="%d" height="%d" alt="%s" loading="lazy" decoding="async">', esc_url( $src[0] ), (int) $src[1], (int) $src[2], esc_attr( $alt ) ) : '';
};
// Inhoud gecontroleerd aan de hand van het boekje zelf (16 pagina's).
$sec_boekje = nxs_section( 'nx-section--pink nx-split', [
	nxs_con( [
		nxs_eyebrow( 'Gratis boekje' ),
		nxs_h( 'Durf te connecten: het NexR-boekje' ),
		nxs_text( '<p>Wil je weten hoe we werken voordat je een gesprek plant? In 16 korte pagina’s zie je waar we naar kijken, wat we doen en hoe dat er bij klanten uitzag.</p>' ),
		nxs_html( '<div class="nx-boekje"><div class="nx-boekje__beeld">'
			. $b_img( $img['boekje_p5'], '' ) . $b_img( $img['boekje_p4'], '' ) . $b_img( $img['boekje_p1'], 'Voorkant van het boekje Durf te connecten, met twee binnenpagina’s erachter' )
			. '</div><div><p class="nx-boekje__kop">Dit lees je erin</p><ul>'
			. '<li>De vier elementen waarmee we naar je organisatie kijken</li>'
			. '<li>Coaching, teamcoaching en organisatieadvies op een rij</li>'
			. '<li>De verhalen van CODE14 en Toelevering Online</li>'
			. '<li>Een korte introductie van The Predictive Index®</li>'
			. '</ul></div></div>' ),
	], 'nx-col' ),
	nxs_con( [ nxs_sc( '[nexr_form type="booklet" booklet="' . $b_nexr . '" compact="1" id="home"]' ) ], 'nx-form-panel' ),
] );
// </ronde2>

nxs_elementor( $p['home'], [
	nxs_section( 'nx-section--dark nx-hero nx-split', [
		nxs_con( [
			nxs_eyebrow( 'Van inzicht naar impact' ),
			nxs_h( 'Wij ontwikkelen <em>leiders en teams</em>', 'h1' ),
			nxs_lead( 'NexR is jouw ontwikkelpartner om vandaag te presteren en morgen relevant te blijven. We brengen scherp in kaart waar je organisatie staat en helpen leidinggevenden en teams verder met training, coaching, advies en The Predictive Index®, dat inzicht geeft in gedrag en drijfveren.' ),
			nxs_btns( [ nxs_btn( 'Plan een kennismaking', $u['meet'] ), nxs_btn( 'Download het gratis boekje', $u['downloads'], 'dark' ) ] ),
			nxs_html( $icons_html ),
		], 'nx-col' ),
		nxs_con( [ nxs_img( $img['spreker'], 'nx-img-rounded nx-img-tall nx-img-accent nx-focus-top', 'large' ) ], 'nx-col' ),
	] ),

	// Logocarrousel in een eigen band, direct onder de kop.
	nxs_section( 'nx-section--dark nx-logoband', [ nxs_html( $logos_html ) ] ),

	// Waarom NexR: de hulpvragen van nexr.nl, iets zakelijker verwoord.
	nxs_section( 'nx-section--soft nx-split nx-why', [
		nxs_con( [
			nxs_eyebrow( 'Herken je dit?' ),
			nxs_h( 'Waarom zou je met NexR werken?' ),
			nxs_text( '<p>Wij zijn er voor ambitieuze organisaties die om hulp durven vragen. Herken je een van deze vragen? Dan helpen we je verder.</p>' ),
			nxs_btns( [ nxs_btn( 'Plan een kennismaking', $u['meet'] ) ] ),
		], 'nx-col' ),
		nxs_con( [
			nxs_html( '<ul class="nx-pains" role="list">'
				. '<li><a class="nx-textlink" href="' . esc_url( home_url( '/leiderschapsontwikkeling-bewust-leiderschap/' ) ) . '">“Hoe nemen nemen mijn mederwerkers meer eigenaarschap?”</a></li>'
				. '<li><a class="nx-textlink" href="' . esc_url( home_url( '/werkdruk-in-je-team/' ) ) . '">“Mijn team ervaart structureel een hoge werkdruk. Hoe pakken we dat aan?”</a></li>'
				. '<li><a class="nx-textlink" href="' . esc_url( home_url( '/organisatieontwikkeling-waar-begin-je/' ) ) . '">“We willen groeien, maar waar beginnen we?”</a></li>'
				. '<li><a class="nx-textlink" href="' . esc_url( home_url( '/talentontwikkeling-drijfveren/' ) ) . '">“Hoe behouden we ons beste talent?”</a></li>'
				. '<li><a class="nx-textlink" href="' . esc_url( home_url( '/waarom-connecties-de-sleutel-zijn-tot-succesvolle-organisaties/' ) ) . '">“Hoe zorgen we dat medewerkers open uitspreken wat er speelt?”</a></li>'
				. '</ul>' ),
		], 'nx-col' ),
	] ),

	// Aanbod direct onder de kop (verbeterronde dec. 2026): wat NexR biedt moet in scherm 1-2 staan, niet in scherm 4.
	nxs_section( 'nx-section--tight-top', [
		nxs_con( [
			nxs_eyebrow( 'Wat we doen' ),
			nxs_h( 'Waar we je mee helpen' ),
		], 'nx-narrow' ),
		nxs_con( [
			nxs_card( [ nxs_h( 'Training en coaching', 'h3' ), nxs_text( '<p>Maatwerk voor leidinggevenden, teams en organisaties, in drie vormen:</p>' . nxs_ul( [
				'<strong>Perspectief</strong>: advies op maat. We brengen je organisatie scherp in kaart, zeggen eerlijk wat we zien en geven je een concrete route vooruit.',
				'<strong>Programma</strong>: een maatwerkcombinatie van training, coaching en consultancy die één of meer elementen naar een hoger niveau brengt. Zo ontstaat een krachtiger, samenhangend geheel.',
				'<strong>Partnership</strong>: je benut ons als kritische en kundige partner. We blijven je op de voet volgen en geven gevraagd én ongevraagd feedback.',
			] ) ), nxs_textlink( 'Lees meer over training en coaching', $u['wat'] . '#aanbod' ) ] ),
			nxs_card( [ nxs_h( 'The Predictive Index®', 'h3' ), nxs_text( '<p>Inzicht &amp; training van gedrag. Niet gokken, maar echt weten wat jouw mensen drijft, zodat je de hele HR-cyclus data-gedreven inricht.</p>' . nxs_ul( [ 'Training in het gebruik van The Predictive Index', 'Hulp bij werving en selectie, talent- en teamontwikkeling', 'Begeleiding tot je er zelfstandig mee werkt' ] ) ), nxs_textlink( 'Ontdek The Predictive Index', $u['pi'] ) ] ),
		], 'nx-grid-2' ),
	] ),

	$sec_stappen,

	nxs_section( 'nx-section--soft', [
		nxs_con( [
			nxs_eyebrow( 'Hoe we werken' ),
			nxs_h( 'Vier elementen in samenhang' ),
			nxs_lead( 'Bij elke stap zoeken we samen naar de juiste combinatie van vier cruciale elementen voor een duurzaam succesvolle organisatie: bedoeling, strategie, structuur en de mens. Het gaat altijd om het geheel.' ),
		], 'nx-narrow' ),
		nxs_sc( '[nexr_optimum links="0"]' ),
		nxs_btns( [ nxs_btn( 'Bekijk wat we doen', $u['wat'], 'dark' ) ] ),
	] ),
	// 'Van inzicht naar blijvende beweging' (Perspectief/Programma/Partnership) is vervangen door de diensten hierboven.
	nxs_section( 'nx-split', [
		nxs_con( [
			nxs_eyebrow( 'The Predictive Index®' ),
			nxs_h( 'Betere beslissingen over mensen, op basis van data' ),
			nxs_text( '<p>The Predictive Index (PI) geeft inzicht in gedrag, drijfveren en cognitief vermogen binnen je team. Dat helpt bij werving en selectie, talentontwikkeling en teamontwikkeling. NexR is Elite Associate partner van Humanostics en levert The Predictive Index aan haar klanten.</p>' ),
			nxs_btns( [ nxs_btn( 'Ontdek The Predictive Index', $u['pi'] ), nxs_btn( 'Probeer gratis de PI-vragenlijst', $u['pivragen'], 'ghost' ) ] ),
		], 'nx-col nx-reveal' ),
		nxs_con( [ nxs_img( $img['zaal'], 'nx-img-rounded nx-img-wide nx-reveal', 'large' ) ], 'nx-col' ),
	] ),

	$sec_reviews,
	$sec_team,
	$sec_boekje,

	nxs_section( 'nx-section--soft', [
		nxs_con( [ nxs_eyebrow( 'Kennisbank' ), nxs_h( 'Lees verder over teams en organisaties' ) ], 'nx-narrow' ),
		nxs_block( 'posts', [ 'count' => 3 ] ),
		nxs_btns( [ nxs_btn( 'Naar de kennisbank', $u['blog'], 'ghost' ) ] ),
	] ),

	nxs_section( 'nx-section--dark nx-center', [
		nxs_con( [
			nxs_eyebrow( 'Durf te connecten' ),
			nxs_h( 'Zullen we kennismaken?' ),
			nxs_lead( 'Vertel ons waar je team of organisatie nu staat. We denken graag vrijblijvend met je mee.' ),
			nxs_btns( [ nxs_btn( 'Plan een kennismaking', $u['meet'] ), nxs_btn( 'Bel 085 130 79 56', 'tel:0851307956', 'light' ) ] ),
		], 'nx-narrow nx-center' ),
	] ),
] );

// WAT WE DOEN ---------------------------------------------------------------
$el_card = static function ( string $icon, string $title, string $question, string $help ) {
	return nxs_card( [ nxs_icon_html( $icon ), nxs_h( $title, 'h3' ), nxs_text( '<p>' . $question . '</p><p><strong>' . $help . '</strong></p>' ) ] );
};
nxs_elementor( $p['wat'], [
	nxs_section( 'nx-section--soft nx-page-head nx-split', [
		nxs_con( [
			nxs_eyebrow( 'Wat we doen' ),
			nxs_h( 'Adviseren, coachen en trainen', 'h1' ),
			nxs_lead( 'Samen, bedrijfskundig en net even anders. NexR ondersteunt je met raad en daad om vandaag te presteren en morgen relevant te blijven.' ),
			nxs_btns( [ nxs_btn( 'Plan een kennismaking', $u['meet'] ), nxs_btn( 'Download het boekje', $u['downloads'], 'ghost' ) ] ),
		], 'nx-col' ),
		nxs_con( [ nxs_img( $img['sessie'], 'nx-img-rounded nx-img-wide', 'large' ) ], 'nx-col' ),
	] ),

	nxs_section( '', [
		nxs_con( [
			nxs_eyebrow( 'Het NexR-model' ),
			nxs_h( 'Jouw organisatie onder de loep' ),
			nxs_lead( 'We bekijken je organisatie van alle kanten. Bij onderdelen die wankelen, kijken we wat er nodig is om ze te verstevigen en meer in balans te brengen met het geheel. Soms staat een onderdeel juist té stevig: wat vandaag je sterkste kant is, kan morgen je grootste obstakel zijn.' ),
		], 'nx-narrow' ),
		nxs_con( [
			$el_card( 'bedoeling', 'Bedoeling', 'Waarom wil je er zijn als organisatie? Wat is je meerwaarde voor de samenleving, en wat maakt dat medewerkers er elke dag helemaal voor gaan?', 'NexR helpt je de bedoeling van je organisatie op tafel te krijgen en zo te verwoorden dat het een krachtige bron is en blijft voor motivatie en inspiratie.' ),
			$el_card( 'strategie', 'Strategie', 'Hoe positioneer je je organisatie richting de buitenwereld? Hoe wil je je doelen bereiken, en welke aanpak en welk tijdpad kies je?', 'NexR helpt je om doelen, acties en resultaten logisch en stevig met elkaar te verbinden, met reële én aansprekende subdoelen.' ),
			$el_card( 'structuur', 'Structuur', 'Hoe orden je functies, taken en processen? Hoe hangen alle vitale onderdelen samen, en hoe zorgen ze voor een duurzaam leerklimaat?', 'NexR helpt je één samenhangend geheel te maken van taken en processen, afgestemd op de mens, de strategie en de bedoeling.' ),
			$el_card( 'mens', 'Mens & Leiderschap', 'Welk type leiderschap kenmerkt jouw organisatie? Hoe verlopen besluitvorming, communicatie en samenwerking, en hoe stimuleer je werkplezier en ontwikkeling?', 'NexR helpt je het potentieel van je medewerkers in kaart te brengen en te benutten, zodat medewerkers én organisatie blijven groeien.' ),
		], 'nx-grid-2' ),
	] ),

	nxs_section( 'nx-section--soft', [
		nxs_con( [
			nxs_eyebrow( 'Ons aanbod' ),
			nxs_h( 'Vier dingen waar we goed in zijn' ),
			nxs_lead( 'Elk traject is maatwerk. We sluiten aan op wat er al is: geen moeilijk gedoe, to-the-point en bruikbaar.' ),
		], 'nx-narrow' ),
		nxs_con( [
			nxs_card( [
				nxs_h( 'Perspectief', 'h3' ),
				nxs_text( '<p><strong>Advies: scherp zien waar je staat.</strong> We kijken van alle kanten naar je organisatie en zeggen eerlijk wat we zien: wat werkt, wat schuurt en wat morgen je obstakel kan worden. Je krijgt een concrete route: welke stap eerst komt, en waarom.</p>' . nxs_ul( [ 'Afhankelijk van de omvang: online vragenlijsten, observaties en (groeps)interviews', 'Terugkoppeling van huidige kwaliteiten en kansen', 'Een concreet plan met activiteiten en fasering' ] ) ),
				nxs_textlink( 'Vraag naar de mogelijkheden', $u['contact'] ),
			], 'nx-card-box--accent' ),
			nxs_card( [
				nxs_h( 'Programma', 'h3' ),
				nxs_text( '<p><strong>Training, coaching en advies op maat.</strong> Trainings-, coaching- en consultancy-activiteiten die één of meer elementen naar een hoger niveau brengen, altijd in samenhang met de andere drie.</p>' . nxs_ul( [ 'Trainingen: extern, in-company en op maat', 'Coaching: individueel en in teams', 'Advies: praktisch, realistisch en toepasbaar' ] ) ),
				nxs_textlink( 'Vraag naar de mogelijkheden', $u['contact'] ),
			] ),
			nxs_card( [
				nxs_h( 'Partnership', 'h3' ),
				nxs_text( '<p><strong>Je kritische en kundige partner.</strong> Een plan is pas waardevol als het gebeurt. We blijven je op de voet volgen, coachen je team en leidinggevenden en geven gevraagd én ongevraagd feedback. Zo blijf je inspelen op veranderingen en blijf je morgen relevant.</p>' . nxs_ul( [ 'Individuele coaching en teamcoaching', 'Teamdagen en intervisie', 'Structurele feedback op bedoeling, strategie, structuur en mens' ] ) ),
				nxs_textlink( 'Vraag naar de mogelijkheden', $u['contact'] ),
			] ),
			nxs_card( [
				nxs_h( 'The Predictive Index®', 'h3' ),
				nxs_text( '<p><strong>Inzicht &amp; training van gedrag.</strong> Niet gokken, maar echt weten. The Predictive Index is een wetenschappelijk onderbouwde, betrouwbare én gebruikersvriendelijke methode voor assessments van drijfveren en cognitief vermogen. Als Elite Associate partner van Humanostics leveren we The Predictive Index® én trainen we jouw mensen erin, zodat je de hele HR-cyclus data-gedreven inricht.</p>' . nxs_ul( [ 'Training in het gebruik van The Predictive Index', 'Hulp bij werving en selectie, talent- en teamontwikkeling', 'Begeleiding tot je er zelfstandig mee werkt' ] ) ),
				nxs_textlink( 'Meer over The Predictive Index', $u['pi'] ),
			] ),
		], 'nx-grid-2' ),
	], [ '_element_id' => 'aanbod' ] ),

	nxs_section( 'nx-split', [
		nxs_con( [
			nxs_eyebrow( 'Programma’s' ),
			nxs_h( 'Waar we je mee helpen' ),
			nxs_text( '<p>We geven advies, coachen en trainen (management)teams naar:</p>' . nxs_ul( [
				'<strong>Een passende organisatiestructuur</strong>: (her)structureren van taken, leren, besturen en HRM.',
				'<strong>Een kansrijke en gedragen strategie</strong>: doelen, acties en resultaten continu met elkaar verbinden.',
				'<strong>Bewust leiderschap, samenwerken en besluiten nemen</strong>: zelfinzicht, bewust gedrag en daadkrachtige besluitvorming.',
				'<strong>Een impactvolle bedoeling</strong>: de dieperliggende betekenis van je organisatie (her)formuleren.',
			] ) ),
		], 'nx-col nx-reveal' ),
		nxs_con( [
			nxs_card( [
				nxs_h( 'Coaching en training', 'h3' ),
				nxs_text( nxs_ul( [ 'Individuele coaching, zoals leiderschapscoaching en systemische coaching', 'Teamcoaching en teamdagen die samenwerking versterken', 'Trainingen in bewust leiderschap, coachend leidinggeven en besluitvorming', 'Training en begeleiding in het gebruik van The Predictive Index' ] ) ),
			] ),
		], 'nx-col' ),
		], [ '_element_id' => 'programmas' ] ),

	nxs_section( 'nx-section--dark nx-split', [
		nxs_con( [
			nxs_eyebrow( 'Diagnose en intake' ),
			nxs_h( 'Begin met een goed gesprek' ),
			nxs_lead( 'Weet je nog niet precies waar je moet beginnen? In een vrijblijvend kennismakingsgesprek verkennen we samen waar je organisatie staat en of een Perspectief de logische eerste stap is.' ),
			nxs_btns( [ nxs_btn( 'Plan een kennismaking', $u['meet'] ), nxs_btn( 'Lees eerst het boekje', $u['downloads'], 'light' ) ] ),
		], 'nx-col' ),
		nxs_con( [ nxs_img( $img['kennis'] ?: $img['spreker'], 'nx-img-rounded nx-img-wide nx-focus-top nx-reveal', 'large' ) ], 'nx-col' ),
	] ),

	nxs_section( 'nx-section--soft', [
		nxs_con( [ nxs_eyebrow( 'Klantervaringen' ), nxs_h( 'Wat klanten zeggen' ) ], 'nx-narrow' ),
		nxs_sc( '[nexr_testimonials ids="' . $tq( [ 'ldh', 'adg', 'ami', 'baseflow' ] ) . '"]' ),
	] ),

	nxs_section( '', [
		nxs_con( [ nxs_eyebrow( 'Verder lezen' ), nxs_h( 'Uit de kennisbank' ) ], 'nx-narrow' ),
		nxs_block( 'posts', [ 'count' => 3 ] ),
	] ),

	nxs_section( 'nx-section--dark nx-center', [
		nxs_con( [
			nxs_h( 'Zullen we kennismaken?' ),
			nxs_lead( 'Vertel ons waar je team of organisatie staat. We denken graag vrijblijvend met je mee.' ),
			nxs_btns( [ nxs_btn( 'Plan een kennismaking', $u['meet'] ) ] ),
		], 'nx-narrow nx-center' ),
	] ),
] );

// THE PREDICTIVE INDEX -------------------------------------------------------
// Vernieuwd dec. 2026: volledige merknaam (nooit de afkorting), cijfers, resultaten en een klikbare simulatie
// met fictieve gegevens in plaats van de uitlegvideo.
$tpi     = 'The Predictive Index®';
$feature = static function ( string $num, string $title, string $text ): string {
	return '<li class="nx-feature">' . ( $num ? '<span class="nx-feature__num" aria-hidden="true">' . esc_html( $num ) . '</span>' : '' ) . '<h3>' . esc_html( $title ) . '</h3><p>' . esc_html( $text ) . '</p></li>';
};
$faq = '[nexr_faq_item vraag="Wat is The Predictive Index?"]The Predictive Index® is een tool voor talentmanagement. De assessments geven inzicht in gedrag, drijfveren en cognitief vermogen. Je werkt online, in je eigen omgeving.[/nexr_faq_item]'
	. '[nexr_faq_item vraag="Welke assessments zijn er?"]Er zijn drie assessments: het Gedragsassessment (eigenschappen, kwaliteiten en valkuilen), het Cognitief Assessment (hoe snel en juist iemand informatie verwerkt) en het Job Assessment (welk gedrag en vermogen een functie vraagt).[/nexr_faq_item]'
	. '[nexr_faq_item vraag="Waarvoor kan ik The Predictive Index gebruiken?"]Organisaties gebruiken The Predictive Index® bij werving en selectie, coaching en talentontwikkeling, het samenstellen en ontwikkelen van teams en het afstemmen van teams op de strategie.[/nexr_faq_item]'
	. '[nexr_faq_item vraag="Wat is de rol van NexR?"]NexR is Elite Associate partner van Humanostics en levert The Predictive Index®. We trainen je mensen in het gebruik en helpen je de inzichten te vertalen naar gesprekken, teams en keuzes, in samenhang met het NexR Optimum.[/nexr_faq_item]'
	. '[nexr_faq_item vraag="Hoe probeer ik de vragenlijst?"]Vul je gegevens in op de pagina met de vragenlijst. Daarna ga je direct door naar de vragenlijst. NexR neemt na afloop contact met je op om de uitkomst toe te lichten.[/nexr_faq_item]'
	. '[nexr_faq_item vraag="Wat gebeurt er met mijn gegevens?"]De gegevens die je bij NexR invult, gebruiken we alleen om de uitkomst met je te bespreken. De vragenlijst zelf vul je in op de website van The Predictive Index. Meer lees je in onze privacyverklaring.[/nexr_faq_item]';

nxs_elementor( $p['pi'], [
	// 1. Kop: kort en rustig (zonder logo, op verzoek)
	nxs_section( 'nx-section--dark nx-page-head nx-split nx-pi-hero', [
		nxs_con( [
			nxs_eyebrow( $tpi ),
			nxs_h( 'Talentontwikkeling op basis van <em>data</em>', 'h1' ),
			nxs_text( '<p>The Predictive Index® geeft inzicht in het gedrag, de drijfveren en het cognitief vermogen van je mensen. Die inzichten gebruik je bij werving en selectie, coaching en het ontwikkelen van teams. Wij trainen je mensen in het gebruik en helpen je de uitkomsten te vertalen naar betere gesprekken en scherpere keuzes.</p>', 'nx-lead-w' ),
			nxs_btns( [ nxs_btn( 'Probeer de vragenlijst', $u['pivragen'] ), nxs_btn( 'Bekijk een voorbeeld', '#voorbeeld', 'light' ) ] ),
		], 'nx-col' ),
		nxs_con( [ nxs_img( $img['zaal'], 'nx-img-rounded nx-img-wide', 'large' ) ], 'nx-col' ),
	] ),

	// 2. Eén sectie: wat het is, de cijfers en wat het oplevert
	nxs_section( 'nx-section--soft nx-pi-intro', [
		nxs_html( '<div class="nx-pi-intro__grid"><div>'
			. '<p class="nx-eyebrow">Voor wie nieuw is</p>'
			. '<h2>Wat is The Predictive Index?</h2>'
			. '<p class="nx-pi-intro__lead">The Predictive Index® is een tool voor talentmanagement.</p>'
			. '<p class="nx-pi-intro__text">Met de assessments krijg je data. Die helpt je bij beslissingen over werving en selectie, talentontwikkeling, leiderschap en teams.</p>'
			. '<p class="nx-pi-intro__research">Internationaal wetenschappelijk onderzocht op:</p>'
			. '<ul class="nx-tags"><li>Betrouwbaarheid</li><li>Validiteit</li><li>Toegankelijkheid</li><li>Eerlijkheid</li></ul>'
			. '</div><div class="nx-pi-intro__stats"><p class="nx-pi-intro__stats-title" aria-hidden="true">The Predictive Index® in cijfers</p>'
			. do_shortcode( '[nexr_stats label="The Predictive Index in cijfers" items="10000|+|klanten;2500000|+|assessments"]' )
			. '</div></div>'
			. '<div class="nx-pi-intro__results"><h3>Wat The Predictive Index® je oplevert</h3><ul class="nx-features">'
			. $feature( '01', 'Minder verzuim en verloop', 'Krijg eerder zicht op wat mensen nodig hebben om goed te werken en zich te ontwikkelen.' )
			. $feature( '02', 'Werving en selectie', 'Vergelijk wat een functie vraagt met wat een kandidaat meebrengt.' )
			. $feature( '03', 'Talentontwikkeling', 'Begrijp talenten en maak gerichte ontwikkeling makkelijker.' )
			. $feature( '04', 'Teamontwikkeling', 'Zie hoe mensen samenwerken en waar een team elkaar kan versterken.' )
			. '</ul></div>' ),
	] ),

	// 5. Klikbare simulatie (fictief)
	nxs_section( '', [
		nxs_con( [
			nxs_eyebrow( 'Zo ziet een resultaat eruit' ),
			nxs_h( 'Klik zelf door een voorbeeld' ),
			nxs_text( '<p>Zo ziet een resultaat van The Predictive Index® eruit. Kies een onderdeel. Drie onderdelen zijn open. De andere laten we je graag zien in een kennismaking.</p>' ),
		], 'nx-narrow' ),
		nxs_sc( '[nexr_pi_sim cta="' . esc_url( $u['meet'] ) . '"]' ),
	], [ '_element_id' => 'voorbeeld' ] ),

	// Drie assessments
	nxs_section( 'nx-section--soft', [
		nxs_con( [
			nxs_eyebrow( 'HR assessment' ),
			nxs_h( 'Drie assessments, elk met een eigen doel' ),
		], 'nx-narrow' ),
		nxs_con( [
			nxs_card( [ nxs_h( 'Gedragsassessment', 'h3' ), nxs_text( '<p>Meet de eigenschappen van een medewerker. Dit geeft inzicht in kwaliteiten en valkuilen. Dat helpt bij zelfbewustzijn, goede communicatie en weerbaarheid.</p>' ) ] ),
			nxs_card( [ nxs_h( 'Cognitief Assessment', 'h3' ), nxs_text( '<p>Meet hoe snel en juist iemand informatie verwerkt. Dat is belangrijk bij het oplossen van problemen en het nemen van doordachte beslissingen.</p>' ) ] ),
			nxs_card( [ nxs_h( 'Job Assessment', 'h3' ), nxs_text( '<p>Laat zien welk gedrag en vermogen nodig zijn voor succes in een functie. Zo leg je kandidaat en functie naast elkaar.</p>' ) ] ),
		], 'nx-grid-3' ),
	] ),

	nxs_section( 'nx-split', [
		nxs_con( [
			nxs_eyebrow( 'NexR en The Predictive Index®' ),
			nxs_h( 'Meer dan een licentie' ),
			nxs_text( '<p>The Predictive Index® is één van de bewezen methoden die wij voor onze klanten inzetten. NexR is Elite Associate partner van Humanostics en levert The Predictive Index®. We trainen jouw mensen in het gebruik en helpen je de inzichten te vertalen naar betere gesprekken, sterkere teams en scherpere keuzes.</p><p>We combineren The Predictive Index® met het NexR-model. Zo kijken we niet alleen naar individuen, maar ook naar hoe mensen, structuur, strategie en bedoeling met elkaar samenhangen.</p>' ),
			nxs_img( $img['pi_elite'], 'nx-logo-img', 'medium' ),
		], 'nx-col nx-reveal' ),
		nxs_con( [
			nxs_h( 'Zo begin je', 'h3' ),
			nxs_con( [
				nxs_card( [ nxs_h( 'Vul de vragenlijst in', 'h3' ), nxs_text( '<p>Laat je gegevens achter en ga direct door naar de gedragsvragenlijst van The Predictive Index®.</p>' ) ] ),
				nxs_card( [ nxs_h( 'Bespreek de uitkomst', 'h3' ), nxs_text( '<p>We nemen contact met je op en lichten je profiel toe.</p>' ) ] ),
				nxs_card( [ nxs_h( 'Ontdek de mogelijkheden', 'h3' ), nxs_text( '<p>Samen kijken we wat The Predictive Index® voor jouw team of organisatie kan betekenen.</p>' ) ] ),
			], 'nx-steps nx-col' ),
			nxs_btns( [ nxs_btn( 'Probeer de vragenlijst', $u['pivragen'] ) ] ),
		], 'nx-col' ),
	] ),

	nxs_section( 'nx-section--soft', [
		nxs_con( [ nxs_eyebrow( 'Ervaringen' ), nxs_h( 'Zo gebruiken organisaties The Predictive Index®' ) ], 'nx-narrow' ),
		nxs_sc( '[nexr_testimonials merknaam="1" ids="' . $tq( [ 'pi-ldh', 'pi-ami', 'pi-nlc' ] ) . '"]' ),
	] ),

	nxs_section( '', [
		nxs_con( [
			nxs_eyebrow( 'Veelgestelde vragen' ),
			nxs_h( 'Vragen over The Predictive Index®' ),
			nxs_sc( $faq ),
			nxs_img( $img['pi_used'], 'nx-logo-img', 'medium' ),
			nxs_text( '<p>The Predictive Index® is a registered trademark of Predictive Index, LLC and is used here with permission.</p>', 'nx-tm-w' ),
		], 'nx-narrow' ),
	] ),

	nxs_section( 'nx-section--pink nx-split', [
		nxs_con( [
			nxs_eyebrow( 'Gratis download' ),
			nxs_h( 'The Predictive Index® in het kort' ),
			nxs_text( '<p>Alles over de assessments en de toepassingen op een rij, met ervaringen van gebruikers. Je ontvangt een persoonlijke downloadlink per e-mail.</p>' ),
		], 'nx-col' ),
		nxs_con( [ nxs_sc( '[nexr_form type="booklet" booklet="' . $b_pi . '" compact="1" id="pi"]' ) ], 'nx-form-panel' ),
	] ),

	nxs_section( 'nx-section--dark nx-center', [
		nxs_con( [
			nxs_h( 'Benieuwd wat The Predictive Index® voor jou kan doen?' ),
			nxs_lead( 'Plan een kennismaking. We laten je het volledige resultaat zien en denken vrijblijvend met je mee.' ),
			nxs_btns( [ nxs_btn( 'Plan een kennismaking', $u['meet'] ) ] ),
		], 'nx-narrow nx-center' ),
	] ),
] );

// WIE ZIJN WE -----------------------------------------------------------------
nxs_elementor( $p['wie'], [
	nxs_section( 'nx-section--soft nx-page-head nx-split', [
		nxs_con( [
			nxs_eyebrow( 'Wie zijn we' ),
			nxs_h( 'Hi, wij zijn NexR<em>®</em>', 'h1' ),
			nxs_lead( 'Wij geloven dat de wereld een beetje mooier wordt door sterke connecties. Adviseren, coachen en trainen doen we samen, bedrijfskundig en net even anders.' ),
			nxs_btns( [ nxs_btn( 'Maak kennis', $u['contact'] ), nxs_btn( 'Partner worden', '#partner-worden', 'ghost' ) ] ),
		], 'nx-col' ),
		nxs_con( [ nxs_img( $img['gesprek'] ?: $img['event'], 'nx-img-rounded nx-img-wide nx-focus-top', 'large' ) ], 'nx-col' ),
	] ),

	nxs_section( '', [
		nxs_con( [ nxs_eyebrow( 'Het team' ), nxs_h( 'De mensen achter NexR' ) ], 'nx-narrow' ),
		nxs_block( 'people', [ 'group' => 'team' ] ),
	] ),

	nxs_section( 'nx-section--soft', [
		nxs_con( [
			nxs_eyebrow( 'Partners' ),
			nxs_h( 'Onze partners' ),
			nxs_lead( 'Samen met onze partners vormen we de NexR-community: zelfstandige professionals die vanuit dezelfde bedoeling werken aan sterke teams en organisaties.' ),
		], 'nx-narrow' ),
		nxs_block( 'people', [ 'group' => 'partners' ] ),
	] ),

	// Verplaatst van de homepage (verbeterronde dec. 2026): missie en werkwijze horen bij 'Wie zijn we'.
	nxs_section( 'nx-split nx-split--reverse', [
		nxs_con( [ nxs_img( $img['tafel'], 'nx-img-rounded nx-img-tall nx-reveal', 'large' ) ], 'nx-col' ),
		nxs_con( [
			nxs_eyebrow( 'Waarom we bestaan' ),
			nxs_h( 'Een mooiere wereld door <em>sterke connecties</em>' ),
			nxs_text( '<p>Sterke connecties zorgen ervoor dat jouw team en organisatie vandaag goed presteert én morgen relevant blijft. Dat betekent dat je de dingen van vandaag goed doet en morgen de goede dingen doet. Zo blijf je als team en organisatie succesvol, vandaag én morgen.</p><p>We werken altijd vanuit “wat er is”. Optimaal bestaat niet: er komt altijd iets nieuws waar je je op aanpast. Daarom helpen we je vandaag goed te presteren en morgen relevant te blijven.</p>' ),
			nxs_text( '<p>“Mensen, teams en organisaties in staat stellen om continu te presteren en te groeien.”</p>', 'nx-quote-big' ),
			nxs_textlink( 'Lees hoe we werken', $u['wat'] ),
		], 'nx-col nx-reveal' ),
	] ),

	nxs_section( 'nx-section--pink nx-split', [
		nxs_con( [
			nxs_eyebrow( 'Zo werken wij' ),
			nxs_h( 'Samen, bedrijfskundig en <em>net even anders</em>' ),
			nxs_lead( 'Werken met NexR® doe je voor positieve impact op team- en organisatieontwikkeling.' ),
			nxs_btns( [ nxs_btn( 'Plan een kennismaking', $u['meet'], 'dark' ) ] ),
		], 'nx-col' ),
		nxs_con( [
			nxs_text( nxs_ul( [
				'We werken altijd vanuit “wat er al is” naar wat vandaag werkt en morgen nodig is.',
				'We geloven in connectie en blijven daarom aangehaakt bij jouw organisatie.',
				'We zijn rebels en doen het vaak net even anders dan anders.',
				'We geven veel om kwaliteit: wat we doen is doordacht en inhoudelijk onderbouwd.',
				'We doen alleen maatwerk: iedere organisatie, elk team en iedere medewerker verdient een eigen aanpak.',
			] ) ),
		], 'nx-col nx-reveal' ),
	] ),

	nxs_section( 'nx-section--dark nx-split nx-anchor-offset', [
		nxs_con( [
			nxs_eyebrow( 'NexR groeit!' ),
			nxs_h( 'Partner worden?' ),
			nxs_lead( 'Geloof jij in NexR®, ben je kundig en wil jij met NexR® werken aan sterke teams en organisaties? Wij connecten graag met potentiële NexR®-partners.' ),
			nxs_h( 'Wat gebeurt er na je aanmelding?', 'h3' ),
			nxs_text( '<ol class="nx-checklist-ol"><li>We lezen je aanmelding met aandacht.</li><li>Lijkt er een match, dan nemen we contact met je op voor een kennismakingsgesprek.</li><li>In dat gesprek verkennen we samen of en hoe we kunnen samenwerken.</li></ol><p>Je ontvangt direct een bevestiging per e-mail.</p>' ),
		], 'nx-col' ),
		nxs_con( [ nxs_h( 'Meld je aan als partner', 'h3' ), nxs_sc( '[nexr_form type="partner"]' ) ], 'nx-form-panel' ),
	], [ '_element_id' => 'partner-worden' ] ),
] );

// DOWNLOADS -------------------------------------------------------------------
nxs_elementor( $p['downloads'], [
	nxs_section( 'nx-section--soft nx-page-head', [
		nxs_con( [
			nxs_eyebrow( 'Kennisbank' ),
			nxs_h( 'Gratis downloads', 'h1' ),
			nxs_lead( 'Lees verder in je eigen tempo. Vraag een boekje aan en je ontvangt per e-mail een persoonlijke downloadlink. We vragen alleen je e-mailadres; je voornaam is optioneel.' ),
		], 'nx-narrow' ),
		nxs_sc( '[nexr_kennisbank_tabs]' ),
	] ),
	nxs_section( 'nx-section--tight', [ nxs_block( 'booklets' ) ] ),
	nxs_section( 'nx-section--soft nx-split', [
		nxs_con( [
			nxs_eyebrow( 'Aanvragen' ),
			nxs_h( 'Ontvang je boekje' ),
			nxs_text( nxs_ul( [ 'Je ontvangt een persoonlijke link die enkele dagen geldig is.', 'De nieuwsbrief is een aparte keuze en staat standaard uit.', 'Je aanvraag bewaren we tijdelijk en daarna wordt hij automatisch verwijderd.' ] ) ),
		], 'nx-col' ),
		nxs_con( [ nxs_sc( '[nexr_form type="booklet"]' ) ], 'nx-form-panel' ),
	] ),
] );

// CONTACT -----------------------------------------------------------------------
nxs_elementor( $p['contact'], [
	nxs_section( 'nx-section--soft nx-page-head', [
		nxs_con( [
			nxs_eyebrow( 'Contact' ),
			nxs_h( 'Zullen we kennismaken?', 'h1' ),
			nxs_lead( 'Vertel ons kort waar je team of organisatie staat of waar je vraag over gaat. We nemen contact met je op, op de manier die jij kiest.' ),
		], 'nx-narrow' ),
	] ),
	nxs_section( 'nx-split nx-section--tight', [
		nxs_con( [ nxs_sc( '[nexr_form type="contact"]' ) ], 'nx-form-panel' ),
		nxs_con( [
			nxs_h( 'Liever direct contact?', 'h2' ),
			nxs_text( '<p><strong>NexR</strong><br>Hulsmaatstraat 60<br>7523 WG Enschede</p><p>E-mail: <a href="mailto:info@nexr.nl">info@nexr.nl</a><br>Telefoon: <a href="tel:0851307956">085 130 79 56</a></p>' ),
			nxs_h( 'Ook interessant', 'h3' ),
			nxs_text( nxs_ul( [ '<a href="' . esc_url( $u['pivragen'] ) . '">Probeer de PI-vragenlijst</a>', '<a href="' . esc_url( $u['downloads'] ) . '">Download het gratis boekje</a>', '<a href="' . esc_url( $u['wie'] ) . '#partner-worden">Word partner van NexR</a>' ] ) ),
		], 'nx-col' ),
	] ),
] );

// PLAN EEN KENNISMAKING ----------------------------------------------------------
// <kennismaking>
nxs_elementor( $p['meet'], [
	nxs_section( 'nx-section--soft nx-page-head', [
		nxs_con( [
			nxs_eyebrow( 'Kennismaken' ),
			nxs_h( 'Plan een kennismaking', 'h1' ),
			nxs_lead( 'In een vrijblijvend gesprek verkennen we samen waar je team of organisatie staat.' ),
		], 'nx-narrow' ),
	] ),
	nxs_section( 'nx-section--tight', [
		nxs_sc( '[nexr_booking]' ),
		nxs_con( [
			nxs_h( 'Liever direct contact?', 'h2' ),
			nxs_text( '<p>Bel <a href="tel:0851307956">085 130 79 56</a> of mail naar <a href="mailto:info@nexr.nl">info@nexr.nl</a>.</p>' ),
		], 'nx-narrow' ),
	] ),
] );
// </kennismaking>

// PI-VRAGENLIJST ----------------------------------------------------------------
nxs_elementor( $p['pivragen'], [
	nxs_section( 'nx-section--soft nx-page-head nx-split', [
		nxs_con( [
			nxs_eyebrow( 'The Predictive Index®' ),
			nxs_h( 'Probeer de PI-vragenlijst', 'h1' ),
			nxs_lead( 'Ervaar zelf hoe The Predictive Index werkt. Vul je gegevens in en je gaat direct door naar de gedragsvragenlijst. Daarna nemen we contact met je op om de uitkomst toe te lichten.' ),
			nxs_text( nxs_ul( [ 'Je vult de vragenlijst online in.', 'De uitkomst bespreken we persoonlijk met je.', 'Vrijblijvend: je zit nergens aan vast.' ] ) ),
		], 'nx-col' ),
		nxs_con( [ nxs_sc( '[nexr_form type="assessment"]' ) ], 'nx-form-panel' ),
	] ),
] );

// PRIVACYVERKLARING (bewerkbaar in de blok-editor) ------------------------------
$privacy = <<<HTML
<!-- wp:paragraph -->
<p>In deze privacyverklaring lees je hoe NexR® omgaat met persoonsgegevens die we via deze website verzamelen. NexR is verantwoordelijk voor deze verwerking.</p>
<!-- /wp:paragraph -->
<!-- wp:heading -->
<h2>Welke gegevens verzamelen we en waarom?</h2>
<!-- /wp:heading -->
<!-- wp:list -->
<ul><li><strong>Contactformulier</strong>: je naam, e-mailadres en bericht, en als je dat invult ook je telefoonnummer en organisatie. We gebruiken dit om je vraag te beantwoorden.</li><li><strong>Kennismaking plannen</strong>: je naam en e-mailadres, en als je dat invult ook je organisatie, telefoonnummer en bericht. We gebruiken dit om de afspraak te maken. De afspraak komt in onze agenda in Microsoft 365, en via Microsoft ontvang je de uitnodiging.</li><li><strong>Boekje aanvragen</strong>: je e-mailadres en eventueel je voornaam. We gebruiken dit om je een persoonlijke downloadlink te sturen.</li><li><strong>Partner worden</strong>: je naam, contactgegevens en wat je over je vakgebied en motivatie vertelt. We gebruiken dit om je aanmelding te beoordelen en contact met je op te nemen.</li><li><strong>PI-vragenlijst</strong>: je naam, e-mailadres en eventueel telefoonnummer, met jouw toestemming om contact op te nemen over de uitkomst. De vragenlijst zelf vul je in op de website van The Predictive Index.</li><li><strong>Nieuwsbrief</strong>: je e-mailadres en eventueel je voornaam, alleen met jouw uitdrukkelijke toestemming en na bevestiging via e-mail. Uitschrijven kan altijd.</li></ul>
<!-- /wp:list -->
<!-- wp:paragraph -->
<p>We vragen alleen gegevens die nodig zijn voor het doel. Aanmelden voor de nieuwsbrief is altijd een aparte, vrijwillige keuze.</p>
<!-- /wp:paragraph -->
<!-- wp:heading -->
<h2>Hoe lang bewaren we je gegevens?</h2>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p>Aanvragen worden automatisch verwijderd na een vaste bewaartermijn: aanvragen voor een boekje na 90 dagen, contactberichten, geplande kennismakingen, partneraanmeldingen en aanmeldingen voor de PI-vragenlijst na 365 dagen. Nieuwsbriefgegevens bewaren we zolang je bent ingeschreven; onbevestigde of beëindigde inschrijvingen verwijderen we na 30 dagen. De afspraak zelf kan langer in onze agenda staan.</p>
<!-- /wp:paragraph -->
<!-- wp:heading -->
<h2>Beveiliging</h2>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p>We nemen passende technische en organisatorische maatregelen om je gegevens te beschermen. Downloadlinks zijn persoonlijk en tijdelijk geldig. Je IP-adres slaan we niet op bij formulieren.</p>
<!-- /wp:paragraph -->
<!-- wp:heading -->
<h2>Delen met anderen</h2>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p>We verkopen je gegevens nooit. We delen ze alleen met partijen die ons helpen de website en onze dienstverlening te laten werken, en alleen voor zover dat nodig is, of als de wet ons daartoe verplicht.</p>
<!-- /wp:paragraph -->
<!-- wp:heading -->
<h2>Cookies</h2>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p>Deze website gebruikt alleen cookies die nodig zijn om de website te laten werken. Als we in de toekomst analyse- of marketingcookies gebruiken, vragen we daar eerst toestemming voor.</p>
<!-- /wp:paragraph -->
<!-- wp:heading -->
<h2>Je rechten</h2>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p>Je kunt ons vragen om je gegevens in te zien, te corrigeren of te verwijderen, en je kunt gegeven toestemming altijd intrekken. Stuur hiervoor een e-mail naar <a href="mailto:info@nexr.nl">info@nexr.nl</a>. Ben je het niet eens met hoe we met je gegevens omgaan, dan kun je een klacht indienen bij de Autoriteit Persoonsgegevens.</p>
<!-- /wp:paragraph -->
<!-- wp:heading -->
<h2>Contact</h2>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p>NexR, Hulsmaatstraat 60, 7523 WG Enschede. E-mail: <a href="mailto:info@nexr.nl">info@nexr.nl</a>, telefoon: 085 130 79 56.</p>
<!-- /wp:paragraph -->
HTML;
wp_update_post( [ 'ID' => $p['privacy'], 'post_content' => $privacy ] );
delete_post_meta( $p['privacy'], '_elementor_edit_mode' );
update_post_meta( $p['privacy'], '_wp_page_template', 'default' );

// BEDANKPAGINA'S ------------------------------------------------------------------
$thanks = static function ( int $id, string $eyebrow, string $title, string $text, string $type, array $buttons ) {
	nxs_elementor( $id, [
		nxs_section( 'nx-section--soft nx-page-head', [
			nxs_con( [
				nxs_eyebrow( $eyebrow ),
				nxs_h( $title, 'h1' ),
				nxs_lead( $text ),
				nxs_sc( '[nexr_thanks type="' . $type . '"]' ),
				nxs_btns( $buttons ),
			], 'nx-narrow' ),
		] ),
	] );
};
$thanks( $p['t_contact'], 'Bericht ontvangen', 'Bedankt voor je bericht', 'We hebben je bericht goed ontvangen en nemen contact met je op. Je ontvangt ook een bevestiging per e-mail.', 'contact', [ nxs_btn( 'Lees de kennisbank', $u['blog'] ), nxs_btn( 'Naar de homepage', home_url( '/' ), 'ghost' ) ] );
$thanks( $p['t_booklet'], 'Aanvraag ontvangen', 'Je boekje is onderweg', 'Check je mailbox: we hebben je een persoonlijke downloadlink gestuurd. Niets ontvangen? Kijk dan ook even in je map met ongewenste e-mail.', 'booklet', [ nxs_btn( 'Bekijk wat we doen', $u['wat'], 'ghost' ) ] );
$thanks( $p['t_partner'], 'Aanmelding ontvangen', 'Bedankt voor je aanmelding', 'We lezen je aanmelding met aandacht. Lijkt er een match, dan nemen we contact met je op voor een kennismakingsgesprek. Je ontvangt een bevestiging per e-mail.', 'partner', [ nxs_btn( 'Lees meer over NexR', $u['wie'], 'ghost' ) ] );
$thanks( $p['t_assess'], 'Bijna klaar', 'Start nu de PI-vragenlijst', 'Bedankt voor je aanmelding. Klik op de knop om de vragenlijst van The Predictive Index te openen. Na afloop nemen we contact met je op om de uitkomst toe te lichten.', 'assessment', [ nxs_btn( 'Meer over The Predictive Index', $u['pi'], 'ghost' ) ] );
$thanks( $p['t_news'], 'Nog één stap', 'Check je mailbox', 'We hebben je een e-mail gestuurd. Klik op de link in die e-mail om je inschrijving te bevestigen. Zonder bevestiging ontvang je niets.', 'newsletter', [ nxs_btn( 'Naar de kennisbank', $u['blog'], 'ghost' ) ] );
$thanks( $p['t_newsconf'], 'Nieuwsbrief', 'Nieuwsbrief van NexR', 'Hieronder zie je de status van je inschrijving.', 'newsletter_confirmed', [ nxs_btn( 'Naar de homepage', home_url( '/' ), 'ghost' ) ] );

// KLANTENPORTAAL ------------------------------------------------------------------
// Persoonlijke inhoud wordt door de shortcode getoond na inloggen; de pagina zelf staat op noindex.
nxs_elementor( $p['portaal'], [
	nxs_section( 'nx-section--soft nx-page-head', [
		nxs_con( [
			nxs_eyebrow( 'Klantenportaal' ),
			nxs_h( 'Alles van je traject <em>op één plek</em>', 'h1' ),
			nxs_lead( 'Rapporten, boekjes, verslagen en je planning. Meld je hier ook aan voor trainingen en bestel stickers en merch.' ),
		], 'nx-narrow' ),
	] ),
	nxs_section( 'nx-section--tight', [ nxs_sc( '[nexr_portal]' ) ] ),
] );

/* -------------------------------------------------------------------------
 * 8. Menu's
 * ---------------------------------------------------------------------- */

function nxs_menu( string $name, string $location, array $items ): void {
	$menu = wp_get_nav_menu_object( $name );
	$id   = $menu ? $menu->term_id : wp_create_nav_menu( $name );
	foreach ( wp_get_nav_menu_items( $id ) ?: [] as $old ) {
		wp_delete_post( $old->ID, true );
	}
	foreach ( $items as $i => $item ) {
		$args = [ 'menu-item-title' => $item[0], 'menu-item-status' => 'publish', 'menu-item-position' => $i + 1 ];
		if ( is_int( $item[1] ) ) {
			$args += [ 'menu-item-object-id' => $item[1], 'menu-item-object' => 'page', 'menu-item-type' => 'post_type' ];
		} else {
			$args += [ 'menu-item-url' => $item[1], 'menu-item-type' => 'custom' ];
		}
		wp_update_nav_menu_item( $id, 0, $args );
	}
	$locations              = get_theme_mod( 'nav_menu_locations', [] );
	$locations[ $location ] = $id;
	set_theme_mod( 'nav_menu_locations', $locations );
}
nxs_menu( 'Hoofdmenu', 'primary', [ [ 'Wat we doen', $p['wat'] ], [ 'The Predictive Index', $p['pi'] ], [ 'Wie zijn we', $p['wie'] ], [ 'Kennisbank', $p['blog'] ] ] ); // Downloads is een onderdeel van de Kennisbank.
nxs_menu( 'Footermenu', 'footer', [ [ 'Home', $p['home'] ], [ 'Wat we doen', $p['wat'] ], [ 'The Predictive Index', $p['pi'] ], [ 'Probeer de vragenlijst', $p['pivragen'] ], [ 'Wie zijn we', $p['wie'] ], [ 'Partner worden', $u['wie'] . '#partner-worden' ], [ 'Kennisbank', $p['blog'] ], [ 'Contact', $p['contact'] ], [ 'Klantenportaal', $p['portaal'] ] ] );
nxs_menu( 'Juridisch', 'legal', [ [ 'Privacyverklaring', $p['privacy'] ] ] );

/* -------------------------------------------------------------------------
 * 9. Afronden
 * ---------------------------------------------------------------------- */

\Elementor\Plugin::$instance->files_manager->clear_cache();
flush_rewrite_rules( false );

WP_CLI::success( sprintf( 'Klaar: %d pagina\'s, boekjes %d/%d, %d klantervaringen.', count( $p ), $b_nexr, $b_pi, count( $tids ) ) );
foreach ( [ 'home', 'wat', 'pi', 'wie', 'blog', 'downloads', 'contact', 'pivragen', 'privacy' ] as $k ) {
	WP_CLI::log( str_pad( $k, 10 ) . ' ' . $u[ $k ] );
}
