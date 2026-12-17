<?php
/**
 * Plugin Name:       Ledermair Sofortangebot
 * Plugin URI:        https://www.ledermair-reisen.at/
 * Description:       Unverbindliche Preisspanne für Busfahrten in unter 60 Sekunden – mit Anfrage für ein verbindliches Angebot.
 * Version:           1.4.0
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Requires Plugins:  ledermair-suite-core
 * Author:            Ledermair Reisen
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ledermair-quote
 * Domain Path:       /languages
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LEDERMAIR_QUOTE_VERSION', '1.4.0' );
define( 'LEDERMAIR_QUOTE_FILE', __FILE__ );
define( 'LEDERMAIR_QUOTE_DIR', plugin_dir_path( __FILE__ ) );
define( 'LEDERMAIR_QUOTE_URL', plugin_dir_url( __FILE__ ) );

require_once LEDERMAIR_QUOTE_DIR . 'src/Autoloader.php';

( new \Ledermair\Quote\Autoloader( 'Ledermair\\Quote\\', LEDERMAIR_QUOTE_DIR . 'src/' ) )->register();

register_activation_hook( __FILE__, array( \Ledermair\Quote\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Ledermair\Quote\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \Ledermair\Quote\Plugin::instance(), 'boot' ) );
