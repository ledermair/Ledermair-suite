<?php
declare(strict_types=1);
namespace Ledermair\TirolErfahren;

use PDO; use PDOStatement; use PDOException; use RuntimeException; use Throwable;

if (!defined('ABSPATH')) exit;
/**
 * JSON-API. Aufruf: api.php?r=<route>. Alle schreibenden Aufrufe brauchen POST + Header X-CSRF-Token.
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/schule.php';

function api_dispatch(): void {
  if (!is_installed()) json_error('Das Plugin ist noch nicht eingerichtet. Bitte im WordPress-Admin unter „Tirol erFAHREN“ prüfen.', 503);
  start_session();
  $r = preg_replace('/[^a-z0-9\/\-]/', '', strtolower((string)($_GET['r'] ?? '')));
  $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
  if ($method === 'POST') {
    $tok = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
    if (!hash_equals(csrf_token(), (string)$tok)) json_error('Sitzung abgelaufen. Bitte Seite neu laden.', 419);
  }
  $routes = [
    'GET config' => 'h_config',
    'POST auth/login' => 'h_login', 'POST auth/logout' => 'h_logout', 'POST auth/register' => 'h_register',
    'POST auth/forgot' => 'h_forgot', 'POST auth/reset' => 'h_reset', 'POST auth/profile' => 'h_profile',
    'GET partners' => 'h_partners', 'GET partner' => 'h_partner', 'POST partner/save' => 'h_partner_save',
    'POST partner/status' => 'h_partner_status', 'POST partner/delete' => 'h_partner_delete', 'POST partners/import' => 'h_partner_import', 'POST partners/import-photos' => 'h_partner_import_photos', 'POST upload' => 'h_upload',
    'GET geo/search' => 'h_geo_search', 'POST route' => 'h_route', 'POST matrix' => 'h_matrix',
    'POST discount/check' => 'h_discount_check',
    'POST inquiry' => 'h_inquiry_create', 'GET inquiries' => 'h_inquiries', 'POST inquiry/status' => 'h_inquiry_status', 'POST inquiry/resend' => 'h_inquiry_resend', 'POST inquiry/delete' => 'h_inquiry_delete',
    'POST tariffs/save' => 'h_tariffs_save', 'POST wko/save' => 'h_wko_save', 'POST schule/preis' => 'h_schule_preis', 'POST schule/preise' => 'h_schule_preise',
    'GET discounts' => 'h_discounts', 'POST discounts/save' => 'h_discounts_save',
    'GET users' => 'h_users', 'POST user/save' => 'h_user_save', 'POST user/delete' => 'h_user_delete',
    'GET roles' => 'h_roles', 'POST role/save' => 'h_role_save', 'POST role/delete' => 'h_role_delete',
    'GET settings' => 'h_settings', 'POST settings/save' => 'h_settings_save', 'POST settings/test-mail' => 'h_test_mail',
  ];
  $h = $routes["$method $r"] ?? null;
  if (!$h) json_error('Unbekannte Anfrage.', 404);
  $h = __NAMESPACE__ . '\\' . $h;
  try { $h(); }
  catch (PDOException $e) { error_log('[ledermair] ' . $e->getMessage()); json_error('Datenbankfehler. Bitte später erneut versuchen.', 500); }
}

/* ---------- Hilfen ---------- */
function user_public(?array $u): ?array {
  if (!$u) return null;
  return ['id' => (int)$u['id'], 'email' => $u['email'], 'name' => $u['name'], 'org' => $u['org'], 'phone' => $u['phone'], 'role' => $u['role_name'], 'roleSlug' => $u['role_slug'], 'perms' => $u['perms'], 'wp' => !empty($u['wp'])];
}
function tarif(): array { $t = json_decode((string)setting('tarif', ''), true); return is_array($t) ? $t : []; }
function upload_url(?string $f): ?string { return $f ? upload_base_url() . $f : null; }
function valid_upload(?string $f): ?string {
  if (!$f || !preg_match('#^(photo|logo|bus)/[a-f0-9]{24}\.(jpg|png)$#', $f)) return null;
  return is_file(upload_dir() . '/' . $f) ? $f : null;
}
function rate_limited(string $kind, int $max, int $minutes): bool {
  $n = (int)q("SELECT COUNT(*) c FROM login_attempts WHERE ip=? AND email=? AND created_at > (NOW() - INTERVAL $minutes MINUTE)", [client_ip(), $kind])->fetch()['c'];
  return $n >= $max;
}
function note_attempt(string $kind): void { q('INSERT INTO login_attempts (ip,email) VALUES (?,?)', [client_ip(), $kind]); }

/* ---------- Konfiguration für das Frontend ---------- */
function h_config(): void {
  $roles = q('SELECT slug,name FROM roles WHERE registrable=1 ORDER BY id')->fetchAll();
  json_out([
    'ok' => true, 'csrf' => csrf_token(), 'user' => user_public(current_user()),
    'tarif' => public_tarif(), 'ors' => core_ok(), 'core' => core_ok(),
    'wpLogin' => wp_login_url(app_link('#backend')), 'adminUrl' => admin_url(), 'wpLogout' => wp_logout_url(app_link('#touren')),
    'siteName' => setting('site_name', 'Tirol erFAHREN – Ledermair Reisen'),
    'registrable' => $roles, 'perms' => PERMS, 'version' => APP_VERSION,
    'mode' => app_mode(), 'wp' => true, 'wko' => app_mode() === 'schule' ? wko_tarif() : null,
    // ab 2.6.0 aus dem Core: Kontakt, Datenschutz-Link, Stornobedingung
    'kontakt' => kontakt(), 'datenschutz' => datenschutz()['url'], 'storno' => storno_text(),
  ]);
}

