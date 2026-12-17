<?php
/**
 * Ein Einsatztag eines Busses.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

use DateTimeImmutable;

/**
 * Kilometer, Lenkzeit, Schichtzeit und Fahrerzahl eines Tages.
 */
final class DutyDay {

	/**
	 * Konstruktor.
	 *
	 * @param DateTimeImmutable $date          Tag.
	 * @param string            $kind          travel (Anreise/Rückreise) oder local (Tag am Zielort).
	 * @param float             $km            Kilometer.
	 * @param int               $drive_minutes Lenkzeit.
	 * @param int               $shift_minutes Schichtzeit (Einsatz von Abfahrt bis Rückkehr Depot inkl. Rüstzeit).
	 * @param array<int, Leg>   $legs          Gefahrene Strecken (für die Maut).
	 * @param int               $drivers       Benötigte Fahrer (0 = nicht machbar).
	 */
	public function __construct(
		public readonly DateTimeImmutable $date,
		public readonly string $kind,
		public readonly float $km,
		public readonly int $drive_minutes,
		public readonly int $shift_minutes,
		public readonly array $legs,
		public readonly int $drivers
	) {
	}

	/**
	 * Für den Rechenweg.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'date'    => $this->date->format( 'Y-m-d' ),
			'kind'    => $this->kind,
			'km'      => round( $this->km, 1 ),
			'drive'   => $this->drive_minutes,
			'shift'   => $this->shift_minutes,
			'drivers' => $this->drivers,
		);
	}
}
