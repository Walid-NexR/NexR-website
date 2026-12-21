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
	 */
	public static function send( $to, string $subject, string $text, array $args = [] ): bool {
		$to      = array_values( array_filter( array_map( 'sanitize_email', (array) $to ) ) );
		$subject = wp_strip_all_tags( $subject );
		if ( empty( $to ) ) {
			return false;
		}
		$html = self::wrap_html( $subject, $text );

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

		self::log( $to, $subject, $text, 'send' === self::mode() ? ( $sent ? 'verstuurd' : 'mislukt' ) : 'alleen gelogd' );
		return 'log' === self::mode() ? true : $sent;
	}

	public static function notify_admins( string $subject, string $text, string $reply_to = '' ): void {
		$list = array_filter( array_map( 'trim', explode( ',', (string) nexr_setting( 'notify_emails', get_option( 'admin_email' ) ) ) ) );
		if ( $list ) {
			self::send( $list, $subject, $text, [ 'reply_to' => $reply_to ] );
		}
	}

	private static function wrap_html( string $subject, string $text ): string {
		$body = wpautop( make_clickable( esc_html( $text ) ) );
		return '<!doctype html><html lang="nl"><head><meta charset="utf-8"><title>' . esc_html( $subject ) . '</title></head>'
			. '<body style="margin:0;background:#F0F0F0;font-family:Arial,Helvetica,sans-serif;color:#000">'
			. '<div style="max-width:600px;margin:0 auto;background:#fff;padding:32px">'
			. '<p style="font-size:22px;font-weight:bold;margin:0 0 24px">NexR<span style="color:#E00D7C">®</span></p>'
			. '<div style="font-size:16px;line-height:1.6">' . $body . '</div>'
			. '<p style="font-size:13px;color:#404040;border-top:1px solid #D5D5D5;padding-top:16px;margin-top:32px">NexR · Hulsmaatstraat 60 · 7523 WG Enschede · nexr.nl</p>'
			. '</div></body></html>';
	}

	private static function log( array $to, string $subject, string $text, string $result ): void {
		$log   = get_option( self::LOG_OPTION, [] );
		$log   = is_array( $log ) ? $log : [];
		// Maak persoonlijke tokens onbruikbaar in de log.
		$clean = preg_replace( '/([?&](?:token|t|nexr_nl_token|key)=)[A-Za-z0-9_\-%]{8,}/', '$1•••', $text );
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
