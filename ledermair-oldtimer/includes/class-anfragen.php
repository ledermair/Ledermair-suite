<?php
/**
 * Anfragen, Buchungen und Sperrzeiten (Tabelle wp_ldm_ot_anfragen) und die Belegung der Oldtimer.
 *
 * Jeder Eintrag außer „abgesagt“ blockt sein Zeitfenster (block_von–block_bis = Abfahrt am Betriebshof bis Rückkehr,
 * jeweils mit Puffer). Ein Oldtimer gilt als reserviert, wenn so viele Einträge gleichzeitig laufen, wie es
 * Fahrzeuge dieses Typs gibt (meist 1).
 */

namespace Ledermair\Oldtimer;

defined( 'ABSPATH' ) || exit;

final class Anfragen {

	public const STATUS = array(
		'neu'        => 'Neu',
		'bearbeitung' => 'In Bearbeitung',
		'angebot'    => 'Angebot gesendet',
		'gebucht'    => 'Gebucht',
		'abgesagt'   => 'Abgesagt',
		'sperre'     => 'Sperrzeit (intern)',
	);

	public static function tabelle(): string {
		global $wpdb;
		return $wpdb->prefix . 'ldm_ot_anfragen';
	}

	private static function jetzt(): string {
		return current_time( 'mysql' );
	}

