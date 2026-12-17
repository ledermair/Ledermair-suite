<?php
/**
 * Ein Streckenabschnitt, wie ihn das Routing liefert.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

/**
 * Strecke mit Kilometern, reiner Fahrzeit und Mautdaten.
 */
final class Leg {

	/**
	 * Konstruktor.
	 *
	 * @param float                $km               Kilometer.
	 * @param int                  $drive_minutes    Reine Fahrzeit in Minuten.
	 * @param array<string, float> $toll_km          Mautpflichtige km je Land (ISO-Code => km).
	 * @param array<int, string>   $special_sections Namen befahrener Sondermautstrecken (aus dem Core).
	 * @param array<string, float> $km_by_country    Alle km je Land (für die Umsatzsteuer, ab 1.0.0).
	 * @param float                $km_a12           Davon auf der A12 Unterinntal (ab 1.0.0).
	 *
	 * @throws \InvalidArgumentException Bei negativen Werten.
	 */
	public function __construct(
		public readonly float $km,
		public readonly int $drive_minutes,
		public readonly array $toll_km = array(),
		public readonly array $special_sections = array(),
		public readonly array $km_by_country = array(),
		public readonly float $km_a12 = 0.0
	) {
		if ( $km < 0 || $drive_minutes < 0 ) {
			throw new \InvalidArgumentException( 'Leg: negative Werte sind nicht erlaubt.' );
		}
	}

	/**
	 * Leere Strecke (0 km).
	 */
	public static function none(): self {
		return new self( 0.0, 0 );
	}

	/**
	 * Erstellt eine Strecke aus einem Array (z. B. aus dem Routing-Cache).
	 *
	 * @param array<string, mixed> $data Daten mit km, minutes, toll_km, special_sections.
	 */
	public static function from_array( array $data ): self {
		$toll = array();
		foreach ( (array) ( $data['toll_km'] ?? array() ) as $country => $km ) {
			$toll[ strtoupper( (string) $country ) ] = (float) $km;
		}
		return new self(
			(float) ( $data['km'] ?? 0 ),
			(int) ( $data['minutes'] ?? 0 ),
			$toll,
			array_values( array_map( 'strval', (array) ( $data['special_sections'] ?? array() ) ) ),
			array_map( 'floatval', (array) ( $data['km_by_country'] ?? array() ) ),
			(float) ( $data['km_a12'] ?? 0 )
		);
	}

	/**
	 * Für Speicherung und Rechenweg.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'km'               => $this->km,
			'minutes'          => $this->drive_minutes,
			'toll_km'          => $this->toll_km,
			'special_sections' => $this->special_sections,
			'km_by_country'    => $this->km_by_country,
			'km_a12'           => $this->km_a12,
		);
	}

	/**
	 * Abschnitt aus dem Core (ldm_route).
	 *
	 * @param array<string, mixed> $a Abschnitt.
	 */
	public static function from_core( array $a ): self {
		return new self(
			round( (float) ( $a['km'] ?? 0 ), 2 ),
			(int) ( $a['minuten'] ?? 0 ),
			array_map( 'floatval', (array) ( $a['maut_km'] ?? array() ) ),
			array_values( array_map( 'strval', (array) ( $a['sonderstrecken'] ?? array() ) ) ),
			array_map( 'floatval', (array) ( $a['km_je_land'] ?? array() ) ),
			(float) ( $a['km_a12'] ?? 0 )
		);
	}

	/**
	 * Für den Core (ldm_einsatzplanung).
	 *
	 * @return array<string, mixed>
	 */
	public function to_core(): array {
		return array(
			'km'             => $this->km,
			'minuten'        => $this->drive_minutes,
			'maut_km'        => $this->toll_km,
			'km_je_land'     => $this->km_by_country,
			'km_a12'         => $this->km_a12,
			'sonderstrecken' => $this->special_sections,
		);
	}

	/**
	 * Mehrere Abschnitte zusammenzählen.
	 *
	 * @param array<int, Leg> $legs Abschnitte.
	 */
	public static function sum( array $legs ): self {
		$km    = 0.0;
		$min   = 0;
		$toll  = array();
		$land  = array();
		$a12   = 0.0;
		$secs  = array();
		foreach ( $legs as $l ) {
			$km  += $l->km;
			$min += $l->drive_minutes;
			$a12 += $l->km_a12;
			foreach ( $l->toll_km as $c => $v ) {
				$toll[ $c ] = round( ( $toll[ $c ] ?? 0.0 ) + $v, 2 );
			}
			foreach ( $l->km_by_country as $c => $v ) {
				$land[ $c ] = round( ( $land[ $c ] ?? 0.0 ) + $v, 2 );
			}
			array_push( $secs, ...$l->special_sections );
		}
		return new self( round( $km, 2 ), $min, $toll, $secs, $land, round( $a12, 2 ) );
	}
}
