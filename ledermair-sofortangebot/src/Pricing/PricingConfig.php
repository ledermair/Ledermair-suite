<?php
/**
 * Alle Preisbausteine aus dem Admin als geprüftes Objekt.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

/**
 * Einstellungen für die Preisberechnung.
 *
 * Die Startwerte in defaults() sind PLATZHALTER und müssen im Admin durch echte
 * Werte ersetzt werden. Alle Geldbeträge sind netto in Euro.
 */
final class PricingConfig {

	/**
	 * Aktive Busklassen, aufsteigend nach Sitzplätzen.
	 *
	 * @var array<int, BusClass>
	 */
	public readonly array $fleet;

	/**
	 * Saisonzeiträume.
	 *
	 * @var array<int, Season>
	 */
	public readonly array $seasons;

	/**
	 * Konstruktor – bitte from_array() verwenden.
	 *
	 * @param array<int, BusClass>                                         $fleet         Busklassen.
	 * @param array<int, Season>                                           $seasons       Saisonen.
	 * @param int                                                          $max_buses     Max. Anzahl Busse pro Anfrage.
	 * @param array{minus: float, plus: float, rounding: int}              $range Spanne in % und Rundung in €.
	 * @param float                                                        $vat_percent   MwSt-Satz.
	 * @param array<string, int>                                           $time          Zeitwerte (siehe defaults()).
	 * @param array<int, float>                                            $weekday       Zuschlag je Wochentag (1 = Mo … 7 = So).
	 * @param float                                                        $holiday       Zuschlag an Feiertagen.
	 * @param array<int, string>                                           $extra_holidays Zusätzliche Feiertage (MM-TT).
	 * @param array<string, int|float>                                     $driver        Lenkzeit-Regeln und Fahrerkosten.
	 * @param array<string, int>                                           $stops         Standarddauer je Stopp-Typ.
	 * @param array<string, mixed>                                         $toll          Maut-Tarife.
	 * @param array<string, float>                                         $availability  Verfügbarkeit (Anmiet-Aufschlag).
	 * @param array<string, array{price_per_day: float, requires: string}> $extras Wünsche.
	 * @param array<string, int>                                           $limits        Vorlauf und Höchstdistanz.
	 */
	private function __construct(
		array $fleet,
		array $seasons,
		public readonly int $max_buses,
		public readonly array $range,
		public readonly float $vat_percent,
		public readonly array $time,
		public readonly array $weekday,
		public readonly float $holiday,
		public readonly array $extra_holidays,
		public readonly array $driver,
		public readonly array $stops,
		public readonly array $toll,
		public readonly array $availability,
		public readonly array $extras,
		public readonly array $limits
	) {
		usort( $fleet, static fn( BusClass $a, BusClass $b ) => $a->seats <=> $b->seats );
		$this->fleet   = $fleet;
		$this->seasons = $seasons;
	}

