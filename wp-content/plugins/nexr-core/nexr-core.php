<?php
/**
 * Plugin Name:       NexR Core
 * Description:       Functionaliteit voor nexr.nl: aanvragen (contact, boekjes, partners, PI-assessment, nieuwsbrief), beveiligde boekje-downloads, klantenportaal, team/partners, klantverhalen, SEO-basis en integratiepunten.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            NexR
 * Text Domain:       nexr-core
 * License:           GPL-2.0-or-later
 *
 * Deze plugin bevat bewust alle data-logica, zodat inhoud en aanvragen behouden blijven als het thema ooit wordt vervangen.
 */

defined( 'ABSPATH' ) || exit;

define( 'NEXR_CORE_VERSION', '1.0.0' );
define( 'NEXR_CORE_FILE', __FILE__ );
define( 'NEXR_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'NEXR_CORE_URL', plugin_dir_url( __FILE__ ) );

require_once NEXR_CORE_DIR . 'includes/helpers.php';
require_once NEXR_CORE_DIR . 'includes/class-settings.php';
require_once NEXR_CORE_DIR . 'includes/class-post-types.php';
require_once NEXR_CORE_DIR . 'includes/class-mail-layout.php';
require_once NEXR_CORE_DIR . 'includes/class-mailer.php';
require_once NEXR_CORE_DIR . 'includes/class-forms.php';
require_once NEXR_CORE_DIR . 'includes/class-booklets.php';
require_once NEXR_CORE_DIR . 'includes/class-newsletter.php';
require_once NEXR_CORE_DIR . 'includes/class-submissions-admin.php';
require_once NEXR_CORE_DIR . 'includes/class-privacy.php';
require_once NEXR_CORE_DIR . 'includes/class-integrations.php';
require_once NEXR_CORE_DIR . 'includes/class-cirqll.php';
require_once NEXR_CORE_DIR . 'includes/class-booking.php';
require_once NEXR_CORE_DIR . 'includes/class-agenda.php';
require_once NEXR_CORE_DIR . 'includes/class-shortcodes.php';
require_once NEXR_CORE_DIR . 'includes/class-seo.php';
require_once NEXR_CORE_DIR . 'includes/class-portal.php';
require_once NEXR_CORE_DIR . 'includes/class-admin-portal.php';
require_once NEXR_CORE_DIR . 'includes/class-login-security.php';
require_once NEXR_CORE_DIR . 'includes/class-email-templates.php';
require_once NEXR_CORE_DIR . 'includes/class-audit-log.php';
require_once NEXR_CORE_DIR . 'includes/class-admin-extra.php';
require_once NEXR_CORE_DIR . 'includes/class-webp.php';
require_once NEXR_CORE_DIR . 'includes/class-admin-tools.php';

add_action( 'plugins_loaded', static function () {
	Nexr_Settings::init();
	Nexr_Post_Types::init();
	Nexr_Forms::init();
	Nexr_Booklets::init();
	Nexr_Newsletter::init();
	Nexr_Submissions_Admin::init();
	Nexr_Privacy::init();
	Nexr_Integrations::init();
	Nexr_Cirqll::init();
	Nexr_Booking::init();
	Nexr_Agenda::init();
	Nexr_Shortcodes::init();
	Nexr_Seo::init();
	Nexr_Portal::init();
	Nexr_Admin_Portal::init();
	Nexr_Login_Security::init();
	Nexr_Email_Templates::init();
	Nexr_Audit_Log::init();
	Nexr_Admin_Extra::init();
	Nexr_Webp::init();
	Nexr_Admin_Tools::init();

	// Elementor-widget alleen laden als Elementor actief is.
	add_action( 'elementor/widgets/register', static function ( $widgets_manager ) {
		require_once NEXR_CORE_DIR . 'includes/class-elementor-widget.php';
		$widgets_manager->register( new Nexr_Elementor_Block_Widget() );
	} );
} );

register_activation_hook( __FILE__, static function () {
	Nexr_Post_Types::register();
	Nexr_Post_Types::grant_caps();
	Nexr_Booklets::add_rewrite();
	Nexr_Booklets::ensure_private_dir();
	if ( ! wp_next_scheduled( 'nexr_daily_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nexr_daily_cleanup' );
	}
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, static function () {
	wp_clear_scheduled_hook( 'nexr_daily_cleanup' );
	flush_rewrite_rules();
} );
