<?php
declare(strict_types=1);
/**
 * Anbindung an „Ledermair Suite Core“ (ab 2.0.0).
 *
 * - Busse: Nach der Umstellung (Einrichtung › „Auf Core-Fahrzeuge umstellen“) kommen die Busse mit Sitzplan aus
 *   Ledermair › Fahrzeuge. Bis dahin arbeitet die Reisebuchung unverändert mit ihren eigenen Bussen.
 * - Stammdaten (Firma, Telefon, Bank, AGB/Datenschutz): nach der Umstellung aus Ledermair › Einstellungen.
 * - PayPal-Zugangsdaten: in der WordPress-Option „ldm_rb_zahlung_paypal“ (optional Konstanten in wp-config.php).
 *
 * Zugriff auf den Core NUR über die ldm_-Funktionen und Hooks (siehe ARCHITEKTUR.md, Kapitel 7).
 */
namespace Ledermair\Reisen;

if (!defined('ABSPATH')) exit;

/** Benötigter API-Stand des Core */
const CORE_API = 1;

/** Reisebuchung-Einstellung => Core-Einstellung (gilt nach der Umstellung) */
const CORE_EINSTELLUNGEN = [
  'company' => ['firma', 'Firmenname'], 'phone' => ['telefon', 'Telefon'], 'bank_owner' => ['bank_inhaber', 'Kontoinhaber'], 'bank_name' => ['bank_name', 'Bank'],
  'bank_iban' => ['iban', 'IBAN'], 'bank_bic' => ['bic', 'BIC'], 'agb_url' => ['agb_url', 'Link AGB'], 'privacy_url' => ['datenschutz_url', 'Link Datenschutz'],
];
/** Reisebuchung-Einstellung => Schlüssel in der Option ldm_rb_zahlung_paypal */
const PAYPAL_FELDER = ['paypal_enabled' => 'aktiv', 'paypal_mode' => 'modus', 'paypal_client_id' => 'client_id', 'paypal_secret' => 'secret', 'paypal_hold' => 'reservierung'];
const PAYPAL_OPTION = 'ldm_rb_zahlung_paypal';

function core_ok(): bool { return function_exists('ldm_core_api') && ldm_core_api() >= CORE_API; }
/** Ab Core 0.13 (API 12): Zahlungsabwicklung (Rechnungsfristen, PayPal) und Stammdaten zentral im Core */
function core_zahlung(): bool { return function_exists('ldm_core_api') && ldm_core_api() >= 12 && function_exists('ldm_zahlung_starten'); }
/** Reisebuchung-Einstellung => Core-Einstellung für die Zahlungsabwicklung */
const CORE_ZAHLUNG = ['pay_days' => 'zahlungsziel_tage', 'pay_before' => 'zahlung_spaetestens_tage', 'paypal_client_id' => 'paypal_client_id', 'paypal_hold' => 'paypal_reservierung'];
/** Ist die Reisebuchung auf Core-Fahrzeuge und Core-Stammdaten umgestellt? */
function core_modus(): bool { return core_ok() && (int)get_option('lmr_core_modus', 0) === 1; }

/* ---------- Einstellungen umleiten (wird von setting() / setting_set() in app/core.php gefragt) ---------- */
function setting_override(string $k): ?string {
  if (core_zahlung()) { // ab 3.2.0: Stammdaten und Zahlung immer aus dem Core (auch vor der Umstellung auf Core-Fahrzeuge)
    if (isset(CORE_EINSTELLUNGEN[$k])) return (string)ldm_einstellung(CORE_EINSTELLUNGEN[$k][0], '');
    if (isset(CORE_ZAHLUNG[$k])) return (string)ldm_einstellung(CORE_ZAHLUNG[$k], '');
    if ($k === 'paypal_secret') return ''; // Geheimnis bleibt im Core
    if ($k === 'paypal_enabled') return isset(ldm_zahlungsarten()['paypal']) ? '1' : '0';
    if ($k === 'paypal_mode') return ldm_einstellung('paypal_test', true) ? 'sandbox' : 'live';
  }
  if (isset(PAYPAL_FELDER[$k])) return paypal_wert($k);
  if (isset(CORE_EINSTELLUNGEN[$k]) && core_modus()) return (string)ldm_einstellung(CORE_EINSTELLUNGEN[$k][0], '');
  return null;
}
/** true = erledigt (nicht in die eigene Tabelle schreiben) */
function setting_write(string $k, string $v): bool {
  if (core_zahlung() && (isset(CORE_EINSTELLUNGEN[$k]) || isset(CORE_ZAHLUNG[$k]) || isset(PAYPAL_FELDER[$k]))) return true; // wird unter Ledermair › Einstellungen gepflegt
  if (isset(PAYPAL_FELDER[$k])) { paypal_setzen($k, $v); return true; }
  return isset(CORE_EINSTELLUNGEN[$k]) && core_modus(); // wird unter Ledermair › Einstellungen gepflegt
}

