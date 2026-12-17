<?php
declare(strict_types=1);
/**
 * Ledermair Reisebuchung – gemeinsamer Kern (WordPress-Plugin und eigenständige Website).
 * Die Einstiegsdatei setzt vorher Env::$c (Datenbank, Tabellenpräfix, Upload-Ordner, Mail-Funktion).
 */
namespace Ledermair\Reisen;

use PDO; use PDOStatement; use PDOException; use RuntimeException; use Throwable; use DOMDocument; use DOMElement; use DOMNode;

if (!defined('LMR_LOADED')) define('LMR_LOADED', true);
const VERSION = '3.7.0';
date_default_timezone_set('Europe/Vienna');

final class Env { public static array $c = []; }
final class ApiError extends RuntimeException {
  public int $status;
  public function __construct(string $m, int $status = 400) { parent::__construct($m); $this->status = $status; }
}
function env(string $k, $d = null) { return Env::$c[$k] ?? $d; }
function fail(string $msg, int $code = 400): void { throw new ApiError($msg, $code); }

/* ---------- Datenbank ---------- */
function db(): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;
  $c = env('db');
  $host = (string)$c['host']; $extra = '';
  if (preg_match('/^(.*):(\d+)$/', $host, $m)) { $host = $m[1]; $extra = ';port=' . $m[2]; }
  elseif (preg_match('/^(.*):(\/.+)$/', $host, $m)) { $host = $m[1]; $extra = ';unix_socket=' . $m[2]; }
  $pdo = new PDO("mysql:host=$host$extra;dbname={$c['name']};charset=utf8mb4", (string)$c['user'], (string)$c['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
  return $pdo;
}
function t(string $name): string { return env('prefix', 'lmr_') . $name; }
/** SQL mit {tabelle}-Platzhaltern ausführen */
function q(string $sql, array $p = []): PDOStatement {
  $sql = preg_replace_callback('/\{([a-z_]+)\}/', fn($m) => '`' . t($m[1]) . '`', $sql);
  $st = db()->prepare($sql); $st->execute($p); return $st;
}
function one(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r ?: null; }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function val(string $sql, array $p = []) { return q($sql, $p)->fetchColumn(); }
function now(): string { return date('Y-m-d H:i:s'); }
function today(): string { return date('Y-m-d'); }

/* ---------- Einstellungen ---------- */
function setting(string $k, string $d = ''): string {
  static $cache = null;
  if ($k === '__reset') { $cache = null; return ''; }
  // ab 2.0.0: PayPal-Zugangsdaten aus WordPress, Stammdaten nach der Umstellung aus dem Core
  $o = env('setting_override'); if (is_callable($o) && ($v = $o($k)) !== null) return $v;
  if ($cache === null) { $cache = []; foreach (all('SELECT k,v FROM {settings}') as $r) $cache[$r['k']] = (string)$r['v']; }
  return array_key_exists($k, $cache) ? $cache[$k] : $d;
}
function setting_set(string $k, string $v): void {
  $w = env('setting_write'); if (is_callable($w) && $w($k, $v)) { setting('__reset'); return; }
  q('INSERT INTO {settings} (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)', [$k, $v]); setting('__reset');
}

/* ---------- Anmeldung (eigene Konten der App) ---------- */
function session(): void {
  if (session_status() === PHP_SESSION_ACTIVE) return;
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  session_name('lmr_sid');
  session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
  @session_start();
}
function user(): ?array {
  session();
  $id = (int)($_SESSION['lmr_uid'] ?? 0);
  if (!$id) return null;
  $u = one('SELECT id,email,name,active FROM {users} WHERE id=?', [$id]);
  return ($u && (int)$u['active']) ? $u : null;
}
function require_admin(): array {
  // WordPress: Anmeldung und Rechte über WordPress, CSRF über WP-Nonce
  $fn = env('auth_fn');
  if (is_callable($fn)) {
    $u = $fn(); if (!$u) fail('Bitte im WordPress-Admin mit einem berechtigten Benutzer anmelden.', 401);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !(env('csrf_check'))((string)($_SERVER['HTTP_X_LMR_CSRF'] ?? ''))) fail('Sitzung abgelaufen – bitte Seite neu laden.', 403);
    return $u;
  }
  $u = user();
  if (!$u) fail('Bitte melden Sie sich an.', 401);
  if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $tok = $_SERVER['HTTP_X_LMR_CSRF'] ?? '';
    if (!$tok || !hash_equals((string)($_SESSION['lmr_csrf'] ?? ''), (string)$tok)) fail('Sitzung abgelaufen – bitte Seite neu laden.', 403);
  }
  return $u;
}
function csrf(): string { session(); if (empty($_SESSION['lmr_csrf'])) $_SESSION['lmr_csrf'] = bin2hex(random_bytes(16)); return $_SESSION['lmr_csrf']; }

