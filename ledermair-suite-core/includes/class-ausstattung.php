<?php
/**
 * Liste der Ausstattungsmerkmale (gemeinsam für alle Module).
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Ausstattung von Bustypen und Fahrzeugen.
 *
 * Die Schlüssel entsprechen der Reisebuchung, ergänzt um „kueche“ und „anhaenger“
 * aus dem Sofortangebot.
 */
final class Ausstattung {

	/**
	 * Alle Merkmale: Schlüssel => Bezeichnung.
	 *
	 * @return array<string, string>
	 */
	public static function liste(): array {
		$liste = array(
			'wc'        => 'WC',
			'klima'     => 'Klimaanlage',
			'wlan'      => 'WLAN',
			'usb'       => 'USB-Steckdosen',
			'kaffee'    => 'Kaffeemaschine',
			'kuehl'     => 'Kühlschrank',
			'kueche'    => 'Bordküche',
			'monitor'   => 'Monitore / DVD',
			'gurt'      => 'Sicherheitsgurte',
			'lampe'     => 'Leselampen',
			'panorama'  => 'Panoramafenster',
			'koffer'    => 'Großer Kofferraum',
			'lift'      => 'Rollstuhllift / barrierefrei',
			'anhaenger' => 'Anhängerkupplung',
			'oldtimer'  => 'Oldtimer',
		);
		/**
		 * Weitere Ausstattungsmerkmale ergänzen.
		 *
		 * @param array<string, string> $liste Schlüssel => Bezeichnung.
		 */
		return (array) apply_filters( 'ldm_ausstattung_liste', $liste );
	}

	/**
	 * Nur bekannte Schlüssel behalten, Reihenfolge wie in der Liste.
	 *
	 * @param mixed $werte Liste von Schlüsseln.
	 * @return array<int, string>
	 */
	public static function bereinigen( $werte ): array {
		$werte = array_map( 'strval', (array) $werte );
		return array_values( array_filter( array_keys( self::liste() ), static fn( $k ) => in_array( $k, $werte, true ) ) );
	}

	/**
	 * Schlüssel aus dem Sofortangebot in Core-Schlüssel übersetzen.
	 *
	 * @param array<int, string> $werte Schlüssel des Sofortangebots.
	 * @return array<int, string>
	 */
	public static function aus_sofortangebot( array $werte ): array {
		$map = array(
			'wc'              => 'wc',
			'wifi'            => 'wlan',
			'kitchen'         => 'kueche',
			'tow_hitch'       => 'anhaenger',
			'wheelchair_lift' => 'lift',
			'air_condition'   => 'klima',
			'usb'             => 'usb',
		);
		$out = array();
		foreach ( $werte as $w ) {
			$w = (string) $w;
			if ( isset( $map[ $w ] ) ) {
				$out[] = $map[ $w ];
			} elseif ( isset( self::liste()[ $w ] ) ) {
				$out[] = $w;
			}
		}
		return self::bereinigen( $out );
	}
}
