<?php
defined( 'ABSPATH' ) || exit;

/**
 * Inhoudstypen:
 * - nexr_submission  : aanvragen uit formulieren (privé, alleen in beheer)
 * - nexr_booklet     : downloadbare boekjes (bestand staat buiten de webroot)
 * - nexr_person      : team en partners (groep via taxonomie nexr_group)
 * - nexr_testimonial : klantervaringen met bron
 */
class Nexr_Post_Types {

	const CAP = 'nexr_manage_submissions';

	public static function init(): void {
		add_action( 'init', [ __CLASS__, 'register' ] );
		add_action( 'add_meta_boxes', [ __CLASS__, 'meta_boxes' ] );
		add_action( 'save_post_nexr_person', [ __CLASS__, 'save_person' ], 10, 2 );
		add_action( 'save_post_nexr_testimonial', [ __CLASS__, 'save_testimonial' ], 10, 2 );
		add_filter( 'enter_title_here', [ __CLASS__, 'title_placeholder' ], 10, 2 );
	}

	public static function register(): void {
		register_post_type( 'nexr_submission', [
			'labels'          => [
				'name'          => 'Aanvragen',
				'singular_name' => 'Aanvraag',
				'menu_name'     => 'Aanvragen',
				'all_items'     => 'Alle aanvragen',
				'edit_item'     => 'Aanvraag bekijken',
				'search_items'  => 'Aanvragen zoeken',
				'not_found'     => 'Geen aanvragen gevonden',
				'not_found_in_trash' => 'Geen aanvragen in de prullenbak',
			],
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => true,
			'menu_position'   => 26,
			'menu_icon'       => 'dashicons-email-alt2',
			'supports'        => false,
			'capability_type' => 'nexr_submission',
			'map_meta_cap'    => false,
			'capabilities'    => [
				'edit_post'          => self::CAP,
				'read_post'          => self::CAP,
				'delete_post'        => self::CAP,
				'edit_posts'         => self::CAP,
				'edit_others_posts'  => self::CAP,
				'delete_posts'       => self::CAP,
				'delete_others_posts' => self::CAP,
				'publish_posts'      => self::CAP,
				'read_private_posts' => self::CAP,
				'edit_private_posts' => self::CAP,
				'delete_private_posts' => self::CAP,
				'edit_published_posts' => self::CAP,
				'delete_published_posts' => self::CAP,
				'create_posts'       => 'do_not_allow',
			],
			'show_in_rest'    => false,
			'rewrite'         => false,
			'query_var'       => false,
		] );

		register_post_type( 'nexr_booklet', [
			'labels'        => [
				'name'          => 'Boekjes',
				'singular_name' => 'Boekje',
				'add_new_item'  => 'Nieuw boekje toevoegen',
				'edit_item'     => 'Boekje bewerken',
				'menu_name'     => 'Boekjes',
			],
			'public'        => false,
			'show_ui'       => true,
			'show_in_menu'  => 'edit.php?post_type=nexr_submission',
			'supports'      => [ 'title', 'excerpt', 'editor', 'thumbnail', 'page-attributes' ],
			'capability_type' => 'page',
			'show_in_rest'  => false,
			'rewrite'       => false,
		] );

		register_post_type( 'nexr_person', [
			'labels'        => [
				'name'          => 'Team & partners',
				'singular_name' => 'Persoon',
				'add_new_item'  => 'Persoon toevoegen',
				'edit_item'     => 'Persoon bewerken',
				'menu_name'     => 'Team & partners',
			],
			'public'        => false,
			'show_ui'       => true,
			'menu_position' => 27,
			'menu_icon'     => 'dashicons-groups',
			'supports'      => [ 'title', 'editor', 'thumbnail', 'page-attributes' ],
			'capability_type' => 'page',
			'show_in_rest'  => true,
			'rewrite'       => false,
		] );

		register_taxonomy( 'nexr_group', 'nexr_person', [
			'labels'            => [ 'name' => 'Groepen', 'singular_name' => 'Groep' ],
			'public'            => false,
			'show_ui'           => true,
			'show_admin_column' => true,
			'hierarchical'      => true,
			'show_in_rest'      => true,
			'rewrite'           => false,
		] );

		register_post_type( 'nexr_testimonial', [
			'labels'        => [
				'name'          => 'Klantervaringen',
				'singular_name' => 'Klantervaring',
				'add_new_item'  => 'Klantervaring toevoegen',
				'edit_item'     => 'Klantervaring bewerken',
				'menu_name'     => 'Klantervaringen',
			],
			'public'        => false,
			'show_ui'       => true,
			'menu_position' => 28,
			'menu_icon'     => 'dashicons-format-quote',
			'supports'      => [ 'title', 'editor', 'thumbnail', 'page-attributes' ],
			'capability_type' => 'page',
			'show_in_rest'  => true,
			'rewrite'       => false,
		] );
	}

