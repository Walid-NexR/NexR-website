<?php
defined( 'ABSPATH' ) || exit;

/**
 * Nieuwsbrief met dubbele opt-in, los van de andere formulieren.
 * Inschrijvingen staan als aanvraag van het type "newsletter" in WordPress.
 * Na bevestiging vuurt 'nexr/newsletter_confirmed', het koppelpunt voor Mailchimp of Cirqll (zie Nexr_Integrations).
 */
class Nexr_Newsletter {

	public static function init(): void {
		add_action( 'template_redirect', [ __CLASS__, 'handle_links' ], 1 );
	}

	public static function find_by_email( string $email ): int {
		$ids = get_posts( [
			'post_type'      => 'nexr_submission',
			'post_status'    => 'private',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => [ // phpcs:ignore
				[ 'key' => 'nexr_type', 'value' => 'newsletter' ],
				[ 'key' => 'nexr_email', 'value' => strtolower( $email ) ],
			],
		] );
		return $ids ? (int) $ids[0] : 0;
	}

	/** @return string pending|already|error */
	public static function subscribe( string $email, string $first_name, string $source ): string {
		$email = strtolower( sanitize_email( $email ) );
		if ( ! is_email( $email ) ) {
			return 'error';
		}
		$id = self::find_by_email( $email );
		if ( $id && 'confirmed' === get_post_meta( $id, 'nexr_status', true ) ) {
			return 'already';
		}
		if ( ! $id ) {
			$id = Nexr_Forms::create_submission( 'newsletter', [ 'voornaam' => $first_name, 'bron' => $source ], $email, $first_name, [
				[ 'text' => 'Ja, ik wil de nieuwsbrief van NexR ontvangen. Uitschrijven kan altijd.', 'time' => time() ],
			] );
			if ( ! $id ) {
				return 'error';
			}
		} else {
			update_post_meta( $id, 'nexr_status', 'unconfirmed' );
		}

		$token = bin2hex( random_bytes( 24 ) );
		update_post_meta( $id, 'nexr_nl_confirm_hash', hash( 'sha256', $token ) );
		update_post_meta( $id, 'nexr_nl_confirm_expires', time() + 7 * DAY_IN_SECONDS );

		$link = add_query_arg( [ 'nexr_nl' => 'confirm', 't' => $token ], home_url( '/' ) );
		$hi   = $first_name ? 'Hoi ' . $first_name . ',' : 'Hoi,';
		Nexr_Mailer::send(
			$email,
			'Bevestig je inschrijving voor de nieuwsbrief van NexR',
			"{$hi}\n\nJe hebt je aangemeld voor de nieuwsbrief van NexR. Klik op de link hieronder om je inschrijving te bevestigen:\n\n{$link}\n\nHeb je je niet aangemeld? Dan hoef je niets te doen; zonder bevestiging ontvang je niets en verwijderen we je gegevens automatisch.\n\nTeam NexR"
		);
		return 'pending';
	}

	public static function handle_links(): void {
		if ( empty( $_GET['nexr_nl'] ) || empty( $_GET['t'] ) ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_GET['nexr_nl'] ) );
		$token  = preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_GET['t'] ) );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );

		$meta = 'confirm' === $action ? 'nexr_nl_confirm_hash' : ( 'unsubscribe' === $action ? 'nexr_nl_unsub_hash' : '' );
		if ( ! $meta || strlen( $token ) !== 48 ) {
			return;
		}
		$ids = get_posts( [
			'post_type'      => 'nexr_submission',
			'post_status'    => 'private',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => $meta, // phpcs:ignore
			'meta_value'     => hash( 'sha256', $token ), // phpcs:ignore
		] );
		$target = nexr_page_url( 'page_newsletter_confirmed', home_url( '/' ) );
		if ( ! $ids ) {
			wp_safe_redirect( add_query_arg( 'nx_nl', 'invalid', $target ) );
			exit;
		}
		$id = (int) $ids[0];

		if ( 'confirm' === $action ) {
			if ( time() > (int) get_post_meta( $id, 'nexr_nl_confirm_expires', true ) ) {
				wp_safe_redirect( add_query_arg( 'nx_nl', 'expired', $target ) );
				exit;
			}
			delete_post_meta( $id, 'nexr_nl_confirm_hash' );
			delete_post_meta( $id, 'nexr_nl_confirm_expires' );
			update_post_meta( $id, 'nexr_status', 'confirmed' );
			update_post_meta( $id, 'nexr_nl_confirmed_at', time() );
			$unsub = bin2hex( random_bytes( 24 ) );
			update_post_meta( $id, 'nexr_nl_unsub_hash', hash( 'sha256', $unsub ) );

			$email = (string) get_post_meta( $id, 'nexr_email', true );
			$name  = (string) get_post_meta( $id, 'nexr_name', true );
			$link  = add_query_arg( [ 'nexr_nl' => 'unsubscribe', 't' => $unsub ], home_url( '/' ) );
			Nexr_Mailer::send(
				$email,
				'Je bent ingeschreven voor de nieuwsbrief van NexR',
				( $name ? "Hoi {$name},\n\n" : "Hoi,\n\n" ) . "Bedankt voor je bevestiging. Je bent nu ingeschreven voor de nieuwsbrief van NexR.\n\nWil je je later uitschrijven? Dat kan altijd via de link onderaan elke nieuwsbrief, of via deze link:\n{$link}\n\nTeam NexR"
			);
			do_action( 'nexr/newsletter_confirmed', $id, $email, $name );
			wp_safe_redirect( add_query_arg( 'nx_nl', 'confirmed', $target ) );
			exit;
		}

		// Uitschrijven.
		update_post_meta( $id, 'nexr_status', 'unsubscribed' );
		update_post_meta( $id, 'nexr_nl_unsubscribed_at', time() );
		delete_post_meta( $id, 'nexr_nl_unsub_hash' );
		do_action( 'nexr/newsletter_unsubscribed', $id, (string) get_post_meta( $id, 'nexr_email', true ) );
		wp_safe_redirect( add_query_arg( 'nx_nl', 'unsubscribed', $target ) );
		exit;
	}
}
