<?php
/**
 * Ein möglicher Ablauf der Fahrt.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

/**
 * Tagesfahrt, „Bus bleibt vor Ort“ oder „Bus fährt leer heim und holt wieder ab“.
 */
final class Scenario {

	public const DAY_TRIP   = 'day_trip';
	public const STAY       = 'stay';
	public const EMPTY_RUNS = 'empty_runs';

	/**
	 * Konstruktor.
	 *
	 * @param string              $key            Art des Ablaufs.
	 * @param array<int, DutyDay> $days           Einsatztage.
	 * @param int                 $nights_on_site Übernachtungen der Fahrer am Zielort.
	 * @param string|null         $error          Fehlergrund (z. B. return_before_arrival).
	 */
	public function __construct(
		public readonly string $key,
		public readonly array $days,
		public readonly int $nights_on_site = 0,
		public readonly ?string $error = null
	) {
	}

	/**
	 * Ablauf mit Fehler.
	 *
	 * @param string $key   Art des Ablaufs.
	 * @param string $error Fehlergrund.
	 */
	public static function failed( string $key, string $error ): self {
		return new self( $key, array(), 0, $error );
	}

	/**
	 * Ist der Ablauf mit Lenk- und Ruhezeiten machbar?
	 */
	public function is_feasible(): bool {
		if ( null !== $this->error || array() === $this->days ) {
			return false;
		}
		foreach ( $this->days as $day ) {
			if ( 0 === $day->drivers ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Höchste Fahrerzahl über alle Tage.
	 */
	public function drivers(): int {
		$max = 0;
		foreach ( $this->days as $day ) {
			$max = max( $max, $day->drivers );
		}
		return $max;
	}

	/**
	 * Summe der Kilometer.
	 */
	public function km(): float {
		return array_sum( array_map( static fn( DutyDay $d ) => $d->km, $this->days ) );
	}

	/**
	 * Alle gefahrenen Strecken (für die Maut).
	 *
	 * @return array<int, Leg>
	 */
	public function legs(): array {
		$legs = array();
		foreach ( $this->days as $day ) {
			array_push( $legs, ...$day->legs );
		}
		return $legs;
	}

	/**
	 * Für den Rechenweg.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'key'            => $this->key,
			'km'             => round( $this->km(), 1 ),
			'drivers'        => $this->drivers(),
			'nights_on_site' => $this->nights_on_site,
			'days'           => array_map( static fn( DutyDay $d ) => $d->to_array(), $this->days ),
		);
	}
}
