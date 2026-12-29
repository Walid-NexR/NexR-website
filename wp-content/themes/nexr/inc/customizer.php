<?php
defined( 'ABSPATH' ) || exit;

/**
 * Weergave › Customizer › "NexR": knoppen in de header, contactgegevens en social media.
 * Zo kan een beheerder dit zonder code aanpassen.
 */
add_action( 'customize_register', static function ( WP_Customize_Manager $wp ) {
	$wp->add_section( 'nexr_options', [
		'title'    => 'NexR: contact en knoppen',
		'priority' => 30,
	] );

	$fields = [
		'nexr_header_cta_label' => [ 'Knoptekst in de header', 'Plan een kennismaking', 'text' ],
		'nexr_header_cta_url'   => [ 'Link van de headerknop (leeg = pagina Plan een kennismaking)', '', 'url' ],
		'nexr_email'            => [ 'E-mailadres', 'info@nexr.nl', 'email' ],
		'nexr_phone'            => [ 'Telefoonnummer', '085 130 79 56', 'text' ],
		'nexr_street'           => [ 'Straat en huisnummer', 'Hulsmaatstraat 60', 'text' ],
		'nexr_postcode'         => [ 'Postcode', '7523 WG', 'text' ],
		'nexr_city'             => [ 'Plaats', 'Enschede', 'text' ],
		'nexr_linkedin'         => [ 'LinkedIn-URL', 'https://www.linkedin.com/company/nexr%C2%AE/', 'url' ],
		'nexr_facebook'         => [ 'Facebook-URL', 'https://www.facebook.com/connectnexr/', 'url' ],
		'nexr_instagram'        => [ 'Instagram-URL', 'https://www.instagram.com/nexr.bv/', 'url' ],
		'nexr_footer_tagline'   => [ 'Zin in de footer', 'Mensen, teams en organisaties in staat stellen om continu te presteren en te groeien.', 'textarea' ],
	];
	foreach ( $fields as $id => [ $label, $default, $type ] ) {
		$wp->add_setting( $id, [
			'default'           => $default,
			'sanitize_callback' => match ( $type ) {
				'url'      => 'esc_url_raw',
				'email'    => 'sanitize_email',
				'textarea' => 'sanitize_textarea_field',
				default    => 'sanitize_text_field',
			},
		] );
		$wp->add_control( $id, [
			'label'   => $label,
			'section' => 'nexr_options',
			'type'    => 'textarea' === $type ? 'textarea' : ( 'email' === $type ? 'email' : ( 'url' === $type ? 'url' : 'text' ) ),
		] );
	}
} );

function nexr_mod( string $key ): string {
	$defaults = [
		'nexr_header_cta_label' => 'Plan een kennismaking',
		'nexr_email'            => 'info@nexr.nl',
		'nexr_phone'            => '085 130 79 56',
		'nexr_street'           => 'Hulsmaatstraat 60',
		'nexr_postcode'         => '7523 WG',
		'nexr_city'             => 'Enschede',
		'nexr_footer_tagline'   => 'Mensen, teams en organisaties in staat stellen om continu te presteren en te groeien.',
	];
	return (string) get_theme_mod( $key, $defaults[ $key ] ?? '' );
}
