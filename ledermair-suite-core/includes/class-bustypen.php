<?php
/**
 * Bustypen: womit gerechnet wird (Sitze, Preise, Maut-Achsen).
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Speichern und Lesen von Bustypen. Nur der Core greift auf die Tabelle zu.
 */
final class Bustypen {

	/** Preisfelder – gehen nie an den Browser. */
	public const PREISFELDER = array( 'grundpreis', 'preis_km', 'preis_stunde', 'mindestpreis', 'tagessatz', 'tagespauschale_standort', 'fahrer_stunde', 'fahrer_nacht', 'maut_km_at', 'pauschale' );

	/** Leistungen, die in der Pauschale enthalten sind (ab 0.8.0) – keine Preise, dürfen an den Browser. */
	public const PAUSCHALE_INKL = array( 'pauschale_stunden', 'pauschale_km' );

	/**
	 * Felder mit Bezeichnung, Typ und Hilfetext (für Formular und Prüfung).
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function preisfelder_info(): array {
		return array(
			'preis_km'                => array( 'Preis pro km', 'geld4', '€ netto je gefahrenem km.' ),
			'preis_stunde'            => array( 'Preis pro Einsatzstunde', 'geld', '€ netto je Einsatzstunde (inkl. Fahrer:in).' ),
			'mindestpreis'            => array( 'Mindestpreis pro Einsatztag', 'geld', '€ netto. Unter diesen Betrag fällt km + Zeit nie.' ),
			'tagessatz'               => array( 'Tagessatz (optional)', 'geld', '€ netto. Wenn größer 0, ersetzt er den Stundenpreis: Einsatztage × Tagessatz.' ),
			'grundpreis'              => array( 'Grundpreis pro Einsatz (optional)', 'geld', '€ netto, einmal je Bus. Das Sofortangebot kennt keinen Grundpreis – bei 0 rechnet der Core genau wie das Sofortangebot.' ),
			'fahrer_nacht'            => array( 'Fahrer:in Übernachtung & Spesen', 'geld', '€ netto je Bus und Nacht (mehrtägige Fahrten).' ),
			'fahrer_stunde'           => array( 'Fahrerstunde (optional)', 'geld', '€ netto. Nur für Module, die Fahrerkosten getrennt rechnen (z. B. Wienwochen).' ),
			'tagespauschale_standort' => array( 'Tagespauschale vor Ort (optional)', 'geld', '€ netto je Tag, wenn der Bus am Zielort bleibt (z. B. Wienwoche). Gerechnet wird im Modul.' ),
			'maut_km_at'              => array( 'Eigener Mautsatz Österreich (optional)', 'geld4', '€ netto je Maut-km. Leer lassen = Satz aus der Mauttabelle nach Achsen (Kalkulation › Maut).' ),
			'pauschale'               => array( 'Pauschale je Einsatz (optional)', 'geld', '€ netto für ein Paket mit den unten genannten Stunden und Kilometern (z. B. Oldtimer: 6 h inkl. 100 km). Darüber zählen „Preis pro km“ und „Preis pro Einsatzstunde“. Gerechnet wird im Modul.' ),
		);
	}

	/**
	 * Alle Bustypen (Rohdaten, inkl. Preise).
	 *
	 * @param bool $nur_aktive Nur aktive.
	 * @return array<int, array<string, mixed>>
	 */
	public static function alle( bool $nur_aktive = false ): array {
		global $wpdb;
		$t    = Installation::tabelle( 'bustypen' );
		$sql  = "SELECT * FROM {$t}" . ( $nur_aktive ? ' WHERE aktiv = 1' : '' ) . ' ORDER BY reihenfolge ASC, sitze ASC, name ASC';
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- keine Benutzereingaben.
		return array_map( array( self::class, 'aufbereiten' ), (array) $rows );
	}

