<?php
defined( 'ABSPATH' ) || exit;

/**
 * AVG-ondersteuning:
 * - dagelijkse opschoning volgens de bewaartermijnen (Aanvragen › Instellingen);
 * - koppeling met de WordPress-hulpmiddelen "Persoonsgegevens exporteren/wissen" (Extra);
 * - voorstel voor tekst in de privacyverklaring.
 */
class Nexr_Privacy {

	public static function init(): void {
		add_action( 'nexr_daily_cleanup', [ __CLASS__, 'cleanup' ] );
		add_action( 'init', [ __CLASS__, 'ensure_cron' ] );
		add_filter( 'wp_privacy_personal_data_exporters', [ __CLASS__, 'register_exporter' ] );
		add_filter( 'wp_privacy_personal_data_erasers', [ __CLASS__, 'register_eraser' ] );
		add_action( 'admin_init', [ __CLASS__, 'policy_text' ] );
	}

	public static function ensure_cron(): void {
		if ( ! wp_next_scheduled( 'nexr_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nexr_daily_cleanup' );
		}
	}

	/** @return int aantal verwijderde aanvragen */
	public static function cleanup(): int {
		$deleted = 0;
		foreach ( array_keys( Nexr_Forms::definitions() ) as $type ) {
			$days = (int) nexr_setting( 'retention_' . $type, 0 );
			$args = [
				'post_type'      => 'nexr_submission',
				'post_status'    => 'any',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => [ [ 'key' => 'nexr_type', 'value' => $type ] ], // phpcs:ignore
			];
			if ( $days > 0 ) {
				$args['date_query'] = [ [ 'before' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ), 'column' => 'post_date_gmt' ] ];
				foreach ( get_posts( $args ) as $id ) {
					wp_delete_post( $id, true );
					++$deleted;
				}
			}
			if ( 'newsletter' === $type ) {
				// Onbevestigd of uitgeschreven: na 30 dagen weg.
				$args['meta_query'][] = [ 'key' => 'nexr_status', 'value' => [ 'unconfirmed', 'unsubscribed' ], 'compare' => 'IN' ];
				$args['date_query']   = [ [ 'before' => gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ), 'column' => 'post_modified_gmt' ] ];
				foreach ( get_posts( $args ) as $id ) {
					wp_delete_post( $id, true );
					++$deleted;
				}
			}
		}
		update_option( 'nexr_last_cleanup', [ 'time' => time(), 'deleted' => $deleted ], false );
		return $deleted;
	}

	private static function find( string $email, int $page ): array {
		return get_posts( [
			'post_type'      => 'nexr_submission',
			'post_status'    => 'any',
			'posts_per_page' => 50,
			'paged'          => $page,
			'meta_key'       => 'nexr_email', // phpcs:ignore
			'meta_value'     => strtolower( $email ), // phpcs:ignore
		] );
	}

	public static function register_exporter( array $exporters ): array {
		$exporters['nexr-submissions'] = [ 'exporter_friendly_name' => 'NexR-aanvragen', 'callback' => [ __CLASS__, 'export' ] ];
		return $exporters;
	}

	public static function register_eraser( array $erasers ): array {
		$erasers['nexr-submissions'] = [ 'eraser_friendly_name' => 'NexR-aanvragen', 'callback' => [ __CLASS__, 'erase' ] ];
		return $erasers;
	}

	public static function export( string $email, int $page = 1 ): array {
		$items = [];
		foreach ( self::find( $email, $page ) as $post ) {
			$data = [
				[ 'name' => 'Soort', 'value' => Nexr_Submissions_Admin::type_label( (string) get_post_meta( $post->ID, 'nexr_type', true ) ) ],
				[ 'name' => 'Ontvangen', 'value' => get_the_date( 'Y-m-d H:i', $post ) ],
			];
			foreach ( (array) get_post_meta( $post->ID, 'nexr_fields', true ) as $k => $v ) {
				if ( '' !== $v ) {
					$data[] = [ 'name' => ucfirst( (string) $k ), 'value' => (string) $v ];
				}
			}
			$items[] = [ 'group_id' => 'nexr-submissions', 'group_label' => 'Aanvragen via nexr.nl', 'item_id' => 'nexr-sub-' . $post->ID, 'data' => $data ];
		}
		return [ 'data' => $items, 'done' => count( $items ) < 50 ];
	}

	public static function erase( string $email, int $page = 1 ): array {
		$removed = false;
		// Altijd pagina 1: verwijderde items schuiven op.
		$posts = self::find( $email, 1 );
		foreach ( $posts as $post ) {
			wp_delete_post( $post->ID, true );
			$removed = true;
		}
		return [ 'items_removed' => $removed, 'items_retained' => false, 'messages' => [], 'done' => count( $posts ) < 50 ];
	}

	public static function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'NexR Core',
			'<p>Via de formulieren op deze website (contact, boekje aanvragen, partner worden, de vragenlijst van The Predictive Index® en nieuwsbrief) verwerken we alleen de gegevens die je zelf invult. We gebruiken die uitsluitend voor het doel van het formulier. Aanvragen worden automatisch verwijderd na de bewaartermijn die in de beheeromgeving is ingesteld. Voor de nieuwsbrief vragen we apart en uitdrukkelijk toestemming, met een bevestigingsmail (dubbele opt-in). Je IP-adres wordt niet opgeslagen; voor misbruikbescherming gebruiken we kortstondig een onomkeerbare hash.</p>'
		);
	}
}
