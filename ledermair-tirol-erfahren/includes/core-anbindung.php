<?php
declare(strict_types=1);
/**
 * Anbindung an den „Ledermair Suite Core“ (ab 2.0.0).
 *
 * Aus dem Core kommen: Bustypen (Sitzplätze, Fotos), Betriebshof, Route und Adresssuche, Maut, Lenkzeit,
 * Fahrtkosten für die Anfahrt (Ledermair-Sätze) und der OpenRouteService-Schlüssel.
 * Im Modul bleiben: Touren, WKO-Preistabelle, Förderung, Guide, Anfragen, Konten der Schulen.
 * Zugriff nur über die ldm_-Funktionen und Hooks des Core.
 */
namespace Ledermair\TirolErfahren;

if (!defined('ABSPATH')) exit;

const CORE_API = 3;      // benötigt: ldm_route mit „nur_schaetzung“, ldm_fahrtkosten, ldm_maut, ldm_shortcodes
const MODUL = 'te';
const CAP_TEAM = 'ldm_te_backend';

/** Ist ein passender Core aktiv? */
function core_ok(): bool { return function_exists('ldm_core_api') && ldm_core_api() >= CORE_API; }

/* ---------- Anmeldung beim Core, Menü, Hinweis ---------- */
add_action('ldm_module_registrieren', function (): void {
  // Bildformate für die Bildbearbeitung des Core (ab API 11): Fotos 16:10, Logo frei
  if (function_exists('ldm_bildformat_registrieren')) {
    ldm_bildformat_registrieren('te_foto', ['label' => 'Foto', 'breite' => 1600, 'hoehe' => 1000, 'modul' => 'Tirol erFAHREN', 'verwendung' => 'Karten in der Übersicht (16:10) und Bildergalerie']);
    ldm_bildformat_registrieren('te_logo', ['label' => 'Logo', 'breite' => 400, 'hoehe' => 400, 'frei' => true, 'ausgabe' => 'auto', 'modul' => 'Tirol erFAHREN']);
  }
  ldm_modul_registrieren([
    'kuerzel' => MODUL, 'name' => 'Tirol erFAHREN', 'version' => LTE_VERSION, 'api' => CORE_API,
    'menue' => 'lte-touren', // ab Core 0.6: Menü unter „Ledermair“
    'shortcodes' => [[
      'tag' => 'tirol_erfahren',
      'beschreibung' => 'Touren-Katalog mit Preisrechner nach WKO-Preistabelle, Förderung und Anfrage. Das Team-Backend öffnet sich auf derselben Seite über „Backend“.',
      'attribute' => ['kopfzeile' => '„1“ zeigt wieder die Kopfzeile der App (Logo, Anmelden, Backend) – Standard: ohne', 'logo' => '„0“ blendet das Ledermair-Logo aus (nur mit Kopfzeile)', 'footer' => '„0“ blendet die Fußzeile der App aus', 'theme' => '„light“ (Standard), „dark“ oder „auto“ (nach Geräte-Einstellung)'],
      'beispiel' => '[tirol_erfahren logo="0"]',
    ]],
  ]);
});
add_action('ldm_admin_menue', function (string $eltern): void {
  if (ldm_core_api() >= 6) return; // der Core ordnet das Menü selbst ein
  add_submenu_page($eltern, 'Tirol erFAHREN', 'Tirol erFAHREN', CAP_TEAM, 'admin.php?page=lte-touren');
});
add_action('admin_notices', function (): void {
  if (core_ok() || !current_user_can('activate_plugins')) return;
  echo '<div class="notice notice-error"><p><b>Tirol erFAHREN:</b> Diese Version braucht das Plugin <b>„Ledermair Suite Core“</b> ab Version 0.3 (API-Stand ' . (int)CORE_API . '). Bis dahin zeigt der Rechner keine Preise, Anfragen sind weiter möglich.</p></div>';
});

/* ---------- Rechte: Team-Zugang über den WordPress-Login ---------- */
/** Recht „Tirol erFAHREN – Backend“ an Administratoren und die Rolle „Ledermair Team“ vergeben (mehrfach aufrufbar). */
function caps_vergeben(): void {
  foreach (['administrator', 'ldm_team'] as $r) { $role = get_role($r); if ($role && !$role->has_cap(CAP_TEAM)) $role->add_cap(CAP_TEAM); }
}

/** App-Rolle für den angemeldeten WordPress-Benutzer: admin (WordPress-Admin), mitarbeiter (Recht ldm_te_backend) oder null. */
function wp_team_rolle(): ?string {
  if (!function_exists('is_user_logged_in') || !is_user_logged_in()) return null;
  if (current_user_can('manage_options')) return 'admin';
  if (current_user_can(CAP_TEAM)) return 'mitarbeiter';
  return null;
}

