<?php
/**
 * Kalkulationssätze, die für alle Busse gelten.
 *
 * Einheiten: Zeiten in Minuten, Geld in € netto, Prozent als Zahl (10 = 10 %).
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Option „ldm_saetze“.
 */
final class Saetze {

	public const OPTION  = 'ldm_saetze';
	public const LAENDER = array( 'AT', 'DE', 'IT', 'CH' );
	public const ACHSEN  = array( 2, 3, 4 );

	/**
	 * Startwerte. Alle Beträge sind Platzhalter (wie im Sofortangebot) und müssen geprüft werden.
	 *
	 * @return array<string, mixed>
	 */
	public static function standard(): array {
		return array(
			'geprueft'    => false,
			'betriebshof' => array(
				'adresse' => 'Schwaz',
				'lat'     => 47.3445,
				'lng'     => 11.7084,
			),
			'ust'         => array(
				'AT' => 10.0,
				'DE' => 0.0,
				'IT' => 0.0,
				'CH' => 0.0,
			),
			'zeit'        => array(
				'ruestzeit'                 => 30,
				'abrechnungstakt'           => 15,
				'mindesteinsatz'            => 0,
				'mindestzeit_mehrtaegig'    => 480,
				'vorort_km_tag'             => 50,
				'vorort_zeit_tag'           => 240,
			),
			'lenkzeit'    => array(
				'max_lenkzeit_1'        => 600,
				'max_einsatz_1'         => 780,
				'max_lenkzeit_2'        => 1200,
				'max_einsatz_2'         => 1260,
				'pause_nach'            => 270,
				'pause_dauer'           => 45,
				'zweiter_fahrer_stunde' => 30.0,
			),
			'zuschlaege'  => array(
				'wochentag'        => array(
					1 => 0.0,
					2 => 0.0,
					3 => 0.0,
					4 => 0.0,
					5 => 10.0,
					6 => 15.0,
					7 => 5.0,
				),
				'feiertag'         => 15.0,
				'zusatz_feiertage' => array(),
				'nacht_von'        => '00:00',
				'nacht_bis'        => '05:00',
				'nacht_prozent'    => 0.0,
			),
			'saisonen'    => array(
				array(
					'name'    => 'Frühsommer',
					'von'     => '05-01',
					'bis'     => '06-30',
					'prozent' => 10.0,
				),
				array(
					'name'    => 'Advent',
					'von'     => '11-25',
					'bis'     => '12-23',
					'prozent' => 5.0,
				),
			),
			'maut'        => array(
				'tarife'               => array(
					'AT' => array(
						2 => 0.30,
						3 => 0.42,
						4 => 0.42,
					),
					'DE' => array(
						2 => 0.0,
						3 => 0.0,
						4 => 0.0,
					),
					'IT' => array(
						2 => 0.12,
						3 => 0.15,
						4 => 0.15,
					),
					'CH' => array(
						2 => 0.0,
						3 => 0.0,
						4 => 0.0,
					),
				),
				'zuschlag_a12_prozent' => 25.0,
				'sonderstrecken'       => array(
					array(
						'name'     => 'Brennerautobahn A13',
						'betrag_2' => 0.0,
						'betrag_3' => 0.0,
						'orte'     => array( 'Matrei am Brenner', 'Steinach am Brenner', 'Gries am Brenner', 'Sterzing', 'Brixen', 'Bozen', 'Meran', 'Bruneck' ),
					),
					array(
						'name'     => 'Felbertauernstraße',
						'betrag_2' => 0.0,
						'betrag_3' => 0.0,
						'orte'     => array( 'Matrei in Osttirol', 'Virgen', 'Kals am Großglockner', 'St. Jakob in Defereggen', 'Lienz', 'Sillian' ),
					),
					array(
						'name'     => 'Arlbergtunnel',
						'betrag_2' => 0.0,
						'betrag_3' => 0.0,
						'orte'     => array( 'Bludenz', 'Bregenz' ),
					),
				),
			),
			'schaetzung'  => array(
				'umwegfaktor'     => 1.3,
				'geschwindigkeit' => 60,
				'autobahnanteil'  => 50.0,
			),
		);
	}

