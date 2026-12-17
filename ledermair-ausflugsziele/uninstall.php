<?php
/** Beim Löschen des Plugins: Daten nur entfernen, wenn das im Admin so eingestellt ist. */
if (!defined('WP_UNINSTALL_PLUGIN')) exit;
if (!(int)get_option('lma_delete_on_uninstall', 0)) return;

global $wpdb;
$p = $wpdb->prefix . 'lma_';
$wpdb->query('SET FOREIGN_KEY_CHECKS=0');
foreach (['partner_photos', 'role_permissions', 'password_resets', 'inquiries', 'partners', 'users', 'roles', 'login_attempts', 'settings', 'discounts', 'route_cache'] as $t) {
  $wpdb->query("DROP TABLE IF EXISTS `{$p}{$t}`");
}
$wpdb->query('SET FOREIGN_KEY_CHECKS=1');
$r = get_role('ldm_team'); if ($r) $r->remove_cap('lma_team');
foreach (['lma_app_key', 'lma_db_version', 'lma_page_url', 'lma_page_url_schule', 'lma_migrated_lte', 'lma_delete_on_uninstall'] as $o) delete_option($o);

// Bilder entfernen
$dir = rtrim(wp_upload_dir(null, false)['basedir'], '/') . '/ledermair-ausflugsziele';
if (is_dir($dir)) {
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
  foreach ($it as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
  @rmdir($dir);
}
