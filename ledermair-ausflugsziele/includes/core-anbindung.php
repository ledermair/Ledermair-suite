<?php
declare(strict_types=1);
/**
 * Anbindung an den „Ledermair Suite Core“ (ab 4.0.0).
 *
 * Aus dem Core kommen: Bustypen (Sitzplätze, Fotos, Preise), Kalkulationssätze, Betriebshof, Route und Adresssuche,
 * Lenkzeit, Maut und die Standard-Kalkulation (ldm_kalkulation). Im Modul bleiben: Ausflugsziele, Incentives, Partner,
 * Eintritte, Rabattcodes, Parkgebühren, Anfragen und die Konten von Partnern und Kunden.
 * Zugriff nur über die ldm_-Funktionen und Hooks des Core.
 */
namespace Ledermair\Ausflugsziele;

if (!defined('ABSPATH')) exit;

const CORE_API = 3;  // benötigt: ldm_kalkulation, ldm_route mit „nur_schaetzung“, ldm_shortcodes
const MODUL = 'az';

/** Ist ein passender Core aktiv? */
function core_ok(): bool { return function_exists('ldm_core_api') && ldm_core_api() >= CORE_API; }

/* ---------- Anmeldung beim Core, Menü, Hinweis ---------- */
add_action('ldm_module_registrieren', function (): void {
  // Bildformate für die Bildbearbeitung des Core (ab API 11): Fotos 16:10, Logo frei
  if (function_exists('ldm_bildformat_registrieren')) {
    ldm_bildformat_registrieren('az_foto', ['label' => 'Foto', 'breite' => 1600, 'hoehe' => 1000, 'modul' => 'Ausflugsziele & Incentives', 'verwendung' => 'Karten in der Übersicht (16:10) und Bildergalerie']);
    ldm_bildformat_registrieren('az_logo', ['label' => 'Logo', 'breite' => 400, 'hoehe' => 400, 'frei' => true, 'ausgabe' => 'auto', 'modul' => 'Ausflugsziele & Incentives']);
  }
  ldm_modul_registrieren([
    'kuerzel' => MODUL, 'name' => 'Ausflugsziele & Incentives', 'version' => LMA_VERSION, 'api' => CORE_API,
    'menue' => 'lma-angebote', // ab Core 0.6: Menü unter „Ledermair“
    'rabattarten' => ['prozent', 'betrag', 'frei_km', 'anfahrt'], // ab Core 0.7: Rabattcodes unter Ledermair › Rabattcodes
    'shortcodes' => [
      ['tag' => 'ledermair_ausflugsziele', 'beschreibung' => 'Ausflugsziele mit Richtpreis für Bus und Eintritt, Anfrage und Partner-Bereich („Partner werden“).',
        'attribute' => ['bereich' => '„incentives“ startet mit den Firmen-Incentives', 'kopfzeile' => '„1“ zeigt wieder die Kopfzeile der App (Logo, Anmelden, Backend) – Standard: ohne', 'logo' => '„1“ zeigt das Ledermair-Logo (nur mit Kopfzeile)', 'footer' => '„1“ zeigt eine Fußzeile mit Hotline', 'theme' => '„light“ (Standard), „dark“ oder „auto“'],
        'beispiel' => '[ledermair_ausflugsziele]'],
      ['tag' => 'ledermair_incentives', 'beschreibung' => 'Kurzform für die Firmen-Incentives (gleich wie bereich="incentives").',
        'attribute' => ['kopfzeile' => '„1“ zeigt wieder die Kopfzeile der App – Standard: ohne', 'logo' => '„1“ zeigt das Ledermair-Logo (nur mit Kopfzeile)', 'theme' => '„light“, „dark“ oder „auto“'], 'beispiel' => '[ledermair_incentives]'],
    ],
  ]);
});
add_action('ldm_admin_menue', function (string $eltern): void {
  if (ldm_core_api() >= 6) return; // der Core ordnet das Menü selbst ein
  add_submenu_page($eltern, 'Ausflugsziele & Incentives', 'Ausflugsziele', 'edit_pages', 'admin.php?page=lma-angebote');
});
add_action('admin_notices', function (): void {
  if (core_ok() || !current_user_can('activate_plugins')) return;
  echo '<div class="notice notice-error"><p><b>Ausflugsziele &amp; Incentives:</b> Diese Version braucht das Plugin <b>„Ledermair Suite Core“</b> ab Version 0.3 (API-Stand ' . (int)CORE_API . '). Bis dahin zeigt der Rechner keine Preise, Anfragen sind weiter möglich.</p></div>';
});