function paypal_wert(string $k): string {
  if ($k === 'paypal_client_id' && defined('LDM_RB_PAYPAL_CLIENT_ID') && LDM_RB_PAYPAL_CLIENT_ID) return (string)LDM_RB_PAYPAL_CLIENT_ID;
  if ($k === 'paypal_secret' && defined('LDM_RB_PAYPAL_SECRET') && LDM_RB_PAYPAL_SECRET) return (string)LDM_RB_PAYPAL_SECRET;
  $o = get_option(PAYPAL_OPTION, null);
  if (!is_array($o)) { // noch nicht migriert (Update, aber noch kein Admin-Aufruf): alte Werte weiter verwenden
    try { $v = val('SELECT v FROM {settings} WHERE k=?', [$k]); if ($v !== false && $v !== null) return (string)$v; } catch (\Throwable $e) {}
    $o = [];
  }
  $std = ['paypal_enabled' => '0', 'paypal_mode' => 'sandbox', 'paypal_client_id' => '', 'paypal_secret' => '', 'paypal_hold' => '15'];
  return (string)($o[PAYPAL_FELDER[$k]] ?? $std[$k]);
}
function paypal_setzen(string $k, string $v): void {
  $o = get_option(PAYPAL_OPTION, []); $o = is_array($o) ? $o : [];
  $o[PAYPAL_FELDER[$k]] = $v;
  update_option(PAYPAL_OPTION, $o, false);
}
/** Einmalig beim Update: PayPal-Zugangsdaten aus der eigenen Tabelle in die WordPress-Option verschieben */
function paypal_migrieren(): void {
  if (get_option(PAYPAL_OPTION, null) !== null) return;
  $o = [];
  foreach (PAYPAL_FELDER as $alt => $neu) { $v = val('SELECT v FROM {settings} WHERE k=?', [$alt]); if ($v !== false && $v !== null) $o[$neu] = (string)$v; }
  add_option(PAYPAL_OPTION, $o, '', false);
  q("UPDATE {settings} SET v='' WHERE k IN ('paypal_secret','paypal_client_id')");
}

/**
 * Ab 3.2.0, einmalig: Bankverbindung, Firma/Kontakt, Links, Zahlungsfristen und PayPal-Zugang der Reisebuchung in die
 * Core-Einstellungen übernehmen (nur leere Felder, nichts wird überschrieben). Danach gilt nur noch Ledermair › Einstellungen.
 */
function zahlung_uebernehmen(): void {
  if (!core_zahlung() || get_option('lmr_zahlung_zentral') || !is_installed()) return;
  try {
    $roh = []; foreach (all('SELECT k,v FROM {settings}') as $r) $roh[$r['k']] = (string)$r['v'];
    $pp = get_option(PAYPAL_OPTION, []); $pp = is_array($pp) ? $pp : [];
    $w = [];
    foreach (CORE_EINSTELLUNGEN as $alt => [$neu]) if (($roh[$alt] ?? '') !== '') $w[$neu] = $roh[$alt];
    if (isset($w['iban'])) $w['iban'] = strtoupper((string)$w['iban']);
    if (($roh['pay_days'] ?? '') !== '' && (int)$roh['pay_days'] > 0) $w['zahlungsziel_tage'] = (int)$roh['pay_days'];
    if (($roh['pay_before'] ?? '') !== '' && (int)$roh['pay_before'] > 0) $w['zahlung_spaetestens_tage'] = (int)$roh['pay_before'];
    if (($pp['client_id'] ?? '') !== '') $w['paypal_client_id'] = (string)$pp['client_id'];
    if (($pp['secret'] ?? '') !== '') $w['paypal_secret'] = (string)$pp['secret'];
    if (($pp['client_id'] ?? '') !== '') { $w['paypal_aktiv'] = ($pp['aktiv'] ?? '0') === '1'; $w['paypal_test'] = ($pp['modus'] ?? 'sandbox') !== 'live'; }
    if (!empty($pp['reservierung'])) $w['paypal_reservierung'] = (int)$pp['reservierung'];
    // Bankverbindung nur, wenn im Core noch keine IBAN steht – sonst passen Inhaber/Bank nicht zusammen
    if ((string)ldm_einstellung('iban', '') !== '') unset($w['bank_inhaber'], $w['bank_name'], $w['iban'], $w['bic']);
    $ue = ldm_einstellungen_uebernehmen($w);
    update_option('lmr_zahlung_zentral', ['zeit' => current_time('mysql'), 'uebernommen' => $ue], false);
  } catch (\Throwable $e) { error_log('[ledermair-reisebuchung] Zahlung übernehmen: ' . $e->getMessage()); }
}
add_action('admin_init', __NAMESPACE__ . '\\zahlung_uebernehmen', 30);

