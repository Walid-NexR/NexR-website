<?php
defined( 'ABSPATH' ) || exit;

/**
 * Vormgeving van alle e-mails: zwarte kop, tekstblok, handtekening met logo en voettekst.
 *
 * De teksten zijn gewone tekst met een paar eenvoudige tekens, zodat NexR ze zelf kan aanpassen:
 *   ## Kop                      tussenkop
 *   1. Tekst  /  - Tekst        genummerde lijst / opsomming
 *   > Label: waarde             regel in een grijs overzichtsblok (leeg veld = regel vervalt)
 *   [knop: Tekst | {link}]      knop
 *   **Tekst**                   vet
 *
 * Ingevulde velden (namen, antwoorden) worden pas na de opmaak ingevoegd en altijd ge-escaped.
 * Een bezoeker kan via een formulierveld dus geen knop of link in een NexR-mail zetten.
 */
class Nexr_Mail_Layout {

	const SIGNATURE = 'nexr_email_signature';

	const PINK      = '#E00D7C';
	const PINK_TEXT = '#B80A66'; // Roze voor tekst op wit (contrast 6:1), zelfde als op de site.
	const FONT      = "'Plus Jakarta Sans','Segoe UI',Arial,Helvetica,sans-serif";

	/** Velden met een webadres dat de site zelf maakt: die worden een klikbare link. */
	const URL_VARS = [ 'link', 'portaal', 'uitschrijflink', 'website', 'kennisbank', 'contactpagina' ];

	/* ---------------------------------------------------------------------
	 * Gegevens
	 * ------------------------------------------------------------------- */

	private static function mod( string $key, string $fallback = '' ): string {
		$value = function_exists( 'nexr_mod' ) ? nexr_mod( $key ) : (string) get_theme_mod( $key, '' );
		return $value ?: $fallback;
	}

	public static function contact_email(): string {
		return self::mod( 'nexr_email', 'info@nexr.nl' );
	}

	/** Velden die in elke e-mail gebruikt kunnen worden. */
	public static function global_vars(): array {
		$blog = (int) get_option( 'page_for_posts' );
		return [
			'telefoon'      => str_replace( ' ', "\u{00A0}", self::mod( 'nexr_phone', '085 130 79 56' ) ), // Nummer niet afbreken.
			'email'         => self::contact_email(),
			'website'       => home_url( '/' ),
			'kennisbank'    => $blog ? (string) get_permalink( $blog ) : home_url( '/' ),
			'contactpagina' => home_url( '/contact/' ),
			'portaal'       => Nexr_Portal::url(),
		];
	}

	public static function signature_defaults(): array {
		return [
			'groet' => 'Hartelijke groet,',
			'naam'  => 'Team NexR',
			'regel' => self::mod( 'nexr_footer_tagline', 'Mensen, teams en organisaties in staat stellen om continu te presteren en te groeien.' ),
		];
	}

