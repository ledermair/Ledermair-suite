<?php
/**
 * Bildformate und Bildbearbeitung (ab Core 0.11.0, API 11).
 *
 * Jedes Bild, das in der Suite hochgeladen wird, hat ein Format: Zielgröße in Pixeln und Seitenverhältnis
 * (oder „frei“, z. B. für Logos). Der Core liefert die Formate für Bustyp, Fahrzeug, Sitzplan und Logo;
 * Module melden ihre eigenen mit ldm_bildformat_registrieren() an.
 *
 * Die Bildbearbeitung (Skript „ldm-bildbearbeitung“) öffnet nach der Bildwahl einen Dialog, in dem man den
 * Ausschnitt wählt; das Ergebnis wird im Browser auf die Zielgröße gebracht und erst dann hochgeladen.
 */

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

final class Bildformate {

	/** @var array<string, array<string, mixed>> */
	private static array $formate = array();

	public static function init(): void {
		self::standard();
		add_action( 'init', array( self::class, 'skripte' ), 20 );
	}

	private static function standard(): void {
		self::registrieren( 'bustyp', array( 'label' => 'Foto Bustyp', 'breite' => 1600, 'hoehe' => 900, 'modul' => 'Core', 'verwendung' => 'Sofortangebot, Oldtimer, Wienwochen-Baukasten' ) );
		self::registrieren( 'fahrzeug', array( 'label' => 'Foto Fahrzeug', 'breite' => 1600, 'hoehe' => 800, 'modul' => 'Core', 'verwendung' => 'Reisebuchung (Bus der Reise)' ) );
		self::registrieren( 'sitzplan', array( 'label' => 'Sitzplan als Bild', 'breite' => 1600, 'hoehe' => 1600, 'frei' => true, 'ausgabe' => 'auto', 'modul' => 'Core' ) );
		self::registrieren( 'logo', array( 'label' => 'Logo', 'breite' => 600, 'hoehe' => 300, 'frei' => true, 'ausgabe' => 'auto', 'modul' => 'Core', 'verwendung' => 'E-Mails und PDF-Angebote' ) );
	}

	/**
	 * Format anmelden.
	 *
	 * @param string               $schluessel z. B. "rb_reise".
	 * @param array<string, mixed> $f label, breite, hoehe, frei (bool: Seitenverhältnis frei, breite/hoehe = Höchstmaß),
	 *                                ausgabe ("jpg" | "auto": PNG bleibt PNG, z. B. Logos mit Transparenz), modul, verwendung.
	 * @return true|\WP_Error
	 */
	public static function registrieren( string $schluessel, array $f ) {
		$schluessel = sanitize_key( $schluessel );
		$b          = (int) ( $f['breite'] ?? 0 );
		$h          = (int) ( $f['hoehe'] ?? 0 );
		if ( '' === $schluessel || $b < 16 || $h < 16 || $b > 6000 || $h > 6000 ) {
			return new \WP_Error( 'ldm_bildformat', 'Bildformat braucht einen Schlüssel sowie Breite und Höhe (16–6000 px).' );
		}
		$frei                        = ! empty( $f['frei'] );
		self::$formate[ $schluessel ] = array(
			'schluessel' => $schluessel,
			'label'      => sanitize_text_field( (string) ( $f['label'] ?? $schluessel ) ),
			'breite'     => $b,
			'hoehe'      => $h,
			'frei'       => $frei,
			'verhaeltnis' => $frei ? '' : self::verhaeltnis( $b, $h ),
			'ausgabe'    => 'auto' === ( $f['ausgabe'] ?? '' ) ? 'auto' : 'jpg',
			'min_breite' => (int) ( $f['min_breite'] ?? round( $b * 0.6 ) ),
			'modul'      => sanitize_text_field( (string) ( $f['modul'] ?? '' ) ),
			'verwendung' => sanitize_text_field( (string) ( $f['verwendung'] ?? '' ) ),
		);
		self::$formate[ $schluessel ]['hinweis'] = self::hinweis_text( self::$formate[ $schluessel ] );
		return true;
	}

	/** 1600 × 900 → „16:9“ */
	public static function verhaeltnis( int $b, int $h ): string {
		$a = $b;
		$c = $h;
		while ( $c ) {
			[ $a, $c ] = array( $c, $a % $c );
		}
		$x = intdiv( $b, $a );
		$y = intdiv( $h, $a );
		return $x > 32 ? number_format( $b / $h, 2, ',', '' ) . ':1' : $x . ':' . $y;
	}

	private static function hinweis_text( array $f ): string {
		if ( $f['frei'] ) {
			return sprintf( 'Empfohlen: höchstens %d × %d px, beliebiges Seitenverhältnis. JPG, PNG oder WebP%s. Nach der Auswahl können Sie Größe und Ausschnitt anpassen.', $f['breite'], $f['hoehe'], 'auto' === $f['ausgabe'] ? ' (PNG mit transparentem Hintergrund bleibt erhalten)' : '' );
		}
		$lage = $f['breite'] > $f['hoehe'] ? 'Querformat ' : ( $f['breite'] < $f['hoehe'] ? 'Hochformat ' : '' );
		return sprintf( 'Empfohlen: %d × %d px (%s%s), mindestens %d px breit. JPG, PNG oder WebP. Nach der Auswahl wählen Sie den Ausschnitt; das Bild wird passend zugeschnitten.', $f['breite'], $f['hoehe'], $lage, $f['verhaeltnis'], $f['min_breite'] );
	}

	/** @return array<string, array<string, mixed>> */
	public static function alle(): array {
		return self::$formate;
	}

	public static function hole( string $schluessel ): ?array {
		return self::$formate[ sanitize_key( $schluessel ) ] ?? null;
	}

	/** Skript und Stil für die Bildbearbeitung – im Admin und auf der Website verfügbar. */
	public static function skripte(): void {
		wp_register_style( 'ldm-bildbearbeitung', LDM_CORE_URL . 'assets/bildbearbeitung.css', array(), LDM_CORE_VERSION );
		wp_register_script( 'ldm-bildbearbeitung', LDM_CORE_URL . 'assets/bildbearbeitung.js', array(), LDM_CORE_VERSION, true );
		wp_add_inline_script( 'ldm-bildbearbeitung', 'window.LDM_BILDFORMATE=' . wp_json_encode( self::$formate ) . ';', 'before' );
		// Das Skript bringt seinen Stil selbst mit (lädt ihn beim ersten Öffnen nach).
		wp_add_inline_script( 'ldm-bildbearbeitung', 'window.LDM_BILD_CSS=' . wp_json_encode( LDM_CORE_URL . 'assets/bildbearbeitung.css?ver=' . LDM_CORE_VERSION ) . ';', 'before' );
	}
}
