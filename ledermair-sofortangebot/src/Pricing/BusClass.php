<?php
/**
 * Eine Busklasse aus dem Fuhrpark.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

/**
 * Busklasse mit Sitzplätzen, Preisen und Ausstattung.
 */
final class BusClass {

	/**
	 * Konstruktor.
	 *
	 * @param string             $id          Eindeutiger Schlüssel, z. B. "reisebus-50".
	 * @param string             $name        Anzeigename.
	 * @param int                $seats       Sitzplätze für Fahrgäste.
	 * @param float              $price_km    Preis pro km (netto).
	 * @param float              $price_hour  Preis pro Einsatzstunde (netto).
	 * @param float              $min_price   Mindestpreis pro Einsatztag (netto).
	 * @param int                $axles       Achsen (für die Maut).
	 * @param array<int, string> $equipment   Ausstattung, z. B. wc, wifi, kitchen, tow_hitch, wheelchair_lift.
	 * @param int                $image_id    Mediathek-ID des Fotos.
	 * @param int                $seatplan_id Mediathek-ID des Sitzplans.
	 * @param float              $day_rate    Optionaler Tagessatz (netto); > 0 ersetzt den Stundensatz.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $name,
		public readonly int $seats,
		public readonly float $price_km,
		public readonly float $price_hour,
		public readonly float $min_price,
		public readonly int $axles = 2,
		public readonly array $equipment = array(),
		public readonly int $image_id = 0,
		public readonly int $seatplan_id = 0,
		public readonly float $day_rate = 0.0
	) {
	}

	/**
	 * Hat der Bus eine bestimmte Ausstattung?
	 *
	 * @param string $feature Schlüssel der Ausstattung.
	 */
	public function has( string $feature ): bool {
		return '' === $feature || in_array( $feature, $this->equipment, true );
	}

	/**
	 * Für Speicherung und Rechenweg (ohne Preise – die bleiben intern).
	 *
	 * @return array<string, mixed>
	 */
	public function public_data(): array {
		return array(
			'id'          => $this->id,
			'name'        => $this->name,
			'seats'       => $this->seats,
			'equipment'   => $this->equipment,
			'image_id'    => $this->image_id,
			'seatplan_id' => $this->seatplan_id,
		);
	}
}
