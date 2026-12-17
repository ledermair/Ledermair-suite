<?php
use Ledermair\Quote\Routing\{GeoMath, RouteParser, Checkpoint};
use Ledermair\Suite\Core\Route\Route;
// Linie Schwaz → Kufstein → München, je 40 Zwischenpunkte
$wp = [[47.3445,11.7084],[47.583,12.17],[48.137,11.575]];
$pts = []; $wayp = [0];
for ($s = 0; $s < 2; $s++) { for ($i = 0; $i < 40; $i++) { $t = $i/40; $pts[] = [$wp[$s][0] + ($wp[$s+1][0]-$wp[$s][0])*$t, $wp[$s][1] + ($wp[$s+1][1]-$wp[$s][1])*$t]; } $wayp[] = count($pts); }
$pts[] = $wp[2];
$route = ['summary'=>['distance'=>150000,'duration'=>6600], 'geometry'=>GeoMath::encode_polyline($pts), 'way_points'=>$wayp,
  'segments'=>[['distance'=>72000,'duration'=>3000],['distance'=>78000,'duration'=>3600]],
  'extras'=>['tollways'=>['values'=>[[0,10,0],[10,75,1],[75,80,0]]], 'countryinfo'=>['values'=>[[0,40,11],[40,80,74]]]]];
// Sondermaut-Prüfpunkt auf der Strecke (bei Punkt 60) in Core und SA gleich
$cp = $pts[60];
$s = ldm_saetze(); $s['maut']['sonderstrecken'][] = ['name'=>'Test-Maut','betrag_2'=>50,'betrag_3'=>70,'orte'=>[],'lat'=>$cp[0],'lng'=>$cp[1],'radius'=>300];
\Ledermair\Suite\Core\Saetze::speichern($s);
$sa = (new RouteParser([new Checkpoint('test', $cp[0], $cp[1], 300)]))->legs($route);
$core = Route::parsen($route);
foreach ($sa as $i => $l) {
  printf("Abschnitt %d: SA km %.2f min %d maut %s strecken %s | Core km %.2f min %d maut %s land %s A12 %.2f strecken %s\n", $i+1, $l->km, $l->drive_minutes, json_encode($l->toll_km), json_encode($l->special_sections),
    $core[$i]['km'], $core[$i]['minuten'], json_encode($core[$i]['maut_km']), json_encode($core[$i]['km_je_land']), $core[$i]['km_a12'], json_encode($core[$i]['sonderstrecken']));
}
// Maut für reisebus-50 inkl. A12 und Sondermaut
$sum = Route::summe($core);
echo json_encode(ldm_maut($sum['maut_km'], 'reisebus-50', ['sonderstrecken'=>$sum['sonderstrecken'], 'km_a12'=>$sum['km_a12']]), JSON_UNESCAPED_UNICODE), "\n";
echo "USt gewichtet: ", \Ledermair\Suite\Core\Kalkulation\Kosten::ust_satz($sum['km_je_land']), " %\n";
$s['maut']['sonderstrecken'] = array_values(array_filter($s['maut']['sonderstrecken'], fn($x) => $x['name'] !== 'Test-Maut'));
\Ledermair\Suite\Core\Saetze::speichern($s);
