<?php
defined( 'ABSPATH' ) || exit;

/**
 * Centrale mailer.
 * - Modus "log" (standaard): er wordt NIETS verstuurd; het bericht komt in de mail-log (Aanvragen › Mail-log)
 *   met gemaskeerde ontvanger. Zo kan lokaal en op staging veilig getest worden.
 * - Modus "send": wp_mail(). Koppel op de live-site een SMTP-plugin (bijv. Microsoft 365) voor betrouwbare aflevering.
 * Persoonlijke downloadlinks worden in de log afgekort, zodat de log geen bruikbare links bevat.
 */
class Nexr_Mailer {

	const LOG_OPTION = 'nexr_mail_log';
	const LOG_MAX    = 50;

	public static function mode(): string {
		return 'send' === nexr_setting( 'mail_mode', 'log' ) ? 'send' : 'log';
	}

	public static function is_test_mode(): bool {
		return 'log' === self::mode();
	}

	/**
	 * @param string|string[] $to
	 * @param string $text Platte tekst (voor de log). Zonder $args['html'] wordt hiervan ook de opgemaakte mail gemaakt.
	 */
	public static function send( $to, string $subject, string $text, array $args = [] ): bool {
		$to      = array_values( array_filter( array_map( 'sanitize_email', (array) $to ) ) );
		$subject = wp_strip_all_tags( $subject );
		if ( empty( $to ) ) {
			return false;
		}
		$html = $args['html'] ?? Nexr_Mail_Layout::page( Nexr_Mail_Layout::to_html( $text ), [ 'subject' => $subject, 'signature' => false ] + $args );

		$sent = false;
		if ( 'send' === self::mode() ) {
			$headers   = [ 'Content-Type: text/html; charset=UTF-8' ];
			$from_mail = nexr_setting( 'from_email', '' );
			if ( $from_mail ) {
				$headers[] = sprintf( 'From: %s <%s>', nexr_setting( 'from_name', 'NexR' ), $from_mail );
			}
			if ( ! empty( $args['reply_to'] ) && is_email( $args['reply_to'] ) ) {
				$headers[] = 'Reply-To: ' . $args['reply_to'];
			}
			$sent = (bool) wp_mail( $to, $subject, $html, $headers );
		}

		self::log( $to, $subject, isset( $args['html'] ) ? $text : Nexr_Mail_Layout::to_text( $text ), 'send' === self::mode() ? ( $sent ? 'verstuurd' : 'mislukt' ) : 'alleen gelogd' );
		return 'log' === self::mode() ? true : $sent;
	}

	public static function notify_admins( string $subject, string $text, string $reply_to = '' ): void {
		$list = array_filter( array_map( 'trim', explode( ',', (string) nexr_setting( 'notify_emails', get_option( 'admin_email' ) ) ) ) );
		if ( $list ) {
			self::send( $list, $subject, $text, [
				'reply_to' => $reply_to,
				'eyebrow'  => 'Melding van de website',
				'reason'   => 'Deze melding gaat naar het adres dat is ingesteld bij Aanvragen › Instellingen.',
			] );
		}
	}

	private static function log( array $to, string $subject, string $text, string $result ): void {
		$log   = get_option( self::LOG_OPTION, [] );
		$log   = is_array( $log ) ? $log : [];
		// Maak persoonlijke tokens onbruikbaar in de log.
		$clean = preg_replace( '/((?:[?&](?:token|t|nexr_nl_token|key)=|\/download\/))[A-Za-z0-9_\-%]{8,}/', '$1•••', $text );
		array_unshift( $log, [
			'time'    => time(),
			'to'      => implode( ', ', array_map( 'nexr_mask_email', $to ) ),
			'subject' => $subject,
			'excerpt' => wp_trim_words( (string) $clean, 60 ),
			'result'  => $result,
		] );
		update_option( self::LOG_OPTION, array_slice( $log, 0, self::LOG_MAX ), false );
	}

	public static function get_log(): array {
		$log = get_option( self::LOG_OPTION, [] );
		return is_array( $log ) ? $log : [];
	}

	public static function clear_log(): void {
		delete_option( self::LOG_OPTION );
	}
}