/* ---------- Tirol erFAHREN: WKO-Preistabelle (Schuljahr 2026/27) ---------- */
const WKO_DEFAULT = [
  'schuljahr' => '2026/27', 'hauptsaison' => [4, 5, 6, 7, 8, 9], 'foerderung' => 50, 'guideMax' => 25, 'maxSitze' => 78,
  'leerVerrechnen' => true, 'maxEinsatz' => 12, 'vorlaufTage' => 21,
  'baender' => [
    ['bis' => 38, 'ns' => ['h' => 71, 'km' => 1.8], 'hs' => ['h' => 76, 'km' => 1.9]],
    ['bis' => 50, 'ns' => ['h' => 76, 'km' => 1.9], 'hs' => ['h' => 81, 'km' => 2.0]],
    ['bis' => 58, 'ns' => ['h' => 81, 'km' => 2.0], 'hs' => ['h' => 86, 'km' => 2.2]],
    ['bis' => 999, 'ns' => ['h' => 86, 'km' => 2.7], 'hs' => ['h' => 92, 'km' => 2.8]],
  ],
  'min' => ['ns' => 600, 'hs' => 660],
  'guide' => ['1' => [130, 140], '2' => [160, 170], '3' => [185, 195], 'halb' => [230, 250], 'tag' => [320, 350], 'plus' => [30, 40]],
  'links' => ['antrag' => 'https://forms.office.com/e/4Hxwc2qUHF', 'richtlinie' => 'https://www.wko.at/tirol/transport-verkehr/autobus-luftfahrt-schifffahrtunternehmungen/foerderrichtlinie-2026-2027.pdf',
    'info' => 'https://www.wko.at/tirol/transport-verkehr/autobus-luftfahrt-schifffahrtunternehmungen/tirol-erfahren'],
];
function wko_tarif(): array {
  $s = json_decode((string)setting('wko_tarif', ''), true);
  $w = is_array($s) ? array_replace(WKO_DEFAULT, $s) : WKO_DEFAULT;
  unset($w['leerFoerderbar']); // ab 2.0: Anfahrt und Maut sind nie förderbar (Entscheidung 8/9)
  return $w;
}
function h_wko_save(): void {
  require_perm('tariffs.manage'); $in = (array)(input()['wko'] ?? []);
  $n = fn($v, $min = 0, $max = 100000) => is_numeric($v) ? max($min, min($max, round((float)$v, 2))) : null;
  $o = WKO_DEFAULT;
  $o['schuljahr'] = mb_substr(trim((string)($in['schuljahr'] ?? $o['schuljahr'])), 0, 20);
  foreach (['foerderung' => [0, 100], 'guideMax' => [1, 200], 'maxSitze' => [10, 120], 'maxEinsatz' => [1, 24], 'vorlaufTage' => [0, 120]] as $k => [$a, $b]) { $v = $n($in[$k] ?? null, $a, $b); if ($v !== null) $o[$k] = $v; }
  $o['leerVerrechnen'] = !empty($in['leerVerrechnen']);
  $hs = array_values(array_unique(array_filter(array_map('intval', (array)($in['hauptsaison'] ?? [])), fn($m) => $m >= 1 && $m <= 12))); if ($hs) $o['hauptsaison'] = $hs;
  $b = [];
  foreach (array_slice((array)($in['baender'] ?? []), 0, 8) as $x) {
    $bis = (int)($x['bis'] ?? 0); if ($bis < 1) continue;
    $b[] = ['bis' => $bis, 'ns' => ['h' => $n($x['ns']['h'] ?? 0) ?? 0, 'km' => $n($x['ns']['km'] ?? 0) ?? 0], 'hs' => ['h' => $n($x['hs']['h'] ?? 0) ?? 0, 'km' => $n($x['hs']['km'] ?? 0) ?? 0]];
  }
  if ($b) { usort($b, fn($p, $q) => $p['bis'] <=> $q['bis']); $o['baender'] = $b; }
  foreach (['ns', 'hs'] as $s) { $v = $n($in['min'][$s] ?? null); if ($v !== null) $o['min'][$s] = $v; }
  foreach (array_keys(WKO_DEFAULT['guide']) as $g) { foreach ([0, 1] as $i) { $v = $n($in['guide'][$g][$i] ?? null); if ($v !== null) $o['guide'][$g][$i] = $v; } }
  foreach (['antrag', 'richtlinie', 'info'] as $l) { $u = https_url($in['links'][$l] ?? ''); if ($u) $o['links'][$l] = $u; }
  set_setting('wko_tarif', json_encode($o, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
  json_out(['ok' => true, 'wko' => $o]);
}

/* ---------- Anmeldung ---------- */
function h_login(): void {
  $in = input();
  if (rate_limited('login-fail', 8, 15)) json_error('Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.', 429);
  $u = q('SELECT * FROM users WHERE email=?', [mb_strtolower(str_in($in, 'email', 190))])->fetch();
  if (!$u || !password_verify((string)($in['password'] ?? ''), $u['pass_hash'])) { note_attempt('login-fail'); json_error('E-Mail oder Passwort ist falsch.', 401); }
  if ((int)$u['active'] !== 1) json_error('Dieses Konto ist deaktiviert. Bitte kontaktieren Sie Ledermair Reisen.', 403);
  if (in_array('backend', role_perms((int)$u['role_id']), true)) json_error('Das Ledermair-Team meldet sich ab Version 2.0 mit dem WordPress-Login an.', 403, ['wpLogin' => wp_login_url(app_link('#backend'))]);
  if (password_needs_rehash($u['pass_hash'], PASSWORD_DEFAULT)) q('UPDATE users SET pass_hash=? WHERE id=?', [password_hash((string)$in['password'], PASSWORD_DEFAULT), $u['id']]);
  session_regenerate_id(true);
  $_SESSION['lte_uid'] = (int)$u['id'];
  q('UPDATE users SET last_login=NOW() WHERE id=?', [$u['id']]);
  json_out(['ok' => true, 'user' => user_public(current_user()), 'csrf' => csrf_token()]);
}
function h_logout(): void { unset($_SESSION['lte_uid']); // Team-Konten (WordPress-Login) melden sich über WordPress ab
 session_regenerate_id(true); $_SESSION['lte_csrf'] = bin2hex(random_bytes(32)); json_out(['ok' => true, 'csrf' => $_SESSION['lte_csrf']]); }

function valid_password(string $p): ?string { return mb_strlen($p) < 8 ? 'Das Passwort muss mindestens 8 Zeichen lang sein.' : null; }

function h_register(): void {
  $in = input();
  if (rate_limited('register', 10, 60)) json_error('Zu viele Registrierungen von dieser Adresse. Bitte später erneut versuchen.', 429);
  $email = mb_strtolower(str_in($in, 'email', 190)); $pass = (string)($in['password'] ?? '');
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_error('Bitte eine gültige E-Mail-Adresse angeben.');
  if ($e = valid_password($pass)) json_error($e);
  $name = str_in($in, 'name', 150); if ($name === '') json_error('Bitte Ihren Namen angeben.');
  if (empty($in['datenschutz'])) json_error('Bitte der Datenschutzerklärung zustimmen.');
  $role = q('SELECT id FROM roles WHERE slug=? AND registrable=1', [str_in($in, 'role', 50)])->fetch();
  if (!$role) json_error('Bitte auswählen, ob Sie Kunde oder Ausflugsziel sind.');
  if (q('SELECT id FROM users WHERE email=?', [$email])->fetch()) json_error('Für diese E-Mail-Adresse gibt es bereits ein Konto. Bitte anmelden oder Passwort zurücksetzen.');
  note_attempt('register');
  q('INSERT INTO users (email,pass_hash,name,org,phone,role_id) VALUES (?,?,?,?,?,?)', [$email, password_hash($pass, PASSWORD_DEFAULT), $name, str_in($in, 'org', 150), str_in($in, 'phone', 50), $role['id']]);
  session_regenerate_id(true);
  $_SESSION['lte_uid'] = (int)db()->lastInsertId();
  json_out(['ok' => true, 'user' => user_public(current_user()), 'csrf' => csrf_token()]);
}

function h_forgot(): void {
  $in = input();
  if (rate_limited('forgot', 5, 15)) json_error('Zu viele Anfragen. Bitte in 15 Minuten erneut versuchen.', 429);
  note_attempt('forgot');
  $u = q('SELECT id,name,email FROM users WHERE email=? AND active=1', [mb_strtolower(str_in($in, 'email', 190))])->fetch();
  if ($u) {
    $tok = bin2hex(random_bytes(32));
    q('INSERT INTO password_resets (user_id,token_hash,expires_at) VALUES (?,?,DATE_ADD(NOW(), INTERVAL 1 HOUR))', [$u['id'], hash('sha256', $tok)]);
    $link = app_link('', ['reset' => $tok]);
    $text = "Hallo {$u['name']},\n\nSie haben ein neues Passwort für Ihr Konto bei Tirol erFAHREN – Ledermair Reisen angefordert.\nÜber diesen Link legen Sie es fest (gültig 1 Stunde):\n\n$link\n\nWenn Sie das nicht angefordert haben, ignorieren Sie diese E-Mail einfach.\n\nLedermair Reisen";
    $html = mail_layout('Passwort zurücksetzen', '<p>Hallo ' . htmlspecialchars($u['name']) . ',</p><p>Sie haben ein neues Passwort angefordert. Über diesen Button legen Sie es fest (gültig 1 Stunde):</p><p><a href="' . htmlspecialchars($link) . '" style="display:inline-block;background:#F28D5F;color:#fff;padding:12px 24px;border-radius:50px;text-decoration:none;font-weight:600">Neues Passwort festlegen</a></p><p style="font-size:13px;color:#5a6869">Wenn Sie das nicht angefordert haben, ignorieren Sie diese E-Mail einfach.</p>');
    $res = mail_zentral()
      ? zmail('passwort', (string)$u['email'], ['name' => (string)$u['name'], 'app' => 'Tirol erFAHREN – Ledermair Reisen', 'link' => $link], ['knopf' => mail_knopf($link, 'Neues Passwort festlegen')])
      : mail_send($u['email'], 'Passwort zurücksetzen – Tirol erFAHREN – Ledermair Reisen', $text, $html);
    if (!$res['ok']) error_log('[ledermair] Reset-Mail: ' . $res['error']);
  }
  // Immer gleiche Antwort, damit niemand prüfen kann, welche Adressen registriert sind
  json_out(['ok' => true]);
}

function h_reset(): void {
  $in = input();
  $tok = str_in($in, 'token', 100); $pass = (string)($in['password'] ?? '');
  if ($e = valid_password($pass)) json_error($e);
  $r = q('SELECT * FROM password_resets WHERE token_hash=? AND used=0 AND expires_at > NOW()', [hash('sha256', $tok)])->fetch();
  if (!$r) json_error('Der Link ist ungültig oder abgelaufen. Bitte fordern Sie einen neuen an.');
  q('UPDATE users SET pass_hash=? WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $r['user_id']]);
  q('UPDATE password_resets SET used=1 WHERE user_id=?', [$r['user_id']]);
  session_regenerate_id(true);
  $_SESSION['lte_uid'] = (int)$r['user_id'];
  json_out(['ok' => true, 'user' => user_public(current_user()), 'csrf' => csrf_token()]);
}

function h_profile(): void {
  $u = require_login(); $in = input();
  $name = str_in($in, 'name', 150); if ($name === '') json_error('Bitte Ihren Namen angeben.');
  q('UPDATE users SET name=?,org=?,phone=? WHERE id=?', [$name, str_in($in, 'org', 150), str_in($in, 'phone', 50), $u['id']]);
  if (!empty($in['newPassword'])) {
    $row = q('SELECT pass_hash FROM users WHERE id=?', [$u['id']])->fetch();
    if (!password_verify((string)($in['oldPassword'] ?? ''), $row['pass_hash'])) json_error('Das aktuelle Passwort stimmt nicht.');
    if ($e = valid_password((string)$in['newPassword'])) json_error($e);
    q('UPDATE users SET pass_hash=? WHERE id=?', [password_hash((string)$in['newPassword'], PASSWORD_DEFAULT), $u['id']]);
  }
  json_out(['ok' => true, 'user' => user_public(current_user_fresh())]);
}
function current_user_fresh(): ?array {
  $u = q('SELECT u.id,u.email,u.name,u.org,u.phone,u.role_id,u.active,r.name AS role_name,r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [current_user()['id'] ?? 0])->fetch();
  if (!$u) return null; $u['perms'] = role_perms((int)$u['role_id']); return $u;
}

/* ---------- Ausflugsziele ---------- */
function partner_row(array $p, bool $full): array {
  $d = json_decode($p['data'], true) ?: [];
  if (!$full) unset($d['contact'], $d['intern']);
  $meta = is_array($d['photoMeta'] ?? null) ? $d['photoMeta'] : []; unset($d['photoMeta']);
  $files = array_column(q('SELECT file FROM partner_photos WHERE partner_id=? ORDER BY sort,id', [$p['id']])->fetchAll(), 'file');
  $photos = array_map(__NAMESPACE__ . '\\upload_url', $files);
  $info = array_map(fn($f) => ['url' => upload_url($f)] + (is_array($meta[$f] ?? null) ? $meta[$f] : []), $files);
  return ['id' => (int)$p['id'], 'photoInfo' => $info, 'status' => $p['status'], 'ownerId' => $p['owner_id'] ? (int)$p['owner_id'] : null, 'name' => $p['name'],
    'lat' => $p['lat'] !== null ? (float)$p['lat'] : null, 'lng' => $p['lng'] !== null ? (float)$p['lng'] : null,
    'logo' => upload_url($p['logo']), 'photos' => $photos, 'updatedAt' => $p['updated_at'], 'createdAt' => $p['created_at']] + ['data' => $d];
}
function can_edit_partner(array $p): bool {
  $u = current_user(); if (!$u) return false;
  if (in_array('partners.manage', $u['perms'], true)) return true;
  return in_array('partner.own', $u['perms'], true) && (int)$p['owner_id'] === (int)$u['id'];
}
function h_partners(): void {
  $scope = $_GET['scope'] ?? 'public';
  if ($scope === 'all') { require_perm('partners.manage'); $rows = q('SELECT * FROM partners ORDER BY FIELD(status,"pending","approved","rejected"), name')->fetchAll(); $full = true; }
  elseif ($scope === 'mine') { $u = require_perm('partner.own'); $rows = q('SELECT * FROM partners WHERE owner_id=? ORDER BY name', [$u['id']])->fetchAll(); $full = true; }
  else { $rows = q('SELECT * FROM partners WHERE status="approved" ORDER BY name')->fetchAll(); $full = false; }
  json_out(['ok' => true, 'partners' => array_map(fn($p) => partner_row($p, $full), $rows)]);
}
function h_partner(): void {
  $p = q('SELECT * FROM partners WHERE id=?', [(int)($_GET['id'] ?? 0)])->fetch();
  if (!$p) json_error('Ausflugsziel nicht gefunden.', 404);
  $edit = can_edit_partner($p);
  if ($p['status'] !== 'approved' && !$edit) json_error('Ausflugsziel nicht gefunden.', 404);
  json_out(['ok' => true, 'partner' => partner_row($p, $edit)]);
}
function clean_partner_data(array $d): array {
  $s = fn($k, $n = 255) => mb_substr(trim((string)($d[$k] ?? '')), 0, $n);
  $num = fn($v) => ($v === null || $v === '' || !is_numeric($v)) ? null : (float)$v;
  $pr = is_array($d['prices'] ?? null) ? $d['prices'] : [];
  $h = is_array($d['hours'] ?? null) ? $d['hours'] : [];
  $ct = is_array($d['contact'] ?? null) ? $d['contact'] : [];
  $days = [];
  for ($i = 0; $i < 7; $i++) { $x = $h['days'][$i] ?? []; $days[] = ['open' => !empty($x['open']), 'from' => mb_substr((string)($x['from'] ?? ''), 0, 5), 'to' => mb_substr((string)($x['to'] ?? ''), 0, 5)]; }
  $seasons = [];
  $cleanDays = function ($src) { $o = []; for ($i = 0; $i < 7; $i++) { $x = $src[$i] ?? []; $o[] = ['open' => !empty($x['open']), 'from' => mb_substr((string)($x['from'] ?? ''), 0, 5), 'to' => mb_substr((string)($x['to'] ?? ''), 0, 5)]; } return $o; };
  foreach (array_slice((array)($h['seasons'] ?? []), 0, 6) as $x) {
    $se = ['label' => mb_substr((string)($x['label'] ?? ''), 0, 40), 'from' => preg_match('/^\d\d-\d\d$/', (string)($x['from'] ?? '')) ? $x['from'] : '', 'to' => preg_match('/^\d\d-\d\d$/', (string)($x['to'] ?? '')) ? $x['to'] : ''];
    if (is_array($x['days'] ?? null) && count($x['days']) === 7) $se['days'] = $cleanDays($x['days']);
    if ($se['label'] !== '' || $se['from'] !== '') $seasons[] = $se;
  }
  $themes = array_values(array_intersect(array_keys(INC_THEMES), array_map('strval', (array)($d['themes'] ?? []))));
  return [
    'kind' => in_array($d['kind'] ?? '', ['incentive', 'tour'], true) ? $d['kind'] : 'ziel', 'themes' => $themes,
    'code' => $s('code', 12), 'bezirk' => $s('bezirk', 40), 'guide' => in_array($d['guide'] ?? '', ['1', '2', '3', 'halb', 'tag'], true) ? $d['guide'] : 'halb', 'zusatz' => $s('zusatz', 300), 'dauer' => $num($d['dauer'] ?? null),
    'stops' => array_values(array_filter(array_map(fn($x) => is_array($x) && is_numeric($x['lat'] ?? null) && is_numeric($x['lng'] ?? null) ? ['name' => mb_substr(trim((string)($x['name'] ?? '')), 0, 80), 'lat' => round((float)$x['lat'], 5), 'lng' => round((float)$x['lng'], 5)] : null, array_slice((array)($d['stops'] ?? []), 0, 6)))), 'minGroup' => $num($d['minGroup'] ?? null),
    'setting' => in_array($d['setting'] ?? '', ['indoor', 'outdoor', 'beides'], true) ? $d['setting'] : '', 'leistungen' => $s('leistungen', 2000),
    'cat' => $s('cat', 60), 'short' => $s('short', 140), 'desc' => $s('desc', 5000), 'street' => $s('street', 150), 'zip' => $s('zip', 10), 'town' => $s('town', 100),
    'land' => in_array($d['land'] ?? '', ['AT', 'DE', 'IT'], true) ? $d['land'] : 'AT', 'web' => $s('web', 255), 'video' => $s('video', 255),
    'busParking' => !empty($d['busParking']), 'parkFee' => $num($d['parkFee'] ?? null), 'parkNote' => $s('parkNote', 200), 'accessible' => !empty($d['accessible']),
    'maxGroup' => $num($d['maxGroup'] ?? null), 'stay' => $num($d['stay'] ?? null),
    'prices' => ['tarife' => clean_tarife($pr),
      'groupMin' => $num($pr['groupMin'] ?? null), 'groupPrice' => $num($pr['groupPrice'] ?? null), 'freePer' => $num($pr['freePer'] ?? null), 'driverFree' => !empty($pr['driverFree']), 'priceNote' => mb_substr((string)($pr['priceNote'] ?? ''), 0, 200)],
    'hours' => ['mode' => in_array($h['mode'] ?? '', ['saisonal', 'vereinbarung'], true) ? $h['mode'] : 'ganzjaehrig', 'seasons' => $seasons, 'days' => $days, 'note' => mb_substr((string)($h['note'] ?? ''), 0, 300)],
    'intern' => $s('intern', 2000),
    'contact' => ['person' => mb_substr((string)($ct['person'] ?? ''), 0, 120), 'email' => mb_substr((string)($ct['email'] ?? ''), 0, 190), 'phone' => mb_substr((string)($ct['phone'] ?? ''), 0, 50)],
  ];
}
/** Eintrittstarife prüfen; alte Felder (adult/child/senior) werden umgewandelt */
function clean_tarife(array $pr): array {
  $num = fn($v) => ($v === null || $v === '' || !is_numeric($v)) ? null : max(0, round((float)$v, 2));
  $src = $pr['tarife'] ?? null;
  if (!is_array($src)) {
    $src = []; $age = (string)($pr['childAge'] ?? '');
    if (isset($pr['adult']) && $pr['adult'] !== null) $src[] = ['id' => 'a', 'typ' => 'erwachsene', 'preis' => $pr['adult']];
    if (isset($pr['senior']) && $pr['senior'] !== null) $src[] = ['id' => 's', 'typ' => 'senioren', 'preis' => $pr['senior']];
    if (isset($pr['child']) && $pr['child'] !== null) {
      $von = $bis = null;
      if (preg_match('/((?:19|20)\d\d)\D+((?:19|20)\d\d)/u', $age, $m)) { $von = 2026 - (int)$m[2]; $bis = 2026 - (int)$m[1]; }
      elseif (preg_match('/(\d+)\s*[–-]\s*(\d+)/u', $age, $m)) { $von = (int)$m[1]; $bis = (int)$m[2]; }
      elseif (preg_match('/bis\s*(\d+)/iu', $age, $m)) { $von = 0; $bis = (int)$m[1]; }
      $src[] = ['id' => 'k', 'typ' => 'kinder', 'kriterium' => 'alter', 'von' => $von, 'bis' => $bis, 'preis' => $pr['child']];
      if ((float)$pr['child'] > 0 && preg_match('/(unter|bis)\s*(\d+)[^,]*frei/iu', $age, $m)) $src[] = ['id' => 'k0', 'typ' => 'kinder', 'kriterium' => 'alter', 'von' => 0, 'bis' => strtolower($m[1]) === 'unter' ? (int)$m[2] - 1 : (int)$m[2], 'preis' => 0];
    }
  }
  $out = [];
  foreach (array_slice($src, 0, 20) as $t) {
    if (!is_array($t)) continue;
    $typ = in_array($t['typ'] ?? '', ['erwachsene', 'senioren', 'kinder', 'ermaessigt', 'eigen'], true) ? $t['typ'] : null;
    if (!$typ) continue;
    $x = ['id' => preg_replace('/[^a-z0-9]/i', '', (string)($t['id'] ?? '')) ?: bin2hex(random_bytes(3)), 'typ' => $typ, 'label' => mb_substr(trim((string)($t['label'] ?? '')), 0, 80), 'preis' => $num($t['preis'] ?? null)];
    if ($typ === 'eigen' && $x['label'] === '') continue;
    if ($typ === 'senioren') $x['ab'] = $num($t['ab'] ?? null);
    if ($typ === 'kinder') { $x['kriterium'] = ($t['kriterium'] ?? '') === 'groesse' ? 'groesse' : 'alter'; $x['von'] = $num($t['von'] ?? null); $x['bis'] = $num($t['bis'] ?? null); }
    if ($typ === 'ermaessigt') { $x['gruppen'] = array_values(array_intersect(['schueler', 'student', 'behinderung'], (array)($t['gruppen'] ?? []))); $x['weitere'] = mb_substr(trim((string)($t['weitere'] ?? '')), 0, 60); }
    $out[] = $x;
  }
  return $out;
}
function h_partner_save(): void {
  $u = require_login(); $in = input();
  $isMgr = in_array('partners.manage', $u['perms'], true);
  if (!$isMgr && !in_array('partner.own', $u['perms'], true)) json_error('Dafür fehlt Ihnen die Berechtigung.', 403);
  $name = str_in($in, 'name', 200); if ($name === '') json_error('Bitte den Namen des Ausflugsziels angeben.');
  $data = clean_partner_data(is_array($in['data'] ?? null) ? $in['data'] : []);
  if ($data['cat'] === '') json_error('Bitte eine Kategorie wählen.');
  $lat = is_numeric($in['lat'] ?? null) ? (float)$in['lat'] : null; $lng = is_numeric($in['lng'] ?? null) ? (float)$in['lng'] : null;
  if ($lat === null || $lng === null || $lat < 44 || $lat > 50 || $lng < 8 || $lng > 18) json_error('Bitte die Adresse über die Suche auswählen (Standort fehlt).');
  $logo = valid_upload($in['logo'] ?? null);
  $photos = []; $meta = [];
  foreach (array_slice((array)($in['photos'] ?? []), 0, 5) as $ph) {
    $f = valid_upload(is_string($ph) ? $ph : (is_array($ph) && is_string($ph['file'] ?? null) ? $ph['file'] : null));
    if (!$f || in_array($f, $photos, true)) continue;
    $photos[] = $f; if (is_array($ph) && ($m = clean_photo_meta($ph))) $meta[$f] = $m;
  }
  if ($meta) $data['photoMeta'] = $meta;
  $id = (int)($in['id'] ?? 0);
  if ($id) {
    $p = q('SELECT * FROM partners WHERE id=?', [$id])->fetch();
    if (!$p || !can_edit_partner($p)) json_error('Dieses Ausflugsziel dürfen Sie nicht bearbeiten.', 403);
    $status = $p['status'];
    if ($isMgr && in_array($in['status'] ?? '', ['pending', 'approved', 'rejected'], true)) $status = $in['status'];
    q('UPDATE partners SET name=?,data=?,lat=?,lng=?,logo=?,status=?,updated_at=NOW() WHERE id=?', [$name, json_encode($data, JSON_UNESCAPED_UNICODE), $lat, $lng, $logo, $status, $id]);
  } else {
    $status = ($isMgr && ($in['status'] ?? '') === 'approved') ? 'approved' : 'pending';
    q('INSERT INTO partners (owner_id,status,name,data,lat,lng,logo) VALUES (?,?,?,?,?,?,?)', [$isMgr && !empty($in['asManager']) ? null : $u['id'], $status, $name, json_encode($data, JSON_UNESCAPED_UNICODE), $lat, $lng, $logo]);
    $id = (int)db()->lastInsertId();
    if ($status === 'pending') notify_new_partner($id, $name, $u);
  }
  q('DELETE FROM partner_photos WHERE partner_id=?', [$id]);
  foreach ($photos as $i => $f) q('INSERT INTO partner_photos (partner_id,file,sort) VALUES (?,?,?)', [$id, $f, $i]);
  json_out(['ok' => true, 'partner' => partner_row(q('SELECT * FROM partners WHERE id=?', [$id])->fetch(), true)]);
}
function notify_new_partner(int $id, string $name, array $u): void {
  if (mail_zentral()) { $l = app_link('#backend'); zmail('partner_neu', '', ['ziel' => $name, 'partner' => (string)$u['name'], 'partner_email' => (string)$u['email'], 'backend_link' => $l], ['backend' => mail_link($l, 'Im Backend öffnen')], ['antwort_an' => (string)$u['email'], 'bezug' => 'Ausflugsziel ' . $id]); return; }
  $to = (string)setting('notify_email', ''); if (!$to) return;
  $text = "Neues Ausflugsziel zur Freigabe: $name\nEingetragen von: {$u['name']} <{$u['email']}>\n\nFreigeben im Backend: " . app_link('#backend');
  mail_send($to, "Neues Ausflugsziel zur Freigabe: $name", $text, mail_layout('Neues Ausflugsziel', '<p><b>' . htmlspecialchars($name) . '</b> wartet auf Freigabe.</p><p>Eingetragen von ' . htmlspecialchars($u['name']) . ' (' . htmlspecialchars($u['email']) . ')</p><p><a href="' . htmlspecialchars(app_link('#backend')) . '">Zum Backend</a></p>'), $u['email']);
}
function h_partner_status(): void {
  require_perm('partners.manage'); $in = input();
  if (!in_array($in['status'] ?? '', ['pending', 'approved', 'rejected'], true)) json_error('Ungültiger Status.');
  q('UPDATE partners SET status=? WHERE id=?', [$in['status'], (int)($in['id'] ?? 0)]);
  json_out(['ok' => true]);
}
function h_partner_delete(): void {
  require_login(); $in = input();
  $p = q('SELECT * FROM partners WHERE id=?', [(int)($in['id'] ?? 0)])->fetch();
  if (!$p || !can_edit_partner($p)) json_error('Dieses Ausflugsziel dürfen Sie nicht löschen.', 403);
  q('DELETE FROM partners WHERE id=?', [$p['id']]);
  json_out(['ok' => true]);
}

/** Erstbefüllung aus app/seed/ausflugsziele-erstbefuellung.json (überspringt vorhandene Namen) */
// Erstbefüllungen: 'ziele' = Ausflugsziele, 'incentives' = Firmen-Incentives
const SEED_FILES = ['ziele' => 'ausflugsziele-erstbefuellung.json', 'incentives' => 'incentives-erstbefuellung.json', 'touren' => 'tirol-erfahren-touren.json'];
function seed_partners(?string $set = null): array {
  $out = [];
  foreach (SEED_FILES as $k => $file) {
    if ($set !== null && $k !== $set) continue;
    $j = json_decode((string)@file_get_contents(__DIR__ . '/seed/' . $file), true);
    foreach ((array)($j['partners'] ?? []) as $p) if (is_array($p)) $out[] = $p;
  }
  return $out;
}
function h_partner_import(): void {
  require_perm('partners.manage');
  $set = (string)(input()['set'] ?? 'ziele');
  if (!isset(SEED_FILES[$set])) json_error('Unbekannte Erstbefüllung.');
  $list = seed_partners($set);
  if (!$list) json_error('Keine Importdatei gefunden.');
  $added = 0; $skipped = 0;
  foreach ($list as $p) {
    $name = mb_substr(trim((string)($p['name'] ?? '')), 0, 200);
    if ($name === '' || q('SELECT id FROM partners WHERE name=?', [$name])->fetch()) { $skipped++; continue; }
    $data = clean_partner_data((array)($p['data'] ?? []));
    q('INSERT INTO partners (owner_id,status,name,data,lat,lng) VALUES (NULL,"pending",?,?,?,?)', [$name, json_encode($data, JSON_UNESCAPED_UNICODE), (float)$p['lat'], (float)$p['lng']]);
    $added++;
  }
  json_out(['ok' => true, 'added' => $added, 'skipped' => $skipped]);
}

/* ---------- Bilder ---------- */
function https_url($v, int $max = 500): string { $v = trim((string)$v); return preg_match('#^https://[^\s<>"]+$#i', $v) ? mb_substr($v, 0, $max) : ''; }
// Bildnachweis je Foto: Urheber, Lizenz, Quelle, KI-generiert
function clean_photo_meta(array $m): array {
  $o = ['by' => mb_substr(trim((string)($m['by'] ?? '')), 0, 150), 'lic' => mb_substr(trim((string)($m['lic'] ?? '')), 0, 40),
        'licUrl' => https_url($m['licUrl'] ?? ''), 'src' => https_url($m['src'] ?? ''), 'ai' => !empty($m['ai'])];
  return array_filter($o, fn($v) => $v !== '' && $v !== false);
}
// Bild prüfen, verkleinern, neu als JPG/PNG speichern. Gibt "kind/name.jpg" zurück oder wirft Fehlertext.
function store_image(string $path, string $kind): string {
  $info = @getimagesize($path);
  if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) throw new RuntimeException('Bitte ein Bild im Format JPG, PNG oder WebP hochladen.');
  $max = ['photo' => 1600, 'logo' => 400, 'bus' => 1200][$kind];
  $png = $kind === 'logo' && $info[2] !== IMAGETYPE_JPEG;
  $name = bin2hex(random_bytes(12)) . ($png ? '.png' : '.jpg');
  $dir = upload_dir() . '/' . $kind;
  if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('Upload-Ordner ist nicht beschreibbar.');
  if (function_exists('imagecreatefromstring')) {
    $src = @imagecreatefromstring((string)file_get_contents($path));
    if (!$src) throw new RuntimeException('Das Bild konnte nicht gelesen werden.');
    $w = imagesx($src); $h = imagesy($src); $sc = min(1, $max / max($w, $h));
    $nw = max(1, (int)round($w * $sc)); $nh = max(1, (int)round($h * $sc));
    $dst = imagecreatetruecolor($nw, $nh);
    if ($png) { imagealphablending($dst, false); imagesavealpha($dst, true); imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127)); }
    else imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = $png ? imagepng($dst, "$dir/$name", 8) : imagejpeg($dst, "$dir/$name", 82);
    imagedestroy($src); imagedestroy($dst);
    if (!$ok) throw new RuntimeException('Das Bild konnte nicht gespeichert werden.');
  } else {
    if ($info[2] === IMAGETYPE_WEBP) throw new RuntimeException('WebP wird auf diesem Server nicht unterstützt. Bitte JPG oder PNG verwenden.');
    $name = bin2hex(random_bytes(12)) . ($info[2] === IMAGETYPE_PNG ? '.png' : '.jpg');
    if (!copy($path, "$dir/$name")) throw new RuntimeException('Das Bild konnte nicht gespeichert werden.');
  }
  return "$kind/$name";
}
// Bild aus dem Netz laden (nur Wikimedia), max. 15 MB
function fetch_image(string $url): string {
  $host = strtolower((string)parse_url($url, PHP_URL_HOST));
  $allowed = str_ends_with($host, '.wikimedia.org') || (($b = (string)(config()['img_base'] ?? '')) && str_starts_with($url, $b));
  if (!$allowed || !preg_match('#^https?://#', $url)) throw new RuntimeException('Quelle nicht erlaubt');
  $ua = 'LedermairTirolErfahren/' . APP_VERSION . ' (' . site_url() . '; ' . (setting('notify_email', '') ?: 'info@ledermair.at') . ')';
  $tmp = tempnam(sys_get_temp_dir(), 'lmimg');
  if (function_exists('curl_init')) {
    $fh = fopen($tmp, 'wb'); $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => $ua,
      CURLOPT_NOPROGRESS => false, CURLOPT_PROGRESSFUNCTION => fn($c, $dt, $d) => $d > 15 * 1024 * 1024 ? 1 : 0]);
    $ok = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch); fclose($fh);
    if (!$ok || $code !== 200) { @unlink($tmp); throw new RuntimeException('Download fehlgeschlagen (' . ($code ?: $err) . ')'); }
  } else {
    $ctx = stream_context_create(['http' => ['timeout' => 25, 'user_agent' => $ua, 'follow_location' => 1, 'max_redirects' => 3]]);
    $bin = @file_get_contents($url, false, $ctx, 0, 15 * 1024 * 1024);
    if ($bin === false || $bin === '') { @unlink($tmp); throw new RuntimeException('Download fehlgeschlagen'); }
    file_put_contents($tmp, $bin);
  }
  try { return store_image($tmp, 'photo'); } finally { @unlink($tmp); }
}
// Fotos der Erstbefüllung schrittweise laden (je Aufruf wenige Ziele, damit kein Zeitlimit greift)
function h_partner_import_photos(): void {
  require_perm('partners.manage');
  @set_time_limit(120);
  $list = array_values(array_filter(seed_partners(), fn($p) => !empty($p['photos'])));
  $pos = max(0, (int)(input()['pos'] ?? 0)); $done = 0; $loaded = 0; $errors = []; $t0 = microtime(true);
  while ($pos < count($list) && microtime(true) - $t0 < 20) {
    $sp = $list[$pos++];
    $p = q('SELECT * FROM partners WHERE name=?', [mb_substr(trim((string)$sp['name']), 0, 200)])->fetch();
    if (!$p) continue;
    if ((int)q('SELECT COUNT(*) c FROM partner_photos WHERE partner_id=?', [$p['id']])->fetch()['c'] > 0) continue; // eigene Fotos nie überschreiben
    $d = json_decode($p['data'], true) ?: []; $meta = is_array($d['photoMeta'] ?? null) ? $d['photoMeta'] : []; $i = 0;
    foreach (array_slice($sp['photos'], 0, 5) as $ph) {
      $url = (string)$ph['url'];
      try { $f = fetch_image($url); }
      catch (Throwable $e) {
        try { if (!str_contains($url, '://thumb.wikimedia.org/')) throw $e; $f = fetch_image(str_replace('://thumb.wikimedia.org/', '://upload.wikimedia.org/', $url)); }
        catch (Throwable $e2) { $errors[] = $sp['name'] . ': ' . $e2->getMessage(); continue; }
      }
      q('INSERT INTO partner_photos (partner_id,file,sort) VALUES (?,?,?)', [$p['id'], $f, $i++]);
      $meta[$f] = clean_photo_meta($ph); $loaded++;
    }
    if ($i) { $d['photoMeta'] = $meta; q('UPDATE partners SET data=? WHERE id=?', [json_encode($d, JSON_UNESCAPED_UNICODE), $p['id']]); $done++; }
  }
  json_out(['ok' => true, 'pos' => $pos, 'total' => count($list), 'finished' => $pos >= count($list), 'partners' => $done, 'photos' => $loaded, 'errors' => array_slice($errors, 0, 10)]);
}
function h_upload(): void {
  $u = require_login();
  $kind = $_POST['kind'] ?? 'photo';
  if (!in_array($kind, ['photo', 'logo', 'bus'], true)) json_error('Ungültige Bildart.');
  $ok = $kind === 'bus' ? in_array('tariffs.manage', $u['perms'], true) : (in_array('partner.own', $u['perms'], true) || in_array('partners.manage', $u['perms'], true));
  if (!$ok) json_error('Dafür fehlt Ihnen die Berechtigung.', 403);
  $f = $_FILES['file'] ?? null;
  if (!$f || $f['error'] !== UPLOAD_ERR_OK) json_error('Die Datei konnte nicht hochgeladen werden' . ($f && in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? ' (zu groß, max. 10 MB)' : '') . '.');
  if ($f['size'] > 12 * 1024 * 1024) json_error('Die Datei ist zu groß (max. 10 MB).');
  try { $file = store_image($f['tmp_name'], $kind); } catch (RuntimeException $e) { json_error($e->getMessage(), 400); }
  json_out(['ok' => true, 'file' => $file, 'url' => upload_url($file)]);
}

