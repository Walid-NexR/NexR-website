<?php
defined( 'ABSPATH' ) || exit;
$nx_id = wp_unique_id( 'nx-search-' );
?>
<form role="search" method="get" class="nx-search" action="<?php echo esc_url( home_url( '/' ) ); ?>">
	<label for="<?php echo esc_attr( $nx_id ); ?>" class="nx-search__label">Zoek op de website</label>
	<div class="nx-search__row">
		<input type="search" id="<?php echo esc_attr( $nx_id ); ?>" class="nx-search__input" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" autocomplete="off">
		<button type="submit" class="nx-btn nx-btn--dark">Zoeken</button>
	</div>
</form>
