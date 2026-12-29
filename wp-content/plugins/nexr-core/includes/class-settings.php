<?php
defined( 'ABSPATH' ) || exit;

/**
 * Instellingenpagina "Aanvragen › Instellingen".
 * Geheimen (API-sleutels, webhook-URL's) worden hier NIET opgeslagen; die horen in wp-config.php (zie docs/INTEGRATIES.md).
 */
class Nexr_Settings {

	const OPTION = 'nexr_settings';

	private static ?array $cache = null;

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 20 );
		add_action( 'admin_init', [ __CLASS__, 'register' ] );
		add_action( 'update_option_' . self::OPTION, static function () {
			self::$cache = null;
		} );
	}

	public static function defaults(): array {
		return [
			'mail_mode'                => 'log',   // log = niets versturen, alleen loggen. send = wp_mail().
			'notify_emails'            => get_option( 'admin_email' ),
			'from_name'                => 'NexR',
			'from_email'               => '',
			'retention_contact'        => 365,
			'retention_booklet'        => 90,
			'retention_partner'        => 365,
			'retention_assessment'     => 365,
			'retention_newsletter'     => 0,      // 0 = bewaren zolang de inschrijving loopt; uitgeschreven/onbevestigd wordt na 30 dagen opgeruimd.
			'retention_training'       => 0,      // Klantenportaal: bewaartermijn nog door NexR te bepalen (0 = niet automatisch verwijderen).
			'retention_merch'          => 0,
			'retention_portal_question' => 0,
			'booklet_link_days'        => 7,
			'booklet_max_downloads'    => 5,
			'booklet_show_link_on_thanks' => 0,
			'pi_assessment_url'        => 'https://assessment.predictiveindex.com/bo/03r/Terkennismaking',
			'booking_url'              => '',     // Online agenda (bijv. Microsoft Bookings); beheren bij NexR › Website-gegevens.
			'page_privacy'             => 0,
			'page_thanks_contact'      => 0,
			'page_thanks_booklet'      => 0,
			'page_thanks_partner'      => 0,
			'page_thanks_assessment'   => 0,
			'page_thanks_newsletter'   => 0,
			'page_newsletter_confirmed' => 0,
		];
	}

	public static function get_all(): array {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, [] );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : [], self::defaults() );
		}
		return self::$cache;
	}

	public static function update( array $values ): void {
		$all = array_merge( self::get_all(), $values );
		update_option( self::OPTION, $all );
		self::$cache = null;
	}

	public static function menu(): void {
		add_submenu_page(
			'edit.php?post_type=nexr_submission',
			'Instellingen aanvragen',
			'Instellingen',
			'manage_options',
			'nexr-settings',
			[ __CLASS__, 'render' ]
		);
	}

	public static function register(): void {
		register_setting( 'nexr_settings_group', self::OPTION, [
			'type'              => 'array',
			'sanitize_callback' => [ __CLASS__, 'sanitize' ],
		] );
	}

	public static function sanitize( $input ): array {
		$d   = self::defaults();
		$out = self::get_all();
		if ( ! is_array( $input ) ) {
			return $out;
		}
		$out['mail_mode']     = ( isset( $input['mail_mode'] ) && 'send' === $input['mail_mode'] ) ? 'send' : 'log';
		$emails               = array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', (string) ( $input['notify_emails'] ?? '' ) ) ) ) );
		$out['notify_emails'] = implode( ', ', $emails );
		$out['from_name']     = sanitize_text_field( $input['from_name'] ?? $d['from_name'] );
		$out['from_email']    = sanitize_email( $input['from_email'] ?? '' );
		foreach ( [ 'contact', 'booklet', 'partner', 'assessment', 'newsletter', 'training', 'merch', 'portal_question' ] as $t ) {
			$out[ 'retention_' . $t ] = max( 0, min( 3650, (int) ( $input[ 'retention_' . $t ] ?? $d[ 'retention_' . $t ] ) ) );
		}
		$out['booklet_link_days']           = max( 1, min( 60, (int) ( $input['booklet_link_days'] ?? 7 ) ) );
		$out['booklet_max_downloads']       = max( 1, min( 50, (int) ( $input['booklet_max_downloads'] ?? 5 ) ) );
		$out['booklet_show_link_on_thanks'] = empty( $input['booklet_show_link_on_thanks'] ) ? 0 : 1;
		$url                                = esc_url_raw( $input['pi_assessment_url'] ?? '' );
		$out['pi_assessment_url']           = $url ?: $d['pi_assessment_url'];
		if ( isset( $input['booking_url'] ) ) { // Staat niet in dit formulier; behoud anders de opgeslagen waarde.
			$out['booking_url'] = Nexr_Booking::clean_url( (string) $input['booking_url'] );
		}
		foreach ( array_keys( $d ) as $k ) {
			if ( str_starts_with( $k, 'page_' ) ) {
				$out[ $k ] = absint( $input[ $k ] ?? 0 );
			}
		}
		return $out;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = self::get_all();
		$name  = self::OPTION;
		$pages = get_pages( [ 'post_status' => [ 'publish', 'draft', 'private' ] ] );
		$page_select = static function ( string $key ) use ( $s, $name, $pages ) {
			printf( '<select name="%s[%s]" id="%s"><option value="0">— Kies een pagina —</option>', esc_attr( $name ), esc_attr( $key ), esc_attr( $key ) );
			foreach ( $pages as $p ) {
				printf( '<option value="%d" %s>%s</option>', (int) $p->ID, selected( (int) $s[ $key ], (int) $p->ID, false ), esc_html( $p->post_title ) );
			}
			echo '</select>';
		};
		$labels = Nexr_Forms::definitions();
		?>
		<div class="wrap nexr-admin">
			<h1>Instellingen aanvragen</h1>
			<?php if ( nexr_is_local() ) : ?>
				<div class="notice notice-info"><p><strong>Lokale omgeving.</strong> Ook in de stand "Versturen" vangt LocalWP alle e-mail af in Mailpit (Local › site › Tools › Mailpit). Er gaat niets naar echte ontvangers.</p></div>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'nexr_settings_group' ); ?>
				<h2>E-mail</h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row">E-mailmodus</th><td>
						<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[mail_mode]" value="log" <?php checked( $s['mail_mode'], 'log' ); ?>> Testmodus: niet versturen, alleen loggen (zie Aanvragen › Mail-log)</label><br>
						<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[mail_mode]" value="send" <?php checked( $s['mail_mode'], 'send' ); ?>> Versturen via WordPress (wp_mail)</label>
						<p class="description">Zet pas op "Versturen" als de live-site een betrouwbare mailroute heeft (bijv. SMTP via Microsoft 365).</p>
					</td></tr>
					<tr><th scope="row"><label for="notify_emails">Meldingen nieuwe aanvragen naar</label></th><td><input class="regular-text" type="text" id="notify_emails" name="<?php echo esc_attr( $name ); ?>[notify_emails]" value="<?php echo esc_attr( $s['notify_emails'] ); ?>"><p class="description">Eén of meer adressen, gescheiden door komma's.</p></td></tr>
					<tr><th scope="row"><label for="from_name">Afzendernaam</label></th><td><input class="regular-text" type="text" id="from_name" name="<?php echo esc_attr( $name ); ?>[from_name]" value="<?php echo esc_attr( $s['from_name'] ); ?>"></td></tr>
					<tr><th scope="row"><label for="from_email">Afzenderadres</label></th><td><input class="regular-text" type="email" id="from_email" name="<?php echo esc_attr( $name ); ?>[from_email]" value="<?php echo esc_attr( $s['from_email'] ); ?>"><p class="description">Leeg = standaard van WordPress.</p></td></tr>
				</table>

				<h2>Bewaartermijnen (dagen)</h2>
				<p>Aanvragen ouder dan deze termijn worden dagelijks automatisch en definitief verwijderd. 0 = niet automatisch verwijderen.</p>
				<table class="form-table" role="presentation">
					<?php foreach ( [ 'contact', 'booklet', 'partner', 'assessment', 'newsletter', 'training', 'merch', 'portal_question' ] as $t ) : ?>
						<tr><th scope="row"><label for="retention_<?php echo esc_attr( $t ); ?>"><?php echo esc_html( $labels[ $t ]['label'] ?? $t ); ?></label></th>
						<td><input type="number" min="0" max="3650" id="retention_<?php echo esc_attr( $t ); ?>" name="<?php echo esc_attr( $name ); ?>[retention_<?php echo esc_attr( $t ); ?>]" value="<?php echo esc_attr( (string) $s[ 'retention_' . $t ] ); ?>" class="small-text">
						<?php if ( 'newsletter' === $t ) : ?><span class="description">Onbevestigde en uitgeschreven inschrijvingen worden altijd na 30 dagen verwijderd.</span><?php endif; ?>
						</td></tr>
					<?php endforeach; ?>
				</table>

				<h2>Boekjes</h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="booklet_link_days">Downloadlink geldig (dagen)</label></th><td><input type="number" min="1" max="60" id="booklet_link_days" name="<?php echo esc_attr( $name ); ?>[booklet_link_days]" value="<?php echo esc_attr( (string) $s['booklet_link_days'] ); ?>" class="small-text"></td></tr>
					<tr><th scope="row"><label for="booklet_max_downloads">Maximaal aantal downloads per link</label></th><td><input type="number" min="1" max="50" id="booklet_max_downloads" name="<?php echo esc_attr( $name ); ?>[booklet_max_downloads]" value="<?php echo esc_attr( (string) $s['booklet_max_downloads'] ); ?>" class="small-text"></td></tr>
					<tr><th scope="row">Link ook op bedankpagina</th><td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[booklet_show_link_on_thanks]" value="1" <?php checked( $s['booklet_show_link_on_thanks'], 1 ); ?>> Toon de persoonlijke downloadlink direct na aanvragen (naast de e-mail)</label><p class="description">In testmodus wordt de link altijd getoond, omdat er dan geen e-mail wordt verstuurd.</p></td></tr>
				</table>

				<h2>The Predictive Index</h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="pi_assessment_url">Link naar de vragenlijst van The Predictive Index®</label></th><td><input class="large-text" type="url" id="pi_assessment_url" name="<?php echo esc_attr( $name ); ?>[pi_assessment_url]" value="<?php echo esc_attr( $s['pi_assessment_url'] ); ?>"><p class="description">Overgenomen van de huidige site (knop "Probeer de vragenlijst").</p></td></tr>
				</table>

				<h2>Pagina's</h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="page_privacy">Privacyverklaring</label></th><td><?php $page_select( 'page_privacy' ); ?></td></tr>
					<?php foreach ( [ 'contact', 'booklet', 'partner', 'assessment', 'newsletter' ] as $t ) : ?>
						<tr><th scope="row"><label for="page_thanks_<?php echo esc_attr( $t ); ?>">Bedankpagina <?php echo esc_html( strtolower( $labels[ $t ]['label'] ?? $t ) ); ?></label></th><td><?php $page_select( 'page_thanks_' . $t ); ?></td></tr>
					<?php endforeach; ?>
					<tr><th scope="row"><label for="page_newsletter_confirmed">Nieuwsbrief bevestigd</label></th><td><?php $page_select( 'page_newsletter_confirmed' ); ?></td></tr>
				</table>

				<h2>Integraties</h2>
				<?php Nexr_Integrations::render_status(); ?>
				<?php submit_button( 'Instellingen opslaan' ); ?>
			</form>
		</div>
		<?php
	}
}
