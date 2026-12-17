<?php
declare(strict_types=1);
/**
 * WordPress-Anbindung: Installation (Tabellen, Rollen, Grundeinstellungen), Shortcode, API über admin-ajax, Admin-Seite.
 */
namespace Ledermair\Ausflugsziele;

use Throwable;

if (!defined('ABSPATH')) exit;

/* ---------- Installation / Update ---------- */

/** Legt Tabellen, Rollen und Grundeinstellungen an. Mehrfach aufrufbar (bestehende Daten bleiben). */
function install(): void {
  if (!get_option('lma_app_key')) add_option('lma_app_key', bin2hex(random_bytes(32)), '', false);
  $pdo = db();
  $sql = (string)file_get_contents(app_path('schema.sql'));
  $sql = preg_replace('/^--.*$/m', '', $sql);
  $sql = str_replace('CONSTRAINT fk_', 'CONSTRAINT ' . table_prefix() . 'fk_', $sql);
  foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) $pdo->exec(tbl($stmt));

  $roles = [
    ['admin', 'Administrator', 'Voller Zugriff auf alles', 1, 0, array_keys(PERMS)],
    ['mitarbeiter', 'Mitarbeiter', 'Ledermair-Team: Anfragen, Ausflugsziele und Incentives bearbeiten', 0, 0, ['backend', 'partners.manage', 'inquiries.manage']],
    ['kunde', 'Kunde', 'Vereine, Firmen und Gruppen, die Ausflüge anfragen', 1, 1, ['inquiries.own']],
    ['ausflugsziel', 'Ausflugsziel', 'Partner, die ihr Ausflugsziel selbst eintragen', 1, 1, ['partner.own', 'inquiries.own']],
  ];
  foreach ($roles as [$slug, $name, $desc, $sys, $reg, $perms]) {
    q('INSERT IGNORE INTO roles (slug,name,description,is_system,registrable) VALUES (?,?,?,?,?)', [$slug, $name, $desc, $sys, $reg]);
    $id = (int)q('SELECT id FROM roles WHERE slug=?', [$slug])->fetchColumn();
    foreach ($perms as $p) q('INSERT IGNORE INTO role_permissions (role_id,perm) VALUES (?,?)', [$id, $p]);
  }

  $tarif = ['depot' => 'Schwaz', 'depotGeo' => ['lat' => 47.3445, 'lng' => 11.7084, 'label' => 'Schwaz'], 'mwst' => 10, 'mwstDE' => 20, 'mwstIT' => 0, 'roadFactor' => 1.3, 'speed' => 60, 'ruest' => 0.5, 'autobahn' => 50,
    'maxLenk' => 10, 'pauseNach' => 4.5, 'pauseDauer' => 0.75, 'maxEinsatz' => 15, 'minEinsatz' => 5, 'fahrer2Std' => 35, 'nachtVon' => 0, 'nachtBis' => 5, 'nachtProzent' => 50, 'wochentag' => [0, 0, 0, 0, 10, 15, 10],
    'busse' => [['id' => 'b1', 'name' => 'Kleinbus', 'seats' => 19, 'grund' => 90, 'km' => 1.4, 'std' => 42, 'min' => 290, 'maut' => 0.2, 'foto' => null], ['id' => 'b2', 'name' => 'Midibus', 'seats' => 35, 'grund' => 120, 'km' => 1.7, 'std' => 48, 'min' => 390, 'maut' => 0.3, 'foto' => null],
      ['id' => 'b3', 'name' => 'Reisebus', 'seats' => 50, 'grund' => 150, 'km' => 2.0, 'std' => 54, 'min' => 490, 'maut' => 0.35, 'foto' => null], ['id' => 'b4', 'name' => 'Großraumbus', 'seats' => 78, 'grund' => 190, 'km' => 2.5, 'std' => 62, 'min' => 650, 'maut' => 0.4, 'foto' => null]],
    'sondermaut' => [['id' => 's1', 'name' => 'Brennerautobahn A13', 'betrag' => 0, 'orte' => ['Matrei am Brenner', 'Steinach am Brenner', 'Gries am Brenner', 'Sterzing', 'Brixen', 'Bozen', 'Meran', 'Bruneck']],
      ['id' => 's2', 'name' => 'Felbertauernstraße', 'betrag' => 0, 'orte' => ['Matrei in Osttirol', 'Virgen', 'Kals am Großglockner', 'St. Jakob in Defereggen', 'Lienz', 'Sillian']],
      ['id' => 's3', 'name' => 'Arlbergtunnel', 'betrag' => 0, 'orte' => ['Bludenz', 'Bregenz']]]];
  $admin = (string)get_option('admin_email', '');
  foreach (['site_name' => 'Ledermair Ausflugsziele', 'notify_email' => $admin, 'mail_from_name' => 'Ledermair Reisen',
    'smtp_port' => '587', 'smtp_secure' => 'tls', 'tarif' => json_encode($tarif, JSON_UNESCAPED_UNICODE)] as $k => $v) q('INSERT IGNORE INTO settings (k,v) VALUES (?,?)', [$k, $v]);

  // Upload-Ordner mit Schutz gegen Skriptausführung
  $dir = upload_dir();
  if (!is_dir($dir)) wp_mkdir_p($dir);
  if (is_dir($dir) && !is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', (string)file_get_contents(LMA_DIR . 'includes/uploads-htaccess.txt'));
  if (is_dir($dir) && !is_file($dir . '/index.html')) @file_put_contents($dir . '/index.html', '');

  caps_vergeben();
  update_option('lma_db_version', LMA_VERSION, false);
}