/* ---------- Hilfen ---------- */
function money(float $v): string { return '€ ' . number_format($v, (fmod(round($v * 100), 100) == 0.0) ? 0 : 2, ',', '.'); }
function r2(float $v): float { return round($v + 0.0, 2); }
function fmt_date(?string $iso, bool $weekday = true): string {
  if (!$iso) return '';
  $ts = strtotime($iso . ' 12:00:00'); $wd = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
  return ($weekday ? $wd[(int)date('w', $ts)] . ', ' : '') . date('d.m.Y', $ts);
}
function add_days(string $iso, int $n): string { return date('Y-m-d', strtotime($iso . ' 12:00:00') + $n * 86400); }
function hm(?string $t): string { return $t ? substr($t, 0, 5) : ''; }
function str(array $a, string $k, int $max = 500): string { return mb_substr(trim((string)($a[$k] ?? '')), 0, $max); }
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function upload_url(?string $f): string { return $f ? rtrim((string)env('upload_url'), '/') . '/' . rawurlencode($f) : ''; }

/* ---------- Bestuhlung: "11x4,5" → Reihen; Nummern je Reihe von links nach rechts ---------- */
function parse_rows(string $def): array {
  $out = [];
  foreach (explode(',', $def) as $p) {
    $p = trim(str_replace(['×', 'X'], 'x', $p)); if ($p === '') continue;
    if (preg_match('/^(\d+)\s*x\s*(\d+)$/', $p, $m)) { for ($i = 0; $i < min(40, (int)$m[1]); $i++) $out[] = (int)$m[2]; }
    elseif (ctype_digit($p)) $out[] = (int)$p;
  }
  return array_values(array_filter($out, fn($n) => $n > 0 && $n <= 6));
}
/**
 * Sitzplan als Reihen zu je 5 Feldern: links 2 | Mitte (Gang) | rechts 2.
 * S = Sitz, R = Sitz Reiseleitung (gesperrt), D = Tür, W = WC, . = leer/Gang.
 * Sitznummern laufen Reihe für Reihe von links nach rechts.
 */
const LAYOUT_RE = '/^[SRDW.]{5}$/';
function legacy_layout(string $rowsDef, int $doorMid, string $blocked): array {
  $map = [1 => 'S....', 2 => 'SS...', 3 => 'SS.S.', 4 => 'SS.SS', 5 => 'SSSSS', 6 => 'SSSSS'];
  $rows = [];
  foreach (parse_rows($rowsDef) as $i => $c) { $rows[] = $map[$c]; if ($doorMid && $doorMid === $i + 1) $rows[] = '...DD'; }
  $bl = array_map('intval', explode(',', $blocked)); $n = 0;
  foreach ($rows as &$r) { for ($k = 0; $k < 5; $k++) if ($r[$k] === 'S' && in_array(++$n, $bl, true)) $r[$k] = 'R'; } unset($r);
  return $rows;
}
function bus_layout(array $bus): array {
  static $cache = [];
  $key = ($bus['layout'] ?? '') . '|' . ($bus['rows_def'] ?? '') . '|' . ($bus['door_mid'] ?? '') . '|' . ($bus['blocked'] ?? '');
  if (isset($cache[$key])) return $cache[$key];
  $l = json_decode((string)($bus['layout'] ?? ''), true);
  if (!is_array($l) || !$l) $l = legacy_layout((string)($bus['rows_def'] ?? ''), (int)($bus['door_mid'] ?? 0), (string)($bus['blocked'] ?? ''));
  return $cache[$key] = array_values(array_filter($l, fn($r) => is_string($r) && preg_match(LAYOUT_RE, $r)));
}
function bus_total(array $bus): int { $n = 0; foreach (bus_layout($bus) as $r) $n += substr_count($r, 'S') + substr_count($r, 'R'); return $n; }
function bus_blocked(array $bus): array {
  $n = 0; $out = [];
  foreach (bus_layout($bus) as $r) for ($k = 0; $k < 5; $k++) { if ($r[$k] === 'S') $n++; elseif ($r[$k] === 'R') $out[] = ++$n; }
  return $out;
}
function bus_bookable(array $bus): int { return bus_total($bus) - count(bus_blocked($bus)); }

/* ---------- Preise (ab 3.0.0 über Preiskategorien, siehe price_cats/cat_price in api.php) ---------- */
/** Kompatibel zu 2.x: Preis einer Person nach „adult“/„child“ (erste passende Kategorie) */
function traveler_price(array $trip, array $adm, string $type, array $opts): float {
  $cats = price_cats($trip); $cat = $cats[0];
  foreach ($cats as $c) if ($c['is_child'] === ($type === 'child')) { $cat = $c; break; }
  return cat_price($cat, $adm, $opts);
}

