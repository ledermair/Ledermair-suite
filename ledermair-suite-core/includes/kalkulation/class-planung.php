<?php
/**
 * Lenk- und Einsatzzeiten sowie Einsatzplanung (Tagesfahrt, Bus bleibt vor Ort, Leerfahrten).
 * Logik wie DriverRules/DutyPlanner im Sofortangebot 0.7.0.
 *
 * Zeiten in Minuten. Ein Einsatztag hat die Form:
 *   datum, art ('fahrt' | 'vorort'), km, lenkzeit, einsatz, fahrer (1, 2 oder 0 = nicht machbar), abschnitte
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Kalkulation;

use Ledermair\Suite\Core\Route\Route;
use Ledermair\Suite\Core\Saetze;

defined( 'ABSPATH' ) || exit;

/**
 * Lenkzeit und Einsatzplanung.
 */
final class Planung {

	/**
	 * Benötigte Pausenminuten für eine Lenkzeit (Pause nach x Minuten, Gutschrift für Stopps, die als Pause zählen).
	 *
	 * @param int $lenkzeit   Minuten.
	 * @param int $gutschrift Anzahl Stopps, die als Pause zählen.
	 */
	public static function pausen( int $lenkzeit, int $gutschrift = 0 ): int {
		if ( $lenkzeit <= 0 ) {
			return 0;
		}
		$l     = Saetze::lesen()['lenkzeit'];
		$noetig = intdiv( $lenkzeit - 1, max( 1, (int) $l['pause_nach'] ) );
		return max( 0, $noetig - $gutschrift ) * (int) $l['pause_dauer'];
	}

	/**
	 * Wie viele Fahrer:innen braucht es? 1, 2 oder 0 (nicht machbar).
	 *
	 * @param int $lenkzeit Minuten.
	 * @param int $einsatz  Minuten.
	 */
	public static function fahrer( int $lenkzeit, int $einsatz ): int {
		$l = Saetze::lesen()['lenkzeit'];
		if ( $lenkzeit <= $l['max_lenkzeit_1'] && $einsatz <= $l['max_einsatz_1'] ) {
			return 1;
		}
		if ( $lenkzeit <= $l['max_lenkzeit_2'] && $einsatz <= $l['max_einsatz_2'] ) {
			return 2;
		}
		return 0;
	}

	/**
	 * Lenk- und Einsatzzeit eines Fahrtages.
	 *
	 * @param int                  $lenkzeit  Reine Fahrzeit des Tages (Minuten).
	 * @param int                  $aufenthalt Wartezeit am Ziel (Minuten).
	 * @param array<string, mixed> $o         lenkzeit_vorher (Fahrzeit bis zum Ziel; Standard = alles),
	 *                                        stopps_min (Stopps unterwegs), gutschrift_vorher / gutschrift_nachher (Stopps, die als Pause zählen),
	 *                                        ruestzeit (bool, Standard true).
	 * @return array<string, mixed> lenkzeit, pausen, stopps, aufenthalt, ruestzeit, einsatz, fahrer, machbar, grund
	 */
	public static function lenkzeit( int $lenkzeit, int $aufenthalt = 0, array $o = array() ): array {
		$s       = Saetze::lesen();
		$vorher  = isset( $o['lenkzeit_vorher'] ) ? max( 0, min( $lenkzeit, (int) $o['lenkzeit_vorher'] ) ) : $lenkzeit;
		$nachher = $lenkzeit - $vorher;
		$gv      = max( 0, (int) ( $o['gutschrift_vorher'] ?? 0 ) );
		$gn      = max( 0, (int) ( $o['gutschrift_nachher'] ?? 0 ) );
		$p_vor   = self::pausen( $vorher, $gv );
		if ( $aufenthalt >= (int) $s['lenkzeit']['pause_dauer'] ) {
			// Die Wartezeit am Ziel gilt als Pause – danach wird getrennt gerechnet.
			$p_nach = self::pausen( $nachher, $gn );
		} else {
			$p_nach = max( 0, self::pausen( $vorher + $nachher, $gv + $gn ) - $p_vor );
		}
		$stopps = max( 0, (int) ( $o['stopps_min'] ?? 0 ) );
		$ruest  = ( $o['ruestzeit'] ?? true ) ? (int) $s['zeit']['ruestzeit'] : 0;
		$einsatz = $ruest + $lenkzeit + $stopps + $p_vor + $p_nach + max( 0, $aufenthalt );
		$fahrer  = self::fahrer( $lenkzeit, $einsatz );
		return array(
			'lenkzeit'   => $lenkzeit,
			'pausen'     => $p_vor + $p_nach,
			'stopps'     => $stopps,
			'aufenthalt' => max( 0, $aufenthalt ),
			'ruestzeit'  => $ruest,
			'einsatz'    => $einsatz,
			'fahrer'     => $fahrer,
			'machbar'    => $fahrer > 0,
			'grund'      => $fahrer > 0 ? '' : 'Lenk- oder Einsatzzeit auch mit zwei Fahrer:innen überschritten.',
		);
	}

