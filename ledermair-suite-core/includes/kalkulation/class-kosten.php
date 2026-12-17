<?php
/**
 * Maut, Buskosten und Gesamtkalkulation – Rechenweg wie im Sofortangebot 0.7.0.
 *
 * Geld in € netto (2 Nachkommastellen), Zeiten in Minuten.
 * Eine Rechenzeile hat die Form: art, text, betrag, details.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Kalkulation;

use Ledermair\Suite\Core\Bustypen;
use Ledermair\Suite\Core\Route\Route;
use Ledermair\Suite\Core\Saetze;

defined( 'ABSPATH' ) || exit;

/**
 * Kostenrechnung.
 */
final class Kosten {

	/**
	 * Zahl deutsch formatieren.
	 *
	 * @param float $z Zahl.
	 * @param int   $n Stellen.
	 */
	private static function z( float $z, int $n = 2 ): string {
		return number_format( $z, $n, ',', '.' );
	}

	/**
	 * Rechenzeile.
	 *
	 * @param string $art     Kurzname.
	 * @param string $text    Text für den Rechenweg.
	 * @param float  $betrag  € netto.
	 * @param array  $details Werte.
	 * @return array<string, mixed>
	 */
	private static function zeile( string $art, string $text, float $betrag, array $details = array() ): array {
		return array(
			'art'     => $art,
			'text'    => $text,
			'betrag'  => round( $betrag, 2 ),
			'details' => $details,
		);
	}

	/**
	 * Maut eines Busses.
	 *
	 * @param array<string, float> $maut_km Maut-km je Land.
	 * @param array                $bustyp  Bustyp mit Preisen.
	 * @param array                $o       sonderstrecken (Namen, je Durchfahrt), orte (Ortsnamen), km_a12.
	 * @return array{betrag: float, zeilen: array, warnungen: array}
	 */
	public static function maut( array $maut_km, array $bustyp, array $o = array() ): array {
		$m      = Saetze::lesen()['maut'];
		$achsen = in_array( (int) $bustyp['achsen'], Saetze::ACHSEN, true ) ? (int) $bustyp['achsen'] : 2;
		$zeilen = array();
		$warn   = array();
		$summe  = 0.0;
		ksort( $maut_km );
		foreach ( $maut_km as $land => $km ) {
			$km = (float) $km;
			if ( $km <= 0 ) {
				continue;
			}
			if ( 'AT' === $land && null !== $bustyp['maut_km_at'] ) {
				$satz = (float) $bustyp['maut_km_at'];
			} elseif ( isset( $m['tarife'][ $land ][ $achsen ] ) ) {
				$satz = (float) $m['tarife'][ $land ][ $achsen ];
			} else {
				$warn[] = 'Mautsatz fehlt: ' . $land;
				continue;
			}
			$b        = round( $km * $satz, 2 );
			$summe   += $b;
			$zeilen[] = self::zeile( 'maut', 'Maut ' . $land . ': ' . self::z( $km, 1 ) . ' km × ' . self::z( $satz, 4 ) . ' €', $b, array( 'land' => $land, 'km' => round( $km, 1 ), 'satz' => $satz ) );
		}
		$a12 = (float) ( $o['km_a12'] ?? 0 );
		if ( $a12 > 0 && $m['zuschlag_a12_prozent'] > 0 ) {
			$satz     = null !== $bustyp['maut_km_at'] ? (float) $bustyp['maut_km_at'] : (float) ( $m['tarife']['AT'][ $achsen ] ?? 0 );
			$b        = round( $a12 * $satz * $m['zuschlag_a12_prozent'] / 100, 2 );
			$summe   += $b;
			$zeilen[] = self::zeile( 'maut_a12', 'Zuschlag A12 Unterinntal: ' . self::z( $a12, 1 ) . ' km × ' . self::z( $satz, 4 ) . ' € × ' . self::z( $m['zuschlag_a12_prozent'], 0 ) . ' %', $b, array( 'km' => $a12 ) );
		}
		$durchfahrten = array();
		foreach ( (array) ( $o['sonderstrecken'] ?? array() ) as $name ) {
			$durchfahrten[ (string) $name ] = ( $durchfahrten[ (string) $name ] ?? 0 ) + 1;
		}
		$orte = array_map( static fn( $x ) => mb_strtolower( trim( (string) $x ) ), (array) ( $o['orte'] ?? array() ) );
		foreach ( $m['sonderstrecken'] as $st ) {
			$n = $durchfahrten[ $st['name'] ] ?? 0;
			if ( 0 === $n && $orte && array_intersect( $orte, array_map( 'mb_strtolower', $st['orte'] ) ) ) {
				$n = 1;
			}
			$betrag = $achsen >= 3 ? (float) $st['betrag_3'] : (float) $st['betrag_2'];
			if ( $n < 1 ) {
				continue;
			}
			if ( $betrag <= 0 ) {
				$warn[] = 'Sondermaut ohne Betrag: ' . $st['name'];
				continue;
			}
			$b        = round( $betrag * $n, 2 );
			$summe   += $b;
			$zeilen[] = self::zeile( 'sondermaut', $st['name'] . ': ' . $n . ' × ' . self::z( $betrag ) . ' €', $b, array( 'strecke' => $st['name'], 'durchfahrten' => $n ) );
		}
		return array(
			'betrag'    => round( $summe, 2 ),
			'zeilen'    => $zeilen,
			'warnungen' => $warn,
		);
	}

