<?php
/**
 * Ablauf einer Preisanfrage: Orte → Route → Preis → Token.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Quote;

use DateTimeImmutable;
use Ledermair\Quote\Pricing\FlexDates;
use Ledermair\Quote\Pricing\PriceCalculator;
use Ledermair\Quote\Pricing\Stop;
use Ledermair\Quote\Routing\Geocoder;
use Ledermair\Quote\Routing\GeoPoint;
use Ledermair\Quote\Routing\CoreRoutePlanner;
use Ledermair\Quote\Routing\RoutingException;

/**
 * Reines PHP (alle Dienste werden übergeben) – dadurch mit Test-Attrappen prüfbar.
 */
final class QuoteService {

	public const TOKEN_TTL = 3600;

	/**
	 * Konstruktor.
	 *
	 * @param Geocoder        $geocoder   Ortssuche.
	 * @param CoreRoutePlanner $planner   Routenplanung.
	 * @param PriceCalculator $calculator Preisrechner.
	 * @param TokenStore      $tokens     Ablage für die Anfrage.
	 */
	public function __construct(
		private readonly Geocoder $geocoder,
		private readonly CoreRoutePlanner $planner,
		private readonly PriceCalculator $calculator,
		private readonly TokenStore $tokens
	) {
	}

	/**
	 * Preisanfrage bearbeiten.
	 *
	 * @param QuoteRequest      $request Geprüfte Anfrage.
	 * @param DateTimeImmutable $now     Jetzt.
	 *
	 * @throws RoutingException Wenn Ortssuche oder Routing technisch scheitern.
	 */
	public function quote( QuoteRequest $request, DateTimeImmutable $now ): QuoteOutcome {
		// 1. Orte auflösen (Vorschläge haben schon Koordinaten, freie Texte werden gesucht).
		$errors = array();
		$places = array();

		$places['start'] = $this->resolve( $request->start );
		if ( null === $places['start'] ) {
			$errors['start'] = 'place_not_found';
		}
		$places['destination'] = $this->resolve( $request->destination );
		if ( null === $places['destination'] ) {
			$errors['destination'] = 'place_not_found';
		}

		$out  = array();
		$back = array();
		foreach ( $request->stops as $i => $entry ) {
			// Stopp ohne Ort: zählt nur als Zeit.
			if ( null === $entry['place'] ) {
				continue;
			}
			$point = $this->resolve( $entry['place'] );
			if ( null === $point ) {
				$errors[ "stops.$i.place" ] = 'place_not_found';
				continue;
			}
			$places[ 'stop_' . $i ] = $point;
			if ( Stop::BACK === $entry['stop']->direction ) {
				$back[] = $point;
			} else {
				$out[] = $point;
			}
		}
		if ( array() !== $errors ) {
			return new QuoteOutcome( $errors );
		}

		// Orte in Fahrtreihenfolge: Start → Stopps hin → Ziel → Stopps zurück (für Karte und Zusammenfassung).
		$ordered = array( 'start' => $places['start'] );
		foreach ( $request->stops as $i => $entry ) {
			if ( isset( $places[ 'stop_' . $i ] ) && Stop::BACK !== $entry['stop']->direction ) {
				$ordered[ 'stop_' . $i ] = $places[ 'stop_' . $i ];
			}
		}
		$ordered['destination'] = $places['destination'];
		foreach ( $request->stops as $i => $entry ) {
			if ( isset( $places[ 'stop_' . $i ] ) && Stop::BACK === $entry['stop']->direction ) {
				$ordered[ 'stop_' . $i ] = $places[ 'stop_' . $i ];
			}
		}
		$places = $ordered;

		// 2. Route und Preis.
		$route  = $this->planner->plan( $places['start'], $places['destination'], $out, $back, ! $request->trip->is_day_trip() );
		$result = $this->calculator->calculate( $request->trip, $route, $now );
		$flex   = $request->flexible ? ( new FlexDates( $this->calculator ) )->calculate( $request->trip, $route, $now ) : array();

		// 3. Ablegen – auch „auf Anfrage“ darf angefragt werden, nur ungültige Eingaben nicht.
		$token = '';
		if ( ! in_array( $result->status->value, array( 'invalid' ), true ) ) {
			$token = $this->tokens->save(
				array(
					'created' => $now->getTimestamp(),
					'request' => $request->to_array(),
					'places'  => array_map( static fn( GeoPoint $p ) => $p->to_array(), $places ),
					'route'   => $route->to_array(),
					'result'  => $result->to_array(),
					'flex'    => $flex,
				),
				self::TOKEN_TTL
			);
		}

		return new QuoteOutcome( array(), $result, $flex, $token, $places, $route );
	}

	/**
	 * Ort zu Koordinaten.
	 *
	 * @param PlaceInput $place Ort.
	 *
	 * @throws RoutingException Bei technischen Fehlern der Ortssuche.
	 */
	private function resolve( PlaceInput $place ): ?GeoPoint {
		return $place->point() ?? $this->geocoder->search( $place->label );
	}
}