	/**
	 * Einsatzplanung einer Fahrt.
	 *
	 * @param array<string, mixed> $r abfahrt ('JJJJ-MM-TT HH:MM', Abfahrt am Startort),
	 *                                rueckfahrt ('JJJJ-MM-TT HH:MM', Abfahrt am Ziel zur Rückfahrt),
	 *                                strecken: anfahrt (Hof → Start), hinfahrt (Start → Ziel), rueckfahrt (Ziel → Start),
	 *                                          heimfahrt (Start → Hof), hof_ziel (Hof → Ziel, optional für Leerfahrten),
	 *                                stopps_hin / stopps_rueck: Liste [minuten, pause (bool – zählt als Pause)],
	 *                                bus_bleibt_vor_ort (bool, Standard true).
	 * @return array<int, array<string, mixed>>|\WP_Error Varianten: schluessel, tage, naechte_vorort, fahrer, km, machbar, fehler
	 */
	public static function einsatz( array $r ) {
		$zone = Kalender::zone();
		$ab   = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', (string) ( $r['abfahrt'] ?? '' ), $zone );
		$zu   = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', (string) ( $r['rueckfahrt'] ?? '' ), $zone );
		if ( ! $ab || ! $zu ) {
			return new \WP_Error( 'ldm_zeit', 'Bitte Abfahrt und Rückfahrt im Format JJJJ-MM-TT HH:MM angeben.' );
		}
		$tag_ab = $ab->setTime( 0, 0 );
		$tag_zu = $zu->setTime( 0, 0 );
		if ( $tag_zu < $tag_ab ) {
			return new \WP_Error( 'ldm_zeit', 'Die Rückfahrt liegt vor der Abfahrt.' );
		}
		$st = (array) ( $r['strecken'] ?? array() );
		$leg = static fn( string $k ) => isset( $st[ $k ] ) && is_array( $st[ $k ] ) ? array_merge( Route::leer(), $st[ $k ] ) : Route::leer();
		$an  = $leg( 'anfahrt' );
		$hin = $leg( 'hinfahrt' );
		$rue = $leg( 'rueckfahrt' );
		$heim = $leg( 'heimfahrt' );
		$hz  = isset( $st['hof_ziel'] ) && is_array( $st['hof_ziel'] ) ? array_merge( Route::leer(), $st['hof_ziel'] ) : null;

		list( $stopps_hin, $gut_hin )   = self::stopps( (array) ( $r['stopps_hin'] ?? array() ) );
		list( $stopps_rue, $gut_rue ) = self::stopps( (array) ( $r['stopps_rueck'] ?? array() ) );
		$tage = (int) $tag_ab->diff( $tag_zu )->days + 1;

		if ( 1 === $tage ) {
			$morgen    = $an['minuten'] + $hin['minuten'];
			$nachmittag = $rue['minuten'] + $heim['minuten'];
			$p_hin     = self::pausen( $morgen, $gut_hin );
			$ab_min    = (int) $ab->format( 'G' ) * 60 + (int) $ab->format( 'i' );
			$zu_min    = (int) $zu->format( 'G' ) * 60 + (int) $zu->format( 'i' );
			$ankunft   = $ab_min + $hin['minuten'] + $stopps_hin + $p_hin;
			$warten    = $zu_min - $ankunft;
			if ( $warten < 0 ) {
				return array(
					array(
						'schluessel'     => 'tagesfahrt',
						'tage'           => array(),
						'naechte_vorort' => 0,
						'fahrer'         => 0,
						'km'             => 0.0,
						'machbar'        => false,
						'fehler'         => 'rueckfahrt_vor_ankunft',
					),
				);
			}
			$lz = self::lenkzeit(
				$morgen + $nachmittag,
				$warten,
				array(
					'lenkzeit_vorher'    => $morgen,
					'stopps_min'         => $stopps_hin + $stopps_rue,
					'gutschrift_vorher'  => $gut_hin,
					'gutschrift_nachher' => $gut_rue,
				)
			);
			return array( self::variante( 'tagesfahrt', array( self::fahrtag( $tag_ab, array( $an, $hin, $rue, $heim ), $lz ) ) ) );
		}

		$varianten = array();
		// Variante 1: Bus bleibt vor Ort.
		$erster = self::einweg( $tag_ab, array( $an, $hin ), $stopps_hin, $gut_hin );
		$letzter = self::einweg( $tag_zu, array( $rue, $heim ), $stopps_rue, $gut_rue );
		$liste  = array( $erster );
		$z      = Saetze::lesen()['zeit'];
		for ( $i = 1; $i < $tage - 1; $i++ ) {
			$liste[] = array(
				'datum'      => $tag_ab->modify( "+{$i} days" )->format( 'Y-m-d' ),
				'art'        => 'vorort',
				'km'         => (float) $z['vorort_km_tag'],
				'lenkzeit'   => (int) $z['vorort_zeit_tag'],
				'einsatz'    => (int) $z['vorort_zeit_tag'],
				'fahrer'     => 1,
				'abschnitte' => array(),
			);
		}
		$liste[]     = $letzter;
		$varianten[] = self::variante( 'bleibt_vor_ort', $liste, $tage - 1 );

		// Variante 2: Leerfahrten (Bus fährt heim und holt die Gruppe wieder ab).
		$bleibt = (bool) ( $r['bus_bleibt_vor_ort'] ?? true );
		if ( ! $bleibt && null !== $hz ) {
			$varianten[] = self::variante(
				'leerfahrten',
				array(
					self::einweg( $tag_ab, array( $an, $hin, $hz ), $stopps_hin, $gut_hin ),
					self::einweg( $tag_zu, array( $hz, $rue, $heim ), $stopps_rue, $gut_rue ),
				)
			);
		}
		return $varianten;
	}

