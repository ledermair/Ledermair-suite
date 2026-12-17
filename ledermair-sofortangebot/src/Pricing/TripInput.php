<?php
/**
 * Die Angaben des Kunden zur Fahrt.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Datum, Uhrzeiten, Personen, Stopps und Wünsche – ohne Ortsangaben
 * (die stecken bereits im RoutePlan).
 */
final class TripInput {

	public const TIMEZONE = 'Europe/Vienna';

	/**
	 * Konstruktor.
	 *
	 * @param DateTimeImmutable  $out_date           Tag der Abfahrt (Uhrzeit wird ignoriert).
	 * @param int                $out_time           Abfahrt am Startort, Minuten ab Mitternacht.
	 * @param DateTimeImmutable  $back_date          Tag der Rückfahrt.
	 * @param int                $back_time          Abfahrt am Ziel (Rückfahrt), Minuten ab Mitternacht.
	 * @param int                $persons            Anzahl Personen.
	 * @param array<int, Stop>   $stops              Zwischenstopps.
	 * @param array<int, string> $wishes             Wünsche, z. B. trailer, bike_trailer, luggage, wheelchair.
	 * @param bool               $bus_needed_on_site Bei mehrtägigen Fahrten: Bus wird vor Ort gebraucht.
	 * @param string|null        $chosen_class       Vom Kunden gewählte Busklasse (Upgrade), sonst null.
	 *
	 * @throws \InvalidArgumentException Bei unplausiblen Angaben.
	 */
	public function __construct(
		public readonly DateTimeImmutable $out_date,
		public readonly int $out_time,
		public readonly DateTimeImmutable $back_date,
		public readonly int $back_time,
		public readonly int $persons,
		public readonly array $stops = array(),
		public readonly array $wishes = array(),
		public readonly bool $bus_needed_on_site = true,
		public readonly ?string $chosen_class = null
	) {
		if ( $persons < 1 ) {
			throw new \InvalidArgumentException( 'TripInput: mindestens 1 Person.' );
		}
		if ( $out_time < 0 || $out_time > 1439 || $back_time < 0 || $back_time > 1439 ) {
			throw new \InvalidArgumentException( 'TripInput: ungültige Uhrzeit.' );
		}
		if ( $back_date->format( 'Y-m-d' ) < $out_date->format( 'Y-m-d' ) ) {
			throw new \InvalidArgumentException( 'TripInput: Rückfahrt vor Abfahrt.' );
		}
		foreach ( $stops as $stop ) {
			if ( ! $stop instanceof Stop ) {
				throw new \InvalidArgumentException( 'TripInput: ungültiger Stopp.' );
			}
		}
	}

	/**
	 * Erstellt die Eingabe aus einem Array (z. B. aus dem Formular nach der Bereinigung).
	 *
	 * Erwartet: out_date (Y-m-d), out_time (HH:MM), back_date, back_time, persons,
	 * stops (Liste), wishes (Liste), bus_needed_on_site, chosen_class.
	 *
	 * @param array<string, mixed> $data Eingabedaten.
	 *
	 * @throws \InvalidArgumentException Bei ungültigem Datum oder ungültiger Uhrzeit.
	 */
	public static function from_array( array $data ): self {
		$out_date  = self::parse_date( (string) ( $data['out_date'] ?? '' ) );
		$back_date = isset( $data['back_date'] ) && '' !== $data['back_date']
			? self::parse_date( (string) $data['back_date'] )
			: $out_date;

		$stops = array();
		foreach ( (array) ( $data['stops'] ?? array() ) as $stop ) {
			$stops[] = $stop instanceof Stop ? $stop : Stop::from_array( (array) $stop );
		}

		$chosen = isset( $data['chosen_class'] ) && '' !== $data['chosen_class'] ? (string) $data['chosen_class'] : null;

		return new self(
			$out_date,
			self::parse_time( (string) ( $data['out_time'] ?? '07:00' ) ),
			$back_date,
			self::parse_time( (string) ( $data['back_time'] ?? '18:00' ) ),
			(int) ( $data['persons'] ?? 0 ),
			$stops,
			array_values( array_unique( array_map( 'strval', (array) ( $data['wishes'] ?? array() ) ) ) ),
			(bool) ( $data['bus_needed_on_site'] ?? true ),
			$chosen
		);
	}