	/**
	 * Kosten eines Busses (Standard-Kalkulation).
	 *
	 * @param array<string, mixed> $f bustyp (Schlüssel), anzahl (Busse, Standard 1), variante (aus ldm_einsatzplanung) oder tage + naechte_vorort,
	 *                                reisedaten (für Zuschläge; Standard: alle Tage vom ersten bis zum letzten Einsatztag),
	 *                                zuschlaege (bool, Standard true), nachtminuten (Minuten im Nachtfenster), orte (für Sondermaut).
	 * @return array<string, mixed>|\WP_Error bustyp, anzahl, zeilen, netto_je_bus, netto, ust_satz, ust, brutto, zuschlag, warnungen
	 */
	public static function bus( array $f ) {
		$bt = Bustypen::hole( (string) ( $f['bustyp'] ?? '' ) );
		if ( ! $bt ) {
			return new \WP_Error( 'ldm_bustyp', 'Bustyp nicht gefunden.' );
		}
		$v      = (array) ( $f['variante'] ?? array() );
		$tage   = array_values( (array) ( $f['tage'] ?? $v['tage'] ?? array() ) );
		$naechte = (int) ( $f['naechte_vorort'] ?? $v['naechte_vorort'] ?? 0 );
		if ( ! $tage ) {
			return new \WP_Error( 'ldm_tage', 'Keine Einsatztage angegeben.' );
		}
		$s      = Saetze::lesen();
		$zeilen = array();
		$n_tage = count( $tage );

		// 1. Kilometer.
		$km = round( (float) array_sum( array_map( static fn( $t ) => (float) $t['km'], $tage ) ), 1 );
		$b  = round( $km * $bt['preis_km'], 2 );
		$zeilen[] = self::zeile( 'km', self::z( $km, 1 ) . ' km × ' . self::z( $bt['preis_km'], 4 ) . ' €', $b, array( 'km' => $km, 'satz' => $bt['preis_km'] ) );
		$basis    = $b;

		// 2. Zeit: Tagessatz oder Einsatzstunden.
		if ( $bt['tagessatz'] > 0 ) {
			$b        = round( $n_tage * $bt['tagessatz'], 2 );
			$zeilen[] = self::zeile( 'tagessatz', $n_tage . ' Einsatztag(e) × ' . self::z( $bt['tagessatz'] ) . ' €', $b, array( 'tage' => $n_tage ) );
		} else {
			$takt   = max( 1, (int) $s['zeit']['abrechnungstakt'] );
			$min_tag = 1 === $n_tage ? (int) $s['zeit']['mindesteinsatz'] : max( (int) $s['zeit']['mindesteinsatz'], (int) $s['zeit']['mindestzeit_mehrtaegig'] );
			$minuten = 0;
			foreach ( $tage as $t ) {
				$minuten += max( (int) ( ceil( (int) $t['einsatz'] / $takt ) * $takt ), $min_tag );
			}
			$std      = round( $minuten / 60, 2 );
			$b        = round( $std * $bt['preis_stunde'], 2 );
			$zeilen[] = self::zeile( 'stunden', self::z( $std ) . ' Einsatzstunden × ' . self::z( $bt['preis_stunde'] ) . ' €', $b, array( 'stunden' => $std ) );
		}
		$basis += $b;

		// Optionaler Grundpreis (Ausflugsziele/Wienwochen; Sofortangebot: 0).
		if ( $bt['grundpreis'] > 0 ) {
			$zeilen[] = self::zeile( 'grundpreis', 'Grundpreis', $bt['grundpreis'] );
			$basis   += $bt['grundpreis'];
		}

		// 3. Mindestpreis je Einsatztag.
		$min = $bt['mindestpreis'] * $n_tage;
		if ( $basis < $min ) {
			$zeilen[] = self::zeile( 'mindestpreis', 'Aufstockung auf Mindestpreis ' . self::z( $bt['mindestpreis'] ) . ' € × ' . $n_tage . ' Tag(e)', $min - $basis );
			$basis    = $min;
		}

		// 4. Zuschläge (Wochentag/Feiertag/Saison; Durchschnitt über die Reisetage).
		$zuschlag = array(
			'prozent' => 0.0,
			'tage'    => array(),
		);
		if ( $f['zuschlaege'] ?? true ) {
			$daten = (array) ( $f['reisedaten'] ?? array() );
			if ( ! $daten ) {
				$von   = Kalender::datum( $tage[0]['datum'] );
				$bis   = Kalender::datum( $tage[ $n_tage - 1 ]['datum'] );
				$daten = ( $von && $bis ) ? Kalender::zeitraum( $von, $bis ) : array();
			}
			$zuschlag = Kalender::zuschlaege( $daten );
			if ( 0.0 !== $zuschlag['prozent'] ) {
				$zeilen[] = self::zeile( 'zuschlag', 'Zuschlag ' . self::z( $zuschlag['prozent'] ) . ' % auf ' . self::z( $basis ) . ' €', $basis * $zuschlag['prozent'] / 100, array( 'prozent' => $zuschlag['prozent'] ) );
			}
		}
		$nacht = max( 0, (int) ( $f['nachtminuten'] ?? 0 ) );
		if ( $nacht > 0 && $s['zuschlaege']['nacht_prozent'] > 0 ) {
			$zeilen[] = self::zeile( 'nacht', 'Nachtzuschlag ' . self::z( $nacht / 60 ) . ' Std. × ' . self::z( $bt['preis_stunde'] ) . ' € × ' . self::z( $s['zuschlaege']['nacht_prozent'], 0 ) . ' %', $nacht / 60 * $bt['preis_stunde'] * $s['zuschlaege']['nacht_prozent'] / 100 );
		}

		// 5. Fahrer:innen.
		$fahrer = max( array_map( static fn( $t ) => (int) $t['fahrer'], $tage ) );
		if ( $fahrer >= 2 ) {
			$min_fahrt = array_sum( array_map( static fn( $t ) => 'fahrt' === $t['art'] ? (int) $t['einsatz'] : 0, $tage ) );
			$std       = round( $min_fahrt / 60, 2 );
			$satz      = (float) $s['lenkzeit']['zweiter_fahrer_stunde'];
			$zeilen[]  = self::zeile( 'zweiter_fahrer', 'Zweite:r Fahrer:in ' . self::z( $std ) . ' Std. × ' . self::z( $satz ) . ' €', $std * $satz, array( 'stunden' => $std ) );
		}
		if ( $naechte > 0 && $bt['fahrer_nacht'] > 0 ) {
			$zeilen[] = self::zeile( 'uebernachtung', 'Übernachtung Fahrer:in ' . $naechte . ' Nacht/Nächte × ' . max( 1, $fahrer ) . ' × ' . self::z( $bt['fahrer_nacht'] ) . ' €', $naechte * max( 1, $fahrer ) * $bt['fahrer_nacht'] );
		}

		// 6. Maut.
		$abschnitte = array();
		foreach ( $tage as $t ) {
			array_push( $abschnitte, ...array_values( (array) ( $t['abschnitte'] ?? array() ) ) );
		}
		$summe = Route::summe( $abschnitte );
		$maut  = self::maut(
			$summe['maut_km'],
			$bt,
			array(
				'sonderstrecken' => $summe['sonderstrecken'],
				'orte'           => (array) ( $f['orte'] ?? array() ),
				'km_a12'         => $summe['km_a12'],
			)
		);
		array_push( $zeilen, ...$maut['zeilen'] );

		$je_bus = round( array_sum( array_column( $zeilen, 'betrag' ) ), 2 );
		$anzahl = max( 1, (int) ( $f['anzahl'] ?? 1 ) );
		$netto  = round( $je_bus * $anzahl, 2 );
		$ust    = self::ust_satz( $summe['km_je_land'] );
		$out    = array(
			'bustyp'       => $bt['id'],
			'name'         => $bt['name'],
			'sitze'        => $bt['sitze'],
			'anzahl'       => $anzahl,
			'zeilen'       => $zeilen,
			'netto_je_bus' => $je_bus,
			'netto'        => $netto,
			'ust_satz'     => $ust,
			'ust'          => round( $netto * $ust / 100, 2 ),
			'brutto'       => round( $netto * ( 1 + $ust / 100 ), 2 ),
			'zuschlag'     => $zuschlag,
			'fahrer'       => $fahrer,
			'km'           => $km,
			'warnungen'    => $maut['warnungen'],
		);
		/**
		 * Ergebnis der Standard-Kalkulation anpassen.
		 *
		 * @param array $out Ergebnis.
		 * @param array $f   Eingabe.
		 */
		return apply_filters( 'ldm_buskosten', $out, $f );
	}

