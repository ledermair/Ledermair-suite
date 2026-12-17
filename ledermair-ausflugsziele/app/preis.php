<?php
declare(strict_types=1);
/**
 * Richtpreis für Ausflugsziele und Firmen-Incentives – ab 4.0.0 auf dem Server mit der Standard-Kalkulation des Core.
 *
 * Bus (ldm_kalkulation, Modul „az“): Strecke Betriebshof → Abholort → Ziel → Abholort → Betriebshof, km, Einsatzzeit bzw.
 * Tagessatz, Grundpreis, Mindestpreis, Zuschläge (Wochentag/Feiertag/Saison), Nachtzuschlag, zweite:r Fahrer:in, Maut.
 * Im Modul: Rabattcode, Eintritte (Tarife, Gruppenpreis, Freiplätze), Parkgebühr, Preis pro Person.
 * Alle Beträge für Kund:innen inkl. USt. (Satz aus dem Core, nach km je Land gewichtet).
 */
namespace Ledermair\Ausflugsziele;

if (!defined('ABSPATH')) exit;

const TARIF_TYPEN = ['erwachsene' => 'Erwachsene', 'senioren' => 'Senior:innen', 'kinder' => 'Kinder', 'ermaessigt' => 'Ermäßigt', 'eigen' => 'Eigener Tarif'];
const ERM_GRUPPEN = ['schueler' => 'Schüler:innen', 'student' => 'Studierende', 'behinderung' => 'Menschen mit Behinderung'];

/* ---------- Eintritte (wie bisher im Browser) ---------- */
function tarife_of(array $d): array { $pr = (array)($d['prices'] ?? []); return is_array($pr['tarife'] ?? null) ? $pr['tarife'] : clean_tarife($pr); }
function tarif_label(array $t): string {
  $z = fn($v) => str_replace('.', ',', (string)$v);
  if (!empty($t['label'])) return (string)$t['label'];
  $typ = (string)($t['typ'] ?? '');
  if ($typ === 'senioren') return 'Senior:innen' . (!empty($t['ab']) ? ' ab ' . $z($t['ab']) . ' Jahren' : '');
  if ($typ === 'kinder') { $u = ($t['kriterium'] ?? '') === 'groesse' ? ' cm' : ' Jahre'; return 'Kinder' . (($t['von'] ?? null) !== null || ($t['bis'] ?? null) !== null ? ' ' . $z($t['von'] ?? 0) . '–' . (($t['bis'] ?? null) !== null ? $z($t['bis']) : '…') . $u : ''); }
  if ($typ === 'ermaessigt') { $g = array_merge(array_values(array_filter(array_map(fn($x) => ERM_GRUPPEN[$x] ?? null, (array)($t['gruppen'] ?? [])))), !empty($t['weitere']) ? [(string)$t['weitere']] : []); return 'Ermäßigt' . ($g ? ' (' . implode(', ', $g) . ')' : ''); }
  return TARIF_TYPEN[$typ] ?? 'Tarif';
}
/** Standard-Teilnehmer für die Übersicht: alle Personen auf dem Tarif „Erwachsene“ (sonst dem ersten). */
function default_counts(array $d, int $pax): array {
  $l = tarife_of($d); $t = null;
  foreach ($l as $x) { if (($x['typ'] ?? '') === 'erwachsene') { $t = $x; break; } }
  $t ??= $l[0] ?? null;
  return [$t ? (string)$t['id'] : '_' => $pax];
}
function eur2(float $v): string { return '€ ' . number_format($v, 2, ',', '.'); }
/** Eintritt je Tarif; Gruppenpreis deckelt alle Tarife; Freiplätze werden mit dem günstigsten bezahlten Tarif verrechnet. */
function eintritt(array $d, array $counts, int $pax): array {
  $pr = (array)($d['prices'] ?? []); $tarife = tarife_of($d);
  $group = !empty($pr['groupMin']) && ($pr['groupPrice'] ?? null) !== null && $pax >= (float)$pr['groupMin'];
  $lines = []; $open = !$tarife; $cheapest = null;
  foreach ($tarife as $t) {
    $cnt = (int)($counts[(string)$t['id']] ?? 0); if ($cnt < 1) continue;
    if (($t['preis'] ?? null) === null) { $open = true; $lines[] = [$cnt . ' × ' . tarif_label($t), null]; continue; }
    $pp = $group ? min((float)$t['preis'], (float)$pr['groupPrice']) : (float)$t['preis'];
    if ($pp > 0) $cheapest = $cheapest === null ? $pp : min($cheapest, $pp);
    $lines[] = [$cnt . ' × ' . tarif_label($t) . ($group && $pp < (float)$t['preis'] ? ' (Gruppenpreis)' : '') . ' à ' . eur2($pp), round($cnt * $pp, 2)];
  }
  $free = !empty($pr['freePer']) && $cheapest ? (int)floor($pax / (float)$pr['freePer']) : 0;
  if ($free) $lines[] = [$free . ' ' . ($free > 1 ? 'Freiplätze' : 'Freiplatz') . ' (1 je ' . (int)$pr['freePer'] . ')', -round($free * $cheapest, 2)];
  $sum = max(0.0, array_sum(array_map(fn($l) => (float)($l[1] ?? 0), $lines)));
  return ['lines' => $lines, 'summe' => round($sum, 2), 'offen' => $open, 'tarife' => $tarife];
}

