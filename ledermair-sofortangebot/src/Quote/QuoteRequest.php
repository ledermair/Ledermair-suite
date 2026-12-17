<?php
/**
 * Prüft die Angaben aus dem Formular.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Quote;

use DateTimeImmutable;
use Ledermair\Quote\Pricing\Stop;
use Ledermair\Quote\Pricing\StopType;
use Ledermair\Quote\Pricing\TripInput;

/**
 * Reines PHP: nimmt die (unsicheren) Daten aus dem Browser, prüft jedes Feld und liefert
 * entweder eine gültige Anfrage oder Fehlermeldungen je Feld (Schlüssel, übersetzt im Controller).
 */
final class QuoteRequest {

	public const MAX_STOPS        = 8;
	public const MAX_PERSONS      = 1000;
	public const MAX_DAYS         = 30;
	public const MAX_MONTHS_AHEAD = 24;
	public const WISHES           = array( 'trailer', 'bike_trailer', 'luggage', 'wheelchair' );

	/**
	 * Konstruktor – bitte parse() verwenden.
	 *
	 * @param PlaceInput                                        $start       Abfahrtsort.
	 * @param PlaceInput                                        $destination Ziel.
	 * @param array<int, array{stop: Stop, place: ?PlaceInput}> $stops  Zwischenstopps mit optionalem Ort.
	 * @param TripInput                                         $trip        Fahrt (für die Preisberechnung).
	 * @param bool                                              $flexible    ±3 Tage mitrechnen.
	 */
	private function __construct(
		public readonly PlaceInput $start,
		public readonly PlaceInput $destination,
		public readonly array $stops,
		public readonly TripInput $trip,
		public readonly bool $flexible
	) {
	}

