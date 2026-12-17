<?php
/**
 * Plugin Name:       Ledermair Reisebuchung
 * Description:       Busreisen online buchen: Reiseübersicht mit Filtern, Sitzplatzwahl im Bus, Buchung auf Rechnung oder online (PayPal und weitere Zahlungsarten), Rabattcodes und Gutscheine, Backend mit E-Mail-Vorlagen. Teil der Ledermair Business Suite. Einbinden mit dem Shortcode [ledermair_reisen].
 * Version:           3.7.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  ledermair-suite-core
 * Author:            Ledermair Reisen
 * License:           Proprietär – nur für Ledermair Reisen
 * Text Domain:       ledermair-reisebuchung
 */
declare(strict_types=1);
namespace Ledermair\Reisen;

if (!defined('ABSPATH')) exit;

define('LMR_FILE', __FILE__);
define('LMR_DIR', plugin_dir_path(__FILE__));
define('LMR_URL', plugin_dir_url(__FILE__));

require_once LMR_DIR . 'app/core.php';
require_once LMR_DIR . 'app/schema.php';
require_once LMR_DIR . 'app/mailer.php';
require_once LMR_DIR . 'app/api.php';
require_once LMR_DIR . 'app/demo.php';
require_once LMR_DIR . 'app/paypal.php';
require_once LMR_DIR . 'app/zahlungen.php';
require_once LMR_DIR . 'includes/core-anbindung.php';

function wp_env(): void {
  global $wpdb;
  $up = wp_upload_dir(null, false);
  Env::$c = ['db' => ['host' => DB_HOST, 'name' => DB_NAME, 'user' => DB_USER, 'pass' => DB_PASSWORD], 'prefix' => $wpdb->prefix . 'lmr_',
    'upload_dir' => $up['basedir'] . '/ledermair-reisebuchung', 'upload_url' => set_url_scheme($up['baseurl'] . '/ledermair-reisebuchung'), 'mode' => 'wordpress',
    'mail_fn' => __NAMESPACE__ . '\\wp_mail_send',
    'auth_fn' => __NAMESPACE__ . '\\wp_auth_user', 'csrf_fn' => fn() => wp_create_nonce('lmr_api'), 'csrf_check' => fn(string $t) => (bool)wp_verify_nonce($t, 'lmr_api'),
    'setting_override' => __NAMESPACE__ . '\\setting_override', 'setting_write' => __NAMESPACE__ . '\\setting_write'];
}
/** Wer darf die Reisebuchung verwalten? Administratoren und (Standard) Redakteure – Recht „lmr_manage“ */
function can_manage(): bool { return is_user_logged_in() && (current_user_can('lmr_manage') || current_user_can('manage_options')); }
function wp_auth_user(): ?array {
  if (!can_manage()) return null;
  $u = wp_get_current_user();
  return ['id' => -(int)$u->ID, 'email' => (string)$u->user_email, 'name' => (string)($u->display_name ?: $u->user_login)];
}
function grant_caps(bool $editors): void {
  foreach (['administrator' => true, 'editor' => $editors] as $role => $on) { $r = get_role($role); if (!$r) continue; $on ? $r->add_cap('lmr_manage') : $r->remove_cap('lmr_manage'); }
}
wp_env();

/** Versand über WordPress (nutzt ein installiertes SMTP-Plugin) */
function wp_mail_send(string $to, string $subject, string $html, string $text, string $from, string $fromName): array {
  $headers = ['Content-Type: text/html; charset=UTF-8'];
  // Absender: Einstellung der Reisebuchung, sonst die von WordPress (bzw. vom SMTP-Plugin vorgegebene) Adresse
  if ($from) $headers[] = 'From: ' . ($fromName !== '' ? '"' . str_replace('"', '', $fromName) . '" ' : '') . '<' . $from . '>';
  elseif ($fromName !== '') { $nameFilter = fn() => $fromName; add_filter('wp_mail_from_name', $nameFilter); }
  $alt = function ($m) use ($text) { $m->AltBody = $text; };
  add_action('phpmailer_init', $alt);
  $err = ''; $fail = function ($e) use (&$err) { $err = is_wp_error($e) ? $e->get_error_message() : ''; };
  add_action('wp_mail_failed', $fail);
  $ok = wp_mail($to, $subject, $html, $headers);
  remove_action('wp_mail_failed', $fail); remove_action('phpmailer_init', $alt);
  if (isset($nameFilter)) remove_filter('wp_mail_from_name', $nameFilter);
  return $ok ? ['ok' => true, 'via' => 'WordPress'] : ['ok' => false, 'error' => 'WordPress-Mailversand fehlgeschlagen' . ($err ? ": $err" : '') . '. Bitte den Mailversand von WordPress prüfen (z. B. Plugin „WP Mail SMTP“).'];
}

function is_installed(): bool { try { return setting('db_version') !== ''; } catch (\Throwable $e) { return false; } }
function wp_install(): void {
  install((string)get_option('admin_email', ''));
  paypal_migrieren();
  if (get_option('lmr_editors', null) === null) add_option('lmr_editors', 1, '', false);
  grant_caps((bool)get_option('lmr_editors', 1));
  $dir = (string)env('upload_dir');
  if (!is_dir($dir)) wp_mkdir_p($dir);
  if (is_dir($dir) && !is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php\\d|phar|pl|py|cgi|sh|html?|js|svg)$\">\n  Require all denied\n</FilesMatch>\n");
  if (is_dir($dir) && !is_file($dir . '/index.html')) @file_put_contents($dir . '/index.html', '');
  update_option('lmr_db_version', VERSION, false);
}
register_activation_hook(__FILE__, __NAMESPACE__ . '\\wp_install');
add_action('admin_init', function () {
  if (get_option('lmr_db_version') !== VERSION && current_user_can('activate_plugins')) { try { wp_install(); } catch (\Throwable $e) { error_log('[ledermair-reisebuchung] ' . $e->getMessage()); } }
});