/* ---------- HTML aus dem Editor filtern (Whitelist) ---------- */
function sanitize_html(string $html): string {
  $html = trim($html);
  if ($html === '') return '';
  $allowed = ['p' => [], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 'h2' => [], 'h3' => [], 'h4' => [],
    'ul' => [], 'ol' => [], 'li' => [], 'a' => ['href'], 'blockquote' => [], 'hr' => []];
  $drop = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'svg', 'math', 'head', 'title', 'meta', 'link', 'img', 'video', 'audio'];
  $doc = new DOMDocument();
  libxml_use_internal_errors(true);
  $doc->loadHTML('<?xml encoding="UTF-8"><html><body><div id="lmr-root">' . $html . '</div></body></html>', LIBXML_NONET);
  libxml_clear_errors();
  $root = $doc->getElementById('lmr-root');
  if (!$root) return '';
  $walk = function (DOMNode $node) use (&$walk, $allowed, $drop, $doc) {
    for ($i = $node->childNodes->length - 1; $i >= 0; $i--) {
      $c = $node->childNodes->item($i);
      if ($c->nodeType === XML_COMMENT_NODE || $c->nodeType === XML_PI_NODE) { $node->removeChild($c); continue; }
      if (!($c instanceof DOMElement)) continue;
      $tag = strtolower($c->tagName);
      if (in_array($tag, $drop, true)) { $node->removeChild($c); continue; }
      $walk($c);
      if (!isset($allowed[$tag])) { // unbekanntes Element auspacken (z. B. div, span, font)
        $block = in_array($tag, ['div', 'section', 'article', 'header', 'footer'], true);
        if ($block) { $p = $doc->createElement('p'); while ($c->firstChild) $p->appendChild($c->firstChild); $node->replaceChild($p, $c); }
        else { while ($c->firstChild) $node->insertBefore($c->firstChild, $c); $node->removeChild($c); }
        continue;
      }
      foreach (iterator_to_array($c->attributes) as $att) if (!in_array(strtolower($att->name), $allowed[$tag], true)) $c->removeAttribute($att->name);
      if ($tag === 'a') {
        $href = trim($c->getAttribute('href'));
        if (!preg_match('~^(https?://|mailto:|tel:)~i', $href)) $c->removeAttribute('href');
        else { $c->setAttribute('rel', 'noopener'); if (preg_match('~^https?://~i', $href)) $c->setAttribute('target', '_blank'); }
      }
    }
  };
  $walk($root);
  $out = '';
  foreach ($root->childNodes as $c) $out .= $doc->saveHTML($c);
  $out = preg_replace('~<p>(\s|&nbsp;|<br>)*</p>~', '', $out);
  return trim((string)$out);
}
function html_to_text(string $html): string {
  $s = preg_replace(['~<br\s*/?>~i', '~</li>~i', '~</(p|h2|h3|h4|ul|ol|blockquote|tr)>~i', '~<li[^>]*>~i', '~<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>~i'], ["\n", "\n", "\n\n", '• ', '$2 ($1)'], $html);
  $s = html_entity_decode(strip_tags((string)$s), ENT_QUOTES, 'UTF-8');
  return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $s)));
}

/* ---------- Bilder hochladen (GD, verkleinert, als JPEG gespeichert) ---------- */
function upload_image(array $file, int $maxW = 1600, int $thumbW = 0): string {
  if (($file['error'] ?? 1) !== UPLOAD_ERR_OK) fail('Upload fehlgeschlagen (Datei zu groß?).');
  if ($file['size'] > 15 * 1024 * 1024) fail('Das Bild ist größer als 15 MB.');
  $info = @getimagesize($file['tmp_name']);
  if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) fail('Bitte ein Bild im Format JPG, PNG oder WebP hochladen.');
  $src = @imagecreatefromstring((string)file_get_contents($file['tmp_name']));
  if (!$src) fail('Das Bild konnte nicht gelesen werden.');
  if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
    $o = (int)(@exif_read_data($file['tmp_name'])['Orientation'] ?? 1);
    if ($o === 3) $src = imagerotate($src, 180, 0); elseif ($o === 6) $src = imagerotate($src, -90, 0); elseif ($o === 8) $src = imagerotate($src, 90, 0);
  }
  $w = imagesx($src); $h = imagesy($src); $s = min(1, $maxW / $w);
  $nw = (int)round($w * $s); $nh = (int)round($h * $s);
  $dst = imagecreatetruecolor($nw, $nh);
  imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
  imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
  $dir = (string)env('upload_dir');
  if (!is_dir($dir) && !@mkdir($dir, 0755, true)) fail('Upload-Ordner fehlt und kann nicht angelegt werden.');
  $name = date('Ym') . '-' . bin2hex(random_bytes(6)) . '.jpg';
  if (!imagejpeg($dst, $dir . '/' . $name, 84)) fail('Bild konnte nicht gespeichert werden (Schreibrechte im Upload-Ordner prüfen).');
  if ($thumbW > 0) { // ab 3.5.0: Vorschaubild für die Fotogalerie (t-<name>)
    $s2 = min(1, $thumbW / $nw); $tw = (int)round($nw * $s2); $thh = (int)round($nh * $s2);
    $t = imagecreatetruecolor($tw, $thh); imagecopyresampled($t, $dst, 0, 0, 0, 0, $tw, $thh, $nw, $nh); imagejpeg($t, $dir . '/t-' . $name, 80);
  }
  return $name;
}
