<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;

/**
 * Elementor-widget "NexR blok": zet formulieren, team, partners, klantervaringen, boekjes,
 * blogberichten en het Optimum op een pagina zonder shortcodes te typen.
 * Werkt met Elementor (gratis) en Elementor Pro.
 */
class Nexr_Elementor_Block_Widget extends Widget_Base {

	public function get_name(): string {
		return 'nexr_block';
	}

	public function get_title(): string {
		return 'NexR blok';
	}

	public function get_icon(): string {
		return 'eicon-apps';
	}

	public function get_categories(): array {
		return [ 'general' ];
	}

	public function get_keywords(): array {
		return [ 'nexr', 'formulier', 'team', 'partners', 'boekje', 'blog', 'optimum', 'testimonial' ];
	}

	protected function register_controls(): void {
		$this->start_controls_section( 'content', [ 'label' => 'Inhoud' ] );

		$this->add_control( 'block', [
			'label'   => 'Soort blok',
			'type'    => Controls_Manager::SELECT,
			'default' => 'form',
			'options' => [
				'form'         => 'Formulier',
				'people'       => 'Team of partners',
				'testimonials' => 'Klantervaringen',
				'booklets'     => 'Boekjes (overzicht)',
				'posts'        => 'Blogberichten',
				'optimum'      => 'NexR-model',
				'thanks'       => 'Bedankmelding',
				'booking'      => 'Agenda voor een kennismaking',
				'pi_link'      => 'Knop naar de vragenlijst van The Predictive Index®',
			],
		] );

		$types = [];
		foreach ( Nexr_Forms::definitions() as $k => $d ) {
			$types[ $k ] = $d['label'];
		}
		$this->add_control( 'form_type', [
			'label'     => 'Formulier',
			'type'      => Controls_Manager::SELECT,
			'default'   => 'contact',
			'options'   => $types,
			'condition' => [ 'block' => [ 'form', 'thanks' ] ],
		] );

		$booklets = [ '' => 'Bezoeker kiest zelf' ];
		foreach ( Nexr_Booklets::available() as $id => $title ) {
			$booklets[ (string) $id ] = $title;
		}
		$this->add_control( 'booklet', [
			'label'     => 'Vast boekje',
			'type'      => Controls_Manager::SELECT,
			'default'   => '',
			'options'   => $booklets,
			'condition' => [ 'block' => 'form', 'form_type' => 'booklet' ],
		] );

		$this->add_control( 'submit', [
			'label'       => 'Knoptekst (optioneel)',
			'type'        => Controls_Manager::TEXT,
			'condition'   => [ 'block' => [ 'form', 'pi_link' ] ],
		] );

		$this->add_control( 'group', [
			'label'     => 'Groep',
			'type'      => Controls_Manager::SELECT,
			'default'   => 'team',
			'options'   => [ 'team' => 'Team', 'partners' => 'Partners' ],
			'condition' => [ 'block' => 'people' ],
		] );

		$this->add_control( 'count', [
			'label'     => 'Aantal',
			'type'      => Controls_Manager::NUMBER,
			'default'   => 3,
			'min'       => 1,
			'max'       => 12,
			'condition' => [ 'block' => [ 'posts', 'testimonials' ] ],
		] );

		$cats = [ '' => 'Alle categorieën' ];
		foreach ( get_categories( [ 'hide_empty' => false ] ) as $c ) {
			$cats[ $c->slug ] = $c->name;
		}
		$this->add_control( 'category', [
			'label'     => 'Categorie',
			'type'      => Controls_Manager::SELECT,
			'default'   => '',
			'options'   => $cats,
			'condition' => [ 'block' => 'posts' ],
		] );

		$this->end_controls_section();
	}

	protected function render(): void {
		$s = $this->get_settings_for_display();
		switch ( $s['block'] ) {
			case 'form':
				$sc = sprintf( '[nexr_form type="%s" booklet="%s" submit="%s"]', esc_attr( $s['form_type'] ), esc_attr( (string) $s['booklet'] ), esc_attr( (string) $s['submit'] ) );
				break;
			case 'people':
				$sc = sprintf( '[nexr_people group="%s"]', esc_attr( $s['group'] ) );
				break;
			case 'testimonials':
				$sc = sprintf( '[nexr_testimonials limit="%d"]', (int) $s['count'] );
				break;
			case 'posts':
				$sc = sprintf( '[nexr_posts count="%d" category="%s"]', (int) $s['count'], esc_attr( (string) $s['category'] ) );
				break;
			case 'thanks':
				$sc = sprintf( '[nexr_thanks type="%s"]', esc_attr( $s['form_type'] ) );
				break;
			case 'pi_link':
				$sc = $s['submit'] ? sprintf( '[nexr_pi_link label="%s"]', esc_attr( $s['submit'] ) ) : '[nexr_pi_link]';
				break;
			default:
				$sc = '[nexr_' . sanitize_key( $s['block'] ) . ']';
		}
		echo do_shortcode( $sc ); // Uitvoer wordt in de shortcodes ge-escaped.
	}
}
