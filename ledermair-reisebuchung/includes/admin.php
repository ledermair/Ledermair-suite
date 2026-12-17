<?php
declare(strict_types=1);
/**
 * WordPress-Admin: Die komplette Verwaltung (Buchungen, Reisen, Sitzpläne, Busse, Kategorien & Orte, Codes, E-Mail-Texte, Einstellungen)
 * läuft als Menü „Reisebuchung“ im WordPress-Admin. Anmeldung und Rechte kommen von WordPress (Recht „lmr_manage“).
 * Dazu die Seite „Einrichtung“ (nur Administratoren): Shortcode-Seite, Berechtigungen, ggf. alte Testdaten entfernen, Datenoption.
 */
namespace Ledermair\Reisen;

if (!defined('ABSPATH')) exit;

const ADMIN_PAGES = [
  'lmr-reisen'          => ['bookings', 'Buchungen'],
  'lmr-reisen-trips'    => ['trips', 'Reisen'],
  'lmr-reisen-new'      => ['trip/neu', 'Neue Reise'],
  'lmr-reisen-seats'    => ['seats', 'Sitzbelegung'],
  'lmr-reisen-buses'    => ['buses', 'Busse'],
  'lmr-reisen-master'   => ['master', 'Kategorien & Orte'],
  'lmr-reisen-codes'    => ['codes', 'Codes & Gutscheine'],
  'lmr-reisen-mails'    => ['mails', 'E-Mail-Texte'],
  'lmr-reisen-settings' => ['settings', 'Einstellungen'],
];
const SETUP_SLUG = 'ledermair-reisebuchung';

/**
 * Seiten im Menü. Was zentral im Core gepflegt wird, erscheint nicht doppelt:
 * Busse nach der Umstellung auf Core-Fahrzeuge (Ledermair › Fahrzeuge), E-Mail-Texte ab Core-API 5 (Ledermair › E-Mail),
 * Codes & Gutscheine ab Core-API 7 (Ledermair › Rabattcodes). Die Seiten bleiben über ihre Adresse erreichbar.
 */
function admin_pages(): array {
  $p = ADMIN_PAGES;
  if (core_modus()) unset($p['lmr-reisen-buses']);
  if (core_mail()) unset($p['lmr-reisen-mails']);
  if (function_exists(__NAMESPACE__ . '\\core_rabatt') && core_rabatt()) unset($p['lmr-reisen-codes']);
  return $p;
}

add_action('admin_menu', function () {
  $cap = current_user_can('lmr_manage') ? 'lmr_manage' : 'manage_options';
  add_menu_page('Reisebuchung', 'Reisebuchung', $cap, 'lmr-reisen', __NAMESPACE__ . '\\app_page', 'dashicons-tickets-alt', 26);
  foreach (ADMIN_PAGES as $slug => [$tab, $label]) add_submenu_page(isset(admin_pages()[$slug]) ? 'lmr-reisen' : '', $label . ' – Reisebuchung', $label, $cap, $slug, __NAMESPACE__ . '\\app_page');
  add_submenu_page('lmr-reisen', 'Einrichtung – Reisebuchung', 'Einrichtung', 'manage_options', SETUP_SLUG, __NAMESPACE__ . '\\setup_page');
});
add_filter('plugin_action_links_' . plugin_basename(LMR_FILE), function ($links) {
  array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=' . SETUP_SLUG)) . '">Einrichten</a>', '<a href="' . esc_url(admin_url('admin.php?page=lmr-reisen-trips')) . '">Reisen</a>');
  return $links;
});

