<?php
/**
 * Rabattcodes und Gutscheine für alle Module (ab 0.7.0, API-Stand 7).
 *
 * Ein Code wird einmal im Core gepflegt und gilt in den angehakten Modulen. Die Module prüfen Codes mit
 * ldm_rabatt_pruefen(), rechnen den Rabatt selbst (sie kennen ihren Preis) und buchen die Einlösung mit
 * ldm_rabatt_einloesen() bzw. nehmen sie mit ldm_rabatt_zuruecknehmen() wieder zurück (z. B. bei Storno).
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Rabattcodes.
 */
final class Rabatte {

	/** Arten: Schlüssel => [Bezeichnung, Einheit des Werts, Erklärung]. */
	public const ARTEN = array(
		'prozent'   => array( 'Prozent-Rabatt', '%', 'Ermäßigung in Prozent auf den Preis des Moduls (Reise bzw. Busfahrt).' ),
		'betrag'    => array( 'Betrag-Rabatt', '€', 'Fester Betrag in Euro, höchstens bis zum Preis.' ),
		'gutschein' => array( 'Gutschein mit Guthaben', '€', 'Guthaben in Euro; wird bei jeder Einlösung um den genutzten Betrag kleiner.' ),
		'frei'      => array( 'Freikarten', 'Stück', 'Anzahl Personen, die kostenlos mitfahren (Reisebuchung: inkl. Eintritte).' ),
		'frei_km'   => array( 'Kostenlose Kilometer', 'km', 'So viele Kilometer der Busfahrt werden nicht verrechnet.' ),
		'anfahrt'   => array( 'Anfahrt kostenlos', '', 'Anfahrt und Heimfahrt ab dem Betriebshof werden nicht verrechnet.' ),
	);

	/**
	 * Unterstützte Arten je Modul (aus der Modul-Anmeldung, Angabe „rabattarten“).
	 *
	 * @return array<string, array{name: string, arten: array<int, string>}>
	 */
	public static function module(): array {
		$out = array();
		foreach ( Module::alle() as $k => $m ) {
			if ( ! empty( $m['rabattarten'] ) ) {
				$out[ $k ] = array( 'name' => $m['name'], 'arten' => $m['rabattarten'] );
			}
		}
		return $out;
	}

	/**
	 * Code normalisieren (Großbuchstaben, ohne Leerzeichen).
	 *
	 * @param string $code Code.
	 */
	public static function norm( string $code ): string {
		return strtoupper( (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $code ) );
	}

	/**
	 * Zeile in Array.
	 *
	 * @param array<string, mixed> $r DB-Zeile.
	 * @return array<string, mixed>
	 */
	private static function aus_db( array $r ): array {
		return array(
			'id'               => (int) $r['id'],
			'code'             => (string) $r['code'],
			'art'              => (string) $r['art'],
			'wert'             => (float) $r['wert'],
			'guthaben'         => null === $r['guthaben'] ? null : (float) $r['guthaben'],
			'max_einloesungen' => (int) $r['max_einloesungen'],
			'eingeloest'       => (int) $r['eingeloest'],
			'gueltig_ab'       => (string) ( $r['gueltig_ab'] ?? '' ),
			'gueltig_bis'      => (string) ( $r['gueltig_bis'] ?? '' ),
			'module'           => array_values( array_filter( (array) json_decode( (string) $r['module'], true ) ) ),
			'einschraenkung'   => (array) json_decode( (string) $r['einschraenkung'], true ),
			'notiz'            => (string) $r['notiz'],
			'aktiv'            => (bool) $r['aktiv'],
			'erstellt'         => (string) $r['erstellt'],
		);
	}

	/**
	 * Alle Codes.
	 *
	 * @param string $modul Nur Codes, die in diesem Modul gelten (leer = alle).
	 * @return array<int, array<string, mixed>>
	 */
	public static function alle( string $modul = '' ): array {
		global $wpdb;
		$t   = Installation::tabelle( 'rabattcodes' );
		$out = array_map( array( self::class, 'aus_db' ), (array) $wpdb->get_results( "SELECT * FROM {$t} ORDER BY erstellt DESC, id DESC", ARRAY_A ) ); // phpcs:ignore
		if ( '' !== $modul ) {
			$out = array_values( array_filter( $out, static fn( $c ) => self::gilt_in( $c, $modul ) ) );
		}
		return $out;
	}

