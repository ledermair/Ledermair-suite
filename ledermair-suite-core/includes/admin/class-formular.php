<?php
/**
 * Bausteine für Formulare im Admin.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Admin;

use Ledermair\Suite\Core\Ausstattung;

defined( 'ABSPATH' ) || exit;

/**
 * Ausgabe-Hilfen (alles wird escaped).
 */
final class Formular {

	/**
	 * Tabellenzeile mit Beschriftung.
	 *
	 * @param string $label Beschriftung.
	 * @param string $feld  Fertiges HTML des Feldes.
	 * @param string $hilfe Hilfetext.
	 * @param string $for   ID des Feldes.
	 */
	public static function zeile( string $label, string $feld, string $hilfe = '', string $for = '' ): void {
		echo '<tr><th scope="row">' . ( $for ? '<label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>' : esc_html( $label ) ) . '</th><td>';
		echo $feld; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- von den Methoden unten escaped.
		if ( '' !== $hilfe ) {
			echo '<p class="description">' . esc_html( $hilfe ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Textfeld.
	 *
	 * @param string               $name  Feldname.
	 * @param mixed                $wert  Wert.
	 * @param array<string, mixed> $attr  Weitere Attribute.
	 */
	public static function text( string $name, $wert, array $attr = array() ): string {
		$attr = array_merge(
			array(
				'type'  => 'text',
				'class' => 'regular-text',
				'id'    => self::id( $name ),
			),
			$attr
		);
		$html = '<input name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $wert ) . '"';
		foreach ( $attr as $k => $v ) {
			if ( true === $v ) {
				$html .= ' ' . esc_attr( $k );
			} elseif ( false !== $v && null !== $v ) {
				$html .= ' ' . esc_attr( $k ) . '="' . esc_attr( (string) $v ) . '"';
			}
		}
		return $html . '>';
	}

	/**
	 * Zahlenfeld (Komma erlaubt).
	 *
	 * @param string     $name    Feldname.
	 * @param float|int|null $wert Wert (null = leer).
	 * @param int        $stellen Nachkommastellen für die Anzeige.
	 * @param string     $einheit Einheit hinter dem Feld.
	 */
	public static function zahl( string $name, $wert, int $stellen = 2, string $einheit = '' ): string {
		return self::text(
			$name,
			null === $wert ? '' : self::dez( (float) $wert, $stellen ),
			array(
				'class'     => 'small-text ldm-zahl',
				'inputmode' => 'decimal',
			)
		) . ( '' !== $einheit ? ' <span class="ldm-einheit">' . esc_html( $einheit ) . '</span>' : '' );
	}

	/**
	 * Zahl mit Komma; überflüssige Nullen nach der zweiten Stelle entfernen.
	 *
	 * @param float $z       Zahl.
	 * @param int   $stellen Höchstens so viele Stellen.
	 */
	public static function dez( float $z, int $stellen = 2 ): string {
		$s = number_format( $z, $stellen, ',', '' );
		if ( $stellen > 2 ) {
			$s = preg_replace( '/(,\d{2}\d*?)0+$/', '$1', $s );
		}
		if ( 0 === $stellen ) {
			return $s;
		}
		return preg_replace( '/,00$/', '', $s ) ?? $s;
	}

	/**
	 * Mehrzeiliges Textfeld.
	 *
	 * @param string $name  Feldname.
	 * @param string $wert  Wert.
	 * @param int    $zeilen Zeilen.
	 */
	public static function textbereich( string $name, string $wert, int $zeilen = 3 ): string {
		return '<textarea name="' . esc_attr( $name ) . '" id="' . esc_attr( self::id( $name ) ) . '" rows="' . (int) $zeilen . '" class="large-text">' . esc_textarea( $wert ) . '</textarea>';
	}

	/**
	 * WYSIWYG-Editor von WordPress (TinyMCE) mit Reiter „Text“ für HTML (ab 0.5.0).
	 *
	 * @param string $name   Feldname.
	 * @param string $wert   HTML.
	 * @param int    $zeilen Höhe in Zeilen.
	 * @param bool   $medien Knopf „Dateien hinzufügen“ (Bilder) zeigen.
	 */
	public static function editor( string $name, string $wert, int $zeilen = 12, bool $medien = true ): string {
		ob_start();
		wp_editor(
			$wert,
			self::id( $name ),
			array(
				'textarea_name' => $name,
				'textarea_rows' => $zeilen,
				'media_buttons' => $medien,
				'teeny'         => false,
				'wpautop'       => true,
				'tinymce'       => array(
					'toolbar1'      => 'formatselect,bold,italic,underline,forecolor,bullist,numlist,alignleft,aligncenter,link,unlink,hr,removeformat,undo,redo',
					'toolbar2'      => '',
					'block_formats' => 'Absatz=p;Überschrift=h2;Zwischenüberschrift=h3',
					// ab 0.12.0: Darstellung wie in der E-Mail/auf der Website (Stylesheet statt Arial); Schriftart, -größe und
					// Zeilenabstand aus Word oder Webseiten werden beim Laden und Einfügen entfernt – die Größen kommen aus dem CSS.
					'content_css'                  => includes_url( 'js/tinymce/skins/wordpress/wp-content.css' ) . ',' . LDM_CORE_URL . 'assets/editor-inhalt.css?ver=' . LDM_CORE_VERSION,
					'body_class'                   => 'ldm-editor-inhalt',
					'invalid_styles'               => 'font-family font-size line-height letter-spacing white-space',
					'invalid_elements'             => 'font,script,style',
					'paste_remove_styles'          => true,
					'paste_remove_styles_if_webkit' => true,
					'paste_webkit_styles'          => 'none',
					'paste_retain_style_properties' => 'color',
				),
				'quicktags'     => array( 'buttons' => 'strong,em,link,block,ul,ol,li,close' ),
			)
		);
		return (string) ob_get_clean();
	}

	/**
	 * Kontrollkästchen.
	 *
	 * @param string $name  Feldname.
	 * @param bool   $an    Angehakt.
	 * @param string $text  Beschriftung.
	 */
	public static function janein( string $name, bool $an, string $text ): string {
		return '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( $an, true, false ) . '> ' . esc_html( $text ) . '</label>';
	}

	/**
	 * Auswahlliste.
	 *
	 * @param string                $name     Feldname.
	 * @param array<string, string> $optionen Wert => Text.
	 * @param string                $wert     Gewählt.
	 * @param array<string, mixed>  $attr     Weitere Attribute (id, class).
	 */
	public static function auswahl( string $name, array $optionen, string $wert, array $attr = array() ): string {
		$html = '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $attr['id'] ?? self::id( $name ) ) . '"' . ( isset( $attr['class'] ) ? ' class="' . esc_attr( $attr['class'] ) . '"' : '' ) . '>';
		foreach ( $optionen as $k => $t ) {
			$html .= '<option value="' . esc_attr( (string) $k ) . '"' . selected( (string) $k, $wert, false ) . '>' . esc_html( $t ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * Mehrfachauswahl als Kästchen.
	 *
	 * @param string                $name     Feldname (ohne []).
	 * @param array<string, string> $optionen Wert => Text.
	 * @param array<int, string>    $gewaehlt Gewählte Werte.
	 */
	public static function kaestchen( string $name, array $optionen, array $gewaehlt ): string {
		$html = '<fieldset class="ldm-kaestchen">';
		foreach ( $optionen as $k => $t ) {
			$html .= '<label><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( (string) $k ) . '"' . checked( in_array( (string) $k, $gewaehlt, true ), true, false ) . '> ' . esc_html( $t ) . '</label>';
		}
		return $html . '</fieldset>';
	}

	/**
	 * Ausstattung als Kästchen.
	 *
	 * @param string             $name     Feldname.
	 * @param array<int, string> $gewaehlt Gewählt.
	 */
	public static function ausstattung( string $name, array $gewaehlt ): string {
		return self::kaestchen( $name, Ausstattung::liste(), $gewaehlt );
	}

	/**
	 * Bild aus der Mediathek wählen.
	 *
	 * @param string $name   Feldname.
	 * @param int    $id     Anhang-ID.
	 * @param string $format Bildformat (ab 0.11.0): Zielgröße und Ausschnitt, z. B. „bustyp“.
	 */
	public static function bild( string $name, int $id, string $format = '' ): string {
		$url = $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
		$fid = self::id( $name );
		$f   = '' !== $format ? \Ledermair\Suite\Core\Bildformate::hole( $format ) : null;
		return '<div class="ldm-bild" data-ldm-bild' . ( $f ? ' data-format="' . esc_attr( $format ) . '"' : '' ) . '>'
			. '<input type="hidden" name="' . esc_attr( $name ) . '" id="' . esc_attr( $fid ) . '" value="' . (int) $id . '">'
			. '<img src="' . esc_url( $url ) . '" alt=""' . ( $url ? '' : ' hidden' ) . '>'
			. '<p><button type="button" class="button" data-ldm-bild-waehlen>Bild wählen</button> '
			. '<button type="button" class="button-link ldm-entfernen" data-ldm-bild-entfernen' . ( $id ? '' : ' hidden' ) . '>Entfernen</button></p>'
			. ( $f ? '<span class="ldm-bild-hinweis">' . esc_html( $f['hinweis'] ) . '</span>' : '' ) . '</div>';
	}

	/**
	 * Adresssuche, die gefundene Koordinaten in zwei Felder einträgt.
	 *
	 * @param string $lat_id ID des Breiten-Feldes.
	 * @param string $lng_id ID des Längen-Feldes.
	 * @param string $text_id ID eines Textfeldes, das die Bezeichnung bekommt (optional).
	 */
	public static function adresssuche( string $lat_id, string $lng_id, string $text_id = '' ): string {
		return '<div class="ldm-suche" data-ldm-adresse data-lat="' . esc_attr( $lat_id ) . '" data-lng="' . esc_attr( $lng_id ) . '" data-text="' . esc_attr( $text_id ) . '" data-url="' . esc_url( wp_nonce_url( admin_url( 'admin-ajax.php?action=ldm_adresse' ), 'ldm_adresse' ) ) . '">'
			. '<input type="search" class="regular-text" placeholder="Adresse oder Ort suchen …" aria-label="Adresse suchen"> <button type="button" class="button">Suchen</button><ul class="ldm-treffer" role="listbox"></ul></div>';
	}

	/**
	 * Feld-ID aus dem Namen.
	 *
	 * @param string $name Feldname.
	 */
	public static function id( string $name ): string {
		return 'ldm-' . trim( (string) preg_replace( '/[^a-z0-9]+/i', '-', $name ), '-' );
	}

	/**
	 * Formularkopf für admin-post.php.
	 *
	 * @param string $aktion Aktion (= Nonce-Aktion).
	 * @param array<string, scalar> $versteckt Versteckte Felder.
	 */
	public static function start( string $aktion, array $versteckt = array() ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ldm-formular">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $aktion ) . '">';
		foreach ( $versteckt as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">';
		}
		wp_nonce_field( $aktion );
	}

	/**
	 * Kurzer Button als eigenes Formular (z. B. Löschen).
	 *
	 * @param string                $aktion    Aktion.
	 * @param array<string, scalar> $versteckt Felder.
	 * @param string                $text      Beschriftung.
	 * @param string                $frage     Sicherheitsfrage (leer = keine).
	 * @param string                $klasse    CSS-Klasse.
	 */
	public static function knopf( string $aktion, array $versteckt, string $text, string $frage = '', string $klasse = 'button-link-delete' ): string {
		$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ldm-inline"' . ( $frage ? ' data-ldm-frage="' . esc_attr( $frage ) . '"' : '' ) . '>';
		$html .= '<input type="hidden" name="action" value="' . esc_attr( $aktion ) . '">';
		foreach ( $versteckt as $k => $v ) {
			$html .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">';
		}
		$html .= wp_nonce_field( $aktion, '_wpnonce', true, false );
		return $html . '<button type="submit" class="' . esc_attr( 'button' === $klasse ? 'button' : 'button-link ' . $klasse ) . '">' . esc_html( $text ) . '</button></form>';
	}
}
