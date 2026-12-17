<?php
declare(strict_types=1);
/**
 * Tirol erFAHREN: Preis eines Schulausflugs – ab 2.0.0 auf dem Server (Drei-Teile-Rechnung laut Architektur 8.2).
 *
 *  ① Betriebshof → Schule und ③ Schule → Betriebshof: Ledermair-Sätze aus dem Core (km × €/km + Fahrzeit × €/Std.,
 *     ohne Mindestpreis und ohne Zuschläge), nicht gefördert. Schalter „Anfahrt verrechnen“ (WKO-Einstellungen).
 *  ② Schule → Stationen → Schule: WKO-Preistabelle (Band nach Sitzplätzen, Saison, Mindestpreis je Fahrt), gefördert.
 *  Maut für alle verrechneten Teilstrecken nach Core-Mauttabelle, nicht gefördert.
 *  Guide (austriaguide) nach WKO-Tabelle, gefördert. Parkgebühr wie bisher.
 * Alle Beträge inkl. USt. (WKO-Preise sind Bruttopreise; Ledermair-Sätze und Maut werden mit der USt. Österreich hochgerechnet).
 */
namespace Ledermair\TirolErfahren;

if (!defined('ABSPATH')) exit;

/** Tour laden (nur freigegebene). */
function schule_tour(int $id): ?array {
  $p = q('SELECT * FROM partners WHERE id=? AND status="approved"', [$id])->fetch();
  if (!$p) return null;
  $d = json_decode((string)$p['data'], true) ?: [];
  return ($d['kind'] ?? '') === 'tour' && !empty($d['stops']) ? ['id' => (int)$p['id'], 'name' => $p['name']] + $d : null;
}

/** Eingaben aus dem Formular prüfen. */
function schule_eingabe(array $in): ?array {
  $g = (array)($in['geo'] ?? []);
  if (!is_numeric($g['lat'] ?? null) || !is_numeric($g['lng'] ?? null)) return null;
  $date = preg_match('/^\d{4}-\d\d-\d\d$/', (string)($in['date'] ?? '')) ? (string)$in['date'] : '';
  $time = preg_match('/^\d{1,2}:\d\d/', (string)($in['time'] ?? '')) ? substr((string)$in['time'], 0, 5) : '';
  return [
    'geo' => ['lat' => (float)$g['lat'], 'lng' => (float)$g['lng'], 'label' => mb_substr((string)($g['label'] ?? ''), 0, 150), 'town' => mb_substr((string)($g['town'] ?? ''), 0, 100)],
    'schueler' => max(0, min(500, (int)($in['schueler'] ?? 0))), 'begleiter' => max(0, min(60, (int)($in['begleiter'] ?? 0))),
    'stufe' => (int)($in['stufe'] ?? 0), 'date' => $date, 'time' => $time,
  ];
}

const GUIDE_LABEL = ['1' => '1 Stunde', '2' => '2 Stunden', '3' => '3 Stunden', 'halb' => '½ Tag (max. 5 h)', 'tag' => '1 Tag (max. 8 h)'];
const VIERTEL = 4; // WKO: Stunden auf Viertelstunden aufrunden
function q4(float $h): float { return ceil($h * VIERTEL - 1e-9) / VIERTEL; }

/**
 * Preis für eine Tour.
 *
 * @param array $t    Tour (aus schule_tour).
 * @param array $e    Eingabe (aus schule_eingabe).
 * @param bool  $echt Mit Routenplaner (sonst Luftlinien-Schätzung, z. B. für die Übersicht).
 * @return array|null null, wenn nicht rechenbar (keine Schüler:innen); bei fehlendem Core: ['fehler' => …]
 */