	/** Beheerder en redacteur (bijv. marketing) mogen aanvragen behandelen. */
	public static function grant_caps(): void {
		foreach ( [ 'administrator', 'editor' ] as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->add_cap( self::CAP );
			}
		}
	}

	public static function title_placeholder( string $text, WP_Post $post ): string {
		return match ( $post->post_type ) {
			'nexr_person'      => 'Voor- en achternaam',
			'nexr_testimonial' => 'Organisatie',
			'nexr_booklet'     => 'Titel van het boekje',
			default            => $text,
		};
	}

	public static function meta_boxes(): void {
		add_meta_box( 'nexr_person_meta', 'Gegevens', [ __CLASS__, 'person_box' ], 'nexr_person', 'side', 'high' );
		add_meta_box( 'nexr_testimonial_meta', 'Bron van de klantervaring', [ __CLASS__, 'testimonial_box' ], 'nexr_testimonial', 'normal', 'high' );
	}

	public static function person_fields(): array {
		return [
			'nexr_role'     => 'Functie / rol',
			'nexr_tagline'  => 'Motto (kort)',
			'nexr_linkedin' => 'LinkedIn-URL',
		];
	}

	public static function person_box( WP_Post $post ): void {
		wp_nonce_field( 'nexr_person_save', 'nexr_person_nonce' );
		foreach ( self::person_fields() as $key => $label ) {
			$val = get_post_meta( $post->ID, $key, true );
			printf(
				'<p><label for="%1$s"><strong>%2$s</strong></label><br><input type="%3$s" class="widefat" id="%1$s" name="%1$s" value="%4$s"></p>',
				esc_attr( $key ),
				esc_html( $label ),
				'nexr_linkedin' === $key ? 'url' : 'text',
				esc_attr( (string) $val )
			);
		}
		echo '<p class="description">Geen foto? Dan toont de site automatisch de initialen. Volgorde regel je met "Volgorde" onder Pagina-attributen.</p>';
	}

	public static function save_person( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['nexr_person_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nexr_person_nonce'] ), 'nexr_person_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		foreach ( array_keys( self::person_fields() ) as $key ) {
			$raw = wp_unslash( $_POST[ $key ] ?? '' );
			$val = 'nexr_linkedin' === $key ? esc_url_raw( $raw ) : sanitize_text_field( $raw );
			update_post_meta( $post_id, $key, $val );
		}
	}

	public static function testimonial_fields(): array {
		return [
			'nexr_person_name'  => 'Naam (laat leeg als alleen de organisatie genoemd mag worden)',
			'nexr_person_role'  => 'Functie',
			'nexr_organisation' => 'Organisatie',
			'nexr_source'       => 'Interne bron (niet zichtbaar, bijv. "Boekje NexR 2023")',
		];
	}

	public static function testimonial_box( WP_Post $post ): void {
		wp_nonce_field( 'nexr_testimonial_save', 'nexr_testimonial_nonce' );
		echo '<p>Plaats in het tekstvak hierboven alleen het letterlijke citaat zoals de klant het heeft goedgekeurd.</p>';
		foreach ( self::testimonial_fields() as $key => $label ) {
			printf(
				'<p><label for="%1$s"><strong>%2$s</strong></label><br><input type="text" class="widefat" id="%1$s" name="%1$s" value="%3$s"></p>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( (string) get_post_meta( $post->ID, $key, true ) )
			);
		}
	}

	public static function save_testimonial( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['nexr_testimonial_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nexr_testimonial_nonce'] ), 'nexr_testimonial_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		foreach ( array_keys( self::testimonial_fields() ) as $key ) {
			update_post_meta( $post_id, $key, sanitize_text_field( wp_unslash( $_POST[ $key ] ?? '' ) ) );
		}
	}
}