	/**
	 * Ein Bustyp über den Schlüssel.
	 *
	 * @param string $schluessel z. B. "reisebus-50".
	 * @return array<string, mixed>|null
	 */
	public static function hole( string $schluessel ): ?array {
		global $wpdb;
		$t   = Installation::tabelle( 'bustypen' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE schluessel = %s", $schluessel ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? self::aufbereiten( $row ) : null;
	}

	/**
	 * Datenbankzeile in die Form der Schnittstelle bringen.
	 *
	 * @param array<string, mixed> $r Zeile.
	 * @return array<string, mixed>
	 */
	private static function aufbereiten( array $r ): array {
		$maut = ( null === $r['maut_km_at'] || '' === $r['maut_km_at'] ) ? null : (float) $r['maut_km_at'];
		return array(
			'id'                      => (string) $r['schluessel'],
			'name'                    => (string) $r['name'],
			'kurztext'                => (string) ( $r['kurztext'] ?? '' ),
			'sitze'                   => (int) $r['sitze'],
			'achsen'                  => (int) $r['achsen'],
			'grundpreis'              => (float) $r['grundpreis'],
			'preis_km'                => (float) $r['preis_km'],
			'preis_stunde'            => (float) $r['preis_stunde'],
			'mindestpreis'            => (float) $r['mindestpreis'],
			'tagessatz'               => (float) $r['tagessatz'],
			'tagespauschale_standort' => (float) $r['tagespauschale_standort'],
			'fahrer_stunde'           => (float) $r['fahrer_stunde'],
			'fahrer_nacht'            => (float) $r['fahrer_nacht'],
			'maut_km_at'              => $maut,
			'pauschale'               => (float) ( $r['pauschale'] ?? 0 ),
			'pauschale_stunden'       => (int) ( $r['pauschale_stunden'] ?? 0 ),
			'pauschale_km'            => (int) ( $r['pauschale_km'] ?? 0 ),
			'saison_von'              => (string) ( $r['saison_von'] ?? '' ),
			'saison_bis'              => (string) ( $r['saison_bis'] ?? '' ),
			'ausstattung'             => Ausstattung::bereinigen( json_decode( (string) $r['ausstattung'], true ) ),
			'foto_id'                 => (int) $r['foto_id'],
			'module'                  => array_values( array_map( 'strval', (array) json_decode( (string) $r['module'], true ) ) ),
			'aktiv'                   => (bool) $r['aktiv'],
			'reihenfolge'             => (int) $r['reihenfolge'],
			'geaendert_am'            => (string) ( $r['geaendert_am'] ?? '' ),
			'geaendert_von'           => (int) $r['geaendert_von'],
		);
	}

	/**
	 * Eingaben prüfen und speichern.
	 *
	 * @param array<string, mixed> $d          Daten.
	 * @param string               $schluessel Bestehender Schlüssel oder '' für neu.
	 * @return string|\WP_Error Schlüssel.
	 */
	public static function speichern( array $d, string $schluessel = '' ) {
		global $wpdb;
		$t    = Installation::tabelle( 'bustypen' );
		$name = sanitize_text_field( (string) ( $d['name'] ?? '' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'ldm_name', 'Bitte einen Namen eingeben.' );
		}
		$sitze = max( 0, (int) ( $d['sitze'] ?? 0 ) );
		if ( $sitze < 1 ) {
			return new \WP_Error( 'ldm_sitze', 'Bitte die Sitzplätze für Fahrgäste angeben (mindestens 1).' );
		}
		$achsen = (int) ( $d['achsen'] ?? 2 );
		$von    = self::tag_monat( (string) ( $d['saison_von'] ?? '' ) );
		$bis    = self::tag_monat( (string) ( $d['saison_bis'] ?? '' ) );
		if ( false === $von || false === $bis ) {
			return new \WP_Error( 'ldm_saison', 'Einsatzzeitraum bitte als Tag.Monat eingeben, z. B. 15.04. und 31.10. (oder beide Felder leer = ganzjährig).' );
		}
		if ( ( '' === $von ) !== ( '' === $bis ) ) {
			return new \WP_Error( 'ldm_saison', 'Beim Einsatzzeitraum bitte Beginn und Ende eintragen – oder beide leer lassen (ganzjährig).' );
		}
		$zeile  = array(
			'name'                    => mb_substr( $name, 0, 120 ),
			'kurztext'                => sanitize_textarea_field( (string) ( $d['kurztext'] ?? '' ) ),
			'sitze'                   => $sitze,
			'achsen'                  => in_array( $achsen, array( 2, 3, 4 ), true ) ? $achsen : 2,
			'ausstattung'             => wp_json_encode( Ausstattung::bereinigen( $d['ausstattung'] ?? array() ) ),
			'foto_id'                 => max( 0, (int) ( $d['foto_id'] ?? 0 ) ),
			'module'                  => wp_json_encode( array_values( array_filter( array_map( 'sanitize_key', (array) ( $d['module'] ?? array() ) ) ) ) ),
			'aktiv'                   => empty( $d['aktiv'] ) ? 0 : 1,
			'reihenfolge'             => (int) ( $d['reihenfolge'] ?? 0 ),
			'geaendert_am'            => current_time( 'mysql' ),
			'geaendert_von'           => get_current_user_id(),
			'pauschale_stunden'       => max( 0, min( 48, (int) ( $d['pauschale_stunden'] ?? 0 ) ) ),
			'pauschale_km'            => max( 0, min( 5000, (int) ( $d['pauschale_km'] ?? 0 ) ) ),
			'saison_von'              => $von,
			'saison_bis'              => $bis,
		);
		foreach ( self::PREISFELDER as $f ) {
			$v = $d[ $f ] ?? '';
			if ( 'maut_km_at' === $f && ( null === $v || '' === trim( (string) $v ) ) ) {
				$zeile[ $f ] = null;
				continue;
			}
			$zeile[ $f ] = max( 0.0, round( self::zahl( $v ), 'preis_km' === $f || 'maut_km_at' === $f ? 4 : 2 ) );
		}

		$alt = '' !== $schluessel ? self::hole( $schluessel ) : null;
		if ( '' !== $schluessel && ! $alt ) {
			return new \WP_Error( 'ldm_unbekannt', 'Diesen Bustyp gibt es nicht mehr.' );
		}
		if ( $alt ) {
			$ok = $wpdb->update( $t, $zeile, array( 'schluessel' => $schluessel ) );
		} else {
			$schluessel          = self::neuer_schluessel( (string) ( $d['schluessel'] ?? '' ), $name, $sitze );
			$zeile['schluessel'] = $schluessel;
			$ok                  = $wpdb->insert( $t, $zeile );
		}
		if ( false === $ok ) {
			return new \WP_Error( 'ldm_db', 'Speichern fehlgeschlagen: ' . $wpdb->last_error );
		}
		/**
		 * Ein Bustyp wurde gespeichert.
		 *
		 * @param string     $schluessel Schlüssel.
		 * @param array|null $alt        Vorheriger Stand (null = neu).
		 */
		do_action( 'ldm_bustyp_gespeichert', $schluessel, $alt );
		return $schluessel;
	}

	/**
	 * „15.04.“, „15.4“, „04-15“ → „04-15“; leer → ''; ungültig → false.
	 *
	 * @param string $t Eingabe.
	 * @return string|false
	 */
	public static function tag_monat( string $t ) {
		$t = trim( $t );
		if ( '' === $t ) {
			return '';
		}
		if ( preg_match( '/^(\d{2})-(\d{2})$/', $t, $m ) ) {
			$mo = (int) $m[1];
			$ta = (int) $m[2];
		} elseif ( preg_match( '/^(\d{1,2})\.\s*(\d{1,2})\.?$/', $t, $m ) ) {
			$ta = (int) $m[1];
			$mo = (int) $m[2];
		} else {
			return false;
		}
		if ( ! checkdate( $mo, $ta, 2024 ) ) {
			return false;
		}
		return sprintf( '%02d-%02d', $mo, $ta );
	}

	/**
	 * Ist der Bustyp an diesem Tag im Einsatzzeitraum? (Leer = ganzjährig; über den Jahreswechsel möglich, z. B. 01.11.–31.03.)
	 *
	 * @param array<string, mixed> $b     Bustyp.
	 * @param string               $datum JJJJ-MM-TT.
	 */
	public static function im_einsatz( array $b, string $datum ): bool {
		$von = (string) ( $b['saison_von'] ?? '' );
		$bis = (string) ( $b['saison_bis'] ?? '' );
		if ( '' === $von || '' === $bis ) {
			return true;
		}
		$md = substr( $datum, 5, 5 );
		return $von <= $bis ? ( $md >= $von && $md <= $bis ) : ( $md >= $von || $md <= $bis );
	}

	/**
	 * Werte einmalig übernehmen (ab 0.8.0): setzt nur Felder, die im Core noch leer bzw. 0 sind –
	 * überschreibt nie, was das Team im Core eingetragen hat. Für die Umstellung von Modulen.
	 *
	 * @param string               $schluessel Bustyp.
	 * @param array<string, mixed> $werte      Preisfelder und pauschale_stunden / pauschale_km.
	 * @return bool true, wenn etwas übernommen wurde.
	 */
	public static function werte_uebernehmen( string $schluessel, array $werte ): bool {
		global $wpdb;
		$alt = self::hole( $schluessel );
		if ( ! $alt ) {
			return false;
		}
		$neu = array();
		foreach ( $werte as $k => $v ) {
			if ( in_array( $k, self::PAUSCHALE_INKL, true ) ) {
				if ( 0 === (int) $alt[ $k ] && (int) $v > 0 ) {
					$neu[ $k ] = max( 0, (int) $v );
				}
			} elseif ( in_array( $k, self::PREISFELDER, true ) && 'maut_km_at' !== $k ) {
				if ( 0.0 === (float) $alt[ $k ] && (float) $v > 0 ) {
					$neu[ $k ] = round( (float) $v, 'preis_km' === $k ? 4 : 2 );
				}
			}
		}
		if ( ! $neu ) {
			return false;
		}
		$neu['geaendert_am'] = current_time( 'mysql' );
		$wpdb->update( Installation::tabelle( 'bustypen' ), $neu, array( 'schluessel' => $schluessel ) );
		do_action( 'ldm_bustyp_gespeichert', $schluessel, $alt );
		return true;
	}

	/**
	 * Löschen – nur ohne zugeordnete Fahrzeuge und wenn kein Modul widerspricht.
	 *
	 * @param string $schluessel Schlüssel.
	 * @return true|\WP_Error
	 */
	public static function loeschen( string $schluessel ) {
		global $wpdb;
		if ( ! self::hole( $schluessel ) ) {
			return new \WP_Error( 'ldm_unbekannt', 'Diesen Bustyp gibt es nicht mehr.' );
		}
		$anzahl = count( Fahrzeuge::alle( array( 'bustyp' => $schluessel ) ) );
		if ( $anzahl > 0 ) {
			return new \WP_Error( 'ldm_belegt', sprintf( 'Diesem Bustyp sind noch %d Fahrzeug(e) zugeordnet. Bitte zuerst die Fahrzeuge umhängen – oder den Bustyp einfach deaktivieren.', $anzahl ) );
		}
		/**
		 * Module können das Löschen verhindern (z. B. weil Anfragen darauf verweisen).
		 *
		 * @param true|\WP_Error $erlaubt    true oder Fehler mit Begründung.
		 * @param string         $schluessel Schlüssel.
		 */
		$erlaubt = apply_filters( 'ldm_bustyp_loeschen_erlaubt', true, $schluessel );
		if ( is_wp_error( $erlaubt ) ) {
			return $erlaubt;
		}
		$wpdb->delete( Installation::tabelle( 'bustypen' ), array( 'schluessel' => $schluessel ) );
		do_action( 'ldm_bustyp_geloescht', $schluessel );
		return true;
	}

	/**
	 * Eindeutigen, unveränderlichen Schlüssel erzeugen, z. B. "reisebus-50".
	 *
	 * @param string $wunsch Gewünschter Schlüssel (optional).
	 * @param string $name   Name.
	 * @param int    $sitze  Sitzplätze.
	 */
	public static function neuer_schluessel( string $wunsch, string $name, int $sitze ): string {
		if ( '' === trim( $wunsch ) ) {
			// Sitzzahl anhängen, wenn sie nicht schon im Namen steht („Reisebus“ → reisebus-50).
			$wunsch = preg_match( '/(^|\D)' . $sitze . '(\D|$)/', $name ) ? preg_replace( '/\s*Pl(ä|ae)tze\b/iu', '', $name ) : $name . ' ' . $sitze;
		}
		$basis = sanitize_title( str_replace( 'ß', 'ss', (string) $wunsch ) );
		$basis = substr( '' !== $basis ? $basis : 'bus', 0, 56 );
		$s     = $basis;
		$i     = 2;
		while ( self::hole( $s ) ) {
			$s = $basis . '-' . $i++;
		}
		return $s;
	}

	/**
	 * Zahl aus Eingabe (Komma oder Punkt).
	 *
	 * @param mixed $v Eingabe.
	 */
	public static function zahl( $v ): float {
		$v = trim( str_replace( array( ' ', "\u{00a0}", '€' ), '', (string) $v ) );
		if ( str_contains( $v, ',' ) ) {
			$v = str_replace( array( '.', ',' ), array( '', '.' ), $v );
		}
		return is_numeric( $v ) ? (float) $v : 0.0;
	}
}