/* ---------- Eingaben ---------- */
function az_partner(int $id): ?array {
  $p = q('SELECT * FROM partners WHERE id=? AND status="approved"', [$id])->fetch();
  if (!$p || partner_kind($p) === 'tour' || $p['lat'] === null) return null;
  return ['id' => (int)$p['id'], 'name' => $p['name'], 'lat' => (float)$p['lat'], 'lng' => (float)$p['lng']] + (json_decode((string)$p['data'], true) ?: []);
}
function preis_eingabe(array $in): ?array {
  $g = (array)($in['geo'] ?? []);
  if (!is_numeric($g['lat'] ?? null) || !is_numeric($g['lng'] ?? null)) return null;
  $counts = [];
  foreach (array_slice((array)($in['counts'] ?? []), 0, 30, true) as $k => $v) { $k = preg_replace('/[^a-z0-9_]/i', '', (string)$k); if ($k !== '') $counts[$k] = max(0, min(1000, (int)$v)); }
  return [
    'geo' => ['lat' => (float)$g['lat'], 'lng' => (float)$g['lng'], 'label' => mb_substr((string)($g['label'] ?? ''), 0, 150), 'town' => mb_substr((string)($g['town'] ?? ''), 0, 100)],
    'counts' => $counts,
    'hours' => is_numeric($in['hours'] ?? null) ? max(0.0, min(14.0, (float)$in['hours'])) : null,
    'date' => preg_match('/^\d{4}-\d\d-\d\d$/', (string)($in['date'] ?? '')) ? (string)$in['date'] : '',
    'time' => preg_match('/^\d{1,2}:\d\d/', (string)($in['time'] ?? '')) ? substr((string)$in['time'], 0, 5) : '08:00',
    'busId' => mb_substr(preg_replace('/[^a-z0-9\-]/', '', (string)($in['busId'] ?? '')), 0, 60),
    'code' => mb_substr(strtoupper(trim((string)($in['code'] ?? ''))), 0, 50),
  ];
}

/* ---------- Rechnung ---------- */
/** Minuten im Nachtfenster (z. B. 00:00–05:00) für einen Einsatz ab $start (Minuten ab Mitternacht des Reisetags). */
function nachtminuten(int $start, int $dauer): int {
  $z = (array)(ldm_saetze()['zuschlaege'] ?? []);
  if ((float)($z['nacht_prozent'] ?? 0) <= 0 || $dauer <= 0) return 0;
  $hm = fn($s) => preg_match('/^(\d{1,2}):(\d\d)$/', (string)$s, $m) ? (int)$m[1] * 60 + (int)$m[2] : 0;
  $von = $hm($z['nacht_von'] ?? '00:00'); $bis = $hm($z['nacht_bis'] ?? '05:00'); if ($bis <= $von) return 0;
  $n = 0;
  for ($d = -1; $d <= 2; $d++) { $a = $d * 1440 + $von; $b = $d * 1440 + $bis; $n += max(0, min($start + $dauer, $b) - max($start, $a)); }
  return $n;
}

