<?php
/**
 * Setzt die Preisspanne zusammen – ab 1.0.0 mit der Standard-Kalkulation des Core.
 *
 * Der Core rechnet Busauswahl, Einsatzplanung (Tagesfahrt / Bus bleibt vor Ort / Leerfahrten) und je Bus
 * km, Zeit bzw. Tagessatz, Mindestpreis, Zuschläge, Fahrer:innen und Maut (ldm_kalkulation).
 * Das Sofortangebot ergänzt, was nur hier gilt:
 *  1. Plausibilität: Datum, Vorlauf, Distanz
 *  2. Verfügbarkeit (eigener Bus / Anmietung mit Aufschlag / ausgebucht)
 *  3. Extras (Anhänger usw.)
 *  4. MwSt. (Satz aus dem Core, nach km je Land gewichtet) und Preisspanne mit Rundung
 *  5. Aufpreise für größere Busse (Upgrades)
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

use DateTimeImmutable;
use Ledermair\Quote\Availability\AlwaysAvailable;
use Ledermair\Quote\Availability\AvailabilityProvider;
use Ledermair\Quote\Availability\AvailabilityStatus;
use Ledermair\Quote\Core\Bridge;

/**
 * Preisrechner.
 */
final class PriceCalculator {

	/**
	 * Verfügbarkeit.
	 *
	 * @var AvailabilityProvider
	 */
	private AvailabilityProvider $availability;

	/**
	 * Konstruktor.
	 *
	 * @param PricingConfig             $config       Einstellungen (Flotte und Sätze kommen aus dem Core).
	 * @param AvailabilityProvider|null $availability Verfügbarkeit (Standard: immer frei).
	 */
	public function __construct(
		private readonly PricingConfig $config,
		?AvailabilityProvider $availability = null
	) {
		$this->availability = $availability ?? new AlwaysAvailable();
	}

	/**
	 * Berechnet die Preisspanne (mit Aufpreisen für größere Busse).
	 *
	 * @param TripInput         $trip          Fahrt.
	 * @param RoutePlan         $route         Strecken.
	 * @param DateTimeImmutable $now           Jetzt.
	 * @param bool              $with_upgrades Auch Aufpreise für größere Busse berechnen.
	 */
	public function calculate( TripInput $trip, RoutePlan $route, DateTimeImmutable $now, bool $with_upgrades = true ): QuoteResult {
		$groessere = array();
		$result    = $this->compute( $trip, $route, $now, $groessere );
		if ( ! $with_upgrades || ! $result->is_ok() || 1 !== count( $result->buses ) ) {
			return $result;
		}
		$upgrades = array();
		foreach ( $groessere as $id ) {
			$bus = $this->bus( $id );
			$alt = $this->compute( $trip->with_class( $id ), $route, $now, $egal );
			if ( null === $bus || ! $alt->is_ok() ) {
				continue;
			}
			$upgrades[] = array(
				'id'    => $bus->id,
				'name'  => $bus->name,
				'seats' => $bus->seats,
				'extra' => $this->round_up( max( 0.0, $alt->gross - $result->gross ) ),
				'low'   => $alt->low,
				'high'  => $alt->high,
			);
		}
		return $result->with_upgrades( $upgrades );
	}

	/**
	 * Bustyp aus der Flotte (Core).
	 *
	 * @param string $id Schlüssel.
	 */
	private function bus( string $id ): ?BusClass {
		foreach ( $this->config->fleet as $b ) {
			if ( $b->id === $id ) {
				return $b;
			}
		}
		return null;
	}