/**
 * Konto in der App für den angemeldeten WordPress-Benutzer (wird bei Bedarf angelegt; Zuordnung über die E-Mail-Adresse).
 * Das Passwort dieses Kontos ist zufällig – angemeldet wird immer über WordPress.
 */
function wp_team_konto(): ?int {
  static $id = false;
  if ($id !== false) return $id;
  $id = null;
  $slug = wp_team_rolle(); if (!$slug) return null;
  $wu = wp_get_current_user(); $email = mb_strtolower((string)$wu->user_email);
  if (!is_email($email)) return null;
  $role = (int)q('SELECT id FROM roles WHERE slug=?', [$slug])->fetchColumn(); if (!$role) return null;
  $row = q('SELECT id, role_id, active FROM users WHERE email=?', [$email])->fetch();
  if (!$row) {
    q('INSERT INTO users (email,pass_hash,name,role_id) VALUES (?,?,?,?)', [$email, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), mb_substr((string)$wu->display_name, 0, 150), $role]);
    $id = (int)db()->lastInsertId();
  } else {
    if ((int)$row['role_id'] !== $role || (int)$row['active'] !== 1) q('UPDATE users SET role_id=?, active=1 WHERE id=?', [$role, $row['id']]);
    $id = (int)$row['id'];
  }
  return $id;
}

/* ---------- Fuhrpark aus dem Core ---------- */
/** Bustypen für Tirol erFAHREN (Modul „te“ oder ohne Einschränkung), nach Sitzen sortiert – ohne Preise. */
function te_busse(): array {
  if (!core_ok()) return [];
  $out = [];
  foreach (ldm_bustypen(['modul' => MODUL]) as $b) {
    if ((int)$b['sitze'] < 1) continue;
    $out[] = ['id' => (string)$b['id'], 'name' => (string)$b['name'], 'seats' => (int)$b['sitze'], 'fotoUrl' => $b['foto_url'] ?: null];
  }
  usort($out, fn($a, $b) => $a['seats'] <=> $b['seats']);
  return $out;
}

/** Betriebshof aus den Kalkulationssätzen des Core. */
function core_betriebshof(): ?array {
  if (!core_ok()) return null;
  $h = (array)(ldm_saetze()['betriebshof'] ?? []);
  if (!is_numeric($h['lat'] ?? null) || !is_numeric($h['lng'] ?? null)) return null;
  return ['lat' => (float)$h['lat'], 'lng' => (float)$h['lng'], 'label' => (string)($h['adresse'] ?? '')];
}

/** Öffentliche Fuhrpark-Daten für das Frontend (ersetzt den alten „tarif“ – keine Preise). */
function public_tarif(): array {
  $hof = core_betriebshof();
  return [
    'depot' => $hof ? $hof['label'] : '', 'depotGeo' => $hof,
    'busse' => te_busse(), 'sondermaut' => [], 'wochentag' => [0, 0, 0, 0, 0, 0, 0],
  ];
}

/* ---------- Ab 2.6.0: Kontakt, Datenschutz und Stornobedingungen aus dem Core ---------- */

/** Firma, Telefon und Kontakt-E-Mail aus Ledermair › Einstellungen (ohne Core: Standardwerte) */
function kontakt(): array {
  $g = fn(string $k, string $d): string => function_exists('ldm_einstellung') ? (trim((string)ldm_einstellung($k, '')) ?: $d) : $d;
  return ['firma' => $g('firma', 'Ledermair Reisen'), 'telefon' => $g('telefon', '05242 66 3 55'), 'email' => $g('email', 'reisen@ledermair.at')];
}

/** Link und Version der Datenschutzerklärung aus dem Core */
function datenschutz(): array {
  if (!function_exists('ldm_einstellung')) return ['url' => '', 'version' => ''];
  return ['url' => (string)ldm_einstellung('datenschutz_url', ''), 'version' => (string)ldm_einstellung('datenschutz_version', '1')];
}

/** Gewählte Stornobedingung (Standard „Mietbus mit Kapitän“ – Schulfahrt mit unserem Fahrer) */
function storno(): ?array {
  if (!function_exists('ldm_stornobedingung')) return null;
  $k = (string)setting('storno_profil', 'mietbus') ?: 'mietbus';
  $b = ldm_stornobedingung($k) ?: ldm_stornobedingung('mietbus');
  return $b ? $b + ['schluessel' => $k] : null;
}
function storno_text(): string { $b = storno(); return $b ? $b['name'] . ': ' . $b['text'] : ''; }
