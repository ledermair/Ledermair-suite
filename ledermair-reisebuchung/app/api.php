<?php
declare(strict_types=1);
/** JSON-API: ?r=public/… (Kunden) und ?r=admin/… (Backend, Anmeldung + CSRF) */
namespace Ledermair\Reisen;

use PDOException; use Throwable;

const COUNTRIES = ['AT' => 'Österreich', 'DE' => 'Deutschland', 'IT' => 'Italien', 'CH' => 'Schweiz', 'SI' => 'Slowenien', 'CZ' => 'Tschechien', 'HU' => 'Ungarn', 'HR' => 'Kroatien', 'FR' => 'Frankreich'];
const EQUIPMENT = ['wc', 'koffer', 'lift', 'klima', 'kuehl', 'wlan', 'usb', 'kaffee', 'monitor', 'gurt', 'lampe', 'panorama', 'oldtimer'];
const CODE_TYPES = ['prozent', 'betrag', 'frei', 'gutschein'];

function input(): array {
  static $in = null;
  if ($in !== null) return $in;
  $raw = file_get_contents('php://input');
  $in = ($raw && str_starts_with(trim($raw), '{')) ? (json_decode($raw, true) ?: []) : $_POST;
  return $in;
}
function out($data, int $code = 200): void {
  if (!headers_sent()) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); }
  echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function dispatch(): void {
  $r = trim((string)($_GET['r'] ?? ''), '/');
  try {
    if (str_starts_with($r, 'public/')) { out(route_public(substr($r, 7))); return; }
    if (str_starts_with($r, 'auth/')) { out(route_auth(substr($r, 5))); return; }
    if (str_starts_with($r, 'admin/')) { $u = require_admin(); $res = route_admin(substr($r, 6), $u); if ($res !== null) out($res); return; }
    fail('Unbekannte Anfrage.', 404);
  } catch (ApiError $e) { out(['error' => $e->getMessage()], $e->status); }
  catch (Throwable $e) { error_log('[ledermair-reisen] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()); out(['error' => 'Interner Fehler. Bitte später erneut versuchen.'], 500); }
}

/* ---------- gemeinsame Abfragen ---------- */
/** Zusatzleistungen (bis 2.x „Eintritte“): mode incl = immer dabei, opt = wählbar; unit person|buchung; pay online|vorort */
function admissions(int $tripId): array {
  return array_map(fn($a) => ['id' => (int)$a['id'], 'name' => $a['name'], 'description' => (string)($a['description'] ?? ''), 'price_adult' => (float)$a['price_adult'],
    'price_child' => $a['price_child'] === null ? null : (float)$a['price_child'], 'mode' => $a['mode'], 'unit' => ($a['unit'] ?? '') === 'buchung' ? 'buchung' : 'person',
    'pay' => ($a['pay'] ?? '') === 'vorort' ? 'vorort' : 'online'],
    all('SELECT * FROM {trip_admissions} WHERE trip_id=? ORDER BY sort,id', [$tripId]));
}
/** Preiskategorien einer Reise (ab 3.0.0), z. B. Erwachsene, Kinder 6–14 Jahre, Senioren */
function price_cats(array $trip): array {
  $c = array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name'], 'note' => $p['note'], 'price' => (float)$p['price'], 'is_child' => (bool)(int)$p['is_child']],
    all('SELECT * FROM {trip_prices} WHERE trip_id=? ORDER BY sort,id', [(int)$trip['id']]));
  return $c ?: [['id' => 0, 'name' => 'Erwachsene', 'note' => '', 'price' => (float)$trip['price'], 'is_child' => false]];
}
/** Preis einer Zusatzleistung für eine Person dieser Kategorie */
function adm_price(array $a, ?array $cat): float { return $cat && $cat['is_child'] && $a['price_child'] !== null ? (float)$a['price_child'] : (float)$a['price_adult']; }
/** Online zu zahlender Preis einer Person: Fahrpreis der Kategorie + Zusatzleistungen pro Person (inklusive bzw. gewählt) */
function cat_price(array $cat, array $adm, array $opts): float {
  $p = (float)$cat['price'];
  foreach ($adm as $a) if ($a['unit'] === 'person' && $a['pay'] === 'online' && ($a['mode'] === 'incl' || in_array((int)$a['id'], $opts, true))) $p += adm_price($a, $cat);
  return r2($p);
}
function booked_count(int $tripId): int { return (int)val("SELECT COUNT(*) FROM {booking_travelers} t JOIN {bookings} b ON b.id=t.booking_id WHERE t.trip_id=? AND b.status<>'cancelled'", [$tripId]); }
// bus_row() und bus_all(): siehe includes/core-anbindung.php (eigene Busse oder Core-Fahrzeuge)
function bus_out(array $b): array {
  return ['id' => (int)$b['id'], 'name' => $b['name'], 'layout' => bus_layout($b), 'blocked' => bus_blocked($b), 'equipment' => json_decode((string)$b['equipment'], true) ?: [], 'style' => $b['style'], 'image' => $b['image'], 'image_url' => $b['image_url'] ?? upload_url($b['image']),
    'total' => bus_total($b), 'bookable' => bus_bookable($b)];
}
function trip_prices(array $trip, array $adm): array {
  $cats = price_cats($trip);
  $out = array_map(fn($c) => $c + ['total' => cat_price($c, $adm, [])], $cats);
  $erw = $out[0]; foreach ($out as $c) if (!$c['is_child']) { $erw = $c; break; }
  $kind = null; foreach ($out as $c) if ($c['is_child']) { $kind = $c; break; }
  return ['adult' => $erw['total'], 'child' => $kind ? $kind['total'] : $erw['total'], 'kids' => (bool)$kind, 'min' => min(array_column($out, 'total')), 'cats' => $out];
}
function due_date(string $created, string $start, ?string $fix = null): string {
  // ab 3.6.0: festes Zahlungsziel der Reise (Datum) – gilt, solange es nicht vor dem Buchungstag liegt
  if ($fix && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fix) && $fix >= substr($created, 0, 10)) return $fix;
  $a = add_days(substr($created, 0, 10), (int)setting('pay_days', '14')); $z = add_days($start, -(int)setting('pay_before', '7'));
  $d = min($a, $z); return max($d, substr($created, 0, 10));
}
function code_find(string $code, array $trip): array {
  if (function_exists(__NAMESPACE__ . '\\core_rabatt') && core_rabatt()) return core_code_find($code, $trip);
  $c = one('SELECT * FROM {codes} WHERE code=?', [strtoupper(trim($code))]);
  if (!$c) fail('Diesen Code kennen wir leider nicht.');
  if (!(int)$c['active']) fail('Dieser Code ist nicht mehr aktiv.');
  if ($c['valid_until'] && $c['valid_until'] < today()) fail('Dieser Code ist am ' . fmt_date($c['valid_until'], false) . ' abgelaufen.');
  if ((int)$c['max_uses'] && (int)$c['used'] >= (int)$c['max_uses']) fail('Dieser Code wurde bereits vollständig eingelöst.');
  if ($c['trip_id'] && (int)$c['trip_id'] !== (int)$trip['id']) fail('Dieser Code gilt für eine andere Reise.');
  if ($c['type'] === 'gutschein' && (float)$c['balance'] <= 0) fail('Dieser Gutschein hat kein Guthaben mehr.');
  return $c;
}
/** $basis: je Person der Preis ohne gewählte Zusatzleistungen (Fahrt + inklusive) – für Freikarten */
function code_discount(array $c, array $trip, array $adm, array $basis, float $sub): float {
  $v = 0.0;
  switch ($c['type']) {
    case 'prozent': $v = $sub * (float)$c['value'] / 100; break;
    case 'betrag': $v = (float)$c['value']; break;
    case 'frei': $base = array_map(fn($t) => is_numeric($t) ? (float)$t : traveler_price($trip, $adm, (string)$t, []), $basis); rsort($base); $v = array_sum(array_slice($base, 0, max(1, (int)$c['value']))); break;
    case 'gutschein': $v = (float)$c['balance']; break;
  }
  return r2(min($v, $sub));
}
function code_label(array $c): string {
  return match ($c['type']) { 'prozent' => rtrim(rtrim(number_format((float)$c['value'], 2, ',', ''), '0'), ',') . ' % Ermäßigung', 'betrag' => money((float)$c['value']) . ' Ermäßigung',
    'frei' => ((int)$c['value'] > 1 ? (int)$c['value'] . ' Freikarten' : 'Freikarte') . ' (Fahrt + inkl. Eintritte)', default => 'Gutschein, Guthaben ' . money((float)$c['balance']) };
}

/* ---------- öffentlich ---------- */
function route_public(string $r): array {
  switch ($r) {
    case 'config':
      $cats = all('SELECT id,name FROM {categories} WHERE active=1 ORDER BY sort,name');
      return ['categories' => array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name']], $cats), 'countries' => COUNTRIES,
        'company' => setting('company'), 'phone' => setting('phone'), 'agb_url' => setting('agb_url'), 'privacy_url' => setting('privacy_url'),
        'max_persons' => (int)setting('max_persons', '20'), 'pay_days' => (int)setting('pay_days', '14'), 'pay_before' => (int)setting('pay_before', '7'),
        'paypal' => pp_browser(),
        'zahlungsarten' => zahlungsarten_oeffentlich()];

    case 'trips':
      expire_pending();
      $trips = all("SELECT t.*, c.name AS cat FROM {trips} t LEFT JOIN {categories} c ON c.id=t.category_id WHERE t.status='online' AND t.start_date>=? ORDER BY t.start_date", [today()]);
      $out = [];
      foreach ($trips as $t) {
        $adm = admissions((int)$t['id']); $bus = bus_row((int)$t['bus_id']); $booked = booked_count((int)$t['id']);
        $out[] = ['id' => (int)$t['id'], 'title' => $t['title'], 'category_id' => (int)$t['category_id'], 'cat' => $t['cat'], 'country' => $t['country'], 'start_date' => $t['start_date'], 'end_date' => $t['end_date'],
          'short_text' => $t['short_text'], 'image_url' => upload_url($t['image']), 'prices' => trip_prices($t, $adm), 'incl' => (bool)array_filter($adm, fn($a) => $a['mode'] === 'incl' && $a['pay'] === 'online' && $a['unit'] === 'person'),
          'free' => $bus ? bus_bookable($bus) - $booked : 0, 'show_free' => (bool)(int)$t['show_free'], 'room_mode' => (bool)(int)$t['room_mode']];
      }
      return ['trips' => $out];

    case 'trip':
      expire_pending();
      $id = (int)($_GET['id'] ?? 0);
      $t = one('SELECT t.*, c.name AS cat FROM {trips} t LEFT JOIN {categories} c ON c.id=t.category_id WHERE t.id=?', [$id]);
      if (!$t || ($t['status'] !== 'online' && !user())) fail('Diese Reise ist nicht (mehr) verfügbar.', 404);
      $adm = admissions($id); $bus = bus_row((int)$t['bus_id']);
      if (!$bus) fail('Für diese Reise ist noch kein Bus hinterlegt.', 404);
      $stops = all('SELECT s.id, s.name, ts.dep_time, ts.ret_time FROM {trip_stops} ts JOIN {stops} s ON s.id=ts.stop_id WHERE ts.trip_id=? ORDER BY ts.dep_time', [$id]);
      $taken = array_map('intval', q("SELECT t.seat FROM {booking_travelers} t JOIN {bookings} b ON b.id=t.booking_id WHERE t.trip_id=? AND b.status<>'cancelled'", [$id])->fetchAll(\PDO::FETCH_COLUMN));
      return ['trip' => ['id' => $id, 'title' => $t['title'], 'cat' => $t['cat'], 'country' => $t['country'], 'start_date' => $t['start_date'], 'end_date' => $t['end_date'], 'price' => (float)$t['price'],
        'single_supp' => $t['single_supp'] !== null ? (float)$t['single_supp'] : null, 'child_age' => $t['child_age'], 'min_pax' => (int)$t['min_pax'], 'short_text' => $t['short_text'],
        'description' => (string)$t['description'], 'services' => (string)$t['services'], 'image_url' => upload_url($t['image']), 'status' => $t['status'], 'bookable' => $t['status'] === 'online' && $t['start_date'] >= today(),
        'admissions' => $adm, 'prices' => trip_prices($t, $adm), 'cats' => price_cats($t),
        'seat_select' => (bool)(int)$t['seat_select'], 'show_min' => (bool)(int)$t['show_min'], 'show_free' => (bool)(int)$t['show_free'], 'room_mode' => (bool)(int)$t['room_mode'], 'kurz_url' => kurz_url((string)$t['slug']), 'pay_until' => $t['pay_until'] ?: null, 'storno' => function_exists('ldm_stornobedingung') && ($sp = ldm_stornobedingung(storno_profil($t))) ? $sp['text'] : '', 'gallery' => array_map(fn($g) => ['url' => $g['url'], 'thumb' => $g['thumb'], 'text' => $g['text']], galerie($t['gallery'] ?? '')),
        'stops' => array_map(fn($s) => ['id' => (int)$s['id'], 'name' => $s['name'], 'dep' => hm($s['dep_time']), 'ret' => hm($s['ret_time'])], $stops),
        'bus' => bus_out($bus), 'taken' => $taken, 'booked' => count($taken)]];

    case 'code':
      $in = input(); $t = one("SELECT * FROM {trips} WHERE id=? AND status='online'", [(int)($in['trip_id'] ?? 0)]);
      if (!$t) fail('Reise nicht gefunden.');
      $c = code_find((string)($in['code'] ?? ''), $t); $adm = admissions((int)$t['id']);
      $types = array_map(fn($x) => ($x['type'] ?? '') === 'child' ? 'child' : 'adult', (array)($in['travelers'] ?? []));
      return ['code' => $c['code'], 'type' => $c['type'], 'value' => (float)$c['value'], 'balance' => $c['balance'] !== null ? (float)$c['balance'] : null, 'label' => code_label($c)];

    case 'book': expire_pending(); return book(input());
    case 'zahlung/rueckkehr':
      $in = input(); $b = one('SELECT * FROM {bookings} WHERE id=?', [(int)($in['booking_id'] ?? 0)]);
      if (!$b || !$b['access_token'] || !hash_equals((string)$b['access_token'], (string)($in['token'] ?? ''))) fail('Buchung nicht gefunden.', 404);
      $a = zahlungsart($b['pay_method']); if (!$a || $a->ablauf() !== 'weiterleitung') fail('Buchung nicht gefunden.', 404);
      if ($b['status'] === 'paid') return zahlung_ergebnis($b);
      if ($b['status'] !== 'pending') fail('Die Reservierung ist abgelaufen oder wurde abgebrochen. Es wurde nichts abgebucht – bitte buchen Sie erneut.', 410);
      $r = $a->pruefen($b);
      if (($r['status'] ?? '') === 'bezahlt') { zahlung_bezahlt((int)$b['id'], $a->schluessel(), (string)($r['referenz'] ?? '')); return zahlung_ergebnis(one('SELECT * FROM {bookings} WHERE id=?', [$b['id']])); }
      if (($r['status'] ?? '') === 'abgebrochen') { cancel_pending($b, $a->name() . '-Zahlung abgebrochen'); fail('Die Zahlung wurde abgebrochen. Es wurde nichts abgebucht.', 402); }
      return ['offen' => true, 'message' => 'Ihre Zahlung wird noch bestätigt. Bitte laden Sie die Seite in einer Minute neu – Sie erhalten außerdem eine E-Mail.'];
    case 'paypal/capture':
    case 'paypal/cancel':
    case 'paypal/invoice':
      $in = input(); $b = one('SELECT * FROM {bookings} WHERE id=?', [(int)($in['booking_id'] ?? 0)]);
      if (!$b || !$b['access_token'] || !hash_equals((string)$b['access_token'], (string)($in['token'] ?? ''))) fail('Buchung nicht gefunden.', 404);
      if ($r === 'paypal/capture') {
        if ($b['status'] === 'paid') return pp_result($b);
        if ($b['status'] !== 'pending') fail('Die Reservierung ist abgelaufen. Bitte buchen Sie erneut.', 410);
        $c = pp_capture((string)$b['pay_ref'], (string)$b['number']);
        if (!$c['ok']) {
          if ($c['issue'] === 'INSTRUMENT_DECLINED') return ['retry' => true, 'error' => 'PayPal hat die Zahlungsart abgelehnt. Bitte wählen Sie im PayPal-Fenster eine andere Zahlungsquelle.'];
          fail('Die PayPal-Zahlung wurde nicht abgeschlossen (' . $c['issue'] . '). Es wurde nichts abgebucht.', 402);
        }
        pp_mark_paid((int)$b['id'], $c['capture']);
        return pp_result(one('SELECT * FROM {bookings} WHERE id=?', [$b['id']]));
      }
      if ($b['status'] !== 'pending') return ['ok' => true, 'status' => $b['status']];
      if ($r === 'paypal/cancel') { cancel_pending($b, 'PayPal-Zahlung abgebrochen'); return ['ok' => true]; }
      // Doch auf Rechnung: Reservierung wird normale Rechnungsbuchung
      q("UPDATE {bookings} SET status='open', pay_method='invoice', hold_until=NULL WHERE id=? AND status='pending'", [$b['id']]);
      zahlung_log((int)$b['id'], 'paypal', 'auf_rechnung', (float)$b['total'], (string)$b['pay_ref'], true, 'Kunde hat statt PayPal „Rechnung“ gewählt');
      $m = send_tpl('buchung', (int)$b['id']); send_intern((int)$b['id']);
      $b = one('SELECT * FROM {bookings} WHERE id=?', [$b['id']]);
      return ['ok' => true, 'number' => $b['number'], 'total' => (float)$b['total'], 'due_date' => $b['due_date'], 'email' => $b['email'], 'onsite' => (float)($b['onsite'] ?? 0), 'paid' => false, 'mail_ok' => $m['ok']];
  }
  fail('Unbekannte Anfrage.', 404);
}

