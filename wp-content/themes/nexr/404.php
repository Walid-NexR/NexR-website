<?php
defined( 'ABSPATH' ) || exit;
get_header();
?>
<section class="nx-page-hero nx-page-hero--404">
	<div class="nx-container nx-container--text">
		<p class="nx-eyebrow">Foutmelding 404</p>
		<h1 class="nx-page-hero__title">Deze pagina bestaat niet (meer)</h1>
		<p class="nx-lead">Misschien is de pagina verplaatst, of zit er een typfout in het adres. Zoek hieronder, of ga verder via een van deze pagina's.</p>
		<?php get_search_form(); ?>
		<ul class="nx-link-list" role="list">
			<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Naar de homepage</a></li>
			<li><a href="<?php echo esc_url( nexr_url( 'wat-we-doen' ) ); ?>">Wat we doen</a></li>
			<li><a href="<?php echo esc_url( nexr_url( 'the-predictive-index' ) ); ?>">The Predictive Index</a></li>
			<li><a href="<?php echo esc_url( nexr_url( 'contact' ) ); ?>">Contact</a></li>
		</ul>
	</div>
</section>
<?php
get_footer();