/* ---------- Routenplanung ---------- */
function pt(array $a): ?array { return (is_numeric($a['lat'] ?? null) && is_numeric($a['lng'] ?? null)) ? ['lat' => (float)$a['lat'], 'lng' => (float)$a['lng']] : null; }
function depot(): ?array { $h = core_betriebshof(); return $h ? pt($h) : null; }
function h_geo_search(): void {
  $text = trim((string)($_GET['q'] ?? ''));
  if (mb_strlen($text) < 3 || !core_ok()) json_out(['ok' => true, 'items' => []]);
  $r = ldm_adresse_suchen(mb_substr($text, 0, 100), ['anzahl' => 8]);
  if (is_wp_error($r)) json_out(['ok' => true, 'items' => [], 'warning' => $r->get_error_message()]);
  json_out(['ok' => true, 'items' => array_map('Ledermair\\TirolErfahren\\geo_item', $r)]);
}
/** Treffer der Core-Adresssuche im bisherigen Format (label, lat, lng, town, zip, street, land) */
function geo_item(array $t): array {
  $label = (string)$t['label'];
  $zip = preg_match('/\b(\d{4,5})\b/', $label, $m) ? $m[1] : '';
  $teile = array_map('trim', explode(',', $label));
  $town = trim(preg_replace('/^\d{4,5}\s*/', '', (string)end($teile)));
  $street = count($teile) > 1 && preg_match('/\d/', $teile[0]) ? $teile[0] : '';
  return ['label' => $label, 'lat' => (float)$t['lat'], 'lng' => (float)$t['lng'], 'town' => $town ?: $label, 'zip' => $zip, 'street' => $street, 'land' => (string)($t['land'] ?? 'AT'), 'src' => 'core'];
}
/** Strecke Betriebshof → Abholort → Ziel für die Karte im Backend (über den Core) */
function h_route(): void {
  $in = input(); $s = pt($in['from'] ?? []); $d = pt($in['to'] ?? []);
  if (!$s || !$d || !core_ok()) json_out(['ok' => true, 'route' => null]);
  $a = ldm_route([$s], ['betriebshof_start' => true, 'mit_geometrie' => true, 'schaetzung_erlaubt' => false]);
  $z = ldm_route([$s, $d], ['mit_geometrie' => true, 'schaetzung_erlaubt' => false]);
  if (is_wp_error($a) || is_wp_error($z)) json_out(['ok' => true, 'route' => null, 'warning' => is_wp_error($a) ? $a->get_error_message() : $z->get_error_message()]);
  json_out(['ok' => true, 'route' => ['source' => 'core', 'anfahrt_km' => $a['gesamt']['km'], 'anfahrt_h' => $a['gesamt']['minuten'] / 60, 'ziel_km' => $z['gesamt']['km'], 'ziel_h' => $z['gesamt']['minuten'] / 60,
    'geo' => ['anfahrt' => $a['geometrie'] ?? [], 'ziel' => $z['geometrie'] ?? [], 'toll' => []]]]);
}
function h_matrix(): void { json_out(['ok' => true, 'matrix' => null]); } // nur Ausflugsziele; in Tirol erFAHREN nicht genutzt