	public static function hole( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::tabelle() . ' WHERE id=%d', $id ), ARRAY_A );
		return $r ? self::aufbereiten( $r ) : null;
	}

	private static function aufbereiten( array $r ): array {
		$r['id']       = (int) $r['id'];
		$r['orte']     = json_decode( (string) $r['orte'], true ) ?: array();
		$r['rechnung'] = json_decode( (string) $r['rechnung'], true ) ?: array();
		$r['beginn']   = substr( (string) $r['beginn'], 0, 5 );
		$r['ende']     = substr( (string) $r['ende'], 0, 5 );
		return $r;
	}

	/**
	 * Liste für das Backend.
	 *
	 * @param array $f status, bustyp, von, bis (Datum), suche, kommend (bool).
	 */
	public static function liste( array $f = array() ): array {
		global $wpdb;
		$w = array( '1=1' );
		$a = array();
		if ( ! empty( $f['status'] ) ) {
			$w[] = 'status=%s';
			$a[] = $f['status'];
		} elseif ( empty( $f['mit_sperren'] ) ) {
			$w[] = "status<>'sperre'";
		}
		if ( ! empty( $f['bustyp'] ) ) {
			$w[] = 'bustyp=%s';
			$a[] = $f['bustyp'];
		}
		if ( ! empty( $f['von'] ) ) {
			$w[] = 'datum>=%s';
			$a[] = $f['von'];
		}
		if ( ! empty( $f['bis'] ) ) {
			$w[] = 'datum<=%s';
			$a[] = $f['bis'];
		}
		if ( ! empty( $f['suche'] ) ) {
			$like = '%' . $wpdb->esc_like( (string) $f['suche'] ) . '%';
			$w[]  = '(nr LIKE %s OR name LIKE %s OR email LIKE %s OR firma LIKE %s)';
			array_push( $a, $like, $like, $like, $like );
		}
		$ordnung = ! empty( $f['nach_datum'] ) ? 'datum ASC, beginn ASC' : 'erstellt DESC';
		$sql     = 'SELECT * FROM ' . self::tabelle() . ' WHERE ' . implode( ' AND ', $w ) . " ORDER BY $ordnung LIMIT 500";
		$rows    = $a ? $wpdb->get_results( $wpdb->prepare( $sql, $a ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A );
		return array_map( array( self::class, 'aufbereiten' ), (array) $rows );
	}

	/** Einträge, die im Zeitraum blocken (alles außer abgesagt). */
	public static function blockend( string $bustyp, string $von, string $bis, int $ausser = 0 ): array {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, nr, status, block_von, block_bis FROM ' . self::tabelle() . " WHERE bustyp=%s AND status<>'abgesagt' AND block_von<%s AND block_bis>%s AND id<>%d ORDER BY block_von",
				$bustyp,
				$bis,
				$von,
				$ausser
			),
			ARRAY_A
		);
	}

	/**
	 * Zeiträume, in denen der Oldtimer voll belegt ist (Belegung ≥ Kapazität), zusammengefasst.
	 *
	 * @return array<int, array{von: string, bis: string}> Datum-Uhrzeit 'Y-m-d H:i:s'.
	 */
	public static function reserviert( string $bustyp, string $von, string $bis, int $kapazitaet = 1, int $ausser = 0 ): array {
		$ereignisse = array();
		foreach ( self::blockend( $bustyp, $von, $bis, $ausser ) as $e ) {
			$ereignisse[] = array( $e['block_von'], 1 );
			$ereignisse[] = array( $e['block_bis'], -1 );
		}
		usort( $ereignisse, static fn( $x, $y ) => strcmp( $x[0], $y[0] ) ?: $x[1] <=> $y[1] );
		$out    = array();
		$zaehl  = 0;
		$anfang = null;
		foreach ( $ereignisse as [ $zeit, $d ] ) {
			$vorher = $zaehl;
			$zaehl += $d;
			if ( $vorher < $kapazitaet && $zaehl >= $kapazitaet ) {
				$anfang = $zeit;
			} elseif ( $vorher >= $kapazitaet && $zaehl < $kapazitaet && null !== $anfang ) {
				if ( $out && end( $out )['bis'] >= $anfang ) {
					$out[ count( $out ) - 1 ]['bis'] = $zeit;
				} else {
					$out[] = array( 'von' => $anfang, 'bis' => $zeit );
				}
				$anfang = null;
			}
		}
		return $out;
	}

	/** Ist das Fenster frei? Liefert null oder den ersten belegten Zeitraum. */
	public static function konflikt( string $bustyp, string $von, string $bis, int $kapazitaet, int $ausser = 0 ): ?array {
		foreach ( self::reserviert( $bustyp, gmdate( 'Y-m-d H:i:s', strtotime( $von . ' UTC' ) - DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', strtotime( $bis . ' UTC' ) + DAY_IN_SECONDS ), $kapazitaet, $ausser ) as $r ) {
			if ( $r['von'] < $bis && $r['bis'] > $von ) {
				return $r;
			}
		}
		return null;
	}

	/** Nächste Nummer OT-JJJJ-0001 (Jahr der Anfrage). */
	private static function nummer(): string {
		global $wpdb;
		$jahr = wp_date( 'Y' );
		$max  = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT nr FROM ' . self::tabelle() . ' WHERE nr LIKE %s ORDER BY nr DESC LIMIT 1', 'OT-' . $jahr . '-%' ) );
		$n    = $max ? (int) substr( $max, -4 ) + 1 : 1;
		return sprintf( 'OT-%s-%04d', $jahr, $n );
	}

	/**
	 * Neuen Eintrag speichern – mit Sperre gegen gleichzeitige Anfragen für dasselbe Zeitfenster.
	 *
	 * @param array $d       Spalten.
	 * @param int   $kapazitaet Fahrzeuge dieses Typs.
	 * @return array|\WP_Error Eintrag.
	 */
	public static function anlegen( array $d, int $kapazitaet ) {
		global $wpdb;
		$sperre = 'ldm_ot_' . md5( (string) $d['bustyp'] );
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $sperre ) );
		try {
			if ( 'sperre' !== ( $d['status'] ?? '' ) ) {
				$k = self::konflikt( (string) $d['bustyp'], (string) $d['block_von'], (string) $d['block_bis'], $kapazitaet );
				if ( $k ) {
					return new \WP_Error( 'ldm_ot_belegt', self::belegt_text( $k ) );
				}
			}
			$jetzt = self::jetzt();
			$zeile = array_merge(
				array( 'status' => 'neu', 'orte' => array(), 'rechnung' => array() ),
				$d,
				array( 'nr' => 'sperre' === ( $d['status'] ?? '' ) ? '' : self::nummer(), 'erstellt' => $jetzt, 'geaendert' => $jetzt )
			);
			$zeile['orte']     = wp_json_encode( $zeile['orte'] );
			$zeile['rechnung'] = wp_json_encode( $zeile['rechnung'] );
			if ( false === $wpdb->insert( self::tabelle(), $zeile ) ) {
				return new \WP_Error( 'ldm_ot_db', 'Die Anfrage konnte nicht gespeichert werden. Bitte versuchen Sie es noch einmal oder rufen Sie uns an.' );
			}
			return self::hole( (int) $wpdb->insert_id );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $sperre ) );
		}
	}

	public static function belegt_text( array $k ): string {
		$tag = substr( $k['von'], 8, 2 ) . '.' . substr( $k['von'], 5, 2 ) . '.';
		$von = substr( $k['von'], 11, 5 );
		$bis = substr( $k['bis'], 11, 5 );
		$tag2 = substr( $k['bis'], 0, 10 ) !== substr( $k['von'], 0, 10 ) ? ' (' . substr( $k['bis'], 8, 2 ) . '.' . substr( $k['bis'], 5, 2 ) . '.)' : '';
		return sprintf( 'Der Oldtimer ist am %s von %s bis %s%s schon vergeben (inkl. An- und Rückfahrt). Bitte wählen Sie eine andere Uhrzeit oder einen anderen Tag.', $tag, $von, $bis, $tag2 );
	}

	/** Felder ändern (Backend). */
	public static function aendern( int $id, array $d ): bool {
		global $wpdb;
		foreach ( array( 'orte', 'rechnung' ) as $k ) {
			if ( isset( $d[ $k ] ) && is_array( $d[ $k ] ) ) {
				$d[ $k ] = wp_json_encode( $d[ $k ] );
			}
		}
		$d['geaendert'] = self::jetzt();
		return false !== $wpdb->update( self::tabelle(), $d, array( 'id' => $id ) );
	}

	public static function loeschen( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( self::tabelle(), array( 'id' => $id ) );
	}
}
