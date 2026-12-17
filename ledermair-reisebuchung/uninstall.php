<?php
/** Beim Löschen des Plugins: Daten nur entfernen, wenn im WP-Admin ausdrücklich gewählt */
if (!defined('WP_UNINSTALL_PLUGIN')) exit;
if (!(int)get_option('lmr_delete_on_uninstall', 0)) return;
global $wpdb;
$p = $wpdb->prefix . 'lmr_';
foreach (['settings', 'users', 'categories', 'stops', 'buses', 'trips', 'trip_stops', 'trip_admissions', 'bookings', 'booking_travelers', 'codes', 'mail_templates', 'mail_log', 'payments'] as $t) $wpdb->query("DROP TABLE IF EXISTS `{$p}{$t}`");
foreach (['administrator', 'editor'] as $role) { $r = get_role($role); if ($r) $r->remove_cap('lmr_manage'); }
foreach (['lmr_db_version', 'lmr_page_url', 'lmr_delete_on_uninstall', 'lmr_editors', 'lmr_core_modus', 'ldm_rb_zahlung_paypal'] as $o) delete_option($o);
$up = wp_upload_dir(null, false); $dir = $up['basedir'] . '/ledermair-reisebuchung';
if (is_dir($dir)) { foreach (glob($dir . '/{,.}*', GLOB_BRACE) as $f) if (is_file($f)) @unlink($f); @rmdir($dir); }