/* ---------- Rabattcodes ---------- */
function find_discount(string $code, string $date): array {
  $code = strtoupper(preg_replace('/\s+/', '', $code));
  if ($code === '') return ['ok' => false, 'error' => ''];
  $r = q('SELECT * FROM discounts WHERE code=?', [$code])->fetch();
  if (!$r || !(int)$r['aktiv']) return ['ok' => false, 'error' => 'Dieser Code ist nicht gültig.'];
  $d = preg_match('/^\d{4}-\d\d-\d\d$/', $date) ? $date : date('Y-m-d');
  if ($r['von'] && $d < $r['von']) return ['ok' => false, 'error' => 'Dieser Code gilt erst ab ' . date('d.m.Y', strtotime($r['von'])) . '.'];
  if ($r['bis'] && $d > $r['bis']) return ['ok' => false, 'error' => 'Dieser Code ist abgelaufen.'];
  if ($r['max_uses'] !== null && (int)$r['uses'] >= (int)$r['max_uses']) return ['ok' => false, 'error' => 'Dieser Code wurde bereits zu oft eingelöst.'];
  return ['ok' => true, 'rabatt' => ['id' => (int)$r['id'], 'code' => $r['code'], 'typ' => $r['typ'], 'wert' => (float)$r['wert']]];
}
function h_discount_check(): void {
  if (rate_limited('code', 30, 10)) json_error('Zu viele Versuche. Bitte später erneut versuchen.', 429);
  $in = input(); $res = find_discount(str_in($in, 'code', 50), str_in($in, 'date', 10));
  if (!$res['ok']) note_attempt('code');
  json_out($res);
}
function h_discounts(): void { require_perm('discounts.manage'); json_out(['ok' => true, 'discounts' => q('SELECT * FROM discounts ORDER BY code')->fetchAll()]); }
function h_discounts_save(): void {
  require_perm('discounts.manage'); $in = input();
  if (!empty($in['delete'])) { q('DELETE FROM discounts WHERE id=?', [(int)$in['delete']]); json_out(['ok' => true]); }
  $code = strtoupper(preg_replace('/\s+/', '', str_in($in, 'code', 50)));
  if ($code === '') json_error('Bitte einen Code angeben.');
  $typ = $in['typ'] ?? ''; if (!in_array($typ, ['freiKm', 'anfahrt', 'prozent'], true)) json_error('Ungültige Rabattart.');
  $wert = (float)($in['wert'] ?? 0);
  if ($typ === 'prozent' && ($wert <= 0 || $wert > 100)) json_error('Prozent-Rabatte müssen zwischen 0 und 100 liegen.');
  if ($typ === 'freiKm' && $wert <= 0) json_error('Bitte die kostenlosen Kilometer angeben.');
  $von = preg_match('/^\d{4}-\d\d-\d\d$/', (string)($in['von'] ?? '')) ? $in['von'] : null;
  $bis = preg_match('/^\d{4}-\d\d-\d\d$/', (string)($in['bis'] ?? '')) ? $in['bis'] : null;
  $max = is_numeric($in['max_uses'] ?? null) && (int)$in['max_uses'] > 0 ? (int)$in['max_uses'] : null;
  $args = [$code, $typ, $typ === 'anfahrt' ? 0 : $wert, $von, $bis, empty($in['aktiv']) ? 0 : 1, $max, str_in($in, 'notiz', 255)];
  $dup = q('SELECT id FROM discounts WHERE code=?', [$code])->fetch();
  $id = (int)($in['id'] ?? 0);
  if ($dup && (int)$dup['id'] !== $id) json_error('Diesen Code gibt es schon.');
  if ($id) q('UPDATE discounts SET code=?,typ=?,wert=?,von=?,bis=?,aktiv=?,max_uses=?,notiz=? WHERE id=?', [...$args, $id]);
  else q('INSERT INTO discounts (code,typ,wert,von,bis,aktiv,max_uses,notiz) VALUES (?,?,?,?,?,?,?,?)', $args);
  json_out(['ok' => true]);
}