	/**
	 * Ein Code.
	 *
	 * @param int|string $id_oder_code ID oder Code.
	 * @return array<string, mixed>|null
	 */
	public static function hole( $id_oder_code ): ?array {
		global $wpdb;
		$t = Installation::tabelle( 'rabattcodes' );
		$r = is_int( $id_oder_code )
			? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id=%d", $id_oder_code ), ARRAY_A ) // phpcs:ignore
			: $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE code=%s", self::norm( (string) $id_oder_code ) ), ARRAY_A ); // phpcs:ignore
		return $r ? self::aus_db( $r ) : null;
	}

	/**
	 * Gilt der Code in diesem Modul (Modul angehakt bzw. keins angehakt) und kann das Modul die Art?
	 *
	 * @param array<string, mixed> $c     Code.
	 * @param string               $modul Modul-Kürzel.
	 */
	public static function gilt_in( array $c, string $modul ): bool {
		$m = self::module();
		if ( isset( $m[ $modul ] ) && ! in_array( $c['art'], $m[ $modul ]['arten'], true ) ) {
			return false;
		}
		return ! $c['module'] || in_array( $modul, $c['module'], true );
	}

	/**
	 * Lesbare Beschreibung, z. B. „10 % Ermäßigung“.
	 *
	 * @param array<string, mixed> $c Code.
	 */
	public static function label( array $c ): string {
		$z = static fn( float $v ) => rtrim( rtrim( number_format( $v, 2, ',', '.' ), '0' ), ',' );
		switch ( $c['art'] ) {
			case 'prozent':
				return $z( $c['wert'] ) . ' % Ermäßigung';
			case 'betrag':
				return '€ ' . $z( $c['wert'] ) . ' Ermäßigung';
			case 'gutschein':
				return 'Gutschein, Guthaben € ' . $z( (float) $c['guthaben'] );
			case 'frei':
				return (int) $c['wert'] > 1 ? (int) $c['wert'] . ' Freikarten' : 'Freikarte';
			case 'frei_km':
				return $z( $c['wert'] ) . ' km kostenlos';
			case 'anfahrt':
				return 'Anfahrt kostenlos';
		}
		return (string) $c['art'];
	}

	/**
	 * Code prüfen.
	 *
	 * @param string               $code    Eingegebener Code.
	 * @param string               $modul   Modul-Kürzel.
	 * @param array<string, mixed> $kontext datum (JJJJ-MM-TT, Standard heute).
	 * @return array<string, mixed> ok, fehler, code (id, code, art, wert, guthaben, label, einschraenkung des Moduls).
	 */
	public static function pruefen( string $code, string $modul, array $kontext = array() ): array {
		$c = self::hole( self::norm( $code ) );
		if ( '' === self::norm( $code ) ) {
			return array( 'ok' => false, 'fehler' => 'Bitte einen Code eingeben.' );
		}
		if ( ! $c || ! self::gilt_in( $c, $modul ) ) {
			return array( 'ok' => false, 'fehler' => 'Diesen Code kennen wir leider nicht.' );
		}
		if ( ! $c['aktiv'] ) {
			return array( 'ok' => false, 'fehler' => 'Dieser Code ist nicht mehr aktiv.' );
		}
		$heute = wp_date( 'Y-m-d' );
		$datum = preg_match( '/^\d{4}-\d\d-\d\d$/', (string) ( $kontext['datum'] ?? '' ) ) ? (string) $kontext['datum'] : $heute;
		if ( $c['gueltig_ab'] && $datum < $c['gueltig_ab'] ) {
			return array( 'ok' => false, 'fehler' => 'Dieser Code gilt erst ab ' . wp_date( 'd.m.Y', strtotime( $c['gueltig_ab'] . ' 12:00' ) ) . '.' );
		}
		if ( $c['gueltig_bis'] && $heute > $c['gueltig_bis'] ) {
			return array( 'ok' => false, 'fehler' => 'Dieser Code ist am ' . wp_date( 'd.m.Y', strtotime( $c['gueltig_bis'] . ' 12:00' ) ) . ' abgelaufen.' );
		}
		if ( $c['max_einloesungen'] > 0 && $c['eingeloest'] >= $c['max_einloesungen'] ) {
			return array( 'ok' => false, 'fehler' => 'Dieser Code wurde bereits vollständig eingelöst.' );
		}
		if ( 'gutschein' === $c['art'] && (float) $c['guthaben'] <= 0 ) {
			return array( 'ok' => false, 'fehler' => 'Dieser Gutschein hat kein Guthaben mehr.' );
		}
		return array(
			'ok'   => true,
			'code' => array(
				'id'             => $c['id'],
				'code'           => $c['code'],
				'art'            => $c['art'],
				'wert'           => $c['wert'],
				'guthaben'       => $c['guthaben'],
				'label'          => self::label( $c ),
				'einschraenkung' => (array) ( $c['einschraenkung'][ $modul ] ?? array() ),
			),
		);
	}

