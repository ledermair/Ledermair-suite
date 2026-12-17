<?php
/**
 * Geometrie-Hilfen (aus dem Sofortangebot 0.7.0 übernommen).
 *
 * Punkte sind Listen [lat, lng].
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Route;

defined( 'ABSPATH' ) || exit;

/**
 * Abstände, Polylinien, Vereinfachung.
 */
final class Geo {

	private const ERDRADIUS_M = 6371008.8;

	/** A12 Unterinntal: Inntal zwischen Innsbruck-Amras und Kufstein (wie Wienwochen-Baukasten). */
	public const A12_BOX = array(
		'lat_min' => 47.25,
		'lat_max' => 47.62,
		'lng_min' => 11.43,
		'lng_max' => 12.20,
	);

	/**
	 * Polyline (Google/ORS, Präzision 5) dekodieren.
	 *
	 * @param string $kodiert Text.
	 * @return array<int, array{0: float, 1: float}>
	 */
	public static function polyline( string $kodiert ): array {
		$punkte = array();
		$i      = 0;
		$lat    = 0;
		$lng    = 0;
		$laenge = strlen( $kodiert );
		while ( $i < $laenge ) {
			foreach ( array( 'lat', 'lng' ) as $achse ) {
				$ergebnis = 0;
				$shift    = 0;
				do {
					if ( $i >= $laenge ) {
						return $punkte;
					}
					$byte = ord( $kodiert[ $i ] ) - 63;
					++$i;
					$ergebnis |= ( $byte & 0x1f ) << $shift;
					$shift    += 5;
				} while ( $byte >= 0x20 );
				$delta = ( $ergebnis & 1 ) ? ~( $ergebnis >> 1 ) : ( $ergebnis >> 1 );
				if ( 'lat' === $achse ) {
					$lat += $delta;
				} else {
					$lng += $delta;
				}
			}
			$punkte[] = array( $lat / 1e5, $lng / 1e5 );
		}
		return $punkte;
	}

	/**
	 * Luftlinie in Metern.
	 *
	 * @param array $a Punkt.
	 * @param array $b Punkt.
	 */
	public static function abstand( array $a, array $b ): float {
		$lat1 = deg2rad( (float) $a[0] );
		$lat2 = deg2rad( (float) $b[0] );
		$dlat = $lat2 - $lat1;
		$dlng = deg2rad( (float) $b[1] - (float) $a[1] );
		$h    = sin( $dlat / 2 ) ** 2 + cos( $lat1 ) * cos( $lat2 ) * sin( $dlng / 2 ) ** 2;
		return 2 * self::ERDRADIUS_M * asin( min( 1.0, sqrt( $h ) ) );
	}

	/**
	 * Abstand eines Punktes zu einer Strecke in Metern.
	 *
	 * @param array $p Punkt.
	 * @param array $a Anfang.
	 * @param array $b Ende.
	 */
	public static function abstand_zur_strecke( array $p, array $a, array $b ): float {
		$k  = cos( deg2rad( (float) $p[0] ) );
		$ax = ( $a[1] - $p[1] ) * $k;
		$ay = $a[0] - $p[0];
		$bx = ( $b[1] - $p[1] ) * $k;
		$by = $b[0] - $p[0];
		$dx = $bx - $ax;
		$dy = $by - $ay;
		$l2 = $dx * $dx + $dy * $dy;
		$t  = $l2 > 0 ? max( 0.0, min( 1.0, -( $ax * $dx + $ay * $dy ) / $l2 ) ) : 0.0;
		$cx = $ax + $t * $dx;
		$cy = $ay + $t * $dy;
		return deg2rad( sqrt( $cx * $cx + $cy * $cy ) ) * self::ERDRADIUS_M;
	}

	/**
	 * Liegt der Punkt im Bereich der A12 Unterinntal?
	 *
	 * @param array $p Punkt.
	 */
	public static function in_a12( array $p ): bool {
		$b = self::A12_BOX;
		return $p[0] >= $b['lat_min'] && $p[0] <= $b['lat_max'] && $p[1] >= $b['lng_min'] && $p[1] <= $b['lng_max'];
	}

	/**
	 * Linie vereinfachen (Douglas-Peucker), z. B. für Karten.
	 *
	 * @param array $punkte   Punkte.
	 * @param float $toleranz Meter.
	 * @return array<int, array{0: float, 1: float}>
	 */
	public static function vereinfachen( array $punkte, float $toleranz ): array {
		$punkte = array_values( $punkte );
		$n      = count( $punkte );
		if ( $n < 3 ) {
			return $punkte;
		}
		$behalten           = array_fill( 0, $n, false );
		$behalten[0]        = true;
		$behalten[ $n - 1 ] = true;
		$stapel             = array( array( 0, $n - 1 ) );
		while ( $stapel ) {
			list( $erster, $letzter ) = array_pop( $stapel );
			$max                      = 0.0;
			$index                    = -1;
			for ( $i = $erster + 1; $i < $letzter; $i++ ) {
				$d = self::abstand_zur_strecke( $punkte[ $i ], $punkte[ $erster ], $punkte[ $letzter ] );
				if ( $d > $max ) {
					$max   = $d;
					$index = $i;
				}
			}
			if ( $index > 0 && $max > $toleranz ) {
				$behalten[ $index ] = true;
				$stapel[]           = array( $erster, $index );
				$stapel[]           = array( $index, $letzter );
			}
		}
		$out = array();
		foreach ( $punkte as $i => $p ) {
			if ( $behalten[ $i ] ) {
				$out[] = array( round( $p[0], 5 ), round( $p[1], 5 ) );
			}
		}
		return $out;
	}

	/**
	 * Punkt aus verschiedenen Schreibweisen: ['lat'=>…, 'lng'=>…] oder [lat, lng].
	 *
	 * @param mixed $p Eingabe.
	 * @return array{0: float, 1: float}|null
	 */
	public static function punkt( $p ): ?array {
		if ( ! is_array( $p ) ) {
			return null;
		}
		$lat = $p['lat'] ?? $p[0] ?? null;
		$lng = $p['lng'] ?? $p['lon'] ?? $p[1] ?? null;
		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
			return null;
		}
		$lat = (float) $lat;
		$lng = (float) $lng;
		return ( abs( $lat ) <= 90 && abs( $lng ) <= 180 ) ? array( $lat, $lng ) : null;
	}
}
