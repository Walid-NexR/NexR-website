<?php
/**
 * NexR-thema.
 * Inhoudslogica (formulieren, aanvragen, team, boekjes) staat in de plugin "NexR Core";
 * dit thema regelt alleen vormgeving, navigatie en sjablonen.
 */

defined( 'ABSPATH' ) || exit;

define( 'NEXR_THEME_VERSION', '1.0.0' );
define( 'NEXR_THEME_DIR', get_template_directory() );
define( 'NEXR_THEME_URI', get_template_directory_uri() );

require NEXR_THEME_DIR . '/inc/setup.php';
require NEXR_THEME_DIR . '/inc/template-tags.php';
require NEXR_THEME_DIR . '/inc/customizer.php';
require NEXR_THEME_DIR . '/inc/elementor.php';
require NEXR_THEME_DIR . '/inc/home-popup.php';