	/**
	 * Einlösung buchen (prüft erneut unter Sperre).
	 *
	 * @param string $code   Code.
	 * @param string $modul  Modul.
	 * @param float  $betrag Gewährter Rabatt in € (bei Gutscheinen wird das Guthaben um diesen Betrag kleiner).
	 * @param string $bezug  z. B. Buchungs- oder Anfragenummer.
	 * @return true|\WP_Error
	 */
	public static function einloesen( string $code, string $modul, float $betrag, string $bezug ) {
		global $wpdb;
		$t = Installation::tabelle( 'rabattcodes' );
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE code=%s FOR UPDATE", self::norm( $code ) ), ARRAY_A ); // phpcs:ignore
		$p = self::pruefen( $code, $modul );
		if ( ! $r || empty( $p['ok'] ) ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore
			return new \WP_Error( 'ldm_rabatt', (string) ( $p['fehler'] ?? 'Code ungültig.' ) );
		}
		$betrag = max( 0.0, round( $betrag, 2 ) );
		if ( 'gutschein' === $r['art'] ) {
			$betrag = min( $betrag, (float) $r['guthaben'] );
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET eingeloest=eingeloest+1, guthaben=GREATEST(0,guthaben-%f) WHERE id=%d", $betrag, (int) $r['id'] ) ); // phpcs:ignore
		} else {
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET eingeloest=eingeloest+1 WHERE id=%d", (int) $r['id'] ) ); // phpcs:ignore
		}
		$wpdb->insert(
			Installation::tabelle( 'rabatt_log' ),
			array(
				'code_id' => (int) $r['id'],
				'modul'   => sanitize_key( $modul ),
				'bezug'   => mb_substr( sanitize_text_field( $bezug ), 0, 100 ),
				'betrag'  => $betrag,
				'zeit'    => current_time( 'mysql' ),
			)
		);
		$wpdb->query( 'COMMIT' ); // phpcs:ignore
		return true;
	}