	/**
	 * Eigentliche Berechnung.
	 *
	 * @param TripInput         $trip      Fahrt.
	 * @param RoutePlan         $route     Strecken.
	 * @param DateTimeImmutable $now       Jetzt.
	 * @param array|null        $groessere Wird gefüllt: größere Bustypen (für Upgrades).
	 */
	private function compute( TripInput $trip, RoutePlan $route, DateTimeImmutable $now, ?array &$groessere ): QuoteResult {
		$groessere = array();
		if ( ! Bridge::ok() ) {
			return QuoteResult::on_request( 'no_core' );
		}

		// 1. Plausibilität.
		$departure = $trip->departure();
		if ( $departure <= $now ) {
			return QuoteResult::invalid( 'date_in_past' );
		}
		$hours_ahead = ( $departure->getTimestamp() - $now->getTimestamp() ) / 3600;
		if ( $hours_ahead < $this->config->limits['lead_time_hours'] ) {
			return QuoteResult::on_request( 'short_notice' );
		}
		if ( $route->outbound->km > $this->config->limits['max_distance_km'] ) {
			return QuoteResult::on_request( 'too_far' );
		}

		// Wünsche → nötige Ausstattung.
		$noetig = array();
		foreach ( $trip->wishes as $wish ) {
			$req = (string) ( $this->config->extras[ $wish ]['requires'] ?? '' );
			if ( '' !== $req ) {
				$noetig[] = $req;
			}
		}
		$optionen = array(
			'ausstattung' => Bridge::zu_core( $noetig ),
			'bustyp'      => (string) $trip->chosen_class,
			'max_busse'   => $this->config->max_buses,
			'modul'       => Bridge::MODUL,
		);
		if ( count( Bridge::zu_core( $noetig ) ) < count( array_unique( $noetig ) ) ) {
			return QuoteResult::on_request( 'no_matching_bus' );
		}

		// 2. Busauswahl und Verfügbarkeit – der schlechteste Tag zählt.
		$plan = ldm_busplanung( $trip->persons, $optionen );
		if ( ! $plan['moeglich'] ) {
			return QuoteResult::on_request( 'zu_viele_personen' === $plan['grund'] ? 'too_many_persons' : 'no_matching_bus' );
		}
		$availability = AvailabilityStatus::OWN_FREE;
		foreach ( $trip->dates() as $date ) {
			$status = $this->availability->status( $date, (int) $plan['anzahl_busse'] );
			if ( $status->severity() > $availability->severity() ) {
				$availability = $status;
			}
		}
		if ( AvailabilityStatus::BOOKED_OUT === $availability ) {
			return QuoteResult::on_request( 'booked_out' );
		}

		// 3. Kalkulation im Core.
		$stopps = array(
			Stop::OUT  => array(),
			Stop::BACK => array(),
		);
		foreach ( $trip->stops as $stop ) {
			$stopps[ $stop->direction ][] = array(
				'minuten' => $stop->duration( $this->config->stops ),
				'pause'   => StopType::BOARDING !== $stop->type,
			);
		}
		$strecken = array(
			'anfahrt'    => $route->approach->to_core(),
			'hinfahrt'   => $route->outbound->to_core(),
			'rueckfahrt' => $route->inbound->to_core(),
			'heimfahrt'  => $route->deadhead->to_core(),
		);
		if ( null !== $route->depot_destination ) {
			$strecken['hof_ziel'] = $route->depot_destination->to_core();
		}
		$fmt = static fn( int $m ) => sprintf( '%02d:%02d', intdiv( $m, 60 ), $m % 60 );
		$k   = ldm_kalkulation(
			array(
				'abfahrt'            => $trip->out_date->format( 'Y-m-d' ) . ' ' . $fmt( $trip->out_time ),
				'rueckfahrt'         => $trip->back_date->format( 'Y-m-d' ) . ' ' . $fmt( $trip->back_time ),
				'strecken'           => $strecken,
				'stopps_hin'         => $stopps[ Stop::OUT ],
				'stopps_rueck'       => $stopps[ Stop::BACK ],
				'bus_bleibt_vor_ort' => $trip->bus_needed_on_site,
				'personen'           => $trip->persons,
				'reisedaten'         => array_map( static fn( $d ) => $d->format( 'Y-m-d' ), $trip->dates() ),
			),
			$optionen
		);
		if ( ! $k['ok'] ) {
			$map = array(
				'rueckfahrt_vor_ankunft' => 'return_before_arrival',
				'lenkzeit'               => 'driving_time',
				'zu_viele_personen'      => 'too_many_persons',
				'kein_passender_bus'     => 'no_matching_bus',
			);
			$reason = $map[ $k['grund'] ] ?? 'no_core';
			return 'return_before_arrival' === $reason ? QuoteResult::invalid( $reason ) : QuoteResult::on_request( $reason );
		}
		$groessere = (array) $k['groessere'];

		// 4. Je Bus: Rechenweg aus dem Core + Anmietung + Extras.
		$quotes   = array();
		$warnings = array();
		$ust_satz = 0.0;
		$zuschlag = 0.0;
		foreach ( $k['busse'] as $kb ) {
			$bus = $this->bus( (string) $kb['bustyp'] );
			if ( null === $bus ) {
				return QuoteResult::on_request( 'no_matching_bus' );
			}
			$lines = $this->lines( $kb, $bus, $trip, $availability, (array) $k['variante'] );
			for ( $i = 0; $i < (int) $kb['anzahl']; $i++ ) {
				$quotes[] = new BusQuote( $bus, $lines, array_map( array( self::class, 'warnung' ), (array) $kb['warnungen'] ) );
			}
			$ust_satz = (float) $kb['ust_satz'];
			$zuschlag = (float) $kb['zuschlag']['prozent'];
			array_push( $warnings, ...array_map( array( self::class, 'warnung' ), (array) $kb['warnungen'] ) );
		}

		// 5. MwSt. und Spanne.
		$net   = round( array_sum( array_map( static fn( BusQuote $q ) => $q->net(), $quotes ) ), 2 );
		$vat   = round( $net * $ust_satz / 100, 2 );
		$gross = round( $net + $vat, 2 );
		$step  = $this->config->range['rounding'];
		$low   = floor( $gross * ( 1 - $this->config->range['minus'] / 100 ) / $step ) * $step;
		$high  = ceil( $gross * ( 1 + $this->config->range['plus'] / 100 ) / $step ) * $step;
		if ( AvailabilityStatus::RENTAL === $availability ) {
			$warnings[] = 'rental_needed';
		}
		$alternatives = array_map(
			static fn( array $a ) => array(
				'key' => self::szenario_schluessel( (string) $a['variante'] ),
				'net' => (float) $a['netto'],
			),
			(array) $k['alternativen']
		);

		return new QuoteResult(
			QuoteStatus::OK,
			array(),
			$quotes,
			self::szenario( $k['variante'] ),
			$zuschlag,
			$net,
			$vat,
			$gross,
			(float) $low,
			(float) $high,
			array(),
			array_values( array_unique( $warnings ) ),
			$alternatives
		);
	}