/**
 * Strecke für eine Fahrt Abholort ↔ Ziel (mit Betriebshof), über den Core.
 * @return array|string Abschnitte (anfahrt, hinfahrt, rueckfahrt, heimfahrt) + quelle/hinweis oder Fehlertext
 */
function az_strecke(array $e, array $p, bool $echt) {
  $s = ['lat' => $e['geo']['lat'], 'lng' => $e['geo']['lng']]; $z = ['lat' => $p['lat'], 'lng' => $p['lng']];
  $r = ldm_route([$s, $z, $s], ['betriebshof_start' => true, 'betriebshof_ende' => true, 'nur_schaetzung' => !$echt]);
  if (is_wp_error($r)) return $r->get_error_message();
  $a = $r['abschnitte'];
  if (count($a) !== 4) return 'Die Strecke konnte nicht berechnet werden.';
  return ['anfahrt' => $a[0], 'hinfahrt' => $a[1], 'rueckfahrt' => $a[2], 'heimfahrt' => $a[3], 'quelle' => $r['quelle'], 'hinweis' => (string)($r['hinweis'] ?? '')];
}

/** Ein Durchlauf der Core-Kalkulation für Datum/Bus. */
function az_kalk(array $st, array $e, array $p, int $pax, string $datum, string $bustyp, bool $zuschlaege): array {
  $hm = explode(':', $e['time']); $ab = (int)$hm[0] * 60 + (int)$hm[1];
  $stay = $e['hours'] ?? (is_numeric($p['stay'] ?? null) && $p['stay'] > 0 ? (float)$p['stay'] : 3.0);
  $mAn = (int)round((float)$st['anfahrt']['minuten']); $mHin = (int)round((float)$st['hinfahrt']['minuten']);
  $pausen = (int)ldm_lenkzeit($mAn + $mHin)['pausen'];
  $tag0 = new \DateTimeImmutable($datum . ' 00:00', wp_timezone());
  $rueck = $tag0->modify('+' . ($ab + $mHin + $pausen + (int)round($stay * 60)) . ' minutes');
  $fahrt = [
    'abfahrt' => $datum . ' ' . $e['time'], 'rueckfahrt' => $rueck->format('Y-m-d H:i'),
    'strecken' => ['anfahrt' => $st['anfahrt'], 'hinfahrt' => $st['hinfahrt'], 'rueckfahrt' => $st['rueckfahrt'], 'heimfahrt' => $st['heimfahrt']],
    'personen' => $pax, 'reisedaten' => [$datum], 'orte' => array_values(array_filter([$e['geo']['town'], $p['town'] ?? ''])),
  ];
  $opt = ['modul' => MODUL, 'bustyp' => $bustyp, 'zuschlaege' => $zuschlaege];
  $k = ldm_kalkulation($fahrt, $opt);
  if ($k['ok'] && (count($k['variante']['tage']) === 1)) {
    $ruest = (int)(ldm_saetze()['zeit']['ruestzeit'] ?? 0);
    $nacht = nachtminuten($ab - $mAn - intdiv($ruest, 2), (int)$k['variante']['tage'][0]['einsatz']);
    if ($nacht > 0) { $fahrt['nachtminuten'] = $nacht; $k = ldm_kalkulation($fahrt, $opt); $k['nachtminuten'] = $nacht; }
  }
  $k['stay'] = $stay;
  return $k;
}

/** Rabatt (netto, je Bus) für einen Bustyp. */
function az_rabatt(?array $rb, array $kb, array $st, float $busfahrt): float {
  if (!$rb) return 0.0;
  $bt = ldm_bustyp((string)$kb['bustyp'], true); if (!$bt) return 0.0;
  $wert = (float)($rb['wert'] ?? 0); $r = 0.0;
  if ($rb['typ'] === 'freiKm') $r = min($wert, (float)$kb['km']) * (float)$bt['preis_km'];
  elseif ($rb['typ'] === 'anfahrt') {
    $f = ldm_fahrtkosten((string)$kb['bustyp'], (float)$st['anfahrt']['km'] + (float)$st['heimfahrt']['km'], (int)round((float)$st['anfahrt']['minuten'] + (float)$st['heimfahrt']['minuten']));
    $r = is_wp_error($f) ? 0.0 : (float)$f['netto_je_bus'];
  } elseif ($rb['typ'] === 'prozent') $r = $busfahrt * min(100.0, $wert) / 100;
  elseif ($rb['typ'] === 'betrag') $r = $wert; // ab 4.3.0 (zentrale Rabattcodes)
  return round(min($r, $busfahrt), 2);
}

