<?php
declare(strict_types=1);
/**
 * Ledermair Ausflugsziele & Firmen-Incentives (WordPress-Plugin) – Grundfunktionen: Datenbank (WordPress-Datenbank, eigene Tabellen mit Präfix),
 * Session, Rechte, Einstellungen. Eigener Namespace, damit nichts mit WordPress, anderen Plugins oder dem Plugin „Tirol erFAHREN“ kollidiert.
 */
namespace Ledermair\Ausflugsziele;

use PDO; use PDOStatement; use PDOException; use RuntimeException; use Throwable;

if (!defined('ABSPATH')) exit;
/**
 * Ledermair Ausflugsziele – Grundfunktionen: Konfiguration, Datenbank, Session, Rechte, Einstellungen.
 */

const APP_VERSION = LMA_VERSION;

// Bereiche (Shortcode-Attribut bereich=…) → Startansicht der App und Datenbereich
// Ab 4.0 ohne Tirol erFAHREN – das ist wieder ein eigenes Plugin (Architektur, Entscheidung 3)
const BEREICHE = ['ausflugsziele' => 'Ausflugsziele', 'incentives' => 'Firmen-Incentives'];

const PERMS = [
  'backend'          => 'Zugang zum Backend',
  'partners.manage'  => 'Alle Ausflugsziele & Incentives freigeben & bearbeiten',
  'inquiries.manage' => 'Alle Anfragen sehen & bearbeiten',
  'tariffs.manage'   => 'Bus-Tarife ansehen (gepflegt im Ledermair Suite Core)',
  'discounts.manage' => 'Rabattcodes verwalten',
  'users.manage'     => 'Benutzer verwalten',
  'roles.manage'     => 'Rollen & Rechte verwalten',
  'settings.manage'  => 'Einstellungen (Benachrichtigungen, Absender)',
  'partner.own'      => 'Eigene Ausflugsziele eintragen & bearbeiten',
  'inquiries.own'    => 'Eigene Anfragen sehen',
];

// Themen der Firmen-Incentives
const INC_THEMES = [
  'teambuilding' => 'Teambuilding', 'vertrieb' => 'Vertrieb & Belohnung', 'technik' => 'Technik & Handwerk', 'kulinarik' => 'Kulinarik',
  'wein' => 'Wein', 'feiern' => 'Feiern & Events', 'tagung' => 'Kongress & Tagung',
];

const SECRET_SETTINGS = ['smtp_pass', 'ors_key'];
// Eigene Tabellen (in der WordPress-Datenbank mit Präfix, z. B. wp_lma_partners)
const TABLES = ['roles', 'role_permissions', 'users', 'password_resets', 'login_attempts', 'settings', 'partners', 'partner_photos', 'discounts', 'inquiries', 'route_cache'];

function app_path(string $p = ''): string { return __DIR__ . ($p ? '/' . ltrim($p, '/') : ''); }

/** Schlüssel für verschlüsselte Einstellungen (wird bei der Aktivierung erzeugt) */
function config(): array { return ['app_key' => (string)get_option('lma_app_key', ''), 'mode' => app_mode()] + (array)apply_filters('lma_config', []); }
/**
 * Bereich der aktuellen Anfrage: 'ausflug' (Ausflugsziele & Firmen-Incentives) oder 'schule' (Tirol erFAHREN).
 * Ein Plugin, eine Datenbank, ein Backend – der Shortcode der Seite legt fest, welcher Bereich öffentlich gezeigt wird
 * (die App schickt dann bei jeder API-Anfrage m=schule mit).
 */
function app_mode(): string { return 'ausflug'; } // ab 4.0 nur noch Ausflugsziele & Incentives
/** Name für E-Mails und Seitentitel je Bereich */
function brand(?string $mode = null): string { return ($mode ?? app_mode()) === 'schule' ? 'Tirol erFAHREN – Ledermair Reisen' : (string)setting('site_name', 'Ledermair Ausflugsziele'); }
function is_installed(): bool { return get_option('lma_db_version') !== false && (bool)get_option('lma_app_key'); }

function table_prefix(): string { global $wpdb; return $wpdb->prefix . 'lma_'; }
/** Tabellennamen in SQL mit Präfix versehen: FROM partners → FROM wp_lma_partners */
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

/* ---------- Anmeldung & CSRF ohne PHP-Session ----------
 * Bewusst ohne session_start(): Auf manchen WordPress-Hosts gehen PHP-Sessions verloren (Caching, mehrere Server,
 * andere Plugins mit eigener Session). Stattdessen zwei signierte Cookies:
 *  - lma_cs:   Zufallswert je Browser; das CSRF-Token ist dessen HMAC (Double-Submit)
 *  - lma_auth: Benutzer-ID + Ablauf + Passwort-Fingerabdruck, mit HMAC signiert (12 Stunden gültig)
 */
const AUTH_TTL = 43200;