	/**
	 * Startwerte (Platzhalter).
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'fleet'        => array(
				array(
					'id'         => 'kleinbus-8',
					'name'       => 'Kleinbus',
					'seats'      => 8,
					'price_km'   => 1.20,
					'price_hour' => 38.0,
					'min_price'  => 250.0,
					'axles'      => 2,
					'equipment'  => array( 'tow_hitch' ),
					'active'     => true,
				),
				array(
					'id'         => 'midibus-30',
					'name'       => 'Midibus',
					'seats'      => 30,
					'price_km'   => 1.60,
					'price_hour' => 45.0,
					'min_price'  => 380.0,
					'axles'      => 2,
					'equipment'  => array( 'tow_hitch' ),
					'active'     => true,
				),
				array(
					'id'         => 'reisebus-50',
					'name'       => 'Reisebus',
					'seats'      => 50,
					'price_km'   => 1.95,
					'price_hour' => 52.0,
					'min_price'  => 480.0,
					'axles'      => 2,
					'equipment'  => array( 'wc', 'wifi', 'kitchen', 'tow_hitch' ),
					'active'     => true,
				),
				array(
					'id'         => 'reisebus-60',
					'name'       => 'Großraum-Reisebus',
					'seats'      => 60,
					'price_km'   => 2.20,
					'price_hour' => 56.0,
					'min_price'  => 550.0,
					'axles'      => 3,
					'equipment'  => array( 'wc', 'wifi', 'kitchen', 'tow_hitch', 'wheelchair_lift' ),
					'active'     => true,
				),
				array(
					'id'         => 'doppeldecker-78',
					'name'       => 'Doppeldecker',
					'seats'      => 78,
					'price_km'   => 2.60,
					'price_hour' => 62.0,
					'min_price'  => 650.0,
					'axles'      => 3,
					'equipment'  => array( 'wc', 'wifi', 'kitchen' ),
					'active'     => true,
				),
			),
			'max_buses'    => 4,
			'range'        => array(
				'minus'    => 5.0,
				'plus'     => 15.0,
				'rounding' => 10,
			),
			'vat_percent'  => 10.0,
			'time'         => array(
				// Vor- und Nachbereitung pro Einsatztag (Fahrzeugcheck, Reinigung).
				'prep_minutes'                => 30,
				// Abrechnung der Einsatzzeit auf volle 15 Minuten.
				'hour_rounding_minutes'       => 15,
				// Mehrtägig: mindestens so viele Stunden pro Tag verrechnen.
				'min_billable_hours_multiday' => 8,
				// Mehrtägig, Bus bleibt vor Ort: Fahrten am Zielort pro Aufenthaltstag.
				'local_km_per_day'            => 50,
				'local_hours_per_day'         => 4,
			),
			'surcharges'   => array(
				'weekday'        => array(
					1 => 0.0,
					2 => 0.0,
					3 => 0.0,
					4 => 0.0,
					5 => 10.0,
					6 => 15.0,
					7 => 5.0,
				),
				'holiday'        => 15.0,
				'extra_holidays' => array(),
				'seasons'        => array(
					array(
						'name'    => 'Frühsommer',
						'from'    => '05-01',
						'to'      => '06-30',
						'percent' => 10.0,
					),
					array(
						'name'    => 'Advent',
						'from'    => '11-25',
						'to'      => '12-23',
						'percent' => 5.0,
					),
				),
			),
			// EU-VO 561/2006: Lenkzeit 9 h (2× pro Woche 10 h), Pause 45 min nach 4,5 h,
			// tägliche Ruhezeit 11 h → max. 13 h Schicht für Einzelfahrer;
			// Doppelbesatzung: Ruhezeit 9 h innerhalb 30 h → max. 21 h Schicht.
			'driver'       => array(
				'max_drive_single'     => 600,
				'max_shift_single'     => 780,
				'max_drive_double'     => 1200,
				'max_shift_double'     => 1260,
				'break_after'          => 270,
				'break_minutes'        => 45,
				'second_driver_hourly' => 30.0,
				'overnight'            => 90.0,
			),
			'stops'        => array(
				'boarding' => 5,
				'break'    => 45,
				'sight'    => 60,
			),
			'toll'         => array(
				// € pro mautpflichtigem km je Land und Achsenzahl (Platzhalter!).
				'rates'            => array(
					'AT' => array(
						2 => 0.30,
						3 => 0.42,
					),
					'DE' => array(
						2 => 0.0,
						3 => 0.0,
					),
					'IT' => array(
						2 => 0.12,
						3 => 0.15,
					),
					'CH' => array(
						2 => 0.0,
						3 => 0.0,
					),
				),
				// Sondermautstrecken: id => [name, 2 => €, 3 => €] pro Durchfahrt.
				'special_sections' => array(),
				'flat'             => 0.0,
			),
			'availability' => array(
				'rental_percent' => 15.0,
			),
			'extras'       => array(
				'trailer'      => array(
					'price_per_day' => 60.0,
					'requires'      => 'tow_hitch',
				),
				'bike_trailer' => array(
					'price_per_day' => 80.0,
					'requires'      => 'tow_hitch',
				),
				'luggage'      => array(
					'price_per_day' => 0.0,
					'requires'      => '',
				),
				'wheelchair'   => array(
					'price_per_day' => 0.0,
					'requires'      => 'wheelchair_lift',
				),
			),
			'limits'       => array(
				'lead_time_hours' => 48,
				'max_distance_km' => 2500,
			),
		);
	}

	/**
	 * Gespeicherte Werte mit den Startwerten ergänzen (pro Bereich eine Ebene tief).
	 * Wird auch vom Admin verwendet, um die Formulare zu befüllen.
	 *
	 * @param array<string, mixed> $data Gespeicherte Einstellungen.
	 *
	 * @return array<string, mixed>
	 */
	public static function merge_with_defaults( array $data ): array {
		$d = self::defaults();
		foreach ( $data as $key => $value ) {
			if ( ! array_key_exists( $key, $d ) ) {
				$d[ $key ] = $value;
				// Unbekannte Bereiche (z. B. Kalender) unverändert durchreichen.
				continue;
			}
			$d[ $key ] = is_array( $d[ $key ] ) && is_array( $value ) && ! array_is_list( $d[ $key ] )
				? array_replace( $d[ $key ], $value )
				: $value;
		}
		return $d;
	}

