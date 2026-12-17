<?php
/**
 * Ergebnis des QuoteService.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Quote;

use Ledermair\Quote\Pricing\QuoteResult;
use Ledermair\Quote\Pricing\RoutePlan;
use Ledermair\Quote\Routing\GeoPoint;

/**
 * Entweder Feldfehler (z. B. Ort nicht gefunden) oder Berechnung mit Token.
 */
final class QuoteOutcome {

	/**
	 * Konstruktor.
	 *
	 * @param array<string, string>            $errors Feldfehler (Feld => Schlüssel).
	 * @param QuoteResult|null                 $result Berechnung.
	 * @param array<int, array<string, mixed>> $flex   Flex-Leiste (leer, wenn nicht gewünscht).
	 * @param string                           $token  Token für die Anfrage.
	 * @param array<string, GeoPoint>          $places Gefundene Orte (start, destination, stop_N).
	 * @param RoutePlan|null                   $route  Strecken.
	 */
	public function __construct(
		public readonly array $errors = array(),
		public readonly ?QuoteResult $result = null,
		public readonly array $flex = array(),
		public readonly string $token = '',
		public readonly array $places = array(),
		public readonly ?RoutePlan $route = null
	) {
	}
}
