<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lichtgewicht SEO-basis.
 * - Per pagina/bericht: SEO-titel, metabeschrijving en "niet indexeren" (metabox "SEO").
 * - Open Graph en gestructureerde data (Organization, Article, FAQPage via [nexr_faq_item]).
 * - Bedankpagina's en technische URL's op noindex en buiten de sitemap (WordPress-sitemap: /wp-sitemap.xml).
 * Wordt een SEO-plugin (Yoast, Rank Math, SEOPress, The SEO Framework) geactiveerd, dan stopt de eigen
 * meta-uitvoer automatisch zodat er niets dubbel komt; de velden blijven als referentie zichtbaar.
 */
class Nexr_Seo {

	private static array $faq = [];

	public static function init(): void {
		add_action( 'add_meta_boxes', [ __CLASS__, 'meta_box' ] );
		add_action( 'save_post', [ __CLASS__, 'save' ], 10, 2 );
		add_filter( 'wp_robots', [ __CLASS__, 'robots' ] );
		add_filter( 'wp_sitemaps_posts_query_args', [ __CLASS__, 'sitemap_exclude' ], 10, 2 );
		add_filter( 'wp_sitemaps_add_provider', static fn( $provider, $name ) => 'users' === $name ? false : $provider, 10, 2 );
		add_shortcode( 'nexr_faq_item', [ __CLASS__, 'faq_item' ] );
		add_action( 'wp_footer', [ __CLASS__, 'faq_schema' ], 20 );

		if ( ! self::seo_plugin_active() ) {
			add_filter( 'pre_get_document_title', [ __CLASS__, 'title' ], 20 );
			add_action( 'wp_head', [ __CLASS__, 'head' ], 1 );
		}
	}

	public static function seo_plugin_active(): bool {
		return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' );
	}

	/* --- Metabox ---------------------------------------------------------- */

	public static function meta_box(): void {
		if ( self::seo_plugin_active() ) {
			return; // Titel, beschrijving en indexeren regelt dan de SEO-plugin (bijv. Yoast).
		}
		foreach ( [ 'post', 'page' ] as $pt ) {
			add_meta_box( 'nexr_seo', 'SEO', [ __CLASS__, 'render_box' ], $pt, 'normal', 'low' );
		}
	}

	public static function render_box( WP_Post $post ): void {
		wp_nonce_field( 'nexr_seo_save', 'nexr_seo_nonce' );
		$title = (string) get_post_meta( $post->ID, '_nexr_seo_title', true );
		$desc  = (string) get_post_meta( $post->ID, '_nexr_seo_desc', true );
		$noidx = (bool) get_post_meta( $post->ID, '_nexr_noindex', true );
		if ( self::seo_plugin_active() ) {
			echo '<p><strong>Er is een SEO-plugin actief.</strong> Die bepaalt nu titel en beschrijving; vul het daar in.</p>';
		}
		printf(
			'<p><label for="nexr_seo_title"><strong>SEO-titel</strong></label><br><input type="text" class="widefat" id="nexr_seo_title" name="nexr_seo_title" value="%s" maxlength="70" placeholder="%s"><span class="description">Ongeveer 50–60 tekens. Leeg = paginatitel.</span></p>',
			esc_attr( $title ),
			esc_attr( get_the_title( $post ) . ' | NexR' )
		);
		printf(
			'<p><label for="nexr_seo_desc"><strong>Metabeschrijving</strong></label><br><textarea class="widefat" id="nexr_seo_desc" name="nexr_seo_desc" rows="3" maxlength="170">%s</textarea><span class="description">Ongeveer 120–155 tekens. Dit ziet iemand in Google onder de titel. Leeg = samenvatting.</span></p>',
			esc_textarea( $desc )
		);
		printf(
			'<p><label><input type="checkbox" name="nexr_noindex" value="1" %s> Niet laten indexeren door zoekmachines</label></p>',
			checked( $noidx, true, false )
		);
	}