	/**
	 * Rechenzeilen eines Busses im Format des Sofortangebots.
	 *
	 * @param array              $kb           Ergebnis des Core für diesen Bustyp.
	 * @param BusClass           $bus          Bus.
	 * @param TripInput          $trip         Fahrt.
	 * @param AvailabilityStatus $availability Verfügbarkeit.
	 * @param array              $variante     Einsatzplanung des Core.
	 * @return array<int, BreakdownLine>
	 */
	private function lines( array $kb, BusClass $bus, TripInput $trip, AvailabilityStatus $availability, array $variante ): array {
		$saetze  = ldm_saetze();
		$lines   = array();
		$base    = 0.0;
		$toll    = array();
		$maut    = 0.0;
		$n_tage  = max( 1, count( (array) $variante['tage'] ) );
		$grund   = array( 'km', 'stunden', 'tagessatz', 'grundpreis', 'mindestpreis', 'zuschlag' );
		$rental  = false;
		foreach ( $kb['zeilen'] as $z ) {
			$d = (array) ( $z['details'] ?? array() );
			$b = (float) $z['betrag'];
			// Anmiet-Aufschlag direkt nach Grundpreis und Zuschlag (wie bisher).
			if ( ! $rental && ! in_array( $z['art'], $grund, true ) ) {
				$lines  = array_merge( $lines, $this->rental( $base, $availability ) );
				$rental = true;
			}
			switch ( $z['art'] ) {
				case 'km':
					$lines[] = new BreakdownLine(
						'km',
						array(
							'km'   => (float) $d['km'],
							'rate' => $bus->price_km,
						),
						$b
					);
					$base   += $b;
					break;
				case 'stunden':
					$lines[] = new BreakdownLine(
						'hours',
						array(
							'hours' => (float) $d['stunden'],
							'rate'  => $bus->price_hour,
						),
						$b
					);
					$base   += $b;
					break;
				case 'tagessatz':
					$lines[] = new BreakdownLine(
						'day_rate',
						array(
							'days' => (int) $d['tage'],
							'rate' => $bus->day_rate,
						),
						$b
					);
					$base   += $b;
					break;
				case 'grundpreis':
					$lines[] = new BreakdownLine( 'base_fee', array(), $b );
					$base   += $b;
					break;
				case 'mindestpreis':
					$lines[] = new BreakdownLine(
						'min_price',
						array(
							'min_price' => $bus->min_price,
							'days'      => $n_tage,
						),
						$b
					);
					$base   += $b;
					break;
				case 'zuschlag':
					$lines[] = new BreakdownLine(
						'surcharge',
						array(
							'percent' => (float) $d['prozent'],
							'base'    => round( $base, 2 ),
						),
						$b
					);
					break;
				case 'nacht':
					$lines[] = new BreakdownLine( 'night', array( 'text' => (string) $z['text'] ), $b );
					break;
				case 'zweiter_fahrer':
					$lines[] = new BreakdownLine(
						'second_driver',
						array(
							'hours' => (float) $d['stunden'],
							'rate'  => (float) $saetze['lenkzeit']['zweiter_fahrer_stunde'],
						),
						$b
					);
					break;
				case 'uebernachtung':
					$rate    = $this->fahrer_nacht( $bus );
					$drivers = max( 1, (int) $kb['fahrer'] );
					$lines[] = new BreakdownLine(
						'driver_overnight',
						array(
							'nights'  => (int) $variante['naechte_vorort'],
							'drivers' => $drivers,
							'rate'    => $rate,
						),
						$b
					);
					break;
				case 'maut':
					$toll[] = array(
						'type'    => 'country',
						'country' => (string) $d['land'],
						'km'      => (float) $d['km'],
						'rate'    => (float) $d['satz'],
						'amount'  => $b,
					);
					$maut  += $b;
					break;
				case 'maut_a12':
					$toll[] = array(
						'type'   => 'a12',
						'km'     => (float) $d['km'],
						'amount' => $b,
					);
					$maut  += $b;
					break;
				case 'sondermaut':
					$toll[] = array(
						'type'     => 'section',
						'section'  => sanitize_title( (string) $d['strecke'] ),
						'name'     => (string) $d['strecke'],
						'passages' => (int) $d['durchfahrten'],
						'rate'     => (int) $d['durchfahrten'] > 0 ? round( $b / (int) $d['durchfahrten'], 2 ) : 0.0,
						'amount'   => $b,
					);
					$maut  += $b;
					break;
				default:
					$lines[] = new BreakdownLine( (string) $z['art'], array( 'text' => (string) $z['text'] ), $b );
			}
		}
		if ( ! $rental ) {
			$lines = array_merge( $lines, $this->rental( $base, $availability ) );
		}
		if ( $maut > 0 ) {
			$lines[] = new BreakdownLine( 'toll', array( 'details' => $toll ), round( $maut, 2 ) );
		}
		foreach ( $trip->wishes as $wish ) {
			$rate = (float) ( $this->config->extras[ $wish ]['price_per_day'] ?? 0.0 );
			if ( $rate > 0 ) {
				$lines[] = new BreakdownLine(
					'extra',
					array(
						'wish' => $wish,
						'days' => $trip->days(),
						'rate' => $rate,
					),
					round( $rate * $trip->days(), 2 )
				);
			}
		}
		return $lines;
	}

