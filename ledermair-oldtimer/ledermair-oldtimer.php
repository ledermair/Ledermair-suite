<?php
/**
 * Plugin Name:       Ledermair Oldtimer
 * Description:       Buchungsplattform für die Oldtimer von Ledermair Reisen (Steyr-Bus, Chrysler …): Anfrageformular mit Pauschale (z. B. 6 h inkl. 100 km), automatisch berechneten Mehrkilometern und Mehrstunden sowie einem Kalender, in dem angefragte und gebuchte Zeiten als „reserviert“ erscheinen. Teil der Ledermair Business Suite (braucht den Ledermair Suite Core). Shortcode: [ledermair_oldtimer]
 * Version:           1.4.0
 * Author:            Ledermair Reisen
 * Text Domain:       ledermair-oldtimer
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  ledermair-suite-core
 */

defined( 'ABSPATH' ) || exit;

define( 'LDM_OT_VERSION', '1.4.0' );
define( 'LDM_OT_FILE', __FILE__ );
define( 'LDM_OT_DIR', plugin_dir_path( __FILE__ ) );
define( 'LDM_OT_URL', plugin_dir_url( __FILE__ ) );

require_once LDM_OT_DIR . 'includes/class-plugin.php';
require_once LDM_OT_DIR . 'includes/class-einstellungen.php';
require_once LDM_OT_DIR . 'includes/class-anfragen.php';
require_once LDM_OT_DIR . 'includes/class-preis.php';
require_once LDM_OT_DIR . 'includes/class-mails.php';
require_once LDM_OT_DIR . 'includes/class-rest.php';
require_once LDM_OT_DIR . 'includes/class-frontend.php';
require_once LDM_OT_DIR . 'includes/class-admin.php';

Ledermair\Oldtimer\Plugin::init();

register_activation_hook( __FILE__, array( Ledermair\Oldtimer\Plugin::class, 'aktivieren' ) );