/** Team-Recht „lma_team“ an die Rolle „Ledermair Team“ des Core vergeben (mehrfach aufrufbar). */
function caps_vergeben(): void {
  $role = get_role('ldm_team');
  if ($role && !$role->has_cap('lma_team')) $role->add_cap('lma_team');
}
add_action('ldm_core_geladen', function (): void { if (is_admin()) caps_vergeben(); });

/* ---------- Fuhrpark aus dem Core ---------- */
/** Bustypen für Ausflugsziele (Modul „az“ oder ohne Einschränkung), nach Sitzen sortiert – ohne Preise. */
function az_busse(): array {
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

/** Öffentliche Daten für das Frontend (ersetzt den alten „tarif“ – keine Preise). */
function public_tarif(): array {
  $hof = core_betriebshof();
  return ['depot' => $hof ? $hof['label'] : '', 'depotGeo' => $hof, 'busse' => az_busse(), 'sondermaut' => [], 'wochentag' => [0, 0, 0, 0, 0, 0, 0]];
}

/* ---------- Rabattcodes (ab 4.3.0): zentral unter Ledermair › Rabattcodes ---------- */
function core_rabatt(): bool { return function_exists('ldm_core_api') && ldm_core_api() >= 7 && function_exists('ldm_rabatt_pruefen'); }

/** Code über den Core prüfen; Rückgabe wie find_discount(). Art „frei_km“ heißt im Modul „freiKm“. */
function core_find_discount(string $code, string $date): array {
  if (trim($code) === '') return ['ok' => false, 'error' => ''];
  $p = ldm_rabatt_pruefen($code, MODUL, ['datum' => $date]);
  if (empty($p['ok'])) return ['ok' => false, 'error' => (string)($p['fehler'] ?? 'Dieser Code ist nicht gültig.')];
  $c = $p['code'];
  return ['ok' => true, 'rabatt' => ['id' => (int)$c['id'], 'code' => $c['code'], 'typ' => $c['art'] === 'frei_km' ? 'freiKm' : $c['art'], 'wert' => (float)$c['wert'], 'core' => true]];
}

/** Einmalig: Rabattcodes des Moduls in den Core übernehmen (gelten dann nur hier, wie bisher). */
function rabatt_uebernehmen(): void {
  if (get_option('lma_rabatt_zentral') || !is_installed()) return;
  $nicht = [];
  try {
    foreach (q('SELECT * FROM discounts ORDER BY id')->fetchAll() as $d) {
      $r = ldm_rabatt_anlegen(['code' => $d['code'], 'art' => $d['typ'] === 'freiKm' ? 'frei_km' : $d['typ'], 'wert' => (float)$d['wert'],
        'max_einloesungen' => (int)($d['max_uses'] ?? 0), 'eingeloest' => (int)($d['uses'] ?? 0), 'gueltig_ab' => (string)($d['von'] ?? ''), 'gueltig_bis' => (string)($d['bis'] ?? ''),
        'module' => [MODUL], 'notiz' => (string)($d['notiz'] ?? ''), 'aktiv' => (bool)(int)$d['aktiv']]);
      if (is_wp_error($r)) $nicht[] = $d['code'];
    }
    update_option('lma_rabatt_zentral', ['zeit' => current_time('mysql'), 'nicht' => $nicht], false);
  } catch (\Throwable $e) { error_log('[ledermair-ausflugsziele] Übernahme der Rabattcodes: ' . $e->getMessage()); }
}
add_action('ldm_module_registrieren', function (): void { if (core_rabatt() && is_admin()) rabatt_uebernehmen(); }, 30);
add_action('admin_notices', function (): void {
  $o = get_option('lma_rabatt_zentral');
  if (!is_array($o) || empty($o['nicht']) || !current_user_can('manage_options') || get_option('lma_rabatt_hinweis_weg')) return;
  if (isset($_GET['lma_rabatt_ok'])) { update_option('lma_rabatt_hinweis_weg', 1, false); return; }
  echo '<div class="notice notice-warning"><p><b>Ausflugsziele:</b> Diese Rabattcodes gab es unter Ledermair › Rabattcodes schon und wurden nicht übernommen: <code>' . esc_html(implode(', ', $o['nicht'])) . '</code>. Bitte dort prüfen. <a href="' . esc_url(add_query_arg('lma_rabatt_ok', 1)) . '">Hinweis ausblenden</a></p></div>';
});
