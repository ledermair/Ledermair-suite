<?php
/**
 * Stornobedingungen (Entschädigungspauschalen) zentral für alle Module (ab Core 0.15.0, API 14).
 *
 * Mehrere Bedingungen (z. B. Pauschalreise, Tagesfahrt, Mietbus) mit Staffel „ab X Tagen vor der Leistung → Y %“
 * und Servicepauschale je Person. Module berechnen damit die Stornogebühr und den Erstattungsbetrag.
 * Startwerte nach den AGB von Ledermair Reisen (Kap. III–VI, Stand 12/2026) – unter Ledermair › Stornobedingungen änderbar.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Stornobedingungen.
 */
final class Storno {

	public const OPTION = 'ldm_stornobedingungen';

	/**
	 * Startwerte (Staffel absteigend nach Tagen: gilt ab so vielen Tagen vor der Leistung).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function standard(): array {
		return array(
			'pauschalreise' => array( 'name' => 'Pauschalreisen (mehrtägig)', 'hinweis' => 'AGB Kapitel III, Punkt 12', 'service' => 20.0,
				'staffel' => array( array( 'ab' => 40, 'prozent' => 50 ), array( 'ab' => 20, 'prozent' => 70 ), array( 'ab' => 0, 'prozent' => 100 ) ) ),
			'tagesfahrt'    => array( 'name' => 'Tagesfahrten', 'hinweis' => 'AGB Kapitel IV, Punkt 2', 'service' => 20.0,
				'staffel' => array( array( 'ab' => 14, 'prozent' => 0 ), array( 'ab' => 7, 'prozent' => 50 ), array( 'ab' => 0, 'prozent' => 100 ) ) ),
			'mietbus'       => array( 'name' => 'Mietbus mit Kapitän', 'hinweis' => 'AGB Kapitel V, Punkt 6', 'service' => 0.0,
				'staffel' => array( array( 'ab' => 30, 'prozent' => 25 ), array( 'ab' => 4, 'prozent' => 70 ), array( 'ab' => 0, 'prozent' => 100 ) ) ),
			'busanmietung'  => array( 'name' => 'Busanmietung ohne Kapitän', 'hinweis' => 'AGB Kapitel VI, Punkt 6', 'service' => 0.0,
				'staffel' => array( array( 'ab' => 30, 'prozent' => 25 ), array( 'ab' => 4, 'prozent' => 70 ), array( 'ab' => 0, 'prozent' => 100 ) ) ),
		);
	}

	/**
	 * Alle Bedingungen (gespeichert oder Startwerte).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function alle(): array {
		$g = get_option( self::OPTION, null );
		$g = is_array( $g ) && $g ? $g : self::standard();
		foreach ( $g as $k => &$b ) {
			$b['schluessel'] = $k;
			$b['text']       = self::text( $b );
		}
		return $g;
	}

	public static function hole( string $k ): ?array {
		return self::alle()[ $k ] ?? null;
	}

	/**
	 * Speichern (Formular). Staffel: Zeilen mit Tagen und Prozent, leere Zeilen entfallen, eine Stufe „ab 0 Tagen“ wird ergänzt.
	 *
	 * @param array<string, mixed> $d Eingaben je Schlüssel.
	 */
	public static function speichern( array $d ): void {
		$out = array();
		foreach ( $d as $k => $b ) {
			$k = sanitize_key( (string) $k );
			$b = (array) $b;
			$name = sanitize_text_field( (string) ( $b['name'] ?? '' ) );
			if ( '' === $k || '' === $name ) {
				continue;
			}
			$st = array();
			foreach ( (array) ( $b['staffel'] ?? array() ) as $z ) {
				$z = (array) $z;
				if ( '' === trim( (string) ( $z['ab'] ?? '' ) ) || '' === trim( (string) ( $z['prozent'] ?? '' ) ) ) {
					continue;
				}
				$st[ max( 0, (int) $z['ab'] ) ] = array( 'ab' => max( 0, (int) $z['ab'] ), 'prozent' => max( 0, min( 100, (float) str_replace( ',', '.', (string) $z['prozent'] ) ) ) );
			}
			if ( ! isset( $st[0] ) ) {
				$st[0] = array( 'ab' => 0, 'prozent' => 100 );
			}
			krsort( $st );
			$out[ $k ] = array( 'name' => $name, 'hinweis' => sanitize_text_field( (string) ( $b['hinweis'] ?? '' ) ), 'service' => max( 0, round( (float) str_replace( ',', '.', (string) ( $b['service'] ?? 0 ) ), 2 ) ), 'staffel' => array_values( $st ) );
		}
		update_option( self::OPTION, $out ?: self::standard(), false );
	}

