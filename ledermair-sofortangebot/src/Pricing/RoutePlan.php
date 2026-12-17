<?php
/**
 * Alle Strecken einer Fahrt inklusive Leerfahrten.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

/**
 * Bündelt die Streckenabschnitte, die das Routing für eine Anfrage ermittelt:
 *
 *   Depot → Start (approach, leer)
 *   Start → Zwischenstopps → Ziel (outbound)
 *   Ziel → Zwischenstopps → Start (inbound)
 *   Start → Depot (deadhead, leer)
 *   Depot ↔ Ziel (depot_destination, leer; nur für mehrtägige Fahrten „Bus fährt heim“)
 */
final class RoutePlan {

	/**
	 * Konstruktor.
	 *
	 * @param Leg                                   $approach          Leerfahrt Depot → Start.
	 * @param Leg                                   $outbound          Hinfahrt Start → Ziel (inkl. Zwischenstopps).
	 * @param Leg                                   $inbound           Rückfahrt Ziel → Start (inkl. Zwischenstopps).
	 * @param Leg                                   $deadhead          Leerfahrt Start → Depot.
	 * @param Leg|null                              $depot_destination Leerfahrt Depot ↔ Ziel (eine Richtung), optional.
	 * @param array<int, array{0: float, 1: float}> $geometry Vereinfachte Linie Start → Ziel → Start (nur für die Karte).
	 */
	public function __construct(
		public readonly Leg $approach,
		public readonly Leg $outbound,
		public readonly Leg $inbound,
		public readonly Leg $deadhead,
		public readonly ?Leg $depot_destination = null,
		public readonly array $geometry = array(),
		public readonly array $segments = array() // ab 1.3.0: Teilstrecken der Kundenfahrt in Fahrtreihenfolge [km, minutes] (für den Fahrplan)
	) {
	}

	/**
	 * Erstellt den Plan aus einem Array.
	 *
	 * @param array<string, mixed> $data Daten je Abschnitt.
	 */
	public static function from_array( array $data ): self {
		return new self(
			Leg::from_array( (array) ( $data['approach'] ?? array() ) ),
			Leg::from_array( (array) ( $data['outbound'] ?? array() ) ),
			Leg::from_array( (array) ( $data['inbound'] ?? array() ) ),
			Leg::from_array( (array) ( $data['deadhead'] ?? array() ) ),
			isset( $data['depot_destination'] ) ? Leg::from_array( (array) $data['depot_destination'] ) : null,
			array(),
			array_values( array_map( static fn( $x ) => array( 'km' => (float) ( $x['km'] ?? 0 ), 'minutes' => (int) ( $x['minutes'] ?? 0 ) ), (array) ( $data['segments'] ?? array() ) ) )
		);
	}

	/**
	 * Für Speicherung und Rechenweg.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'approach'          => $this->approach->to_array(),
			'outbound'          => $this->outbound->to_array(),
			'inbound'           => $this->inbound->to_array(),
			'deadhead'          => $this->deadhead->to_array(),
			'depot_destination' => $this->depot_destination?->to_array(),
			'segments'          => $this->segments,
		);
	}
}