// Nach einem Plugin-Update (ohne erneute Aktivierung) Tabellen/Rollen nachziehen
add_action('admin_init', function () {
  if (get_option('lma_db_version') !== LMA_VERSION && current_user_can('activate_plugins')) {
    try { install(); } catch (Throwable $e) { error_log('[ledermair-ausflugsziele] Update: ' . $e->getMessage()); }
  }
});

/* ---------- JSON-API über admin-ajax.php?action=lma_api&r=… ---------- */
function ajax(): void {
  // WordPress versieht $_GET/$_POST mit Schrägstrichen – für die App rückgängig machen
  $_GET = wp_unslash($_GET); $_POST = wp_unslash($_POST);
  nocache_headers();
  require_once app_path('api.php');
  api_dispatch();
}
add_action('wp_ajax_lma_api', __NAMESPACE__ . '\\ajax');
add_action('wp_ajax_nopriv_lma_api', __NAMESPACE__ . '\\ajax');

/* ---------- Shortcodes ----------
 * [ledermair_ausflugsziele]                       Ausflugsziele
 * [ledermair_ausflugsziele bereich="incentives"]  bzw. [ledermair_incentives]  Firmen-Incentives
 * Ab 4.0 ohne Tirol erFAHREN (eigenes Plugin). Beide Bereiche teilen sich Datenbank, Konten und Backend. */
function asset_ver(string $f): string { return LMA_VERSION . '-' . (string)@filemtime(LMA_DIR . 'assets/' . $f); }

/** Bereich aus den Shortcode-Attributen (bereich=…, alt: start="incentives") */
function bereich_of(array $a): string {
  $b = strtolower(trim((string)($a['bereich'] ?: $a['start'])));
  return in_array($b, ['incentives', 'incentive', 'firmen'], true) ? 'incentives' : 'ausflugsziele';
}

/** Shortcode-Wert „1“, „ja“, „true“ … */
function ja($v): bool { return in_array(strtolower(trim((string)$v)), ['1', 'ja', 'true', 'yes', 'on'], true); }