function schule_preis(array $t, array $e, bool $echt = true): ?array {
  $sch = $e['schueler']; $beg = $e['begleiter'];
  if ($sch < 1) return null;
  if (!core_ok()) return ['fehler' => 'Der Preisrechner ist gerade nicht verfügbar. Bitte fragen Sie trotzdem an – wir rechnen gerne.'];
  $W = wko_tarif();
  $fleet = te_busse();
  if (!$fleet) return ['fehler' => 'Im Fuhrpark ist noch kein Bus für Tirol erFAHREN eingetragen.'];

  // Route: Betriebshof → Schule → Stationen → Schule → Betriebshof
  $schule = ['lat' => $e['geo']['lat'], 'lng' => $e['geo']['lng']];
  $punkte = array_merge([$schule], array_map(fn($s) => ['lat' => (float)$s['lat'], 'lng' => (float)$s['lng']], $t['stops']), [$schule]);
  $r = ldm_route($punkte, ['betriebshof_start' => true, 'betriebshof_ende' => true, 'nur_schaetzung' => !$echt]);
  if (is_wp_error($r)) return ['fehler' => $r->get_error_message()];
  $ab = $r['abschnitte']; $n = count($ab);
  if ($n < 3) return ['fehler' => 'Die Strecke konnte nicht berechnet werden.'];
  $leer = [$ab[0], $ab[$n - 1]]; $klasse = array_slice($ab, 1, $n - 2);
  $sum = fn(array $a, string $k) => array_sum(array_map(fn($x) => (float)($x[$k] ?? 0), $a));
  $kmK = $sum($klasse, 'km'); $minK = (int)round($sum($klasse, 'minuten'));
  $kmL = $sum($leer, 'km'); $minL = (int)round($sum($leer, 'minuten'));
  $stay = is_numeric($t['stay'] ?? null) && $t['stay'] > 0 ? (float)$t['stay'] : 3.0;

  // Bus: so viele gleiche Busse wie nötig, jeweils der kleinste passende (WKO-Satz richtet sich nach dessen Sitzplätzen)
  $guides = max(1, (int)ceil($sch / max(1, (int)($W['guideMax'] ?? 25))));
  $cap = min((int)($W['maxSitze'] ?? 78), $fleet[count($fleet) - 1]['seats']);
  $pax = $sch + $beg + $guides; $nb = max(1, (int)ceil($pax / max(1, $cap))); $perBus = (int)ceil($pax / $nb);
  $tb = null; foreach ($fleet as $b) { if ($b['seats'] >= $perBus) { $tb = $b; break; } }
  $tb ??= $fleet[count($fleet) - 1];
  $seats = max($tb['seats'], $perBus);
  $band = null; foreach ($W['baender'] as $b) { if ($seats <= (int)$b['bis']) { $band = $b; break; } }
  $band ??= $W['baender'][count($W['baender']) - 1];
  $monat = $e['date'] ? (int)substr($e['date'], 5, 2) : (int)wp_date('n');
  $season = in_array($monat, array_map('intval', (array)$W['hauptsaison']), true) ? 'hs' : 'ns';
  $rate = $band[$season];

  // ② Fahrt mit der Klasse nach WKO
  $hK = $minK / 60; $hKlasse = q4($hK + $stay);
  $raw = $kmK * (float)$rate['km'] + $hKlasse * (float)$rate['h'];
  $min = (float)$W['min'][$season];
  $busK = round(max($min, $raw) * $nb, 2);

  // ① + ③ Anfahrt mit Ledermair-Sätzen (ohne Zuschläge), nicht gefördert
  $ust = (float)(ldm_saetze()['ust']['AT'] ?? 10);
  $brutto = fn(float $netto) => round($netto * (1 + $ust / 100), 2);
  $anfahrt = 0.0; $warn = [];
  $leerVerrechnen = !empty($W['leerVerrechnen']);
  if ($leerVerrechnen) {
    $fk = ldm_fahrtkosten($tb['id'], $kmL, $minL, ['anzahl_busse' => $nb]);
    if (is_wp_error($fk)) return ['fehler' => $fk->get_error_message()];
    $anfahrt = $brutto((float)$fk['netto']);
  }

  // Maut über alle verrechneten Teilstrecken, nicht gefördert
  $mautAb = $leerVerrechnen ? $ab : $klasse;
  $mautKm = []; $sonder = []; $a12 = 0.0;
  foreach ($mautAb as $x) {
    foreach ((array)($x['maut_km'] ?? []) as $land => $km) $mautKm[$land] = ($mautKm[$land] ?? 0) + (float)$km;
    foreach ((array)($x['sonderstrecken'] ?? []) as $s) $sonder[] = $s;
    $a12 += (float)($x['km_a12'] ?? 0);
  }
  $orte = array_values(array_filter(array_merge([$e['geo']['town'], $e['geo']['label']], array_column($t['stops'], 'name'))));
  $m = ldm_maut($mautKm, $tb['id'], ['sonderstrecken' => $sonder, 'orte' => $orte, 'km_a12' => $a12]);
  if (is_wp_error($m)) return ['fehler' => $m->get_error_message()];
  $maut = $brutto((float)$m['betrag'] * $nb);
  foreach ((array)$m['warnungen'] as $w) error_log('[tirol-erfahren] Maut: ' . $w);

  // Parken, Guide
  $park = is_numeric($t['parkFee'] ?? null) ? round((float)$t['parkFee'] * $nb, 2) : 0.0;
  $gk = (string)($t['guide'] ?? 'halb'); $gp = (float)(($W['guide'][$gk] ?? $W['guide']['halb'])[$season === 'hs' ? 1 : 0]);
  $guidePrice = $gp * $guides;

  $total = round($busK + $anfahrt + $maut + $park + $guidePrice, 2);
  $foerderbar = $busK + $park + $guidePrice;
  $foerderung = round($foerderbar * (float)($W['foerderung'] ?? 50) / 100, 2);
  $eigen = round($total - $foerderung, 2);

  // Hinweise
  $einsatz = $hK + $stay + $minL / 60;
  if ($e['stufe'] && ($e['stufe'] < 2 || $e['stufe'] > 9)) $warn[] = 'Gefördert werden nur die 2. bis 9. Schulstufe.';
  if ($hK + $stay > (float)($W['maxEinsatz'] ?? 12)) $warn[] = 'Busseinsatz mit der Klasse ca. ' . str_replace('.', ',', (string)round($hK + $stay, 1)) . ' h – gefördert werden höchstens ' . (int)($W['maxEinsatz'] ?? 12) . ' h pro Tag.';
  if ($e['date']) {
    $tage = (int)floor((strtotime($e['date'] . ' 12:00') - time()) / 86400);
    if ($tage < (int)($W['vorlaufTage'] ?? 21)) $warn[] = 'Das Förderansuchen muss spätestens 3 Wochen vor der Fahrt bei der WKO sein' . ($tage < 0 ? ' – das Datum liegt in der Vergangenheit' : '') . '.';
  }
  if ($nb > 1) $warn[] = "Für $pax Personen sind $nb Busse nötig.";
  $lz = ldm_lenkzeit($minK + $minL, (int)round($stay * 60));
  if ((int)$lz['fahrer'] === 0) $warn[] = 'Diese Tour ist von Ihrer Schule aus mit den Lenk- und Einsatzzeiten an einem Tag kaum machbar – wir beraten Sie gern.';
  elseif ((int)$lz['fahrer'] >= 2) $warn[] = 'Für diese Strecke braucht es voraussichtlich eine:n zweite:n Fahrer:in – das klären wir im Angebot.';

  $ent = null; foreach ((array)($t['prices']['tarife'] ?? []) as $x) { if (isset($x['preis']) && $x['preis'] !== null) { $ent = (float)$x['preis']; break; } }
  $bis = (int)$band['bis']; $prev = 0; foreach ($W['baender'] as $b) { if ((int)$b['bis'] < $bis) $prev = max($prev, (int)$b['bis']); }
  return [
    'sch' => $sch, 'beg' => $beg, 'guides' => $guides, 'pax' => $pax, 'nb' => $nb, 'perBus' => $perBus,
    'fahrzeug' => $tb, 'bandLabel' => $bis >= 999 ? "über $prev Sitzplätze" : "bis $bis Sitzplätze", 'season' => $season, 'rate' => ['h' => (float)$rate['h'], 'km' => (float)$rate['km']],
    'kmK' => round($kmK, 1), 'kmL' => round($kmL, 1), 'hK' => round($hK, 2), 'hL' => round($minL / 60, 2), 'stay' => $stay, 'hKlasse' => $hKlasse,
    'einsatz' => round($einsatz, 2), 'min' => $min, 'minApplied' => $raw < $min, 'busK' => $busK, 'busKRoh' => round($raw * $nb, 2),
    'leerVerrechnen' => $leerVerrechnen, 'anfahrt' => $anfahrt, 'maut' => $maut, 'mautKm' => round(array_sum($mautKm), 1),
    'park' => $park, 'gp' => $gp, 'guidePrice' => $guidePrice, 'total' => $total, 'foerderbar' => round($foerderbar, 2), 'foerderung' => $foerderung,
    'eigen' => $eigen, 'proKind' => round($eigen / $sch, 2), 'eintritt' => $ent,
    'routing' => $r['quelle'] === 'route' ? 'route' : 'luftlinie', 'hinweis' => (string)($r['hinweis'] ?? ''), 'warnungen' => $warn,
  ];
}