	/** Lesbarer Text der Staffel, z. B. „bis 40. Tag vor Leistungsbeginn: 50 % · 39. bis 20. Tag: 70 % · ab 19. Tag: 100 %“. */
	public static function text( array $b ): string {
		$t = array(); $st = array_values( $b['staffel'] ?? array() );
		foreach ( $st as $i => $z ) {
			$bis = $i > 0 ? (int) $st[ $i - 1 ]['ab'] - 1 : null;
			$pr  = 0.0 === (float) $z['prozent'] ? 'kostenlos' : rtrim( rtrim( number_format( (float) $z['prozent'], 1, ',', '' ), '0' ), ',' ) . ' %';
			$t[] = ( null === $bis ? 'bis ' . (int) $z['ab'] . '. Tag vorher' : ( (int) $z['ab'] === $bis ? $bis . '. Tag vorher' : $bis . '. bis ' . (int) $z['ab'] . '. Tag vorher' ) ) . ': ' . $pr;
		}
		$s = implode( ' · ', $t );
		if ( (float) ( $b['service'] ?? 0 ) > 0 ) {
			$s .= ' · zusätzlich Servicepauschale € ' . number_format( (float) $b['service'], 2, ',', '.' ) . ' pro Person';
		}
		return $s;
	}

	/**
	 * Stornogebühr und Erstattung berechnen.
	 *
	 * @param float                $preis    Gesamtpreis der Leistung (brutto).
	 * @param string               $leistung Datum der Leistung (Reise-/Fahrtbeginn, JJJJ-MM-TT).
	 * @param array<string, mixed> $o        profil, datum (Tag der Stornierung, Standard heute), personen (für die Servicepauschale), bezahlt.
	 * @return array<string, mixed>
	 */
	public static function berechnen( float $preis, string $leistung, array $o = array() ): array {
		$b = self::hole( (string) ( $o['profil'] ?? '' ) ) ?? ( self::alle()['pauschalreise'] ?? reset( self::alle() ) );
		$heute = (string) ( $o['datum'] ?? wp_date( 'Y-m-d' ) );
		$tage  = (int) floor( ( strtotime( substr( $leistung, 0, 10 ) . ' 00:00 UTC' ) - strtotime( substr( $heute, 0, 10 ) . ' 00:00 UTC' ) ) / 86400 );
		$stufe = end( $b['staffel'] ); $vorher = null;
		foreach ( $b['staffel'] as $i => $z ) {
			if ( $tage >= (int) $z['ab'] ) {
				$stufe = $z; $vorher = $i > 0 ? (int) $b['staffel'][ $i - 1 ]['ab'] - 1 : null;
				break;
			}
		}
		$prozent  = (float) $stufe['prozent'];
		$personen = max( 0, (int) ( $o['personen'] ?? 0 ) );
		$service  = round( (float) $b['service'] * $personen, 2 );
		$gebuehr  = round( min( $preis, $preis * $prozent / 100 + $service ), 2 );
		$bezahlt  = round( max( 0, (float) ( $o['bezahlt'] ?? 0 ) ), 2 );
		$stufeTxt = $tage < 0 ? 'nach Leistungsbeginn (No-Show)' : ( null === $vorher ? 'bis ' . (int) $stufe['ab'] . '. Tag vorher' : ( (int) $stufe['ab'] === $vorher ? $vorher . '. Tag vorher' : $vorher . '. bis ' . (int) $stufe['ab'] . '. Tag vorher' ) );
		return array(
			'profil' => $b['schluessel'], 'name' => $b['name'], 'tage' => $tage, 'stufe' => $stufeTxt, 'prozent' => $prozent,
			'pauschale' => round( $preis * $prozent / 100, 2 ), 'service' => $service, 'gebuehr' => $gebuehr,
			'bezahlt' => $bezahlt, 'erstattung' => round( max( 0, $bezahlt - $gebuehr ), 2 ), 'offen' => round( max( 0, $gebuehr - $bezahlt ), 2 ),
			'text' => ( 0.0 === $prozent ? 'kostenlos' : rtrim( rtrim( number_format( $prozent, 1, ',', '' ), '0' ), ',' ) . ' % des Preises' ) . ( $tage < 0 ? ' (No-Show / nach Beginn)' : ' (' . $stufeTxt . ', ' . $tage . ' Tage vor Beginn)' ) . ( $service > 0 ? ' + Servicepauschale € ' . number_format( $service, 2, ',', '.' ) : '' ),
		);
	}
}
