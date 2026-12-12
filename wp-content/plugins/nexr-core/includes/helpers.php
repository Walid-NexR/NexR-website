<?php
defined( 'ABSPATH' ) || exit;

/**
 * Haal een NexR-instelling op (zie Nexr_Settings::defaults()).
 */
function nexr_setting( string $key, $fallback = null ) {
	$all = Nexr_Settings::get_all();
	return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
}

/**
 * Maskeer een e-mailadres voor weergave in titels/logs: j***@voorbeeld.nl
 */
function nexr_mask_email( string $email ): string {
	if ( ! str_contains( $email, '@' ) ) {
		return '***';
	}
	[ $local, $domain ] = explode( '@', $email, 2 );
	return mb_substr( $local, 0, 1 ) . '***@' . $domain;
}

/**
 * URL van een pagina die via de instellingen aan een rol is gekoppeld (bijv. 'page_privacy').
 */
function nexr_page_url( string $setting_key, string $fallback = '' ): string {
	$id = (int) nexr_setting( $setting_key, 0 );
	if ( $id && get_post_status( $id ) ) {
		return get_permalink( $id );
	}
	return $fallback ?: home_url( '/' );
}

/**
 * Is dit een lokale/ontwikkelomgeving? (LocalWP zet WP_ENVIRONMENT_TYPE op 'local'.)
 */
function nexr_is_local(): bool {
	return in_array( wp_get_environment_type(), [ 'local', 'development' ], true );
}

/**
 * Formulierdefinities ophalen (filterbaar voor uitbreiding).
 */
function nexr_form_types(): array {
	return Nexr_Forms::definitions();
}

/**
 * Inline SVG-iconen van de vier Optimum-elementen (uit het NexR-beeldmerk).
 */
function nexr_optimum_icon( string $name, string $class = '' ): string {
	$paths = [
		'structuur' => '<path d="M16.15 257.06h241.88V15.18H16.15v241.88Zm194.93-46.95H63.11V62.13h147.97v147.98Z"/>',
		'strategie' => '<polygon points="468.51 0 435.32 33.2 517.55 115.43 340.14 115.43 340.14 162.38 516.52 162.38 435.32 243.59 468.51 276.79 606.91 138.39 468.51 0"/>',
		'bedoeling' => '<path d="M471.37 351.76c-71.97 0-130.53 58.55-130.53 130.53s58.56 130.53 130.53 130.53 130.53-58.56 130.53-130.53-58.56-130.53-130.53-130.53m0 214.11c-46.09 0-83.58-37.5-83.58-83.58s37.49-83.58 83.58-83.58 83.58 37.49 83.58 83.58-37.49 83.58-83.58 83.58"/>',
		'mens'      => '<path d="M185.65 346.19c-16.68 0-32.78 4.48-46.82 12.84-14.12-8.5-30.34-13.04-47.17-13.04C41.12 345.99 0 387.11 0 437.65c0 21.79 7.78 42.91 21.9 59.45.3.36.61.72.89 1.03 2.42 2.76 5.03 5.4 7.78 7.85l108.26 108.26 109.88-109.88c1.27-1.2 2.52-2.45 3.73-3.74 1.09-1.17 2.15-2.35 3.17-3.57 13.99-16.52 21.69-37.54 21.69-59.2 0-50.54-41.11-91.65-91.65-91.65m34.12 120.53c-.5.6-1.02 1.18-1.54 1.73-.64.68-1.3 1.34-1.98 1.98l-77.42 77.41-75.56-75.56-1.1-1.04c-1.45-1.27-2.83-2.65-4.14-4.14l-.39-.46c-6.89-8.07-10.68-18.37-10.68-29 0-24.65 20.05-44.71 44.7-44.71 11.56 0 22.53 4.4 30.88 12.38l16.15 15.43 16.21-15.36c8.34-7.9 19.25-12.25 30.75-12.25 24.65 0 44.7 20.05 44.7 44.7 0 10.57-3.76 20.82-10.58 28.88"/>',
	];
	$boxes = [
		'structuur' => '0 0 274 274',
		'strategie' => '330 -10 290 296',
		'bedoeling' => '330 341 282 282',
		'mens'      => '-8 336 272 286',
	];
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return sprintf(
		'<svg class="nx-oicon nx-oicon--%1$s %2$s" viewBox="%3$s" aria-hidden="true" focusable="false" fill="currentColor">%4$s</svg>',
		esc_attr( $name ),
		esc_attr( $class ),
		esc_attr( $boxes[ $name ] ),
		$paths[ $name ] // Statische, vertrouwde markup.
	);
}
