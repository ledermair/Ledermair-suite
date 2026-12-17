<?php
/**
 * Sitzplan eines Fahrzeugs.
 *
 * Format (kompatibel zur Reisebuchung): Liste von Reihen, jede Reihe hat genau 5 Felder
 * (2 links, Gang, 2 rechts). Zeichen je Feld:
 *   S = Sitz (Fahrgast)          R = Reiseleitung (Sitz, nicht buchbar)
 *   D = Tür                      W = WC
 *   . = leer
 * Die Platznummern vergibt das System Reihe für Reihe von links nach rechts (S und R zählen).
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Prüfen, zählen, umwandeln.
 */
final class Sitzplan {

	public const MUSTER   = '/^[SRDW.]{5}$/';
	public const MAX_REIHEN = 40;

	/**
	 * Sitzplan bereinigen: nur gültige Reihen.
	 *
	 * @param mixed $reihen Liste oder JSON-Text.
	 * @return array<int, string>
	 */
	public static function bereinigen( $reihen ): array {
		if ( is_string( $reihen ) ) {
			$reihen = json_decode( $reihen, true );
		}
		if ( ! is_array( $reihen ) ) {
			return array();
		}
		$out = array();
		foreach ( $reihen as $r ) {
			$r = strtoupper( trim( (string) $r ) );
			if ( preg_match( self::MUSTER, $r ) ) {
				$out[] = $r;
			}
			if ( count( $out ) >= self::MAX_REIHEN ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Fahrgastplätze (S).
	 *
	 * @param array<int, string> $reihen Sitzplan.
	 */
	public static function fahrgastplaetze( array $reihen ): int {
		$n = 0;
		foreach ( $reihen as $r ) {
			$n += substr_count( $r, 'S' );
		}
		return $n;
	}

	/**
	 * Alle nummerierten Plätze (S + R).
	 *
	 * @param array<int, string> $reihen Sitzplan.
	 */
	public static function plaetze_gesamt( array $reihen ): int {
		$n = 0;
		foreach ( $reihen as $r ) {
			$n += substr_count( $r, 'S' ) + substr_count( $r, 'R' );
		}
		return $n;
	}

	/**
	 * Nicht buchbare Platznummern (R).
	 *
	 * @param array<int, string> $reihen Sitzplan.
	 * @return array<int, int>
	 */
	public static function gesperrte_plaetze( array $reihen ): array {
		$n   = 0;
		$out = array();
		foreach ( $reihen as $r ) {
			for ( $k = 0; $k < 5; $k++ ) {
				if ( 'S' === $r[ $k ] ) {
					++$n;
				} elseif ( 'R' === $r[ $k ] ) {
					$out[] = ++$n;
				}
			}
		}
		return $out;
	}

	/**
	 * Älteres Format der Reisebuchung (rows_def, door_mid, blocked) umwandeln.
	 * Entspricht legacy_layout() der Reisebuchung 1.3.1.
	 *
	 * @param string $rows_def z. B. "12x4,5".
	 * @param int    $door_mid Mitteltür nach Reihe x (0 = keine).
	 * @param string $blocked  Gesperrte Platznummern, kommagetrennt.
	 * @return array<int, string>
	 */
	public static function aus_altformat( string $rows_def, int $door_mid, string $blocked ): array {
		$map    = array(
			1 => 'S....',
			2 => 'SS...',
			3 => 'SS.S.',
			4 => 'SS.SS',
			5 => 'SSSSS',
			6 => 'SSSSS',
		);
		$anzahl = array();
		foreach ( explode( ',', $rows_def ) as $teil ) {
			$teil = trim( str_replace( array( '×', 'X' ), 'x', $teil ) );
			if ( '' === $teil ) {
				continue;
			}
			if ( preg_match( '/^(\d+)\s*x\s*(\d+)$/', $teil, $m ) ) {
				for ( $i = 0; $i < min( 40, (int) $m[1] ); $i++ ) {
					$anzahl[] = (int) $m[2];
				}
			} elseif ( ctype_digit( $teil ) ) {
				$anzahl[] = (int) $teil;
			}
		}
		$reihen = array();
		foreach ( $anzahl as $i => $c ) {
			if ( isset( $map[ $c ] ) ) {
				$reihen[] = $map[ $c ];
			}
			if ( $door_mid && $door_mid === $i + 1 ) {
				$reihen[] = '...DD';
			}
		}
		$gesperrt = array_map( 'intval', explode( ',', $blocked ) );
		$n        = 0;
		foreach ( $reihen as &$r ) {
			for ( $k = 0; $k < 5; $k++ ) {
				if ( 'S' === $r[ $k ] && in_array( ++$n, $gesperrt, true ) ) {
					$r[ $k ] = 'R';
				}
			}
		}
		unset( $r );
		return self::bereinigen( $reihen );
	}

	/**
	 * Vorlagen für den Editor.
	 *
	 * @return array<string, array{name: string, reihen: array<int, string>}>
	 */
	public static function vorlagen(): array {
		$reisebus = array_merge( array( 'RS.SS' ), array_fill( 0, 5, 'SS.SS' ), array( 'SS.DD' ), array_fill( 0, 5, 'SS.SS' ), array( 'SS.W.' ), array( 'SSSSS' ) );
		return array(
			'leer'      => array(
				'name'   => 'Leer (eine Reihe)',
				'reihen' => array( '.....' ),
			),
			'kleinbus'  => array(
				'name'   => 'Kleinbus (ca. 19 Plätze)',
				'reihen' => array_merge( array( 'R..DD' ), array_fill( 0, 5, 'SS.S.' ), array( 'SSSS.' ) ),
			),
			'reisebus'  => array(
				'name'   => 'Reisebus mit Mitteltür und WC',
				'reihen' => $reisebus,
			),
		);
	}
}
