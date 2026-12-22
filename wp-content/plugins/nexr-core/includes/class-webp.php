<?php
defined( 'ABSPATH' ) || exit;

/**
 * WebP-afbeeldingen, zonder extra plugin.
 *
 * - Bij elke upload maakt WordPress naast elke JPG/PNG (origineel en alle formaten) een WebP-kopie:
 *   foto.jpg → foto.jpg.webp. Het origineel blijft staan.
 * - Op de website worden links naar uploads automatisch vervangen door de WebP-kopie, als die bestaat.
 *   Ook in Elementor-pagina's. Het beheer en de RSS-feed blijven ongewijzigd.
 * - Bestaande afbeeldingen omzetten: wp nexr webp
 * - Werkt alleen als de server WebP kan maken (GD of Imagick met WebP); anders gebeurt er niets.
 */
class Nexr_Webp {

	const QUALITY = 80;

	public static function init(): void {
		if ( ! self::supported() ) {
			return;
		}
		add_filter( 'wp_generate_attachment_metadata', [ __CLASS__, 'on_generate' ], 20, 2 );
		add_action( 'delete_attachment', [ __CLASS__, 'on_delete' ] );
		add_action( 'template_redirect', [ __CLASS__, 'start_buffer' ], 0 );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'nexr webp', [ __CLASS__, 'cli' ] );
		}
	}

	public static function supported(): bool {
		return (bool) apply_filters( 'nexr/webp_enabled', wp_image_editor_supports( [ 'mime_type' => 'image/webp' ] ) );
	}

	/** Alle bestanden (origineel + formaten) van een bijlage. */
	private static function files( int $id, array $meta ): array {
		$main = get_attached_file( $id );
		if ( ! $main ) {
			return [];
		}
		$dir   = trailingslashit( dirname( $main ) );
		$files = [ $main ];
		if ( ! empty( $meta['original_image'] ) ) {
			$files[] = $dir . $meta['original_image'];
		}
		foreach ( (array) ( $meta['sizes'] ?? [] ) as $s ) {
			if ( ! empty( $s['file'] ) ) {
				$files[] = $dir . $s['file'];
			}
		}
		return array_values( array_unique( array_filter( $files, static fn( $f ) => preg_match( '/\.(jpe?g|png)$/i', $f ) ) ) );
	}

	/** Maakt foto.jpg.webp; slaat over als die er al is en nieuwer is. */
	public static function convert( string $file, bool $force = false ): string {
		$target = $file . '.webp';
		if ( ! is_file( $file ) ) {
			return 'mist';
		}
		if ( ! $force && is_file( $target ) && filemtime( $target ) >= filemtime( $file ) ) {
			return 'bestond';
		}
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return 'fout';
		}
		$editor->set_quality( self::QUALITY );
		$saved = $editor->save( $target, 'image/webp' );
		clearstatcache( true, $target );
		// GD kan PNG's met een kleurenpalet niet direct als WebP opslaan: eerst omzetten naar volle kleur.
		if ( ( is_wp_error( $saved ) || ! is_file( $target ) || 0 === filesize( $target ) ) && function_exists( 'imagecreatefrompng' ) && preg_match( '/\.png$/i', $file ) ) {
			$img = @imagecreatefrompng( $file ); // phpcs:ignore
			if ( $img ) {
				imagepalettetotruecolor( $img );
				imagealphablending( $img, false );
				imagesavealpha( $img, true );
				imagewebp( $img, $target, self::QUALITY );
				imagedestroy( $img );
				clearstatcache( true, $target );
			}
		}
		if ( ! is_file( $target ) || 0 === filesize( $target ) ) {
			if ( is_file( $target ) ) {
				wp_delete_file( $target );
			}
			return 'fout';
		}
		// Is de WebP groter dan het origineel (kan bij kleine PNG's), dan niet gebruiken.
		if ( filesize( $target ) >= filesize( $file ) ) {
			wp_delete_file( $target );
			return 'groter';
		}
		return 'gemaakt';
	}

	public static function on_generate( array $meta, int $id ): array {
		foreach ( self::files( $id, $meta ) as $f ) {
			self::convert( $f );
		}
		return $meta;
	}

	public static function on_delete( int $id ): void {
		foreach ( self::files( $id, (array) wp_get_attachment_metadata( $id ) ) as $f ) {
			if ( is_file( $f . '.webp' ) ) {
				wp_delete_file( $f . '.webp' );
			}
		}
	}

	/* --- Website: links naar de WebP-kopie ------------------------------- */

	public static function start_buffer(): void {
		if ( is_admin() || is_feed() || wp_doing_ajax() || is_customize_preview() || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore
			return;
		}
		ob_start( [ __CLASS__, 'rewrite' ] );
	}

	public static function rewrite( string $html ): string {
		$up   = wp_get_upload_dir();
		$base = wp_parse_url( $up['baseurl'], PHP_URL_PATH ); // bijv. /wp-content/uploads
		if ( ! $base || ! str_contains( $html, $base ) ) {
			return $html;
		}
		// Deelafbeeldingen (og:image e.d.) blijven JPG/PNG: niet elk sociaal netwerk toont WebP.
		$parts = preg_split( '#(<meta\b[^>]*>)#i', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $parts as $i => $part ) {
			if ( 0 === $i % 2 ) {
				$parts[ $i ] = self::rewrite_part( $part, $base, $up['basedir'] );
			}
		}
		return implode( '', $parts );
	}

	private static function rewrite_part( string $html, string $base, string $dir ): string {
		static $cache = [];
		return (string) preg_replace_callback(
			'#(' . preg_quote( $base, '#' ) . '/[^"\'\s\),?]+?\.(?:jpe?g|png))(?=[\s"\'\),?])#i',
			static function ( $m ) use ( $base, $dir, &$cache ) {
				$rel = substr( $m[1], strlen( $base ) );
				if ( ! isset( $cache[ $rel ] ) ) {
					$cache[ $rel ] = is_file( $dir . rawurldecode( $rel ) . '.webp' );
				}
				return $cache[ $rel ] ? $m[1] . '.webp' : $m[1];
			},
			$html
		);
	}

	/* --- WP-CLI ---------------------------------------------------------- */

	/**
	 * Maakt WebP-kopieën van alle bestaande JPG- en PNG-afbeeldingen.
	 *
	 * [--force]
	 * : Ook opnieuw maken als er al een WebP-kopie is.
	 */
	public static function cli( array $args, array $assoc ): void {
		$ids   = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'any', 'post_mime_type' => [ 'image/jpeg', 'image/png' ], 'posts_per_page' => -1, 'fields' => 'ids' ] );
		$count = [];
		$saved = 0;
		foreach ( $ids as $id ) {
			foreach ( self::files( $id, (array) wp_get_attachment_metadata( $id ) ) as $f ) {
				$r = self::convert( $f, ! empty( $assoc['force'] ) );
				$count[ $r ] = ( $count[ $r ] ?? 0 ) + 1;
				if ( is_file( $f . '.webp' ) ) {
					$saved += filesize( $f ) - filesize( $f . '.webp' );
				}
			}
		}
		foreach ( $count as $k => $v ) {
			WP_CLI::log( "$k: $v" );
		}
		WP_CLI::success( sprintf( '%d afbeeldingen verwerkt, samen %s kleiner.', count( $ids ), size_format( $saved ) ) );
	}
}