	/**
	 * Datum im Format Y-m-d einlesen (Zeitzone Wien, 00:00 Uhr).
	 *
	 * @param string $value Datum.
	 *
	 * @throws \InvalidArgumentException Bei ungültigem Datum.
	 */
	public static function parse_date( string $value ): DateTimeImmutable {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new DateTimeZone( self::TIMEZONE ) );
		if ( false === $date || $date->format( 'Y-m-d' ) !== $value ) {
			throw new \InvalidArgumentException( 'TripInput: ungültiges Datum.' );
		}
		return $date;
	}

	/**
	 * Uhrzeit HH:MM in Minuten ab Mitternacht umrechnen.
	 *
	 * @param string $value Uhrzeit.
	 *
	 * @throws \InvalidArgumentException Bei ungültiger Uhrzeit.
	 */
	public static function parse_time( string $value ): int {
		if ( ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $value, $m ) ) {
			throw new \InvalidArgumentException( 'TripInput: ungültige Uhrzeit.' );
		}
		return (int) $m[1] * 60 + (int) $m[2];
	}

	/**
	 * Anzahl Reisetage (Tagesfahrt = 1).
	 */
	public function days(): int {
		return (int) $this->out_date->diff( $this->back_date )->days + 1;
	}

	/**
	 * Anzahl Übernachtungen.
	 */
	public function nights(): int {
		return $this->days() - 1;
	}

	/**
	 * Tagesfahrt (Hin- und Rückfahrt am selben Tag)?
	 */
	public function is_day_trip(): bool {
		return 1 === $this->days();
	}

	/**
	 * Zeitpunkt der Abfahrt am Startort.
	 */
	public function departure(): DateTimeImmutable {
		return $this->out_date->setTime( intdiv( $this->out_time, 60 ), $this->out_time % 60 );
	}

	/**
	 * Alle Kalendertage der Reise.
	 *
	 * @return array<int, DateTimeImmutable>
	 */
	public function dates(): array {
		$dates = array();
		$days  = $this->days();
		for ( $i = 0; $i < $days; $i++ ) {
			$dates[] = $this->out_date->modify( "+{$i} days" );
		}
		return $dates;
	}

	/**
	 * Hat der Kunde einen bestimmten Wunsch angekreuzt?
	 *
	 * @param string $wish Schlüssel des Wunsches.
	 */
	public function wants( string $wish ): bool {
		return in_array( $wish, $this->wishes, true );
	}

	/**
	 * Stopps einer Richtung.
	 *
	 * @param string $direction Stop::OUT oder Stop::BACK.
	 *
	 * @return array<int, Stop>
	 */
	public function stops_for( string $direction ): array {
		return array_values( array_filter( $this->stops, static fn( Stop $s ) => $s->direction === $direction ) );
	}

	/**
	 * Gleiche Fahrt, um einige Tage verschoben (für die Flex-Leiste).
	 *
	 * @param int $days Verschiebung in Tagen (auch negativ).
	 */
	public function shifted( int $days ): self {
		$modifier = sprintf( '%+d days', $days );
		return new self(
			$this->out_date->modify( $modifier ),
			$this->out_time,
			$this->back_date->modify( $modifier ),
			$this->back_time,
			$this->persons,
			$this->stops,
			$this->wishes,
			$this->bus_needed_on_site,
			$this->chosen_class
		);
	}

	/**
	 * Gleiche Fahrt mit anderer Busklasse.
	 *
	 * @param string|null $class_id Busklasse.
	 */
	public function with_class( ?string $class_id ): self {
		return new self(
			$this->out_date,
			$this->out_time,
			$this->back_date,
			$this->back_time,
			$this->persons,
			$this->stops,
			$this->wishes,
			$this->bus_needed_on_site,
			$class_id
		);
	}

	/**
	 * Für Speicherung.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'out_date'           => $this->out_date->format( 'Y-m-d' ),
			'out_time'           => sprintf( '%02d:%02d', intdiv( $this->out_time, 60 ), $this->out_time % 60 ),
			'back_date'          => $this->back_date->format( 'Y-m-d' ),
			'back_time'          => sprintf( '%02d:%02d', intdiv( $this->back_time, 60 ), $this->back_time % 60 ),
			'persons'            => $this->persons,
			'stops'              => array_map( static fn( Stop $s ) => $s->to_array(), $this->stops ),
			'wishes'             => $this->wishes,
			'bus_needed_on_site' => $this->bus_needed_on_site,
			'chosen_class'       => $this->chosen_class,
		);
	}
}