/* ---------- Busse ---------- */
/** Fahrzeug aus dem Core in die Form einer Bus-Zeile der Reisebuchung bringen */
function fahrzeug_als_bus(array $f): array {
  $aus = $f['ausstattung'];
  if ($f['bustyp'] !== '' && ($bt = ldm_bustyp($f['bustyp']))) $aus = array_merge($bt['ausstattung_bustyp'], $aus);
  return ['id' => (int)$f['id'], 'name' => $f['name'], 'layout' => json_encode($f['sitzplan']), 'rows_def' => '', 'door_mid' => 0, 'blocked' => '',
    'equipment' => json_encode(array_values(array_intersect(EQUIPMENT, $aus))), 'style' => in_array($f['stil'], ['modern', 'klein', 'old'], true) ? $f['stil'] : 'modern',
    'image' => null, 'image_url' => (string)$f['foto_url'], 'sort' => (int)$f['reihenfolge'], 'aktiv' => (bool)$f['aktiv'], 'core' => true];
}
function bus_row(?int $id): ?array {
  if (!$id) return null;
  if (core_modus()) { $f = ldm_fahrzeug($id); return $f ? fahrzeug_als_bus($f) : null; }
  return one('SELECT * FROM {buses} WHERE id=?', [$id]);
}
/** Alle Busse (Core-Modus: alle Fahrzeuge, auch inaktive – bestehende Reisen können sie noch nutzen) */
function bus_all(): array {
  if (core_modus()) return array_map(__NAMESPACE__ . '\\fahrzeug_als_bus', ldm_fahrzeuge(['aktiv' => null]));
  return all('SELECT * FROM {buses} ORDER BY sort,id');
}

