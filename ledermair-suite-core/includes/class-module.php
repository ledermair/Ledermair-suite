<?php
/**
 * Verzeichnis der angemeldeten Module.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Module melden sich über ldm_modul_registrieren() an.
 */
final class Module {

	/**
	 * Angemeldete Module.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $module = array();

	/**
	 * Modul anmelden.
	 *
	 * @param array<string, mixed> $m kuerzel (Pflicht), name, version, api (benötigter API-Stand), datei,
	 *                                shortcodes (ab 0.3.0, optional): Liste [tag, beschreibung, attribute (Name => Erklärung), beispiel].
	 * @return true|\WP_Error
	 */
	public static function registrieren( array $m ) {
		$kuerzel = sanitize_key( (string) ( $m['kuerzel'] ?? '' ) );
		if ( '' === $kuerzel ) {
			return new \WP_Error( 'ldm_modul', 'Modul ohne Kürzel kann nicht angemeldet werden.' );
		}
		$api                     = max( 1, (int) ( $m['api'] ?? 1 ) );
		self::$module[ $kuerzel ] = array(
			'kuerzel'  => $kuerzel,
			'name'     => sanitize_text_field( (string) ( $m['name'] ?? $kuerzel ) ),
			'version'  => sanitize_text_field( (string) ( $m['version'] ?? '' ) ),
			'api'      => $api,
			'passt'    => $api <= LDM_CORE_API,
			// Ab API 6: eigenes Hauptmenü des Moduls; der Core ordnet es unter „Ledermair“ ein.
			'menue'    => sanitize_text_field( (string) ( $m['menue'] ?? '' ) ),
			// Ab API 7: welche Arten von Rabattcodes das Modul verrechnen kann (siehe Rabatte::ARTEN).
			'rabattarten' => array_values( array_intersect( array_map( 'sanitize_key', (array) ( $m['rabattarten'] ?? array() ) ), array_keys( Rabatte::ARTEN ) ) ),
		);
		foreach ( (array) ( $m['shortcodes'] ?? array() ) as $sc ) {
			$sc = self::shortcode_bereinigen( (array) $sc, self::$module[ $kuerzel ]['name'] );
			if ( $sc ) {
				self::$shortcodes[ $sc['tag'] ] = $sc;
			}
		}
		return true;
	}

	/**
	 * Von Modulen angemeldete Shortcodes.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $shortcodes = array();

	/**
	 * Shortcodes der Suite-Plugins, die sich (noch) nicht selbst anmelden – werden angezeigt, wenn das Plugin aktiv ist.
	 */
	private const BEKANNTE_SHORTCODES = array(
		array(
			'tag'          => 'ledermair_reisen',
			'modul'        => 'Reisebuchung',
			'beschreibung' => 'Reiseübersicht mit Filtern, Sitzplatzwahl und Buchung.',
			'attribute'    => array(
				'spalten' => 'Anzahl Spalten der Reiseübersicht (Standard 3)',
				'breite'  => '„normal“ oder „voll“ (volle Seitenbreite)',
				'theme'   => '„light“, „dark“ oder „auto“ (nach Geräte-Einstellung)',
			),
			'beispiel'     => '[ledermair_reisen spalten="3"]',
		),
		array(
			'tag'          => 'ledermair_sofortangebot',
			'modul'        => 'Sofortangebot',
			'beschreibung' => 'Formular für die unverbindliche Preisspanne mit Anfrage. Alternativ als Block „Sofortangebot“.',
			'attribute'    => array(
				'title' => 'Überschrift über dem Formular',
				'intro' => 'Einleitungstext (leer = keiner)',
			),
			'beispiel'     => '[ledermair_sofortangebot title="Busreise anfragen"]',
		),
		array(
			'tag'          => 'tirol_erfahren',
			'modul'        => 'Tirol erFAHREN',
			'beschreibung' => 'Touren-Katalog mit WKO-Preisrechner und Anfrage.',
			'attribute'    => array(
				'logo'   => '„0“ blendet das Ledermair-Logo der App aus',
				'footer' => '„0“ blendet die Fußzeile der App aus',
				'theme'  => '„light“, „dark“ oder „auto“',
			),
			'beispiel'     => '[tirol_erfahren logo="0"]',
		),
		array(
			'tag'          => 'wienwochen_baukasten',
			'modul'        => 'Wienwochen-Baukasten',
			'beschreibung' => 'Baukasten für Wienwochen mit Wochenraster und Angebot. Alternativ als Block „Wienwochen-Baukasten“.',
			'attribute'    => array(),
			'beispiel'     => '[wienwochen_baukasten]',
		),
	);