/* ---------- Tarife ---------- */
function h_tariffs_save(): void {
  require_perm('tariffs.manage');
  json_error('Busse, Betriebshof und Maut werden ab Version 2.0 im WordPress-Admin unter „Ledermair“ gepflegt.', 410);
}

/* ---------- Anfragen ---------- */
const INQ_STATUS = ['neu' => 'Neu', 'bearbeitung' => 'In Bearbeitung', 'angebot' => 'Angebot gesendet', 'gebucht' => 'Gebucht', 'abgesagt' => 'Abgesagt'];

function h_inquiry_create(): void {
  $in = input();
  if (rate_limited('inquiry', 20, 60)) json_error('Zu viele Anfragen von dieser Adresse. Bitte rufen Sie uns an: ' . kontakt()['telefon'] . '.', 429);
  $c = (array)($in['customer'] ?? []); $t = (array)($in['trip'] ?? []); $k = (array)($in['calc'] ?? []);
  $name = str_in($c, 'name', 150); $email = mb_strtolower(str_in($c, 'email', 190)); $phone = str_in($c, 'phone', 50);
  $err = [];
  if ($name === '') $err[] = 'Name';
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err[] = 'gültige E-Mail-Adresse';
  if (strlen(preg_replace('/\D/', '', $phone)) < 6) $err[] = 'Telefonnummer';
  if (str_in($t, 'street', 150) === '') $err[] = 'Abholadresse';
  if (empty($in['datenschutz'])) $err[] = 'Zustimmung zur Datenschutzerklärung';
  if ($err) json_error('Bitte ergänzen: ' . implode(', ', $err) . '.');
  $p = q('SELECT * FROM partners WHERE id=? AND status="approved"', [(int)($in['partnerId'] ?? 0)])->fetch();
  if (!$p) json_error('Dieses Ausflugsziel ist nicht mehr verfügbar.');
  note_attempt('inquiry');
  // Tirol erFAHREN: Preis auf dem Server neu rechnen – Werte aus dem Browser werden nicht übernommen
  if (!empty($t['schule']) && is_array($t['schule'])) {
    $tour = schule_tour((int)$p['id']); $sc = $t['schule'];
    $e = schule_eingabe(['geo' => ['lat' => $t['lat'] ?? null, 'lng' => $t['lng'] ?? null, 'label' => $t['place'] ?? '', 'town' => $t['town'] ?? ''],
      'schueler' => $sc['schueler'] ?? 0, 'begleiter' => $sc['begleiter'] ?? 0, 'stufe' => $sc['stufe'] ?? 0, 'date' => $t['date'] ?? '', 'time' => $t['time'] ?? '']);
    $r = ($tour && $e) ? schule_preis($tour, $e, true) : null;
    if ($r && empty($r['fehler'])) {
      $busLabel = ($r['nb'] > 1 ? $r['nb'] . ' × ' : '') . $r['fahrzeug']['name'] . ' (' . $r['fahrzeug']['seats'] . ' Plätze' . ($r['nb'] > 1 ? ' je Bus' : '') . ') · WKO-Satz ' . $r['bandLabel'];
      $t['schule'] = array_merge($sc, ['schueler' => $r['sch'], 'begleiter' => $r['beg'], 'bus' => $busLabel,
        'guide' => ($r['guides'] > 1 ? $r['guides'] . ' × ' : '') . (GUIDE_LABEL[(string)($tour['guide'] ?? 'halb')] ?? ''),
        'foerderung' => $r['foerderung'], 'foerderProzent' => (int)wko_tarif()['foerderung'], 'eigen' => $r['eigen']]);
      $t['pax'] = $r['pax']; $t['hours'] = $r['stay'];
      $k = ['bus' => $busLabel, 'anzahl' => $r['nb'], 'km' => round($r['kmK'] + ($r['leerVerrechnen'] ? $r['kmL'] : 0)), 'einsatz' => round($r['einsatz'], 1),
        'busBrutto' => $r['busK'], 'anfahrtBrutto' => $r['anfahrt'], 'mautBrutto' => $r['maut'], 'park' => $r['park'], 'guide' => $r['guidePrice'], 'eintritt' => $r['eintritt'],
        'gesamt' => $r['total'], 'proPerson' => $r['proKind'], 'foerderung' => $r['foerderung'], 'eigen' => $r['eigen'], 'routing' => $r['routing']];
    } else {
      unset($t['schule']['foerderung'], $t['schule']['eigen']);
      $k = ['hinweis' => 'Preis bei Eingang nicht berechenbar' . ($r['fehler'] ?? '' ? ': ' . $r['fehler'] : '')];
    }
  }
  // Rabattcode serverseitig prüfen
  $code = str_in($k, 'rabattCode', 50); $disc = null;
  if ($code !== '') { $res = find_discount($code, str_in($t, 'date', 10)); if ($res['ok']) $disc = $res['rabatt']; else { $k['rabattCode'] = null; $k['rabattHinweis'] = 'Code bei Eingang ungültig'; } }
  $nr = 'A-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
  $u = current_user();
  $date = preg_match('/^\d{4}-\d\d-\d\d$/', str_in($t, 'date', 10)) ? $t['date'] : null;
  $data = ['trip' => $t, 'calc' => $k, 'note' => str_in($in, 'note', 2000),
    'zustimmung' => ['datenschutz' => datenschutz()['version'], 'zeit' => current_time('mysql')]]; // ab 2.6.0: Nachweis
  q('INSERT INTO inquiries (nr,user_id,partner_id,partner_name,customer_name,customer_email,customer_phone,customer_org,travel_date,total,data,copy_requested) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
    [$nr, $u['id'] ?? null, $p['id'], $p['name'], $name, $email, $phone, str_in($c, 'org', 150), $date, is_numeric($k['gesamt'] ?? null) ? (float)$k['gesamt'] : null, json_encode($data, JSON_UNESCAPED_UNICODE), empty($in['copy']) ? 0 : 1]);
  if ($disc) q('UPDATE discounts SET uses=uses+1 WHERE id=?', [$disc['id']]);
  $row = q('SELECT * FROM inquiries WHERE nr=?', [$nr])->fetch();
  $mail = send_inquiry_mails($row, true, !empty($in['copy']));
  json_out(['ok' => true, 'nr' => $nr, 'summary' => inquiry_text($row), 'mail' => $mail]);
}