/* ---------- Hooks des Core ---------- */
add_action('ldm_module_registrieren', function () {
  // ab 2.6.0: Bildformate für die Bildbearbeitung des Core (ab API 11)
  if (function_exists('ldm_bildformat_registrieren')) {
    ldm_bildformat_registrieren('rb_reise', ['label' => 'Bild der Reise', 'breite' => 1920, 'hoehe' => 1080, 'modul' => 'Reisebuchung', 'verwendung' => 'Reisekarten (16:9) und Kopf der Reiseseite (Breitformat – Wichtiges in die Mitte)']);
    ldm_bildformat_registrieren('rb_bus', ['label' => 'Foto des Busses', 'breite' => 1200, 'hoehe' => 600, 'modul' => 'Reisebuchung']);
    ldm_bildformat_registrieren('rb_galerie', ['label' => 'Fotos der Reise (Galerie)', 'breite' => 1920, 'hoehe' => 1920, 'frei' => true, 'modul' => 'Reisebuchung', 'verwendung' => 'Fotogalerie auf der Reiseseite – Hoch- und Querformat, wird auf höchstens 1920 px verkleinert']);
  }
  ldm_modul_registrieren(['kuerzel' => 'rb', 'name' => 'Reisebuchung', 'version' => VERSION, 'api' => CORE_API, 'menue' => 'lmr-reisen', // „menue“: ab Core 0.6 unter „Ledermair“
    'rabattarten' => CODE_TYPES]); // ab Core 0.7: Rabattcodes zentral unter Ledermair › Rabattcodes
});
add_action('ldm_admin_menue', function (string $eltern) {
  if (ldm_core_api() >= 6) return; // der Core ordnet das Menü selbst ein
  add_submenu_page($eltern, 'Reisebuchung', 'Reisebuchung', current_user_can('lmr_manage') ? 'lmr_manage' : 'manage_options', 'admin.php?page=lmr-reisen');
});
/** Fahrzeug nicht löschen, solange Reisen es nutzen */
add_filter('ldm_fahrzeug_loeschen_erlaubt', function ($ok, $id) {
  if (is_wp_error($ok) || !core_modus()) return $ok;
  $n = (int)val('SELECT COUNT(*) FROM {trips} WHERE bus_id=?', [(int)$id]);
  return $n ? new \WP_Error('lmr_bus_belegt', "Das Fahrzeug ist $n Reise(n) der Reisebuchung zugewiesen und kann nicht gelöscht werden. Bitte zuerst bei den Reisen einen anderen Bus wählen – oder das Fahrzeug deaktivieren.") : $ok;
}, 10, 2);
/** Sitzplan-Änderung ablehnen, wenn gebuchte Plätze wegfallen oder gesperrt würden */
add_filter('ldm_sitzplan_aendern_erlaubt', function ($ok, $id, $neu, $alt) {
  if (is_wp_error($ok) || !core_modus()) return $ok;
  $bus = ['layout' => json_encode(array_values((array)$neu))];
  $tot = bus_total($bus); $bl = bus_blocked($bus);
  foreach (all("SELECT x.seat, t.title FROM {booking_travelers} x JOIN {bookings} b ON b.id=x.booking_id JOIN {trips} t ON t.id=x.trip_id WHERE t.bus_id=? AND b.status<>'cancelled'", [(int)$id]) as $x) {
    if ((int)$x['seat'] > $tot) return new \WP_Error('lmr_platz', 'Reisebuchung: Bei „' . $x['title'] . '“ ist Platz ' . $x['seat'] . ' gebucht – so viele Plätze muss das Fahrzeug behalten.');
    if (in_array((int)$x['seat'], $bl, true)) return new \WP_Error('lmr_platz', 'Reisebuchung: Platz ' . $x['seat'] . ' ist bei „' . $x['title'] . '“ gebucht und kann nicht gesperrt werden.');
  }
  return $ok;
}, 10, 4);