const BUSFAHRT = ['km', 'stunden', 'tagessatz', 'grundpreis', 'mindestpreis', 'zuschlag'];

/**
 * Richtpreis.
 * @param bool $voll Mit Busauswahl und Preisen an anderen Tagen (Detailseite).
 * @return array|null null = nicht rechenbar (keine Personen); ['fehler' => …] bei Problemen
 */
function az_preis(array $p, array $e, bool $echt, ?array $rabatt = null, bool $voll = false, ?array $strecke = null): ?array {
  if (!$e['counts']) $e['counts'] = default_counts($p, 20);
  $pax = array_sum($e['counts']);
  if ($pax < 1) return null;
  if (!core_ok()) return ['fehler' => 'Der Preisrechner ist gerade nicht verfügbar. Bitte fragen Sie trotzdem an – wir rechnen gerne.'];
  $st = $strecke ?? az_strecke($e, $p, $echt);
  if (is_string($st)) return ['fehler' => $st];
  $mitDatum = $e['date'] !== '';
  $datum = $mitDatum ? $e['date'] : wp_date('Y-m-d');
  $k = az_kalk($st, $e, $p, $pax, $datum, $e['busId'], $mitDatum);
  if (!$k['ok']) {
    $t = ['lenkzeit' => 'Diese Fahrt ist mit den Lenk- und Einsatzzeiten an einem Tag nicht machbar – wir planen sie gerne mit Ihnen.',
      'zu_viele_personen' => 'Für Gruppen dieser Größe erstellen wir gerne ein persönliches Angebot.', 'kein_passender_bus' => 'Im Fuhrpark ist noch kein passender Bus eingetragen.'][$k['grund']] ?? (string)($k['text'] ?? 'Nicht berechenbar.');
    return ['fehler' => $t];
  }
  $ent = eintritt($p, $e['counts'], $pax);
  $out = az_ergebnis($k, $st, $p, $pax, $ent, $rabatt);
  $out['routing'] = $st['quelle'] === 'route' ? 'route' : 'luftlinie';
  $out['hinweis'] = $st['hinweis'];
  $out['ohneDatum'] = !$mitDatum;
  if (!$voll) return $out;

  // Busauswahl: passender Bus und größere (Aufpreis)
  $auto = $e['busId'] === '' ? $k : az_kalk($st, $e, $p, $pax, $datum, '', $mitDatum);
  $autoId = $auto['ok'] ? (string)$auto['busse'][0]['bustyp'] : '';
  $opts = [];
  if ($auto['ok']) {
    $fz = [];
    foreach (az_busse() as $b) $fz[$b['id']] = $b;
    foreach (array_merge([$autoId], (array)$auto['groessere']) as $id) {
      $kk = $id === (string)$out['bus']['id'] && count($k['busse']) === 1 ? $k : ($id === $autoId ? $auto : az_kalk($st, $e, $p, $pax, $datum, $id, $mitDatum));
      if (!$kk['ok'] || (string)$kk['busse'][0]['bustyp'] !== $id) continue;
      $rr = az_ergebnis($kk, $st, $p, $pax, $ent, $rabatt);
      $opts[] = ['id' => $id, 'name' => $fz[$id]['name'] ?? $id, 'seats' => $fz[$id]['seats'] ?? 0, 'fotoUrl' => $fz[$id]['fotoUrl'] ?? null, 'n' => $rr['n'], 'total' => $rr['total'], 'auto' => $id === $autoId];
    }
  }
  $out['optionen'] = $opts;
  $out['autoId'] = $autoId;

  // Preise 5 Tage davor und danach (gleiche Strecke)
  $tage = [];
  if ($mitDatum) {
    $d0 = new \DateTimeImmutable($e['date'] . ' 12:00', wp_timezone()); $heute = wp_date('Y-m-d');
    for ($i = -5; $i <= 5; $i++) {
      if ($i === 0) continue;
      $ds = $d0->modify(($i > 0 ? '+' : '') . $i . ' days')->format('Y-m-d');
      if ($ds < $heute) continue;
      $kk = az_kalk($st, $e, $p, $pax, $ds, $e['busId'], true);
      if (!$kk['ok']) continue;
      $rr = az_ergebnis($kk, $st, $p, $pax, $ent, $rabatt);
      $tage[$ds] = ['total' => $rr['total'], 'perPerson' => $rr['perPerson']];
    }
  }
  $out['tage'] = (object)$tage;
  return $out;
}

