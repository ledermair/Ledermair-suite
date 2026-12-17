<?php
/**
 * Plugin Name:       Ledermair Suite Core
 * Plugin URI:        https://www.ledermair-reisen.at/
 * Description:       Gemeinsame Grundlage der Ledermair Business Suite: Fuhrpark (Bustypen und Fahrzeuge mit Sitzplan), Kalkulationssätze, Routenberechnung und Standard-Kalkulation, Einstellungen – einmal gepflegt, von allen Modulen genutzt.
 * Version:           0.15.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Ledermair Reisen
 * Author URI:        https://www.ledermair-reisen.at
 * License:           Proprietär – nur für Ledermair Reisen
 * Text Domain:       ledermair-suite-core
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

define( 'LDM_CORE_VERSION', '0.15.0' );
/** API-Stand der öffentlichen ldm_-Funktionen. Steigt bei jeder neuen Funktion, sinkt nie. */
define( 'LDM_CORE_API', 14 );
/** Datenbank-Stand der Core-Tabellen. */
define( 'LDM_CORE_DB', 7 );
define( 'LDM_CORE_FILE', __FILE__ );
define( 'LDM_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'LDM_CORE_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p><b>Ledermair Suite Core:</b> Das Plugin braucht PHP 8.1 oder neuer (aktuell ' . esc_html( PHP_VERSION ) . '). Bitte die PHP-Version beim Hoster umstellen.</p></div>';
		}
	);
	return;
}

require_once LDM_CORE_DIR . 'includes/class-installation.php';
require_once LDM_CORE_DIR . 'includes/class-ausstattung.php';
require_once LDM_CORE_DIR . 'includes/class-sitzplan.php';
require_once LDM_CORE_DIR . 'includes/class-bustypen.php';
require_once LDM_CORE_DIR . 'includes/class-fahrzeuge.php';
require_once LDM_CORE_DIR . 'includes/class-saetze.php';
require_once LDM_CORE_DIR . 'includes/class-einstellungen.php';
require_once LDM_CORE_DIR . 'includes/class-module.php';
require_once LDM_CORE_DIR . 'includes/class-mail.php';
require_once LDM_CORE_DIR . 'includes/class-rabatte.php';
require_once LDM_CORE_DIR . 'includes/class-import.php';
require_once LDM_CORE_DIR . 'includes/class-bildformate.php';
require_once LDM_CORE_DIR . 'includes/class-zahlungen.php';
require_once LDM_CORE_DIR . 'includes/class-rechtstexte.php';
require_once LDM_CORE_DIR . 'includes/class-storno.php';
require_once LDM_CORE_DIR . 'includes/route/class-geo.php';
require_once LDM_CORE_DIR . 'includes/route/class-route.php';
require_once LDM_CORE_DIR . 'includes/kalkulation/class-kalender.php';
require_once LDM_CORE_DIR . 'includes/kalkulation/class-planung.php';
require_once LDM_CORE_DIR . 'includes/kalkulation/class-kosten.php';
require_once LDM_CORE_DIR . 'includes/funktionen.php';

add_action( 'ldm_saetze_gespeichert', array( \Ledermair\Suite\Core\Kalkulation\Kalender::class, 'zuruecksetzen' ) );

add_action( 'init', array( \Ledermair\Suite\Core\Mail::class, 'init' ) );

register_activation_hook( __FILE__, array( \Ledermair\Suite\Core\Installation::class, 'aktivieren' ) );

add_action( 'plugins_loaded', array( \Ledermair\Suite\Core\Installation::class, 'pruefen' ), 5 );

// Module melden sich an, danach ist der Core für alle bereit.
add_action(
	'plugins_loaded',
	static function () {
		/**
		 * Zeitpunkt für Module, sich mit ldm_modul_registrieren() anzumelden.
		 */
		do_action( 'ldm_module_registrieren' );
		/**
		 * Der Core ist geladen. Module starten erst hier.
		 *
		 * @param string $version Core-Version.
		 * @param int    $api     API-Stand.
		 */
		do_action( 'ldm_core_geladen', LDM_CORE_VERSION, LDM_CORE_API );
	},
	20
);

if ( is_admin() ) {
	require_once LDM_CORE_DIR . 'includes/admin/class-admin.php';
	require_once LDM_CORE_DIR . 'includes/admin/class-formular.php';
	require_once LDM_CORE_DIR . 'includes/admin/class-seite-uebersicht.php';
	require_once LDM_CORE_DIR . 'includes/admin/class-seite-bustypen.php';
	require_once LDM_CORE_DIR . 'includes/admin/class-seite-fahrzeuge.php';
	require_once LDM_CORE_DIR . 'includes/admin/class-seite-saetze.php';
	require_once LDM_CORE_DIR . 'includes/admin/class-seite-einstellungen.php';
	require_once LDM_CORE_DIR . 'includes/admin/class-seite-import.php';
	require_once LDM_CORE_DIR . 'includes/admin/class-seite-probe.php';
	require_once LDM_CORE_DIR . 'includes/admin/class-seite-email.php';
	require_once LDM_CORE_DIR . 'includes/admin/class-modul-menue.php';
	require_once LDM_CORE_DIR . 'includes/admin/class-seite-rabatte.php';
	require_once LDM_CORE_DIR . 'includes/admin/class-seite-storno.php';
	\Ledermair\Suite\Core\Admin\Admin::init();
}

/**
 * Ab 0.10.0 (API 10): Marken-Design für die Website als Stylesheet „ldm-marke“ (Schrift Raleway, Ledermair-Farben).
 * Module hängen ihr eigenes Stylesheet daran (Abhängigkeit „ldm-marke“) und setzen die Klasse .ldm-marke.
 */
add_action(
	'init',
	static function (): void {
		wp_register_style( 'ldm-marke', LDM_CORE_URL . 'assets/marke.css', array(), LDM_CORE_VERSION );
	}
);

// Ab 0.11.0 (API 11): Bildformate und Bildbearbeitung (Zuschneiden vor dem Hochladen).
\Ledermair\Suite\Core\Bildformate::init();

// Ab 0.14.0 (API 13): AGB und Datenschutz zentral, auf der Website im Fenster mit „Akzeptieren“.
\Ledermair\Suite\Core\Rechtstexte::init();