	/**
	 * Daten prüfen.
	 *
	 * @param array<string, mixed> $data Rohdaten (JSON aus dem Browser).
	 * @param DateTimeImmutable    $now  Jetzt.
	 *
	 * @return array{0: ?QuoteRequest, 1: array<string, string>} Anfrage oder null + Fehler (Feld => Schlüssel).
	 */
	public static function parse( array $data, DateTimeImmutable $now ): array {
		$errors = array();

		$start       = self::place( $data['start'] ?? null );
		$destination = self::place( $data['destination'] ?? null );
		if ( null === $start ) {
			$errors['start'] = 'required';
		}
		if ( null === $destination ) {
			$errors['destination'] = 'required';
		}

		// Datum und Uhrzeit.
		$out_date  = self::date( $data['out_date'] ?? null );
		$back_date = isset( $data['back_date'] ) && '' !== $data['back_date'] ? self::date( $data['back_date'] ) : $out_date;
		$out_time  = self::time( $data['out_time'] ?? '07:00' );
		$back_time = self::time( $data['back_time'] ?? '18:00' );

		if ( null === $out_date ) {
			$errors['out_date'] = 'invalid_date';
		} elseif ( $out_date < $now->setTime( 0, 0 ) ) {
			$errors['out_date'] = 'date_in_past';
		} elseif ( $out_date > $now->modify( '+' . self::MAX_MONTHS_AHEAD . ' months' ) ) {
			$errors['out_date'] = 'date_too_far';
		}
		$back_given = isset( $data['back_date'] ) && '' !== $data['back_date'];
		if ( null === $back_date ) {
			if ( $back_given ) {
				$errors['back_date'] = 'invalid_date';
			}
		} elseif ( null !== $out_date && $back_date < $out_date ) {
			$errors['back_date'] = 'back_before_out';
		} elseif ( null !== $out_date && $out_date->diff( $back_date )->days + 1 > self::MAX_DAYS ) {
			$errors['back_date'] = 'too_many_days';
		}
		if ( null === $out_time ) {
			$errors['out_time'] = 'invalid_time';
		}
		if ( null === $back_time ) {
			$errors['back_time'] = 'invalid_time';
		}

		// Personen.
		$persons = filter_var( $data['persons'] ?? null, FILTER_VALIDATE_INT );
		if ( false === $persons || $persons < 1 || $persons > self::MAX_PERSONS ) {
			$errors['persons'] = 'invalid_persons';
		}

		// Wünsche (unbekannte werden ignoriert).
		$wishes = array_values( array_intersect( self::WISHES, array_map( 'strval', self::list( $data['wishes'] ?? array() ) ) ) );

		// Zwischenstopps.
		$stops = array();
		$raw   = self::list( $data['stops'] ?? array() );
		if ( count( $raw ) > self::MAX_STOPS ) {
			$errors['stops'] = 'too_many_stops';
			$raw             = array();
		}
		foreach ( $raw as $i => $row ) {
			$row  = is_array( $row ) ? $row : array();
			$type = StopType::tryFrom( (string) ( $row['type'] ?? '' ) );
			if ( null === $type ) {
				$errors[ "stops.$i.type" ] = 'invalid_stop';
				continue;
			}
			$direction = Stop::BACK === ( $row['direction'] ?? Stop::OUT ) ? Stop::BACK : Stop::OUT;
			$minutes   = null;
			if ( StopType::SIGHT === $type ) {
				$minutes = filter_var( $row['minutes'] ?? 60, FILTER_VALIDATE_INT );
				if ( false === $minutes || $minutes < 0 || $minutes > 600 ) {
					$errors[ "stops.$i.minutes" ] = 'invalid_minutes';
					continue;
				}
			}
			$stops[] = array(
				'stop'  => new Stop( $type, $direction, $minutes, '' ),
				'place' => self::place( $row['place'] ?? null ),
			);
		}//end foreach

		if ( array() !== $errors ) {
			return array( null, $errors );
		}

		$trip = new TripInput(
			$out_date,
			$out_time,
			$back_date,
			$back_time,
			(int) $persons,
			array_map( static fn( array $s ) => $s['stop'], $stops ),
			$wishes,
			filter_var( $data['bus_needed_on_site'] ?? true, FILTER_VALIDATE_BOOLEAN ),
			isset( $data['chosen_class'] ) && '' !== $data['chosen_class'] ? substr( (string) preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $data['chosen_class'] ) ), 0, 40 ) : null
		);

		return array(
			new self( $start, $destination, $stops, $trip, filter_var( $data['flexible'] ?? false, FILTER_VALIDATE_BOOLEAN ) ),
			array(),
		);
	}

	/**
	 * Ort aus Text oder {label, lat, lng}.
	 *
	 * @param mixed $value Eingabe.
	 */
	private static function place( mixed $value ): ?PlaceInput {
		if ( is_string( $value ) ) {
			$value = array( 'label' => $value );
		}
		if ( ! is_array( $value ) ) {
			return null;
		}
		$label = self::clean_text( $value['label'] ?? '' );
		if ( '' === $label ) {
			return null;
		}
		$lat = isset( $value['lat'] ) && is_numeric( $value['lat'] ) ? (float) $value['lat'] : null;
		$lng = isset( $value['lng'] ) && is_numeric( $value['lng'] ) ? (float) $value['lng'] : null;
		return new PlaceInput( $label, $lat, $lng );
	}

	/**
	 * Text ohne HTML/Steuerzeichen, max. 200 Zeichen.
	 *
	 * @param mixed $value Eingabe.
	 */
	private static function clean_text( mixed $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		$value = (string) preg_replace( '/<[^>]*>/', '', $value );
		$value = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $value );
		return mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', $value ) ), 0, 200 );
	}

	/**
	 * Datum Y-m-d.
	 *
	 * @param mixed $value Eingabe.
	 */
	private static function date( mixed $value ): ?DateTimeImmutable {
		try {
			return is_string( $value ) ? TripInput::parse_date( $value ) : null;
		} catch ( \InvalidArgumentException $e ) {
			return null;
		}
	}

	/**
	 * Uhrzeit HH:MM in Minuten.
	 *
	 * @param mixed $value Eingabe.
	 */
	private static function time( mixed $value ): ?int {
		try {
			return is_string( $value ) ? TripInput::parse_time( $value ) : null;
		} catch ( \InvalidArgumentException $e ) {
			return null;
		}
	}

	/**
	 * Liste (Array mit fortlaufenden Schlüsseln).
	 *
	 * @param mixed $value Eingabe.
	 *
	 * @return array<int, mixed>
	 */
	private static function list( mixed $value ): array {
		return is_array( $value ) ? array_values( $value ) : array();
	}

	/**
	 * Für Speicherung (Orte als Text + Koordinaten, Fahrt, Stopps).
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		$place = static fn( ?PlaceInput $p ) => null === $p ? null : array(
			'label' => $p->label,
			'lat'   => $p->lat,
			'lng'   => $p->lng,
		);
		return array(
			'start'       => $place( $this->start ),
			'destination' => $place( $this->destination ),
			'stops'       => array_map(
				static fn( array $s ) => array_merge( $s['stop']->to_array(), array( 'place' => $place( $s['place'] ) ) ),
				$this->stops
			),
			'trip'        => $this->trip->to_array(),
			'flexible'    => $this->flexible,
		);
	}
}
