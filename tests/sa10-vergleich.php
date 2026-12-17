<?php
// Sofortangebot 1.0.0 (über Core) gegen Sofortangebot 0.7.0 (eigene Rechnung) – nur Testumgebung.
// Aufruf: MODUS=alt bzw. MODUS=neu
use Ledermair\Quote\Pricing\{TripInput, RoutePlan};
use Ledermair\Quote\Settings\SettingsRepository;
use Ledermair\Suite\Core\{Import, Bustypen};
global $wpdb;
$modus = getenv('MODUS');
$t = $wpdb->prefix . 'ldm_bustypen';
if ($modus === 'alt') {
  $cfg = get_option('lmq_pricing');
  $cfg['fleet'][3]['day_rate'] = 900.0;
  update_option('lmq_pricing', $cfg);
  Import::saetze_uebernehmen(Import::saetze_aus_sofortangebot(), 'Vergleichstest 1.0');
  $sa_keys = array_column($cfg['fleet'], 'id');
  if (!get_option('test_modul_vorher')) update_option('test_modul_vorher', $wpdb->get_results("SELECT schluessel, module FROM $t", ARRAY_A));
  foreach (get_option('test_modul_vorher') as $r) $wpdb->update($t, ['module' => in_array($r['schluessel'], $sa_keys, true) ? '["sa"]' : '["te"]'], ['schluessel' => $r['schluessel']]);
  $bt = Bustypen::hole('reisebus-60'); $bt['tagessatz'] = 900; Bustypen::speichern(array_merge($bt, ['aktiv' => 1, 'schluessel' => 'reisebus-60']), 'reisebus-60');
}
$calc = (new SettingsRepository())->calculator();
$now  = new DateTimeImmutable('2026-12-01 10:00', new DateTimeZone('Europe/Vienna'));
$leg  = fn($km, $min, $toll = []) => ['km' => $km, 'minutes' => $min, 'toll_km' => $toll];
$faelle = [
 ['Tagesfahrt Mo, 40 P.',            ['out_date'=>'2027-03-15','out_time'=>'07:00','back_time'=>'17:00','persons'=>40], [$leg(12,15), $leg(150,120,['AT'=>110]), $leg(150,120,['AT'=>110]), $leg(12,15)]],
 ['Tagesfahrt Sa, 50 P.',            ['out_date'=>'2027-03-20','out_time'=>'06:30','back_time'=>'18:00','persons'=>50], [$leg(20,25), $leg(230,170,['AT'=>200]), $leg(230,170,['AT'=>200]), $leg(20,25)]],
 ['Ostermontag',                      ['out_date'=>'2027-03-29','out_time'=>'08:00','back_time'=>'16:00','persons'=>30], [$leg(5,8), $leg(90,75,['AT'=>60]), $leg(90,75,['AT'=>60]), $leg(5,8)]],
 ['Frühsommer Freitag',               ['out_date'=>'2027-05-14','out_time'=>'07:00','back_time'=>'17:30','persons'=>45], [$leg(15,20), $leg(180,150,['AT'=>150]), $leg(180,150,['AT'=>150]), $leg(15,20)]],
 ['Lange Tagesfahrt (2. Fahrer)',     ['out_date'=>'2027-04-07','out_time'=>'05:00','back_time'=>'15:00','persons'=>48], [$leg(10,12), $leg(420,280,['AT'=>200,'DE'=>180]), $leg(420,280,['AT'=>200,'DE'=>180]), $leg(10,12)]],
 ['Nicht machbar (zu weit)',          ['out_date'=>'2027-04-08','out_time'=>'03:00','back_time'=>'15:30','persons'=>48], [$leg(10,12), $leg(900,620,['AT'=>200]), $leg(900,620,['AT'=>200]), $leg(10,12)]],
 ['Mit Stopps',                       ['out_date'=>'2027-04-14','out_time'=>'07:00','back_time'=>'16:00','persons'=>40,'stops'=>[['type'=>'boarding','direction'=>'out'],['type'=>'break','direction'=>'out'],['type'=>'sight','direction'=>'back','minutes'=>90]]], [$leg(12,15), $leg(260,230,['AT'=>200]), $leg(260,230,['AT'=>200]), $leg(12,15)]],
 ['Kurzer Aufenthalt (<45 min)',      ['out_date'=>'2027-04-15','out_time'=>'07:00','back_time'=>'10:00','persons'=>40], [$leg(12,15), $leg(200,150,['AT'=>150]), $leg(200,150,['AT'=>150]), $leg(12,15)]],
 ['3 Tage, Bus bleibt',               ['out_date'=>'2027-06-09','out_time'=>'07:00','back_date'=>'2027-06-11','back_time'=>'14:00','persons'=>44], [$leg(10,12), $leg(380,300,['AT'=>100,'DE'=>250]), $leg(380,300,['AT'=>100,'DE'=>250]), $leg(10,12)]],
 ['3 Tage, Leerfahrten möglich',      ['out_date'=>'2027-06-16','out_time'=>'07:00','back_date'=>'2027-06-18','back_time'=>'15:00','persons'=>44,'bus_needed_on_site'=>false], [$leg(10,12), $leg(120,100,['AT'=>90]), $leg(120,100,['AT'=>90]), $leg(10,12), $leg(115,95,['AT'=>90])]],
 ['120 Personen',                     ['out_date'=>'2027-03-17','out_time'=>'08:00','back_time'=>'17:00','persons'=>120], [$leg(12,15), $leg(150,120,['AT'=>110]), $leg(150,120,['AT'=>110]), $leg(12,15)]],
 ['8 Personen Kleinbus',              ['out_date'=>'2027-03-18','out_time'=>'09:00','back_time'=>'15:00','persons'=>8], [$leg(5,8), $leg(60,55,['AT'=>40]), $leg(60,55,['AT'=>40]), $leg(5,8)]],
 ['Maut DE + IT',                     ['out_date'=>'2027-04-21','out_time'=>'06:00','back_time'=>'17:00','persons'=>35], [$leg(10,12), $leg(250,200,['AT'=>50,'IT'=>120,'DE'=>20]), $leg(250,200,['AT'=>50,'IT'=>120,'DE'=>20]), $leg(10,12)]],
 ['Advent 4 Tage',                    ['out_date'=>'2027-11-29','out_time'=>'07:00','back_date'=>'2027-12-02','back_time'=>'10:00','persons'=>40], [$leg(10,12), $leg(500,380,['AT'=>200,'DE'=>280]), $leg(500,380,['AT'=>200,'DE'=>280]), $leg(10,12)]],
 ['Tagessatz-Bus 55 P., 2 Tage',      ['out_date'=>'2027-03-23','out_time'=>'07:00','back_date'=>'2027-03-24','back_time'=>'16:00','persons'=>55], [$leg(10,12), $leg(300,240,['AT'=>250]), $leg(300,240,['AT'=>250]), $leg(10,12)]],
 ['Rückfahrt vor Ankunft',            ['out_date'=>'2027-03-25','out_time'=>'09:00','back_time'=>'10:00','persons'=>40], [$leg(10,12), $leg(150,120,['AT'=>110]), $leg(150,120,['AT'=>110]), $leg(10,12)]],
 ['Sonntag',                          ['out_date'=>'2027-03-21','out_time'=>'08:00','back_time'=>'18:00','persons'=>25], [$leg(10,12), $leg(100,80,['AT'=>70]), $leg(100,80,['AT'=>70]), $leg(10,12)]],
 ['Advent Samstag',                   ['out_date'=>'2027-12-04','out_time'=>'09:00','back_time'=>'20:00','persons'=>50], [$leg(10,12), $leg(190,150,['AT'=>170]), $leg(190,150,['AT'=>170]), $leg(10,12)]],
 ['60 P. 3 Achsen (Tagessatz)',       ['out_date'=>'2027-03-16','out_time'=>'07:00','back_time'=>'17:00','persons'=>60], [$leg(10,12), $leg(160,130,['AT'=>140]), $leg(160,130,['AT'=>140]), $leg(10,12)]],
 ['Doppeldecker 5 Tage',              ['out_date'=>'2027-07-05','out_time'=>'06:00','back_date'=>'2027-07-09','back_time'=>'12:00','persons'=>75], [$leg(10,12), $leg(650,480,['AT'=>150,'DE'=>200,'IT'=>200]), $leg(650,480,['AT'=>150,'DE'=>200,'IT'=>200]), $leg(10,12)]],
];