/** Ergebnis der Core-Kalkulation + Modul-Teile in die Form für Browser und Anfrage bringen. */
function az_ergebnis(array $k, array $st, array $p, int $pax, array $ent, ?array $rabatt): array {
  $zeilen = ['busfahrt' => 0.0, 'nacht' => 0.0, 'zweiter_fahrer' => 0.0, 'maut' => 0.0]; $sonder = [];
  $rab = 0.0; $brutto = 0.0; $netto = 0.0; $n = 0; $fahrer = 1; $warn = [];
  foreach ($k['busse'] as $kb) {
    $f = 1 + (float)$kb['ust_satz'] / 100; $a = (int)$kb['anzahl']; $n += $a; $fahrer = max($fahrer, (int)$kb['fahrer']);
    $bf = 0.0; $nacht = 0.0;
    foreach ($kb['zeilen'] as $z) {
      $b = (float)$z['betrag'];
      if (in_array($z['art'], BUSFAHRT, true)) { $bf += $b; $zeilen['busfahrt'] += $b * $a * $f; }
      elseif ($z['art'] === 'nacht') { $nacht += $b; $zeilen['nacht'] += $b * $a * $f; }
      elseif ($z['art'] === 'zweiter_fahrer') $zeilen['zweiter_fahrer'] += $b * $a * $f;
      elseif (in_array($z['art'], ['maut', 'maut_a12'], true)) $zeilen['maut'] += $b * $a * $f;
      elseif ($z['art'] === 'sondermaut') { $nm = (string)($z['details']['strecke'] ?? 'Sondermaut'); $sonder[$nm] = ($sonder[$nm] ?? 0) + $b * $a * $f; }
      else $zeilen['busfahrt'] += $b * $a * $f;
    }
    $rab += az_rabatt($rabatt, $kb, $st, $bf + $nacht) * $a * $f;
    $brutto += (float)$kb['brutto']; $netto += (float)$kb['netto'];
    foreach ((array)$kb['warnungen'] as $w) error_log('[ledermair-ausflugsziele] ' . $w);
  }
  if ($fahrer >= 2) $warn[] = 'Für diese Fahrt braucht es eine:n zweite:n Fahrer:in (Lenk- bzw. Einsatzzeit). Die Kosten sind im Richtpreis enthalten.';
  $busGross = round($brutto - $rab, 2);
  $park = !empty($p['busParking']) && is_numeric($p['parkFee'] ?? null) && (float)$p['parkFee'] > 0 ? round((float)$p['parkFee'] * $n, 2) : 0.0;
  $total = round($busGross + $ent['summe'] + $park, 2);
  $tag = $k['variante']['tage'][0] ?? [];
  $kmLand = [];
  foreach (['anfahrt', 'hinfahrt', 'rueckfahrt', 'heimfahrt'] as $x) foreach ((array)($st[$x]['km_je_land'] ?? []) as $l => $km) $kmLand[$l] = ($kmLand[$l] ?? 0) + (float)$km;
  $kmLand = array_map(fn($v) => (int)round($v), $kmLand);
  $fz = []; foreach (az_busse() as $b) $fz[$b['id']] = $b;
  $first = (string)$k['busse'][0]['bustyp'];
  $busText = implode(' + ', array_map(fn($kb) => ((int)$kb['anzahl'] > 1 ? $kb['anzahl'] . ' × ' : '') . $kb['name'], $k['busse']));
  return [
    'pax' => $pax, 'n' => $n, 'bus' => ['id' => $first, 'name' => $fz[$first]['name'] ?? (string)$k['busse'][0]['name'], 'seats' => (int)$k['busse'][0]['sitze'], 'fotoUrl' => $fz[$first]['fotoUrl'] ?? null],
    'busText' => $busText, 'km' => (int)round((float)$k['busse'][0]['km']), 'kmLand' => (object)$kmLand,
    'drive' => round((float)($tag['lenkzeit'] ?? 0) / 60, 1), 'einsatz' => round((float)($tag['einsatz'] ?? 0) / 60, 2), 'pausen' => (int)($tag['pausen'] ?? 0),
    'stay' => (float)$k['stay'], 'fahrer' => $fahrer, 'zuschlagProzent' => (float)($k['busse'][0]['zuschlag']['prozent'] ?? 0), 'nachtminuten' => (int)($k['nachtminuten'] ?? 0),
    'zeilen' => array_map(fn($v) => round($v, 2), $zeilen), 'sondermaut' => array_map(fn($nm, $v) => ['name' => $nm, 'betrag' => round($v, 2)], array_keys($sonder), $sonder),
    'rabatt' => $rabatt && $rab > 0 ? ['code' => (string)$rabatt['code'], 'typ' => (string)$rabatt['typ'], 'wert' => (float)($rabatt['wert'] ?? 0), 'betrag' => round($rab, 2)] : null,
    'busGross' => $busGross, 'ustSatz' => $netto > 0 ? round(($brutto / $netto - 1) * 100, 2) : 0.0,
    'entryLines' => $ent['lines'], 'entry' => $ent['summe'], 'entryOpen' => $ent['offen'], 'tarife' => !empty($ent['tarife']),
    'park' => $park, 'total' => $total, 'perPerson' => round($total / $pax, 2), 'warnungen' => $warn,
  ];
}