	/**
	 * Option anlegen, falls sie fehlt (nicht automatisch geladen).
	 */
	public static function anlegen_falls_fehlt(): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::standard(), '', false );
		}
	}

	/**
	 * Aktuelle Sätze, mit Startwerten ergänzt.
	 *
	 * @return array<string, mixed>
	 */
	public static function lesen(): array {
		$gespeichert = get_option( self::OPTION, array() );
		$gespeichert = is_array( $gespeichert ) ? $gespeichert : array();
		$schluessel  = md5( (string) wp_json_encode( $gespeichert ) );
		if ( null === self::$cache || self::$cache[0] !== $schluessel ) {
			self::$cache = array( $schluessel, self::bereinigen( $gespeichert ) );
		}
		return self::$cache[1];
	}

	/**
	 * Zwischenspeicher für lesen().
	 *
	 * @var array{0: string, 1: array}|null
	 */
	private static ?array $cache = null;

	/**
	 * Speichern (vorheriger Stand wird als Sicherung behalten).
	 *
	 * @param array<string, mixed> $d Eingaben.
	 * @return array<string, mixed> Gespeicherte Sätze.
	 */
	public static function speichern( array $d ): array {
		$alt = self::lesen();
		$neu = self::bereinigen( $d );
		update_option( self::OPTION . '_vorher', $alt, false );
		update_option( self::OPTION, $neu, false );
		/**
		 * Kalkulationssätze wurden gespeichert.
		 *
		 * @param array $neu Neue Sätze.
		 * @param array $alt Vorherige Sätze.
		 */
		do_action( 'ldm_saetze_gespeichert', $neu, $alt );
		return $neu;
	}

	/**
	 * Alle Werte prüfen und in die feste Form bringen. Fehlende Werte kommen aus den Startwerten.
	 *
	 * @param array<string, mixed> $d Eingaben.
	 * @return array<string, mixed>
	 */
	public static function bereinigen( array $d ): array {
		$s   = self::standard();
		$z   = static fn( $v, $std ) => ( null === $v || '' === $v ) ? (float) $std : Bustypen::zahl( $v );
		$min = static fn( $v, $std ) => max( 0, (int) round( $z( $v, $std ) ) );
		$out = array( 'geprueft' => ! empty( $d['geprueft'] ) );

		$bh                 = (array) ( $d['betriebshof'] ?? array() );
		$out['betriebshof'] = array(
			'adresse' => sanitize_text_field( (string) ( $bh['adresse'] ?? $s['betriebshof']['adresse'] ) ),
			'lat'     => self::koordinate( $bh['lat'] ?? $s['betriebshof']['lat'], 90 ),
			'lng'     => self::koordinate( $bh['lng'] ?? $s['betriebshof']['lng'], 180 ),
		);

		foreach ( self::LAENDER as $l ) {
			$out['ust'][ $l ] = min( 100.0, max( 0.0, $z( $d['ust'][ $l ] ?? null, $s['ust'][ $l ] ) ) );
		}
		foreach ( $s['zeit'] as $k => $std ) {
			$out['zeit'][ $k ] = $min( $d['zeit'][ $k ] ?? null, $std );
		}
		$out['zeit']['abrechnungstakt'] = max( 1, $out['zeit']['abrechnungstakt'] );
		foreach ( $s['lenkzeit'] as $k => $std ) {
			$out['lenkzeit'][ $k ] = 'zweiter_fahrer_stunde' === $k ? max( 0.0, round( $z( $d['lenkzeit'][ $k ] ?? null, $std ), 2 ) ) : $min( $d['lenkzeit'][ $k ] ?? null, $std );
		}

		$zu = (array) ( $d['zuschlaege'] ?? array() );
		for ( $t = 1; $t <= 7; $t++ ) {
			$out['zuschlaege']['wochentag'][ $t ] = max( -100.0, min( 200.0, $z( $zu['wochentag'][ $t ] ?? null, $s['zuschlaege']['wochentag'][ $t ] ) ) );
		}
		$out['zuschlaege']['feiertag']         = max( -100.0, min( 200.0, $z( $zu['feiertag'] ?? null, $s['zuschlaege']['feiertag'] ) ) );
		$out['zuschlaege']['zusatz_feiertage'] = self::monatstage( $zu['zusatz_feiertage'] ?? $s['zuschlaege']['zusatz_feiertage'] );
		$out['zuschlaege']['nacht_von']        = self::uhrzeit( $zu['nacht_von'] ?? '', $s['zuschlaege']['nacht_von'] );
		$out['zuschlaege']['nacht_bis']        = self::uhrzeit( $zu['nacht_bis'] ?? '', $s['zuschlaege']['nacht_bis'] );
		$out['zuschlaege']['nacht_prozent']    = max( 0.0, min( 200.0, $z( $zu['nacht_prozent'] ?? null, $s['zuschlaege']['nacht_prozent'] ) ) );

		$out['saisonen'] = array();
		foreach ( (array) ( $d['saisonen'] ?? $s['saisonen'] ) as $sa ) {
			$sa   = (array) $sa;
			$name = sanitize_text_field( (string) ( $sa['name'] ?? '' ) );
			$von  = self::monatstage( array( $sa['von'] ?? '' ) );
			$bis  = self::monatstage( array( $sa['bis'] ?? '' ) );
			if ( '' === $name || ! $von || ! $bis ) {
				continue;
			}
			$out['saisonen'][] = array(
				'name'    => $name,
				'von'     => $von[0],
				'bis'     => $bis[0],
				'prozent' => max( -100.0, min( 200.0, Bustypen::zahl( $sa['prozent'] ?? 0 ) ) ),
			);
		}

		$m = (array) ( $d['maut'] ?? array() );
		foreach ( self::LAENDER as $l ) {
			foreach ( self::ACHSEN as $a ) {
				$out['maut']['tarife'][ $l ][ $a ] = max( 0.0, round( $z( $m['tarife'][ $l ][ $a ] ?? null, $s['maut']['tarife'][ $l ][ $a ] ), 4 ) );
			}
		}
		$out['maut']['zuschlag_a12_prozent'] = max( 0.0, min( 200.0, $z( $m['zuschlag_a12_prozent'] ?? null, $s['maut']['zuschlag_a12_prozent'] ) ) );
		$out['maut']['sonderstrecken']       = array();
		foreach ( (array) ( $m['sonderstrecken'] ?? $s['maut']['sonderstrecken'] ) as $st ) {
			$st   = (array) $st;
			$name = sanitize_text_field( (string) ( $st['name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}
			$orte = $st['orte'] ?? array();
			if ( is_string( $orte ) ) {
				$orte = explode( ',', $orte );
			}
			$out['maut']['sonderstrecken'][] = array(
				'name'     => $name,
				'betrag_2' => max( 0.0, round( Bustypen::zahl( $st['betrag_2'] ?? 0 ), 2 ) ),
				'betrag_3' => max( 0.0, round( Bustypen::zahl( $st['betrag_3'] ?? 0 ), 2 ) ),
				'orte'     => array_values( array_filter( array_map( static fn( $o ) => sanitize_text_field( trim( (string) $o ) ), (array) $orte ) ) ),
				// Prüfpunkt auf der Strecke (wie Sofortangebot): Route führt in diesem Umkreis vorbei → Sondermaut.
				'lat'      => self::koordinate( $st['lat'] ?? null, 90 ),
				'lng'      => self::koordinate( $st['lng'] ?? null, 180 ),
				'radius'   => max( 50, min( 5000, (int) round( Bustypen::zahl( $st['radius'] ?? 300 ) ?: 300 ) ) ),
			);
		}

		$sc                = (array) ( $d['schaetzung'] ?? array() );
		$out['schaetzung'] = array(
			'umwegfaktor'     => max( 1.0, min( 3.0, $z( $sc['umwegfaktor'] ?? null, $s['schaetzung']['umwegfaktor'] ) ) ),
			'geschwindigkeit' => max( 10, min( 120, (int) round( $z( $sc['geschwindigkeit'] ?? null, $s['schaetzung']['geschwindigkeit'] ) ) ) ),
			'autobahnanteil'  => max( 0.0, min( 100.0, $z( $sc['autobahnanteil'] ?? null, $s['schaetzung']['autobahnanteil'] ) ) ),
		);
		return $out;
	}

	/**
	 * Koordinate prüfen.
	 *
	 * @param mixed $v   Eingabe.
	 * @param int   $max Grenze (90 bzw. 180).
	 */
	private static function koordinate( $v, int $max ): ?float {
		if ( null === $v || '' === trim( (string) $v ) ) {
			return null;
		}
		$f = Bustypen::zahl( $v );
		return abs( $f ) <= $max ? round( $f, 6 ) : null;
	}

	/**
	 * Liste von Tagen im Format MM-TT (Eingabe auch TT.MM.).
	 *
	 * @param mixed $werte Liste oder Text (eine Angabe je Zeile oder kommagetrennt).
	 * @return array<int, string>
	 */
	public static function monatstage( $werte ): array {
		if ( is_string( $werte ) ) {
			$werte = preg_split( '/[\s,;]+/', $werte );
		}
		$out = array();
		foreach ( (array) $werte as $w ) {
			$w = trim( (string) $w );
			if ( preg_match( '/^(\d{1,2})\.(\d{1,2})\.?$/', $w, $m ) ) {
				$tag   = (int) $m[1];
				$monat = (int) $m[2];
			} elseif ( preg_match( '/^(\d{1,2})-(\d{1,2})$/', $w, $m ) ) {
				$monat = (int) $m[1];
				$tag   = (int) $m[2];
			} else {
				continue;
			}
			if ( checkdate( $monat, $tag, 2028 ) ) {
				$out[] = sprintf( '%02d-%02d', $monat, $tag );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Uhrzeit HH:MM.
	 *
	 * @param mixed  $v   Eingabe.
	 * @param string $std Standard.
	 */
	private static function uhrzeit( $v, string $std ): string {
		return preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', trim( (string) $v ), $m ) ? sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] ) : $std;
	}
}
