<?php
defined( 'ABSPATH' ) || exit;

/**
 * Logboek van beheeracties: wie heeft wat wanneer gedaan (NexR › Medewerkers en logboek).
 * Alleen acties van ingelogde medewerkers; geen bezoekers, geen IP-adressen, geen inhoud van aanvragen.
 * Bewaart de laatste 500 regels.
 */
class Nexr_Audit_Log {

	const OPTION = 'nexr_audit_log';
	const MAX    = 500;

	public static function init(): void {
		add_action( 'nexr/audit', [ __CLASS__, 'add' ], 10, 2 );
		add_action( 'nexr/submission_status_changed', static function ( $id, $old, $new ) {
			$type = (string) get_post_meta( $id, 'nexr_type', true );
			self::add( 'Status van aanvraag gewijzigd', ( Nexr_Forms::definitions()[ $type ]['label'] ?? $type ) . ' #' . $id . ': ' . ( Nexr_Forms::statuses( $type )[ $new ] ?? $new ) );
		}, 10, 3 );
		add_action( 'transition_post_status', [ __CLASS__, 'post_status' ], 10, 3 );
		add_action( 'before_delete_post', static function ( $id ) {
			$p = get_post( $id );
			if ( $p && in_array( $p->post_type, self::types(), true ) ) {
				self::add( 'Definitief verwijderd', self::type_label( $p->post_type ) . ': ' . $p->post_title );
			}
		} );
		add_action( 'set_user_role', static function ( $uid, $role, $old ) {
			if ( $old ) {
				$u = get_userdata( $uid );
				self::add( 'Rol gewijzigd', ( $u ? $u->display_name : '#' . $uid ) . ': ' . implode( ', ', (array) $old ) . ' → ' . $role );
			}
		}, 10, 3 );
		add_action( 'delete_user', static function ( $uid ) {
			$u = get_userdata( $uid );
			self::add( 'Account verwijderd', $u ? $u->display_name : '#' . $uid );
		} );
		add_action( 'activated_plugin', static fn( $p ) => self::add( 'Plugin geactiveerd', $p ) );
		add_action( 'deactivated_plugin', static fn( $p ) => self::add( 'Plugin gedeactiveerd', $p ) );
	}

	private static function types(): array {
		return [ 'post', 'page', 'nexr_booklet', 'nexr_portal_item', 'nexr_training', 'nexr_product', 'nexr_person', 'nexr_testimonial' ];
	}

	private static function type_label( string $type ): string {
		$o = get_post_type_object( $type );
		return $o ? $o->labels->singular_name : $type;
	}

	public static function post_status( string $new, string $old, WP_Post $post ): void {
		if ( $new === $old || ! in_array( $post->post_type, self::types(), true ) || 'auto-draft' === $new || wp_is_post_revision( $post ) || ! is_user_logged_in() ) {
			return;
		}
		$labels = [ 'publish' => 'Gepubliceerd', 'draft' => 'Teruggezet naar concept', 'trash' => 'In de prullenbak', 'future' => 'Ingepland', 'pending' => 'Ter review', 'private' => 'Privé gemaakt' ];
		if ( 'auto-draft' === $old && 'draft' === $new ) {
			$labels['draft'] = 'Concept aangemaakt';
		}
		self::add( $labels[ $new ] ?? 'Status: ' . $new, self::type_label( $post->post_type ) . ': ' . ( $post->post_title ?: '(zonder titel)' ) );
	}

	public static function add( string $action, string $detail = '' ): void {
		$user = wp_get_current_user();
		if ( ! $user->exists() || in_array( Nexr_Portal::ROLE, (array) $user->roles, true ) ) {
			return; // Alleen medewerkers.
		}
		$log   = (array) get_option( self::OPTION, [] );
		array_unshift( $log, [ 't' => time(), 'u' => (int) $user->ID, 'a' => mb_substr( $action, 0, 80 ), 'd' => mb_substr( $detail, 0, 200 ) ] );
		update_option( self::OPTION, array_slice( $log, 0, self::MAX ), false );
	}

	public static function entries( int $limit = 100 ): array {
		return array_slice( (array) get_option( self::OPTION, [] ), 0, $limit );
	}
}