function pp_result(array $b): array {
  return ['ok' => true, 'number' => $b['number'], 'total' => (float)$b['total'], 'due_date' => $b['due_date'], 'email' => $b['email'], 'onsite' => (float)($b['onsite'] ?? 0), 'paid' => true, 'paypal' => true, 'mail_ok' => true];
}
/**
 * Ab 3.3.0: Preis einer Buchung (Neubuchung und Änderung im Backend) – Zimmer, Zusatzleistungen, vor Ort, Zwischensumme.
 * $travs: je Person ['cat' => Kategorie, 'opts' => [ids], 'room' => 'dz'|'ez'|null, …]; $extrasIn: gewählte Leistungen pro Buchung.
 */
function preise(array $trip, array $adm, array $travs, array $extrasIn): array {
  $zimmer = (int)$trip['room_mode'] === 1; $ezZ = r2((float)($trip['single_supp'] ?? 0));
  $optB = array_map(fn($a) => $a['id'], array_filter($adm, fn($a) => $a['mode'] === 'opt' && $a['unit'] === 'buchung'));
  foreach ($travs as &$tv) { $tv['price'] = cat_price($tv['cat'], $adm, $tv['opts']); $tv['basis'] = cat_price($tv['cat'], $adm, []); if (!$zimmer) $tv['room'] = null; elseif ($tv['room'] !== 'ez') $tv['room'] = 'dz'; } unset($tv);
  if ($zimmer && $travs) {
    if (count($travs) === 1) $travs[0]['room'] = 'ez'; // eine Person reist immer im Einzelzimmer
    if (count(array_filter($travs, fn($x) => $x['room'] === 'dz')) % 2) fail('Doppelzimmer werden zu zweit belegt. Bitte bei ungerader Personenzahl eine Person im Einzelzimmer buchen.');
    foreach ($travs as &$tv) if ($tv['room'] === 'ez') $tv['price'] = r2($tv['price'] + $ezZ); unset($tv);
  }
  $selB = array_values(array_intersect(array_map('intval', $extrasIn), $optB));
  $extras = []; $onsite = 0.0; $extraOnline = 0.0;
  foreach ($adm as $a) {
    if ($a['unit'] === 'buchung') {
      if ($a['mode'] !== 'incl' && !in_array($a['id'], $selB, true)) continue;
      $betrag = r2($a['price_adult']); $menge = 1; $einzel = $betrag;
    } else {
      $wer = array_filter($travs, fn($x) => $a['mode'] === 'incl' || in_array($a['id'], $x['opts'], true));
      if (!$wer) continue;
      $ep = array_map(fn($x) => adm_price($a, $x['cat']), $wer);
      $menge = count($wer); $betrag = r2(array_sum($ep)); $einzel = count(array_unique(array_map('strval', $ep))) === 1 ? r2((float)reset($ep)) : null; // ab 3.3.1: Preis pro Person, wenn für alle gleich
    }
    $extras[] = ['id' => $a['id'], 'name' => $a['name'], 'menge' => $menge, 'einheit' => $a['unit'], 'betrag' => $betrag, 'einzel' => $einzel, 'pay' => $a['pay'], 'incl' => $a['mode'] === 'incl'];
    if ($a['pay'] === 'vorort') $onsite += $betrag; elseif ($a['unit'] === 'buchung') $extraOnline += $betrag;
  }
  $nEz = $zimmer ? count(array_filter($travs, fn($x) => $x['room'] === 'ez')) : 0;
  if ($nEz && $ezZ > 0) $extras[] = ['id' => 0, 'name' => 'Einzelzimmerzuschlag', 'menge' => $nEz, 'einheit' => 'person', 'betrag' => r2($nEz * $ezZ), 'einzel' => $ezZ, 'pay' => 'online', 'incl' => false, 'ez' => true];
  return ['travs' => $travs, 'extras' => $extras, 'onsite' => r2($onsite), 'sub' => r2(array_sum(array_column($travs, 'price')) + $extraOnline)];
}
function book(array $in): array {
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('Nur POST.', 405);
  if (!empty($in['website'])) fail('Ungültige Anfrage.'); // Honeypot
  $trip = one('SELECT * FROM {trips} WHERE id=?', [(int)($in['trip_id'] ?? 0)]);
  if (!$trip || $trip['status'] !== 'online' || $trip['start_date'] < today()) fail('Diese Reise kann nicht mehr gebucht werden.');
  $bus = bus_row((int)$trip['bus_id']); if (!$bus) fail('Für diese Reise ist kein Bus hinterlegt.');
  $stopId = (int)($in['stop_id'] ?? 0);
  if (!one('SELECT 1 FROM {trip_stops} WHERE trip_id=? AND stop_id=?', [$trip['id'], $stopId])) fail('Bitte einen Abfahrtsort wählen.');
  $c = (array)($in['contact'] ?? []);
  $contact = ['name' => str($c, 'name', 190), 'email' => mb_strtolower(str($c, 'email', 190)), 'phone' => str($c, 'phone', 60), 'street' => str($c, 'street', 190), 'zip' => str($c, 'zip', 20), 'city' => str($c, 'city', 120)];
  foreach ($contact as $k => $v) if ($v === '') fail('Bitte alle Felder der Rechnungsadresse ausfüllen.');
  if (!filter_var($contact['email'], FILTER_VALIDATE_EMAIL)) fail('Bitte eine gültige E-Mail-Adresse angeben.');
  if (empty($in['agb'])) fail('Bitte bestätigen Sie die Reisebedingungen.');
  $adm = admissions((int)$trip['id']); $cats = price_cats($trip); $catById = []; foreach ($cats as $cc) $catById[$cc['id']] = $cc;
  $optP = array_map(fn($a) => $a['id'], array_filter($adm, fn($a) => $a['mode'] === 'opt' && $a['unit'] === 'person'));
  $optB = array_map(fn($a) => $a['id'], array_filter($adm, fn($a) => $a['mode'] === 'opt' && $a['unit'] === 'buchung'));
  $mitPlatz = (bool)(int)$trip['seat_select'];
  $zimmer = (int)$trip['room_mode'] === 1; $ezZ = r2((float)($trip['single_supp'] ?? 0)); // ab 3.1.0: Preis pro Person im DZ, EZ mit Zuschlag
  $total = bus_total($bus); $blocked = bus_blocked($bus); $travs = []; $seen = [];
  foreach ((array)($in['travelers'] ?? []) as $x) {
    $x = (array)$x; $name = str($x, 'name', 190);
    // Kategorie: ab 3.0.0 „cat“ (ID); ältere Formulare schicken „type“ (adult/child)
    $cat = isset($x['cat']) && isset($catById[(int)$x['cat']]) ? $catById[(int)$x['cat']] : null;
    if (!$cat) { $kind = ($x['type'] ?? '') === 'child'; foreach ($cats as $cc) if ($cc['is_child'] === $kind) { $cat = $cc; break; } $cat = $cat ?: $cats[0]; }
    if ($name === '') fail($mitPlatz ? 'Bitte für jeden Sitzplatz den Namen der reisenden Person eintragen.' : 'Bitte den Namen jeder reisenden Person eintragen.');
    $seat = 0;
    if ($mitPlatz) {
      $seat = (int)($x['seat'] ?? 0);
      if ($seat < 1 || $seat > $total || in_array($seat, $blocked, true)) fail("Platz $seat ist nicht buchbar.");
      if (isset($seen[$seat])) fail('Jeder Platz kann nur einmal gewählt werden.');
      $seen[$seat] = 1;
    }
    $opts = array_values(array_intersect(array_map('intval', (array)($x['opts'] ?? [])), $optP));
    $travs[] = ['seat' => $seat, 'name' => $name, 'type' => $cat['is_child'] ? 'child' : 'adult', 'cat' => $cat, 'opts' => $opts, 'price' => cat_price($cat, $adm, $opts), 'basis' => cat_price($cat, $adm, []),
      'room' => $zimmer ? (($x['room'] ?? '') === 'ez' ? 'ez' : 'dz') : null];
  }
  if (!$travs) fail($mitPlatz ? 'Bitte mindestens einen Platz wählen.' : 'Bitte mindestens eine Person angeben.');
  if (count($travs) > (int)setting('max_persons', '20')) fail('Online sind höchstens ' . setting('max_persons', '20') . ' Personen pro Buchung möglich – für Gruppen rufen Sie uns bitte an.');
  if (!array_filter($travs, fn($x) => $x['type'] === 'adult')) fail('Mindestens eine erwachsene Person muss mitreisen.');
  ['travs' => $travs, 'extras' => $extras, 'onsite' => $onsite, 'sub' => $sub] = preise($trip, $adm, $travs, (array)($in['extras'] ?? []));
  $art = zahlungsart((string)($in['pay_method'] ?? 'invoice') ?: 'invoice');
  if (!$art || !$art->verfuegbar()) fail('Diese Zahlungsart ist derzeit nicht verfügbar – bitte „Rechnung“ wählen.');
  $paypal = $art->ablauf() === 'paypal'; $online = $art->ablauf() !== 'sofort';

  $pdo = db(); $pdo->beginTransaction();
  try {
    one('SELECT id FROM {trips} WHERE id=? FOR UPDATE', [$trip['id']]); // Buchungen einer Reise nacheinander (Plätze)
    if (!$mitPlatz) { // ab 3.0.0 ohne Sitzplatzwahl: freie Plätze automatisch vergeben (zusammenhängend, wenn möglich)
      $belegt = array_map('intval', q("SELECT t.seat FROM {booking_travelers} t JOIN {bookings} b ON b.id=t.booking_id WHERE t.trip_id=? AND b.status<>'cancelled'", [$trip['id']])->fetchAll(\PDO::FETCH_COLUMN));
      $frei = array_values(array_diff(range(1, $total), $blocked, $belegt));
      $n = count($travs);
      if (count($frei) < $n) fail(count($frei) ? 'Es sind nur noch ' . count($frei) . ' Plätze frei.' : 'Diese Reise ist leider ausgebucht.', 409);
      $wahl = array_slice($frei, 0, $n);
      for ($i = 0; $i + $n <= count($frei); $i++) if ($frei[$i + $n - 1] - $frei[$i] === $n - 1) { $wahl = array_slice($frei, $i, $n); break; }
      foreach ($travs as $k => &$tv) $tv['seat'] = $wahl[$k]; unset($tv);
    }
    $disc = 0.0; $code = null;
    if (trim((string)($in['code'] ?? '')) !== '') {
      $code = code_find((string)$in['code'], $trip);
      if (empty($code['core'])) { // zentrale Codes prüft der Core beim Einlösen erneut unter Sperre
        $code = one('SELECT * FROM {codes} WHERE id=? FOR UPDATE', [$code['id']]);
        $code = code_find($code['code'], $trip); // erneut prüfen unter Sperre
      }
      $disc = code_discount($code, $trip, $adm, array_column($travs, 'basis'), $sub);
    }
    $sum = r2($sub - $disc); $created = now(); $online = $online && $sum > 0; $paypal = $paypal && $online;
    $status = $sum <= 0 ? 'paid' : ($online ? 'pending' : 'open');
    q('INSERT INTO {bookings} (trip_id,stop_id,name,email,phone,street,zip,city,note,subtotal,discount,total,code,status,due_date,created_at,paid_at,pay_method,hold_until,access_token,extras,onsite) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$trip['id'], $stopId, $contact['name'], $contact['email'], $contact['phone'], $contact['street'], $contact['zip'], $contact['city'], str($in, 'note', 2000),
       $sub, $disc, $sum, $code['code'] ?? null, $status, due_date($created, $trip['start_date'], $trip['pay_until'] ?? null), $created, $sum > 0 ? null : $created,
       $online ? $art->schluessel() : 'invoice', $online ? date('Y-m-d H:i:s', time() + 60 * max(5, $art->reservierung_minuten())) : null, $online ? bin2hex(random_bytes(16)) : null,
       json_encode($extras, JSON_UNESCAPED_UNICODE), r2($onsite)]);
    $bid = (int)$pdo->lastInsertId();
    $number = sprintf('%s-%s-%04d', setting('number_prefix', 'LR'), date('y'), $bid);
    q('UPDATE {bookings} SET number=? WHERE id=?', [$number, $bid]);
    foreach ($travs as $x) {
      try { q('INSERT INTO {booking_travelers} (booking_id,trip_id,seat,seat_lock,name,type,options,price,price_cat,cat_name,room) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$bid, $trip['id'], $x['seat'], $x['seat'], $x['name'], $x['type'], json_encode($x['opts']), $x['price'], $x['cat']['id'] ?: null, $x['cat']['name'], $x['room']]); }
      catch (PDOException $e) { if ($e->getCode() === '23000') fail('Platz ' . $x['seat'] . ' wurde gerade von jemand anderem gebucht. Bitte wählen Sie einen anderen Platz.', 409); throw $e; }
    }
    if ($code && !empty($code['core'])) { $ok = ldm_rabatt_einloesen($code['code'], 'rb', $disc, $number); if (is_wp_error($ok)) fail($ok->get_error_message()); }
    elseif ($code) q('UPDATE {codes} SET used=used+1' . ($code['type'] === 'gutschein' ? ', balance=GREATEST(0,balance-?)' : '') . ' WHERE id=?', $code['type'] === 'gutschein' ? [$disc, $code['id']] : [$code['id']]);
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }

  if ($paypal) {
    $b = one('SELECT * FROM {bookings} WHERE id=?', [$bid]);
    try { $order = pp_create_order($b, $trip); }
    catch (Throwable $e) { cancel_pending($b, 'PayPal nicht verfügbar'); fail($e->getMessage() . ' Bitte wählen Sie „Rechnung“.', 502); }
    q('UPDATE {bookings} SET pay_ref=? WHERE id=?', [$order, $bid]);
    zahlung_log($bid, 'paypal', 'start', (float)$b['total'], $order);
    return ['pending' => true, 'booking_id' => $bid, 'token' => $b['access_token'], 'order_id' => $order, 'number' => $b['number'], 'total' => (float)$b['total'], 'hold_until' => $b['hold_until']];
  }
  if ($online) {
    $b = one('SELECT * FROM {bookings} WHERE id=?', [$bid]);
    try { $s = $art->starten($b, $trip, zahlung_rueckkehr_url($art->schluessel(), $bid, (string)$b['access_token'])); if (empty($s['url'])) throw new \RuntimeException('Keine Bezahlseite erhalten.'); }
    catch (Throwable $e) { cancel_pending($b, $art->name() . ' nicht verfügbar'); fail($art->name() . ' ist gerade nicht erreichbar (' . $e->getMessage() . '). Bitte wählen Sie „Rechnung“.', 502); }
    if (!empty($s['referenz'])) q('UPDATE {bookings} SET pay_ref=? WHERE id=?', [mb_substr((string)$s['referenz'], 0, 64), $bid]);
    zahlung_log($bid, $art->schluessel(), 'start', (float)$b['total'], (string)($s['referenz'] ?? ''));
    return ['pending' => true, 'booking_id' => $bid, 'token' => $b['access_token'], 'weiterleitung' => (string)$s['url'], 'number' => $b['number'], 'total' => (float)$b['total'], 'hold_until' => $b['hold_until']];
  }
  $m = send_tpl($sum > 0 ? 'buchung' : 'bestaetigung', $bid);
  send_intern($bid);
  $b = one('SELECT number,total,due_date,email,status,onsite FROM {bookings} WHERE id=?', [$bid]);
  return ['ok' => true, 'number' => $b['number'], 'total' => (float)$b['total'], 'due_date' => $b['due_date'], 'email' => $b['email'], 'onsite' => (float)($b['onsite'] ?? 0), 'paid' => $b['status'] === 'paid', 'mail_ok' => $m['ok']];
}

/* ---------- Anmeldung ---------- */
function route_auth(string $r): array {
  $fn = env('auth_fn');
  if (is_callable($fn)) { // WordPress-Modus
    if ($r !== 'me') fail('Die Anmeldung läuft über WordPress.', 400);
    $u = $fn(); return ['user' => $u ? ['name' => $u['name'], 'email' => $u['email']] : null, 'csrf' => $u ? (env('csrf_fn'))() : null, 'wp' => true];
  }
  session();
  switch ($r) {
    case 'me': $u = user(); return ['user' => $u ? ['name' => $u['name'], 'email' => $u['email']] : null, 'csrf' => $u ? csrf() : null];
    case 'login':
      $in = input(); $email = mb_strtolower(str($in, 'email', 190)); $pass = (string)($in['password'] ?? '');
      $_SESSION['lmr_fail'] = (int)($_SESSION['lmr_fail'] ?? 0);
      if ($_SESSION['lmr_fail'] >= 5) sleep(2);
      $u = one('SELECT * FROM {users} WHERE email=? AND active=1', [$email]);
      if (!$u || !password_verify($pass, $u['pass_hash'])) { $_SESSION['lmr_fail']++; fail('E-Mail oder Passwort stimmen nicht.', 401); }
      session_regenerate_id(true); $_SESSION['lmr_uid'] = (int)$u['id']; $_SESSION['lmr_fail'] = 0; unset($_SESSION['lmr_csrf']);
      q('UPDATE {users} SET last_login=? WHERE id=?', [now(), $u['id']]);
      return ['user' => ['name' => $u['name'], 'email' => $u['email']], 'csrf' => csrf()];
    case 'logout': unset($_SESSION['lmr_uid'], $_SESSION['lmr_csrf']); return ['ok' => true];
  }
  fail('Unbekannte Anfrage.', 404);
}

/* ---------- Backend ---------- */
function trip_state(int $booked, array $t, int $cap): string {
  if ($t['status'] === 'cancelled') return 'abgesagt';
  if ($cap && $booked >= $cap) return 'ausgebucht';
  if ((int)$t['break_even'] && $booked >= (int)$t['break_even']) return 'rentabel';
  if ($booked >= (int)$t['min_pax']) return 'durchführbar';
  return 'unter Mindestzahl';
}
function booking_rows(string $where, array $p): array {
  $rows = all("SELECT b.*, t.title, t.start_date, t.status AS trip_status, s.name AS stop_name FROM {bookings} b JOIN {trips} t ON t.id=b.trip_id LEFT JOIN {stops} s ON s.id=b.stop_id WHERE $where ORDER BY b.created_at DESC, b.id DESC LIMIT 1000", $p);
  if (!$rows) return [];
  $ids = implode(',', array_map(fn($r) => (int)$r['id'], $rows));
  $tr = []; foreach (all("SELECT id, booking_id, seat, type, name, cat_name, price_cat, room, options FROM {booking_travelers} WHERE booking_id IN ($ids) ORDER BY seat") as $x) $tr[(int)$x['booking_id']][] = $x;
  return array_map(function ($b) use ($tr) {
    $t = $tr[(int)$b['id']] ?? [];
    return ['id' => (int)$b['id'], 'number' => $b['number'], 'trip_id' => (int)$b['trip_id'], 'title' => $b['title'], 'start_date' => $b['start_date'], 'stop' => $b['stop_name'],
      'name' => $b['name'], 'email' => $b['email'], 'phone' => $b['phone'], 'street' => $b['street'], 'zip' => $b['zip'], 'city' => $b['city'], 'note' => $b['note'],
      'subtotal' => (float)$b['subtotal'], 'discount' => (float)$b['discount'], 'total' => (float)$b['total'], 'code' => $b['code'], 'status' => $b['status'],
      'overdue' => $b['status'] === 'open' && $b['due_date'] && $b['due_date'] < today(), 'due_date' => $b['due_date'], 'created_at' => $b['created_at'], 'paid_at' => $b['paid_at'],
      'cancel_reason' => $b['cancel_reason'], 'reminders' => (int)$b['reminders'], 'last_reminder' => $b['last_reminder'],
      'pay_method' => $b['pay_method'], 'pay_ref' => $b['pay_capture'] ?: $b['pay_ref'], 'refunded' => (float)$b['refunded'], 'hold_until' => $b['hold_until'],
      'refundable' => ($za = zahlungsart($b['pay_method'])) && $za->kann_erstatten($b), 'pay_method_name' => zahlungsart_name($b['pay_method']), 'pay_status' => zahlungsstatus($b),
      'seats' => array_map(fn($x) => (int)$x['seat'], $t), 'kids' => count(array_filter($t, fn($x) => $x['type'] === 'child')), 'travelers' => array_map(fn($x) => ['id' => (int)$x['id'], 'seat' => (int)$x['seat'], 'name' => $x['name'], 'type' => $x['type'], 'cat' => (string)$x['cat_name'], 'cat_id' => $x['price_cat'] !== null ? (int)$x['price_cat'] : null, 'room' => $x['room'], 'opts' => array_map('intval', json_decode((string)$x['options'], true) ?: [])], $t),
      'stop_id' => (int)$b['stop_id'], 'cancelled_at' => $b['cancelled_at'],
      'storno' => $b['storno_grund'] ? ['grund' => $b['storno_grund'], 'grund_text' => STORNO_GRUENDE[$b['storno_grund']] ?? $b['storno_grund'], 'text' => $b['storno_text'], 'gebuehr' => (float)$b['storno_gebuehr'], 'rueck' => (float)$b['storno_rueck'], 'erstattung_offen' => (float)$b['storno_erstattung'], 'offen' => (float)$b['storno_offen']] : null, 'code_restored' => (int)($b['code_restored'] ?? 0) === 1, 'trip_cancelled' => ($b['trip_status'] ?? '') === 'cancelled',
      'extras' => json_decode((string)($b['extras'] ?? ''), true) ?: [], 'onsite' => (float)($b['onsite'] ?? 0)];
  }, $rows);
}
/**
 * Ab 3.3.0: Buchung im Backend ändern – Kundendaten, Zustieg, Reisende (Name, Preisgruppe, Zimmer, Zusatzleistungen), Leistungen pro Buchung.
 * Der Preis wird neu berechnet; ein Rabatt bleibt mit seinem Betrag (höchstens bis zur neuen Summe). „vorschau“ = nur rechnen, nichts speichern.
 */
function booking_update(array $in, array $me): array {
  $b = one('SELECT * FROM {bookings} WHERE id=?', [(int)($in['id'] ?? 0)]); if (!$b) fail('Buchung nicht gefunden.', 404);
  if ($b['status'] === 'cancelled') fail('Stornierte Buchungen bitte zuerst wiederherstellen.');
  if ($b['status'] === 'pending') fail('Für diese Buchung läuft gerade eine Online-Zahlung – bitte kurz warten.');
  $trip = one('SELECT * FROM {trips} WHERE id=?', [$b['trip_id']]);
  $c = (array)($in['contact'] ?? []);
  $contact = ['name' => str($c, 'name', 190), 'email' => mb_strtolower(str($c, 'email', 190)), 'phone' => str($c, 'phone', 60), 'street' => str($c, 'street', 190), 'zip' => str($c, 'zip', 20), 'city' => str($c, 'city', 120)];
  $fehlt = array_keys(array_filter($contact, fn($v) => $v === ''));
  $lab = ['name' => 'Name', 'email' => 'E-Mail', 'phone' => 'Telefon', 'street' => 'Straße', 'zip' => 'PLZ', 'city' => 'Ort'];
  if ($fehlt) fail('Bitte ausfüllen: ' . implode(', ', array_map(fn($k) => $lab[$k], $fehlt)) . '.');
  if (!filter_var($contact['email'], FILTER_VALIDATE_EMAIL)) fail('Die E-Mail-Adresse ist ungültig (Format name@beispiel.at).');
  $stopId = (int)($in['stop_id'] ?? $b['stop_id']);
  if (!one('SELECT 1 FROM {trip_stops} WHERE trip_id=? AND stop_id=?', [$trip['id'], $stopId])) fail('Dieser Zustieg gehört nicht zur Reise.');
  $adm = admissions((int)$trip['id']); $cats = price_cats($trip); $catById = []; foreach ($cats as $cc) $catById[$cc['id']] = $cc;
  $optP = array_map(fn($a) => $a['id'], array_filter($adm, fn($a) => $a['mode'] === 'opt' && $a['unit'] === 'person'));
  $rows = all('SELECT * FROM {booking_travelers} WHERE booking_id=? ORDER BY seat', [$b['id']]);
  $eing = []; foreach ((array)($in['travelers'] ?? []) as $x) { $x = (array)$x; $eing[(int)($x['id'] ?? 0)] = $x; }
  $travs = [];
  foreach ($rows as $r) {
    $x = $eing[(int)$r['id']] ?? [];
    $name = array_key_exists('name', $x) ? str($x, 'name', 190) : $r['name'];
    if ($name === '') fail('Bitte für jede reisende Person einen Namen eintragen.');
    $cid = array_key_exists('cat', $x) ? (int)$x['cat'] : ($r['price_cat'] !== null ? (int)$r['price_cat'] : null);
    $cat = $cid !== null && isset($catById[$cid]) ? $catById[$cid] : null;
    if (!$cat) { foreach ($cats as $cc) if ($cc['is_child'] === ($r['type'] === 'child')) { $cat = $cc; break; } $cat = $cat ?: $cats[0]; }
    $opts = array_key_exists('opts', $x) ? array_values(array_intersect(array_map('intval', (array)$x['opts']), $optP)) : array_map('intval', json_decode((string)$r['options'], true) ?: []);
    $travs[] = ['row' => (int)$r['id'], 'seat' => (int)$r['seat'], 'name' => $name, 'type' => $cat['is_child'] ? 'child' : 'adult', 'cat' => $cat, 'opts' => $opts, 'room' => array_key_exists('room', $x) ? (string)$x['room'] : (string)$r['room']];
  }
  if (!array_filter($travs, fn($x) => $x['type'] === 'adult')) fail('Mindestens eine erwachsene Person muss mitreisen.');
  $alteExtras = array_values(array_filter(array_map(fn($e) => (int)($e['id'] ?? 0), array_filter(json_decode((string)$b['extras'], true) ?: [], fn($e) => ($e['einheit'] ?? '') === 'buchung' && empty($e['incl'])))));
  ['travs' => $travs, 'extras' => $extras, 'onsite' => $onsite, 'sub' => $sub] = preise($trip, $adm, $travs, array_key_exists('extras', $in) ? (array)$in['extras'] : $alteExtras);
  $disc = r2(min((float)$b['discount'], $sub)); $total = r2($sub - $disc); $diff = r2($total - (float)$b['total']);
  $bezahlt = $b['status'] === 'paid';
  $hinweis = !$bezahlt ? 'Bitte überweisen Sie ' . money($total) . ' bis ' . fmt_date($b['due_date'] ?: today(), false) . ' unter Angabe der Buchungsnummer ' . $b['number'] . '.'
    : ($diff > 0.004 ? 'Bereits bezahlt: ' . money((float)$b['total']) . '. Bitte überweisen Sie noch die Differenz von ' . money($diff) . '.'
    : ($diff < -0.004 ? 'Bereits bezahlt: ' . money((float)$b['total']) . '. Den Differenzbetrag von ' . money(-$diff) . ' erstatten wir Ihnen.' : 'Der Reisepreis ist vollständig bezahlt.'));
  $ergebnis = ['ok' => true, 'subtotal' => $sub, 'discount' => $disc, 'total' => $total, 'alt' => (float)$b['total'], 'differenz' => $diff, 'bezahlt' => $bezahlt, 'onsite' => $onsite, 'hinweis' => $hinweis];
  if (!empty($in['vorschau'])) return $ergebnis;
  $pdo = db(); $pdo->beginTransaction();
  try {
    q('UPDATE {bookings} SET name=?, email=?, phone=?, street=?, zip=?, city=?, note=?, stop_id=?, subtotal=?, discount=?, total=?, extras=?, onsite=? WHERE id=?',
      [$contact['name'], $contact['email'], $contact['phone'], $contact['street'], $contact['zip'], $contact['city'], array_key_exists('note', $in) ? str($in, 'note', 2000) : $b['note'], $stopId,
       $sub, $disc, $total, json_encode($extras, JSON_UNESCAPED_UNICODE), $onsite, $b['id']]);
    foreach ($travs as $x) q('UPDATE {booking_travelers} SET name=?, type=?, options=?, price=?, price_cat=?, cat_name=?, room=? WHERE id=?',
      [$x['name'], $x['type'], json_encode($x['opts']), $x['price'], $x['cat']['id'] ?: null, $x['cat']['name'], $x['room'], $x['row']]);
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  zahlung_log((int)$b['id'], (string)$b['pay_method'], 'geaendert', $total, '', true, 'Buchung von ' . $me['name'] . ' geändert' . (abs($diff) > 0.004 ? ', Betrag ' . money((float)$b['total']) . ' → ' . money($total) : ''));
  $ergebnis['mail'] = !empty($in['notify']) ? send_tpl('aenderung', (int)$b['id'], ['zahlungshinweis' => $hinweis, 'zahlen' => !$bezahlt || $diff > 0.004]) : null;
  return $ergebnis;
}

/**
 * Ab 3.3.0: Stornierung rückgängig machen. Die Plätze werden wieder belegt (sind sie inzwischen vergeben: mit „andere_plaetze“
 * automatisch andere freie Plätze); ein bei der Stornierung zurückgebuchter Code wird erneut eingelöst (sonst „ohne_code“).
 */
function booking_restore(array $in, array $me): array {
  $b = one("SELECT * FROM {bookings} WHERE id=? AND status='cancelled'", [(int)($in['id'] ?? 0)]); if (!$b) fail('Diese Buchung ist nicht storniert.');
  $trip = one('SELECT * FROM {trips} WHERE id=?', [$b['trip_id']]);
  if ($trip['status'] === 'cancelled') fail('Die ganze Reise ist abgesagt – die Buchung kann nicht wiederhergestellt werden.');
  if ($trip['start_date'] < today()) fail('Die Reise hat schon stattgefunden.');
  $bus = bus_row((int)$trip['bus_id']); if (!$bus) fail('Für diese Reise ist kein Bus hinterlegt.');
  $pdo = db(); $pdo->beginTransaction();
  try {
    one('SELECT id FROM {trips} WHERE id=? FOR UPDATE', [$trip['id']]);
    $rows = all('SELECT id, seat FROM {booking_travelers} WHERE booking_id=? ORDER BY seat', [$b['id']]);
    $belegt = array_map('intval', q("SELECT t.seat FROM {booking_travelers} t JOIN {bookings} b ON b.id=t.booking_id WHERE t.trip_id=? AND b.status<>'cancelled'", [$trip['id']])->fetchAll(\PDO::FETCH_COLUMN));
    $blocked = bus_blocked($bus); $gesamt = bus_total($bus);
    $konflikt = array_values(array_filter(array_map(fn($r) => (int)$r['seat'], $rows), fn($s) => in_array($s, $belegt, true) || in_array($s, $blocked, true) || $s > $gesamt));
    $neu = [];
    if ($konflikt) {
      if (!empty($in['andere_plaetze']) || !(int)$trip['seat_select']) {
        $frei = array_values(array_diff(range(1, $gesamt), $blocked, $belegt)); $n = count($rows);
        if (count($frei) < $n) fail('Es sind nur noch ' . count($frei) . ' Plätze frei – die Buchung braucht ' . $n . '.', 409);
        $wahl = array_slice($frei, 0, $n);
        for ($i = 0; $i + $n <= count($frei); $i++) if ($frei[$i + $n - 1] - $frei[$i] === $n - 1) { $wahl = array_slice($frei, $i, $n); break; }
        foreach ($rows as $k => $r) $neu[(int)$r['id']] = $wahl[$k];
      } else {
        $pdo->rollBack();
        return ['ok' => false, 'konflikt' => 'plaetze', 'error' => 'Platz ' . implode(', ', $konflikt) . ' ist inzwischen anderweitig gebucht. Die Buchung kann mit anderen freien Plätzen wiederhergestellt werden.'];
      }
    }
    foreach ($rows as $r) { $s = $neu[(int)$r['id']] ?? (int)$r['seat']; q('UPDATE {booking_travelers} SET seat=?, seat_lock=? WHERE id=?', [$s, $s, $r['id']]); }
    // Code erneut einlösen, wenn er bei der Stornierung zurückgebucht wurde
    $disc = (float)$b['discount']; $code = $b['code']; $codeInfo = '';
    if ($code && $disc > 0 && (int)$b['code_restored'] === 1) {
      $fehler = '';
      if (function_exists(__NAMESPACE__ . '\\core_rabatt') && core_rabatt()) { $ok = ldm_rabatt_einloesen((string)$code, 'rb', $disc, (string)$b['number']); if (is_wp_error($ok)) $fehler = $ok->get_error_message(); }
      else {
        $c = one('SELECT * FROM {codes} WHERE code=? FOR UPDATE', [$code]);
        if (!$c) $fehler = 'Code nicht mehr vorhanden.';
        elseif ($c['type'] === 'gutschein' && (float)$c['balance'] + 0.004 < $disc) $fehler = 'Das Gutschein-Guthaben reicht nicht mehr.';
        elseif ($c['max_uses'] && (int)$c['used'] >= (int)$c['max_uses']) $fehler = 'Der Code ist inzwischen aufgebraucht.';
        else q('UPDATE {codes} SET used=used+1' . ($c['type'] === 'gutschein' ? ', balance=GREATEST(0,balance-?)' : '') . ' WHERE id=?', $c['type'] === 'gutschein' ? [$disc, $c['id']] : [$c['id']]);
      }
      if ($fehler !== '') {
        if (empty($in['ohne_code'])) { $pdo->rollBack(); return ['ok' => false, 'konflikt' => 'code', 'error' => 'Der Code ' . $code . ' kann nicht erneut eingelöst werden: ' . $fehler . ' Die Buchung kann ohne Rabatt (' . money((float)$b['subtotal']) . ') wiederhergestellt werden.']; }
        $disc = 0.0; $code = null; $codeInfo = ' ohne Code';
      }
    }
    $total = r2((float)$b['subtotal'] - $disc);
    $warBezahlt = $b['paid_at'] && (float)$b['refunded'] < 0.005;
    $status = $warBezahlt && abs($total - (float)$b['total']) < 0.005 ? 'paid' : 'open';
    q("UPDATE {bookings} SET storno_grund=NULL, storno_text='', storno_gebuehr=0, storno_rueck=0, storno_erstattung=0, storno_offen=0 WHERE id=?", [$b['id']]);
    q("UPDATE {bookings} SET status=?, cancelled_at=NULL, cancel_reason=NULL, code_restored=0, hold_until=NULL, discount=?, total=?, code=?, due_date=?, pay_method=? WHERE id=?",
      [$status, $disc, $total, $code, $status === 'open' ? due_date(now(), $trip['start_date'], $trip['pay_until'] ?? null) : $b['due_date'], $status === 'open' && $b['pay_method'] !== 'invoice' && !$b['paid_at'] ? 'invoice' : $b['pay_method'], $b['id']]);
    $pdo->commit();
  } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
  zahlung_log((int)$b['id'], (string)$b['pay_method'], 'reaktiviert', $total, '', true, 'Stornierung von ' . $me['name'] . ' rückgängig gemacht' . $codeInfo . ($neu ? ', neue Plätze ' . implode(', ', array_values($neu)) : ''));
  $m = !empty($in['notify']) ? send_tpl('reaktiviert', (int)$b['id']) : null;
  return ['ok' => true, 'status' => $status, 'plaetze' => array_values($neu), 'total' => $total, 'mail' => $m];
}
function release_booking(array $b, bool $restoreCode): void {
  q('UPDATE {booking_travelers} SET seat_lock=NULL WHERE booking_id=?', [$b['id']]);
  if ($restoreCode && $b['code'] && function_exists(__NAMESPACE__ . '\\core_rabatt') && core_rabatt() && $b['number'] && ldm_rabatt_zuruecknehmen('rb', (string)$b['number']) > 0) return;
  if ($restoreCode && $b['code']) {
    $c = one('SELECT * FROM {codes} WHERE code=?', [$b['code']]);
    if ($c) q('UPDATE {codes} SET used=GREATEST(0,used-1)' . ($c['type'] === 'gutschein' ? ', balance=balance+?' : '') . ' WHERE id=?', $c['type'] === 'gutschein' ? [(float)$b['discount'], $c['id']] : [$c['id']]);
  }
}
/** Buswechsel: Plätze, die es im neuen Bus nicht gibt oder die gesperrt sind, werden gruppenweise neu vergeben */
function bus_plan(int $tripId, array $bus): array {
  $tot = bus_total($bus); $bl = bus_blocked($bus);
  $tr = all("SELECT t.id, t.seat, t.name, t.booking_id, b.number FROM {booking_travelers} t JOIN {bookings} b ON b.id=t.booking_id WHERE t.trip_id=? AND b.status<>'cancelled' ORDER BY t.booking_id, t.seat", [$tripId]);
  if (count($tr) > bus_bookable($bus)) fail('Im Bus „' . $bus['name'] . '“ sind nur ' . bus_bookable($bus) . ' Plätze buchbar, es sind aber schon ' . count($tr) . ' Personen gebucht.');
  $used = []; $bad = [];
  foreach ($tr as $x) { $s = (int)$x['seat']; if ($s <= $tot && !in_array($s, $bl, true)) $used[$s] = 1; else $bad[(int)$x['booking_id']][] = $x; }
  $moves = [];
  foreach ($bad as $list) {
    $free = []; for ($n = 1; $n <= $tot; $n++) if (!isset($used[$n]) && !in_array($n, $bl, true)) $free[] = $n;
    $k = count($list); $pick = null;
    for ($i = 0; $i + $k <= count($free); $i++) { $run = array_slice($free, $i, $k); if (end($run) - $run[0] === $k - 1) { $pick = $run; break; } }
    $pick = $pick ?: array_slice($free, 0, $k);
    foreach ($list as $j => $x) { $moves[] = ['traveler_id' => (int)$x['id'], 'booking_id' => (int)$x['booking_id'], 'number' => $x['number'], 'name' => $x['name'], 'from' => (int)$x['seat'], 'to' => $pick[$j]]; $used[$pick[$j]] = 1; }
  }
  return $moves;
}
function clean_time($v): ?string { $v = trim((string)$v); return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : null; }

function route_admin(string $r, array $me): ?array {
  $in = input();
  switch ($r) {
    /* Buchungen */
    case 'bookings':
      expire_pending();
      $w = ['1=1']; $p = [];
      if (!empty($_GET['trip'])) { $w[] = 'b.trip_id=?'; $p[] = (int)$_GET['trip']; }
      $st = (string)($_GET['status'] ?? '');
      if (in_array($st, ['open', 'paid', 'cancelled', 'pending'], true)) { $w[] = 'b.status=?'; $p[] = $st; }
      if ($st === 'overdue') { $w[] = "b.status='open' AND b.due_date<?"; $p[] = today(); }
      if (($s = trim((string)($_GET['q'] ?? ''))) !== '') { $w[] = '(b.name LIKE ? OR b.email LIKE ? OR b.number LIKE ?)'; array_push($p, "%$s%", "%$s%", "%$s%"); }
      $k = one("SELECT SUM(status<>'cancelled') AS active, SUM(status='open') AS open, SUM(CASE WHEN status='open' THEN total ELSE 0 END) AS open_sum, SUM(status='open' AND due_date<?) AS overdue, SUM(status='cancelled') AS cancelled, SUM(status='paid' AND pay_method='paypal') AS paypal FROM {bookings}", [today()]);
      return ['bookings' => booking_rows(implode(' AND ', $w), $p), 'kpi' => array_map('floatval', $k ?: [])];
    case 'booking':
      $b = booking_rows('b.id=?', [(int)($_GET['id'] ?? 0)])[0] ?? null; if (!$b) fail('Buchung nicht gefunden.', 404);
      $b['mails'] = all('SELECT tpl,to_addr,subject,ok,error,created_at FROM {mail_log} WHERE booking_id=? ORDER BY id DESC', [$b['id']]);
      $b['payments'] = array_map(fn($z) => ['art' => zahlungsart_name($z['art']), 'aktion' => $z['aktion'], 'betrag' => $z['betrag'] !== null ? (float)$z['betrag'] : null, 'referenz' => $z['referenz'], 'ok' => (bool)$z['ok'], 'info' => $z['info'], 'created_at' => $z['created_at']],
        all('SELECT * FROM {payments} WHERE booking_id=? ORDER BY id DESC', [$b['id']]));
      return ['booking' => $b];
    case 'booking/paid':
      $b = one("SELECT * FROM {bookings} WHERE id=? AND status='open'", [(int)($in['id'] ?? 0)]); if (!$b) fail('Buchung ist nicht offen.');
      q("UPDATE {bookings} SET status='paid', paid_at=? WHERE id=?", [now(), $b['id']]);
      zahlung_log((int)$b['id'], (string)$b['pay_method'], 'bezahlt', (float)$b['total'], '', true, 'Zahlungseingang von ' . $me['name'] . ' bestätigt');
      $m = !empty($in['notify']) ? send_tpl('bestaetigung', (int)$b['id']) : null;
      return ['ok' => true, 'mail' => $m];
    case 'booking/unpaid':
      if (q("UPDATE {bookings} SET status='open', paid_at=NULL WHERE id=? AND status='paid' AND pay_method='invoice'", [(int)($in['id'] ?? 0)])->rowCount())
        zahlung_log((int)$in['id'], 'invoice', 'zurueckgenommen', null, '', true, 'Zahlung von ' . $me['name'] . ' zurückgenommen');
      return ['ok' => true];
    case 'mail/preview':
      $tpl = (string)($in['tpl'] ?? ''); if (!isset(TEMPLATES[$tpl])) fail('Unbekannte Vorlage.');
      return render_tpl($tpl, (int)($in['booking_id'] ?? 0), ['grund' => str($in, 'grund', 500)]);
    case 'booking/remind':
      $b = one("SELECT * FROM {bookings} WHERE id=? AND status='open'", [(int)($in['id'] ?? 0)]); if (!$b) fail('Buchung ist nicht offen.');
      $m = send_tpl('erinnerung', (int)$b['id'], [], ['subject' => $in['subject'] ?? null, 'body' => $in['body'] ?? null]);
      if (!$m['ok']) fail('E-Mail nicht gesendet: ' . $m['error']);
      q('UPDATE {bookings} SET reminders=reminders+1, last_reminder=? WHERE id=?', [now(), $b['id']]);
      return ['ok' => true];
    case 'booking/storno_vorschau': // ab 3.7.0
      $b = one("SELECT * FROM {bookings} WHERE id=? AND status<>'cancelled'", [(int)($in['id'] ?? 0)]); if (!$b) fail('Buchung ist bereits storniert.');
      $trip = one('SELECT * FROM {trips} WHERE id=?', [$b['trip_id']]); $grund = (string)($in['grund'] ?? 'kunde'); if (!isset(STORNO_GRUENDE[$grund])) $grund = 'kunde';
      return storno_rechnen($b, $trip, $grund, $in) + ['gruende' => STORNO_GRUENDE];
    case 'booking/storno_erledigt': // ab 3.7.0: Stornogebühr eingegangen bzw. Erstattung überwiesen
      $b = one("SELECT * FROM {bookings} WHERE id=? AND status='cancelled'", [(int)($in['id'] ?? 0)]); if (!$b) fail('Buchung nicht gefunden.');
      if (($in['art'] ?? '') === 'gebuehr') { q('UPDATE {bookings} SET storno_offen=0 WHERE id=?', [$b['id']]); zahlung_log((int)$b['id'], (string)$b['pay_method'], 'bezahlt', (float)$b['storno_offen'], '', true, 'Stornogebühr eingegangen (' . $me['name'] . ')'); }
      else { q('UPDATE {bookings} SET storno_erstattung=0, refunded=refunded+? WHERE id=?', [(float)$b['storno_erstattung'], $b['id']]); zahlung_log((int)$b['id'], (string)$b['pay_method'], 'erstattet', (float)$b['storno_erstattung'], '', true, 'Erstattung überwiesen (' . $me['name'] . ')'); }
      return ['ok' => true];
    case 'booking/cancel':
      $b = one("SELECT * FROM {bookings} WHERE id=? AND status<>'cancelled'", [(int)($in['id'] ?? 0)]); if (!$b) fail('Buchung ist bereits storniert.');
      if (!empty($in['grund'])) return storno_ausfuehren($b, $in, $me); // ab 3.7.0: mit Grund und Stornobedingungen
      $reason = str($in, 'reason', 500) ?: 'Stornierung';
      $pdo = db(); $pdo->beginTransaction();
      try { q("UPDATE {bookings} SET status='cancelled', cancelled_at=?, cancel_reason=?, code_restored=? WHERE id=?", [now(), $reason, $b['code'] && !empty($in['restore_code']) ? 1 : 0, $b['id']]); release_booking($b, !empty($in['restore_code'])); $pdo->commit(); }
      catch (Throwable $e) { $pdo->rollBack(); throw $e; }
      $rf = null;
      if (!empty($in['refund']) && $b['status'] === 'paid' && ($za = zahlungsart($b['pay_method'])) && $za->kann_erstatten($b)) $rf = zahlung_erstatten($b, isset($in['refund_amount']) ? (float)$in['refund_amount'] : (float)$b['total']);
      $m = !empty($in['notify']) ? send_tpl('storno', (int)$b['id'], ['grund' => $reason]) : null;
      return ['ok' => true, 'mail' => $m, 'refund' => $rf];
    case 'booking/update': return booking_update($in, $me);
    case 'booking/restore': return booking_restore($in, $me);
    case 'booking/refund':
      $b = one('SELECT * FROM {bookings} WHERE id=?', [(int)($in['id'] ?? 0)]); if (!$b) fail('Buchung nicht gefunden.');
      $amount = (float)($in['amount'] ?? 0); if ($amount <= 0) fail('Bitte einen Betrag angeben.');
      $rf = zahlung_erstatten($b, $amount); if (!$rf['ok']) fail($rf['error']);
      return $rf;

    /* Reisen */
    case 'trips':
      $rows = all('SELECT t.*, c.name AS cat FROM {trips} t LEFT JOIN {categories} c ON c.id=t.category_id ORDER BY t.start_date DESC, t.id DESC');
      $buses = []; foreach (bus_all() as $b) $buses[(int)$b['id']] = $b;
      foreach ($rows as &$row) $row['bus_name'] = $buses[(int)$row['bus_id']]['name'] ?? null; unset($row);
      $maxCap = $buses ? max(array_map('Ledermair\Reisen\bus_bookable', $buses)) : 0;
      return ['trips' => array_map(function ($t) use ($buses, $maxCap) {
        $bus = $buses[(int)$t['bus_id']] ?? null; $cap = $bus ? bus_bookable($bus) : 0; $n = booked_count((int)$t['id']); $adm = admissions((int)$t['id']);
        return ['id' => (int)$t['id'], 'title' => $t['title'], 'cat' => $t['cat'], 'country' => $t['country'], 'start_date' => $t['start_date'], 'end_date' => $t['end_date'], 'status' => $t['status'],
          'bus_name' => $t['bus_name'], 'cap' => $cap, 'booked' => $n, 'min_pax' => (int)$t['min_pax'], 'break_even' => (int)$t['break_even'], 'price_adult' => trip_prices($t, $adm)['adult'],
          'state' => trip_state($n, $t, $cap), 'bigger_bus' => $cap && ($cap - $n) <= ceil($cap * 0.1) && $maxCap > $cap && $t['status'] !== 'cancelled',
          'open' => (int)val("SELECT COUNT(*) FROM {bookings} WHERE trip_id=? AND status='open'", [$t['id']]), 'image_url' => upload_url($t['image'])];
      }, $rows)];
    case 'trip':
      $t = one('SELECT * FROM {trips} WHERE id=?', [(int)($_GET['id'] ?? 0)]); if (!$t) fail('Reise nicht gefunden.', 404);
      $t['stops'] = array_map(fn($s) => ['stop_id' => (int)$s['stop_id'], 'dep' => hm($s['dep_time']), 'ret' => hm($s['ret_time'])], all('SELECT * FROM {trip_stops} WHERE trip_id=?', [$t['id']]));
      $t['admissions'] = admissions((int)$t['id']); $t['image_url'] = upload_url($t['image']); $t['booked'] = booked_count((int)$t['id']); $t['cats'] = price_cats($t);
      foreach (['id', 'category_id', 'bus_id', 'min_pax', 'break_even'] as $k) $t[$k] = (int)$t[$k];
      foreach (['seat_select', 'show_min', 'show_free', 'room_mode'] as $k) $t[$k] = (bool)(int)$t[$k];
      $t['gallery'] = galerie($t['gallery'] ?? '');
      $t['storno_profile'] = function_exists('ldm_stornobedingungen') ? array_map(fn($x) => ['name' => $x['name'], 'text' => $x['text']], ldm_stornobedingungen()) : []; // ab 3.7.0
      $t['link_klicks'] = (int)$t['link_klicks']; $t['link_scans'] = (int)$t['link_scans']; $t['kurz_url'] = kurz_url((string)$t['slug']); $t['kurz_scan'] = kurz_url((string)$t['slug'], true);
      foreach (['price', 'single_supp', 'bus_cost'] as $k) $t[$k] = $t[$k] !== null ? (float)$t[$k] : null;
      return ['trip' => $t];
    case 'trip/save': return trip_save($in);
    case 'trip/busplan':
      $bus = bus_row((int)($in['bus_id'] ?? 0)); if (!$bus) fail('Bus nicht gefunden.');
      return ['moves' => bus_plan((int)($in['id'] ?? 0), $bus), 'bus' => $bus['name']];
    case 'trip/duplicate':
      $t = one('SELECT * FROM {trips} WHERE id=?', [(int)($in['id'] ?? 0)]); if (!$t) fail('Reise nicht gefunden.');
      $start = (string)($in['start_date'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) fail('Bitte ein Datum angeben.');
      $shift = (int)round((strtotime($start) - strtotime($t['start_date'])) / 86400); $n = now();
      q('INSERT INTO {trips} (title,category_id,country,start_date,end_date,price,single_supp,child_age,bus_id,min_pax,break_even,bus_cost,short_text,description,services,image,status,created_at,updated_at) SELECT title,category_id,country,?,?,price,single_supp,child_age,bus_id,min_pax,break_even,bus_cost,short_text,description,services,image,\'draft\',?,? FROM {trips} WHERE id=?',
        [$start, $t['end_date'] ? add_days($t['end_date'], $shift) : null, $n, $n, $t['id']]);
      $nid = (int)db()->lastInsertId();
      q('INSERT INTO {trip_stops} (trip_id,stop_id,dep_time,ret_time) SELECT ?,stop_id,dep_time,ret_time FROM {trip_stops} WHERE trip_id=?', [$nid, $t['id']]);
      q('INSERT INTO {trip_admissions} (trip_id,name,description,price_adult,price_child,mode,unit,pay,sort) SELECT ?,name,description,price_adult,price_child,mode,unit,pay,sort FROM {trip_admissions} WHERE trip_id=?', [$nid, $t['id']]);
      q('INSERT INTO {trip_prices} (trip_id,name,note,price,is_child,sort) SELECT ?,name,note,price,is_child,sort FROM {trip_prices} WHERE trip_id=?', [$nid, $t['id']]);
      q('UPDATE {trips} SET seat_select=?, show_min=?, show_free=?, room_mode=?, gallery=?, slug=? WHERE id=?', [$t['seat_select'], $t['show_min'], $t['show_free'], $t['room_mode'], $t['gallery'], kurzname_frei($t['title'] . ' ' . substr($start, 0, 7), $nid), $nid]);
      return ['id' => $nid];
    case 'trip/delete':
      $id = (int)($in['id'] ?? 0);
      if ((int)val('SELECT COUNT(*) FROM {bookings} WHERE trip_id=?', [$id])) fail('Zu dieser Reise gibt es Buchungen – bitte „Reise absagen“ verwenden.');
      q('DELETE FROM {trip_stops} WHERE trip_id=?', [$id]); q('DELETE FROM {trip_admissions} WHERE trip_id=?', [$id]); q('DELETE FROM {trip_prices} WHERE trip_id=?', [$id]); q('DELETE FROM {trips} WHERE id=?', [$id]);
      return ['ok' => true];
    case 'trip/cancel':
      $t = one('SELECT * FROM {trips} WHERE id=?', [(int)($in['id'] ?? 0)]); if (!$t || $t['status'] === 'cancelled') fail('Reise nicht gefunden oder bereits abgesagt.');
      $reason = str($in, 'reason', 500); if ($reason === '') fail('Bitte einen Grund für die Absage angeben – er steht in der E-Mail an die Gäste.');
      $list = all("SELECT * FROM {bookings} WHERE trip_id=? AND status<>'cancelled'", [$t['id']]);
      $pdo = db(); $pdo->beginTransaction();
      try {
        q("UPDATE {trips} SET status='cancelled', cancel_reason=?, updated_at=? WHERE id=?", [$reason, now(), $t['id']]);
        foreach ($list as $b) { $bez = $b['status'] === 'paid' ? r2((float)$b['total'] - (float)$b['refunded']) : 0.0;
          q("UPDATE {bookings} SET status='cancelled', cancelled_at=?, cancel_reason=?, code_restored=?, storno_grund='veranstalter', storno_text='', storno_gebuehr=0, storno_rueck=?, storno_erstattung=?, storno_offen=0 WHERE id=?", [now(), 'Reiseabsage: ' . $reason, $b['code'] ? 1 : 0, $bez, $bez, $b['id']]); release_booking($b, true); }
        $pdo->commit();
      } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
      $sent = 0; $errs = []; $refunds = 0;
      if (!empty($in['refund'])) foreach ($list as $b) if ($b['status'] === 'paid' && ($za = zahlungsart($b['pay_method'])) && $za->kann_erstatten($b)) { $rf = zahlung_erstatten($b, r2((float)$b['total'] - (float)$b['refunded'])); if ($rf['ok']) { $refunds++; q('UPDATE {bookings} SET storno_erstattung=0 WHERE id=?', [$b['id']]); } else $errs[] = $b['number'] . ' (' . $za->name() . '): ' . $rf['error']; }
      if (!empty($in['notify'])) foreach ($list as $b) { $m = send_tpl('absage', (int)$b['id'], ['grund' => $reason]); $m['ok'] ? $sent++ : $errs[] = $b['email'] . ': ' . $m['error']; }
      return ['ok' => true, 'bookings' => count($list), 'sent' => $sent, 'refunds' => $refunds, 'errors' => $errs];
    case 'trip/seats':
      $t = one('SELECT * FROM {trips} WHERE id=?', [(int)($_GET['id'] ?? 0)]); if (!$t) fail('Reise nicht gefunden.', 404);
      $bus = bus_row((int)$t['bus_id']); $adm = admissions((int)$t['id']);
      $occ = all("SELECT x.seat, x.name, x.type, x.cat_name, x.room, x.options, b.id AS booking_id, b.number, b.status, b.due_date, s.name AS stop FROM {booking_travelers} x JOIN {bookings} b ON b.id=x.booking_id LEFT JOIN {stops} s ON s.id=b.stop_id WHERE x.trip_id=? AND b.status<>'cancelled' ORDER BY x.seat", [$t['id']]);
      // Zusatzleistungen zum Bestellen: Personen (Erw./Kinder) bzw. Buchungen, dazu „vor Ort“
      $sum = []; foreach ($adm as $a) $sum[$a['id']] = ['name' => $a['name'], 'adult' => 0, 'child' => 0, 'buchungen' => 0, 'id' => $a['id'], 'mode' => $a['mode'], 'unit' => $a['unit'], 'pay' => $a['pay']];
      foreach ($occ as $o) { $op = json_decode($o['options'], true) ?: []; foreach ($sum as &$s) if ($s['unit'] === 'person' && ($s['mode'] === 'incl' || in_array($s['id'], $op, true))) $s[$o['type'] === 'child' ? 'child' : 'adult']++; unset($s); }
      foreach (all("SELECT extras FROM {bookings} WHERE trip_id=? AND status<>'cancelled'", [$t['id']]) as $bx) foreach (json_decode((string)$bx['extras'], true) ?: [] as $z) if (($z['einheit'] ?? '') === 'buchung' && isset($sum[(int)$z['id']])) $sum[(int)$z['id']]['buchungen']++;
      $sum = array_values($sum);
      $stops = all('SELECT s.name, ts.dep_time, ts.ret_time, (SELECT COUNT(*) FROM {booking_travelers} x JOIN {bookings} b ON b.id=x.booking_id WHERE b.trip_id=ts.trip_id AND b.stop_id=ts.stop_id AND b.status<>\'cancelled\') AS pax FROM {trip_stops} ts JOIN {stops} s ON s.id=ts.stop_id WHERE ts.trip_id=? ORDER BY ts.dep_time', [$t['id']]);
      return ['trip' => ['id' => (int)$t['id'], 'title' => $t['title'], 'start_date' => $t['start_date'], 'min_pax' => (int)$t['min_pax'], 'break_even' => (int)$t['break_even']], 'bus' => $bus ? bus_out($bus) : null,
        'occupants' => array_map(fn($o) => ['seat' => (int)$o['seat'], 'name' => $o['name'], 'type' => $o['type'], 'cat' => (string)($o['cat_name'] ?? ''), 'room' => $o['room'], 'booking_id' => (int)$o['booking_id'], 'number' => $o['number'], 'status' => $o['status'], 'overdue' => $o['status'] === 'open' && $o['due_date'] < today(), 'stop' => $o['stop']], $occ),
        'admissions' => $sum, 'stops' => array_map(fn($s) => ['name' => $s['name'], 'dep' => hm($s['dep_time']), 'ret' => hm($s['ret_time']), 'pax' => (int)$s['pax']], $stops)];
    case 'trip/export':
      $t = one('SELECT * FROM {trips} WHERE id=?', [(int)($_GET['id'] ?? 0)]); if (!$t) fail('Reise nicht gefunden.', 404);
      $rows = all("SELECT x.seat, x.name, x.type, x.cat_name, x.room, b.number, b.name AS booker, b.phone, b.email, s.name AS stop, ts.dep_time, b.status, b.total FROM {booking_travelers} x JOIN {bookings} b ON b.id=x.booking_id LEFT JOIN {stops} s ON s.id=b.stop_id LEFT JOIN {trip_stops} ts ON ts.trip_id=b.trip_id AND ts.stop_id=b.stop_id WHERE x.trip_id=? AND b.status<>'cancelled' ORDER BY x.seat", [$t['id']]);
      header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="passagierliste-' . $t['start_date'] . '.csv"');
      $f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF");
      fputcsv($f, ['Platz', 'Name', 'Tarif', 'Zimmer', 'Buchung', 'Gebucht von', 'Telefon', 'E-Mail', 'Zustieg', 'Abfahrt', 'Status'], ';');
      foreach ($rows as $x) fputcsv($f, [$x['seat'], $x['name'], $x['cat_name'] !== '' ? $x['cat_name'] : ($x['type'] === 'child' ? 'Kind' : 'Erw.'), ['ez' => 'Einzelzimmer', 'dz' => 'Doppelzimmer'][$x['room'] ?? ''] ?? '', $x['number'], $x['booker'], $x['phone'], $x['email'], $x['stop'], hm($x['dep_time']), $x['status'] === 'paid' ? 'bezahlt' : 'offen'], ';');
      fclose($f); return null;

    /* Busse */
    case 'buses':
      return ['buses' => array_map(function ($b) { $o = bus_out($b); $o['trips'] = (int)val('SELECT COUNT(*) FROM {trips} WHERE bus_id=?', [$b['id']]); $o['aktiv'] = $b['aktiv'] ?? true; return $o; }, bus_all()),
        'core' => core_modus(), 'core_url' => core_modus() ? admin_url('admin.php?page=ldm-fahrzeuge') : ''];
    case 'bus/save':
      if (core_modus()) fail('Busse werden jetzt zentral unter „Ledermair › Fahrzeuge“ gepflegt.');
      $id = (int)($in['id'] ?? 0); $name = str($in, 'name', 120);
      if ($name === '') fail('Bitte eine Bezeichnung eingeben.');
      $layout = array_values(array_map('strval', (array)($in['layout'] ?? [])));
      if (!$layout || count($layout) > 30) fail('Der Sitzplan braucht mindestens eine und höchstens 30 Reihen.');
      foreach ($layout as $r) if (!preg_match(LAYOUT_RE, $r)) fail('Der Sitzplan enthält ungültige Felder.');
      while ($layout && trim(end($layout), '.') === '') array_pop($layout); // leere Reihen am Ende weg
      $bus = ['layout' => json_encode($layout)];
      if (bus_bookable($bus) < 1) fail('Der Sitzplan braucht mindestens einen buchbaren Sitz.');
      $eq = array_values(array_intersect((array)($in['equipment'] ?? []), EQUIPMENT));
      $sum = bus_total($bus) . ' Sitze';
      if ($id) {
        foreach (all("SELECT x.trip_id, x.seat, t.title FROM {booking_travelers} x JOIN {bookings} b ON b.id=x.booking_id JOIN {trips} t ON t.id=x.trip_id WHERE t.bus_id=? AND b.status<>'cancelled'", [$id]) as $x) {
          if ((int)$x['seat'] > bus_total($bus)) fail('Bei „' . $x['title'] . '“ ist Platz ' . $x['seat'] . ' gebucht – so viele Plätze muss der Bus behalten.');
          if (in_array((int)$x['seat'], bus_blocked($bus), true)) fail('Platz ' . $x['seat'] . ' ist bei „' . $x['title'] . '“ gebucht und kann nicht gesperrt werden.');
        }
        q("UPDATE {buses} SET name=?, layout=?, rows_def=?, door_mid=0, blocked='', equipment=?, style=?, image=? WHERE id=?", [$name, $bus['layout'], $sum, json_encode($eq), str($in, 'style', 20) ?: 'modern', ($in['image'] ?? '') ?: null, $id]);
      } else {
        q("INSERT INTO {buses} (name,layout,rows_def,door_mid,blocked,equipment,style,image,sort) VALUES (?,?,?,0,'',?,?,?,?)", [$name, $bus['layout'], $sum, json_encode($eq), str($in, 'style', 20) ?: 'modern', ($in['image'] ?? '') ?: null, 99]);
        $id = (int)db()->lastInsertId();
      }
      return ['id' => $id];
    case 'bus/delete':
      if (core_modus()) fail('Busse werden jetzt zentral unter „Ledermair › Fahrzeuge“ gepflegt.');
      $id = (int)($in['id'] ?? 0); if ((int)val('SELECT COUNT(*) FROM {trips} WHERE bus_id=?', [$id])) fail('Der Bus ist Reisen zugewiesen und kann nicht gelöscht werden.');
      q('DELETE FROM {buses} WHERE id=?', [$id]); return ['ok' => true];

    /* Kategorien und Abfahrtsorte */
    case 'master':
      return ['categories' => array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name'], 'sort' => (int)$c['sort'], 'active' => (int)$c['active'], 'used' => (int)$c['used']], all('SELECT c.*, (SELECT COUNT(*) FROM {trips} t WHERE t.category_id=c.id) AS used FROM {categories} c ORDER BY sort,name')),
        'stops' => array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name'], 'sort' => (int)$c['sort'], 'active' => (int)$c['active'], 'used' => (int)$c['used']], all('SELECT s.*, (SELECT COUNT(*) FROM {trip_stops} t WHERE t.stop_id=s.id) AS used FROM {stops} s ORDER BY sort,name'))];
    case 'master/save':
      $tbl = ($in['kind'] ?? '') === 'stop' ? 'stops' : 'categories'; $name = str($in, 'name', 190); if ($name === '') fail('Bitte einen Namen eingeben.');
      $id = (int)($in['id'] ?? 0); $sort = (int)($in['sort'] ?? 0); $act = empty($in['active']) ? 0 : 1;
      if ($id) q("UPDATE {{$tbl}} SET name=?, sort=?, active=? WHERE id=?", [$name, $sort, $act, $id]);
      else { q("INSERT INTO {{$tbl}} (name,sort,active) VALUES (?,?,?)", [$name, $sort ?: (int)val("SELECT COALESCE(MAX(sort),0)+1 FROM {{$tbl}}"), $act]); $id = (int)db()->lastInsertId(); }
      return ['id' => $id];
    case 'master/delete':
      $stop = ($in['kind'] ?? '') === 'stop'; $id = (int)($in['id'] ?? 0);
      $used = (int)val($stop ? 'SELECT COUNT(*) FROM {trip_stops} WHERE stop_id=?' : 'SELECT COUNT(*) FROM {trips} WHERE category_id=?', [$id]);
      if ($used) fail(($stop ? 'Dieser Abfahrtsort' : 'Diese Kategorie') . " wird bei $used Reise(n) verwendet – bitte deaktivieren statt löschen.");
      q($stop ? 'DELETE FROM {stops} WHERE id=?' : 'DELETE FROM {categories} WHERE id=?', [$id]); return ['ok' => true];

    /* Codes */
    case 'codes':
      return ['codes' => array_map(fn($c) => ['id' => (int)$c['id'], 'code' => $c['code'], 'type' => $c['type'], 'value' => (float)$c['value'], 'balance' => $c['balance'] !== null ? (float)$c['balance'] : null,
        'max_uses' => (int)$c['max_uses'], 'used' => (int)$c['used'], 'valid_until' => $c['valid_until'], 'trip_id' => $c['trip_id'] ? (int)$c['trip_id'] : null, 'trip' => $c['title'], 'note' => $c['note'], 'active' => (int)$c['active'], 'label' => code_label($c)],
        all('SELECT c.*, t.title FROM {codes} c LEFT JOIN {trips} t ON t.id=c.trip_id ORDER BY c.created_at DESC, c.id DESC'))];
    case 'code/save':
      $id = (int)($in['id'] ?? 0); $valid = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['valid_until'] ?? '')) ? $in['valid_until'] : null;
      $trip = (int)($in['trip_id'] ?? 0) ?: null; $note = str($in, 'note', 300); $max = max(0, (int)($in['max_uses'] ?? 0));
      if ($id) { q('UPDATE {codes} SET valid_until=?, trip_id=?, note=?, max_uses=?, active=? WHERE id=?', [$valid, $trip, $note, $max, empty($in['active']) ? 0 : 1, $id]); return ['id' => $id]; }
      $code = strtoupper(str($in, 'code', 40)); $type = (string)($in['type'] ?? ''); $value = (float)($in['value'] ?? 0);
      if (!preg_match('/^[A-Z0-9-]{4,20}$/', $code)) fail('Der Code braucht 4–20 Zeichen (Buchstaben, Ziffern, Bindestrich).');
      if (!in_array($type, CODE_TYPES, true)) fail('Unbekannte Art.');
      if ($value <= 0 || ($type === 'prozent' && $value > 100)) fail('Bitte einen gültigen Wert eingeben.');
      if (one('SELECT 1 FROM {codes} WHERE code=?', [$code])) fail('Diesen Code gibt es schon.');
      q('INSERT INTO {codes} (code,type,value,balance,max_uses,valid_until,trip_id,note,created_at) VALUES (?,?,?,?,?,?,?,?,?)', [$code, $type, $value, $type === 'gutschein' ? $value : null, $max, $valid, $trip, $note, now()]);
      return ['id' => (int)db()->lastInsertId()];

    /* E-Mail-Texte */
    case 'templates':
      if (core_mail()) return ['zentral' => ldm_mail_vorlagen_url(MAIL_MODUL), 'templates' => array_map(fn($k) => ['k' => $k, 'label' => TEMPLATES[$k][0], 'desc' => TEMPLATES[$k][1]], array_keys(TEMPLATES))];
      $rows = []; foreach (all('SELECT * FROM {mail_templates}') as $t) $rows[$t['k']] = $t;
      $list = []; foreach (TEMPLATES as $k => [$label, $desc]) $list[] = ['k' => $k, 'label' => $label, 'desc' => $desc, 'subject' => $rows[$k]['subject'] ?? '', 'body' => $rows[$k]['body'] ?? '', 'updated_at' => $rows[$k]['updated_at'] ?? null];
      return ['templates' => $list, 'placeholders' => PLACEHOLDERS, 'has_booking' => (bool)val('SELECT COUNT(*) FROM {bookings}')];
    case 'template/save':
      if (core_mail()) fail('Die E-Mail-Texte werden unter Ledermair › E-Mail bearbeitet.');
      $k = (string)($in['k'] ?? ''); if (!isset(TEMPLATES[$k])) fail('Unbekannte Vorlage.');
      $s = str($in, 'subject', 300); $b = sanitize_html((string)($in['body'] ?? '')); if ($s === '' || $b === '') fail('Betreff und Text dürfen nicht leer sein.');
      q('INSERT INTO {mail_templates} (k,subject,body,updated_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE subject=VALUES(subject), body=VALUES(body), updated_at=VALUES(updated_at)', [$k, $s, $b, now()]);
      return ['ok' => true, 'body' => $b];
    case 'template/reset':
      $k = (string)($in['k'] ?? ''); $d = default_templates()[$k] ?? null; if (!$d) fail('Unbekannte Vorlage.');
      q('UPDATE {mail_templates} SET subject=?, body=?, updated_at=? WHERE k=?', [$d[0], $d[1], now(), $k]); return ['subject' => $d[0], 'body' => $d[1]];
    case 'template/preview':
    case 'template/test':
      $bid = (int)val('SELECT id FROM {bookings} ORDER BY id DESC LIMIT 1'); if (!$bid) fail('Für die Vorschau wird mindestens eine Buchung benötigt (z. B. eine Testbuchung).');
      $vals = placeholder_values(booking_ctx($bid), ['grund' => 'Beispielgrund']);
      $subject = fill(str($in, 'subject', 300), $vals, true); $body = fill(sanitize_html((string)($in['body'] ?? '')), $vals);
      if ($r === 'template/preview') return ['subject' => $subject, 'html' => mail_layout($subject, $body), 'number' => val('SELECT number FROM {bookings} WHERE id=?', [$bid])];
      $m = mail_send($me['email'], '[Test] ' . $subject, $body); if (!$m['ok']) fail('Test-Mail nicht gesendet: ' . $m['error']);
      return ['ok' => true, 'to' => $me['email'], 'via' => $m['via'] ?? ''];

    /* Einstellungen, Benutzer, Upload */
    case 'settings':
      $keys = ['company', 'phone', 'notify_email', 'mail_from', 'mail_from_name', 'bank_owner', 'bank_name', 'bank_iban', 'bank_bic', 'pay_days', 'pay_before', 'max_persons', 'agb_url', 'privacy_url', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'number_prefix', 'paypal_enabled', 'paypal_mode', 'paypal_client_id', 'paypal_hold'];
      $s = []; foreach ($keys as $k) $s[$k] = setting($k);
      $s['smtp_pass_set'] = setting('smtp_pass') !== ''; $s['paypal_secret_set'] = setting('paypal_secret') !== ''; $s['curl'] = function_exists('curl_init');
      return ['settings' => $s, 'mode' => env('mode'), 'version' => VERSION, 'trips' => (int)val('SELECT COUNT(*) FROM {trips}'), 'demo' => demo_loaded(),
        'core_felder' => core_zahlung() ? array_merge(array_keys(CORE_EINSTELLUNGEN), array_keys(CORE_ZAHLUNG)) : (core_modus() ? array_keys(CORE_EINSTELLUNGEN) : []),
        'core_url' => core_zahlung() || core_modus() ? admin_url('admin.php?page=ldm-einstellungen') : '',
        'zahlung_zentral' => core_zahlung() ? admin_url('admin.php?page=ldm-einstellungen') : '',
        'mail_zentral' => core_mail() ? ldm_mail_vorlagen_url(MAIL_MODUL) : ''];
    case 'settings/save':
      $text = ['company' => 120, 'phone' => 60, 'notify_email' => 190, 'mail_from' => 190, 'mail_from_name' => 120, 'bank_owner' => 120, 'bank_name' => 120, 'bank_iban' => 40, 'bank_bic' => 20, 'agb_url' => 300, 'privacy_url' => 300, 'smtp_host' => 190, 'smtp_user' => 190, 'number_prefix' => 6];
      foreach ($text as $k => $max) if (array_key_exists($k, $in)) setting_set($k, str($in, $k, $max));
      foreach (['pay_days' => [0, 90], 'pay_before' => [0, 60], 'max_persons' => [1, 99], 'smtp_port' => [1, 65535]] as $k => [$lo, $hi]) if (array_key_exists($k, $in)) setting_set($k, (string)max($lo, min($hi, (int)$in[$k])));
      if (isset($in['smtp_secure']) && in_array($in['smtp_secure'], ['tls', 'ssl', 'none'], true)) setting_set('smtp_secure', $in['smtp_secure']);
      if (isset($in['smtp_pass']) && $in['smtp_pass'] !== '') setting_set('smtp_pass', (string)$in['smtp_pass']);
      if (!empty($in['smtp_pass_clear'])) setting_set('smtp_pass', '');
      if (core_zahlung()) unset($in['paypal_client_id'], $in['paypal_secret'], $in['paypal_mode'], $in['paypal_hold'], $in['paypal_enabled']); // zentral im Core
      if (array_key_exists('paypal_client_id', $in)) setting_set('paypal_client_id', str($in, 'paypal_client_id', 200));
      if (isset($in['paypal_secret']) && $in['paypal_secret'] !== '') setting_set('paypal_secret', trim((string)$in['paypal_secret']));
      if (isset($in['paypal_mode'])) setting_set('paypal_mode', $in['paypal_mode'] === 'live' ? 'live' : 'sandbox');
      if (isset($in['paypal_hold'])) setting_set('paypal_hold', (string)max(5, min(60, (int)$in['paypal_hold'])));
      if (array_key_exists('paypal_enabled', $in)) {
        $on = !empty($in['paypal_enabled']) && $in['paypal_enabled'] !== '0';
        if ($on && (setting('paypal_client_id') === '' || setting('paypal_secret') === '')) fail('Für PayPal bitte Client-ID und Secret eintragen.');
        setting_set('paypal_enabled', $on ? '1' : '0');
      }
      foreach (['notify_email', 'mail_from'] as $k) if (setting($k) !== '' && !filter_var(setting($k), FILTER_VALIDATE_EMAIL)) fail('Die Adresse bei „' . ($k === 'mail_from' ? 'Absender' : 'Benachrichtigung') . '“ ist ungültig.');
      if (!preg_match('/^[A-Z0-9]{1,6}$/', setting('number_prefix', 'LR'))) setting_set('number_prefix', 'LR');
      return ['ok' => true];
    case 'paypal/test':
      if (core_zahlung()) { $pp = \Ledermair\Suite\Core\Zahlungen::art('paypal'); $t = $pp ? $pp->testen() : new \WP_Error('x', 'PayPal fehlt.'); if (is_wp_error($t)) fail($t->get_error_message()); return ['ok' => true, 'mode' => $pp->test() ? 'Testmodus (Sandbox)' : 'Live']; }
      if (setting('paypal_client_id') === '' || setting('paypal_secret') === '') fail('Bitte zuerst Client-ID und Secret speichern.');
      try { pp_token(true); } catch (\Throwable $e) { fail($e->getMessage()); }
      return ['ok' => true, 'mode' => pp_sandbox() ? 'Testmodus (Sandbox)' : 'Live'];
    case 'mail/test':
      $to = str($in, 'to', 190) ?: $me['email'];
      if (core_mail()) { if (!ldm_mail('core_test', $to, [], ['modul' => MAIL_MODUL])) fail('Test-Mail nicht gesendet – Grund siehe Ledermair › E-Mail › Versandprotokoll.'); return ['ok' => true, 'to' => $to, 'via' => 'zentrale E-Mail']; }
      $m = mail_send($to, 'Test-E-Mail Reisebuchung', '<p>Diese Test-E-Mail wurde aus dem Backend der Reisebuchung gesendet. Der Versand funktioniert.</p>');
      if (!$m['ok']) fail($m['error']); return ['ok' => true, 'to' => $to, 'via' => $m['via'] ?? ''];
    case 'users':
      return ['users' => array_map(fn($u) => ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'active' => (int)$u['active'], 'last_login' => $u['last_login'], 'me' => (int)$u['id'] === (int)$me['id']], all('SELECT * FROM {users} ORDER BY name'))];
    case 'user/save':
      $id = (int)($in['id'] ?? 0); $email = mb_strtolower(str($in, 'email', 190)); $name = str($in, 'name', 120); $pw = (string)($in['password'] ?? ''); $act = empty($in['active']) ? 0 : 1;
      if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Bitte eine gültige E-Mail-Adresse angeben.');
      if ($pw !== '' && mb_strlen($pw) < 10) fail('Das Passwort muss mindestens 10 Zeichen lang sein.');
      if (is_callable(env('auth_fn'))) fail('In WordPress werden die Zugänge über die WordPress-Benutzer verwaltet.');
      if ($id === (int)$me['id'] && !$act) fail('Sie können sich nicht selbst deaktivieren.');
      if (one('SELECT 1 FROM {users} WHERE email=? AND id<>?', [$email, $id])) fail('Diese E-Mail-Adresse ist bereits vergeben.');
      if ($id) { q('UPDATE {users} SET email=?, name=?, active=? WHERE id=?', [$email, $name, $act, $id]); if ($pw !== '') q('UPDATE {users} SET pass_hash=? WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), $id]); }
      else { if ($pw === '') fail('Bitte ein Passwort für den neuen Zugang vergeben.'); q('INSERT INTO {users} (email,pass_hash,name,active,created_at) VALUES (?,?,?,?,?)', [$email, password_hash($pw, PASSWORD_DEFAULT), $name, $act, now()]); }
      return ['ok' => true];
    case 'upload':
      if (empty($_FILES['file'])) fail('Keine Datei empfangen.');
      $f = upload_image($_FILES['file'], max(200, min(2400, (int)($_GET['w'] ?? 1600) ?: 1600)), !empty($_GET['thumb']) ? 480 : 0);
      return ['file' => $f, 'url' => upload_url($f), 'thumb' => !empty($_GET['thumb']) ? upload_url('t-' . $f) : upload_url($f)];
    case 'demo/remove': return demo_remove();
    case 'stats':
      return ['trips' => (int)val("SELECT COUNT(*) FROM {trips} WHERE status='online' AND start_date>=?", [today()])];
  }
  fail('Unbekannte Anfrage.', 404);
}

/* ---------- Stornierung (ab 3.7.0) ---------- */
const STORNO_GRUENDE = ['zahlung' => 'Kein Zahlungseingang', 'widerruf' => 'Widerspruch / Widerruf', 'veranstalter' => 'Absage durch den Veranstalter', 'kunde' => 'Absage durch den Kunden'];
/** Stornobedingung der Reise: eingestellt oder automatisch (mehrtägig = Pauschalreise, sonst Tagesfahrt) */
function storno_profil(array $trip): string { return (string)($trip['storno_profil'] ?? '') !== '' ? (string)$trip['storno_profil'] : ($trip['end_date'] ? 'pauschalreise' : 'tagesfahrt'); }
/**
 * Stornogebühr, Erstattung und offenen Betrag berechnen. Nur bei „Absage durch den Kunden“ fällt eine Gebühr an
 * (Stornobedingungen des Core); „kulanz“ = alles erstatten; „gebuehr“ = Betrag von Hand.
 */
function storno_rechnen(array $b, array $trip, string $grund, array $in = []): array {
  $bezahlt = $b['status'] === 'paid' ? r2((float)$b['total'] - (float)$b['refunded']) : 0.0;
  $personen = (int)val('SELECT COUNT(*) FROM {booking_travelers} WHERE booking_id=?', [$b['id']]);
  $r = ['grund' => $grund, 'bezahlt' => $bezahlt, 'gebuehr' => 0.0, 'text' => '', 'profil' => '', 'berechnet' => null];
  if ($grund === 'kunde') {
    if (function_exists('ldm_storno_berechnen')) {
      $c = ldm_storno_berechnen((float)$b['total'], (string)$trip['start_date'], ['profil' => storno_profil($trip), 'personen' => $personen, 'bezahlt' => $bezahlt]);
      $r['berechnet'] = $c; $r['gebuehr'] = (float)$c['gebuehr']; $r['text'] = $c['name'] . ': ' . $c['text']; $r['profil'] = $c['name'];
    } else { $r['gebuehr'] = (float)$b['total']; $r['text'] = 'Stornobedingungen nicht verfügbar (Core ab 0.15.0 nötig) – voller Preis'; }
    if (!empty($in['kulanz'])) { $r['gebuehr'] = 0.0; $r['text'] = 'Kulanz – keine Stornogebühr'; }
    elseif (isset($in['gebuehr']) && $in['gebuehr'] !== '' && $in['gebuehr'] !== null && abs((float)$in['gebuehr'] - $r['gebuehr']) > 0.004) { $r['gebuehr'] = r2(max(0, min((float)$b['total'], (float)$in['gebuehr']))); $r['text'] .= ' – angepasst auf ' . money($r['gebuehr']); }
  }
  $r['gebuehr'] = r2($r['gebuehr']); $r['erstattung'] = r2(max(0, $bezahlt - $r['gebuehr'])); $r['offen'] = r2(max(0, $r['gebuehr'] - $bezahlt));
  $za = zahlungsart($b['pay_method']); $r['online'] = $b['status'] === 'paid' && $za && $za->kann_erstatten($b); $r['art'] = zahlungsart_name($b['pay_method']);
  return $r;
}
function storno_ausfuehren(array $b, array $in, array $me): array {
  $trip = one('SELECT * FROM {trips} WHERE id=?', [$b['trip_id']]);
  $grund = (string)($in['grund'] ?? ''); if (!isset(STORNO_GRUENDE[$grund])) fail('Bitte einen Stornogrund wählen.');
  $c = storno_rechnen($b, $trip, $grund, $in);
  $notiz = str($in, 'notiz', 300);
  $reason = STORNO_GRUENDE[$grund] . ($notiz !== '' ? ': ' . $notiz : '');
  $restore = array_key_exists('restore_code', $in) ? !empty($in['restore_code']) : $grund !== 'kunde';
  $pdo = db(); $pdo->beginTransaction();
  try {
    q("UPDATE {bookings} SET status='cancelled', cancelled_at=?, cancel_reason=?, code_restored=?, hold_until=NULL, storno_grund=?, storno_text=?, storno_gebuehr=?, storno_rueck=?, storno_erstattung=?, storno_offen=?, due_date=? WHERE id=?",
      [now(), $reason, $b['code'] && $restore ? 1 : 0, $grund, mb_substr($c['text'], 0, 300), $c['gebuehr'], $c['erstattung'], $c['erstattung'], $c['offen'], $c['offen'] > 0 ? add_days(today(), max(7, (int)setting('pay_days', '14'))) : $b['due_date'], $b['id']]);
    release_booking($b, $restore); $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  zahlung_log((int)$b['id'], (string)$b['pay_method'], 'storniert', $c['gebuehr'] ?: null, '', true, $reason . ' (' . $me['name'] . ')' . ($c['gebuehr'] > 0 ? ' – Stornogebühr ' . money($c['gebuehr']) : '') . ($c['erstattung'] > 0 ? ', Erstattung ' . money($c['erstattung']) : '') . ($c['offen'] > 0 ? ', offen ' . money($c['offen']) : ''));
  $rf = null;
  if ($c['erstattung'] > 0 && $c['online'] && (!array_key_exists('refund', $in) || !empty($in['refund']))) {
    $rf = zahlung_erstatten($b, $c['erstattung']);
    if ($rf['ok']) q('UPDATE {bookings} SET storno_erstattung=0 WHERE id=?', [$b['id']]); // erledigt über den Anbieter
  }
  $m = !empty($in['notify']) ? send_tpl('storno', (int)$b['id'], ['grund' => $reason]) : null;
  return ['ok' => true, 'mail' => $m, 'refund' => $rf, 'storno' => $c];
}

/* ---------- Fotogalerie (ab 3.5.0) ---------- */
/** Fotos einer Reise für die Ausgabe: url, thumb, text */
function galerie(?string $json): array {
  $dir = (string)env('upload_dir'); $out = [];
  foreach (json_decode((string)$json, true) ?: [] as $g) {
    $f = (string)($g['file'] ?? ''); if (!preg_match('/^\d{6}-[0-9a-f]{12}\.jpg$/', $f)) continue;
    $out[] = ['file' => $f, 'url' => upload_url($f), 'thumb' => is_file($dir . '/t-' . $f) ? upload_url('t-' . $f) : upload_url($f), 'text' => (string)($g['text'] ?? '')];
  }
  return $out;
}
/** Eingabe aus dem Reise-Formular prüfen (nur hochgeladene Dateien, höchstens 40) */
function galerie_speichern($in): string {
  $dir = (string)env('upload_dir'); $out = [];
  foreach ((array)$in as $g) {
    $g = (array)$g; $f = (string)($g['file'] ?? '');
    if (!preg_match('/^\d{6}-[0-9a-f]{12}\.jpg$/', $f) || !is_file($dir . '/' . $f)) continue;
    $out[] = ['file' => $f, 'text' => mb_substr(trim(strip_tags((string)($g['text'] ?? ''))), 0, 200)];
    if (count($out) >= 40) break;
  }
  return json_encode($out, JSON_UNESCAPED_UNICODE);
}

/* ---------- Kurzlink (ab 3.4.0) ---------- */
/** Kurzname aus Text: Kleinbuchstaben, Ziffern, Bindestrich; Umlaute ausgeschrieben */
function kurzname(string $s): string {
  $s = strtr(mb_strtolower(trim($s)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', '&' => '-und-']);
  if (function_exists('remove_accents')) $s = remove_accents($s);
  $s = trim((string)preg_replace('/[^a-z0-9]+/', '-', $s), '-');
  return trim(mb_substr($s, 0, 60), '-');
}
/** Freier Kurzname (bei Gleichstand -2, -3 …) */
function kurzname_frei(string $text, int $id = 0): string {
  $b = kurzname($text) ?: 'reise'; $k = $b; $n = 2;
  while (one('SELECT 1 FROM {trips} WHERE slug=? AND id<>?', [$k, $id])) $k = $b . '-' . $n++;
  return $k;
}
/** Öffentliche Adresse des Kurzlinks; $scan = Variante für QR-Codes (zählt Scans) */
function kurz_url(string $slug, bool $scan = false): string {
  if ($slug === '' || !function_exists('home_url')) return '';
  $u = get_option('permalink_structure') ? home_url('/r/' . $slug) : add_query_arg('lmr_kurz', $slug, home_url('/'));
  return $scan ? add_query_arg('q', '1', $u) : $u;
}

function trip_save(array $in): array {
  $id = (int)($in['id'] ?? 0); $old = $id ? one('SELECT * FROM {trips} WHERE id=?', [$id]) : null;
  if ($id && !$old) fail('Reise nicht gefunden.');
  $f = ['title' => str($in, 'title', 190), 'category_id' => (int)($in['category_id'] ?? 0) ?: null, 'country' => strtoupper(str($in, 'country', 2)), 'start_date' => (string)($in['start_date'] ?? ''),
    'end_date' => ($in['end_date'] ?? '') ?: null, 'price' => max(0, (float)($in['price'] ?? 0)), 'single_supp' => ($in['single_supp'] ?? '') === '' || $in['single_supp'] === null ? null : (float)$in['single_supp'],
    'child_age' => str($in, 'child_age', 60), 'bus_id' => (int)($in['bus_id'] ?? 0) ?: null, 'min_pax' => max(0, (int)($in['min_pax'] ?? 0)), 'break_even' => max(0, (int)($in['break_even'] ?? 0)),
    'bus_cost' => ($in['bus_cost'] ?? '') === '' || $in['bus_cost'] === null ? null : (float)$in['bus_cost'], 'short_text' => str($in, 'short_text', 300),
    'description' => sanitize_html((string)($in['description'] ?? '')), 'services' => sanitize_html((string)($in['services'] ?? '')), 'image' => ($in['image'] ?? '') ?: null,
    'status' => in_array($in['status'] ?? '', ['draft', 'online'], true) ? $in['status'] : 'draft',
    'seat_select' => !isset($in['seat_select']) || !empty($in['seat_select']) ? 1 : 0, 'show_min' => !isset($in['show_min']) || !empty($in['show_min']) ? 1 : 0,
    'show_free' => !isset($in['show_free']) || !empty($in['show_free']) ? 1 : 0, 'room_mode' => !empty($in['room_mode']) ? 1 : 0];
  // ab 3.4.0: Kurzname des Kurzlinks (leer = aus dem Titel)
  $kn = kurzname((string)($in['slug'] ?? ''));
  if ($kn !== '' && ($x = one('SELECT title FROM {trips} WHERE slug=? AND id<>?', [$kn, $id]))) fail('Der Kurzlink „' . $kn . '“ ist schon bei der Reise „' . $x['title'] . '“ vergeben.');
  if (array_key_exists('gallery', $in)) $f['gallery'] = galerie_speichern($in['gallery']); // ab 3.5.0
  // ab 3.6.0: Zahlungsziel der Reise (leer = Standard aus den Einstellungen, z. B. 14 Tage nach Buchung)
  $pu = trim((string)($in['pay_until'] ?? ''));
  if ($pu !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $pu)) fail('Bitte das Zahlungsziel als Datum angeben.');
  if ($pu !== '' && $pu > $f['start_date']) fail('Das Zahlungsziel liegt nach dem Reisedatum.');
  $f['pay_until'] = $pu !== '' ? $pu : null;
  if (array_key_exists('storno_profil', $in)) $f['storno_profil'] = preg_match('/^[a-z0-9_]{0,30}$/', (string)$in['storno_profil']) ? (string)$in['storno_profil'] : ''; // ab 3.7.0
  $f['slug'] = $kn !== '' ? $kn : ($old && (string)$old['slug'] !== '' ? (string)$old['slug'] : kurzname_frei(str($in, 'title', 190), $id)); // gedruckte QR-Codes bleiben gültig
  if ($f['room_mode'] && $f['single_supp'] === null) fail('Bitte den Einzelzimmerzuschlag eintragen (0 €, wenn es keinen gibt).');
  if ($old && $old['status'] === 'cancelled') $f['status'] = 'cancelled';
  // ab 3.0.0: Preiskategorien (die erste ist der „ab“-Preis der Reise)
  $pcats = [];
  foreach ((array)($in['cats'] ?? []) as $i => $c) {
    $c = (array)$c; $n = str($c, 'name', 120);
    if ($n === '') fail('Bitte jeder Preiskategorie eine Bezeichnung geben (z. B. Erwachsene, Kinder, Senioren) oder die leere Zeile entfernen.');
    $pcats[] = ['id' => (int)($c['id'] ?? 0), 'name' => $n, 'note' => str($c, 'note', 120), 'price' => max(0, round((float)($c['price'] ?? 0), 2)), 'is_child' => !empty($c['is_child']) ? 1 : 0, 'sort' => $i];
  }
  if (!$pcats && isset($in['price'])) $pcats[] = ['id' => 0, 'name' => 'Erwachsene', 'note' => '', 'price' => $f['price'], 'is_child' => 0, 'sort' => 0];
  if (!$pcats) fail('Bitte mindestens einen Fahrpreis (Preiskategorie) angeben.');
  if (!array_filter($pcats, fn($c) => !$c['is_child'])) fail('Mindestens eine Preiskategorie muss für Erwachsene gelten (nicht „Kind“).');
  $f['price'] = min(array_column(array_filter($pcats, fn($c) => !$c['is_child']), 'price'));
  if ($f['title'] === '') fail('Bitte einen Titel eingeben.');
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['start_date'])) fail('Bitte ein Reisedatum angeben.');
  if ($f['end_date'] && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['end_date']) || $f['end_date'] < $f['start_date'])) fail('Die Rückreise liegt vor dem Reisedatum.');
  if (!isset(COUNTRIES[$f['country']])) fail('Bitte ein Land wählen.');
  if (!$f['bus_id'] || !($bus = bus_row($f['bus_id']))) fail('Bitte einen Bus wählen.');
  $stops = [];
  foreach ((array)($in['stops'] ?? []) as $s) {
    $sid = (int)($s['stop_id'] ?? 0); $dep = clean_time($s['dep'] ?? ''); $ret = clean_time($s['ret'] ?? '');
    if (!$sid) continue; if (!$dep) fail('Bitte bei jedem gewählten Abfahrtsort eine Abfahrtszeit eintragen.');
    if (trim((string)($s['ret'] ?? '')) !== '' && !$ret) fail('Bitte die Rückkunftszeit im Format hh:mm angeben.');
    $stops[$sid] = [$dep, $ret];
  }
  if (!$stops) fail('Bitte mindestens einen Abfahrtsort mit Uhrzeit wählen.');
  $adm = [];
  foreach ((array)($in['admissions'] ?? []) as $i => $a) {
    $a = (array)$a; $n = str($a, 'name', 190); if ($n === '') fail('Bitte jeder Zusatzleistung eine Bezeichnung geben oder die leere Zeile entfernen.');
    $pc = $a['price_child'] ?? null;
    $adm[] = ['id' => (int)($a['id'] ?? 0), 'name' => $n, 'desc' => str($a, 'description', 300), 'pa' => max(0, (float)($a['price_adult'] ?? 0)),
      'pc' => $pc === null || $pc === '' ? null : max(0, (float)$pc), 'mode' => ($a['mode'] ?? '') === 'incl' || ($a['pay'] ?? '') === 'vorort' ? 'incl' : 'opt', // vor Ort ist nie wählbar
      'unit' => ($a['unit'] ?? '') === 'buchung' ? 'buchung' : 'person', 'pay' => ($a['pay'] ?? '') === 'vorort' ? 'vorort' : 'online', 'sort' => $i];
  }
  $moves = [];
  if ($old && (int)$old['bus_id'] !== $f['bus_id']) {
    $moves = bus_plan($id, $bus);
    if ($moves && empty($in['apply_moves'])) return ['needs_moves' => true, 'moves' => $moves, 'bus' => $bus['name']];
  }
  $pdo = db(); $pdo->beginTransaction();
  try {
    $cols = array_keys($f); $n = now();
    if ($id) q('UPDATE {trips} SET ' . implode(',', array_map(fn($c) => "$c=?", $cols)) . ', updated_at=? WHERE id=?', [...array_values($f), $n, $id]);
    else { q('INSERT INTO {trips} (' . implode(',', $cols) . ',created_at,updated_at) VALUES (' . implode(',', array_fill(0, count($cols) + 2, '?')) . ')', [...array_values($f), $n, $n]); $id = (int)$pdo->lastInsertId(); }
    q('DELETE FROM {trip_stops} WHERE trip_id=?', [$id]);
    foreach ($stops as $sid => [$dep, $ret]) q('INSERT INTO {trip_stops} (trip_id,stop_id,dep_time,ret_time) VALUES (?,?,?,?)', [$id, $sid, $dep, $ret]);
    $keep = [];
    foreach ($adm as $a) {
      $w = [$a['name'], $a['desc'], $a['pa'], $a['pc'], $a['mode'], $a['unit'], $a['pay'], $a['sort']];
      if ($a['id'] && one('SELECT 1 FROM {trip_admissions} WHERE id=? AND trip_id=?', [$a['id'], $id])) { q('UPDATE {trip_admissions} SET name=?, description=?, price_adult=?, price_child=?, mode=?, unit=?, pay=?, sort=? WHERE id=?', [...$w, $a['id']]); $keep[] = $a['id']; }
      else { q('INSERT INTO {trip_admissions} (name,description,price_adult,price_child,mode,unit,pay,sort,trip_id) VALUES (?,?,?,?,?,?,?,?,?)', [...$w, $id]); $keep[] = (int)$pdo->lastInsertId(); }
    }
    q('DELETE FROM {trip_admissions} WHERE trip_id=?' . ($keep ? ' AND id NOT IN (' . implode(',', array_map('intval', $keep)) . ')' : ''), [$id]);
    $keep = [];
    foreach ($pcats as $c) {
      $w = [$c['name'], $c['note'], $c['price'], $c['is_child'], $c['sort']];
      if ($c['id'] && one('SELECT 1 FROM {trip_prices} WHERE id=? AND trip_id=?', [$c['id'], $id])) { q('UPDATE {trip_prices} SET name=?, note=?, price=?, is_child=?, sort=? WHERE id=?', [...$w, $c['id']]); $keep[] = $c['id']; }
      else { q('INSERT INTO {trip_prices} (name,note,price,is_child,sort,trip_id) VALUES (?,?,?,?,?,?)', [...$w, $id]); $keep[] = (int)$pdo->lastInsertId(); }
    }
    q('DELETE FROM {trip_prices} WHERE trip_id=?' . ($keep ? ' AND id NOT IN (' . implode(',', array_map('intval', $keep)) . ')' : ''), [$id]);
    // ab 3.6.0: geändertes Zahlungsziel gilt auch für offene Buchungen der Reise
    $anpassen = 0;
    if ($old && (string)($old['pay_until'] ?? '') !== (string)($f['pay_until'] ?? '')) foreach (all("SELECT id, created_at FROM {bookings} WHERE trip_id=? AND status='open'", [$id]) as $ob) { q('UPDATE {bookings} SET due_date=? WHERE id=?', [due_date((string)$ob['created_at'], $f['start_date'], $f['pay_until']), $ob['id']]); $anpassen++; }
    if ($moves) {
      foreach ($moves as $m) q('UPDATE {booking_travelers} SET seat_lock=NULL WHERE id=?', [$m['traveler_id']]);
      foreach ($moves as $m) q('UPDATE {booking_travelers} SET seat=?, seat_lock=? WHERE id=?', [$m['to'], $m['to'], $m['traveler_id']]);
    }
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  $sent = 0;
  if ($moves && !empty($in['notify_moves'])) foreach (array_unique(array_column($moves, 'booking_id')) as $bid) if (send_tpl('sitzplatz', (int)$bid)['ok']) $sent++;
  return ['id' => $id, 'moved' => count($moves), 'sent' => $sent, 'faellig_angepasst' => $anpassen ?? 0];
}
