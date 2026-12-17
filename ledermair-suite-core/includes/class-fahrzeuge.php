<?php
/**
 * Fahrzeuge: die konkreten Busse mit Sitzplan.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Speichern und Lesen von Fahrzeugen. Nur der Core greift auf die Tabelle zu.
 */
final class Fahrzeuge {

	/** Darstellungsstil des Sitzplans – gleiche Schlüssel wie in der Reisebuchung. */
	public const STILE = array(
		'modern' => 'Reisebus (modern)',
		'klein'  => 'Kleinbus',
		'old'    => 'Oldtimer',
	);

	/**
	 * Fahrzeuge lesen.
	 *
	 * @param array<string, mixed> $filter bustyp, ausstattung, aktiv (true/false/null).
	 * @return array<int, array<string, mixed>>
	 */
	public static function alle( array $filter = array() ): array {
		global $wpdb;
		$t     = Installation::tabelle( 'fahrzeuge' );
		$where = array( '1=1' );
		$args  = array();
		if ( isset( $filter['bustyp'] ) ) {
			$where[] = 'bustyp = %s';
			$args[]  = (string) $filter['bustyp'];
		}
		if ( isset( $filter['aktiv'] ) && null !== $filter['aktiv'] ) {
			$where[] = 'aktiv = %d';
			$args[]  = $filter['aktiv'] ? 1 : 0;
		}
		$sql = "SELECT * FROM {$t} WHERE " . implode( ' AND ', $where ) . ' ORDER BY reihenfolge ASC, name ASC';
		if ( $args ) {
			$sql = $wpdb->prepare( $sql, $args ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$rows = array_map( array( self::class, 'aufbereiten' ), (array) $wpdb->get_results( $sql, ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! empty( $filter['ausstattung'] ) ) {
			$noetig = (array) $filter['ausstattung'];
			$rows   = array_values( array_filter( $rows, static fn( $f ) => ! array_diff( $noetig, $f['ausstattung'] ) ) );
		}
		return $rows;
	}

	/**
	 * Ein Fahrzeug.
	 *
	 * @param int $id ID.
	 * @return array<string, mixed>|null
	 */
	public static function hole( int $id ): ?array {
		global $wpdb;
		$t   = Installation::tabelle( 'fahrzeuge' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? self::aufbereiten( $row ) : null;
	}

	/**
	 * Datenbankzeile in die Form der Schnittstelle bringen.
	 *
	 * @param array<string, mixed> $r Zeile.
	 * @return array<string, mixed>
	 */
	private static function aufbereiten( array $r ): array {
		$plan = Sitzplan::bereinigen( (string) $r['sitzplan'] );
		return array(
			'id'                => (int) $r['id'],
			'name'              => (string) $r['name'],
			'kennzeichen'       => (string) $r['kennzeichen'],
			'bustyp'            => (string) $r['bustyp'],
			'sitzplan'          => $plan,
			'fahrgastplaetze'   => Sitzplan::fahrgastplaetze( $plan ),
			'plaetze_gesamt'    => Sitzplan::plaetze_gesamt( $plan ),
			'gesperrte_plaetze' => Sitzplan::gesperrte_plaetze( $plan ),
			'stil'              => (string) $r['stil'],
			'ausstattung'       => Ausstattung::bereinigen( json_decode( (string) $r['ausstattung'], true ) ),
			'foto_id'           => (int) $r['foto_id'],
			'sitzplan_bild_id'  => (int) $r['sitzplan_bild_id'],
			'kurztext'          => (string) ( $r['kurztext'] ?? '' ),
			'aktiv'             => (bool) $r['aktiv'],
			'reihenfolge'       => (int) $r['reihenfolge'],
			'geaendert_am'      => (string) ( $r['geaendert_am'] ?? '' ),
			'geaendert_von'     => (int) $r['geaendert_von'],
		);
	}

	/**
	 * Prüfen und speichern.
	 *
	 * @param array<string, mixed> $d  Daten.
	 * @param int                  $id Bestehende ID oder 0 für neu.
	 * @return int|\WP_Error ID.
	 */
	public static function speichern( array $d, int $id = 0 ) {
		global $wpdb;
		$t    = Installation::tabelle( 'fahrzeuge' );
		$name = sanitize_text_field( (string) ( $d['name'] ?? '' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'ldm_name', 'Bitte einen Namen eingeben.' );
		}
		$bustyp = sanitize_key( (string) ( $d['bustyp'] ?? '' ) );
		if ( '' !== $bustyp && ! Bustypen::hole( $bustyp ) ) {
			return new \WP_Error( 'ldm_bustyp', 'Der gewählte Bustyp existiert nicht.' );
		}
		$plan = Sitzplan::bereinigen( $d['sitzplan'] ?? array() );
		$stil = (string) ( $d['stil'] ?? 'modern' );

		$alt = $id ? self::hole( $id ) : null;
		if ( $id && ! $alt ) {
			return new \WP_Error( 'ldm_unbekannt', 'Dieses Fahrzeug gibt es nicht mehr.' );
		}
		if ( $alt && $alt['sitzplan'] !== $plan ) {
			/**
			 * Module können eine Sitzplan-Änderung ablehnen (z. B. wenn gebuchte Plätze wegfallen würden).
			 *
			 * @param true|\WP_Error     $erlaubt true oder Fehler mit Begründung.
			 * @param int                $id      Fahrzeug-ID.
			 * @param array<int, string> $neu     Neuer Sitzplan.
			 * @param array<int, string> $alt     Bisheriger Sitzplan.
			 */
			$erlaubt = apply_filters( 'ldm_sitzplan_aendern_erlaubt', true, $id, $plan, $alt['sitzplan'] );
			if ( is_wp_error( $erlaubt ) ) {
				return $erlaubt;
			}
		}

		$zeile = array(
			'name'             => mb_substr( $name, 0, 120 ),
			'kennzeichen'      => mb_substr( sanitize_text_field( (string) ( $d['kennzeichen'] ?? '' ) ), 0, 30 ),
			'bustyp'           => $bustyp,
			'sitzplan'         => wp_json_encode( $plan ),
			'stil'             => isset( self::STILE[ $stil ] ) ? $stil : 'modern',
			'ausstattung'      => wp_json_encode( Ausstattung::bereinigen( $d['ausstattung'] ?? array() ) ),
			'foto_id'          => max( 0, (int) ( $d['foto_id'] ?? 0 ) ),
			'sitzplan_bild_id' => max( 0, (int) ( $d['sitzplan_bild_id'] ?? 0 ) ),
			'kurztext'         => sanitize_textarea_field( (string) ( $d['kurztext'] ?? '' ) ),
			'aktiv'            => empty( $d['aktiv'] ) ? 0 : 1,
			'reihenfolge'      => (int) ( $d['reihenfolge'] ?? 0 ),
			'geaendert_am'     => current_time( 'mysql' ),
			'geaendert_von'    => get_current_user_id(),
		);
		if ( $alt ) {
			$ok = $wpdb->update( $t, $zeile, array( 'id' => $id ) );
		} else {
			$ok = $wpdb->insert( $t, $zeile );
			$id = (int) $wpdb->insert_id;
		}
		if ( false === $ok ) {
			return new \WP_Error( 'ldm_db', 'Speichern fehlgeschlagen: ' . $wpdb->last_error );
		}
		/**
		 * Ein Fahrzeug wurde gespeichert.
		 *
		 * @param int        $id  Fahrzeug-ID.
		 * @param array|null $alt Vorheriger Stand (null = neu).
		 */
		do_action( 'ldm_fahrzeug_gespeichert', $id, $alt );
		return $id;
	}

	/**
	 * Löschen, wenn kein Modul widerspricht.
	 *
	 * @param int $id ID.
	 * @return true|\WP_Error
	 */
	public static function loeschen( int $id ) {
		global $wpdb;
		if ( ! self::hole( $id ) ) {
			return new \WP_Error( 'ldm_unbekannt', 'Dieses Fahrzeug gibt es nicht mehr.' );
		}
		/**
		 * Module können das Löschen verhindern (z. B. Reisebuchung, wenn Reisen das Fahrzeug nutzen).
		 *
		 * @param true|\WP_Error $erlaubt true oder Fehler mit Begründung.
		 * @param int            $id      Fahrzeug-ID.
		 */
		$erlaubt = apply_filters( 'ldm_fahrzeug_loeschen_erlaubt', true, $id );
		if ( is_wp_error( $erlaubt ) ) {
			return $erlaubt;
		}
		$wpdb->delete( Installation::tabelle( 'fahrzeuge' ), array( 'id' => $id ) );
		do_action( 'ldm_fahrzeug_geloescht', $id );
		return true;
	}
}
