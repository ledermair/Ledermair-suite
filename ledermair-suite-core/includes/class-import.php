<?php
/**
 * Import-Assistent: vorhandene Busse aus den Modulen übernehmen.
 *
 * Grundsatz: Es wird NUR GELESEN. Die Daten der Module bleiben unverändert.
 * Fotos werden als Kopie in die Mediathek übernommen.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Quellen lesen, übernehmen, Zuordnung merken.
 */
final class Import {

	public const OPTION_ZUORDNUNG = 'ldm_import_zuordnung';
	public const OPTION_PROTOKOLL = 'ldm_import_protokoll';

	/** Quellen mit Bezeichnung. */
	public const QUELLEN = array(
		'reisebuchung'   => 'Reisebuchung',
		'sofortangebot'  => 'Sofortangebot',
		'tirol_erfahren' => 'Tirol erFAHREN',
		'wienwochen'     => 'Wienwochen-Baukasten',
	);

	/* ------------------------------------------------------------ Zuordnung */

	/**
	 * Zuordnung einer Quelle: alte ID => Fahrzeug-ID bzw. Bustyp-Schlüssel.
	 *
	 * @param string $quelle Quelle.
	 * @return array<string, int|string>
	 */
	public static function zuordnung( string $quelle ): array {
		$alle = get_option( self::OPTION_ZUORDNUNG, array() );
		return is_array( $alle ) && isset( $alle[ $quelle ] ) && is_array( $alle[ $quelle ] ) ? $alle[ $quelle ] : array();
	}

	/**
	 * Zuordnung merken.
	 *
	 * @param string     $quelle Quelle.
	 * @param string     $alt    Alte ID.
	 * @param int|string $neu    Fahrzeug-ID oder Bustyp-Schlüssel.
	 */
	private static function merken( string $quelle, string $alt, $neu ): void {
		$alle = get_option( self::OPTION_ZUORDNUNG, array() );
		$alle = is_array( $alle ) ? $alle : array();
		$alle[ $quelle ][ $alt ] = $neu;
		update_option( self::OPTION_ZUORDNUNG, $alle, false );
	}

	/**
	 * Protokolleintrag.
	 *
	 * @param string $text Text.
	 */
	public static function protokoll( string $text ): void {
		$p   = get_option( self::OPTION_PROTOKOLL, array() );
		$p   = is_array( $p ) ? $p : array();
		$u   = wp_get_current_user();
		$p[] = array(
			'zeit'     => current_time( 'mysql' ),
			'benutzer' => $u && $u->exists() ? $u->display_name : '',
			'text'     => $text,
		);
		update_option( self::OPTION_PROTOKOLL, array_slice( $p, -200 ), false );
	}

	/* ------------------------------------------------------------ Quellen lesen */

