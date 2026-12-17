<?php
declare(strict_types=1);
/**
 * Tirol erFAHREN (WordPress-Plugin) – Grundfunktionen: Datenbank (WordPress-Datenbank, eigene Tabellen mit Präfix),
 * Session, Rechte, Einstellungen. Alles im eigenen Namespace, damit nichts mit WordPress oder anderen Plugins kollidiert.
 */
namespace Ledermair\TirolErfahren;

use PDO; use PDOStatement; use PDOException; use RuntimeException; use Throwable;

if (!defined('ABSPATH')) exit;

const APP_VERSION = LTE_VERSION;
const PERMS = [
  'backend'          => 'Zugang zum Backend',
  'partners.manage'  => 'Alle Ausflugsziele freigeben & bearbeiten',
  'inquiries.manage' => 'Alle Anfragen sehen & bearbeiten',
  'tariffs.manage'   => 'Bus-Tarife bearbeiten',
  'discounts.manage' => 'Rabattcodes verwalten',
  'users.manage'     => 'Benutzer verwalten',
  'roles.manage'     => 'Rollen & Rechte verwalten',
  'settings.manage'  => 'Einstellungen (E-Mail/SMTP, API-Schlüssel)',
  'partner.own'      => 'Eigene Ausflugsziele eintragen & bearbeiten',
  'inquiries.own'    => 'Eigene Anfragen sehen',
];

// Themen der Firmen-Incentives
const INC_THEMES = [
  'teambuilding' => 'Teambuilding', 'vertrieb' => 'Vertrieb & Belohnung', 'technik' => 'Technik & Handwerk', 'kulinarik' => 'Kulinarik',
  'wein' => 'Wein', 'feiern' => 'Feiern & Events', 'tagung' => 'Kongress & Tagung',
];

const SECRET_SETTINGS = ['smtp_pass', 'ors_key'];
// Eigene Tabellen (in der WordPress-Datenbank mit Präfix, z. B. wp_lte_partners)
const TABLES = ['roles', 'role_permissions', 'users', 'password_resets', 'login_attempts', 'settings', 'partners', 'partner_photos', 'discounts', 'inquiries', 'route_cache'];

function app_path(string $p = ''): string { return __DIR__ . ($p ? '/' . ltrim($p, '/') : ''); }

/** Schlüssel für verschlüsselte Einstellungen (wird bei der Aktivierung erzeugt) */
function config(): array { return ['app_key' => (string)get_option('lte_app_key', ''), 'mode' => 'schule']; }
function app_mode(): string { return 'schule'; }
function is_installed(): bool { return get_option('lte_db_version') !== false && get_option('lte_app_key'); }

function table_prefix(): string { global $wpdb; return $wpdb->prefix . 'lte_'; }
/** Tabellennamen in SQL mit Präfix versehen: FROM partners → FROM wp_lte_partners */
function tbl(string $sql): string {
  static $re = null;
  $re ??= '/\b(FROM|JOIN|INTO|UPDATE|TABLE(?:\s+IF\s+NOT\s+EXISTS)?|REFERENCES)\s+(' . implode('|', TABLES) . ')\b/i';
  return preg_replace($re, '$1 ' . table_prefix() . '$2', $sql);
}

/** PDO-Verbindung mit den Zugangsdaten aus wp-config.php (DB_HOST kann host, host:port oder host:/socket sein) */
function db(): PDO {
  static $pdo = null;
  if ($pdo === null) {
    $host = (string)DB_HOST; $port = null; $sock = null;
    if (preg_match('/^\[(.+)\](?::(\d+))?$/', $host, $m)) { $host = $m[1]; $port = $m[2] ?? null; }
    elseif (substr_count($host, ':') === 1) { [$host, $x] = explode(':', $host); if (ctype_digit($x)) $port = $x; else $sock = $x; }
    $dsn = $sock ? "mysql:unix_socket=$sock;dbname=" . DB_NAME . ';charset=utf8mb4'
                 : 'mysql:host=' . ($host ?: 'localhost') . ($port ? ";port=$port" : '') . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASSWORD, [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES => false,
    ]);
  }
  return $pdo;
}

function q(string $sql, array $args = []): PDOStatement { $st = db()->prepare(tbl($sql)); $st->execute($args); return $st; }

/* ---------- Session ---------- */
function start_session(): void {
  if (session_status() === PHP_SESSION_ACTIVE) return;
  $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  session_name('lte_sid');
  session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
  session_start();
  if (empty($_SESSION['lte_csrf'])) $_SESSION['lte_csrf'] = bin2hex(random_bytes(32));
}

function csrf_token(): string { start_session(); return $_SESSION['lte_csrf']; }

