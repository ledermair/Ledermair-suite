<?php
/**
 * Eine Zeile im Rechenweg.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

/**
 * Schlüssel + Werte + Betrag. Die Beschriftung (übersetzbar) erzeugt später die
 * WordPress-Schicht anhand des Schlüssels.
 *
 * Schlüssel: km, hours, min_price, surcharge, rental, second_driver, driver_overnight, toll, extra.
 */
final class BreakdownLine {

	/**
	 * Konstruktor.
	 *
	 * @param string               $key    Art der Position.
	 * @param array<string, mixed> $params Werte für die Beschriftung (z. B. km und Satz).
	 * @param float                $amount Betrag netto.
	 */
	public function __construct(
		public readonly string $key,
		public readonly array $params,
		public readonly float $amount
	) {
	}

	/**
	 * Für Speicherung.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'key'    => $this->key,
			'params' => $this->params,
			'amount' => $this->amount,
		);
	}
}