	/**
	 * Erstellt die Einstellungen aus gespeicherten Werten; fehlende Werte kommen aus defaults().
	 *
	 * Listen (Busklassen, Saisonen, Feiertage, Maut-Tarife, Sondermaut) werden als Ganzes
	 * ersetzt, damit im Admin gelöschte Einträge nicht wieder auftauchen.
	 *
	 * @param array<string, mixed> $data Gespeicherte Einstellungen.
	 */
	public static function from_array( array $data = array() ): self {
		$d = self::merge_with_defaults( $data );

		$fleet = array();
		foreach ( (array) $d['fleet'] as $row ) {
			$row = (array) $row;
			if ( empty( $row['active'] ) || empty( $row['id'] ) || (int) ( $row['seats'] ?? 0 ) < 1 ) {
				continue;
			}
			$fleet[] = new BusClass(
				(string) $row['id'],
				(string) ( $row['name'] ?? $row['id'] ),
				(int) $row['seats'],
				max( 0.0, (float) ( $row['price_km'] ?? 0 ) ),
				max( 0.0, (float) ( $row['price_hour'] ?? 0 ) ),
				max( 0.0, (float) ( $row['min_price'] ?? 0 ) ),
				max( 2, (int) ( $row['axles'] ?? 2 ) ),
				array_values( array_map( 'strval', (array) ( $row['equipment'] ?? array() ) ) ),
				(int) ( $row['image_id'] ?? 0 ),
				(int) ( $row['seatplan_id'] ?? 0 ),
				max( 0.0, (float) ( $row['day_rate'] ?? 0 ) )
			);
		}

		$surcharges = (array) $d['surcharges'];
		$seasons    = array();
		foreach ( (array) ( $surcharges['seasons'] ?? array() ) as $row ) {
			$row = (array) $row;
			try {
				$seasons[] = new Season(
					(string) ( $row['name'] ?? '' ),
					(string) ( $row['from'] ?? '' ),
					(string) ( $row['to'] ?? '' ),
					(float) ( $row['percent'] ?? 0 )
				);
			} catch ( \InvalidArgumentException $e ) {
				continue;
				// Ungültige Saison ignorieren statt die ganze Berechnung zu stoppen.
			}
		}

		$weekday = array();
		for ( $i = 1; $i <= 7; $i++ ) {
			$weekday[ $i ] = (float) ( $surcharges['weekday'][ $i ] ?? 0 );
		}

		$range = (array) $d['range'];
		$time  = array_map( 'intval', (array) $d['time'] );

		$extras = array();
		foreach ( (array) $d['extras'] as $key => $row ) {
			$extras[ (string) $key ] = array(
				'price_per_day' => max( 0.0, (float) ( $row['price_per_day'] ?? 0 ) ),
				'requires'      => (string) ( $row['requires'] ?? '' ),
			);
		}

		$toll = (array) $d['toll'];

		return new self(
			$fleet,
			$seasons,
			max( 1, (int) $d['max_buses'] ),
			array(
				'minus'    => min( 50.0, max( 0.0, (float) ( $range['minus'] ?? 0 ) ) ),
				'plus'     => min( 100.0, max( 0.0, (float) ( $range['plus'] ?? 0 ) ) ),
				'rounding' => max( 1, (int) ( $range['rounding'] ?? 1 ) ),
			),
			max( 0.0, (float) $d['vat_percent'] ),
			array(
				'prep_minutes'                => max( 0, $time['prep_minutes'] ?? 0 ),
				'hour_rounding_minutes'       => max( 1, $time['hour_rounding_minutes'] ?? 1 ),
				'min_billable_hours_multiday' => max( 0, $time['min_billable_hours_multiday'] ?? 0 ),
				'local_km_per_day'            => max( 0, $time['local_km_per_day'] ?? 0 ),
				'local_hours_per_day'         => max( 0, $time['local_hours_per_day'] ?? 0 ),
			),
			$weekday,
			(float) ( $surcharges['holiday'] ?? 0 ),
			array_values( array_map( 'strval', (array) ( $surcharges['extra_holidays'] ?? array() ) ) ),
			array(
				'max_drive_single'     => (int) $d['driver']['max_drive_single'],
				'max_shift_single'     => (int) $d['driver']['max_shift_single'],
				'max_drive_double'     => (int) $d['driver']['max_drive_double'],
				'max_shift_double'     => (int) $d['driver']['max_shift_double'],
				'break_after'          => max( 1, (int) $d['driver']['break_after'] ),
				'break_minutes'        => max( 0, (int) $d['driver']['break_minutes'] ),
				'second_driver_hourly' => max( 0.0, (float) $d['driver']['second_driver_hourly'] ),
				'overnight'            => max( 0.0, (float) $d['driver']['overnight'] ),
			),
			array_map( 'intval', (array) $d['stops'] ),
			array(
				'rates'            => (array) ( $toll['rates'] ?? array() ),
				'special_sections' => (array) ( $toll['special_sections'] ?? array() ),
				'flat'             => max( 0.0, (float) ( $toll['flat'] ?? 0 ) ),
			),
			array( 'rental_percent' => max( 0.0, (float) ( $d['availability']['rental_percent'] ?? 0 ) ) ),
			$extras,
			array(
				'lead_time_hours' => max( 0, (int) ( $d['limits']['lead_time_hours'] ?? 0 ) ),
				'max_distance_km' => max( 1, (int) ( $d['limits']['max_distance_km'] ?? 1 ) ),
			)
		);
	}

	/**
	 * Busklasse anhand der ID.
	 *
	 * @param string $id Busklasse.
	 */
	public function bus( string $id ): ?BusClass {
		foreach ( $this->fleet as $bus ) {
			if ( $bus->id === $id ) {
				return $bus;
			}
		}
		return null;
	}
}
