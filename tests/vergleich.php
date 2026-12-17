<?php
// Vergleichstest Core-Kalkulation (ldm_kalkulation) gegen Sofortangebot 0.7.0 (PriceCalculator) – nur Testumgebung.
use Ledermair\Quote\Pricing\{TripInput, RoutePlan};
use Ledermair\Quote\Settings\SettingsRepository;
use Ledermair\Suite\Core\{Import, Bustypen};
global $wpdb;
// 1) Gleiche Ausgangslage: Sätze aus dem Sofortangebot, Bustypen des Sofortangebots nur für Modul „sa“
$cfg = get_option('lmq_pricing');
$cfg['fleet'][3]['day_rate'] = 900.0; // Großraum-Reisebus mit Tagessatz testen
update_option('lmq_pricing', $cfg);
Import::saetze_uebernehmen(Import::saetze_aus_sofortangebot(), 'Vergleichstest');
$sa_keys = array_column($cfg['fleet'], 'id');
$t = $wpdb->prefix . 'ldm_bustypen';
$modul_vorher = $wpdb->get_results("SELECT schluessel, module FROM $t", ARRAY_A);
foreach ($modul_vorher as $r) $wpdb->update($t, ['module' => in_array($r['schluessel'], $sa_keys, true) ? '["sa"]' : '["te"]'], ['schluessel' => $r['schluessel']]);
$bt = Bustypen::hole('reisebus-60'); $bt['tagessatz'] = 900; $bt['schluessel'] = 'reisebus-60'; Bustypen::speichern(array_merge($bt, ['aktiv' => 1]), 'reisebus-60');
foreach ($cfg['fleet'] as $f) { $b = Bustypen::hole($f['id']); if (!$b) { echo "FEHLT Bustyp {$f['id']}\n"; } elseif (abs($b['preis_km'] - $f['price_km']) > 1e-6) echo "Preis abweichend {$f['id']}\n"; }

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
$ok = 0; $n = 0;
foreach ($faelle as [$name, $trip, $legs]) {
  $n++;
  $ti = TripInput::from_array($trip);
  $rp = RoutePlan::from_array(['approach'=>$legs[0],'outbound'=>$legs[1],'inbound'=>$legs[2],'deadhead'=>$legs[3]] + (isset($legs[4]) ? ['depot_destination'=>$legs[4]] : []));
  $sa = $calc->calculate($ti, $rp, $now, false);
  $st = fn($l) => ['km'=>$l['km'],'minuten'=>$l['minutes'],'maut_km'=>$l['toll_km'],'km_je_land'=>['AT'=>$l['km']]];
  $stop = fn($dir) => array_values(array_map(fn($s) => ['minuten' => $s['type']==='sight' && isset($s['minutes']) ? $s['minutes'] : ['boarding'=>5,'break'=>45,'sight'=>60][$s['type']], 'pause' => $s['type'] !== 'boarding'], array_filter($trip['stops'] ?? [], fn($s) => ($s['direction'] ?? 'out') === $dir)));
  $core = ldm_kalkulation([
    'abfahrt' => $trip['out_date'].' '.$trip['out_time'], 'rueckfahrt' => ($trip['back_date'] ?? $trip['out_date']).' '.$trip['back_time'],
    'strecken' => ['anfahrt'=>$st($legs[0]),'hinfahrt'=>$st($legs[1]),'rueckfahrt'=>$st($legs[2]),'heimfahrt'=>$st($legs[3])] + (isset($legs[4]) ? ['hof_ziel'=>$st($legs[4])] : []),
    'stopps_hin' => $stop('out'), 'stopps_rueck' => $stop('back'),
    'bus_bleibt_vor_ort' => $trip['bus_needed_on_site'] ?? true, 'personen' => $trip['persons'],
  ], ['modul' => 'sa', 'max_busse' => 4]);
  $sa_ok = $sa->is_ok();
  if ($sa_ok) {
    $sa_net = $sa->net; $sa_bus = implode('+', array_map(fn($q) => $q->bus->id, $sa->buses)); $sa_var = $sa->scenario->key;
    $c_bus = $core['ok'] ? implode('+', array_merge(...array_map(fn($b) => array_fill(0, $b['anzahl'], $b['bustyp']), $core['busse']))) : '-';
    $gleich = $core['ok'] && abs($core['netto'] - $sa_net) < 0.011 && $c_bus === $sa_bus;
    printf("%-2d %-32s SA %9.2f %-30s | Core %9.2f %-30s %s\n", $n, $name, $sa_net, $sa_bus.' '.$sa_var, $core['ok'] ? $core['netto'] : 0, $c_bus.' '.($core['variante']['schluessel'] ?? $core['grund']), $gleich ? 'OK' : '<<< ABWEICHUNG');
  } else {
    $gleich = !$core['ok'];
    printf("%-2d %-32s SA nicht rechenbar (%s) | Core: %s %s\n", $n, $name, implode(',', $sa->reasons ?? []) ?: $sa->status->value, $core['ok'] ? $core['netto'] : 'nicht rechenbar ('.$core['grund'].')', $gleich ? 'OK' : '<<< ABWEICHUNG');
  }
  if ($gleich) $ok++;
  elseif ($sa_ok && $core['ok']) { foreach ($sa->buses as $q) foreach ($q->lines as $l) echo "     SA ", $l->type ?? '', ' ', json_encode($l), "\n"; foreach ($core['busse'] as $b) foreach ($b['zeilen'] as $z) echo "     Core ", $z['text'], ' ', $z['betrag'], "\n"; }
}
echo "\nErgebnis: $ok von $n Fällen identisch.\n";
foreach ($modul_vorher as $r) $wpdb->update($t, ['module' => $r['module']], ['schluessel' => $r['schluessel']]);