	public static function save( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['nexr_seo_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nexr_seo_nonce'] ), 'nexr_seo_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, '_nexr_seo_title', sanitize_text_field( wp_unslash( $_POST['nexr_seo_title'] ?? '' ) ) );
		update_post_meta( $post_id, '_nexr_seo_desc', sanitize_textarea_field( wp_unslash( $_POST['nexr_seo_desc'] ?? '' ) ) );
		update_post_meta( $post_id, '_nexr_noindex', empty( $_POST['nexr_noindex'] ) ? '' : '1' );
	}

	/* --- Uitvoer ---------------------------------------------------------- */

	/** Pagina's die nooit in zoekmachines horen (bedankpagina's e.d.). */
	public static function technical_page_ids(): array {
		$ids = [];
		foreach ( Nexr_Settings::get_all() as $k => $v ) {
			if ( ( str_starts_with( $k, 'page_thanks_' ) || 'page_newsletter_confirmed' === $k ) && $v ) {
				$ids[] = (int) $v;
			}
		}
		return $ids;
	}

	public static function is_noindex( int $id ): bool {
		return (bool) get_post_meta( $id, '_nexr_noindex', true ) || in_array( $id, self::technical_page_ids(), true );
	}

	public static function robots( array $robots ): array {
		if ( is_singular() && self::is_noindex( (int) get_queried_object_id() ) ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = false;
			$robots['follow']   = true;
		}
		if ( is_search() || is_404() ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}

	public static function sitemap_exclude( array $args, string $post_type ): array {
		$exclude = self::technical_page_ids();
		$flagged = get_posts( [
			'post_type'      => $post_type,
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'meta_key'       => '_nexr_noindex', // phpcs:ignore
			'meta_value'     => '1', // phpcs:ignore
		] );
		$args['post__not_in'] = array_merge( $args['post__not_in'] ?? [], $exclude, $flagged );
		return $args;
	}

	/** Pagina-id waarvan de SEO-velden gelden: ook de berichtenpagina (Kennisbank). */
	private static function meta_source_id(): int {
		if ( is_singular() ) {
			return (int) get_queried_object_id();
		}
		if ( is_home() && ! is_front_page() ) {
			return (int) get_option( 'page_for_posts' );
		}
		return 0;
	}

	public static function title( string $title ): string {
		if ( self::meta_source_id() ) {
			$custom = (string) get_post_meta( self::meta_source_id(), '_nexr_seo_title', true );
			if ( $custom ) {
				return $custom;
			}
		}
		return $title;
	}

	public static function description(): string {
		if ( self::meta_source_id() ) {
			$id   = self::meta_source_id();
			$desc = (string) get_post_meta( $id, '_nexr_seo_desc', true );
			if ( ! $desc && has_excerpt( $id ) ) {
				$desc = get_the_excerpt( $id );
			}
			if ( $desc ) {
				return wp_strip_all_tags( $desc );
			}
		}
		if ( is_category() || is_tag() ) {
			$d = term_description();
			if ( $d ) {
				return wp_strip_all_tags( $d );
			}
		}
		return (string) get_bloginfo( 'description' );
	}

	public static function organization(): array {
		$logo = get_theme_mod( 'custom_logo' ) ? wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' ) : '';
		$org  = [
			'@type'     => 'Organization',
			'@id'       => home_url( '/#organization' ),
			'name'      => 'NexR',
			'url'       => home_url( '/' ),
			'email'     => get_theme_mod( 'nexr_email', 'info@nexr.nl' ),
			'telephone' => get_theme_mod( 'nexr_phone', '085 130 79 56' ),
			'address'   => [
				'@type'           => 'PostalAddress',
				'streetAddress'   => get_theme_mod( 'nexr_street', 'Hulsmaatstraat 60' ),
				'postalCode'      => get_theme_mod( 'nexr_postcode', '7523 WG' ),
				'addressLocality' => get_theme_mod( 'nexr_city', 'Enschede' ),
				'addressCountry'  => 'NL',
			],
			'sameAs'    => array_values( array_filter( [
				get_theme_mod( 'nexr_linkedin', 'https://www.linkedin.com/company/nexr%C2%AE/' ),
				get_theme_mod( 'nexr_facebook', 'https://www.facebook.com/connectnexr/' ),
				get_theme_mod( 'nexr_instagram', 'https://www.instagram.com/nexr.bv/' ),
			] ) ),
		];
		if ( $logo ) {
			$org['logo'] = $logo;
		}
		return apply_filters( 'nexr/organization_schema', $org );
	}

	public static function head(): void {
		$desc = self::description();
		$url  = is_singular() ? get_permalink() : home_url( add_query_arg( [] ) );
		$img  = '';
		if ( is_singular() && has_post_thumbnail() ) {
			$img = get_the_post_thumbnail_url( null, 'large' );
		}
		if ( ! $img ) {
			$img = (string) apply_filters( 'nexr/default_og_image', '' );
		}
		if ( $desc ) {
			printf( "<meta name=\"description\" content=\"%s\">\n", esc_attr( wp_html_excerpt( $desc, 160, '…' ) ) );
		}
		printf( "<meta property=\"og:locale\" content=\"nl_NL\">\n<meta property=\"og:site_name\" content=\"%s\">\n", esc_attr( get_bloginfo( 'name' ) ) );
		printf( "<meta property=\"og:type\" content=\"%s\">\n", is_single() ? 'article' : 'website' );
		printf( "<meta property=\"og:title\" content=\"%s\">\n", esc_attr( wp_get_document_title() ) );
		if ( $desc ) {
			printf( "<meta property=\"og:description\" content=\"%s\">\n", esc_attr( wp_html_excerpt( $desc, 200, '…' ) ) );
		}
		printf( "<meta property=\"og:url\" content=\"%s\">\n", esc_url( $url ) );
		if ( $img ) {
			printf( "<meta property=\"og:image\" content=\"%s\">\n", esc_url( $img ) );
		}
		echo "<meta name=\"twitter:card\" content=\"summary_large_image\">\n";

		$graph = [ self::organization() ];
		if ( is_front_page() ) {
			$graph[] = [ '@type' => 'WebSite', '@id' => home_url( '/#website' ), 'url' => home_url( '/' ), 'name' => 'NexR', 'inLanguage' => 'nl-NL', 'publisher' => [ '@id' => home_url( '/#organization' ) ] ];
		}
		if ( is_single() && 'post' === get_post_type() ) {
			$post    = get_queried_object();
			$article = [
				'@type'            => 'BlogPosting',
				'headline'         => get_the_title( $post ),
				'datePublished'    => get_the_date( 'c', $post ),
				'dateModified'     => get_the_modified_date( 'c', $post ),
				'author'           => [ '@type' => 'Person', 'name' => get_the_author_meta( 'display_name', (int) $post->post_author ) ],
				'publisher'        => [ '@id' => home_url( '/#organization' ) ],
				'mainEntityOfPage' => get_permalink( $post ),
				'inLanguage'       => 'nl-NL',
			];
			if ( $img ) {
				$article['image'] = $img;
			}
			$graph[] = $article;
		}
		printf( "<script type=\"application/ld+json\">%s</script>\n", wp_json_encode( [ '@context' => 'https://schema.org', '@graph' => $graph ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/* --- FAQ -------------------------------------------------------------- */

	public static function faq_item( $atts, $content = '' ): string {
		$a = shortcode_atts( [ 'vraag' => '' ], $atts, 'nexr_faq_item' );
		if ( ! $a['vraag'] ) {
			return '';
		}
		$answer        = wp_kses_post( wpautop( do_shortcode( trim( (string) $content ) ) ) );
		self::$faq[]   = [ 'q' => $a['vraag'], 'a' => wp_strip_all_tags( $answer ) ];
		return sprintf(
			'<details class="nx-faq"><summary class="nx-faq__q">%s</summary><div class="nx-faq__a">%s</div></details>',
			esc_html( $a['vraag'] ),
			$answer
		);
	}

	public static function faq_schema(): void {
		if ( ! self::$faq || self::seo_plugin_active() ) {
			return;
		}
		$items = array_map( static fn( $f ) => [
			'@type'          => 'Question',
			'name'           => $f['q'],
			'acceptedAnswer' => [ '@type' => 'Answer', 'text' => $f['a'] ],
		], self::$faq );
		printf( "<script type=\"application/ld+json\">%s</script>\n", wp_json_encode( [ '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}
}