	/**
	 * Umsatzsteuersatz, gewichtet nach km je Land (ohne Angaben: Satz Österreich).
	 *
	 * @param array<string, float> $km_je_land km je Land.
	 */
	public static function ust_satz( array $km_je_land ): float {
		$saetze = Saetze::lesen()['ust'];
		$gesamt = array_sum( $km_je_land );
		if ( $gesamt <= 0 ) {
			return (float) $saetze['AT'];
		}
		$s = 0.0;
		foreach ( $km_je_land as $land => $km ) {
			$s += (float) $km / $gesamt * (float) ( $saetze[ $land ] ?? 0.0 );
		}
		return round( $s, 2 );
	}

	/**
	 * Einfache Teilstrecke (z. B. Betriebshof ↔ Schule): km × €/km + Zeit × €/Std., ohne Mindestpreis und ohne Zuschläge.
	 *
	 * @param string $bustyp  Schlüssel.
	 * @param float  $km      Kilometer.
	 * @param int    $minuten Minuten.
	 * @param array  $o       anzahl_busse.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function fahrt( string $bustyp, float $km, int $minuten, array $o = array() ) {
		$bt = Bustypen::hole( $bustyp );
		if ( ! $bt ) {
			return new \WP_Error( 'ldm_bustyp', 'Bustyp nicht gefunden.' );
		}
		$n   = max( 1, (int) ( $o['anzahl_busse'] ?? 1 ) );
		$std = round( max( 0, $minuten ) / 60, 2 );
		$z   = array(
			self::zeile( 'km', self::z( $km, 1 ) . ' km × ' . self::z( $bt['preis_km'], 4 ) . ' €', round( max( 0.0, $km ) * $bt['preis_km'], 2 ) ),
			self::zeile( 'stunden', self::z( $std ) . ' Std. × ' . self::z( $bt['preis_stunde'] ) . ' €', round( $std * $bt['preis_stunde'], 2 ) ),
		);
		$je = round( array_sum( array_column( $z, 'betrag' ) ), 2 );
		return array(
			'bustyp'       => $bt['id'],
			'anzahl'       => $n,
			'zeilen'       => $z,
			'netto_je_bus' => $je,
			'netto'        => round( $je * $n, 2 ),
		);
	}

	/**
	 * Gesamtkalkulation: Busauswahl, Einsatzplanung, Kosten je Bus und Variante, günstigste Variante.
	 *
	 * @param array<string, mixed> $r Fahrt wie bei ldm_einsatzplanung() plus personen, reisedaten, orte, nachtminuten.
	 * @param array<string, mixed> $o ausstattung, bustyp (Wunsch), max_busse, modul, zuschlaege.
	 * @return array<string, mixed> ok, grund, variante, busse, netto, ust_satz, ust, brutto, alternativen, warnungen, groessere
	 */
	public static function gesamt( array $r, array $o = array() ): array {
		$fehler = static fn( string $grund, string $text ) => array(
			'ok'    => false,
			'grund' => $grund,
			'text'  => $text,
		);
		$personen = (int) ( $r['personen'] ?? 0 );
		$plan     = ldm_busplanung(
			$personen,
			array(
				'ausstattung' => (array) ( $o['ausstattung'] ?? array() ),
				'bustyp'      => (string) ( $o['bustyp'] ?? '' ),
				'max_busse'   => (int) ( $o['max_busse'] ?? 0 ),
				'modul'       => (string) ( $o['modul'] ?? '' ),
			)
		);
		if ( ! $plan['moeglich'] ) {
			return $fehler( $plan['grund'], 'kein_passender_bus' === $plan['grund'] ? 'Kein passender Bus.' : 'Für diese Gruppengröße bitte individuell anfragen.' );
		}
		$varianten = Planung::einsatz( $r );
		if ( is_wp_error( $varianten ) ) {
			return $fehler( 'eingabe', $varianten->get_error_message() );
		}
		$machbar = array();
		foreach ( $varianten as $v ) {
			if ( 'rueckfahrt_vor_ankunft' === $v['fehler'] ) {
				return $fehler( 'rueckfahrt_vor_ankunft', 'Die Rückfahrt liegt vor der Ankunft am Ziel.' );
			}
			if ( $v['machbar'] ) {
				$machbar[] = $v;
			}
		}
		if ( ! $machbar ) {
			return $fehler( 'lenkzeit', 'Lenk- und Einsatzzeiten lassen sich so nicht einhalten.' );
		}
		$kandidaten = array();
		foreach ( $machbar as $v ) {
			$busse = array();
			foreach ( $plan['busse'] as $b ) {
				$k = self::bus(
					array(
						'bustyp'       => $b['bustyp'],
						'anzahl'       => $b['anzahl'],
						'variante'     => $v,
						'reisedaten'   => (array) ( $r['reisedaten'] ?? array() ),
						'zuschlaege'   => $o['zuschlaege'] ?? true,
						'orte'         => (array) ( $r['orte'] ?? array() ),
						'nachtminuten' => (int) ( $r['nachtminuten'] ?? 0 ),
					)
				);
				if ( is_wp_error( $k ) ) {
					return $fehler( 'bustyp', $k->get_error_message() );
				}
				$busse[] = $k;
			}
			$kandidaten[] = array(
				'variante' => $v,
				'busse'    => $busse,
				'netto'    => round( array_sum( array_column( $busse, 'netto' ) ), 2 ),
			);
		}
		usort( $kandidaten, static fn( $a, $b ) => $a['netto'] <=> $b['netto'] );
		$best  = array_shift( $kandidaten );
		$ust   = round( array_sum( array_column( $best['busse'], 'ust' ) ), 2 );
		$warn  = array();
		foreach ( $best['busse'] as $b ) {
			array_push( $warn, ...$b['warnungen'] );
		}
		return array(
			'ok'           => true,
			'grund'        => '',
			'variante'     => $best['variante'],
			'busse'        => $best['busse'],
			'anzahl_busse' => $plan['anzahl_busse'],
			'netto'        => $best['netto'],
			'ust'          => $ust,
			'brutto'       => round( $best['netto'] + $ust, 2 ),
			'alternativen' => array_map(
				static fn( $k ) => array(
					'variante' => $k['variante']['schluessel'],
					'netto'    => $k['netto'],
				),
				$kandidaten
			),
			'groessere'    => $plan['groessere'],
			'warnungen'    => array_values( array_unique( $warn ) ),
		);
	}
}