function inquiry_text(array $r): string {
  $d = json_decode($r['data'], true) ?: []; $t = $d['trip'] ?? []; $k = $d['calc'] ?? [];
  $eur = fn($v) => '€ ' . number_format((float)$v, 2, ',', '.');
  if (!empty($t['schule']) && is_array($t['schule'])) return inquiry_text_schule($r, $d, $t['schule'], $k, $eur);
  if (!empty($t['teilnehmer']) && is_array($t['teilnehmer'])) {
    $pax = (int)($t['pax'] ?? array_sum(array_map(fn($x) => (int)($x['anzahl'] ?? 0), $t['teilnehmer'])));
    $paxText = $pax . ' (' . implode(', ', array_map(fn($x) => (int)($x['anzahl'] ?? 0) . ' × ' . mb_substr((string)($x['label'] ?? ''), 0, 80), $t['teilnehmer'])) . ')';
  } else {
    $pax = (int)($t['adults'] ?? 0) + (int)($t['kids'] ?? 0) + (int)($t['seniors'] ?? 0);
    $paxText = "$pax (" . (int)($t['adults'] ?? 0) . ' Erwachsene, ' . (int)($t['kids'] ?? 0) . ' Kinder, ' . (int)($t['seniors'] ?? 0) . ' Senioren)';
  }
  $lines = [
    "Buchungsanfrage {$r['nr']}", 'Eingegangen: ' . date('d.m.Y H:i', strtotime($r['created_at'])), '',
    "Ausflugsziel/Angebot: {$r['partner_name']}",
    'Datum: ' . ($r['travel_date'] ? date('d.m.Y', strtotime($r['travel_date'])) : 'noch offen') . (!empty($t['time']) ? ", Abfahrt {$t['time']} Uhr" : ''),
    'Abholung: ' . trim(($t['street'] ?? '') . ', ' . ($t['place'] ?? ''), ', '),
    'Teilnehmer: ' . $paxText,
    'Aufenthalt vor Ort: ' . str_replace('.', ',', (string)($t['hours'] ?? '')) . ' h',
    'Bus: ' . ((int)($k['anzahl'] ?? 1) > 1 ? $k['anzahl'] . ' × ' : '') . ($k['bus'] ?? ''),
  ];
  if (!empty($k['rabattCode'])) $lines[] = "Rabattcode: {$k['rabattCode']}";
  $lines[] = '';
  if (isset($k['gesamt'])) $lines[] = 'Richtpreis gesamt: ' . $eur($k['gesamt']) . (isset($k['proPerson']) ? ' (ca. ' . $eur($k['proPerson']) . ' pro Person)' : '');
  if (!empty($t['entryOpen'])) $lines[] = 'Eintritt (teilweise) auf Anfrage – nicht im Richtpreis enthalten.';
  $lines[] = 'Unverbindliche Schätzung – das verbindliche Angebot folgt.';
  $lines[] = '';
  $lines[] = "Kontakt: {$r['customer_name']}" . ($r['customer_org'] ? ", {$r['customer_org']}" : '');
  $lines[] = "E-Mail: {$r['customer_email']}"; $lines[] = "Telefon: {$r['customer_phone']}";
  if (!empty($d['note'])) { $lines[] = ''; $lines[] = 'Anmerkungen: ' . $d['note']; }
  return implode("\n", $lines);
}
// Anfrage „Tirol erFAHREN“ (Schulklasse)
function inquiry_text_schule(array $r, array $d, array $sc, array $k, callable $eur): string {
  $t = $d['trip'] ?? []; $s = fn($key, $n = 120) => mb_substr(trim((string)($sc[$key] ?? '')), 0, $n); $i = fn($key) => (int)($sc[$key] ?? 0);
  $lines = [
    "Anfrage Tirol erFAHREN {$r['nr']}", 'Eingegangen: ' . date('d.m.Y H:i', strtotime($r['created_at'])), '',
    "Tour: {$r['partner_name']}",
    'Datum: ' . ($r['travel_date'] ? date('d.m.Y', strtotime($r['travel_date'])) : 'noch offen') . (!empty($t['time']) ? ', Abfahrt ' . mb_substr((string)$t['time'], 0, 5) . ' Uhr' : ''),
    'Schule: ' . ($r['customer_org'] ?: '–'), 'Abholung: ' . trim(mb_substr((string)($t['street'] ?? ''), 0, 150) . ', ' . mb_substr((string)($t['place'] ?? ''), 0, 150), ', '),
    'Klasse/Schulstufe: ' . $s('klasse', 40) . ($i('stufe') ? ' (' . $i('stufe') . '. Schulstufe)' : ''),
    'Schüler:innen: ' . $i('schueler') . ', Begleitpersonen: ' . $i('begleiter'),
    'Bus: ' . $s('bus', 80) . ' · Guide: ' . $s('guide', 80), '',
  ];
  if (isset($k['gesamt'])) {
    $lines[] = 'Richtpreis gesamt (Bus nach WKO-Preistabelle, Anfahrt, Maut, Parken, Guide): ' . $eur($k['gesamt']);
    if (isset($sc['foerderung'])) $lines[] = 'Förderung WKO ' . (int)($sc['foerderProzent'] ?? 50) . ' % (nach der Fahrt): − ' . $eur($sc['foerderung']);
    if (isset($sc['eigen'])) $lines[] = 'Eigenanteil Schule: ' . $eur($sc['eigen']) . ($i('schueler') ? ' (ca. ' . $eur((float)$sc['eigen'] / $i('schueler')) . ' pro Schüler:in)' : '');
  }
  $lines[] = 'Anfahrt ab dem Betriebshof und Maut werden nicht gefördert. Eintritte sind nicht enthalten und werden nicht gefördert.';
  $lines[] = 'Unverbindliche Anfrage – noch keine Buchung. Verbindlich wird die Fahrt erst, wenn Sie unser Angebot bestätigen.';
  $lines[] = '';
  $lines[] = "Lehrperson: {$r['customer_name']}"; $lines[] = "E-Mail: {$r['customer_email']}"; $lines[] = "Telefon: {$r['customer_phone']}";
  if (!empty($d['note'])) { $lines[] = ''; $lines[] = 'Anmerkungen: ' . $d['note']; }
  return implode("\n", $lines);
}
function wko_steps_text(): string {
  $w = wko_tarif();
  return "So kommen Sie zur Förderung (Tirol erFAHREN, Schuljahr {$w['schuljahr']}):\n"
    . "1. Förderansuchen spätestens 3 Wochen vor der Fahrt bei der WKO Tirol stellen: {$w['links']['antrag']}\n"
    . "   Als Wunsch-Busunternehmen bitte „Ledermair Reisen, Schwaz“ angeben.\n"
    . "2. Die WKO schickt Ihnen die Angebote für Bus und Guide (austriaguide). Bitte beide direkt bei den Unternehmen bestätigen und das der WKO per E-Mail melden.\n"
    . "3. Nach der Fahrt die Rechnungen bezahlen und mit Zahlungsbelegen, Kurzbericht und IBAN bis spätestens 31. Juli bei der WKO einreichen. Sie erhalten {$w['foerderung']} % der Bus- und Guidekosten zurück.\n"
    . "Förderrichtlinie: {$w['links']['richtlinie']}";
}
function inquiry_internal_text(array $r): string {
  $d = json_decode($r['data'], true) ?: []; $k = $d['calc'] ?? [];
  $x = ["Interne Kalkulation:"];
  foreach (['km' => 'Strecke km', 'kmLand' => 'km je Land', 'einsatz' => 'Einsatzzeit h', 'lenkzeit' => 'Lenkzeit h', 'zweiterFahrer' => 'Zweiter Fahrer', 'busBrutto' => 'Bus brutto €', 'anfahrtBrutto' => 'Anfahrt (Ledermair-Sätze) brutto €', 'guide' => 'Guide €', 'foerderung' => 'Förderung €', 'eigen' => 'Eigenanteil €', 'hinweis' => 'Hinweis', 'zuschlagProzent' => 'Wochentagszuschlag %', 'nachtBrutto' => 'Nachtzuschlag €', 'mautBrutto' => 'Maut €', 'rabattBrutto' => 'Rabatt €', 'eintritt' => 'Eintritt €', 'park' => 'Parkgebühr €', 'ustSatz' => 'USt. Ø %', 'routing' => 'Routenquelle'] as $key => $lab) {
    if (!isset($k[$key]) || $k[$key] === '' || $k[$key] === null) continue;
    $v = is_array($k[$key]) ? json_encode($k[$key], JSON_UNESCAPED_UNICODE) : (is_bool($k[$key]) ? ($k[$key] ? 'ja' : 'nein') : $k[$key]);
    $x[] = "- $lab: $v";
  }
  return implode("\n", $x);
}
function send_inquiry_mails(array $r, bool $notify, bool $copy): array {
  $res = [];
  if (mail_zentral()) {
    $summary = inquiry_text($r);
    $schule = str_starts_with($summary, 'Anfrage Tirol erFAHREN');
    $text = ['nr' => (string)$r['nr'], 'name' => (string)$r['customer_name'], 'ziel' => (string)$r['partner_name'], 'zusammenfassung' => $summary];
    $o = ['bezug' => (string)$r['nr']];
    if ($notify) {
      $l = app_link('#backend');
      $m = zmail('anfrage_intern', '', $text + ['backend_link' => $l, 'kalkulation' => inquiry_internal_text($r)], ['zusammenfassung' => mail_block($summary), 'kalkulation' => mail_block(inquiry_internal_text($r)), 'backend' => mail_link($l, 'Im Backend öffnen')], $o + ['antwort_an' => (string)$r['customer_email']]);
      q('UPDATE inquiries SET notify_sent=? WHERE id=?', [$m['ok'] ? 1 : 0, $r['id']]); $res['notify'] = $m;
    }
    if ($copy) {
      $f = ($schule ? wko_steps_text() : '');
      $m = zmail('anfrage_kunde', (string)$r['customer_email'], $text + ['foerderung' => $f, 'stornobedingungen' => storno_text()], ['zusammenfassung' => mail_block($summary), 'foerderung' => $f !== '' ? mail_block($f) : ''], $o + ['antwort_an' => (string)ldm_einstellung('email', '')]);
      q('UPDATE inquiries SET copy_sent=? WHERE id=?', [$m['ok'] ? 1 : 0, $r['id']]); $res['copy'] = $m;
    }
    return $res;
  }
  $summary = inquiry_text($r);
  $html = fn($title, $intro, $txt) => mail_layout($title, $intro . '<pre style="white-space:pre-wrap;font-family:inherit;background:#f2f7f7;border-radius:12px;padding:14px;font-size:14px">' . htmlspecialchars($txt) . '</pre>');
  if ($notify && ($to = (string)setting('notify_email', ''))) {
    $txt = $summary . "\n\n" . inquiry_internal_text($r) . "\n\nIm Backend: " . app_link('#backend');
    $m = mail_send($to, "Neue Buchungsanfrage {$r['nr']} – {$r['partner_name']}", $txt, $html('Neue Buchungsanfrage', '<p>Eine neue Anfrage ist eingegangen. Antworten Sie direkt auf diese E-Mail, um den Kunden zu erreichen.</p>', $txt), $r['customer_email']);
    q('UPDATE inquiries SET notify_sent=? WHERE id=?', [$m['ok'] ? 1 : 0, $r['id']]); $res['notify'] = $m;
  }
  if ($copy) {
    $schule = str_starts_with($summary, 'Anfrage Tirol erFAHREN');
    $txt = "Guten Tag {$r['customer_name']},\n\nvielen Dank für Ihre Anfrage. Wir prüfen die Verfügbarkeit von Bus und Programm und senden Ihnen ein verbindliches Angebot.\n\n" . $summary . ($schule ? "\n\n" . wko_steps_text() : '') . "\n\nBei Fragen erreichen Sie uns unter 05242 66 3 55 oder reisen@ledermair.at.\n\nIhr Team von Ledermair Reisen";
    $m = mail_send($r['customer_email'], "Ihre Anfrage {$r['nr']} bei Ledermair Reisen", $txt, $html('Ihre Anfrage ' . $r['nr'], '<p>Guten Tag ' . htmlspecialchars($r['customer_name']) . ',</p><p>vielen Dank für Ihre Anfrage. Wir prüfen die Verfügbarkeit von Bus und Programm und senden Ihnen ein verbindliches Angebot.</p>', $summary . ($schule ? "\n\n" . wko_steps_text() : '')), (string)setting('notify_email', '') ?: null);
    q('UPDATE inquiries SET copy_sent=? WHERE id=?', [$m['ok'] ? 1 : 0, $r['id']]); $res['copy'] = $m;
  }
  return $res;
}
function inquiry_row(array $r, bool $internal): array {
  $d = json_decode($r['data'], true) ?: [];
  if (!$internal) { $c = $d['calc'] ?? []; $d['calc'] = array_intersect_key($c, array_flip(['bus', 'anzahl', 'gesamt', 'proPerson', 'rabattCode'])); }
  return ['id' => (int)$r['id'], 'nr' => $r['nr'], 'status' => $r['status'], 'statusLabel' => INQ_STATUS[$r['status']] ?? $r['status'], 'partnerId' => $r['partner_id'] ? (int)$r['partner_id'] : null, 'partnerName' => $r['partner_name'],
    'customer' => ['name' => $r['customer_name'], 'email' => $r['customer_email'], 'phone' => $r['customer_phone'], 'org' => $r['customer_org']],
    'date' => $r['travel_date'], 'total' => $r['total'] !== null ? (float)$r['total'] : null, 'createdAt' => $r['created_at'],
    'copyRequested' => (bool)$r['copy_requested'], 'copySent' => (bool)$r['copy_sent'], 'notifySent' => (bool)$r['notify_sent'], 'data' => $d, 'summary' => inquiry_text($r)];
}
function h_inquiries(): void {
  $u = require_login();
  if (($_GET['scope'] ?? '') === 'all') { require_perm('inquiries.manage'); $rows = q('SELECT * FROM inquiries ORDER BY created_at DESC, id DESC LIMIT 2000')->fetchAll(); $int = true; }
  else { require_perm('inquiries.own'); $rows = q('SELECT * FROM inquiries WHERE user_id=? ORDER BY created_at DESC, id DESC', [$u['id']])->fetchAll(); $int = false; }
  $geo = [];
  if ($int) foreach (q('SELECT id,lat,lng FROM partners')->fetchAll() as $p) $geo[(int)$p['id']] = ['lat' => $p['lat'] !== null ? (float)$p['lat'] : null, 'lng' => $p['lng'] !== null ? (float)$p['lng'] : null];
  json_out(['ok' => true, 'inquiries' => array_map(function ($r) use ($int, $geo) { $x = inquiry_row($r, $int); if ($int) $x['partnerGeo'] = $geo[(int)$r['partner_id']] ?? null; return $x; }, $rows), 'statuses' => INQ_STATUS]);
}
function h_inquiry_status(): void {
  require_perm('inquiries.manage'); $in = input();
  if (!isset(INQ_STATUS[$in['status'] ?? ''])) json_error('Ungültiger Status.');
  q('UPDATE inquiries SET status=? WHERE id=?', [$in['status'], (int)($in['id'] ?? 0)]);
  json_out(['ok' => true]);
}
function h_inquiry_delete(): void {
  require_perm('inquiries.manage');
  q('DELETE FROM inquiries WHERE id=?', [(int)(input()['id'] ?? 0)]);
  json_out(['ok' => true]);
}
function h_inquiry_resend(): void {
  require_perm('inquiries.manage'); $in = input();
  $r = q('SELECT * FROM inquiries WHERE id=?', [(int)($in['id'] ?? 0)])->fetch();
  if (!$r) json_error('Anfrage nicht gefunden.', 404);
  $res = send_inquiry_mails($r, ($in['which'] ?? '') === 'notify', ($in['which'] ?? 'copy') === 'copy');
  $m = $res['copy'] ?? $res['notify'] ?? ['ok' => false, 'error' => 'Keine Empfängeradresse hinterlegt.'];
  if (!$m['ok']) json_error($m['error']);
  json_out(['ok' => true]);
}

