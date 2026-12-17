<?php
/**
 * Feiertage (Österreich) und Zuschläge je Tag – Logik wie im Sofortangebot 0.7.0.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Kalkulation;

use Ledermair\Suite\Core\Saetze;

defined( 'ABSPATH' ) || exit;

/**
 * Feiertage, Saisonen, Wochentags- und Feiertagszuschlag.
 */
final class Kalender {

	/**
	 * Cache je Jahr.
	 *
	 * @var array<int, array<string, string>>
	 */
	private static array $jahre = array();

	/**
	 * Datum aus Text (JJJJ-MM-TT).
	 *
	 * @param mixed $d Eingabe.
	 */
	public static function datum( $d ): ?\DateTimeImmutable {
		if ( $d instanceof \DateTimeImmutable ) {
			return $d->setTimezone( self::zone() )->setTime( 0, 0 );
		}
		$x = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $d, self::zone() );
		return ( $x && $x->format( 'Y-m-d' ) === (string) $d ) ? $x : null;
	}

	/**
	 * Zeitzone Europe/Vienna.
	 */
	public static function zone(): \DateTimeZone {
		return new \DateTimeZone( 'Europe/Vienna' );
	}

	/**
	 * Feiertage eines Jahres: JJJJ-MM-TT => Name (gesetzlich AT + zusätzliche aus den Sätzen).
	 *
	 * @param int $jahr Jahr.
	 * @return array<string, string>
	 */
	public static function feiertage( int $jahr ): array {
		if ( isset( self::$jahre[ $jahr ] ) ) {
			return self::$jahre[ $jahr ];
		}
		$fest = array(
			'01-01' => 'Neujahr',
			'01-06' => 'Heilige Drei Könige',
			'05-01' => 'Staatsfeiertag',
			'08-15' => 'Mariä Himmelfahrt',
			'10-26' => 'Nationalfeiertag',
			'11-01' => 'Allerheiligen',
			'12-08' => 'Mariä Empfängnis',
			'12-25' => 'Christtag',
			'12-26' => 'Stefanitag',
		);
		$tage = array();
		foreach ( $fest as $md => $name ) {
			$tage[ "{$jahr}-{$md}" ] = $name;
		}
		$ostern = self::ostersonntag( $jahr );
		foreach ( array(
			0  => 'Ostersonntag',
			1  => 'Ostermontag',
			39 => 'Christi Himmelfahrt',
			49 => 'Pfingstsonntag',
			50 => 'Pfingstmontag',
			60 => 'Fronleichnam',
		) as $plus => $name ) {
			$tage[ $ostern->modify( "+{$plus} days" )->format( 'Y-m-d' ) ] = $name;
		}
		foreach ( Saetze::lesen()['zuschlaege']['zusatz_feiertage'] as $md ) {
			if ( ! isset( $tage[ "{$jahr}-{$md}" ] ) ) {
				$tage[ "{$jahr}-{$md}" ] = 'Zusätzlicher Feiertag';
			}
		}
		ksort( $tage );
		return self::$jahre[ $jahr ] = $tage;
	}

	/**
	 * Cache leeren (nach dem Speichern der Sätze).
	 */
	public static function zuruecksetzen(): void {
		self::$jahre = array();
	}

	/**
	 * Name des Feiertags oder null.
	 *
	 * @param \DateTimeImmutable $d Datum.
	 */
	public static function feiertag( \DateTimeImmutable $d ): ?string {
		return self::feiertage( (int) $d->format( 'Y' ) )[ $d->format( 'Y-m-d' ) ] ?? null;
	}

	/**
	 * Ostersonntag (Gauß/Meeus).
	 *
	 * @param int $j Jahr.
	 */
	public static function ostersonntag( int $j ): \DateTimeImmutable {
		$a = $j % 19;
		$b = intdiv( $j, 100 );
		$c = $j % 100;
		$d = intdiv( $b, 4 );
		$e = $b % 4;
		$f = intdiv( $b + 8, 25 );
		$g = intdiv( $b - $f + 1, 3 );
		$h = ( 19 * $a + $b - $d - $g + 15 ) % 30;
		$i = intdiv( $c, 4 );
		$k = $c % 4;
		$l = ( 32 + 2 * $e + 2 * $i - $h - $k ) % 7;
		$m = intdiv( $a + 11 * $h + 22 * $l, 451 );
		$monat = intdiv( $h + $l - 7 * $m + 114, 31 );
		$tag   = ( ( $h + $l - 7 * $m + 114 ) % 31 ) + 1;
		return ( new \DateTimeImmutable( 'now', self::zone() ) )->setDate( $j, $monat, $tag )->setTime( 0, 0 );
	}

	/**
	 * Zuschlag eines Tages: max(Wochentag, Feiertag – falls Feiertag) + höchste passende Saison.
	 *
	 * @param \DateTimeImmutable $d Datum.
	 * @return array{datum: string, prozent: float, wochentag: float, feiertag: ?string, saison: ?string, saison_prozent: float}
	 */
	public static function zuschlag_tag( \DateTimeImmutable $d ): array {
		$s        = Saetze::lesen()['zuschlaege'];
		$wochentag = (float) ( $s['wochentag'][ (int) $d->format( 'N' ) ] ?? 0.0 );
		$feiertag  = self::feiertag( $d );
		$tag       = null !== $feiertag ? max( $wochentag, (float) $s['feiertag'] ) : $wochentag;
		$saison    = null;
		$sp        = 0.0;
		$md        = $d->format( 'm-d' );
		foreach ( Saetze::lesen()['saisonen'] as $sa ) {
			$drin = $sa['von'] <= $sa['bis'] ? ( $md >= $sa['von'] && $md <= $sa['bis'] ) : ( $md >= $sa['von'] || $md <= $sa['bis'] );
			if ( $drin && (float) $sa['prozent'] > $sp ) {
				$sp     = (float) $sa['prozent'];
				$saison = $sa['name'];
			}
		}
		return array(
			'datum'          => $d->format( 'Y-m-d' ),
			'prozent'        => $tag + $sp,
			'wochentag'      => $wochentag,
			'feiertag'       => $feiertag,
			'saison'         => $saison,
			'saison_prozent' => $sp,
		);
	}

	/**
	 * Zuschlag über mehrere Tage: Durchschnitt der Tageswerte (wie Sofortangebot).
	 *
	 * @param array<int, mixed> $daten Daten (JJJJ-MM-TT).
	 * @return array{prozent: float, tage: array<int, array>}
	 */
	public static function zuschlaege( array $daten ): array {
		$tage = array();
		foreach ( $daten as $d ) {
			$x = self::datum( $d );
			if ( $x ) {
				$tage[] = self::zuschlag_tag( $x );
			}
		}
		$summe = array_sum( array_column( $tage, 'prozent' ) );
		return array(
			'prozent' => $tage ? round( $summe / count( $tage ), 2 ) : 0.0,
			'tage'    => $tage,
		);
	}

	/**
	 * Alle Tage von … bis (einschließlich).
	 *
	 * @param \DateTimeImmutable $von Erster Tag.
	 * @param \DateTimeImmutable $bis Letzter Tag.
	 * @return array<int, string>
	 */
	public static function zeitraum( \DateTimeImmutable $von, \DateTimeImmutable $bis ): array {
		$out = array();
		for ( $d = $von; $d <= $bis && count( $out ) < 60; $d = $d->modify( '+1 day' ) ) {
			$out[] = $d->format( 'Y-m-d' );
		}
		return $out;
	}
}
