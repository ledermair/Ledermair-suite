<?php
/**
 * Gutenberg-Block „Ledermair Sofortangebot“.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Frontend;

/**
 * Dynamischer Block: Im Editor erscheint ein Platzhalter, auf der Website das Formular
 * (gleiche Ausgabe wie der Shortcode). Kein Build-Schritt nötig.
 */
final class Block {

	/**
	 * Konstruktor.
	 *
	 * @param FormRenderer $renderer Formular.
	 */
	public function __construct( private readonly FormRenderer $renderer ) {
	}

	/**
	 * Block registrieren (bei „init“).
	 */
	public function register(): void {
		wp_register_script(
			'lmq-block-editor',
			LEDERMAIR_QUOTE_URL . 'blocks/sofortangebot/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			LEDERMAIR_QUOTE_VERSION,
			true
		);
		wp_set_script_translations( 'lmq-block-editor', 'ledermair-quote', LEDERMAIR_QUOTE_DIR . 'languages' );

		register_block_type(
			LEDERMAIR_QUOTE_DIR . 'blocks/sofortangebot',
			array(
				'editor_script'   => 'lmq-block-editor',
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	/**
	 * Ausgabe auf der Website.
	 *
	 * @param array<string, mixed> $attributes Block-Einstellungen.
	 */
	public function render( array $attributes ): string {
		$html = $this->renderer->render(
			array(
				'title' => sanitize_text_field( (string) ( $attributes['title'] ?? '' ) ),
				'intro' => sanitize_text_field( (string) ( $attributes['intro'] ?? '' ) ),
			)
		);
		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}
}