/* ---------- Benutzer ---------- */
function h_users(): void {
  require_perm('users.manage');
  $rows = q('SELECT u.id,u.email,u.name,u.org,u.phone,u.role_id,u.active,u.created_at,u.last_login,r.name role_name FROM users u JOIN roles r ON r.id=u.role_id ORDER BY u.created_at DESC')->fetchAll();
  json_out(['ok' => true, 'users' => $rows]);
}
function admin_count(?int $excludeId = null): int {
  return (int)q('SELECT COUNT(*) c FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug="admin" AND u.active=1' . ($excludeId ? ' AND u.id<>' . (int)$excludeId : ''))->fetch()['c'];
}
function h_user_save(): void {
  $me = require_perm('users.manage'); $in = input();
  $id = (int)($in['id'] ?? 0);
  $email = mb_strtolower(str_in($in, 'email', 190));
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_error('Bitte eine gültige E-Mail-Adresse angeben.');
  $role = q('SELECT * FROM roles WHERE id=?', [(int)($in['role_id'] ?? 0)])->fetch();
  if (!$role) json_error('Bitte eine Rolle wählen.');
  if ($role['slug'] === 'admin' && $me['role_slug'] !== 'admin') json_error('Nur Administratoren können Administratoren ernennen.', 403);
  $dup = q('SELECT id FROM users WHERE email=?', [$email])->fetch();
  if ($dup && (int)$dup['id'] !== $id) json_error('Diese E-Mail-Adresse wird bereits verwendet.');
  $active = empty($in['active']) ? 0 : 1;
  $pass = (string)($in['password'] ?? '');
  if ($id) {
    $old = q('SELECT u.*, r.slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [$id])->fetch();
    if (!$old) json_error('Benutzer nicht gefunden.', 404);
    if ($old['slug'] === 'admin' && $me['role_slug'] !== 'admin') json_error('Nur Administratoren können Administratoren bearbeiten.', 403);
    if ($old['slug'] === 'admin' && ($role['slug'] !== 'admin' || !$active) && admin_count($id) === 0) json_error('Es muss mindestens ein aktiver Administrator bleiben.');
    q('UPDATE users SET email=?,name=?,org=?,phone=?,role_id=?,active=? WHERE id=?', [$email, str_in($in, 'name', 150), str_in($in, 'org', 150), str_in($in, 'phone', 50), $role['id'], $active, $id]);
    if ($pass !== '') { if ($e = valid_password($pass)) json_error($e); q('UPDATE users SET pass_hash=? WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $id]); }
  } else {
    if ($e = valid_password($pass)) json_error($e);
    q('INSERT INTO users (email,pass_hash,name,org,phone,role_id,active) VALUES (?,?,?,?,?,?,?)', [$email, password_hash($pass, PASSWORD_DEFAULT), str_in($in, 'name', 150), str_in($in, 'org', 150), str_in($in, 'phone', 50), $role['id'], $active]);
  }
  json_out(['ok' => true]);
}
function h_user_delete(): void {
  $me = require_perm('users.manage'); $id = (int)(input()['id'] ?? 0);
  if ($id === (int)$me['id']) json_error('Sie können sich nicht selbst löschen.');
  $u = q('SELECT u.id, r.slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [$id])->fetch();
  if (!$u) json_error('Benutzer nicht gefunden.', 404);
  if ($u['slug'] === 'admin' && $me['role_slug'] !== 'admin') json_error('Nur Administratoren können Administratoren löschen.', 403);
  if ($u['slug'] === 'admin' && admin_count($id) === 0) json_error('Es muss mindestens ein aktiver Administrator bleiben.');
  q('DELETE FROM users WHERE id=?', [$id]);
  json_out(['ok' => true]);
}

/* ---------- Rollen ---------- */
function h_roles(): void {
  $u = require_login();
  if (!array_intersect(['roles.manage', 'users.manage'], $u['perms'])) json_error('Dafür fehlt Ihnen die Berechtigung.', 403);
  $rows = q('SELECT r.*, (SELECT COUNT(*) FROM users WHERE role_id=r.id) AS user_count FROM roles r ORDER BY r.is_system DESC, r.name')->fetchAll();
  foreach ($rows as &$r) { $r['perms'] = role_perms((int)$r['id']); $r['is_system'] = (int)$r['is_system']; $r['registrable'] = (int)$r['registrable']; } unset($r);
  json_out(['ok' => true, 'roles' => $rows, 'perms' => PERMS]);
}
function h_role_save(): void {
  require_perm('roles.manage'); $in = input();
  $id = (int)($in['id'] ?? 0); $name = str_in($in, 'name', 100);
  if ($name === '') json_error('Bitte einen Namen für die Rolle angeben.');
  $perms = array_values(array_intersect(array_keys(PERMS), (array)($in['perms'] ?? [])));
  $reg = empty($in['registrable']) ? 0 : 1;
  if ($reg && array_intersect($perms, ['backend', 'partners.manage', 'inquiries.manage', 'tariffs.manage', 'discounts.manage', 'users.manage', 'roles.manage', 'settings.manage'])) json_error('Rollen mit Backend-Rechten dürfen nicht frei registrierbar sein.');
  if ($id) {
    $r = q('SELECT * FROM roles WHERE id=?', [$id])->fetch(); if (!$r) json_error('Rolle nicht gefunden.', 404);
    q('UPDATE roles SET name=?,description=?,registrable=? WHERE id=?', [$name, str_in($in, 'description', 255), $r['slug'] === 'admin' ? 0 : $reg, $id]);
    if ($r['slug'] === 'admin') json_out(['ok' => true]); // Administrator behält immer alle Rechte
  } else {
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $name) ?: $name)), '-') ?: 'rolle';
    $base = $slug; $i = 2; while (q('SELECT id FROM roles WHERE slug=?', [$slug])->fetch()) $slug = $base . '-' . $i++;
    q('INSERT INTO roles (slug,name,description,registrable) VALUES (?,?,?,?)', [$slug, $name, str_in($in, 'description', 255), $reg]);
    $id = (int)db()->lastInsertId();
  }
  q('DELETE FROM role_permissions WHERE role_id=?', [$id]);
  foreach ($perms as $p) q('INSERT INTO role_permissions (role_id,perm) VALUES (?,?)', [$id, $p]);
  json_out(['ok' => true]);
}
function h_role_delete(): void {
  require_perm('roles.manage'); $id = (int)(input()['id'] ?? 0);
  $r = q('SELECT * FROM roles WHERE id=?', [$id])->fetch(); if (!$r) json_error('Rolle nicht gefunden.', 404);
  if ((int)$r['is_system']) json_error('Systemrollen können nicht gelöscht werden.');
  if ((int)q('SELECT COUNT(*) c FROM users WHERE role_id=?', [$id])->fetch()['c'] > 0) json_error('Dieser Rolle sind noch Benutzer zugeordnet. Bitte zuerst umstellen.');
  q('DELETE FROM roles WHERE id=?', [$id]);
  json_out(['ok' => true]);
}