function is_https(): bool { return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'); }
function sign(string $data): string { return hash_hmac('sha256', $data, 'lma|' . config()['app_key']); }
function set_cookie(string $name, string $value, int $expires = 0): void {
  $_COOKIE[$name] = $value;
  if (headers_sent()) return;
  setcookie($name, $value, ['expires' => $expires, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

/** CSRF-Token: HMAC des Browser-Cookies lma_cs (wird bei Bedarf angelegt) */
function csrf_token(): string {
  $c = (string)($_COOKIE['lma_cs'] ?? '');
  if (!preg_match('/^[a-f0-9]{32}$/', $c)) { $c = bin2hex(random_bytes(16)); set_cookie('lma_cs', $c); }
  return sign('csrf|' . $c);
}
function csrf_valid(string $tok): bool {
  $c = (string)($_COOKIE['lma_cs'] ?? '');
  return $tok !== '' && preg_match('/^[a-f0-9]{32}$/', $c) && hash_equals(sign('csrf|' . $c), $tok);
}

function pass_fp(string $hash): string { return substr(hash('sha256', $hash), 0, 12); }
/** Nach erfolgreicher Anmeldung/Registrierung: Anmelde-Cookie setzen */
function login_user(int $uid): void {
  $h = (string)q('SELECT pass_hash FROM users WHERE id=?', [$uid])->fetchColumn();
  $data = $uid . '.' . (time() + AUTH_TTL) . '.' . pass_fp($h);
  set_cookie('lma_auth', $data . '.' . sign('auth|' . $data));
  current_user(true);
}
function logout_user(): void { set_cookie('lma_auth', '', time() - 3600); unset($_COOKIE['lma_auth']); current_user(true); }

/** Angemeldeter App-Benutzer: Ledermair-Team über den WordPress-Login, Partner und Kunden über das App-Konto (Cookie lma_auth) */
function current_user(bool $reset = false): ?array {
  static $cache = false;
  if ($reset) $cache = false;
  if ($cache !== false) return $cache;
  // Im WordPress-Admin (adm=1) zählt immer der WordPress-Login, auf den Seiten zuerst das App-Konto
  $cache = !empty($_GET['adm']) ? (wp_team_user() ?? cookie_user()) : (cookie_user() ?? wp_team_user());
  return $cache;
}
function cookie_user(): ?array {
  $parts = explode('.', (string)($_COOKIE['lma_auth'] ?? ''));
  if (count($parts) !== 4) return null;
  [$uid, $exp, $fp, $sig] = $parts;
  if (!ctype_digit($uid) || !ctype_digit($exp) || (int)$exp < time() || !hash_equals(sign("auth|$uid.$exp.$fp"), $sig)) return null;
  $u = q('SELECT u.id,u.email,u.name,u.org,u.phone,u.role_id,u.active,u.pass_hash,r.name AS role_name,r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [(int)$uid])->fetch();
  if (!$u || (int)$u['active'] !== 1 || !hash_equals(pass_fp((string)$u['pass_hash']), $fp)) return null;
  unset($u['pass_hash']);
  $u['perms'] = role_perms((int)$u['role_id']); $u['wp'] = false;
  return $u;
}
/**
 * Ledermair-Team = WordPress-Benutzer: Administratoren (manage_options) bekommen die App-Rolle „Administrator“,
 * Redakteure (edit_pages) bzw. Benutzer mit dem Recht lma_team die Rolle „Mitarbeiter“. Ein passendes App-Konto
 * (gleiche E-Mail) wird bei Bedarf angelegt, damit Anfragen, Einträge usw. einem Konto zugeordnet werden können.
 */
function wp_team_user(): ?array {
  if (!function_exists('is_user_logged_in') || !is_user_logged_in()) return null;
  $wu = wp_get_current_user();
  $slug = user_can($wu, 'manage_options') ? 'admin' : ((user_can($wu, 'lma_team') || user_can($wu, 'edit_pages')) ? 'mitarbeiter' : null);
  if (!$slug || !is_email($wu->user_email)) return null;
  $role = q('SELECT id,name,slug FROM roles WHERE slug=?', [$slug])->fetch();
  if (!$role) return null;
  $email = mb_strtolower($wu->user_email);
  $sel = 'SELECT u.id,u.email,u.name,u.org,u.phone,u.role_id,u.active FROM users u WHERE u.email=?';
  $u = q($sel, [$email])->fetch();
  if (!$u) {
    q('INSERT INTO users (email,pass_hash,name,org,role_id) VALUES (?,?,?,?,?)', [$email, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $wu->display_name ?: $wu->user_login, 'Ledermair Reisen', $role['id']]);
    $u = q($sel, [$email])->fetch();
  }
  $u['role_id'] = (int)$role['id']; $u['role_name'] = $role['name']; $u['role_slug'] = $role['slug'];
  $u['perms'] = role_perms((int)$role['id']); $u['wp'] = true; $u['active'] = 1;
  return $u;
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

/** Adresse der WordPress-Seite mit dem Shortcode je Bereich (merkt sich das Plugin beim Anzeigen) */
function page_url(?string $mode = null): string {
  $mode ??= app_mode();
  $u = $mode === 'schule' ? get_option('lma_page_url_schule') : get_option('lma_page_url');
  if (!$u) $u = get_option('lma_page_url') ?: get_option('lma_page_url_schule'); // Fallback: irgendeine Seite mit dem Plugin
  return (string)($u ?: home_url('/'));
}
function site_url(): string { return rtrim(page_url(), '/'); }
/** Link auf die App-Seite, z. B. app_link('#backend') oder app_link('', ['reset' => $tok]); $mode wählt die Seite (Ausflugsziele bzw. Tirol erFAHREN) */
function app_link(string $hash = '', array $query = [], ?string $mode = null): string {
  $u = page_url($mode);
  if ($query) $u = add_query_arg(array_map('rawurlencode', $query), $u);
  return $u . $hash;
}

function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }

/** Bilder liegen im WordPress-Upload-Ordner unter /ledermair-ausflugsziele */
function upload_dir(): string { return rtrim(wp_upload_dir(null, false)['basedir'], '/') . '/ledermair-ausflugsziele'; }
function upload_base_url(): string { return rtrim(wp_upload_dir(null, false)['baseurl'], '/') . '/ledermair-ausflugsziele/'; }