/* ---------- Umstellung ---------- */
/** Prüft, ob umgestellt werden kann. */
function umstellung_pruefen(): array {
  $zu = core_ok() ? ldm_import_zuordnung('reisebuchung') : [];
  $busse = []; $bereit = core_ok(); $hinweise = [];
  if (!core_ok()) $hinweise[] = 'Das Plugin „Ledermair Suite Core“ (mindestens API-Stand ' . CORE_API . ') ist nicht aktiv.';
  foreach (all('SELECT * FROM {buses} ORDER BY sort,id') as $b) {
    $reisen = (int)val('SELECT COUNT(*) FROM {trips} WHERE bus_id=?', [$b['id']]);
    $fid = isset($zu[(string)$b['id']]) ? (int)$zu[(string)$b['id']] : 0;
    $f = $fid && core_ok() ? ldm_fahrzeug($fid) : null;
    $probleme = [];
    if ($reisen && !$f) $probleme[] = $fid ? 'Das zugeordnete Fahrzeug Nr. ' . $fid . ' gibt es nicht mehr.' : 'Noch keinem Core-Fahrzeug zugeordnet (Ledermair › Import, Schritt 2).';
    $gleich = false;
    if ($f) {
      $gleich = bus_layout($b) === $f['sitzplan'];
      $neu = ['layout' => json_encode($f['sitzplan'])]; $tot = bus_total($neu); $bl = bus_blocked($neu);
      foreach (all("SELECT x.seat, t.title FROM {booking_travelers} x JOIN {bookings} bk ON bk.id=x.booking_id JOIN {trips} t ON t.id=x.trip_id WHERE t.bus_id=? AND bk.status<>'cancelled'", [$b['id']]) as $x) {
        if ((int)$x['seat'] > $tot || in_array((int)$x['seat'], $bl, true)) { $probleme[] = 'Gebuchter Platz ' . $x['seat'] . ' („' . $x['title'] . '“) ist im Fahrzeug „' . $f['name'] . '“ nicht buchbar.'; break; }
      }
    }
    if ($probleme) $bereit = false;
    $busse[] = ['id' => (int)$b['id'], 'name' => $b['name'], 'reisen' => $reisen, 'fahrzeug' => $f, 'gleich' => $gleich, 'probleme' => $probleme];
  }
  $einst = [];
  foreach (CORE_EINSTELLUNGEN as $k => [$ck, $label]) {
    $alt = (string)val('SELECT v FROM {settings} WHERE k=?', [$k]);
    $neu = core_ok() ? (string)ldm_einstellung($ck, '') : '';
    $norm = fn($s) => strtoupper(preg_replace('/\s+/', '', $s));
    $st = $alt === '' ? 'ok' : ($neu === '' ? 'fehlt' : ($norm($alt) === $norm($neu) ? 'ok' : 'anders'));
    if ($st === 'fehlt') $bereit = false;
    $einst[] = ['label' => $label, 'alt' => $alt, 'neu' => $neu, 'status' => $st];
  }
  return ['bereit' => $bereit, 'busse' => $busse, 'einstellungen' => $einst, 'hinweise' => $hinweise];
}
/** Reisen auf Core-Fahrzeuge umhängen (bisherige Bus-Nummer bleibt in bus_id_alt). */
function umstellen(): array {
  $p = umstellung_pruefen(); if (!$p['bereit']) fail('Die Umstellung ist noch nicht möglich – bitte die markierten Punkte erledigen.');
  $zu = ldm_import_zuordnung('reisebuchung');
  $pdo = db(); $pdo->beginTransaction();
  try {
    q('UPDATE {trips} SET bus_id_alt=bus_id');
    q('UPDATE {trips} SET bus_id=NULL WHERE bus_id IS NOT NULL');
    $n = 0;
    foreach ($zu as $alt => $fz) $n += q('UPDATE {trips} SET bus_id=? WHERE bus_id_alt=?', [(int)$fz, (int)$alt])->rowCount();
    $pdo->commit();
  } catch (\Throwable $e) { $pdo->rollBack(); throw $e; }
  update_option('lmr_core_modus', 1, true);
  return ['reisen' => $n];
}
/** Zurück auf die eigenen Busse. Neue Reisen (seit der Umstellung) werden über die Zuordnung zurückgeführt. */
function zuruecknehmen(): array {
  $zu = core_ok() ? ldm_import_zuordnung('reisebuchung') : [];
  $rueck = []; foreach ($zu as $alt => $fz) $rueck[(int)$fz] = $rueck[(int)$fz] ?? (int)$alt;
  $ohne = 0;
  $pdo = db(); $pdo->beginTransaction();
  try {
    foreach (all('SELECT id, bus_id, bus_id_alt FROM {trips}') as $t) {
      if ($t['bus_id_alt'] !== null) $neu = (int)$t['bus_id_alt'];
      elseif ($t['bus_id'] !== null && isset($rueck[(int)$t['bus_id']])) $neu = $rueck[(int)$t['bus_id']];
      else { $neu = null; if ($t['bus_id'] !== null) $ohne++; }
      q('UPDATE {trips} SET bus_id=?, bus_id_alt=NULL WHERE id=?', [$neu, $t['id']]);
    }
    $pdo->commit();
  } catch (\Throwable $e) { $pdo->rollBack(); throw $e; }
  update_option('lmr_core_modus', 0, true);
  return ['ohne_bus' => $ohne];
}

/* ---------- Hinweis, wenn der Core fehlt ---------- */
add_action('admin_notices', function () {
  if (core_ok() || !current_user_can('activate_plugins')) return;
  echo '<div class="notice notice-error"><p><b>Reisebuchung:</b> Diese Version braucht das Plugin <b>„Ledermair Suite Core“</b> (API-Stand ' . (int)CORE_API . ' oder neuer). Bitte installieren bzw. aktualisieren und aktivieren.</p></div>';
});

/* ---------- E-Mail (ab 2.1.0): Vorlagen, Versand und Protokoll zentral unter Ledermair › E-Mail ---------- */
/** Ab Core-API 5 gehen alle E-Mails der Reisebuchung über die zentrale E-Mail des Core. */
function core_mail(): bool { return function_exists('ldm_core_api') && ldm_core_api() >= 5 && function_exists('ldm_mail_vorbereiten'); }
const MAIL_MODUL = 'Reisebuchung';