	/**
	 * Eintrag prüfen.
	 *
	 * @param array<string, mixed> $sc    Eintrag.
	 * @param string               $modul Name des Moduls.
	 * @return array<string, mixed>|null
	 */
	private static function shortcode_bereinigen( array $sc, string $modul ): ?array {
		$tag = sanitize_key( (string) ( $sc['tag'] ?? '' ) );
		if ( '' === $tag ) {
			return null;
		}
		$attr = array();
		foreach ( (array) ( $sc['attribute'] ?? array() ) as $name => $text ) {
			$attr[ sanitize_key( (string) $name ) ] = sanitize_text_field( (string) $text );
		}
		return array(
			'tag'          => $tag,
			'modul'        => sanitize_text_field( (string) ( $sc['modul'] ?? $modul ) ),
			'beschreibung' => sanitize_text_field( (string) ( $sc['beschreibung'] ?? '' ) ),
			'attribute'    => $attr,
			'beispiel'     => sanitize_text_field( (string) ( $sc['beispiel'] ?? '[' . $tag . ']' ) ),
		);
	}

	/**
	 * Alle Shortcodes der Suite, die auf dieser Website verfügbar sind (angemeldete zuerst, dann bekannte aktiver Plugins).
	 *
	 * @return array<string, array<string, mixed>> tag => tag, modul, beschreibung, attribute, beispiel, aktiv
	 */
	public static function shortcodes(): array {
		$liste = self::$shortcodes;
		foreach ( self::BEKANNTE_SHORTCODES as $sc ) {
			if ( ! isset( $liste[ $sc['tag'] ] ) && shortcode_exists( $sc['tag'] ) ) {
				$liste[ $sc['tag'] ] = $sc;
			}
		}
		/**
		 * Weitere Shortcodes für die Übersicht ergänzen.
		 *
		 * @param array<string, array<string, mixed>> $liste tag => Eintrag.
		 */
		$liste = (array) apply_filters( 'ldm_shortcodes', $liste );
		foreach ( $liste as $tag => $sc ) {
			$liste[ $tag ]['aktiv'] = shortcode_exists( (string) $tag );
		}
		uasort( $liste, static fn( $a, $b ) => strcmp( (string) $a['modul'], (string) $b['modul'] ) );
		return $liste;
	}

	/**
	 * Alle angemeldeten Module.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function alle(): array {
		return self::$module;
	}

	/**
	 * Bekannte Modul-Kürzel für die Auswahl „in welchen Modulen wählbar“.
	 * Auch Module, die noch nicht angemeldet sind, damit Bustypen vorab zugeordnet werden können.
	 *
	 * @return array<string, string>
	 */
	public static function auswahl(): array {
		$liste = array(
			'az' => 'Ausflugsziele & Incentives',
			'te' => 'Tirol erFAHREN',
			'ww' => 'Wienwochen-Baukasten',
			'sa' => 'Sofortangebot',
			'rb' => 'Reisebuchung',
			'ot' => 'Oldtimer',
		);
		foreach ( self::$module as $k => $m ) {
			$liste[ $k ] = $m['name'];
		}
		return $liste;
	}
}
