<?php
/**
 * Tabellen, Rechte und Rolle anlegen bzw. nachziehen.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Installation und Updates.
 */
final class Installation {

	/** Rechte des Core. */
	public const RECHTE = array(
		'ldm_zugang'                   => 'Menü „Ledermair“ sehen',
		'ldm_fuhrpark_bearbeiten'      => 'Bustypen und Fahrzeuge pflegen',
		'ldm_saetze_bearbeiten'        => 'Kalkulationssätze pflegen',
		'ldm_einstellungen_bearbeiten' => 'Einstellungen und Import',
		'ldm_rabatte_bearbeiten'       => 'Rabattcodes und Gutscheine pflegen',
	);

	/** Rolle für Mitarbeiter:innen ohne Admin-Zugang. */
	public const ROLLE_TEAM = 'ldm_team';

	/**
	 * Name einer Core-Tabelle mit WordPress-Präfix.
	 *
	 * @param string $name Kurzname, z. B. "bustypen".
	 */
	public static function tabelle( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'ldm_' . $name;
	}

	/**
	 * Bei Aktivierung.
	 */
	public static function aktivieren(): void {
		self::tabellen();
		self::rechte();
		Saetze::anlegen_falls_fehlt();
		Einstellungen::anlegen_falls_fehlt();
		update_option( 'ldm_core_db_version', LDM_CORE_DB, false );
		update_option( 'ldm_core_version', LDM_CORE_VERSION, false );
	}

	/**
	 * Nach einem Update („Plugin ersetzen“) Tabellen und Rechte nachziehen.
	 */
	public static function pruefen(): void {
		if ( (int) get_option( 'ldm_core_db_version', 0 ) !== LDM_CORE_DB || get_option( 'ldm_core_version' ) !== LDM_CORE_VERSION ) {
			self::aktivieren();
		}
	}

	/**
	 * Tabellen anlegen oder anpassen (dbDelta).
	 */
	public static function tabellen(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cs = $wpdb->get_charset_collate();
		$bt = self::tabelle( 'bustypen' );
		$fz = self::tabelle( 'fahrzeuge' );

		dbDelta(
			"CREATE TABLE {$bt} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  schluessel varchar(64) NOT NULL,
  name varchar(120) NOT NULL,
  kurztext text NULL,
  sitze int(11) NOT NULL DEFAULT 0,
  achsen tinyint(4) NOT NULL DEFAULT 2,
  grundpreis decimal(10,2) NOT NULL DEFAULT 0,
  preis_km decimal(10,4) NOT NULL DEFAULT 0,
  preis_stunde decimal(10,2) NOT NULL DEFAULT 0,
  mindestpreis decimal(10,2) NOT NULL DEFAULT 0,
  tagessatz decimal(10,2) NOT NULL DEFAULT 0,
  tagespauschale_standort decimal(10,2) NOT NULL DEFAULT 0,
  pauschale decimal(10,2) NOT NULL DEFAULT 0,
  pauschale_stunden smallint(5) unsigned NOT NULL DEFAULT 0,
  pauschale_km int(10) unsigned NOT NULL DEFAULT 0,
  saison_von char(5) NOT NULL DEFAULT '',
  saison_bis char(5) NOT NULL DEFAULT '',
  fahrer_stunde decimal(10,2) NOT NULL DEFAULT 0,
  fahrer_nacht decimal(10,2) NOT NULL DEFAULT 0,
  maut_km_at decimal(10,4) NULL,
  ausstattung text NULL,
  foto_id bigint(20) unsigned NOT NULL DEFAULT 0,
  module text NULL,
  aktiv tinyint(1) NOT NULL DEFAULT 1,
  reihenfolge int(11) NOT NULL DEFAULT 0,
  geaendert_am datetime NULL,
  geaendert_von bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY schluessel (schluessel)
) {$cs};"
		);