	/**
	 * Einlösungen zu einem Bezug zurücknehmen (Zähler −1, Gutschein-Guthaben zurück).
	 *
	 * @param string $modul Modul.
	 * @param string $bezug Bezug wie beim Einlösen.
	 * @return int Anzahl zurückgenommener Einlösungen.
	 */
	public static function zuruecknehmen( string $modul, string $bezug ): int {
		global $wpdb;
		$t = Installation::tabelle( 'rabattcodes' );
		$l = Installation::tabelle( 'rabatt_log' );
		$n = 0;
		$eintraege = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$l} WHERE modul=%s AND bezug=%s AND storniert=0", sanitize_key( $modul ), $bezug ), ARRAY_A ); // phpcs:ignore
		foreach ( $eintraege as $e ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET eingeloest=GREATEST(0,eingeloest-1), guthaben=IF(art='gutschein', guthaben+%f, guthaben) WHERE id=%d", (float) $e['betrag'], (int) $e['code_id'] ) ); // phpcs:ignore
			$wpdb->update( $l, array( 'storniert' => 1 ), array( 'id' => (int) $e['id'] ) );
			++$n;
		}
		return $n;
	}

	/**
	 * Einlösungen eines Codes.
	 *
	 * @param int $id Code-ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function einloesungen( int $id ): array {
		global $wpdb;
		$l = Installation::tabelle( 'rabatt_log' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$l} WHERE code_id=%d ORDER BY id DESC LIMIT 200", $id ), ARRAY_A ); // phpcs:ignore
	}

	/**
	 * Anlegen oder ändern.
	 *
	 * @param array<string, mixed> $d  Daten (code, art, wert, guthaben, max_einloesungen, eingeloest, gueltig_ab, gueltig_bis,
	 *                                 module, einschraenkung, notiz, aktiv).
	 * @param int                  $id 0 = neu.
	 * @return int|\WP_Error ID.
	 */
	public static function speichern( array $d, int $id = 0 ) {
		global $wpdb;
		$t    = Installation::tabelle( 'rabattcodes' );
		$alt  = $id ? self::hole( $id ) : null;
		$code = self::norm( (string) ( $d['code'] ?? '' ) );
		$art  = (string) ( $d['art'] ?? '' );
		if ( '' === $code || strlen( $code ) > 40 ) {
			return new \WP_Error( 'ldm_rabatt', 'Bitte einen Code mit höchstens 40 Zeichen angeben (Buchstaben, Ziffern, - und _).' );
		}
		if ( ! isset( self::ARTEN[ $art ] ) ) {
			return new \WP_Error( 'ldm_rabatt', 'Bitte eine Art wählen.' );
		}
		$wert = 'anfahrt' === $art ? 0.0 : round( (float) str_replace( ',', '.', (string) ( $d['wert'] ?? 0 ) ), 2 );
		if ( 'anfahrt' !== $art && $wert <= 0 ) {
			return new \WP_Error( 'ldm_rabatt', 'Bitte einen Wert größer als 0 angeben.' );
		}
		if ( 'prozent' === $art && $wert > 100 ) {
			return new \WP_Error( 'ldm_rabatt', 'Ein Prozent-Rabatt kann höchstens 100 % sein.' );
		}
		$dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE code=%s", $code ) ); // phpcs:ignore
		if ( $dup && (int) $dup !== $id ) {
			return new \WP_Error( 'ldm_rabatt', 'Den Code „' . $code . '“ gibt es schon.' );
		}
		$datum  = static fn( $v ) => preg_match( '/^\d{4}-\d\d-\d\d$/', (string) $v ) ? (string) $v : null;
		$module = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $d['module'] ?? array() ) ), array_keys( Module::alle() + self::module() ) ) );
		$ein    = array();
		foreach ( (array) ( $d['einschraenkung'] ?? array() ) as $m => $felder ) {
			foreach ( (array) $felder as $f => $v ) {
				if ( '' !== (string) $v && '0' !== (string) $v ) {
					$ein[ sanitize_key( (string) $m ) ][ sanitize_key( (string) $f ) ] = sanitize_text_field( (string) $v );
				}
			}
		}
		$guthaben = null;
		if ( 'gutschein' === $art ) {
			$guthaben = isset( $d['guthaben'] ) && '' !== (string) $d['guthaben'] ? round( (float) str_replace( ',', '.', (string) $d['guthaben'] ), 2 ) : ( $alt && 'gutschein' === $alt['art'] ? $alt['guthaben'] : $wert );
		}
		$zeile = array(
			'code'             => $code,
			'art'              => $art,
			'wert'             => $wert,
			'guthaben'         => $guthaben,
			'max_einloesungen' => max( 0, (int) ( $d['max_einloesungen'] ?? 0 ) ),
			'gueltig_ab'       => $datum( $d['gueltig_ab'] ?? '' ),
			'gueltig_bis'      => $datum( $d['gueltig_bis'] ?? '' ),
			'module'           => wp_json_encode( $module ),
			'einschraenkung'   => wp_json_encode( (object) $ein ),
			'notiz'            => mb_substr( sanitize_text_field( (string) ( $d['notiz'] ?? '' ) ), 0, 255 ),
			'aktiv'            => ! empty( $d['aktiv'] ) ? 1 : 0,
		);
		if ( isset( $d['eingeloest'] ) ) {
			$zeile['eingeloest'] = max( 0, (int) $d['eingeloest'] );
		}
		if ( $id ) {
			$wpdb->update( $t, $zeile, array( 'id' => $id ) );
			return $id;
		}
		$zeile['erstellt'] = current_time( 'mysql' );
		$wpdb->insert( $t, $zeile );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Löschen (nur ohne Einlösungen; sonst deaktivieren).
	 *
	 * @param int $id ID.
	 * @return true|\WP_Error
	 */
	public static function loeschen( int $id ) {
		global $wpdb;
		$c = self::hole( $id );
		if ( ! $c ) {
			return true;
		}
		if ( $c['eingeloest'] > 0 ) {
			return new \WP_Error( 'ldm_rabatt', 'Der Code wurde schon eingelöst und bleibt deshalb gespeichert. Bitte stattdessen deaktivieren.' );
		}
		$wpdb->delete( Installation::tabelle( 'rabattcodes' ), array( 'id' => $id ) );
		return true;
	}

	/**
	 * Zufälliger Gutschein-Code, z. B. GS-K7M2QP.
	 */
	public static function neuer_code(): string {
		$z = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		do {
			$c = 'GS-';
			for ( $i = 0; $i < 6; $i++ ) {
				$c .= $z[ random_int( 0, strlen( $z ) - 1 ) ];
			}
		} while ( self::hole( $c ) );
		return $c;
	}
}