function current_user(): ?array {
  static $cache = false;
  if ($cache !== false) return $cache;
  start_session();
  $cache = null;
  // Ab 2.0: Das Ledermair-Team ist über den WordPress-Login angemeldet (Recht ldm_te_backend bzw. WordPress-Admin)
  $wp = function_exists(__NAMESPACE__ . '\\wp_team_konto') ? wp_team_konto() : null;
  $uid = $wp ?: (int)($_SESSION['lte_uid'] ?? 0);
  if ($uid) {
    $u = q('SELECT u.id,u.email,u.name,u.org,u.phone,u.role_id,u.active,r.name AS role_name,r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [$uid])->fetch();
    if ($u && (int)$u['active'] === 1) {
      $u['perms'] = role_perms((int)$u['role_id']);
      // Team-Rechte gibt es nur mit WordPress-Login; eine alte App-Sitzung eines Team-Kontos zählt nicht mehr
      if (!$wp && in_array('backend', $u['perms'], true)) { unset($_SESSION['lte_uid']); return $cache = null; }
      $u['wp'] = (bool)$wp;
      $cache = $u;
    } elseif (!$wp) { unset($_SESSION['lte_uid']); }
  }
  return $cache;
}

function role_perms(int $roleId): array {
  $r = q('SELECT slug FROM roles WHERE id=?', [$roleId])->fetch();
  if ($r && $r['slug'] === 'admin') return array_keys(PERMS); // Administrator hat immer alle Rechte
  return array_column(q('SELECT perm FROM role_permissions WHERE role_id=?', [$roleId])->fetchAll(), 'perm');
}

function can(string $perm): bool { $u = current_user(); return $u && in_array($perm, $u['perms'], true); }

function require_login(): array { $u = current_user(); if (!$u) json_error('Bitte melden Sie sich an.', 401); return $u; }
function require_perm(string $perm): array { $u = require_login(); if (!in_array($perm, $u['perms'], true)) json_error('Dafür fehlt Ihnen die Berechtigung.', 403); return $u; }

/* ---------- JSON-Antworten ---------- */
function json_out($data, int $code = 200): never {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
function json_error(string $msg, int $code = 400, array $extra = []): never { json_out(['ok' => false, 'error' => $msg] + $extra, $code); }

function input(): array {
  static $in = null;
  if ($in === null) {
    $raw = file_get_contents('php://input') ?: '';
    $in = json_decode($raw, true);
    if (!is_array($in)) $in = $_POST ?: [];
  }
  return $in;
}
function str_in(array $a, string $k, int $max = 255): string { $v = trim((string)($a[$k] ?? '')); return mb_substr($v, 0, $max); }

/* ---------- Einstellungen (geheime Werte verschlüsselt) ---------- */
function crypt_key(): string { return hash('sha256', config()['app_key'], true); }
function enc(string $plain): string {
  if ($plain === '') return '';
  $iv = random_bytes(12); $tag = '';
  $c = openssl_encrypt($plain, 'aes-256-gcm', crypt_key(), OPENSSL_RAW_DATA, $iv, $tag);
  return 'enc:' . base64_encode($iv . $tag . $c);
}
function dec(string $v): string {
  if (!str_starts_with($v, 'enc:')) return $v;
  $b = base64_decode(substr($v, 4));
  $p = openssl_decrypt(substr($b, 28), 'aes-256-gcm', crypt_key(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
  return $p === false ? '' : $p;
}
function setting(string $k, $default = '') {
  static $all = null;
  if ($all === null) { $all = []; foreach (q('SELECT k,v FROM settings')->fetchAll() as $r) $all[$r['k']] = $r['v']; }
  if (!array_key_exists($k, $all)) return $default;
  return in_array($k, SECRET_SETTINGS, true) ? dec($all[$k]) : $all[$k];
}
function set_setting(string $k, string $v): void {
  if (in_array($k, SECRET_SETTINGS, true)) $v = enc($v);
  q('INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)', [$k, $v]);
}

/** Adresse der WordPress-Seite mit dem Shortcode (merkt sich das Plugin beim Anzeigen) */
function site_url(): string { return rtrim((string)(get_option('lte_page_url') ?: home_url('/')), '/'); }
/** Link auf die App-Seite, z. B. app_link('#backend') oder app_link('', ['reset' => $tok]) */
function app_link(string $hash = '', array $query = []): string {
  $u = (string)(get_option('lte_page_url') ?: home_url('/'));
  if ($query) $u = add_query_arg(array_map('rawurlencode', $query), $u);
  return $u . $hash;
}

function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }

/** Bilder liegen im WordPress-Upload-Ordner unter /tirol-erfahren */
function upload_dir(): string { return rtrim(wp_upload_dir(null, false)['basedir'], '/') . '/tirol-erfahren'; }
function upload_base_url(): string { return rtrim(wp_upload_dir(null, false)['baseurl'], '/') . '/tirol-erfahren/'; }