/* ---------- Schnittstellen ---------- */
/** POST schule/preis: eine Tour mit Routenplaner (Detailseite) */
function h_schule_preis(): void {
  $in = input();
  $t = schule_tour((int)($in['tourId'] ?? 0)); if (!$t) json_error('Diese Tour ist nicht mehr verfügbar.', 404);
  $e = schule_eingabe($in); if (!$e) json_out(['ok' => true, 'preis' => null]);
  if (rate_limited('schulpreis', 240, 60)) json_error('Zu viele Berechnungen von dieser Adresse. Bitte in einigen Minuten erneut versuchen.', 429);
  note_attempt('schulpreis');
  json_out(['ok' => true, 'preis' => schule_preis($t, $e, true)]);
}
/** POST schule/preise: alle Touren mit Luftlinien-Schätzung (Übersicht), nur die Kernwerte */
function h_schule_preise(): void {
  $e = schule_eingabe(input()); if (!$e || $e['schueler'] < 1) json_out(['ok' => true, 'preise' => (object)[]]);
  $out = [];
  foreach (q('SELECT * FROM partners WHERE status="approved"')->fetchAll() as $p) {
    $d = json_decode((string)$p['data'], true) ?: [];
    if (($d['kind'] ?? '') !== 'tour' || empty($d['stops'])) continue;
    $r = schule_preis(['id' => (int)$p['id'], 'name' => $p['name']] + $d, $e, false);
    if ($r && empty($r['fehler'])) $out[(int)$p['id']] = ['sch' => $r['sch'], 'total' => $r['total'], 'foerderung' => $r['foerderung'], 'proKind' => $r['proKind']];
  }
  json_out(['ok' => true, 'preise' => (object)$out]);
}