	/**
	 * Aufschlag Fremdanmietung (auf den Grundpreis nach Mindestpreis).
	 *
	 * @param float              $base         Grundpreis.
	 * @param AvailabilityStatus $availability Verfügbarkeit.
	 * @return array<int, BreakdownLine>
	 */
	private function rental( float $base, AvailabilityStatus $availability ): array {
		if ( AvailabilityStatus::RENTAL !== $availability ) {
			return array();
		}
		$percent = (float) $this->config->availability['rental_percent'];
		return array(
			new BreakdownLine(
				'rental',
				array(
					'percent' => $percent,
					'base'    => round( $base, 2 ),
				),
				round( $base * $percent / 100, 2 )
			),
		);
	}

	/**
	 * Übernachtungssatz eines Bustyps (aus dem Core).
	 *
	 * @param BusClass $bus Bus.
	 */
	private function fahrer_nacht( BusClass $bus ): float {
		$b = ldm_bustyp( $bus->id, true );
		return $b ? (float) $b['fahrer_nacht'] : 0.0;
	}

	/**
	 * Hinweis des Core in einen Hinweis-Schlüssel des Sofortangebots übersetzen.
	 *
	 * @param string $w Hinweis.
	 */
	public static function warnung( string $w ): string {
		if ( str_starts_with( $w, 'Mautsatz fehlt: ' ) ) {
			return 'toll_rate_missing:' . substr( $w, 16 );
		}
		if ( str_starts_with( $w, 'Sondermaut ohne Betrag: ' ) ) {
			return 'toll_section_missing:' . substr( $w, 24 );
		}
		return $w;
	}

	/**
	 * Varianten-Schlüssel des Core → Sofortangebot.
	 *
	 * @param string $k Schlüssel.
	 */
	private static function szenario_schluessel( string $k ): string {
		return array(
			'tagesfahrt'     => Scenario::DAY_TRIP,
			'bleibt_vor_ort' => Scenario::STAY,
			'leerfahrten'    => Scenario::EMPTY_RUNS,
		)[ $k ] ?? $k;
	}

	/**
	 * Variante des Core als Scenario (für Rechenweg, Anfrage und Webhook).
	 *
	 * @param array $v Variante.
	 */
	private static function szenario( array $v ): Scenario {
		$tage = array();
		$zone = new \DateTimeZone( TripInput::TIMEZONE );
		foreach ( (array) $v['tage'] as $t ) {
			$tage[] = new DutyDay(
				new DateTimeImmutable( (string) $t['datum'], $zone ),
				'fahrt' === $t['art'] ? 'travel' : 'local',
				(float) $t['km'],
				(int) $t['lenkzeit'],
				(int) $t['einsatz'],
				array_map( static fn( $a ) => Leg::from_core( (array) $a ), (array) ( $t['abschnitte'] ?? array() ) ),
				(int) $t['fahrer']
			);
		}
		return new Scenario( self::szenario_schluessel( (string) $v['schluessel'] ), $tage, (int) $v['naechte_vorort'] );
	}

	/**
	 * Auf die Rundungsstufe aufrunden.
	 *
	 * @param float $value Betrag.
	 */
	private function round_up( float $value ): float {
		$step = $this->config->range['rounding'];
		return (float) ( ceil( $value / $step ) * $step );
	}
}
