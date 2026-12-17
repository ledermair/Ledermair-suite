<?php
// NUR TESTUMGEBUNG: ORS und Photon nachbilden (Server sind aus der Testumgebung nicht erreichbar).
add_filter('pre_http_request', function ($pre, $args, $url) {
  if (str_contains($url, 'photon')) {
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $orte = ['schwaz' => [47.3445, 11.7084, 'Schwaz', '6130'], 'innsbruck' => [47.2654, 11.3928, 'Innsbruck', '6020'], 'salzburg' => [47.8095, 13.055, 'Salzburg', '5020'], 'münchen' => [48.137, 11.575, 'München', '80331']];
    $f = [];
    foreach ($orte as $k => $o) if (str_contains(mb_strtolower($q['q'] ?? ''), $k)) $f[] = ['geometry' => ['coordinates' => [$o[1], $o[0]]], 'properties' => ['name' => $o[2], 'osm_key' => 'place', 'postcode' => $o[3], 'countrycode' => $k === 'münchen' ? 'DE' : 'AT', 'country' => $k === 'münchen' ? 'Deutschland' : 'Österreich']];
    return ['response' => ['code' => 200], 'body' => wp_json_encode(['features' => $f])];
  }
  if (str_contains($url, 'heigit') || str_contains($url, 'openrouteservice')) {
    if (($args['headers']['Authorization'] ?? '') !== 'TESTKEY') return ['response' => ['code' => 403], 'body' => '{}'];
    $c = json_decode($args['body'], true)['coordinates'];
    $pts = []; $wp = [0]; $seg = [];
    for ($s = 0; $s < count($c) - 1; $s++) {
      $a = [$c[$s][1], $c[$s][0]]; $b = [$c[$s+1][1], $c[$s+1][0]];
      for ($i = 0; $i < 20; $i++) { $t = $i / 20; $pts[] = [$a[0] + ($b[0]-$a[0])*$t, $a[1] + ($b[1]-$a[1])*$t]; }
      $wp[] = count($pts);
      $m = \Ledermair\Suite\Core\Route\Geo::abstand($a, $b) * 1.25; $seg[] = ['distance' => $m, 'duration' => $m / 1000 / 70 * 3600];
    }
    $pts[] = [end($c)[1], end($c)[0]];
    return ['response' => ['code' => 200], 'body' => wp_json_encode(['routes' => [['summary' => ['distance' => array_sum(array_column($seg, 'distance')), 'duration' => array_sum(array_column($seg, 'duration'))],
      'geometry' => \Ledermair\Quote\Routing\GeoMath::encode_polyline($pts), 'way_points' => $wp, 'segments' => $seg,
      'extras' => ['tollways' => ['values' => [[0, count($pts) - 1, 1]]], 'countryinfo' => ['values' => [[0, count($pts) - 1, 11]]]]]]])];
  }
  return $pre;
}, 10, 3);
