<?php
/**
 * Kleine Helfer für Formularfelder im Admin.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Admin;

/**
 * Gibt fertig maskierte (escaped) Formularfelder aus.
 */
final class Fields {

	/**
	 * Feldname im Format lmq_pricing[a][b][c].
	 *
	 * @param string|int ...$path Pfad.
	 */
	public static function name( string|int ...$path ): string {
		return 'lmq_pricing[' . implode( '][', array_map( 'strval', $path ) ) . ']';
	}

	/**
	 * Zahlenfeld.
	 *
	 * @param string    $name  Feldname.
	 * @param mixed     $value Wert.
	 * @param string    $step  Schrittweite.
	 * @param string    $unit  Einheit hinter dem Feld (z. B. „€“, „%“).
	 * @param int|float $min   Minimum.
	 * @param string    $css_class CSS-Klasse.
	 */
	public static function number( string $name, mixed $value, string $step = '0.01', string $unit = '', int|float $min = 0, string $css_class = 'small-text' ): void {
		printf(
			'<input type="number" name="%1$s" value="%2$s" step="%3$s" min="%4$s" class="%5$s" inputmode="decimal" />',
			esc_attr( $name ),
			esc_attr( is_scalar( $value ) ? (string) $value : '' ),
			esc_attr( $step ),
			esc_attr( (string) $min ),
			esc_attr( $css_class )
		);
		if ( '' !== $unit ) {
			echo ' <span class="lmq-unit">' . esc_html( $unit ) . '</span>';
		}
	}

	/**
	 * Textfeld.
	 *
	 * @param string $name        Feldname.
	 * @param mixed  $value       Wert.
	 * @param string $css_class       CSS-Klasse.
	 * @param string $placeholder Platzhalter.
	 * @param string $type        Feldtyp (text, date …).
	 */
	public static function text( string $name, mixed $value, string $css_class = 'regular-text', string $placeholder = '', string $type = 'text' ): void {
		printf(
			'<input type="%5$s" name="%1$s" value="%2$s" class="%3$s" placeholder="%4$s" />',
			esc_attr( $name ),
			esc_attr( is_scalar( $value ) ? (string) $value : '' ),
			esc_attr( $css_class ),
			esc_attr( $placeholder ),
			esc_attr( $type )
		);
	}

	/**
	 * Checkbox mit Beschriftung.
	 *
	 * @param string $name    Feldname.
	 * @param bool   $checked Angehakt.
	 * @param string $label   Beschriftung.
	 * @param string $value   Wert.
	 */
	public static function checkbox( string $name, bool $checked, string $label, string $value = '1' ): void {
		printf(
			'<label class="lmq-check"><input type="checkbox" name="%1$s" value="%2$s" %3$s /> %4$s</label>',
			esc_attr( $name ),
			esc_attr( $value ),
			checked( $checked, true, false ),
			esc_html( $label )
		);
	}

	/**
	 * Auswahlliste.
	 *
	 * @param string                $name     Feldname.
	 * @param array<string, string> $options  Wert => Beschriftung.
	 * @param string                $selected Gewählter Wert.
	 */
	public static function select( string $name, array $options, string $selected ): void {
		echo '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( (string) $value ),
				selected( (string) $value, $selected, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
	}

	/**
	 * Bildauswahl aus der Mediathek.
	 *
	 * @param string $name  Feldname (speichert die Anhang-ID).
	 * @param int    $id    Anhang-ID.
	 * @param string $label Beschriftung des Knopfs.
	 */
	public static function media( string $name, int $id, string $label ): void {
		echo '<div class="lmq-media">';
		echo '<input type="hidden" class="lmq-media-id" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $id ) . '" />';
		echo '<span class="lmq-media-preview">';
		if ( $id > 0 ) {
			echo wp_get_attachment_image( $id, array( 80, 80 ) );
		}
		echo '</span>';
		echo '<button type="button" class="button lmq-media-pick">' . esc_html( $label ) . '</button> ';
		echo '<button type="button" class="button-link lmq-media-clear">' . esc_html__( 'Entfernen', 'ledermair-quote' ) . '</button>';
		echo '</div>';
	}
}