/* App im WordPress-Admin */
add_action('admin_enqueue_scripts', function () {
  $page = (string)($_GET['page'] ?? '');
  if (!isset(ADMIN_PAGES[$page])) return;
  wp_enqueue_style('lmr-app', LMR_URL . 'assets/app.css', [], asset_ver('app.css'));
  // ab Core 0.6 zeigt der Core die Reiter der Reisebuchung über der Seite – die eigenen Reiter der App ausblenden
  wp_add_inline_style('lmr-app', 'body.ldm-modul-reiter nav.tabs[aria-label="Bereiche"]{display:none!important}');
  $bild = wp_script_is('ldm-bildbearbeitung', 'registered'); // ab 2.6.0: Bildbearbeitung aus dem Core
  if ($bild) wp_enqueue_style('ldm-bildbearbeitung');
  wp_enqueue_script('lmr-app', LMR_URL . 'assets/app.js', $bild ? ['ldm-bildbearbeitung'] : [], asset_ver('app.js'), true);
  $pages = []; foreach (admin_pages() as $slug => [$tab]) $pages[explode('/', $tab)[0]] = $pages[explode('/', $tab)[0]] ?? admin_url('admin.php?page=' . $slug);
  wp_add_inline_script('lmr-app', app_config(['wpadmin' => true, 'start' => ADMIN_PAGES[$page][0], 'pages' => $pages, 'rabattZentral' => core_rabatt() ? admin_url('admin.php?page=ldm-rabatte&modul=rb') : '']), 'before');
});
function app_page(): void {
  if (!can_manage()) wp_die('Keine Berechtigung für die Reisebuchung.');
  try { if (!is_installed()) wp_install(); } catch (\Throwable $e) { echo '<div class="notice notice-error"><p><b>Datenbankfehler:</b> ' . esc_html($e->getMessage()) . '</p></div>'; return; }
  ?>
  <style>
    .lmr-wpadmin{margin:16px 20px 0 2px}
    .lmr-wpadmin #lmr-app{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:20px 24px 28px;max-width:1500px}
    @media (max-width:782px){.lmr-wpadmin{margin:10px 10px 0 0}.lmr-wpadmin #lmr-app{padding:14px}}
  </style>
  <div class="wrap lmr-wpadmin"><h1 class="screen-reader-text">Reisebuchung</h1><div id="lmr-app" data-theme="light" data-wpadmin="1"><div data-lmr-view><p>Laden …</p></div></div></div>
  <?php
}

/* Einrichtung */
function admin_back(string $msg, string $type = 'success'): void {
  wp_safe_redirect(add_query_arg(['page' => SETUP_SLUG, 'lmr_msg' => rawurlencode($msg), 'lmr_type' => $type], admin_url('admin.php'))); exit;
}
add_action('admin_post_lmr_create_page', function () {
  if (!current_user_can('manage_options')) wp_die('Keine Berechtigung.');
  check_admin_referer('lmr_create_page');
  $id = wp_insert_post(['post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Unsere Reisen', 'post_content' => '<!-- wp:shortcode -->[ledermair_reisen spalten="3"]<!-- /wp:shortcode -->']);
  if (is_wp_error($id) || !$id) admin_back('Die Seite konnte nicht angelegt werden.', 'error');
  wp_safe_redirect(get_edit_post_link($id, 'url')); exit;
});
add_action('admin_post_lmr_demo', function () {
  if (!current_user_can('manage_options')) wp_die('Keine Berechtigung.');
  check_admin_referer('lmr_demo');
  try {
    $r = demo_remove(); admin_back("Testdaten entfernt: {$r['trips']} Reisen, {$r['bookings']} Buchungen, {$r['codes']} Codes.");
  } catch (\Throwable $e) { admin_back('Fehler: ' . $e->getMessage(), 'error'); }
});
add_action('admin_post_lmr_core', function () {
  if (!current_user_can('manage_options')) wp_die('Keine Berechtigung.');
  check_admin_referer('lmr_core');
  try {
    if (!empty($_POST['zurueck'])) {
      $r = zuruecknehmen();
      admin_back('Zurückgestellt: Die Reisebuchung arbeitet wieder mit ihren eigenen Bussen und Stammdaten.' . ($r['ohne_bus'] ? " Achtung: {$r['ohne_bus']} neue Reise(n) haben jetzt keinen Bus – bitte bei diesen Reisen einen Bus wählen." : ''));
    }
    $r = umstellen();
    admin_back("Umgestellt: {$r['reisen']} Reise(n) nutzen jetzt die Fahrzeuge aus „Ledermair › Fahrzeuge“. Firma, Bank und AGB-Links kommen aus „Ledermair › Einstellungen“.");
  } catch (\Throwable $e) { admin_back('Fehler: ' . $e->getMessage(), 'error'); }
});
add_action('admin_post_lmr_options', function () {
  if (!current_user_can('manage_options')) wp_die('Keine Berechtigung.');
  check_admin_referer('lmr_options');
  update_option('lmr_delete_on_uninstall', empty($_POST['delete']) ? 0 : 1, false);
  update_option('lmr_editors', empty($_POST['editors']) ? 0 : 1, false);
  grant_caps(!empty($_POST['editors']));
  admin_back('Gespeichert.');
});

function setup_page(): void {
  $ok = true; $err = ''; $stats = [];
  try {
    if (!is_installed()) wp_install();
    $stats = ['Reisen online' => (int)val("SELECT COUNT(*) FROM {trips} WHERE status='online' AND start_date>=?", [today()]), 'Buchungen gesamt' => (int)val('SELECT COUNT(*) FROM {bookings}'),
      'offene Rechnungen' => (int)val("SELECT COUNT(*) FROM {bookings} WHERE status='open'")];
  } catch (\Throwable $e) { $ok = false; $err = $e->getMessage(); }
  $page = (string)get_option('lmr_page_url', '');
  $pages = get_posts(['post_type' => 'page', 'post_status' => ['publish', 'draft', 'private'], 's' => '[ledermair_reisen', 'numberposts' => 5]);
  $msg = isset($_GET['lmr_msg']) ? sanitize_text_field(wp_unslash($_GET['lmr_msg'])) : ''; $type = ($_GET['lmr_type'] ?? '') === 'error' ? 'error' : 'success';
  $demo = $ok && demo_loaded();
  ?>
  <div class="wrap"><h1>Reisebuchung – Einrichtung <small style="font-weight:400;color:#666">Version <?= esc_html(VERSION) ?></small></h1>
  <?php if ($msg): ?><div class="notice notice-<?= $type ?> is-dismissible"><p><?= esc_html($msg) ?></p></div><?php endif; ?>
  <?php if (!$ok): ?><div class="notice notice-error"><p><b>Datenbankfehler:</b> <?= esc_html($err) ?></p></div><?php endif; ?>
  <div class="card" style="max-width:860px"><h2>1. Seite für die Kunden</h2>
    <p>Den Shortcode <code>[ledermair_reisen]</code> auf einer Seite einfügen (Block „Shortcode“).</p>
    <ul style="list-style:disc;padding-left:20px">
      <li><code>spalten="3"</code> – Anzahl der Reisen nebeneinander: <code>2</code>, <code>3</code> (Standard), <code>4</code> oder <code>auto</code>. Auf Tablet und Handy werden es automatisch weniger.</li>
      <li><code>breite="voll"</code> – nutzt die ganze Bildschirmbreite, auch wenn das Theme nur eine schmale Inhaltsspalte hat.</li>
      <li><code>theme="auto"</code> – dunkler Modus nach Geräte-Einstellung.</li>
    </ul>
    <p>Beispiel: <code>[ledermair_reisen spalten="3" breite="voll"]</code></p>
    <?php if ($pages): ?><p><b>Seiten mit dem Shortcode:</b> <?php foreach ($pages as $p): ?><a href="<?= esc_url(get_edit_post_link($p->ID)) ?>"><?= esc_html($p->post_title) ?></a> (<?= esc_html(get_post_status($p)) ?>) &nbsp; <?php endforeach; ?></p><?php endif; ?>
    <?php if ($page): ?><p>Aktive Seite: <a href="<?= esc_url($page) ?>" target="_blank"><?= esc_html($page) ?></a></p><?php endif; ?>
    <form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>"><input type="hidden" name="action" value="lmr_create_page"><?php wp_nonce_field('lmr_create_page'); submit_button('Seite „Unsere Reisen“ anlegen (Entwurf)', 'secondary', 'submit', false); ?></form></div>
  <div class="card" style="max-width:860px"><h2>2. Verwaltung und Berechtigungen</h2>
    <p>Reisen, Buchungen, Busse, Codes, E-Mail-Texte und Einstellungen pflegen Sie hier im WordPress-Admin im Menü <b>Reisebuchung</b>. Es gibt keine eigenen Zugänge – berechtigt sind <b>Administratoren</b><?= get_option('lmr_editors', 1) ? ' und <b>Redakteure</b>' : '' ?>.</p>
    <p><a class="button button-primary" href="<?= esc_url(admin_url('admin.php?page=lmr-reisen-trips')) ?>">Zu den Reisen</a> <a class="button" href="<?= esc_url(admin_url('admin.php?page=lmr-reisen-settings')) ?>">Einstellungen (Bank, E-Mail, PayPal)</a></p>
    <?php if ($stats): ?><p><?php foreach ($stats as $k => $v): ?><?= esc_html($k) ?>: <b><?= (int)$v ?></b> &nbsp; <?php endforeach; ?></p><?php endif; ?></div>
  <?php if ($ok) umstellung_karte(); ?>
  <?php if ($demo): // ab 2.5.0 keine Beispieldaten mehr – nur noch alte Testdaten entfernen ?>
  <div class="card" style="max-width:860px"><h2>Alte Testdaten</h2>
    <p>Hier sind noch Testdaten aus einer früheren Version geladen (Beispielreisen, Testbuchungen, Beispiel-Codes). Vor dem Start mit echten Kunden bitte entfernen – eigene Reisen, Buchungen, Busse, Kategorien und Texte bleiben erhalten.</p>
    <form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>" onsubmit="return confirm('Alle Beispielreisen mit ihren Testbuchungen und die Beispiel-Codes endgültig löschen?');"><input type="hidden" name="action" value="lmr_demo"><?php wp_nonce_field('lmr_demo'); ?>
      <?php submit_button('Testdaten entfernen', 'delete', 'submit', false); ?></form></div>
  <?php endif; ?>
  <div class="card" style="max-width:860px"><h2>Optionen</h2>
    <form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>"><input type="hidden" name="action" value="lmr_options"><?php wp_nonce_field('lmr_options'); ?>
      <p><label><input type="checkbox" name="editors" value="1" <?php checked((int)get_option('lmr_editors', 1), 1); ?>> Auch <b>Redakteure</b> dürfen die Reisebuchung verwalten</label></p>
      <p><label><input type="checkbox" name="delete" value="1" <?php checked((int)get_option('lmr_delete_on_uninstall', 0), 1); ?>> Beim <b>Löschen</b> des Plugins alle Daten (Reisen, Buchungen, Codes, Bilder) entfernen</label></p>
      <p class="description">Daten liegen in eigenen Tabellen (<code><?= esc_html(t('')) ?>…</code>), Bilder unter <code>wp-content/uploads/ledermair-reisebuchung</code>. Deaktivieren löscht nichts.</p>
      <p><?php submit_button('Speichern', 'secondary', 'submit', false); ?></p></form></div>
  </div>
  <?php
}

/**
 * Hinweis (ab 2.4.0): Die Zuordnung unter Ledermair › Import allein schaltet nicht um. Solange die Reisebuchung noch
 * ihre eigenen Busse nutzt, erscheint auf ihren Seiten und auf Ledermair › Import/Fahrzeuge ein Hinweis – mit dem
 * Knopf zum Umstellen, sobald alles bereit ist.
 */
add_action('admin_notices', function () {
  if (!core_ok() || core_modus() || !current_user_can('manage_options')) return;
  $page = (string)($_GET['page'] ?? '');
  if (!isset(ADMIN_PAGES[$page]) && !in_array($page, ['ldm-import', 'ldm-fahrzeuge'], true)) return;
  try { $p = umstellung_pruefen(); } catch (\Throwable $e) { return; }
  $zugeordnet = count(array_filter($p['busse'], fn($b) => $b['fahrzeug']));
  if (!$zugeordnet) return; // noch nichts zugeordnet: Umstellung ist (noch) kein Thema
  $details = admin_url('admin.php?page=' . SETUP_SLUG . '#lmr-umstellung');
  echo '<div class="notice notice-warning"><p><b>Reisebuchung nutzt noch ihre eigenen Busse.</b> Die Zuordnung unter Ledermair › Import allein schaltet nicht um – erst nach der Umstellung kommen Busse und Sitzpläne aus Ledermair › Fahrzeuge.</p>';
  if ($p['bereit']) {
    $anders = array_column(array_filter($p['einstellungen'], fn($e) => $e['status'] === 'anders'), 'label');
    if ($anders) echo '<p>Achtung: <b>' . esc_html(implode(', ', $anders)) . '</b> ' . (count($anders) > 1 ? 'weichen' : 'weicht') . ' im Core von der Reisebuchung ab. Nach der Umstellung gelten die Werte aus <a href="' . esc_url(admin_url('admin.php?page=ldm-einstellungen')) . '">Ledermair › Einstellungen</a>.</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'Reisebuchung jetzt auf die Fahrzeuge aus Ledermair › Fahrzeuge umstellen? Das lässt sich unter Einrichtung jederzeit zurücknehmen.\');" style="margin:0 0 8px">'
      . '<input type="hidden" name="action" value="lmr_core">' . wp_nonce_field('lmr_core', '_wpnonce', true, false)
      . '<button type="submit" class="button button-primary">Jetzt auf Core-Fahrzeuge umstellen</button> <a class="button" href="' . esc_url($details) . '">Erst Details prüfen</a></form>';
  } else {
    $offen = []; foreach ($p['busse'] as $b) if ($b['probleme']) $offen[] = $b['name'];
    $leer = array_column(array_filter($p['einstellungen'], fn($e) => $e['status'] === 'fehlt'), 'label');
    $gruende = [];
    if ($offen) $gruende[] = 'noch nicht zugeordnet bzw. nicht passend: ' . implode(', ', $offen);
    if ($leer) $gruende[] = 'im Core noch leer: ' . implode(', ', $leer);
    echo '<p>Umstellen ist noch nicht möglich – ' . esc_html(implode('; ', array_merge($gruende, $p['hinweise']))) . '. <a href="' . esc_url($details) . '">Zur Prüfliste</a></p>';
  }
  echo '</div>';
});

/* Umstellung auf Ledermair Suite Core */
function umstellung_karte(): void {
  $aktiv = core_modus();
  $p = umstellung_pruefen();
  ?>
  <div class="card" id="lmr-umstellung" style="max-width:860px"><h2>3. Ledermair Suite Core: Busse und Stammdaten</h2>
  <?php if ($aktiv): ?>
    <p><span class="dashicons dashicons-yes-alt" style="color:#00a32a"></span> <b>Umgestellt.</b> Die Busse kommen aus <a href="<?= esc_url(admin_url('admin.php?page=ldm-fahrzeuge')) ?>">Ledermair › Fahrzeuge</a>, Firma, Telefon, Bankverbindung und AGB-/Datenschutz-Links aus <a href="<?= esc_url(admin_url('admin.php?page=ldm-einstellungen')) ?>">Ledermair › Einstellungen</a>.</p>
    <form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>" onsubmit="return confirm('Wirklich zurück auf die eigenen Busse der Reisebuchung? Änderungen an Fahrzeugen im Core gelten dann nicht mehr für die Reisebuchung.');"><input type="hidden" name="action" value="lmr_core"><input type="hidden" name="zurueck" value="1"><?php wp_nonce_field('lmr_core'); submit_button('Zurückstellen (eigene Busse)', 'secondary', 'submit', false); ?></form>
  <?php else: ?>
    <p>Mit der Umstellung nutzt die Reisebuchung die zentral gepflegten <b>Fahrzeuge mit Sitzplan</b> und die <b>Stammdaten</b> (Firma, Telefon, Bank, AGB/Datenschutz) aus dem Core. Bis dahin arbeitet sie unverändert mit ihren eigenen Daten. Die Umstellung lässt sich jederzeit zurücknehmen; die bisherigen Busse bleiben gespeichert.</p>
    <?php foreach ($p['hinweise'] as $h): ?><p style="color:#b32d2e"><?= esc_html($h) ?></p><?php endforeach; ?>
    <h3>Busse → Fahrzeuge</h3>
    <table class="widefat striped"><thead><tr><th>Bus der Reisebuchung</th><th>Reisen</th><th>Core-Fahrzeug</th><th>Prüfung</th></tr></thead><tbody>
    <?php foreach ($p['busse'] as $b): ?>
      <tr><td><?= esc_html($b['name']) ?></td><td><?= (int)$b['reisen'] ?></td>
        <td><?= $b['fahrzeug'] ? esc_html($b['fahrzeug']['name']) . ' <span style="color:#646970">(Nr. ' . (int)$b['fahrzeug']['id'] . ')</span>' : '–' ?></td>
        <td><?php if ($b['probleme']): ?><span style="color:#b32d2e"><?= esc_html(implode(' ', $b['probleme'])) ?></span>
          <?php elseif ($b['fahrzeug']): ?><span style="color:#007017">✓ <?= $b['gleich'] ? 'Sitzplan identisch' : 'Sitzplan geändert, gebuchte Plätze passen' ?></span>
          <?php else: ?><span style="color:#646970">nicht verwendet</span><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <p class="description">Zuordnen unter <a href="<?= esc_url(admin_url('admin.php?page=ldm-import')) ?>">Ledermair › Import</a> (Schritt 2).</p>
    <h3>Stammdaten</h3>
    <table class="widefat striped"><thead><tr><th>Angabe</th><th>bisher (Reisebuchung)</th><th>künftig (Ledermair › Einstellungen)</th><th></th></tr></thead><tbody>
    <?php foreach ($p['einstellungen'] as $e): ?>
      <tr><td><?= esc_html($e['label']) ?></td><td><?= esc_html($e['alt']) ?></td><td><?= esc_html($e['neu']) ?></td>
        <td><?= ['ok' => '<span style="color:#007017">✓</span>', 'anders' => '<span style="color:#996800">weicht ab – bitte prüfen</span>', 'fehlt' => '<span style="color:#b32d2e">im Core noch leer</span>'][$e['status']] ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <p class="description">Eintragen unter <a href="<?= esc_url(admin_url('admin.php?page=ldm-einstellungen')) ?>">Ledermair › Einstellungen</a>.</p>
    <form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>"><input type="hidden" name="action" value="lmr_core"><?php wp_nonce_field('lmr_core'); ?>
      <p><?php submit_button('Jetzt auf Core-Fahrzeuge umstellen', 'primary', 'submit', false, $p['bereit'] ? [] : ['disabled' => 'disabled']); ?>
      <?php if (!$p['bereit']): ?><span style="margin-left:8px;color:#646970">Erst möglich, wenn alle rot markierten Punkte erledigt sind.</span><?php endif; ?></p></form>
  <?php endif; ?>
  </div>
  <?php
}