$faelle[] = ['Mit Anhänger (Extra)', ['out_date'=>'2027-03-15','out_time'=>'07:00','back_time'=>'17:00','persons'=>40,'wishes'=>['trailer']], [$leg(12,15), $leg(150,120,['AT'=>110]), $leg(150,120,['AT'=>110]), $leg(12,15)]];
$faelle[] = ['Wunschbus größer', ['out_date'=>'2027-03-15','out_time'=>'07:00','back_time'=>'17:00','persons'=>20,'chosen_class'=>'reisebus-50'], [$leg(12,15), $leg(150,120,['AT'=>110]), $leg(150,120,['AT'=>110]), $leg(12,15)]];
$out = [];
foreach ($faelle as [$name, $trip, $legs]) {
  $ti = TripInput::from_array($trip);
  $rp = RoutePlan::from_array(['approach'=>$legs[0],'outbound'=>$legs[1],'inbound'=>$legs[2],'deadhead'=>$legs[3]] + (isset($legs[4]) ? ['depot_destination'=>$legs[4]] : []));
  $r = $calc->calculate($ti, $rp, $now, true);
  $out[$name] = $r->to_array();
}
if ($modus === 'alt') { file_put_contents('/tmp/sa-alt.json', json_encode($out)); echo count($out), " Fälle gespeichert\n"; return; }
$alt = json_decode(file_get_contents('/tmp/sa-alt.json'), true);
$ok = 0; $n = 0;
$norm = function ($a) { return json_decode(json_encode($a), true); };
foreach ($out as $name => $neu) {
  $n++; $a = $alt[$name]; $neu = $norm($neu);
  $diff = [];
  foreach (['status','reasons','net','vat','gross','low','high','surcharge_percent'] as $k) if (json_encode($a[$k] ?? null) !== json_encode($neu[$k] ?? null)) $diff[] = "$k: ".json_encode($a[$k] ?? null).' → '.json_encode($neu[$k] ?? null);
  if (json_encode(array_column($a['upgrades'] ?? [], 'id')) !== json_encode(array_column($neu['upgrades'] ?? [], 'id'))) $diff[] = 'upgrades';
  else foreach (($a['upgrades'] ?? []) as $i => $u) if ($u['extra'] != $neu['upgrades'][$i]['extra']) $diff[] = "upgrade {$u['id']} {$u['extra']} → {$neu['upgrades'][$i]['extra']}";
  if (($a['scenario']['key'] ?? null) !== ($neu['scenario']['key'] ?? null)) $diff[] = 'scenario';
  foreach (($a['buses'] ?? []) as $i => $b) {
    $la = array_map(fn($l) => $l['key'].'='.$l['amount'], $b['lines']);
    $ln = array_map(fn($l) => $l['key'].'='.$l['amount'], $neu['buses'][$i]['lines'] ?? []);
    if ($la !== $ln) $diff[] = "Bus $i Zeilen:\n        alt ".implode(' | ', $la)."\n        neu ".implode(' | ', $ln);
    foreach ($b['lines'] as $j => $l) { $p1 = $l['params']; $p2 = $neu['buses'][$i]['lines'][$j]['params'] ?? null; if ($l['key'] !== 'toll' && json_encode($p1) !== json_encode($p2)) $diff[] = "Bus $i {$l['key']} params ".json_encode($p1).' → '.json_encode($p2); }
  }
  printf("%-2d %-32s %s\n", $n, $name, $diff ? "<<< ABWEICHUNG\n     ".implode("\n     ", $diff) : sprintf('OK (%s, %s – %s)', $neu['status'], $neu['low'] ?? '', $neu['high'] ?? ''));
  if (!$diff) $ok++;
}
echo "\nErgebnis: $ok von $n Fällen identisch.\n";
foreach (get_option('test_modul_vorher') as $r) $wpdb->update($t, ['module' => $r['module']], ['schluessel' => $r['schluessel']]);
delete_option('test_modul_vorher');
