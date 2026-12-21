<?php
defined( 'ABSPATH' ) || exit;

/**
 * Formulieren: definities, weergave, validatie en opslag als aanvraag.
 *
 * Beveiliging: nonce, honeypot, ondertekende tijdstempel (min. 3 seconden invultijd),
 * rate limiting op gehashte IP (IP wordt nergens opgeslagen), strikte sanitizing.
 * Privacy: alleen noodzakelijke velden verplicht; nieuwsbrief altijd apart en standaard uit.
 */
class Nexr_Forms {

	const ACTION      = 'nexr_submit';
	const MIN_SECONDS = 3;
	const RATE_LIMIT  = 6;   // inzendingen per 10 minuten per bezoeker

	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, [ __CLASS__, 'handle' ] );
		add_action( 'admin_post_nopriv_' . self::ACTION, [ __CLASS__, 'handle' ] );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'register_assets' ] );
	}

	public static function register_assets(): void {
		wp_register_style( 'nexr-forms', NEXR_CORE_URL . 'assets/forms.css', [], NEXR_CORE_VERSION );
		wp_register_script( 'nexr-forms', NEXR_CORE_URL . 'assets/forms.js', [], NEXR_CORE_VERSION, [ 'in_footer' => true, 'strategy' => 'defer' ] );
	}

	/** Alle formulieren. Filterbaar via 'nexr/form_definitions'. */
	public static function definitions(): array {
		$newsletter_optin = [
			'type'  => 'checkbox',
			'label' => 'Ja, stuur mij ook de nieuwsbrief van NexR. Uitschrijven kan altijd. (optioneel)',
			'help'  => 'Je ontvangt eerst een e-mail om je inschrijving te bevestigen.',
		];
		$defs = [
			'contact'    => [
				'label'    => 'Contact',
				'submit'   => 'Verstuur bericht',
				'intro'    => '',
				'thanks'   => 'page_thanks_contact',
				'fields'   => [
					'naam'        => [ 'type' => 'text', 'label' => 'Naam', 'required' => true, 'autocomplete' => 'name', 'max' => 120 ],
					'email'       => [ 'type' => 'email', 'label' => 'E-mailadres', 'required' => true, 'autocomplete' => 'email', 'max' => 190 ],
					'telefoon'    => [ 'type' => 'tel', 'label' => 'Telefoonnummer', 'autocomplete' => 'tel', 'max' => 40, 'help' => 'Alleen als je liever gebeld wordt.' ],
					'organisatie' => [ 'type' => 'text', 'label' => 'Organisatie', 'autocomplete' => 'organization', 'max' => 160 ],
					'onderwerp'   => [ 'type' => 'select', 'label' => 'Waar gaat je vraag over?', 'options' => [
						'Kennismaken'               => 'Kennismaken of een eerste gesprek',
						'The Predictive Index'      => 'The Predictive Index',
						'Coaching of training'      => 'Coaching of training',
						'Team- of organisatieadvies' => 'Team- of organisatieadvies',
						'Anders'                    => 'Iets anders',
					] ],
					'bericht'     => [ 'type' => 'textarea', 'label' => 'Je bericht', 'required' => true, 'max' => 3000 ],
					'voorkeur'    => [ 'type' => 'radio', 'label' => 'Hoe neem je het liefst contact op?', 'options' => [ 'E-mail' => 'Per e-mail', 'Telefoon' => 'Telefonisch' ], 'default' => 'E-mail' ],
					'nieuwsbrief' => $newsletter_optin,
				],
				'statuses' => self::default_statuses(),
			],
			'booklet'    => [
				'label'    => 'Boekje aanvragen',
				'submit'   => 'Stuur mij het boekje',
				'thanks'   => 'page_thanks_booklet',
				'fields'   => [
					'voornaam'    => [ 'type' => 'text', 'label' => 'Voornaam', 'autocomplete' => 'given-name', 'max' => 80, 'help' => 'Optioneel, zodat we je persoonlijk kunnen aanspreken.' ],
					'email'       => [ 'type' => 'email', 'label' => 'E-mailadres', 'required' => true, 'autocomplete' => 'email', 'max' => 190, 'help' => 'Hierheen sturen we je persoonlijke downloadlink.' ],
					'booklet'     => [ 'type' => 'booklet', 'label' => 'Welk boekje wil je ontvangen?', 'required' => true ],
					'nieuwsbrief' => $newsletter_optin,
				],
				'statuses' => [
					'new'         => 'Aangevraagd',
					'downloaded'  => 'Gedownload',
					'followed_up' => 'Opgevolgd',
					'archived'    => 'Gearchiveerd',
				],
			],
			'partner'    => [
				'label'    => 'Partner worden',
				'submit'   => 'Verstuur aanmelding',
				'thanks'   => 'page_thanks_partner',
				'fields'   => [
					'naam'        => [ 'type' => 'text', 'label' => 'Naam', 'required' => true, 'autocomplete' => 'name', 'max' => 120 ],
					'email'       => [ 'type' => 'email', 'label' => 'E-mailadres', 'required' => true, 'autocomplete' => 'email', 'max' => 190 ],
					'telefoon'    => [ 'type' => 'tel', 'label' => 'Telefoonnummer', 'autocomplete' => 'tel', 'max' => 40 ],
					'website'     => [ 'type' => 'url', 'label' => 'Website of LinkedIn-profiel', 'autocomplete' => 'url', 'max' => 300, 'placeholder' => 'https://' ],
					'expertise'   => [ 'type' => 'textarea', 'label' => 'Wat is je vakgebied en wat breng je mee?', 'required' => true, 'max' => 3000, 'help' => 'Bijvoorbeeld coaching, training, organisatieadvies of HR.' ],
					'motivatie'   => [ 'type' => 'textarea', 'label' => 'Waarom wil je partner van NexR worden?', 'max' => 3000 ],
					'pi'          => [ 'type' => 'radio', 'label' => 'Werk je al met The Predictive Index?', 'options' => [
						'Ja, als practitioner' => 'Ja, ik ben PI-practitioner',
						'Nee, wel interesse'   => 'Nee, maar ik heb wel interesse',
						'Nee'                  => 'Nee',
					] ],
				],
				'statuses' => [
					'new'       => 'Nieuw',
					'in_review' => 'In behandeling',
					'invited'   => 'Kennismaking gepland',
					'accepted'  => 'Partner geworden',
					'declined'  => 'Geen match',
					'archived'  => 'Gearchiveerd',
				],
			],
			'assessment' => [
				'label'    => 'Vragenlijst The Predictive Index®',
				'submit'   => 'Naar de vragenlijst',
				'thanks'   => 'page_thanks_assessment',
				'fields'   => [
					'voornaam'   => [ 'type' => 'text', 'label' => 'Voornaam', 'required' => true, 'autocomplete' => 'given-name', 'max' => 80 ],
					'achternaam' => [ 'type' => 'text', 'label' => 'Achternaam', 'autocomplete' => 'family-name', 'max' => 120 ],
					'email'      => [ 'type' => 'email', 'label' => 'E-mailadres', 'required' => true, 'autocomplete' => 'email', 'max' => 190 ],
					'telefoon'   => [ 'type' => 'tel', 'label' => 'Telefoonnummer', 'autocomplete' => 'tel', 'max' => 40 ],
					'toestemming' => [ 'type' => 'checkbox', 'label' => 'NexR mag contact met mij opnemen om de uitkomst van de vragenlijst toe te lichten.', 'required' => true ],
				],
				'statuses' => self::default_statuses(),
			],
			'newsletter' => [
				'label'    => 'Nieuwsbrief',
				'submit'   => 'Inschrijven',
				'thanks'   => 'page_thanks_newsletter',
				'fields'   => [
					'voornaam'    => [ 'type' => 'text', 'label' => 'Voornaam', 'autocomplete' => 'given-name', 'max' => 80 ],
					'email'       => [ 'type' => 'email', 'label' => 'E-mailadres', 'required' => true, 'autocomplete' => 'email', 'max' => 190 ],
					'toestemming' => [ 'type' => 'checkbox', 'label' => 'Ja, ik wil de nieuwsbrief van NexR ontvangen. Uitschrijven kan altijd.', 'required' => true ],
				],
				'statuses' => [
					'unconfirmed'  => 'Nog niet bevestigd',
					'confirmed'    => 'Ingeschreven',
					'unsubscribed' => 'Uitgeschreven',
				],
			],
		];
		return apply_filters( 'nexr/form_definitions', $defs );
	}

	public static function default_statuses(): array {
		return [
			'new'         => 'Nieuw',
			'in_progress' => 'In behandeling',
			'done'        => 'Afgehandeld',
			'archived'    => 'Gearchiveerd',
		];
	}

	public static function statuses( string $type ): array {
		$defs = self::definitions();
		return $defs[ $type ]['statuses'] ?? self::default_statuses();
	}

	/* ---------------------------------------------------------------------
	 * Weergave
	 * ------------------------------------------------------------------- */

	public static function render( string $type, array $args = [] ): string {
		$defs = self::definitions();
		if ( ! isset( $defs[ $type ] ) ) {
			return current_user_can( 'edit_posts' ) ? '<p><em>Onbekend formuliertype: ' . esc_html( $type ) . '</em></p>' : '';
		}
		wp_enqueue_style( 'nexr-forms' );
		wp_enqueue_script( 'nexr-forms' );

		$def      = $defs[ $type ];
		$form_id  = 'nexr-form-' . $type . ( empty( $args['id_suffix'] ) ? '' : '-' . sanitize_key( $args['id_suffix'] ) );
		$state    = self::read_error_state( $type );
		$errors   = $state['errors'] ?? [];
		$notice   = (string) ( $state['notice'] ?? '' );
		$old      = $state['old'] ?? [];
		$submit   = $args['submit'] ?? $def['submit'];
		$booklet  = isset( $args['booklet'] ) ? absint( $args['booklet'] ) : 0;
		$compact  = ! empty( $args['compact'] );
		$hide     = array_filter( array_map( 'trim', explode( ',', (string) ( $args['hide'] ?? '' ) ) ) );

		ob_start();
		?>
		<form id="<?php echo esc_attr( $form_id ); ?>" class="nx-form nx-form--<?php echo esc_attr( $type ); ?><?php echo $compact ? ' nx-form--compact' : ''; ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate data-nx-form>
			<div class="nx-form__summary" role="alert" aria-live="assertive" tabindex="-1" <?php echo ( $errors || $notice ) ? '' : 'hidden'; ?>>
				<?php if ( $notice ) : ?>
					<p class="nx-form__summary-title"><?php echo esc_html( $notice ); ?></p>
				<?php endif; ?>
				<?php if ( $errors ) : ?>
					<p class="nx-form__summary-title"><?php echo count( $errors ) > 1 ? 'Controleer de volgende velden:' : 'Controleer het volgende veld:'; ?></p>
					<ul>
						<?php foreach ( $errors as $field => $msg ) : ?>
							<li><a href="#<?php echo esc_attr( $form_id . '-' . $field ); ?>"><?php echo esc_html( $msg ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
			<p class="nx-form__required-note">Velden met <span aria-hidden="true">*</span><span class="screen-reader-text">een sterretje</span> zijn verplicht.</p>
			<?php
			foreach ( $def['fields'] as $name => $field ) {
				if ( in_array( $name, $hide, true ) && empty( $field['required'] ) ) {
					continue;
				}
				$default = $field['default'] ?? '';
				if ( 'booklet' === $name && isset( $_GET['boekje'] ) ) {
					$default = absint( $_GET['boekje'] );
				}
				echo self::render_field( $form_id, $name, $field, $old[ $name ] ?? $default, $errors[ $name ] ?? '', $booklet ); // Escaped in render_field().
			}
			?>
			<div class="nx-hp" aria-hidden="true">
				<label for="<?php echo esc_attr( $form_id ); ?>-hp">Laat dit veld leeg</label>
				<input type="text" id="<?php echo esc_attr( $form_id ); ?>-hp" name="nx_hp" value="" tabindex="-1" autocomplete="off">
			</div>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<input type="hidden" name="nx_type" value="<?php echo esc_attr( $type ); ?>">
			<input type="hidden" name="nx_ts" value="<?php echo esc_attr( self::sign_time( time() ) ); ?>">
			<input type="hidden" name="nx_form_id" value="<?php echo esc_attr( $form_id ); ?>">
			<?php wp_nonce_field( 'nexr_form_' . $type, 'nx_nonce' ); ?>
			<p class="nx-form__privacy">
				<?php echo esc_html( self::privacy_line( $type ) ); ?>
				<a href="<?php echo esc_url( nexr_page_url( 'page_privacy', home_url( '/privacyverklaring/' ) ) ); ?>">Lees onze privacyverklaring</a>.
			</p>
			<div class="nx-form__actions">
				<button type="submit" class="nx-btn nx-btn--primary"><?php echo esc_html( $submit ); ?></button>
			</div>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	private static function privacy_line( string $type ): string {
		return match ( $type ) {
			'booklet'    => 'We gebruiken je e-mailadres om je het boekje te sturen en bewaren je aanvraag tijdelijk.',
			'newsletter' => 'We gebruiken je gegevens alleen voor de nieuwsbrief.',
			'partner'    => 'We gebruiken je gegevens alleen om je aanmelding te beoordelen en contact met je op te nemen.',
			'assessment' => 'We gebruiken je gegevens om de uitkomst van de vragenlijst met je te bespreken.',
			default      => 'We gebruiken je gegevens alleen om je vraag te beantwoorden.',
		};
	}

	private static function render_field( string $form_id, string $name, array $f, $value, string $error, int $booklet ): string {
		$id       = $form_id . '-' . $name;
		$required = ! empty( $f['required'] );
		$describe = [];
		$help     = '';
		if ( ! empty( $f['help'] ) ) {
			$help       = sprintf( '<p class="nx-field__help" id="%s-help">%s</p>', esc_attr( $id ), esc_html( $f['help'] ) );
			$describe[] = $id . '-help';
		}
		$err_html   = sprintf( '<p class="nx-field__error" id="%s-error"%s>%s</p>', esc_attr( $id ), $error ? '' : ' hidden', esc_html( $error ) );
		$describe[] = $id . '-error';
		$aria       = sprintf( ' aria-describedby="%s"%s%s', esc_attr( implode( ' ', $describe ) ), $error ? ' aria-invalid="true"' : '', $required ? ' required aria-required="true"' : '' );
		$star       = $required ? ' <span class="nx-field__req" aria-hidden="true">*</span>' : '';
		$label      = esc_html( $f['label'] ) . $star;
		$classes    = 'nx-field nx-field--' . $f['type'] . ( $error ? ' has-error' : '' );

		switch ( $f['type'] ) {
			case 'textarea':
				return sprintf(
					'<div class="%1$s"><label class="nx-field__label" for="%2$s">%3$s</label>%4$s<textarea id="%2$s" name="%5$s" rows="5" maxlength="%6$d"%7$s>%8$s</textarea>%9$s</div>',
					esc_attr( $classes ), esc_attr( $id ), $label, $help, esc_attr( $name ), (int) ( $f['max'] ?? 3000 ), $aria, esc_textarea( (string) $value ), $err_html
				);

			case 'select':
				$opts = '<option value="">Maak een keuze</option>';
				foreach ( $f['options'] as $val => $text ) {
					$opts .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $val ), selected( (string) $value, (string) $val, false ), esc_html( $text ) );
				}
				return sprintf(
					'<div class="%1$s"><label class="nx-field__label" for="%2$s">%3$s</label>%4$s<select id="%2$s" name="%5$s"%6$s>%7$s</select>%8$s</div>',
					esc_attr( $classes ), esc_attr( $id ), $label, $help, esc_attr( $name ), $aria, $opts, $err_html
				);

			case 'booklet':
				$items = Nexr_Booklets::available();
				if ( $booklet && isset( $items[ $booklet ] ) ) {
					return sprintf(
						'<div class="nx-field nx-field--booklet-fixed"><p class="nx-field__label">Je ontvangt: <strong>%s</strong></p><input type="hidden" id="%s" name="booklet" value="%d"></div>',
						esc_html( $items[ $booklet ] ), esc_attr( $id ), $booklet
					);
				}
				if ( 1 === count( $items ) ) {
					$only = (int) array_key_first( $items );
					return sprintf(
						'<div class="nx-field nx-field--booklet-fixed"><p class="nx-field__label">Je ontvangt: <strong>%s</strong></p><input type="hidden" id="%s" name="booklet" value="%d"></div>',
						esc_html( reset( $items ) ), esc_attr( $id ), $only
					);
				}
				$opts = '<option value="">Kies een boekje</option>';
				foreach ( $items as $bid => $title ) {
					$opts .= sprintf( '<option value="%d"%s>%s</option>', (int) $bid, selected( (int) $value, (int) $bid, false ), esc_html( $title ) );
				}
				return sprintf(
					'<div class="%1$s"><label class="nx-field__label" for="%2$s">%3$s</label>%4$s<select id="%2$s" name="booklet"%5$s>%6$s</select>%7$s</div>',
					esc_attr( $classes ), esc_attr( $id ), $label, $help, $aria, $opts, $err_html
				);

			case 'radio':
				$items = '';
				$i     = 0;
				foreach ( $f['options'] as $val => $text ) {
					$items .= sprintf(
						'<label class="nx-choice" for="%1$s-%2$d"><input type="radio" id="%1$s-%2$d" name="%3$s" value="%4$s"%5$s> <span>%6$s</span></label>',
						esc_attr( $id ), $i, esc_attr( $name ), esc_attr( $val ), checked( (string) $value, (string) $val, false ), esc_html( $text )
					);
					++$i;
				}
				return sprintf(
					'<fieldset class="%1$s" id="%2$s" aria-describedby="%3$s"><legend class="nx-field__label">%4$s</legend>%5$s<div class="nx-choices">%6$s</div>%7$s</fieldset>',
					esc_attr( $classes ), esc_attr( $id ), esc_attr( implode( ' ', $describe ) ), $label, $help, $items, $err_html
				);

			case 'checkbox':
				return sprintf(
					'<div class="%1$s"><label class="nx-choice nx-choice--check" for="%2$s"><input type="checkbox" id="%2$s" name="%3$s" value="1"%4$s%5$s> <span>%6$s</span></label>%7$s%8$s</div>',
					esc_attr( $classes ), esc_attr( $id ), esc_attr( $name ), checked( (string) $value, '1', false ), $aria, $label, $help, $err_html
				);

			default: // text, email, tel, url
				return sprintf(
					'<div class="%1$s"><label class="nx-field__label" for="%2$s">%3$s</label>%4$s<input type="%5$s" id="%2$s" name="%6$s" value="%7$s" maxlength="%8$d"%9$s%10$s%11$s>%12$s</div>',
					esc_attr( $classes ), esc_attr( $id ), $label, $help, esc_attr( $f['type'] ), esc_attr( $name ), esc_attr( (string) $value ), (int) ( $f['max'] ?? 190 ),
					! empty( $f['autocomplete'] ) ? ' autocomplete="' . esc_attr( $f['autocomplete'] ) . '"' : '',
					! empty( $f['placeholder'] ) ? ' placeholder="' . esc_attr( $f['placeholder'] ) . '"' : '',
					$aria, $err_html
				);
		}
	}

	/* ---------------------------------------------------------------------
	 * Verwerking
	 * ------------------------------------------------------------------- */

	public static function handle(): void {
		$type = sanitize_key( wp_unslash( $_POST['nx_type'] ?? '' ) );
		$defs = self::definitions();
		$back = self::back_url();

		if ( ! isset( $defs[ $type ] ) ) {
			wp_safe_redirect( $back );
			exit;
		}
		$def     = $defs[ $type ];
		$form_id = sanitize_html_class( wp_unslash( $_POST['nx_form_id'] ?? 'nexr-form-' . $type ) );

		// Nonce. Bij een verlopen pagina vragen we vriendelijk om opnieuw te versturen.
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nx_nonce'] ?? '' ) ), 'nexr_form_' . $type ) ) {
			self::fail( $type, $form_id, [ '_form' => 'De pagina was te lang open. Verstuur het formulier opnieuw.' ], self::collect_old( $def ), $back );
		}

		// Honeypot of te snel ingevuld: doe alsof het gelukt is, sla niets op.
		$ts = self::verify_time( (string) wp_unslash( $_POST['nx_ts'] ?? '' ) );
		if ( ! empty( $_POST['nx_hp'] ) || false === $ts || ( time() - $ts ) < self::MIN_SECONDS ) {
			wp_safe_redirect( self::thanks_url( $def ) );
			exit;
		}

		if ( ! self::rate_ok() ) {
			self::fail( $type, $form_id, [ '_form' => 'Er zijn net veel formulieren vanaf jouw verbinding verstuurd. Probeer het over een paar minuten opnieuw.' ], self::collect_old( $def ), $back );
		}

		[ $data, $errors ] = self::validate( $def );
		if ( $errors ) {
			self::fail( $type, $form_id, $errors, $data, $back );
		}

		$email = $data['email'];
		$name  = trim( ( $data['naam'] ?? '' ) ?: trim( ( $data['voornaam'] ?? '' ) . ' ' . ( $data['achternaam'] ?? '' ) ) );

		$receipt = [ 'type' => $type ];

		if ( 'newsletter' === $type ) {
			$result = Nexr_Newsletter::subscribe( $email, $data['voornaam'] ?? '', 'Nieuwsbriefformulier' );
			$receipt['newsletter'] = $result;
		} else {
			$fields = $data;
			unset( $fields['nieuwsbrief'] );
			$consents = [];
			if ( ! empty( $data['toestemming'] ) ) {
				$consents[] = [ 'text' => $def['fields']['toestemming']['label'], 'time' => time() ];
			}
			$sub_id = self::create_submission( $type, $fields, $email, $name, $consents );
			if ( ! $sub_id ) {
				self::fail( $type, $form_id, [ '_form' => 'Er ging iets mis bij het opslaan. Probeer het later nog eens of mail ons.' ], $data, $back );
			}

			if ( 'booklet' === $type ) {
				$receipt['booklet'] = Nexr_Booklets::issue( $sub_id, (int) $data['booklet'], $email, $data['voornaam'] ?? '' );
			} else {
				self::send_confirmation( $type, $email, $name, $data );
			}
			self::notify_admins( $type, $sub_id );

			if ( ! empty( $data['nieuwsbrief'] ) ) {
				$receipt['newsletter'] = Nexr_Newsletter::subscribe( $email, $data['voornaam'] ?? ( $data['naam'] ?? '' ), $def['label'] );
			}
			do_action( 'nexr/submission_created', $sub_id, $type, $fields );
		}

		// Kortlevend "bonnetje" zodat de bedankpagina weet wat er gebeurde (geen persoonsgegevens).
		$key = wp_generate_password( 20, false, false );
		set_transient( 'nexr_receipt_' . $key, $receipt, 30 * MINUTE_IN_SECONDS );

		wp_safe_redirect( add_query_arg( 'nx_r', $key, self::thanks_url( $def ) ) );
		exit;
	}

	/** Ontvangen bonnetje ophalen (voor bedankpagina's). */
	public static function receipt(): array {
		$key = isset( $_GET['nx_r'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['nx_r'] ) ) : '';
		if ( ! $key ) {
			return [];
		}
		$r = get_transient( 'nexr_receipt_' . $key );
		return is_array( $r ) ? $r : [];
	}

	private static function validate( array $def ): array {
		$data   = [];
		$errors = [];
		foreach ( $def['fields'] as $name => $f ) {
			$raw = isset( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : '';
			$raw = is_array( $raw ) ? '' : (string) $raw;
			$max = (int) ( $f['max'] ?? 3000 );

			switch ( $f['type'] ) {
				case 'email':
					$val = sanitize_email( $raw );
					if ( '' !== trim( $raw ) && ! is_email( $val ) ) {
						$errors[ $name ] = 'Vul een geldig e-mailadres in, bijvoorbeeld naam@organisatie.nl.';
					}
					break;
				case 'url':
					$val = '' === trim( $raw ) ? '' : esc_url_raw( trim( $raw ), [ 'http', 'https' ] );
					if ( '' !== trim( $raw ) && '' === $val ) {
						$errors[ $name ] = 'Vul een geldig webadres in dat begint met https://.';
					}
					break;
				case 'tel':
					$val = preg_replace( '/[^0-9+()\-\s]/', '', $raw );
					if ( '' !== trim( $raw ) && strlen( preg_replace( '/\D/', '', $val ) ) < 8 ) {
						$errors[ $name ] = 'Vul een geldig telefoonnummer in.';
					}
					break;
				case 'textarea':
					$val = sanitize_textarea_field( $raw );
					break;
				case 'select':
				case 'radio':
					$val = array_key_exists( $raw, $f['options'] ) ? $raw : '';
					break;
				case 'booklet':
					$val = absint( $raw );
					if ( $val && ! array_key_exists( $val, Nexr_Booklets::available() ) ) {
						$val = 0;
					}
					break;
				case 'checkbox':
					$val = '1' === $raw ? '1' : '';
					break;
				default:
					$val = sanitize_text_field( $raw );
			}
			if ( is_string( $val ) && mb_strlen( $val ) > $max ) {
				$val = mb_substr( $val, 0, $max );
			}
			if ( ! empty( $f['required'] ) && empty( $val ) && ! isset( $errors[ $name ] ) ) {
				$errors[ $name ] = match ( $f['type'] ) {
					'checkbox' => 'Vink dit vakje aan om verder te gaan.',
					'booklet', 'select', 'radio' => 'Maak een keuze bij "' . $f['label'] . '".',
					'email'    => 'Vul je e-mailadres in.',
					default    => 'Vul "' . $f['label'] . '" in.',
				};
			}
			$data[ $name ] = $val;
		}
		return [ $data, $errors ];
	}

	private static function collect_old( array $def ): array {
		$old = [];
		foreach ( array_keys( $def['fields'] ) as $name ) {
			$old[ $name ] = isset( $_POST[ $name ] ) && ! is_array( $_POST[ $name ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $name ] ) ) : '';
		}
		return $old;
	}

	/** Bewaar fouten + ingevulde waarden kort (10 min) en stuur terug naar het formulier. */
	private static function fail( string $type, string $form_id, array $errors, array $old, string $back ): void {
		$key = wp_generate_password( 20, false, false );
		set_transient( 'nexr_formerr_' . $key, [ 'type' => $type, 'errors' => $errors, 'old' => $old ], 10 * MINUTE_IN_SECONDS );
		$url = add_query_arg( [ 'nx_e' => $key ], remove_query_arg( [ 'nx_e', 'nx_r' ], $back ) );
		wp_safe_redirect( $url . '#' . $form_id );
		exit;
	}

	private static function read_error_state( string $type ): array {
		static $cache = null;
		if ( null === $cache ) {
			$key   = isset( $_GET['nx_e'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['nx_e'] ) ) : '';
			$cache = $key ? get_transient( 'nexr_formerr_' . $key ) : [];
			$cache = is_array( $cache ) ? $cache : [];
			if ( $key ) {
				delete_transient( 'nexr_formerr_' . $key );
			}
		}
		if ( ( $cache['type'] ?? '' ) !== $type ) {
			return [];
		}
		$state = $cache;
		if ( isset( $state['errors']['_form'] ) ) {
			// Algemene fout (geen veldfout) apart tonen bovenaan het formulier.
			$state['notice'] = $state['errors']['_form'];
			unset( $state['errors']['_form'] );
		}
		return $state;
	}

	private static function back_url(): string {
		$ref = wp_get_referer();
		$ref = $ref ? wp_validate_redirect( $ref, home_url( '/' ) ) : home_url( '/' );
		return remove_query_arg( [ 'nx_e', 'nx_r' ], $ref );
	}

	private static function thanks_url( array $def ): string {
		return nexr_page_url( $def['thanks'] ?? '', home_url( '/bedankt/' ) );
	}

	private static function sign_time( int $t ): string {
		return $t . '.' . substr( hash_hmac( 'sha256', (string) $t, wp_salt( 'nonce' ) ), 0, 16 );
	}

	/** @return int|false */
	private static function verify_time( string $signed ) {
		$parts = explode( '.', $signed );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return false;
		}
		$t = (int) $parts[0];
		if ( ! hash_equals( substr( hash_hmac( 'sha256', (string) $t, wp_salt( 'nonce' ) ), 0, 16 ), $parts[1] ) ) {
			return false;
		}
		return ( time() - $t ) > DAY_IN_SECONDS ? false : $t;
	}

	private static function rate_ok(): bool {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : 'x';
		$key = 'nexr_rl_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 24 );
		$n   = (int) get_transient( $key );
		if ( $n >= self::RATE_LIMIT ) {
			return false;
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		return true;
	}

	/* ---------------------------------------------------------------------
	 * Opslag
	 * ------------------------------------------------------------------- */

	public static function create_submission( string $type, array $fields, string $email, string $name, array $consents = [] ): int {
		$defs     = self::definitions();
		$statuses = self::statuses( $type );
		$label    = $defs[ $type ]['label'] ?? $type;

		$id = wp_insert_post( [
			'post_type'   => 'nexr_submission',
			'post_status' => 'private',
			'post_title'  => sprintf( '%s – %s', $label, nexr_mask_email( $email ) ),
			'post_author' => 0,
		], true );
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		update_post_meta( $id, 'nexr_type', $type );
		update_post_meta( $id, 'nexr_status', (string) array_key_first( $statuses ) );
		update_post_meta( $id, 'nexr_email', strtolower( $email ) );
		update_post_meta( $id, 'nexr_name', $name );
		update_post_meta( $id, 'nexr_fields', $fields );
		if ( $consents ) {
			update_post_meta( $id, 'nexr_consents', $consents );
		}
		$ref = wp_get_referer();
		if ( $ref ) {
			update_post_meta( $id, 'nexr_source_page', esc_url_raw( strtok( $ref, '?#' ) ) );
		}
		return (int) $id;
	}

	private static function notify_admins( string $type, int $sub_id ): void {
		$defs  = self::definitions();
		$label = $defs[ $type ]['label'] ?? $type;
		$link  = admin_url( 'post.php?post=' . $sub_id . '&action=edit' );
		// Bewust zonder persoonsgegevens in de mail: alles staat veilig in WordPress.
		Nexr_Mailer::notify_admins(
			'Nieuwe aanvraag via de website: ' . $label,
			"Er is een nieuwe aanvraag binnengekomen: {$label}.\n\nBekijk en behandel de aanvraag in WordPress (inloggen vereist):\n{$link}"
		);
	}

	private static function send_confirmation( string $type, string $email, string $name, array $data ): void {
		$hi = $name ? 'Hoi ' . strtok( $name, ' ' ) . ',' : 'Hoi,';
		switch ( $type ) {
			case 'contact':
				$subject = 'We hebben je bericht ontvangen';
				$body    = "{$hi}\n\nBedankt voor je bericht aan NexR. We hebben het goed ontvangen en nemen contact met je op" . ( 'Telefoon' === ( $data['voorkeur'] ?? '' ) ? ' via het telefoonnummer dat je hebt opgegeven.' : ' per e-mail.' ) . "\n\nHartelijke groet,\nTeam NexR";
				break;
			case 'partner':
				$subject = 'Je aanmelding als NexR-partner';
				$body    = "{$hi}\n\nBedankt voor je interesse om partner van NexR te worden. We hebben je aanmelding ontvangen.\n\nWat gebeurt er nu?\n1. We lezen je aanmelding met aandacht.\n2. Lijkt er een match, dan nemen we contact met je op voor een kennismakingsgesprek.\n3. In dat gesprek verkennen we samen of en hoe we kunnen samenwerken.\n\nHartelijke groet,\nTeam NexR";
				break;
			case 'assessment':
				$subject = 'Je aanmelding voor de vragenlijst van The Predictive Index®';
				$body    = "{$hi}\n\nBedankt voor je aanmelding. Je kunt de vragenlijst van The Predictive Index invullen via deze link:\n" . nexr_setting( 'pi_assessment_url' ) . "\n\nNa het invullen nemen we contact met je op om de uitkomst toe te lichten.\n\nHartelijke groet,\nTeam NexR";
				break;
			default:
				return;
		}
		Nexr_Mailer::send( $email, $subject, $body );
	}
}
