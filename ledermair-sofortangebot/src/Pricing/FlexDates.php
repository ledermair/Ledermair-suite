<?php
/**
 * „Ich bin flexibel“: Preise für ±3 Tage.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

use DateTimeImmutable;

/**
 * Rechnet dieselbe Fahrt für mehrere Tage rund um das Wunschdatum.
 * Die Route bleibt gleich – es wird also nur einmal geroutet.
 */
final class FlexDates {

	/**
	 * Konstruktor.
	 *
	 * @param PriceCalculator $calculator Preisrechner.
	 */
	public function __construct( private readonly PriceCalculator $calculator ) {
	}

	/**
	 * Preisleiste.
	 *
	 * @param TripInput         $trip  Fahrt am Wunschdatum.
	 * @param RoutePlan         $route Strecken.
	 * @param DateTimeImmutable $now   Jetzt.
	 * @param int               $range Tage vor und nach dem Wunschdatum.
	 *
	 * @return array<int, array{offset: int, date: string, weekday: int, status: string, low: float, high: float, best: bool}>
	 */
	public function calculate( TripInput $trip, RoutePlan $route, DateTimeImmutable $now, int $range = 3 ): array {
		$rows = array();
		for ( $offset = -$range; $offset <= $range; $offset++ ) {
			$shifted = $trip->shifted( $offset );
			$result  = $this->calculator->calculate( $shifted, $route, $now, false );
			$rows[]  = array(
				'offset'  => $offset,
				'date'    => $shifted->out_date->format( 'Y-m-d' ),
				'weekday' => (int) $shifted->out_date->format( 'N' ),
				'status'  => $result->status->value,
				'low'     => $result->low,
				'high'    => $result->high,
				'best'    => false,
			);
		}

		// Günstigster Tag; bei Gleichstand der Tag, der am nächsten am Wunschdatum liegt.
		$best = null;
		foreach ( $rows as $i => $row ) {
			if ( QuoteStatus::OK->value !== $row['status'] ) {
				continue;
			}
			if ( null === $best
				|| $row['low'] < $rows[ $best ]['low']
				|| ( $row['low'] === $rows[ $best ]['low'] && abs( $row['offset'] ) < abs( $rows[ $best ]['offset'] ) )
			) {
				$best = $i;
			}
		}
		if ( null !== $best ) {
			$rows[ $best ]['best'] = true;
		}

		return $rows;
	}
}
