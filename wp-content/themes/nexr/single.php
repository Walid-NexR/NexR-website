<?php
defined( 'ABSPATH' ) || exit;
get_header();

while ( have_posts() ) :
	the_post();
	if ( nexr_elementor_location( 'single' ) ) {
		continue;
	}
	$posts_page = (int) get_option( 'page_for_posts' );
	?>
	<article <?php post_class( 'nx-article' ); ?>>
		<header class="nx-article__header">
			<div class="nx-container nx-container--text">
				<nav class="nx-breadcrumbs" aria-label="Kruimelpad">
					<ol>
						<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a></li>
						<li><a href="<?php echo esc_url( $posts_page ? get_permalink( $posts_page ) : home_url( '/' ) ); ?>">Kennisbank</a></li>
						<li><span aria-current="page"><?php the_title(); ?></span></li>
					</ol>
				</nav>
				<h1 class="nx-article__title"><?php the_title(); ?></h1>
				<?php if ( has_excerpt() ) : ?>
					<p class="nx-lead"><?php echo esc_html( get_the_excerpt() ); ?></p>
				<?php endif; ?>
				<?php nexr_post_meta(); ?>
			</div>
		</header>

		<?php if ( has_post_thumbnail() ) : ?>
			<figure class="nx-article__image nx-container">
				<?php the_post_thumbnail( 'large', [ 'loading' => 'eager', 'fetchpriority' => 'high' ] ); ?>
				<?php if ( get_the_post_thumbnail_caption() ) : ?>
					<figcaption><?php the_post_thumbnail_caption(); ?></figcaption>
				<?php endif; ?>
			</figure>
		<?php endif; ?>

		<div class="nx-article__content nx-prose nx-container nx-container--text">
			<?php
			the_content();
			wp_link_pages( [ 'before' => '<nav class="nx-page-links" aria-label="Pagina\'s">', 'after' => '</nav>' ] );
			?>
		</div>

		<footer class="nx-article__footer nx-container nx-container--text">
			<?php
			$tags = get_the_tags();
			if ( $tags ) {
				echo '<ul class="nx-tags" role="list" aria-label="Tags">';
				foreach ( $tags as $tag ) {
					printf( '<li><a class="nx-chip nx-chip--small" href="%s">%s</a></li>', esc_url( get_tag_link( $tag ) ), esc_html( $tag->name ) );
				}
				echo '</ul>';
			}
			nexr_post_cta();
			?>
		</footer>
	</article>
	<?php
	nexr_related_posts();
endwhile;

get_footer();