		$ml = self::tabelle( 'mail_log' );
		dbDelta(
			"CREATE TABLE {$ml} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  zeit datetime NOT NULL,
  modul varchar(60) NOT NULL DEFAULT '',
  vorlage varchar(64) NOT NULL DEFAULT '',
  an varchar(500) NOT NULL DEFAULT '',
  betreff varchar(255) NOT NULL DEFAULT '',
  ok tinyint(1) NOT NULL DEFAULT 0,
  fehler varchar(500) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  bezug varchar(100) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY zeit (zeit)
) {$cs};"
		);

		$rc = self::tabelle( 'rabattcodes' );
		dbDelta(
			"CREATE TABLE {$rc} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  code varchar(40) NOT NULL,
  art varchar(20) NOT NULL,
  wert decimal(10,2) NOT NULL DEFAULT 0,
  guthaben decimal(10,2) NULL,
  max_einloesungen int(11) NOT NULL DEFAULT 0,
  eingeloest int(11) NOT NULL DEFAULT 0,
  gueltig_ab date NULL,
  gueltig_bis date NULL,
  module text NOT NULL,
  einschraenkung text NOT NULL,
  notiz varchar(255) NOT NULL DEFAULT '',
  aktiv tinyint(1) NOT NULL DEFAULT 1,
  erstellt datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY code (code)
) {$cs};"
		);

		$rl = self::tabelle( 'rabatt_log' );
		dbDelta(
			"CREATE TABLE {$rl} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  code_id bigint(20) unsigned NOT NULL,
  modul varchar(20) NOT NULL DEFAULT '',
  bezug varchar(100) NOT NULL DEFAULT '',
  betrag decimal(10,2) NOT NULL DEFAULT 0,
  zeit datetime NOT NULL,
  storniert tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY code_id (code_id),
  KEY bezug (modul,bezug)
) {$cs};"
		);

		dbDelta(
			"CREATE TABLE {$fz} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(120) NOT NULL,
  kennzeichen varchar(30) NOT NULL DEFAULT '',
  bustyp varchar(64) NOT NULL DEFAULT '',
  sitzplan text NULL,
  stil varchar(20) NOT NULL DEFAULT 'modern',
  ausstattung text NULL,
  foto_id bigint(20) unsigned NOT NULL DEFAULT 0,
  sitzplan_bild_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kurztext text NULL,
  aktiv tinyint(1) NOT NULL DEFAULT 1,
  reihenfolge int(11) NOT NULL DEFAULT 0,
  geaendert_am datetime NULL,
  geaendert_von bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY bustyp (bustyp)
) {$cs};"
		);

		// ab 0.13.0: zentrales Zahlungsprotokoll aller Module
		$zp = self::tabelle( 'zahlungen' );
		dbDelta(
			"CREATE TABLE {$zp} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  modul varchar(20) NOT NULL DEFAULT '',
  bezug varchar(100) NOT NULL DEFAULT '',
  art varchar(20) NOT NULL DEFAULT '',
  aktion varchar(20) NOT NULL DEFAULT '',
  betrag decimal(10,2) NULL,
  referenz varchar(100) NOT NULL DEFAULT '',
  ok tinyint(1) NOT NULL DEFAULT 1,
  info varchar(300) NOT NULL DEFAULT '',
  zeit datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY bezug (modul,bezug)
) {$cs};"
		);
	}

	/**
	 * Rechte an Administratoren und die Rolle „Ledermair Team“ vergeben.
	 */
	public static function rechte(): void {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( array_keys( self::RECHTE ) as $recht ) {
				$admin->add_cap( $recht );
			}
		}
		$team_rechte = array(
			'read'                    => true,
			'upload_files'            => true,
			'ldm_zugang'              => true,
			'ldm_fuhrpark_bearbeiten' => true,
			'ldm_rabatte_bearbeiten'  => true,
		);
		$team = get_role( self::ROLLE_TEAM );
		if ( ! $team ) {
			add_role( self::ROLLE_TEAM, 'Ledermair Team', $team_rechte );
		} else {
			foreach ( $team_rechte as $recht => $an ) {
				$team->add_cap( $recht, $an );
			}
		}
	}
}