	/**
	 * Gibt es eine Tabelle?
	 *
	 * @param string $name Vollständiger Tabellenname.
	 */
	private static function tabelle_da( string $name ): bool {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) === $name;
	}

	/**
	 * Alle gefundenen Einträge.
	 *
	 * @return array{bustypen: array<int, array<string, mixed>>, fahrzeuge: array<int, array<string, mixed>>, hinweise: array<string, string>}
	 */
	public static function finden(): array {
		$out = array(
			'bustypen'  => array(),
			'fahrzeuge' => array(),
			'hinweise'  => array(),
		);
		foreach ( array( 'sofortangebot', 'tirol_erfahren', 'wienwochen' ) as $q ) {
			$r = call_user_func( array( self::class, 'lies_' . $q ) );
			if ( is_string( $r ) ) {
				$out['hinweise'][ $q ] = $r;
			} else {
				$out['bustypen'] = array_merge( $out['bustypen'], $r );
			}
		}
		$r = self::lies_reisebuchung();
		if ( is_string( $r ) ) {
			$out['hinweise']['reisebuchung'] = $r;
		} else {
			$out['fahrzeuge'] = $r;
		}
		return $out;
	}

	/**
	 * Reisebuchung: Tabelle wp_lmr_buses → Fahrzeuge.
	 *
	 * @return array<int, array<string, mixed>>|string Einträge oder Hinweis.
	 */
	public static function lies_reisebuchung() {
		global $wpdb;
		$t = $wpdb->prefix . 'lmr_buses';
		if ( ! self::tabelle_da( $t ) ) {
			return 'Keine Daten gefunden (Tabelle ' . $t . ' fehlt – Reisebuchung auf dieser Website nicht installiert).';
		}
		$rows  = (array) $wpdb->get_results( "SELECT * FROM {$t} ORDER BY sort ASC, id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$zuord = self::zuordnung( 'reisebuchung' );
		$dir   = wp_upload_dir( null, false )['basedir'] . '/ledermair-reisebuchung/';
		$out   = array();
		foreach ( $rows as $r ) {
			$plan = Sitzplan::bereinigen( (string) ( $r['layout'] ?? '' ) );
			if ( ! $plan ) {
				$plan = Sitzplan::aus_altformat( (string) ( $r['rows_def'] ?? '' ), (int) ( $r['door_mid'] ?? 0 ), (string) ( $r['blocked'] ?? '' ) );
			}
			$bild  = (string) ( $r['image'] ?? '' );
			$datei = '' !== $bild && ! str_contains( $bild, '..' ) && is_file( $dir . $bild ) ? $dir . $bild : '';
			$stil  = (string) ( $r['style'] ?? 'modern' );
			$out[] = array(
				'quelle'     => 'reisebuchung',
				'alt_id'     => (string) $r['id'],
				'name'       => (string) $r['name'],
				'zugeordnet' => $zuord[ (string) $r['id'] ] ?? null,
				'foto_datei' => $datei,
				'daten'      => array(
					'name'        => (string) $r['name'],
					'sitzplan'    => $plan,
					'stil'        => isset( Fahrzeuge::STILE[ $stil ] ) ? $stil : 'modern',
					'ausstattung' => Ausstattung::bereinigen( json_decode( (string) ( $r['equipment'] ?? '' ), true ) ),
					'reihenfolge' => (int) ( $r['sort'] ?? 0 ),
					'aktiv'       => 1,
				),
			);
		}
		return $out ?: 'Die Reisebuchung hat noch keine Busse angelegt.';
	}

	/**
	 * Sofortangebot: Option lmq_pricing → fleet.
	 *
	 * @return array<int, array<string, mixed>>|string
	 */
	public static function lies_sofortangebot() {
		$roh = get_option( 'lmq_pricing', null );
		if ( ! is_array( $roh ) ) {
			return 'Keine Daten gefunden (Sofortangebot auf dieser Website nicht installiert).';
		}
		if ( empty( $roh['fleet'] ) || ! is_array( $roh['fleet'] ) ) {
			return 'Das Sofortangebot verwendet noch seine Platzhalter-Busse (nie gespeichert) – es gibt nichts zu übernehmen.';
		}
		$zuord = self::zuordnung( 'sofortangebot' );
		$nacht = isset( $roh['driver']['overnight'] ) ? (float) $roh['driver']['overnight'] : 0.0;
		$out   = array();
		foreach ( $roh['fleet'] as $i => $b ) {
			$b  = (array) $b;
			$id = (string) ( $b['id'] ?? ( 'bus-' . $i ) );
			$out[] = array(
				'quelle'     => 'sofortangebot',
				'alt_id'     => $id,
				'name'       => (string) ( $b['name'] ?? $id ),
				'zugeordnet' => $zuord[ $id ] ?? null,
				'foto_datei' => '',
				'daten'      => array(
					'schluessel'   => $id,
					'name'         => (string) ( $b['name'] ?? $id ),
					'sitze'        => (int) ( $b['seats'] ?? 0 ),
					'achsen'       => (int) ( $b['axles'] ?? 2 ),
					'preis_km'     => (float) ( $b['price_km'] ?? 0 ),
					'preis_stunde' => (float) ( $b['price_hour'] ?? 0 ),
					'mindestpreis' => (float) ( $b['min_price'] ?? 0 ),
					'tagessatz'    => (float) ( $b['day_rate'] ?? 0 ),
					'fahrer_nacht' => $nacht,
					'ausstattung'  => Ausstattung::aus_sofortangebot( (array) ( $b['equipment'] ?? array() ) ),
					'foto_id'      => (int) ( $b['image_id'] ?? 0 ),
					'aktiv'        => ! isset( $b['active'] ) || ! empty( $b['active'] ) ? 1 : 0,
					'reihenfolge'  => (int) $i,
				),
			);
		}
		return $out;
	}

	/**
	 * Tirol erFAHREN: Tabelle wp_lte_settings, Eintrag „tarif“ → busse.
	 *
	 * @return array<int, array<string, mixed>>|string
	 */
	public static function lies_tirol_erfahren() {
		$tarif = self::te_tarif();
		if ( is_string( $tarif ) ) {
			return $tarif;
		}
		if ( empty( $tarif['busse'] ) || ! is_array( $tarif['busse'] ) ) {
			return 'Tirol erFAHREN hat keine eigenen Busse gespeichert.';
		}
		$zuord = self::zuordnung( 'tirol_erfahren' );
		$dir   = wp_upload_dir( null, false )['basedir'] . '/tirol-erfahren/';
		$out   = array();
		foreach ( $tarif['busse'] as $i => $b ) {
			$b     = (array) $b;
			$id    = (string) ( $b['id'] ?? ( 'b' . ( $i + 1 ) ) );
			$foto  = (string) ( $b['foto'] ?? '' );
			$out[] = array(
				'quelle'     => 'tirol_erfahren',
				'alt_id'     => $id,
				'name'       => (string) ( $b['name'] ?? $id ),
				'zugeordnet' => $zuord[ $id ] ?? null,
				'foto_datei' => '' !== $foto && ! str_contains( $foto, '..' ) && is_file( $dir . $foto ) ? $dir . $foto : '',
				'daten'      => array(
					'name'         => (string) ( $b['name'] ?? $id ),
					'sitze'        => (int) ( $b['seats'] ?? 0 ),
					'grundpreis'   => (float) ( $b['grund'] ?? 0 ),
					'preis_km'     => (float) ( $b['km'] ?? 0 ),
					'preis_stunde' => (float) ( $b['std'] ?? 0 ),
					'mindestpreis' => (float) ( $b['min'] ?? 0 ),
					'maut_km_at'   => isset( $b['maut'] ) && '' !== $b['maut'] ? (float) $b['maut'] : '',
					'aktiv'        => 1,
					'reihenfolge'  => (int) $i,
				),
			);
		}
		return $out;
	}

	/**
	 * Tarif-Daten von Tirol erFAHREN.
	 *
	 * @return array<string, mixed>|string
	 */
	private static function te_tarif() {
		global $wpdb;
		$t = $wpdb->prefix . 'lte_settings';
		if ( ! self::tabelle_da( $t ) ) {
			return 'Keine Daten gefunden (Tirol erFAHREN auf dieser Website nicht installiert).';
		}
		$json  = $wpdb->get_var( $wpdb->prepare( "SELECT v FROM {$t} WHERE k = %s", 'tarif' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$tarif = json_decode( (string) $json, true );
		return is_array( $tarif ) ? $tarif : 'Tirol erFAHREN verwendet noch die Platzhalter-Tarife (nie gespeichert).';
	}

	/**
	 * Wienwochen: Beitragstyp lwb_bus.
	 *
	 * @return array<int, array<string, mixed>>|string
	 */
	public static function lies_wienwochen() {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ('trash','auto-draft') ORDER BY menu_order ASC, post_title ASC", 'lwb_bus' ) );
		if ( ! $ids ) {
			return 'Keine Daten gefunden (Wienwochen-Baukasten nicht installiert oder keine Busse angelegt).';
		}
		$zuord = self::zuordnung( 'wienwochen' );
		$out   = array();
		foreach ( $ids as $pid ) {
			$p     = get_post( (int) $pid );
			$m     = static fn( string $k ) => get_post_meta( (int) $pid, '_lwb_bus_' . $k, true );
			$name  = html_entity_decode( (string) $p->post_title, ENT_QUOTES, 'UTF-8' );
			$out[] = array(
				'quelle'     => 'wienwochen',
				'alt_id'     => (string) $pid,
				'name'       => $name,
				'zugeordnet' => $zuord[ (string) $pid ] ?? null,
				'foto_datei' => '',
				'hinweis'    => (float) $m( 'maut_a12' ) > 0 ? 'A12-Zuschlag ' . self::zahl( (float) $m( 'maut_a12' ), 4 ) . ' €/km → jetzt einheitlich als Prozent unter Kalkulation › Maut.' : '',
				'daten'      => array(
					'name'                    => $name,
					'kurztext'                => wp_strip_all_tags( (string) $p->post_excerpt ),
					'sitze'                   => (int) $m( 'plaetze' ),
					'grundpreis'              => (float) $m( 'grundpreis' ),
					'preis_km'                => (float) $m( 'km_preis' ),
					'maut_km_at'              => '' !== (string) $m( 'maut' ) && (float) $m( 'maut' ) > 0 ? (float) $m( 'maut' ) : '',
					'tagespauschale_standort' => (float) $m( 'tagessatz' ),
					'fahrer_stunde'           => (float) $m( 'fahrer_stunde' ),
					'fahrer_nacht'            => (float) $m( 'fahrer_nacht' ),
					'foto_id'                 => (int) get_post_thumbnail_id( (int) $pid ),
					'aktiv'                   => 'publish' === $p->post_status ? 1 : 0,
					'reihenfolge'             => (int) $p->menu_order,
				),
			);
		}
		return $out;
	}

	/* ------------------------------------------------------------ Übernehmen */

	/**
	 * Bustyp aus einer Quelle neu anlegen.
	 *
	 * @param array<string, mixed> $eintrag Eintrag aus finden().
	 * @return string|\WP_Error Schlüssel.
	 */
	public static function bustyp_anlegen( array $eintrag ) {
		$d = $eintrag['daten'];
		if ( empty( $d['foto_id'] ) && '' !== $eintrag['foto_datei'] ) {
			$d['foto_id'] = self::foto_kopieren( (string) $eintrag['foto_datei'], (string) $d['name'] );
		}
		$schluessel = Bustypen::speichern( $d );
		if ( is_wp_error( $schluessel ) ) {
			return $schluessel;
		}
		self::merken( $eintrag['quelle'], $eintrag['alt_id'], $schluessel );
		self::protokoll( sprintf( '%s „%s“ → neuer Bustyp „%s“', self::QUELLEN[ $eintrag['quelle'] ], $eintrag['name'], $schluessel ) );
		return $schluessel;
	}

	/**
	 * Fahrzeug aus der Reisebuchung neu anlegen.
	 *
	 * @param array<string, mixed> $eintrag Eintrag aus finden().
	 * @param string               $bustyp  Bustyp-Schlüssel oder ''.
	 * @return int|\WP_Error Fahrzeug-ID.
	 */
	public static function fahrzeug_anlegen( array $eintrag, string $bustyp ) {
		$d           = $eintrag['daten'];
		$d['bustyp'] = $bustyp;
		if ( '' !== $eintrag['foto_datei'] ) {
			$d['foto_id'] = self::foto_kopieren( (string) $eintrag['foto_datei'], (string) $d['name'] );
		}
		$id = Fahrzeuge::speichern( $d );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		self::merken( 'reisebuchung', $eintrag['alt_id'], $id );
		self::protokoll( sprintf( 'Reisebuchung „%s“ (Bus %s) → neues Fahrzeug Nr. %d', $eintrag['name'], $eintrag['alt_id'], $id ) );
		return $id;
	}

	/**
	 * Eintrag einem bestehenden Bustyp/Fahrzeug zuordnen (ohne Daten zu ändern).
	 *
	 * @param array<string, mixed> $eintrag Eintrag.
	 * @param int|string           $ziel    Fahrzeug-ID bzw. Bustyp-Schlüssel.
	 * @return true|\WP_Error
	 */
	public static function zuordnen( array $eintrag, $ziel ) {
		if ( 'reisebuchung' === $eintrag['quelle'] ) {
			if ( ! Fahrzeuge::hole( (int) $ziel ) ) {
				return new \WP_Error( 'ldm_ziel', 'Fahrzeug nicht gefunden.' );
			}
			$ziel = (int) $ziel;
			$text = 'Fahrzeug Nr. ' . $ziel;
		} else {
			if ( ! Bustypen::hole( (string) $ziel ) ) {
				return new \WP_Error( 'ldm_ziel', 'Bustyp nicht gefunden.' );
			}
			$ziel = (string) $ziel;
			$text = 'Bustyp „' . $ziel . '“';
		}
		self::merken( $eintrag['quelle'], $eintrag['alt_id'], $ziel );
		self::protokoll( sprintf( '%s „%s“ → bestehendem %s zugeordnet', self::QUELLEN[ $eintrag['quelle'] ], $eintrag['name'], $text ) );
		return true;
	}

	/**
	 * Datei als Kopie in die Mediathek übernehmen.
	 *
	 * @param string $pfad  Datei.
	 * @param string $titel Titel.
	 * @return int Anhang-ID oder 0.
	 */
	private static function foto_kopieren( string $pfad, string $titel ): int {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = wp_tempnam( basename( $pfad ) );
		if ( ! $tmp || ! copy( $pfad, $tmp ) ) {
			return 0;
		}
		$id = media_handle_sideload(
			array(
				'name'     => sanitize_file_name( sanitize_title( $titel ) . '.' . pathinfo( $pfad, PATHINFO_EXTENSION ) ),
				'tmp_name' => $tmp,
			),
			0,
			$titel
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		return (int) $id;
	}

	/* ------------------------------------------------------------ Sätze */

	/**
	 * Kalkulationssätze aus dem Sofortangebot (nur Werte, die dort gespeichert sind).
	 *
	 * @return array<string, mixed>|null Teil-Sätze oder null.
	 */
	public static function saetze_aus_sofortangebot(): ?array {
		$r = get_option( 'lmq_pricing', null );
		if ( ! is_array( $r ) ) {
			return null;
		}
		$s = array();
		if ( isset( $r['vat_percent'] ) ) {
			$s['ust']['AT'] = (float) $r['vat_percent'];
		}
		$t   = (array) ( $r['time'] ?? array() );
		$map = array(
			'prep_minutes'          => array( 'ruestzeit', 1 ),
			'hour_rounding_minutes' => array( 'abrechnungstakt', 1 ),
			'min_billable_hours_multiday' => array( 'mindestzeit_mehrtaegig', 60 ),
			'local_km_per_day'      => array( 'vorort_km_tag', 1 ),
			'local_hours_per_day'   => array( 'vorort_zeit_tag', 60 ),
		);
		foreach ( $map as $k => [ $ziel, $f ] ) {
			if ( isset( $t[ $k ] ) ) {
				$s['zeit'][ $ziel ] = (int) round( (float) $t[ $k ] * $f );
			}
		}
		$dr  = (array) ( $r['driver'] ?? array() );
		$map = array(
			'max_drive_single'     => 'max_lenkzeit_1',
			'max_shift_single'     => 'max_einsatz_1',
			'max_drive_double'     => 'max_lenkzeit_2',
			'max_shift_double'     => 'max_einsatz_2',
			'break_after'          => 'pause_nach',
			'break_minutes'        => 'pause_dauer',
			'second_driver_hourly' => 'zweiter_fahrer_stunde',
		);
		foreach ( $map as $k => $ziel ) {
			if ( isset( $dr[ $k ] ) ) {
				$s['lenkzeit'][ $ziel ] = $dr[ $k ];
			}
		}
		$su = (array) ( $r['surcharges'] ?? array() );
		if ( isset( $su['weekday'] ) && is_array( $su['weekday'] ) ) {
			foreach ( $su['weekday'] as $tag => $p ) {
				$s['zuschlaege']['wochentag'][ (int) $tag ] = (float) $p;
			}
		}
		if ( isset( $su['holiday'] ) ) {
			$s['zuschlaege']['feiertag'] = (float) $su['holiday'];
		}
		if ( isset( $su['extra_holidays'] ) ) {
			$s['zuschlaege']['zusatz_feiertage'] = (array) $su['extra_holidays'];
		}
		if ( isset( $su['seasons'] ) && is_array( $su['seasons'] ) ) {
			$s['saisonen'] = array_map(
				static fn( $x ) => array(
					'name'    => $x['name'] ?? '',
					'von'     => $x['from'] ?? '',
					'bis'     => $x['to'] ?? '',
					'prozent' => $x['percent'] ?? 0,
				),
				$su['seasons']
			);
		}
		if ( isset( $r['toll']['rates'] ) && is_array( $r['toll']['rates'] ) ) {
			foreach ( $r['toll']['rates'] as $land => $achsen ) {
				if ( ! in_array( $land, Saetze::LAENDER, true ) || ! is_array( $achsen ) ) {
					continue;
				}
				foreach ( $achsen as $a => $betrag ) {
					$s['maut']['tarife'][ $land ][ (int) $a ] = (float) $betrag;
				}
				if ( isset( $achsen[3] ) && ! isset( $achsen[4] ) ) {
					$s['maut']['tarife'][ $land ][4] = (float) $achsen[3];
				}
			}
		}
		if ( ! empty( $r['toll']['special_sections'] ) && is_array( $r['toll']['special_sections'] ) ) {
			foreach ( $r['toll']['special_sections'] as $sec ) {
				$s['maut']['sonderstrecken'][] = array(
					'name'     => (string) ( $sec['name'] ?? '' ),
					'betrag_2' => (float) ( $sec[2] ?? $sec['2'] ?? 0 ),
					'betrag_3' => (float) ( $sec[3] ?? $sec['3'] ?? 0 ),
					'orte'     => array(),
					'lat'      => isset( $sec['lat'] ) && (float) $sec['lat'] ? (float) $sec['lat'] : null,
					'lng'      => isset( $sec['lng'] ) && (float) $sec['lng'] ? (float) $sec['lng'] : null,
					'radius'   => (int) ( $sec['radius'] ?? 300 ),
				);
			}
		}
		return $s ?: null;
	}

	/**
	 * Betriebshof, Sondermaut und Schätzwerte aus Tirol erFAHREN.
	 *
	 * @return array<string, mixed>|null Teil-Sätze oder null.
	 */
	public static function saetze_aus_tirol_erfahren(): ?array {
		$t = self::te_tarif();
		if ( ! is_array( $t ) ) {
			return null;
		}
		$s = array();
		if ( ! empty( $t['depotGeo']['lat'] ) && ! empty( $t['depotGeo']['lng'] ) ) {
			$s['betriebshof'] = array(
				'adresse' => (string) ( $t['depotGeo']['label'] ?? $t['depot'] ?? '' ),
				'lat'     => (float) $t['depotGeo']['lat'],
				'lng'     => (float) $t['depotGeo']['lng'],
			);
		}
		if ( isset( $t['sondermaut'] ) && is_array( $t['sondermaut'] ) ) {
			$s['maut']['sonderstrecken'] = array_map(
				static fn( $x ) => array(
					'name'     => $x['name'] ?? '',
					'betrag_2' => $x['betrag'] ?? 0,
					'betrag_3' => $x['betrag'] ?? 0,
					'orte'     => $x['orte'] ?? array(),
				),
				$t['sondermaut']
			);
		}
		foreach ( array(
			'roadFactor' => 'umwegfaktor',
			'speed'      => 'geschwindigkeit',
			'autobahn'   => 'autobahnanteil',
		) as $k => $ziel ) {
			if ( isset( $t[ $k ] ) ) {
				$s['schaetzung'][ $ziel ] = $t[ $k ];
			}
		}
		return $s ?: null;
	}

	/**
	 * Teil-Sätze über die aktuellen Sätze legen und speichern.
	 *
	 * @param array<string, mixed> $teil   Teil-Sätze.
	 * @param string               $quelle Für das Protokoll.
	 */
	public static function saetze_uebernehmen( array $teil, string $quelle ): void {
		$aktuell = Saetze::lesen();
		foreach ( $teil as $gruppe => $werte ) {
			if ( in_array( $gruppe, array( 'saisonen' ), true ) || ! is_array( $werte ) || ! isset( $aktuell[ $gruppe ] ) || ! is_array( $aktuell[ $gruppe ] ) ) {
				$aktuell[ $gruppe ] = $werte;
				continue;
			}
			$vorher             = $aktuell[ $gruppe ];
			$aktuell[ $gruppe ] = array_replace_recursive( $aktuell[ $gruppe ], $werte );
			if ( 'maut' === $gruppe && isset( $werte['sonderstrecken'] ) ) {
				$aktuell['maut']['sonderstrecken'] = self::strecken_zusammenfuehren( (array) ( $vorher['sonderstrecken'] ?? array() ), (array) $werte['sonderstrecken'] );
			}
			if ( 'zuschlaege' === $gruppe && isset( $werte['zusatz_feiertage'] ) ) {
				$aktuell['zuschlaege']['zusatz_feiertage'] = $werte['zusatz_feiertage'];
			}
		}
		$aktuell['geprueft'] = false;
		Saetze::speichern( $aktuell );
		self::protokoll( 'Kalkulationssätze aus ' . $quelle . ' übernommen (vorheriger Stand gesichert).' );
	}

	/**
	 * Sondermaut-Strecken nach Namen zusammenführen: Orte vereinen, Prüfpunkt und Beträge übernehmen, wenn vorhanden.
	 *
	 * @param array $alt Bisherige Strecken.
	 * @param array $neu Neue Strecken.
	 * @return array<int, array<string, mixed>>
	 */
	private static function strecken_zusammenfuehren( array $alt, array $neu ): array {
		$out = array();
		foreach ( array_merge( $alt, $neu ) as $st ) {
			$k = mb_strtolower( trim( (string) ( $st['name'] ?? '' ) ) );
			if ( '' === $k ) {
				continue;
			}
			if ( ! isset( $out[ $k ] ) ) {
				$out[ $k ] = $st;
				continue;
			}
			$x         = &$out[ $k ];
			$x['orte'] = array_values( array_unique( array_merge( (array) ( $x['orte'] ?? array() ), (array) ( $st['orte'] ?? array() ) ) ) );
			foreach ( array( 'betrag_2', 'betrag_3' ) as $b ) {
				if ( (float) ( $st[ $b ] ?? 0 ) > 0 ) {
					$x[ $b ] = $st[ $b ];
				}
			}
			if ( ! empty( $st['lat'] ) && ! empty( $st['lng'] ) ) {
				$x['lat']    = $st['lat'];
				$x['lng']    = $st['lng'];
				$x['radius'] = $st['radius'] ?? 300;
			}
			unset( $x );
		}
		return array_values( $out );
	}

	/**
	 * Routen-Einstellungen aus den Modulen: erster gefundener OpenRouteService-Schlüssel, Fahrzeitfaktor des Sofortangebots.
	 *
	 * @return array{ors_key: string, quelle: string, fahrzeitfaktor: float|null}
	 */
	public static function route_aus_modulen(): array {
		global $wpdb;
		$key    = '';
		$quelle = '';
		$sa     = get_option( 'lmq_routing', array() );
		if ( is_array( $sa ) && ! empty( $sa['api_key'] ) ) {
			$key    = (string) $sa['api_key'];
			$quelle = 'Sofortangebot';
		}
		$ww = get_option( 'lwb_settings', array() );
		if ( '' === $key && is_array( $ww ) && ! empty( $ww['ors_key'] ) ) {
			$key    = (string) $ww['ors_key'];
			$quelle = 'Wienwochen-Baukasten';
		}
		$t = $wpdb->prefix . 'lte_settings';
		if ( '' === $key && self::tabelle_da( $t ) ) {
			$v = (string) $wpdb->get_var( $wpdb->prepare( "SELECT v FROM {$t} WHERE k = %s", 'ors_key' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( '' !== trim( $v ) ) {
				$key    = trim( $v );
				$quelle = 'Tirol erFAHREN';
			}
		}
		return array(
			'ors_key'        => $key,
			'quelle'         => $quelle,
			'fahrzeitfaktor' => is_array( $sa ) && isset( $sa['duration_factor'] ) ? (float) $sa['duration_factor'] : null,
		);
	}

	/**
	 * Zahl deutsch formatieren.
	 *
	 * @param float $z       Zahl.
	 * @param int   $stellen Nachkommastellen.
	 */
	public static function zahl( float $z, int $stellen = 2 ): string {
		return number_format( $z, $stellen, ',', '.' );
	}
}
