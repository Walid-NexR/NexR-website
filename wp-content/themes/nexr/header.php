<?php defined( 'ABSPATH' ) || exit; ?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="nx-skip-link" href="#nx-main">Ga naar de inhoud</a>
<?php
if ( ! nexr_elementor_location( 'header' ) ) :
	$cta_url = get_theme_mod( 'nexr_header_cta_url' ) ?: nexr_url( 'contact' );
	?>
	<header class="nx-header" id="nx-header">
		<div class="nx-header__inner nx-container nx-container--wide">
			<a class="nx-header__brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
				<?php
				if ( has_custom_logo() ) {
					$logo_id = (int) get_theme_mod( 'custom_logo' );
					echo wp_get_attachment_image( $logo_id, 'full', false, [ 'class' => 'nx-header__logo-img', 'alt' => 'NexR, naar de homepage' ] );
				} else {
					echo nexr_logo_svg( 'nx-header__logo' ); // Statische SVG.
					echo '<span class="screen-reader-text">, naar de homepage</span>';
				}
				?>
			</a>

			<button class="nx-nav-toggle" type="button" aria-expanded="false" aria-controls="nx-primary-nav">
				<span class="nx-nav-toggle__open"><?php echo nexr_icon( 'menu' ); ?></span>
				<span class="nx-nav-toggle__close"><?php echo nexr_icon( 'close' ); ?></span>
				<span class="nx-nav-toggle__label">Menu</span>
			</button>

			<nav class="nx-nav" id="nx-primary-nav" aria-label="Hoofdmenu">
				<?php
				wp_nav_menu( [
					'theme_location' => 'primary',
					'container'      => false,
					'menu_class'     => 'nx-menu',
					'menu_id'        => 'nx-primary-menu',
					'depth'          => 2,
					'fallback_cb'    => 'nexr_fallback_menu',
				] );
				?>
				<?php if ( class_exists( 'Nexr_Portal' ) ) : ?>
					<?php $nx_staff = class_exists( 'Nexr_Admin_Portal' ) && current_user_can( Nexr_Post_Types::CAP ); ?>
					<a class="nx-header__login" href="<?php echo esc_url( $nx_staff ? Nexr_Admin_Portal::url() : Nexr_Portal::url() ); ?>"><?php echo nexr_icon( 'user' ); ?><span><?php echo $nx_staff ? 'Beheer' : ( is_user_logged_in() ? 'Mijn portaal' : 'Inloggen' ); ?></span></a>
				<?php endif; ?>
				<a class="nx-btn nx-btn--primary nx-header__cta" href="<?php echo esc_url( $cta_url ); ?>"><?php echo esc_html( nexr_mod( 'nexr_header_cta_label' ) ); ?></a>
			</nav>
		</div>
	</header>
<?php endif; ?>
<main id="nx-main" class="nx-main" tabindex="-1">
