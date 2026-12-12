<?php
defined( 'ABSPATH' ) || exit;

/**
 * Elementor-integratie.
 * - Elementor (gratis): alle pagina's zijn gebouwd met containers en widgets en volledig bewerkbaar.
 * - Elementor Pro: de Theme Builder-locaties (header, footer, single, archive) zijn geregistreerd.
 *   Maak je in Pro een eigen header of footer, dan vervangt die automatisch de themaversie.
 */

add_action( 'elementor/theme/register_locations', static function ( $manager ) {
	$manager->register_all_core_location();
} );

/** Toon een Elementor Pro-locatie als die bestaat; geeft true terug als dat gebeurde. */
function nexr_elementor_location( string $location ): bool {
	return function_exists( 'elementor_theme_do_location' ) && elementor_theme_do_location( $location );
}

// Elementor mag geen eigen standaardkleuren en -lettertypen opdringen: het thema regelt de huisstijl.
add_action( 'after_switch_theme', static function () {
	update_option( 'elementor_disable_color_schemes', 'yes' );
	update_option( 'elementor_disable_typography_schemes', 'yes' );
	update_option( 'elementor_google_font', '0' ); // Geen Google Fonts laden (privacy en snelheid).
} );
