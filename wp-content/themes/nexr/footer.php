<?php defined( 'ABSPATH' ) || exit; ?>
</main>
<?php if ( ! nexr_elementor_location( 'footer' ) ) : ?>
	<footer class="nx-footer" aria-labelledby="nx-footer-title">
		<h2 id="nx-footer-title" class="screen-reader-text">Over NexR en contact</h2>
		<div class="nx-container nx-container--wide nx-footer__grid">
			<div class="nx-footer__brand">
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="nx-footer__logo-link"><?php echo nexr_logo_svg( 'nx-footer__logo' ); ?><span class="screen-reader-text">, naar de homepage</span></a>
				<p class="nx-footer__tagline"><?php echo esc_html( nexr_mod( 'nexr_footer_tagline' ) ); ?></p>
				<?php nexr_social_links( 'nx-social--footer' ); ?>
			</div>

			<div class="nx-footer__col">
				<h3 class="nx-footer__heading">Contact</h3>
				<address class="nx-footer__address">
					<p><?php echo nexr_icon( 'pin' ); ?><span><?php echo esc_html( nexr_mod( 'nexr_street' ) ); ?><br><?php echo esc_html( nexr_mod( 'nexr_postcode' ) . ' ' . nexr_mod( 'nexr_city' ) ); ?></span></p>
					<p><?php echo nexr_icon( 'mail' ); ?><a href="mailto:<?php echo esc_attr( nexr_mod( 'nexr_email' ) ); ?>"><?php echo esc_html( nexr_mod( 'nexr_email' ) ); ?></a></p>
					<p><?php echo nexr_icon( 'phone' ); ?><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', nexr_mod( 'nexr_phone' ) ) ); ?>"><?php echo esc_html( nexr_mod( 'nexr_phone' ) ); ?></a></p>
				</address>
			</div>

			<nav class="nx-footer__col" aria-label="Footermenu">
				<h3 class="nx-footer__heading">Ontdek</h3>
				<?php
				wp_nav_menu( [
					'theme_location' => 'footer',
					'container'      => false,
					'menu_class'     => 'nx-footer__menu',
					'depth'          => 1,
					'fallback_cb'    => 'nexr_fallback_menu',
				] );
				?>
			</nav>

			<div class="nx-footer__col nx-footer__newsletter">
				<h3 class="nx-footer__heading" id="nx-footer-nl">Blijf op de hoogte</h3>
				<p>Af en toe inspiratie over teams, leiderschap en The Predictive Index in je mailbox.</p>
				<?php echo do_shortcode( '[nexr_form type="newsletter" compact="1" id="footer" hide="voornaam"]' ); ?>
			</div>
		</div>

		<div class="nx-footer__bottom">
			<div class="nx-container nx-container--wide nx-footer__bottom-inner">
				<p>&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?> NexR<span aria-hidden="true">®</span></p>
				<?php
				wp_nav_menu( [
					'theme_location' => 'legal',
					'container'      => false,
					'menu_class'     => 'nx-footer__legal',
					'depth'          => 1,
					'fallback_cb'    => false,
				] );
				?>
				<p class="nx-footer__tm">The Predictive Index® is a registered trademark of Predictive Index, LLC and is used here with permission.</p>
			</div>
		</div>
	</footer>
<?php endif; ?>
<?php wp_footer(); ?>
</body>
</html>
