<?php
/**
 * Preis für einen Bus.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

/**
 * Rechenweg und Nettosumme für einen eingesetzten Bus.
 */
final class BusQuote {

	/**
	 * Konstruktor.
	 *
	 * @param BusClass                  $bus      Bus.
	 * @param array<int, BreakdownLine> $lines    Positionen.
	 * @param array<int, string>        $warnings Hinweise.
	 */
	public function __construct(
		public readonly BusClass $bus,
		public readonly array $lines,
		public readonly array $warnings = array()
	) {
	}

	/**
	 * Nettosumme.
	 */
	public function net(): float {
		return round( array_sum( array_map( static fn( BreakdownLine $l ) => $l->amount, $this->lines ) ), 2 );
	}

	/**
	 * Für Speicherung.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'bus'   => $this->bus->public_data(),
			'lines' => array_map( static fn( BreakdownLine $l ) => $l->to_array(), $this->lines ),
			'net'   => $this->net(),
		);
	}
}
