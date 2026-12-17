<?php
/**
 * Plugin Name:       Ledermair Ausflugsziele & Incentives
 * Description:       Ausflugsziele und Firmen-Incentives: Partner tragen sich selbst ein, Kunden sehen sofort einen Richtpreis für Bus und Eintritt und fragen an. Teil der Ledermair Business Suite (braucht den Ledermair Suite Core). Shortcodes: [ledermair_ausflugsziele], [ledermair_ausflugsziele bereich="incentives"].
 * Version:           4.5.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  ledermair-suite-core
 * Author:            Ledermair Reisen
 * Author URI:        https://www.ledermair-reisen.at
 * Text Domain:       ledermair-ausflugsziele
 * License:           Proprietär – nur für Ledermair Reisen
 */

if (!defined('ABSPATH')) exit;

define('LMA_VERSION', '4.5.0');
define('LMA_FILE', __FILE__);
define('LMA_DIR', plugin_dir_path(__FILE__));
define('LMA_URL', plugin_dir_url(__FILE__));

if (version_compare(PHP_VERSION, '8.1', '<')) {
  add_action('admin_notices', function () {
    echo '<div class="notice notice-error"><p><b>Ledermair Ausflüge:</b> Das Plugin braucht PHP 8.1 oder neuer (aktuell ' . esc_html(PHP_VERSION) . '). Bitte die PHP-Version beim Hoster umstellen.</p></div>';
  });
  return;
}

require_once LMA_DIR . 'app/bootstrap.php';
require_once LMA_DIR . 'includes/core-anbindung.php';
require_once LMA_DIR . 'app/mail-zentral.php';
require_once LMA_DIR . 'includes/plugin.php';

register_activation_hook(__FILE__, 'Ledermair\\Ausflugsziele\\install');
