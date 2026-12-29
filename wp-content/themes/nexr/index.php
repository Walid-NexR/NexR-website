<?php
/**
 * Overzicht van berichten: Kennisbank (berichtenpagina), categorieën, tags, auteurs en datums.
 */
defined( 'ABSPATH' ) || exit;
get_header();

if ( ! nexr_elementor_location( 'archive' ) ) :
	$posts_page = (int) get_option( 'page_for_posts' );
	if ( is_home() ) {
		$title = $posts_page ? get_the_title( $posts_page ) : 'Kennisbank';
		$intro = $posts_page ? get_the_excerpt( $posts_page ) : '';
	} elseif ( is_search() ) {
		$title = sprintf( 'Zoekresultaten voor “%s”', get_search_query() );
		$intro = '';
	} else {
		$title = wp_strip_all_tags( get_the_archive_title() );
		$intro = wp_strip_all_tags( (string) get_the_archive_description() );
	}
	$current_cat = is_category() ? get_queried_object_id() : 0;
	$cats        = get_categories( [ 'hide_empty' => true, 'exclude' => [ (int) get_option( 'default_category' ) ] ] );
	?>
	<section class="nx-page-hero nx-page-hero--archive">
		<div class="nx-container">
			<p class="nx-eyebrow">Kennisbank</p>
			<h1 class="nx-page-hero__title"><?php echo esc_html( $title ); ?></h1>
			<?php if ( $intro ) : ?>
				<p class="nx-lead"><?php echo esc_html( $intro ); ?></p>
			<?php endif; ?>
			<?php if ( ! is_search() ) : ?>
				<?php echo do_shortcode( '[nexr_kennisbank_tabs]' ); ?>
			<?php endif; ?>
			<?php if ( $cats && ! is_search() ) : ?>
				<nav class="nx-chips" aria-label="Onderwerpen van artikelen">
					<ul role="list">
						<li><a class="nx-chip" href="<?php echo esc_url( $posts_page ? get_permalink( $posts_page ) : home_url( '/' ) ); ?>" <?php echo is_home() ? 'aria-current="page"' : ''; ?>>Alle artikelen</a></li>
						<?php foreach ( $cats as $cat ) : ?>
							<li><a class="nx-chip" href="<?php echo esc_url( get_category_link( $cat ) ); ?>" <?php echo $current_cat === $cat->term_id ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $cat->name ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</nav>
			<?php endif; ?>
			<?php if ( is_search() ) : ?>
				<?php get_search_form(); ?>
			<?php endif; ?>
		</div>
	</section>

	<section class="nx-section nx-section--tight">
		<div class="nx-container">
			<?php if ( have_posts() ) : ?>
				<ul class="nx-cards" role="list">
					<?php
					while ( have_posts() ) :
						the_post();
						get_template_part( 'template-parts/card', 'post' );
					endwhile;
					?>
				</ul>
				<?php
				the_posts_pagination( [
					'mid_size'           => 1,
					'prev_text'          => 'Vorige',
					'next_text'          => 'Volgende',
					'screen_reader_text' => 'Meer berichten',
					'aria_label'         => 'Berichten',
				] );
				?>
			<?php else : ?>
				<p>Er zijn hier nog geen berichten. Kijk gerust later nog eens, of <a href="<?php echo esc_url( nexr_url( 'contact' ) ); ?>">stel ons je vraag</a>.</p>
			<?php endif; ?>
		</div>
	</section>

	<?php if ( is_home() && ! is_paged() && class_exists( 'Nexr_Booklets' ) && Nexr_Booklets::available() ) : ?>
		<section class="nx-section nx-section--soft" aria-labelledby="nx-kb-downloads">
			<div class="nx-container">
				<p class="nx-eyebrow">Downloads</p>
				<h2 id="nx-kb-downloads">Gratis boekjes</h2>
				<p class="nx-lead">Kies een boekje en je ontvangt per e-mail een persoonlijke downloadlink.</p>
				<?php echo do_shortcode( '[nexr_booklets]' ); ?>
			</div>
		</section>
	<?php endif; ?>

	<?php get_template_part( 'template-parts/cta', 'band' ); ?>
	<?php
endif;
get_footer();
