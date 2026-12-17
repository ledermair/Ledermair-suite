<?php
/**
 * Ein vom Besucher angegebener Ort.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Quote;

use Ledermair\Quote\Routing\GeoPoint;

/**
 * Text und – falls aus den Vorschlägen gewählt – Koordinaten.
 */
final class PlaceInput {

	/**
	 * Konstruktor.
	 *
	 * @param string $label Text.
	 * @param ?float $lat   Breite (aus Vorschlag).
	 * @param ?float $lng   Länge (aus Vorschlag).
	 */
	public function __construct(
		public readonly string $label,
		public readonly ?float $lat = null,
		public readonly ?float $lng = null
	) {
	}

	/**
	 * Hat der Ort gültige Koordinaten?
	 */
	public function has_coordinates(): bool {
		return null !== $this->lat && null !== $this->lng
			&& $this->lat >= -90 && $this->lat <= 90 && $this->lng >= -180 && $this->lng <= 180;
	}

	/**
	 * Als GeoPoint (nur mit Koordinaten).
	 */
	public function point(): ?GeoPoint {
		return $this->has_coordinates() ? new GeoPoint( (float) $this->lat, (float) $this->lng, $this->label ) : null;
	}
}