function shortcode($atts = [], $content = null, string $tag = 'ledermair_ausflugsziele'): string {
  static $done = false;
  $a = shortcode_atts(['logo' => '0', 'footer' => '0', 'theme' => 'light', 'start' => '', 'bereich' => '', 'kopfzeile' => '0'], (array)$atts, $tag);
  if ($tag === 'ledermair_incentives') $a['bereich'] = 'incentives';
  if ($done) return '<p><em>Die Ledermair-App ist auf dieser Seite bereits eingebunden (pro Seite nur einmal möglich).</em></p>';
  $done = true;
  if (!is_installed()) return current_user_can('manage_options') ? '<p><b>Ausflugsziele &amp; Incentives:</b> Das Plugin ist noch nicht eingerichtet – bitte im WordPress-Admin unter „Ledermair Ausflüge“ prüfen.</p>' : '';
  $bereich = bereich_of($a);

  // Adresse dieser Seite merken (für Links in E-Mails, z. B. Passwort zurücksetzen)
  if (is_singular()) { $url = get_permalink(); if ($url && get_option('lma_page_url') !== $url) update_option('lma_page_url', $url, false); }

  wp_enqueue_style('lma-app', LMA_URL . 'assets/app.css', [], asset_ver('app.css'));
  wp_enqueue_script('lma-places', LMA_URL . 'assets/places.js', [], asset_ver('places.js'), true);
  $bild = wp_script_is('ldm-bildbearbeitung', 'registered'); // Bildbearbeitung (Größe/Ausschnitt) aus dem Core
  if ($bild) wp_enqueue_style('ldm-bildbearbeitung');
  wp_enqueue_script('lma-app', LMA_URL . 'assets/app.js', $bild ? ['lma-places', 'ldm-bildbearbeitung'] : ['lma-places'], asset_ver('app.js'), true);
  wp_add_inline_script('lma-app', 'window.LMA=' . wp_json_encode([
    'api' => admin_url('admin-ajax.php') . '?action=lma_api&',
    'assets' => LMA_URL . 'assets/',
    'uploads' => upload_base_url(),
    'bereich' => $bereich,
    'start' => $bereich === 'incentives' ? 'incentives' : 'ausflugsziele',
    'adminUrl' => admin_url('admin.php'),
    'kopfzeile' => ja($a['kopfzeile']), // ab 4.4.0: ohne Kopfzeile (Logo, Anmelden, Backend) – Standard
  ]) . ';', 'before');

  $theme = in_array($a['theme'], ['light', 'dark', 'auto'], true) ? $a['theme'] : 'light';
  ob_start();
  include LMA_DIR . 'includes/template.php';
  return (string)ob_get_clean();
}
add_shortcode('ledermair_ausflugsziele', __NAMESPACE__ . '\\shortcode');
add_shortcode('ledermair_incentives', __NAMESPACE__ . '\\shortcode');

/* ---------- Backend der App im WordPress-Admin ----------
 * Das Ledermair-Team meldet sich nur bei WordPress an. Administratoren (manage_options) haben alle Rechte,
 * Redakteure (edit_pages) bzw. Benutzer mit dem Recht lma_team (Rolle „Ledermair Team“) die App-Rolle „Mitarbeiter“. */
