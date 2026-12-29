<?php
/**
 * Klantervaring-pop-up op de homepage (verschijnt na ongeveer 75% scroll).
 * Alles van dit onderdeel: dit bestand, assets/css/home-popup.css en assets/js/home-popup.js.
 * De tekst komt letterlijk uit een Google-review die ook op de homepage staat. Verzin hier niets.
 */
defined( 'ABSPATH' ) || exit;

function nexr_show_home_popup(): bool {
	// Niet in de Elementor-editor: daar zou de pop-up het bewerken in de weg zitten.
	return is_front_page() && ! is_preview() && ! isset( $_GET['elementor-preview'] ); // phpcs:ignore WordPress.Security.NonceVerification
}

add_action( 'wp_enqueue_scripts', static function () {
	if ( ! nexr_show_home_popup() ) {
		return;
	}
	foreach ( [ 'css', 'js' ] as $type ) {
		$file = "/assets/$type/home-popup.$type";
		$ver  = NEXR_THEME_VERSION . '.' . (int) filemtime( NEXR_THEME_DIR . $file );
		if ( 'css' === $type ) {
			wp_enqueue_style( 'nexr-home-popup', NEXR_THEME_URI . $file, [ 'nexr-main' ], $ver );
		} else {
			wp_enqueue_script( 'nexr-home-popup', NEXR_THEME_URI . $file, [], $ver, [ 'in_footer' => true, 'strategy' => 'defer' ] );
		}
	}
}, 21 );

add_action( 'wp_footer', static function () {
	if ( ! nexr_show_home_popup() ) {
		return;
	}
	?>
	<aside class="nx-hpop" id="nx-hpop" aria-label="Klantervaring" hidden>
		<button type="button" class="nx-hpop__close" aria-label="Sluit klantervaring"><?php echo nexr_icon( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button>
		<figure class="nx-hpop__quote">
			<blockquote><p>“Je leert omgaan met jezelf en omgaan met anderen.”</p></blockquote>
			<figcaption>Yvette Prinsen, Google-review</figcaption>
		</figure>
		<a class="nx-btn nx-btn--primary" href="<?php echo esc_url( nexr_meet_url() ); ?>">Maak een kennismaking</a>
	</aside>
	<?php
}, 5 );