/** Standardtexte für die zentrale Verwaltung: wie bisher, Gruß über {signatur} aus den Einstellungen */
function zentrale_standardtexte(): array {
  $alt = '<p>Herzliche Grüße<br>Ihr Team von {firma}<br>Telefon {telefon}</p>';
  $out = [];
  foreach (default_templates() as $k => [$s, $b]) $out[$k] = [$s, str_replace($alt, '<p>{signatur}</p>', $b)];
  return $out;
}

add_action('ldm_module_registrieren', function () {
  if (!core_mail()) return;
  $std = zentrale_standardtexte();
  foreach (TEMPLATES as $k => [$name, $desc]) {
    ldm_mail_vorlage_registrieren('rb_' . $k, ['modul' => MAIL_MODUL, 'name' => $k === 'intern' ? 'Neue Buchung (an das Team)' : $name, 'beschreibung' => $desc,
      'betreff' => $std[$k][0], 'text' => $std[$k][1], 'format' => 'html', 'empfaenger' => $k === 'intern' ? 'intern' : 'kunde',
      'gruppe' => $k === 'intern' ? 'An das Team' : 'An Kund:innen', 'platzhalter' => array_diff_key(PLACEHOLDERS, ['firma' => 1, 'telefon' => 1])]);
  }
  mail_uebernehmen();
}, 20);

/** Einmalig: in der Reisebuchung angepasste Texte und die Benachrichtigungs-Adresse in die zentralen Vorlagen übernehmen */
function mail_uebernehmen(): void {
  if (get_option('lmr_mail_zentral', '') === VERSION || !is_installed()) return;
  try {
    $std = default_templates(); $rows = [];
    foreach (all('SELECT * FROM {mail_templates}') as $t) $rows[$t['k']] = $t;
    foreach (TEMPLATES as $k => $_) {
      $d = []; $t = $rows[$k] ?? null;
      // ab 3.7.0: frühere Standardtexte gelten nicht als „angepasst“ (sonst würde ein alter Standard den neuen im Core überschreiben)
      $alt = ALTE_STANDARDTEXTE[$k] ?? [];
      $geaendert = $t && (trim((string)$t['subject']) !== $std[$k][0] || (trim((string)$t['body']) !== $std[$k][1] && !in_array(trim((string)$t['body']), $alt, true)));
      if ($geaendert) $d = ['betreff' => (string)$t['subject'], 'text' => (string)$t['body']];
      if ($t && isset($t['active']) && !(int)$t['active']) $d['aktiv'] = false;
      if ($k === 'intern') {
        $an = (string)val("SELECT v FROM {settings} WHERE k='notify_email'");
        if ($an !== '' && $an !== (string)ldm_einstellung('email_benachrichtigung', '')) $d['an'] = $an;
      }
      if ($d) ldm_mail_vorlage_uebernehmen('rb_' . $k, $d);
    }
    update_option('lmr_mail_zentral', VERSION, false);
  } catch (\Throwable $e) { error_log('[ledermair-reisebuchung] Übernahme der E-Mail-Texte: ' . $e->getMessage()); }
}

/**
 * Vorlage zu einer Buchung über den Core senden. $an leer bei „intern“ (Adresse aus der zentralen Vorlage).
 * $override: vom Team vor dem Versand bearbeiteter Betreff/Text (bereits ausgefüllt).
 */
function core_send_tpl(string $key, array $vals, string $an, ?array $override, string $bezug): array {
  $o = ['modul' => MAIL_MODUL, 'html' => $vals, 'bezug' => $bezug];
  if ($override) { $o['betreff'] = (string)($override['subject'] ?? ''); $o['inhalt'] = (string)($override['body'] ?? ''); }
  $f = ldm_mail_vorbereiten('rb_' . $key, [], $o);
  $ok = ldm_mail('rb_' . $key, $key === 'intern' ? '' : $an, [], $o);
  $betreff = is_wp_error($f) ? $key : $f['betreff'];
  return $ok ? ['ok' => true, 'via' => 'WordPress', 'subject' => $betreff] : ['ok' => false, 'subject' => $betreff, 'error' => 'Nicht versendet – Grund siehe Ledermair › E-Mail › Versandprotokoll (z. B. Vorlage abgeschaltet).'];
}
function core_render_tpl(string $key, array $vals): array {
  $f = ldm_mail_vorbereiten('rb_' . $key, [], ['html' => $vals]);
  if (is_wp_error($f)) fail($f->get_error_message());
  return ['subject' => $f['betreff'], 'body' => $f['inhalt']];
}