const ADMIN_TABS = [ // Seiten-Slug => [App-Reiter, Menütitel, WordPress-Recht]
  'lma-angebote' => ['ausflugsziele', 'Angebote', 'edit_pages'],
  'lma-anfragen' => ['anfragen', 'Anfragen', 'edit_pages'],
  'lma-tarife' => ['tarife', 'Bus & Preise', 'manage_options'],
  'lma-rabatte' => ['rabatte', 'Rabattcodes', 'manage_options'],
  'lma-benutzer' => ['benutzer', 'App-Konten', 'manage_options'],
  'lma-rollen' => ['rollen', 'Rollen & Rechte', 'manage_options'],
  'lma-einstellungen' => ['einstellungen', 'Einstellungen', 'manage_options'],
];
add_action('admin_menu', function () {
  add_menu_page('Ledermair Ausflüge', 'Ledermair Ausflüge', 'edit_pages', 'lma-angebote', __NAMESPACE__ . '\\app_admin_page', 'dashicons-palmtree', 57);
  foreach (ADMIN_TABS as $slug => [$tab, $title, $cap]) add_submenu_page($slug === 'lma-rabatte' && core_rabatt() ? '' : 'lma-angebote', $title . ' – Ledermair Ausflüge', $title, $cap, $slug, __NAMESPACE__ . '\\app_admin_page');
  add_submenu_page('lma-angebote', 'Einrichtung – Ledermair Ausflüge', 'Einrichtung', 'manage_options', 'ledermair-ausflugsziele', __NAMESPACE__ . '\\admin_page');
});
add_action('admin_enqueue_scripts', function () {
  $page = (string)($_GET['page'] ?? '');
  if (!isset(ADMIN_TABS[$page]) || !is_installed()) return;
  wp_enqueue_style('lma-app', LMA_URL . 'assets/app.css', [], asset_ver('app.css'));
  wp_enqueue_script('lma-places', LMA_URL . 'assets/places.js', [], asset_ver('places.js'), true);
  $bild = wp_script_is('ldm-bildbearbeitung', 'registered'); // Bildbearbeitung (Größe/Ausschnitt) aus dem Core
  if ($bild) wp_enqueue_style('ldm-bildbearbeitung');
  wp_enqueue_script('lma-app', LMA_URL . 'assets/app.js', $bild ? ['lma-places', 'ldm-bildbearbeitung'] : ['lma-places'], asset_ver('app.js'), true);
  wp_add_inline_script('lma-app', 'window.LMA=' . wp_json_encode([
    'api' => admin_url('admin-ajax.php') . '?action=lma_api&adm=1&', 'assets' => LMA_URL . 'assets/', 'uploads' => upload_base_url(),
    'admin' => true, 'tab' => ADMIN_TABS[$page][0], 'rabattZentral' => core_rabatt() ? admin_url('admin.php?page=ldm-rabatte&modul=' . MODUL) : '', 'adminUrl' => admin_url('admin.php'), 'bereich' => 'ausflugsziele', 'start' => 'ausflugsziele',
    'tabPages' => array_combine(array_column(ADMIN_TABS, 0), array_keys(ADMIN_TABS)),
  ]) . ';', 'before');
});
function app_admin_page(): void {
  $page = (string)($_GET['page'] ?? 'lma-angebote'); $title = ADMIN_TABS[$page][1] ?? 'Ledermair Ausflüge';
  if (!is_installed()) { echo '<div class="wrap"><h1>Ledermair Ausflüge</h1><p>Bitte zuerst unter <a href="' . esc_url(admin_url('admin.php?page=ledermair-ausflugsziele')) . '">Einrichtung</a> prüfen.</p></div>'; return; }
  echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html($title) . '</h1><hr class="wp-header-end">'
    . '<div id="lma-app" class="lma-app lma-wpadmin" data-theme="light"><div class="wrap"><div id="app" role="main"><div class="note">Wird geladen …</div></div></div></div></div>';
}
add_filter('plugin_action_links_' . plugin_basename(LMA_FILE), function ($links) {
  array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=ledermair-ausflugsziele')) . '">Einrichtung</a>', '<a href="' . esc_url(admin_url('admin.php?page=lma-angebote')) . '">Backend</a>');
  return $links;
});

function admin_redirect(string $msg, string $type = 'success'): void {
  wp_safe_redirect(add_query_arg(['page' => 'ledermair-ausflugsziele', 'lma_msg' => rawurlencode($msg), 'lma_type' => $type], admin_url('admin.php')));
  exit;
}

// Seite mit dem Shortcode je Bereich anlegen
const PAGE_DEFS = [
  'ausflugsziele' => ['Ausflugsziele mit Bus', '[ledermair_ausflugsziele]'],
  'incentives' => ['Firmen-Incentives mit Bus', '[ledermair_ausflugsziele bereich="incentives"]'],
];
add_action('admin_post_lma_create_page', function () {
  if (!current_user_can('manage_options')) wp_die('Keine Berechtigung.');
  check_admin_referer('lma_create_page');
  $b = (string)($_POST['bereich'] ?? ''); if (!isset(PAGE_DEFS[$b])) $b = 'ausflugsziele';
  [$title, $code] = PAGE_DEFS[$b];
  $id = wp_insert_post(['post_type' => 'page', 'post_status' => 'draft', 'post_title' => $title, 'post_content' => '<!-- wp:shortcode -->' . $code . '<!-- /wp:shortcode -->']);
  if (is_wp_error($id) || !$id) admin_redirect('Die Seite konnte nicht angelegt werden.', 'error');
  wp_safe_redirect(get_edit_post_link($id, 'url')); exit;
});

// Optionen
add_action('admin_post_lma_options', function () {
  if (!current_user_can('manage_options')) wp_die('Keine Berechtigung.');
  check_admin_referer('lma_options');
  update_option('lma_delete_on_uninstall', empty($_POST['delete']) ? 0 : 1, false);
  admin_redirect('Gespeichert.');
});

