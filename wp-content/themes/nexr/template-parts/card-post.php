<?php
defined( 'ABSPATH' ) || exit;
$cats = get_the_category();
?>
<li class="nx-card nx-card--post">
	<?php if ( has_post_thumbnail() ) : ?>
		<div class="nx-card__media"><?php the_post_thumbnail( 'nexr-card', [ 'alt' => '', 'loading' => 'lazy' ] ); ?></div>
	<?php endif; ?>
	<div class="nx-card__body">
		<?php if ( $cats ) : ?>
			<p class="nx-card__eyebrow"><?php echo esc_html( $cats[0]->name ); ?></p>
		<?php endif; ?>
		<h3 class="nx-card__title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
		<p class="nx-card__text"><?php echo esc_html( wp_trim_words( get_the_excerpt(), 24 ) ); ?></p>
		<p class="nx-card__meta"><time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time> · <?php echo (int) nexr_reading_time(); ?> min lezen</p>
	</div>
</li>
