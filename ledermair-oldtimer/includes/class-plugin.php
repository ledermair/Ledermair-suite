<?php
/**
 * Start, Anbindung an den Ledermair Suite Core, Installation.
 *
 * Zugriff auf den Core nur über die ldm_-Funktionen und Hooks (ARCHITEKTUR.md, Kapitel 7).
 */

namespace Ledermair\Oldtimer;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** Kürzel des Moduls in der Suite. */
	public const MODUL = 'ot';
	/** Benötigter API-Stand des Core (Route 2, zentrale E-Mail 5, Menü 6, Pauschale 8, Einsatzzeitraum 9). */
	public const API = 9;
	/** Recht für Anfragen und Kalender. */
	public const RECHT = 'ldm_ot_anfragen_bearbeiten';
	/** Datenbank-Version der eigenen Tabelle. */
	public const DB = 2; // 2 = Stornogebühr (ab 1.4.0)

	public static function init(): void {
		add_action( 'ldm_module_registrieren', array( self::class, 'registrieren' ) );
		add_action( 'plugins_loaded', array( self::class, 'datenbank_pruefen' ), 30 );
		add_action( 'admin_notices', array( self::class, 'hinweis_core' ) );
		Rest::init();
		Frontend::init();
		Mails::init();
		if ( is_admin() ) {
			Admin::init();
		}
	}

	/** Ist ein passender Core aktiv? */
	public static function core_ok(): bool {
		return function_exists( 'ldm_core_api' ) && ldm_core_api() >= self::API;
	}

	public static function registrieren(): void {
		if ( ! self::core_ok() ) {
			return;
		}
		ldm_modul_registrieren(
			array(
				'kuerzel'    => self::MODUL,
				'name'       => 'Oldtimer',
				'version'    => LDM_OT_VERSION,
				'api'        => self::API,
				'menue'      => Admin::SLUG,
				'shortcodes' => array(
					array(
						'tag'          => 'ledermair_oldtimer',
						'beschreibung' => 'Oldtimer-Buchung: Fahrzeug wählen, freien Termin im Kalender suchen, Richtpreis (Pauschale + Mehrkilometer/-stunden) berechnen und anfragen. Angefragte und gebuchte Zeiten erscheinen als „reserviert“.',
						'attribute'    => array( 'fahrzeug' => 'optional: Schlüssel des Bustyps (z. B. oldtimer-steyr-28) – dann nur dieses Fahrzeug' ),
						'beispiel'     => '[ledermair_oldtimer]',
					),
				),
			)
		);
	}

	public static function hinweis_core(): void {
		if ( self::core_ok() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p><b>Ledermair Oldtimer:</b> Dieses Plugin braucht <b>„Ledermair Suite Core“</b> ab API-Stand ' . (int) self::API . ' (Core 0.9.0). Bitte installieren bzw. aktualisieren und aktivieren.</p></div>';
	}

	public static function aktivieren(): void {
		self::tabellen();
		foreach ( array( 'administrator', 'ldm_team' ) as $rolle ) {
			$r = get_role( $rolle );
			if ( $r ) {
				$r->add_cap( self::RECHT );
			}
		}
		if ( false === get_option( Einstellungen::OPTION ) ) {
			add_option( Einstellungen::OPTION, Einstellungen::standard(), '', false );
		}
	}

	public static function datenbank_pruefen(): void {
		if ( (int) get_option( 'ldm_ot_db_version', 0 ) < self::DB ) {
			self::aktivieren();
		}
		if ( self::core_ok() ) {
			Einstellungen::pauschalen_uebernehmen();
		}
	}

	public static function tabellen(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = Anfragen::tabelle();
		$c = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $t (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			nr varchar(20) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'neu',
			bustyp varchar(64) NOT NULL DEFAULT '',
			datum date NOT NULL,
			beginn time NOT NULL,
			ende time NOT NULL,
			block_von datetime NOT NULL,
			block_bis datetime NOT NULL,
			anlass varchar(80) NOT NULL DEFAULT '',
			personen smallint(5) unsigned NOT NULL DEFAULT 0,
			orte longtext NULL,
			km decimal(8,1) NOT NULL DEFAULT 0,
			minuten int(11) NOT NULL DEFAULT 0,
			preis_brutto decimal(10,2) NOT NULL DEFAULT 0,
			rechnung longtext NULL,
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			telefon varchar(60) NOT NULL DEFAULT '',
			firma varchar(190) NOT NULL DEFAULT '',
			nachricht text NULL,
			notiz text NULL,
			storno_gebuehr decimal(10,2) NOT NULL DEFAULT 0,
			storno_text varchar(300) NOT NULL DEFAULT '',
			erstellt datetime NOT NULL,
			geaendert datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY belegung (bustyp, block_von, block_bis),
			KEY status (status),
			KEY datum (datum)
			) $c;"
		);
		update_option( 'ldm_ot_db_version', self::DB, true );
	}
}