	/**
	 * Stopps zusammenzählen.
	 *
	 * @param array $stopps Liste [minuten, pause].
	 * @return array{0: int, 1: int} Minuten, Gutschriften.
	 */
	private static function stopps( array $stopps ): array {
		$min   = 0;
		$gut   = 0;
		$pause = (int) Saetze::lesen()['lenkzeit']['pause_dauer'];
		foreach ( $stopps as $s ) {
			$m    = max( 0, (int) ( $s['minuten'] ?? 0 ) );
			$min += $m;
			if ( ! empty( $s['pause'] ) && $m >= $pause ) {
				++$gut;
			}
		}
		return array( $min, $gut );
	}

	/**
	 * Fahrtag in eine Richtung (z. B. Anreise).
	 *
	 * @param \DateTimeImmutable $datum      Tag.
	 * @param array              $abschnitte Strecken.
	 * @param int                $stopps     Stopp-Minuten.
	 * @param int                $gutschrift Stopps, die als Pause zählen.
	 * @return array<string, mixed>
	 */
	private static function einweg( \DateTimeImmutable $datum, array $abschnitte, int $stopps, int $gutschrift ): array {
		$fahr = array_sum( array_map( static fn( $a ) => (int) $a['minuten'], $abschnitte ) );
		$lz   = self::lenkzeit(
			$fahr,
			0,
			array(
				'stopps_min'        => $stopps,
				'gutschrift_vorher' => $gutschrift,
			)
		);
		return self::fahrtag( $datum, $abschnitte, $lz );
	}

	/**
	 * Einsatztag „Fahrt“.
	 *
	 * @param \DateTimeImmutable $datum      Tag.
	 * @param array              $abschnitte Strecken.
	 * @param array              $lz         Ergebnis von lenkzeit().
	 * @return array<string, mixed>
	 */
	private static function fahrtag( \DateTimeImmutable $datum, array $abschnitte, array $lz ): array {
		return array(
			'datum'      => $datum->format( 'Y-m-d' ),
			'art'        => 'fahrt',
			'km'         => (float) array_sum( array_map( static fn( $a ) => (float) $a['km'], $abschnitte ) ),
			'lenkzeit'   => $lz['lenkzeit'],
			'einsatz'    => $lz['einsatz'],
			'pausen'     => $lz['pausen'],
			'fahrer'     => $lz['fahrer'],
			'abschnitte' => array_values( $abschnitte ),
		);
	}

	/**
	 * Variante zusammenstellen.
	 *
	 * @param string $schluessel     tagesfahrt | bleibt_vor_ort | leerfahrten.
	 * @param array  $tage           Einsatztage.
	 * @param int    $naechte_vorort Nächte der Fahrer:innen vor Ort.
	 * @return array<string, mixed>
	 */
	private static function variante( string $schluessel, array $tage, int $naechte_vorort = 0 ): array {
		$fahrer  = $tage ? max( array_column( $tage, 'fahrer' ) ) : 0;
		$machbar = (bool) $tage && ! in_array( 0, array_column( $tage, 'fahrer' ), true );
		return array(
			'schluessel'     => $schluessel,
			'tage'           => $tage,
			'naechte_vorort' => $naechte_vorort,
			'fahrer'         => $fahrer,
			'km'             => round( (float) array_sum( array_column( $tage, 'km' ) ), 2 ),
			'machbar'        => $machbar,
			'fehler'         => $machbar ? '' : 'lenkzeit',
		);
	}
}