/* API über admin-ajax.php?action=lmr_api&r=… */
function ajax(): void {
  $_GET = wp_unslash($_GET);
  nocache_headers();
  dispatch();
  exit;
}
add_action('wp_ajax_lmr_api', __NAMESPACE__ . '\\ajax');
add_action('wp_ajax_nopriv_lmr_api', __NAMESPACE__ . '\\ajax');
/* Benachrichtigungen von Zahlungsanbietern (admin-ajax.php?action=lmr_zahlung_webhook&art=…) */
add_action('wp_ajax_lmr_zahlung_webhook', __NAMESPACE__ . '\\zahlung_webhook');
add_action('wp_ajax_nopriv_lmr_zahlung_webhook', __NAMESPACE__ . '\\zahlung_webhook');

/* Shortcode [ledermair_reisen spalten="3" breite="normal|voll" theme="light|dark|auto"] */
function asset_ver(string $f): string { return VERSION . '-' . (string)@filemtime(LMR_DIR . 'assets/' . $f); }
function app_config(array $extra = []): string {
  $logo = function_exists('ldm_einstellung') ? (int)ldm_einstellung('logo_id', 0) : 0;
  $cfg = ['api' => admin_url('admin-ajax.php') . '?action=lmr_api&', 'mode' => 'wordpress', 'page_url' => (string)get_option('lmr_page_url', ''), 'admin_url' => admin_url('admin.php?page=lmr-reisen'),
    'qr_js' => LMR_URL . 'assets/vendor/qrcode.js?ver=1.4.4', 'logo' => $logo ? (string)wp_get_attachment_image_url($logo, 'medium') : '', // ab 3.4.0: QR-Codes
    'kurz_basis' => get_option('permalink_structure') ? home_url('/r/') : add_query_arg('lmr_kurz', '', home_url('/')),
    'login_url' => wp_login_url(admin_url('admin.php?page=lmr-reisen'))];
  return 'window.LMR=' . wp_json_encode(array_merge($cfg, $extra)) . ';';
}
function shortcode($atts = []): string {
  static $done = false;
  $a = shortcode_atts(['theme' => 'light', 'spalten' => '3', 'breite' => 'normal'], $atts, 'ledermair_reisen');
  if ($done) return '<p><em>Die Reisebuchung ist auf dieser Seite bereits eingebunden.</em></p>';
  $done = true;
  if (!is_installed()) return current_user_can('manage_options') ? '<p><b>Reisebuchung:</b> Bitte im WordPress-Admin unter „Reisebuchung“ einrichten.</p>' : '';
  if (is_singular()) { $url = get_permalink(); if ($url && get_option('lmr_page_url') !== $url) update_option('lmr_page_url', $url, false); }
  wp_enqueue_style('lmr-app', LMR_URL . 'assets/app.css', [], asset_ver('app.css'));
  wp_enqueue_script('lmr-app', LMR_URL . 'assets/app.js', [], asset_ver('app.js'), true);
  wp_add_inline_script('lmr-app', app_config(), 'before');
  $theme = in_array($a['theme'], ['light', 'dark', 'auto'], true) ? $a['theme'] : 'light';
  $cols = in_array((string)$a['spalten'], ['auto', '2', '3', '4'], true) ? (string)$a['spalten'] : '3';
  $full = in_array(strtolower((string)$a['breite']), ['voll', 'full', '100'], true) ? ' data-width="full"' : '';
  return '<div id="lmr-app" class="lmr-wp" data-theme="' . esc_attr($theme) . '" data-cols="' . esc_attr($cols) . '"' . $full . '><div data-lmr-view><noscript>Für die Reisebuchung wird JavaScript benötigt.</noscript></div></div>';
}
add_shortcode('ledermair_reisen', __NAMESPACE__ . '\\shortcode');

/* ---------- Kurzlink …/r/<kurzname> (ab 3.4.0): zählt Aufrufe bzw. QR-Scans (?q) und leitet auf die Reise weiter ---------- */
add_action('init', function () {
  add_rewrite_rule('^r/([a-z0-9-]+)/?$', 'index.php?lmr_kurz=$matches[1]', 'top');
  if (get_option('lmr_rewrite') !== VERSION) { flush_rewrite_rules(false); update_option('lmr_rewrite', VERSION, false); }
});
add_filter('query_vars', function ($v) { $v[] = 'lmr_kurz'; return $v; });
add_action('template_redirect', function () {
  $slug = sanitize_title((string)get_query_var('lmr_kurz')); if ($slug === '' || !is_installed()) return;
  $t = one('SELECT id, status FROM {trips} WHERE slug=?', [$slug]);
  $basis = (string)get_option('lmr_page_url', '') ?: home_url('/');
  nocache_headers();
  if (!$t) { wp_safe_redirect($basis, 302); exit; }
  $ua = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
  if (!preg_match('/bot|crawl|spider|preview|facebookexternalhit|whatsapp|slack|telegram|discord|curl|wget/', $ua)) // Link-Vorschauen nicht mitzählen
    q('UPDATE {trips} SET ' . (isset($_GET['q']) ? 'link_scans=link_scans+1' : 'link_klicks=link_klicks+1') . ' WHERE id=?', [$t['id']]);
  wp_safe_redirect($basis . '#/reise/' . (int)$t['id'], 302); exit;
}, 1);

if (is_admin()) require_once LMR_DIR . 'includes/admin.php';
