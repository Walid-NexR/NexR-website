<?php
/**
 * Standaardpagina. Pagina's die met Elementor zijn gemaakt, gebruiken het sjabloon
 * "Elementor Volledige breedte" (header en footer van het thema, inhoud over de volle breedte).
 */
defined( 'ABSPATH' ) || exit;
get_header();

while ( have_posts() ) :
	the_post();
	if ( nexr_elementor_location( 'single' ) ) {
		continue;
	}
	if ( nexr_is_elementor_page() ) {
		the_content();
		continue;
	}
	?>
	<article <?php post_class( 'nx-article nx-article--page' ); ?>>
		<header class="nx-page-hero">
			<div class="nx-container nx-container--text">
				<h1 class="nx-page-hero__title"><?php the_title(); ?></h1>
			</div>
		</header>
		<div class="nx-article__content nx-prose nx-container nx-container--text">
			<?php the_content(); ?>
		</div>
	</article>
	<?php
endwhile;

get_footer();
