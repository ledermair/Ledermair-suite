<?php
/**
 * Shortcode [ledermair_sofortangebot].
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Frontend;

/**
 * Einbindung z. B. im klassischen Editor oder in Page-Buildern:
 *   [ledermair_sofortangebot]
 *   [ledermair_sofortangebot title="Busreise anfragen" intro=""]
 */
final class Shortcode {

	public const TAG = 'ledermair_sofortangebot';

	/**
	 * Konstruktor.
	 *
	 * @param FormRenderer $renderer Formular.
	 */
	public function __construct( private readonly FormRenderer $renderer ) {
	}

	/**
	 * Bei WordPress anmelden.
	 */
	public function register(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
	}

	/**
	 * Ausgabe.
	 *
	 * @param array<string, string>|string $atts Attribute.
	 */
	public function render( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'title' => __( 'Ihr Bus-Sofortangebot', 'ledermair-quote' ),
				'intro' => __( 'In unter einer Minute zur unverbindlichen Preisspanne – für Vereine, Schulen und Firmen.', 'ledermair-quote' ),
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);
		return $this->renderer->render(
			array(
				'title' => sanitize_text_field( $atts['title'] ),
				'intro' => sanitize_text_field( $atts['intro'] ),
			)
		);
	}
}