function admin_page(): void {
  $ok = true; $err = ''; $stats = [];
  try {
    if (!is_installed()) install();
    $kinds = q("SELECT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.kind')),'ziel') AS k, COUNT(*) AS n, SUM(status='approved') AS a FROM partners GROUP BY k")->fetchAll();
    $by = []; foreach ($kinds as $r) $by[$r['k']] = $r;
    foreach (['ziel' => 'Ausflugsziele', 'incentive' => 'Firmen-Incentives'] as $k => $l) $stats[$l] = (int)($by[$k]['n'] ?? 0) . ' (' . (int)($by[$k]['a'] ?? 0) . ' freigegeben)';
    if (!empty($by['tour']['n'])) $stats['Tirol-erFAHREN-Touren (ruhend, nicht mehr angezeigt)'] = (string)(int)$by['tour']['n'];
    $stats['Anfragen'] = (string)(int)q('SELECT COUNT(*) FROM inquiries')->fetchColumn();
  } catch (Throwable $e) { $ok = false; $err = $e->getMessage(); }
  $pages = [];
  foreach (['[ledermair_ausflugsziele', '[ledermair_incentives'] as $needle) foreach (get_posts(['post_type' => 'page', 'post_status' => ['publish', 'draft', 'private'], 's' => $needle, 'numberposts' => 10]) as $pg) $pages[$pg->ID] = $pg;
  $url = (string)get_option('lma_page_url', '');
  $msg = isset($_GET['lma_msg']) ? sanitize_text_field(wp_unslash($_GET['lma_msg'])) : '';
  $type = ($_GET['lma_type'] ?? '') === 'error' ? 'error' : 'success';
  $btn = function (string $b, string $label) { ?>
    <form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>" style="display:inline-block;margin:0 8px 8px 0"><input type="hidden" name="action" value="lma_create_page"><input type="hidden" name="bereich" value="<?= esc_attr($b) ?>"><?php wp_nonce_field('lma_create_page'); ?>
      <?php submit_button($label, 'secondary', 'submit', false); ?></form>
  <?php };
  ?>
  <div class="wrap">
    <h1>Ausflugsziele &amp; Firmen-Incentives <small style="font-weight:400;color:#666">Version <?= esc_html(LMA_VERSION) ?></small></h1>
    <?php if ($msg): ?><div class="notice notice-<?= $type ?> is-dismissible"><p><?= esc_html($msg) ?></p></div><?php endif; ?>
    <?php if (!$ok): ?><div class="notice notice-error"><p><b>Datenbankfehler:</b> <?= esc_html($err) ?></p></div><?php endif; ?>

    <div class="card" style="max-width:900px">
      <h2>1. Seiten einbinden</h2>
      <p>Zwei Bereiche mit je einer eigenen Seite. Konten und Backend sind gemeinsam. Alle Shortcodes der Suite mit Kopier-Knopf finden Sie auch unter <a href="<?= esc_url(admin_url('admin.php?page=ldm#ldm-shortcodes')) ?>">Ledermair › Übersicht</a>.</p>
      <table class="widefat striped" style="margin:8px 0 12px">
        <thead><tr><th>Bereich</th><th>Shortcode</th><th>Wer trägt Angebote ein?</th></tr></thead>
        <tbody>
          <tr><td><b>Ausflugsziele</b></td><td><code>[ledermair_ausflugsziele]</code></td><td>Partner registrieren sich selbst („Partner werden“), Ledermair gibt frei</td></tr>
          <tr><td><b>Firmen-Incentives</b></td><td><code>[ledermair_ausflugsziele bereich="incentives"]</code></td><td>wie Ausflugsziele</td></tr>
        </tbody></table>
      <p>Optional: <code>logo="1"</code> zeigt das Ledermair-Logo der App, <code>footer="1"</code> eine Fußzeile mit Hotline, <code>theme="auto"</code> erlaubt den dunklen Modus. Pro Seite kann die App nur einmal eingebunden werden. Tirol erFAHREN ist ab Version 4.0 wieder ein eigenes Plugin (Shortcode <code>[tirol_erfahren]</code>).</p>
      <?php if ($pages): ?><p><b>Seiten mit dem Plugin:</b> <?php foreach ($pages as $pg): ?><a href="<?= esc_url(get_edit_post_link($pg->ID)) ?>"><?= esc_html($pg->post_title) ?></a> (<?= esc_html(get_post_status($pg)) ?>) &nbsp; <?php endforeach; ?></p><?php endif; ?>
      <?php if ($url): ?><p>Adresse für Links in E-Mails: <a href="<?= esc_url($url) ?>" target="_blank"><?= esc_html($url) ?></a></p><?php endif; ?>
      <?php $btn('ausflugsziele', 'Seite „Ausflugsziele“ anlegen'); $btn('incentives', 'Seite „Firmen-Incentives“ anlegen'); ?>
      <p class="description">Die Seiten werden als Entwurf angelegt.</p>
    </div>

    <div class="card" style="max-width:900px">
      <h2>2. Backend &amp; Konten</h2>
      <p><b>Das Ledermair-Team arbeitet hier im WordPress-Admin</b> unter <a href="<?= esc_url(admin_url('admin.php?page=lma-angebote')) ?>">Ledermair Ausflüge</a> – mit dem normalen WordPress-Login. WordPress-Administratoren haben alle Rechte. Redakteure und die Rolle „Ledermair Team“ sehen Angebote und Anfragen.</p>
      <p>Partner (Ausflugsziele) und Kunden haben weiterhin ein eigenes App-Konto und werden keine WordPress-Benutzer. Diese Konten verwalten Sie unter <a href="<?= esc_url(admin_url('admin.php?page=lma-benutzer')) ?>">App-Konten</a>.</p>
    </div>

    <div class="card" style="max-width:900px">
      <h2>3. Busse, Preise, Routing</h2>
      <?php if (core_ok()): ?>
      <p>Busse und Preise kommen aus dem <b>Ledermair Suite Core</b> und werden nur dort gepflegt:</p>
      <ul style="list-style:disc;margin-left:20px">
        <li><a href="<?= esc_url(admin_url('admin.php?page=ldm-bustypen')) ?>">Bustypen</a> – Sitzplätze, Fotos, Preise; Häkchen „Ausflugsziele &amp; Incentives“ setzen.</li>
        <li><a href="<?= esc_url(admin_url('admin.php?page=ldm-kalkulation')) ?>">Kalkulationssätze</a> – Betriebshof, USt., Zeiten, Zuschläge, Lenkzeiten, Maut.</li>
        <li><a href="<?= esc_url(admin_url('admin.php?page=ldm-einstellungen')) ?>">Einstellungen</a> – OpenRouteService-Schlüssel.</li>
      </ul>
      <?php else: ?><p style="color:#b42318"><b>Der „Ledermair Suite Core“ ab Version 0.3 ist nicht aktiv.</b> Ohne Core zeigt der Rechner keine Preise; Anfragen sind weiter möglich.</p><?php endif; ?>
      <?php if ($stats): ?><p><?php foreach ($stats as $k => $v): ?><?= esc_html($k) ?>: <b><?= esc_html($v) ?></b> &nbsp; <?php endforeach; ?></p><?php endif; ?>
    </div>

    <div class="card" style="max-width:900px">
      <h2>Daten</h2>
      <p>Die Daten liegen in eigenen Tabellen der WordPress-Datenbank (<code><?= esc_html(table_prefix()) ?>…</code>), Bilder unter <code>wp-content/uploads/ledermair-ausflugsziele</code>. Deaktivieren des Plugins löscht nichts.</p>
      <form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>"><input type="hidden" name="action" value="lma_options"><?php wp_nonce_field('lma_options'); ?>
        <label><input type="checkbox" name="delete" value="1" <?php checked((int)get_option('lma_delete_on_uninstall', 0), 1); ?>> Beim <b>Löschen</b> des Plugins alle Daten (Ausflugsziele, Incentives, Anfragen, Konten, Bilder) entfernen</label>
        <p><?php submit_button('Speichern', 'secondary', 'submit', false); ?></p></form>
    </div>
  </div>
  <?php
}