/* ---------- Rabattcodes (ab 2.3.0): zentral unter Ledermair › Rabattcodes ---------- */
/** Ab Core-API 7 kommen Rabattcodes und Gutscheine aus dem Core. */
function core_rabatt(): bool { return function_exists('ldm_core_api') && ldm_core_api() >= 7 && function_exists('ldm_rabatt_pruefen'); }

/** Einschränkung „nur für eine Reise“ im Formular des Core anbieten */
add_filter('ldm_rabatt_einschraenkungen', function ($e) {
  if (!core_rabatt() || !is_installed()) return $e;
  $opt = [];
  try { foreach (all("SELECT id,title,start_date FROM {trips} WHERE status<>'cancelled' ORDER BY start_date DESC LIMIT 300") as $t) $opt[(string)$t['id']] = fmt_date($t['start_date'], false) . ' · ' . $t['title']; } catch (\Throwable $x) {}
  $e['rb'] = ['reise' => ['label' => 'Nur für die Reise', 'optionen' => $opt]];
  return $e;
});

/** Code über den Core prüfen und in die Form der Reisebuchung bringen (type/value/balance/trip_id). */
function core_code_find(string $code, array $trip): array {
  $p = ldm_rabatt_pruefen($code, 'rb', ['datum' => (string)$trip['start_date']]);
  if (empty($p['ok'])) fail((string)($p['fehler'] ?? 'Dieser Code ist ungültig.'));
  $c = $p['code'];
  $reise = (int)($c['einschraenkung']['reise'] ?? 0);
  if ($reise && $reise !== (int)$trip['id']) fail('Dieser Code gilt für eine andere Reise.');
  return ['id' => (int)$c['id'], 'code' => $c['code'], 'type' => $c['art'], 'value' => (float)$c['wert'], 'balance' => $c['guthaben'], 'trip_id' => $reise ?: null, 'core' => true];
}

/** Einmalig: Codes der Reisebuchung in den Core übernehmen (gelten dann nur in der Reisebuchung, wie bisher). */
function rabatt_uebernehmen(): void {
  if (get_option('lmr_rabatt_zentral') || !is_installed()) return;
  $nicht = [];
  try {
    foreach (all('SELECT * FROM {codes} ORDER BY id') as $c) {
      $r = ldm_rabatt_anlegen(['code' => $c['code'], 'art' => $c['type'], 'wert' => (float)$c['value'], 'guthaben' => $c['balance'],
        'max_einloesungen' => (int)$c['max_uses'], 'eingeloest' => (int)$c['used'], 'gueltig_bis' => (string)$c['valid_until'], 'module' => ['rb'],
        'einschraenkung' => $c['trip_id'] ? ['rb' => ['reise' => (string)$c['trip_id']]] : [], 'notiz' => (string)$c['note'], 'aktiv' => (bool)(int)$c['active']]);
      if (is_wp_error($r)) $nicht[] = $c['code'];
    }
    update_option('lmr_rabatt_zentral', ['zeit' => current_time('mysql'), 'nicht' => $nicht], false);
  } catch (\Throwable $e) { error_log('[ledermair-reisebuchung] Übernahme der Codes: ' . $e->getMessage()); }
}
add_action('ldm_module_registrieren', function () { if (core_rabatt() && is_admin()) rabatt_uebernehmen(); }, 30);
add_action('admin_notices', function () {
  $o = get_option('lmr_rabatt_zentral');
  if (!is_array($o) || empty($o['nicht']) || !current_user_can('manage_options') || get_option('lmr_rabatt_hinweis_weg')) return;
  if (isset($_GET['lmr_rabatt_ok'])) { update_option('lmr_rabatt_hinweis_weg', 1, false); return; }
  echo '<div class="notice notice-warning"><p><b>Reisebuchung:</b> Diese Codes gab es unter Ledermair › Rabattcodes schon und wurden nicht übernommen: <code>' . esc_html(implode(', ', $o['nicht'])) . '</code>. Bitte dort prüfen. <a href="' . esc_url(add_query_arg('lmr_rabatt_ok', 1)) . '">Hinweis ausblenden</a></p></div>';
});