/* ---------- Schnittstellen ---------- */
/** POST preis: ein Ausflugsziel mit Routenplaner, Busauswahl und Preisen an anderen Tagen (Detailseite) */
function h_preis(): void {
  $in = input();
  $p = az_partner((int)($in['partnerId'] ?? 0)); if (!$p) json_error('Dieses Angebot ist nicht mehr verfügbar.', 404);
  $e = preis_eingabe($in); if (!$e) json_out(['ok' => true, 'preis' => null]);
  if (rate_limited('preis', 240, 60)) json_error('Zu viele Berechnungen von dieser Adresse. Bitte in einigen Minuten erneut versuchen.', 429);
  note_attempt('preis');
  $rb = null;
  if ($e['code'] !== '') { $res = find_discount($e['code'], $e['date']); if ($res['ok']) $rb = $res['rabatt']; }
  json_out(['ok' => true, 'preis' => az_preis($p, $e, true, $rb, true)]);
}
/** POST preise: alle Angebote einer Art mit Luftlinien-Schätzung (Übersicht) */
function h_preise(): void {
  $in = input(); $e = preis_eingabe($in); $pax = max(0, min(1000, (int)($in['pax'] ?? 0)));
  $kind = ($in['kind'] ?? '') === 'incentive' ? 'incentive' : 'ziel';
  if (!$e || $pax < 1 || !core_ok()) json_out(['ok' => true, 'preise' => (object)[]]);
  $out = [];
  foreach (q('SELECT * FROM partners WHERE status="approved" AND lat IS NOT NULL')->fetchAll() as $row) {
    if (partner_kind($row) !== $kind) continue;
    $p = ['id' => (int)$row['id'], 'name' => $row['name'], 'lat' => (float)$row['lat'], 'lng' => (float)$row['lng']] + (json_decode((string)$row['data'], true) ?: []);
    $e2 = $e; $e2['counts'] = default_counts($p, $pax); $e2['busId'] = ''; $e2['hours'] = null;
    $st = az_strecke($e2, $p, false);
    $r = is_string($st) ? null : az_preis($p, $e2, false, null, false, $st);
    $km = is_string($st) ? null : (int)round((float)$st['hinfahrt']['km']);
    $out[(int)$row['id']] = $r && empty($r['fehler'])
      ? ['total' => $r['total'], 'perPerson' => $r['perPerson'], 'pax' => $r['pax'], 'n' => $r['n'], 'bus' => $r['bus']['name'], 'entryOpen' => $r['entryOpen'], 'km' => $km]
      : ['km' => $km];
  }
  json_out(['ok' => true, 'preise' => (object)$out]);
}