/* ---------- Einstellungen ---------- */
// Ab 2.0: OpenRouteService-Schlüssel im Core, E-Mail-Versand immer über WordPress (wp_mail) – SMTP-Felder entfallen
const SETTING_KEYS = ['site_name', 'site_url', 'notify_email', 'mail_from', 'mail_from_name', 'storno_profil'];
function h_settings(): void {
  require_perm('settings.manage');
  $out = [];
  foreach (SETTING_KEYS as $k) $out[$k] = in_array($k, SECRET_SETTINGS, true) ? '' : (string)setting($k, '');
  $out['core'] = core_ok();
  $out['mailZentral'] = mail_zentral() ? ldm_mail_vorlagen_url(MAIL_MODUL) : '';
  $out['coreUrl'] = admin_url('admin.php?page=ldm-einstellungen');
  $out['storno_profil'] = (string)setting('storno_profil', 'mietbus') ?: 'mietbus';
  $out['stornoListe'] = function_exists('ldm_stornobedingungen') ? array_map(fn($b) => $b['name'], ldm_stornobedingungen()) : [];
  $out['stornoUrl'] = admin_url('admin.php?page=ldm-storno');
  json_out(['ok' => true, 'settings' => $out, 'php' => PHP_VERSION, 'gd' => function_exists('imagecreatefromstring')]);
}
function h_settings_save(): void {
  require_perm('settings.manage'); $in = input();
  foreach (SETTING_KEYS as $k) {
    if (!array_key_exists($k, $in)) continue;
    $v = trim((string)$in[$k]);
    if (in_array($k, SECRET_SETTINGS, true) && $v === '' && empty($in['clear_' . $k])) continue; // leer = unverändert lassen
    if (in_array($k, ['notify_email', 'mail_from'], true) && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) json_error('Ungültige E-Mail-Adresse bei ' . ($k === 'mail_from' ? 'Absender' : 'Benachrichtigung') . '.');
    if ($k === 'smtp_secure' && !in_array($v, ['tls', 'ssl', 'none'], true)) $v = 'tls';
    if ($k === 'storno_profil') { $v = sanitize_key($v); if (function_exists('ldm_stornobedingung') && !ldm_stornobedingung($v)) $v = 'mietbus'; }
    if ($k === 'storno_profil') { $v = sanitize_key($v); if (function_exists('ldm_stornobedingung') && !ldm_stornobedingung($v)) $v = 'mietbus'; }
    set_setting($k, mb_substr($v, 0, 500));
  }
  json_out(['ok' => true]);
}
function h_test_mail(): void {
  $u = require_perm('settings.manage'); $to = str_in(input(), 'to', 190) ?: $u['email'];
  if (mail_zentral()) { if (!ldm_mail('core_test', $to, [], ['modul' => MAIL_MODUL])) json_error('Nicht versendet – Grund siehe Ledermair › E-Mail › Versandprotokoll.'); json_out(['ok' => true, 'via' => 'zentrale E-Mail']); }
  $m = mail_send($to, 'Testnachricht – Tirol erFAHREN – Ledermair Reisen', "Diese Testnachricht bestätigt, dass der E-Mail-Versand funktioniert.\n\nTirol erFAHREN – Ledermair Reisen", mail_layout('Test erfolgreich', '<p>Diese Testnachricht bestätigt, dass der E-Mail-Versand funktioniert.</p>'));
  if (!$m['ok']) json_error($m['error']);
  json_out(['ok' => true, 'via' => $m['via']]);
}