	public static function signature(): array {
		$saved = get_option( self::SIGNATURE, [] );
		return array_merge( self::signature_defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::signature_defaults() ) : [] );
	}

	/* ---------------------------------------------------------------------
	 * Tekst naar HTML
	 * ------------------------------------------------------------------- */

	/** Eerder opgeslagen teksten eindigen met de groet; die staat nu in de handtekening. */
	private static function normalize( string $text ): string {
		$text = str_replace( [ "\r\n", "\r" ], "\n", $text );
		return trim( (string) preg_replace( '/\n+(?:(?:Hartelijke|Met vriendelijke) groet(?:en)?,?\s*\n)?\s*Team NexR\s*$/u', '', $text ) );
	}

	/** Regels in het overzichtsblok zonder ingevulde waarde vervallen; "Hoi ," wordt "Hoi,". */
	private static function drop_empty( string $text, array $vars ): string {
		$lines = array_filter( explode( "\n", $text ), static function ( $line ) use ( $vars ) {
			if ( ! str_starts_with( $line, '> ' ) || ! preg_match_all( '/\{(\w+)\}/', $line, $m ) ) {
				return true;
			}
			foreach ( $m[1] as $name ) {
				if ( '' !== trim( (string) ( $vars[ $name ] ?? '' ) ) ) {
					return true;
				}
			}
			return false;
		} );
		$text = implode( "\n", $lines );
		return '' === trim( (string) ( $vars['voornaam'] ?? '' ) ) ? str_replace( ' {voornaam}', '', $text ) : $text;
	}

	public static function to_html( string $text, array $vars = [] ): string {
		$text = self::drop_empty( self::normalize( $text ), $vars );
		$map  = [];
		foreach ( $vars as $k => $v ) {
			$v = trim( (string) $v );
			if ( in_array( $k, self::URL_VARS, true ) ) {
				$map[ '{' . $k . '}' ] = self::link( $v, $v );
			} elseif ( 'antwoord' === $k ) {
				// Geschreven door een NexR-medewerker: webadressen mogen klikbaar zijn.
				$map[ '{' . $k . '}' ] = nl2br( self::style_links( make_clickable( esc_html( $v ) ) ), false );
			} else {
				$map[ '{' . $k . '}' ] = nl2br( esc_html( $v ), false );
			}
		}

		$out = '';
		foreach ( self::blocks( $text ) as [ $type, $lines ] ) {
			switch ( $type ) {
				case 'button':
					$out .= self::button( $lines[0], $lines[1], $vars );
					break;
				case 'heading':
					$out .= '<h2 style="margin:32px 0 12px;font-size:19px;line-height:1.3;font-weight:800;color:#000">' . strtr( self::inline( $lines[0] ), $map ) . '</h2>';
					break;
				case 'ol':
				case 'ul':
					$out .= '<' . $type . ' style="margin:0 0 20px;padding:0 0 0 24px">';
					foreach ( $lines as $line ) {
						$out .= '<li style="margin:0 0 8px;padding-left:4px">' . strtr( self::inline( $line ), $map ) . '</li>';
					}
					$out .= '</' . $type . '>';
					break;
				case 'panel':
					$rows = array_map( static function ( $line ) use ( $map ) {
						$html = preg_replace( '/^([^:{}]{1,40}):\s+/u', '<strong style="color:#000">$1:</strong> ', self::inline( $line ) );
						return strtr( (string) $html, $map );
					}, $lines );
					$out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 24px"><tr>'
						. '<td width="4" bgcolor="' . self::PINK . '" style="width:4px;background:' . self::PINK . ';font-size:0;line-height:0">&nbsp;</td>'
						. '<td bgcolor="#F5F5F5" style="padding:16px 20px;background:#F5F5F5;font-size:16px;line-height:1.75">' . implode( '<br>', $rows ) . '</td></tr></table>';
					break;
				default:
					$out .= '<p style="margin:0 0 18px">' . strtr( implode( '<br>', array_map( [ __CLASS__, 'inline' ], $lines ) ), $map ) . '</p>';
			}
		}
		return $out;
	}

	/** Leesbare platte tekst (voor de mail-log). */
	public static function to_text( string $text, array $vars = [] ): string {
		$text = self::drop_empty( self::normalize( $text ), $vars );
		$text = (string) preg_replace( '/^\[knop:\s*(.+?)\s*\|\s*(.+?)\s*\]$/mu', '$1: $2', $text );
		$text = (string) preg_replace( '/^(?:## |> )/m', '', $text );
		$map  = [];
		foreach ( $vars as $k => $v ) {
			$map[ '{' . $k . '}' ] = (string) $v;
		}
		return strtr( str_replace( '**', '', $text ), $map );
	}

	/** @return array<int,array{0:string,1:string[]}> */
	private static function blocks( string $text ): array {
		$blocks = [];
		$open   = '';
		foreach ( explode( "\n", $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				$open = '';
				continue;
			}
			if ( preg_match( '/^\[knop:\s*(.+?)\s*\|\s*(.+?)\s*\]$/u', $line, $m ) ) {
				$blocks[] = [ 'button', [ $m[1], $m[2] ] ];
				$open     = '';
				continue;
			}
			if ( preg_match( '/^##\s+(.+)$/u', $line, $m ) ) {
				$blocks[] = [ 'heading', [ $m[1] ] ];
				$open     = '';
				continue;
			}
			if ( preg_match( '/^>\s+(.+)$/u', $line, $m ) ) {
				$type = 'panel';
			} elseif ( preg_match( '/^\d+\.\s+(.+)$/u', $line, $m ) ) {
				$type = 'ol';
			} elseif ( preg_match( '/^-\s+(.+)$/u', $line, $m ) ) {
				$type = 'ul';
			} else {
				$type = 'p';
				$m    = [ 1 => $line ];
			}
			if ( $open === $type ) {
				$blocks[ count( $blocks ) - 1 ][1][] = $m[1];
			} else {
				$blocks[] = [ $type, [ $m[1] ] ];
				$open     = $type;
			}
		}
		return $blocks;
	}

	/** Vaste tekst van NexR: escapen, webadressen klikbaar, **vet**. Velden worden hierna pas ingevuld. */
	private static function inline( string $text ): string {
		$html = self::style_links( make_clickable( esc_html( $text ) ) );
		return (string) preg_replace( '/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $html );
	}

	private static function style_links( string $html ): string {
		return str_replace( '<a href=', '<a style="color:' . self::PINK_TEXT . ';word-break:break-word" href=', $html );
	}

	private static function link( string $url, string $label ): string {
		return '<a href="' . esc_url( $url ) . '" style="color:' . self::PINK_TEXT . ';word-break:break-word">' . esc_html( $label ) . '</a>';
	}

	private static function button( string $label, string $target, array $vars ): string {
		$map = [];
		foreach ( array_intersect_key( $vars, array_flip( self::URL_VARS ) ) as $k => $v ) {
			$map[ '{' . $k . '}' ] = (string) $v;
		}
		$url = esc_url( strtr( $target, $map ), [ 'http', 'https', 'mailto', 'tel' ] );
		if ( ! $url ) {
			return '';
		}
		$html = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 24px"><tr><td bgcolor="' . self::PINK . '" style="border-radius:999px;background:' . self::PINK . '">'
			. '<a href="' . $url . '" style="display:inline-block;padding:14px 28px;border-radius:999px;font-size:16px;line-height:1.2;font-weight:700;color:#ffffff;text-decoration:none">' . esc_html( $label ) . '</a></td></tr></table>';
		if ( '{link}' === $target ) {
			$html .= '<p style="margin:-8px 0 24px;font-size:13px;line-height:1.5;color:#595959">Werkt de knop niet? Kopieer dan deze link naar je browser:<br>' . self::link( strtr( $target, $map ), strtr( $target, $map ) ) . '</p>';
		}
		return $html;
	}

	/* ---------------------------------------------------------------------
	 * De hele e-mail
	 * ------------------------------------------------------------------- */

	/** @param array{subject:string,heading?:string,eyebrow?:string,reason?:string,signature?:bool} $args */
	public static function page( string $body_html, array $args ): string {
		$heading = ( $args['heading'] ?? '' ) ?: $args['subject'];
		$eyebrow = ( $args['eyebrow'] ?? '' ) ?: 'NexR';
		$img     = NEXR_CORE_URL . 'assets/mail/';

		// Voorbeeldregel in de mailbox: de eerste alinea na de aanhef.
		$preview = '';
		if ( preg_match_all( '#<p [^>]*>(.*?)</p>#s', $body_html, $m ) ) {
			foreach ( $m[1] as $p ) {
				$p = trim( wp_strip_all_tags( str_replace( '<br>', ' ', $p ) ) );
				if ( $p && ! preg_match( '/^Hoi\b.{0,90},$/u', $p ) ) {
					$preview = wp_html_excerpt( $p, 130, '…' );
					break;
				}
			}
		}

		return '<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light">'
			. '<title>' . esc_html( $args['subject'] ) . '</title>'
			. '<style>@media only screen and (max-width:600px){.nx-pad{padding-left:24px!important;padding-right:24px!important}.nx-h1{font-size:25px!important}}</style>'
			. '<!--[if mso]><style>*{font-family:Arial,sans-serif!important}</style><![endif]--></head>'
			. '<body style="margin:0;padding:0;background:#F0F0F0;font-family:' . self::FONT . ';color:#111111">'
			. '<div style="display:none;max-height:0;overflow:hidden;opacity:0">' . $preview . '</div>'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F0F0F0" style="background:#F0F0F0"><tr><td align="center" style="padding:24px 12px">'
			. '<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;border-radius:18px;overflow:hidden;background:#ffffff">'
			// Kop.
			. '<tr><td class="nx-pad" bgcolor="#000000" style="padding:32px 40px;background:#000000;font-family:' . self::FONT . '">'
			. '<p style="margin:0 0 12px;font-size:14px;line-height:18px;font-weight:700;color:#ffffff"><img src="' . esc_url( $img . 'pijl.png' ) . '" width="18" height="18" alt="" style="border:0;vertical-align:middle"> &nbsp;' . esc_html( $eyebrow ) . '</p>'
			. '<h1 class="nx-h1" style="margin:0;font-size:30px;line-height:1.18;font-weight:800;letter-spacing:-.5px;color:#ffffff">' . esc_html( $heading ) . '</h1></td></tr>'
			// Tekst.
			. '<tr><td class="nx-pad" bgcolor="#ffffff" style="padding:36px 40px 16px;background:#ffffff;font-family:' . self::FONT . ';font-size:16px;line-height:1.65;color:#111111">' . $body_html . '</td></tr>'
			. ( ( $args['signature'] ?? true ) ? self::signature_html( $img ) : '' )
			. '</table>'
			// Voettekst.
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px"><tr><td class="nx-pad" style="padding:20px 40px;font-family:' . self::FONT . ';font-size:12px;line-height:1.6;color:#595959">'
			. ( ! empty( $args['reason'] ) ? esc_html( $args['reason'] ) . '<br>' : '' )
			. '<a href="' . esc_url( nexr_page_url( 'page_privacy' ) ) . '" style="color:#595959">Privacyverklaring</a></td></tr></table>'
			. '<!--[if mso]></td></tr></table><![endif]--></td></tr></table></body></html>';
	}

	private static function signature_html( string $img ): string {
		$s     = self::signature();
		$phone = self::mod( 'nexr_phone', '085 130 79 56' );
		$email = self::contact_email();
		$a     = static fn( string $url, string $label ) => '<a href="' . esc_url( $url ) . '" style="color:#111111;text-decoration:none">' . esc_html( $label ) . '</a>';
		$sep   = ' <span style="color:' . self::PINK . '">&nbsp;|&nbsp;</span> ';

		$social = [];
		foreach ( [
			'LinkedIn'  => get_theme_mod( 'nexr_linkedin', 'https://www.linkedin.com/company/nexr%C2%AE/' ),
			'Instagram' => get_theme_mod( 'nexr_instagram', 'https://www.instagram.com/nexr.bv/' ),
			'Facebook'  => get_theme_mod( 'nexr_facebook', 'https://www.facebook.com/connectnexr/' ),
		] as $name => $url ) {
			if ( $url ) {
				$social[] = '<a href="' . esc_url( $url ) . '" style="color:' . self::PINK_TEXT . '">' . $name . '</a>';
			}
		}

		return '<tr><td class="nx-pad" bgcolor="#ffffff" style="padding:8px 40px 36px;background:#ffffff;font-family:' . self::FONT . ';font-size:14px;line-height:1.7;color:#111111">'
			. '<p style="margin:0 0 20px;font-size:16px;line-height:1.6">' . esc_html( $s['groet'] ) . '<br><strong>' . esc_html( $s['naam'] ) . '</strong></p>'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-top:1px solid #D5D5D5;padding-top:24px;font-family:' . self::FONT . ';font-size:14px;line-height:1.7;color:#111111">'
			. '<a href="https://nexr.nl/" style="text-decoration:none;color:' . self::PINK . '"><img src="' . esc_url( $img . 'nexr-logo.gif' ) . '" width="170" height="44" alt="NexR" style="display:block;border:0;font-size:26px;font-weight:800;color:' . self::PINK . '"></a>'
			. ( $s['regel'] ? '<p style="margin:14px 0 0;color:#404040">' . esc_html( $s['regel'] ) . '</p>' : '' )
			. '<p style="margin:14px 0 0">' . $a( 'tel:' . preg_replace( '/[^0-9+]/', '', $phone ), $phone ) . $sep . $a( 'mailto:' . $email, $email ) . $sep . $a( 'https://nexr.nl/', 'nexr.nl' )
			. '<br>' . esc_html( self::mod( 'nexr_street', 'Hulsmaatstraat 60' ) . ', ' . self::mod( 'nexr_postcode', '7523 WG' ) . ' ' . self::mod( 'nexr_city', 'Enschede' ) ) . '</p>'
			. ( $social ? '<p style="margin:10px 0 0">' . implode( ' &nbsp; ', $social ) . '</p>' : '' )
			. '</td></tr></table></td></tr>';
	}
}
