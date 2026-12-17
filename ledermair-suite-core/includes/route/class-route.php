<?php
/**
 * Routenberechnung (OpenRouteService, Busprofil) und Adresssuche (Photon/OpenStreetMap).
 *
 * Logik aus dem Sofortangebot 0.7.0 übernommen und um km je Land, A12-km und Ersatz-Schätzung ergänzt.
 * Ein Abschnitt („Strecke“) hat immer diese Form:
 *   km, minuten, km_je_land [Land => km], maut_km [Land => km], km_a12, sonderstrecken [Namen], quelle
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Route;

use Ledermair\Suite\Core\Einstellungen;
use Ledermair\Suite\Core\Saetze;

defined( 'ABSPATH' ) || exit;

/**
 * Routen und Adressen.
 */
final class Route {

	public const ORS_URL    = 'https://api.heigit.org/openrouteservice';
	public const PHOTON_URL = 'https://photon.komoot.io';
	private const CACHE     = 30 * DAY_IN_SECONDS;

	/** ORS-Länderkennzahlen → ISO (Quelle: openrouteservice country list). */
	private const LAENDER = array(
		11  => 'AT',
		74  => 'DE',
		97  => 'IT',
		193 => 'CH',
		115 => 'LI',
		180 => 'SI',
		52  => 'CZ',
		179 => 'SK',
		88  => 'HU',
		49  => 'HR',
		70  => 'FR',
		200 => 'NL',
		17  => 'BE',
		117 => 'LU',
		159 => 'PL',
		53  => 'DK',
	);

	/**
	 * OpenRouteService-Schlüssel (Konstante LDM_ORS_KEY hat Vorrang).
	 */
	public static function schluessel(): string {
		if ( defined( 'LDM_ORS_KEY' ) && '' !== (string) constant( 'LDM_ORS_KEY' ) ) {
			return (string) constant( 'LDM_ORS_KEY' );
		}
		return (string) Einstellungen::wert( 'ors_key', '' );
	}

	/**
	 * Leerer Abschnitt.
	 *
	 * @param string $quelle Quelle.
	 * @return array<string, mixed>
	 */
	public static function leer( string $quelle = 'route' ): array {
		return array(
			'km'             => 0.0,
			'minuten'        => 0,
			'km_je_land'     => array(),
			'maut_km'        => array(),
			'km_a12'         => 0.0,
			'sonderstrecken' => array(),
			'quelle'         => $quelle,
		);
	}

	/**
	 * Abschnitte zusammenzählen.
	 *
	 * @param array<int, array<string, mixed>> $abschnitte Abschnitte.
	 * @return array<string, mixed>
	 */
	public static function summe( array $abschnitte ): array {
		$s       = self::leer();
		$quellen = array();
		foreach ( $abschnitte as $a ) {
			$s['km']      += (float) ( $a['km'] ?? 0 );
			$s['minuten'] += (int) ( $a['minuten'] ?? 0 );
			$s['km_a12']  += (float) ( $a['km_a12'] ?? 0 );
			foreach ( array( 'km_je_land', 'maut_km' ) as $f ) {
				foreach ( (array) ( $a[ $f ] ?? array() ) as $land => $km ) {
					$s[ $f ][ $land ] = round( ( $s[ $f ][ $land ] ?? 0.0 ) + (float) $km, 2 );
				}
			}
			array_push( $s['sonderstrecken'], ...array_values( (array) ( $a['sonderstrecken'] ?? array() ) ) );
			$quellen[] = (string) ( $a['quelle'] ?? 'route' );
		}
		$s['km']     = round( $s['km'], 2 );
		$s['km_a12'] = round( $s['km_a12'], 2 );
		$s['quelle'] = in_array( 'schaetzung', $quellen, true ) ? 'schaetzung' : 'route';
		return $s;
	}

	/**
	 * Route über mehrere Punkte.
	 *
	 * @param array<int, mixed>    $punkte   Punkte (['lat'=>…,'lng'=>…] oder [lat, lng]).
	 * @param array<string, mixed> $optionen betriebshof_start, betriebshof_ende (bool), schaetzung_erlaubt (Standard true), mit_geometrie (bool), nur_schaetzung (bool, ab 0.3.0: ohne Routenplaner).
	 * @return array<string, mixed>|\WP_Error abschnitte, gesamt, quelle, hinweis, geometrie
	 */
	public static function berechnen( array $punkte, array $optionen = array() ) {
		$kette = array();
		$hof   = Saetze::lesen()['betriebshof'];
		$hofp  = Geo::punkt( array( $hof['lat'], $hof['lng'] ) );
		if ( ! empty( $optionen['betriebshof_start'] ) ) {
			if ( ! $hofp ) {
				return new \WP_Error( 'ldm_betriebshof', 'Für den Betriebshof sind keine Koordinaten hinterlegt (Ledermair › Kalkulation).' );
			}
			$kette[] = $hofp;
		}
		foreach ( $punkte as $p ) {
			$pp = Geo::punkt( $p );
			if ( ! $pp ) {
				return new \WP_Error( 'ldm_punkt', 'Ungültige Koordinaten in der Route.' );
			}
			$kette[] = $pp;
		}
		if ( ! empty( $optionen['betriebshof_ende'] ) ) {
			if ( ! $hofp ) {
				return new \WP_Error( 'ldm_betriebshof', 'Für den Betriebshof sind keine Koordinaten hinterlegt (Ledermair › Kalkulation).' );
			}
			$kette[] = $hofp;
		}
		if ( count( $kette ) < 2 ) {
			return new \WP_Error( 'ldm_punkte', 'Für eine Route braucht es mindestens zwei Punkte.' );
		}
		if ( count( $kette ) > 50 ) {
			return new \WP_Error( 'ldm_punkte', 'Zu viele Punkte (höchstens 50).' );
		}

		$hinweis   = '';
		$geometrie = array();
		try {
			if ( ! empty( $optionen['nur_schaetzung'] ) ) {
				// Ab 0.3.0: bewusst ohne Routenplaner (z. B. Preis-Übersichten mit vielen Zielen, spart Abfragen).
				throw new \RuntimeException( 'nur_schaetzung' );
			}
			$abschnitte = self::per_ors( $kette, $geometrie );
		} catch ( \RuntimeException $e ) {
			if ( isset( $optionen['schaetzung_erlaubt'] ) && ! $optionen['schaetzung_erlaubt'] ) {
				return new \WP_Error( 'ldm_route', self::fehlertext( $e->getMessage() ) );
			}
			$hinweis    = 'nur_schaetzung' === $e->getMessage() ? 'Mit der Luftlinie geschätzt.' : self::fehlertext( $e->getMessage() ) . ' Es wurde mit der Luftlinie geschätzt.';
			$abschnitte = array();
			$n          = count( $kette ) - 1;
			for ( $i = 0; $i < $n; $i++ ) {
				$abschnitte[] = self::schaetzen( $kette[ $i ], $kette[ $i + 1 ] );
			}
		}
		$out = array(
			'abschnitte' => $abschnitte,
			'gesamt'     => self::summe( $abschnitte ),
			'quelle'     => $hinweis ? 'schaetzung' : 'route',
			'hinweis'    => $hinweis,
		);
		if ( ! empty( $optionen['mit_geometrie'] ) ) {
			$g                = Geo::vereinfachen( $geometrie, 25 );
			$out['geometrie'] = count( $g ) > 600 ? Geo::vereinfachen( $geometrie, 150 ) : $g;
		}
		return $out;
	}

	/**
	 * Schätzung ohne Routenplaner: Luftlinie × Umwegfaktor, Durchschnittsgeschwindigkeit, Autobahnanteil (als Maut-km AT).
	 *
	 * @param array $a Von.
	 * @param array $b Nach.
	 * @return array<string, mixed>
	 */
	public static function schaetzen( array $a, array $b ): array {
		$s  = Saetze::lesen()['schaetzung'];
		$km = round( Geo::abstand( $a, $b ) / 1000 * (float) $s['umwegfaktor'], 2 );
		$l  = self::leer( 'schaetzung' );
		if ( $km <= 0 ) {
			return $l;
		}
		$l['km']         = $km;
		$l['minuten']    = (int) round( $km / max( 1, (int) $s['geschwindigkeit'] ) * 60 * self::fahrzeitfaktor() );
		$l['km_je_land'] = array( 'AT' => $km );
		$l['maut_km']    = array( 'AT' => round( $km * (float) $s['autobahnanteil'] / 100, 2 ) );
		return $l;
	}

	/**
	 * Faktor auf die Fahrzeit (Bus langsamer als ORS rechnet).
	 */
	private static function fahrzeitfaktor(): float {
		return max( 0.5, min( 2.0, (float) Einstellungen::wert( 'fahrzeitfaktor', 1.0 ) ) );
	}

	/**
	 * Abschnitte über OpenRouteService.
	 *
	 * @param array<int, array> $kette     Punkte.
	 * @param array             $geometrie Linie (wird gefüllt).
	 * @return array<int, array<string, mixed>>
	 * @throws \RuntimeException Fehlercode.
	 */
	private static function per_ors( array $kette, array &$geometrie ): array {
		$gleich  = static fn( array $a, array $b ) => abs( $a[0] - $b[0] ) < 0.00002 && abs( $a[1] - $b[1] ) < 0.00002;
		$einzeln = array( $kette[0] );
		$null    = array();
		$paare   = count( $kette ) - 1;
		for ( $i = 0; $i < $paare; $i++ ) {
			if ( $gleich( $kette[ $i ], $kette[ $i + 1 ] ) ) {
				$null[ $i ] = true;
				continue;
			}
			$einzeln[] = $kette[ $i + 1 ];
		}
		$geparst = array();
		if ( count( $einzeln ) > 1 ) {
			$route     = self::ors_route( $einzeln );
			$geparst   = self::parsen( $route );
			$geometrie = is_string( $route['geometry'] ?? null ) ? Geo::polyline( $route['geometry'] ) : array();
		}
		$out   = array();
		$naechst = 0;
		for ( $i = 0; $i < $paare; $i++ ) {
			$out[] = isset( $null[ $i ] ) ? self::leer() : ( $geparst[ $naechst++ ] ?? self::leer() );
		}
		return $out;
	}

	/**
	 * Anfrage an ORS (30 Tage zwischengespeichert).
	 *
	 * @param array<int, array> $punkte Punkte.
	 * @return array<string, mixed>
	 * @throws \RuntimeException Fehlercode.
	 */
	private static function ors_route( array $punkte ): array {
		$key = 'ldm_rt1_' . md5( (string) wp_json_encode( array_map( static fn( $p ) => array( round( $p[0], 5 ), round( $p[1], 5 ) ), $punkte ) ) );
		$c   = get_transient( $key );
		if ( is_array( $c ) ) {
			return $c;
		}
		$body = array(
			'coordinates'  => array_map( static fn( $p ) => array( round( $p[1], 6 ), round( $p[0], 6 ) ), $punkte ),
			'radiuses'     => array_fill( 0, count( $punkte ), -1 ),
			'extra_info'   => array( 'tollways', 'countryinfo' ),
			'instructions' => true,
			'units'        => 'm',
			'options'      => array( 'vehicle_type' => 'bus' ),
		);
		$url  = rtrim( (string) ( Einstellungen::wert( 'ors_url', '' ) ?: self::ORS_URL ), '/' ) . '/v2/directions/driving-hgv/json';
		$data = self::anfrage( 'POST', $url, (string) wp_json_encode( $body ) );
		$r    = $data['routes'][0] ?? null;
		if ( ! is_array( $r ) ) {
			throw new \RuntimeException( 'ungueltig' );
		}
		$schlank = array(
			'summary'    => array(
				'distance' => $r['summary']['distance'] ?? 0,
				'duration' => $r['summary']['duration'] ?? 0,
			),
			'geometry'   => $r['geometry'] ?? '',
			'way_points' => $r['way_points'] ?? array(),
			'segments'   => array_map(
				static fn( $s ) => array(
					'distance' => $s['distance'] ?? 0,
					'duration' => $s['duration'] ?? 0,
				),
				(array) ( $r['segments'] ?? array() )
			),
			'extras'     => array(
				'tollways'    => array( 'values' => $r['extras']['tollways']['values'] ?? array() ),
				'countryinfo' => array( 'values' => $r['extras']['countryinfo']['values'] ?? array() ),
			),
		);
		if ( $schlank['segments'] || (float) $schlank['summary']['distance'] > 0 ) {
			set_transient( $key, $schlank, self::CACHE );
		}
		return $schlank;
	}

	/**
	 * HTTP-Anfrage an ORS.
	 *
	 * @param string $methode GET/POST.
	 * @param string $url     Adresse.
	 * @param string $body    Inhalt.
	 * @return array<string, mixed>
	 * @throws \RuntimeException Fehlercode.
	 */
	private static function anfrage( string $methode, string $url, string $body = '' ): array {
		$key = self::schluessel();
		if ( '' === $key ) {
			throw new \RuntimeException( 'kein_schluessel' );
		}
		$args = array(
			'method'  => $methode,
			'timeout' => 15,
			'headers' => array(
				'Authorization' => $key,
				'Accept'        => 'application/json, application/geo+json',
				'Content-Type'  => 'application/json; charset=utf-8',
			),
		);
		if ( '' !== $body ) {
			$args['body'] = $body;
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			throw new \RuntimeException( 'nicht_erreichbar' );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 401 === $code || 403 === $code ) {
			throw new \RuntimeException( 'schluessel_falsch' );
		}
		if ( 429 === $code ) {
			throw new \RuntimeException( 'zu_viele' );
		}
		if ( in_array( $code, array( 301, 308, 410 ), true ) ) {
			throw new \RuntimeException( 'adresse_veraltet' );
		}
		if ( $code >= 400 && $code < 500 ) {
			throw new \RuntimeException( 'keine_route' );
		}
		if ( 200 !== $code || ! is_array( $data ) ) {
			throw new \RuntimeException( 'nicht_erreichbar' );
		}
		return $data;
	}

	/**
	 * ORS-Antwort in Abschnitte zerlegen (km, Minuten, km je Land, Maut-km je Land, A12, Sondermaut).
	 *
	 * @param array<string, mixed> $route Route.
	 * @return array<int, array<string, mixed>>
	 * @throws \RuntimeException Bei unbrauchbarer Antwort.
	 */
	public static function parsen( array $route ): array {
		$segmente = array_values( (array) ( $route['segments'] ?? array() ) );
		$wp       = array_map( 'intval', (array) ( $route['way_points'] ?? array() ) );
		$punkte   = is_string( $route['geometry'] ?? null ) ? Geo::polyline( $route['geometry'] ) : array();
		if ( ! $segmente && (float) ( $route['summary']['distance'] ?? 0 ) > 0 && count( $wp ) >= 2 && $punkte ) {
			$segmente = self::segmente_aus_summe( (array) $route['summary'], $wp, $punkte );
		}
		if ( ! $segmente || count( $wp ) !== count( $segmente ) + 1 ) {
			throw new \RuntimeException( 'ungueltig' );
		}
		$maut   = self::bereiche( (array) ( $route['extras']['tollways']['values'] ?? array() ) );
		$land   = self::bereiche( (array) ( $route['extras']['countryinfo']['values'] ?? array() ) );
		$faktor = self::fahrzeitfaktor();
		$punkte_sm = array();
		foreach ( Saetze::lesen()['maut']['sonderstrecken'] as $st ) {
			if ( null !== $st['lat'] && null !== $st['lng'] ) {
				$punkte_sm[] = $st;
			}
		}
		$out = array();
		foreach ( $segmente as $k => $seg ) {
			$von    = $wp[ $k ];
			$bis    = $wp[ $k + 1 ];
			$meter  = (float) ( $seg['distance'] ?? 0 );
			$stuecke = array();
			$roh     = 0.0;
			for ( $i = $von; $i < $bis && isset( $punkte[ $i + 1 ] ); $i++ ) {
				$l             = Geo::abstand( $punkte[ $i ], $punkte[ $i + 1 ] );
				$stuecke[ $i ] = $l;
				$roh          += $l;
			}
			$skala = $roh > 0 ? $meter / $roh : 0.0;
			$a     = self::leer();
			foreach ( $stuecke as $i => $l ) {
				$id   = self::wert_bei( $land, $i );
				$iso  = null === $id ? 'XX' : ( self::LAENDER[ $id ] ?? 'ORS-' . $id );
				$km   = $l * $skala / 1000;
				$a['km_je_land'][ $iso ] = ( $a['km_je_land'][ $iso ] ?? 0.0 ) + $km;
				if ( 1 === self::wert_bei( $maut, $i ) ) {
					$a['maut_km'][ $iso ] = ( $a['maut_km'][ $iso ] ?? 0.0 ) + $km;
					if ( 'AT' === $iso && Geo::in_a12( $punkte[ $i ] ) ) {
						$a['km_a12'] += $km;
					}
				}
			}
			$a['km_je_land'] = array_map( static fn( $v ) => round( $v, 2 ), $a['km_je_land'] );
			$a['maut_km']    = array_map( static fn( $v ) => round( $v, 2 ), $a['maut_km'] );
			$a['km_a12']     = round( $a['km_a12'], 2 );
			$a['km']         = round( $meter / 1000, 2 );
			$a['minuten']    = (int) round( (float) ( $seg['duration'] ?? 0 ) / 60 * $faktor );
			foreach ( $punkte_sm as $st ) {
				$p = array( (float) $st['lat'], (float) $st['lng'] );
				for ( $i = $von; $i < $bis && isset( $punkte[ $i + 1 ] ); $i++ ) {
					if ( abs( $punkte[ $i ][0] - $p[0] ) > 0.2 && abs( $punkte[ $i + 1 ][0] - $p[0] ) > 0.2 ) {
						continue;
					}
					if ( Geo::abstand_zur_strecke( $p, $punkte[ $i ], $punkte[ $i + 1 ] ) <= (float) $st['radius'] ) {
						$a['sonderstrecken'][] = $st['name'];
						break;
					}
				}
			}
			$out[] = $a;
		}
		return $out;
	}

	/**
	 * Ohne Teilstrecken: Gesamtwerte nach Geometrie-Länge verteilen.
	 *
	 * @param array $summe  Summary.
	 * @param array $wp     Wegpunkte.
	 * @param array $punkte Punkte.
	 * @return array<int, array{distance: float, duration: float}>
	 */
	private static function segmente_aus_summe( array $summe, array $wp, array $punkte ): array {
		$laengen = array();
		$n       = count( $wp ) - 1;
		for ( $k = 0; $k < $n; $k++ ) {
			$l = 0.0;
			for ( $i = $wp[ $k ]; $i < $wp[ $k + 1 ] && isset( $punkte[ $i + 1 ] ); $i++ ) {
				$l += Geo::abstand( $punkte[ $i ], $punkte[ $i + 1 ] );
			}
			$laengen[] = $l;
		}
		$gesamt = array_sum( $laengen );
		return array_map(
			static fn( float $l ) => array(
				'distance' => $gesamt > 0 ? (float) $summe['distance'] * $l / $gesamt : 0.0,
				'duration' => $gesamt > 0 ? (float) $summe['duration'] * $l / $gesamt : 0.0,
			),
			$laengen
		);
	}

	/**
	 * Bereiche [von, bis, wert] sortieren.
	 *
	 * @param array $werte Werte.
	 * @return array<int, array{0: int, 1: int, 2: int}>
	 */
	private static function bereiche( array $werte ): array {
		$out = array();
		foreach ( $werte as $v ) {
			if ( is_array( $v ) && count( $v ) >= 3 ) {
				$out[] = array( (int) $v[0], (int) $v[1], (int) $v[2] );
			}
		}
		usort( $out, static fn( $a, $b ) => $a[0] <=> $b[0] );
		return $out;
	}

	/**
	 * Wert an Punkt i.
	 *
	 * @param array $bereiche Bereiche.
	 * @param int   $i        Index.
	 */
	private static function wert_bei( array $bereiche, int $i ): ?int {
		foreach ( $bereiche as $r ) {
			if ( $i >= $r[0] && $i < $r[1] ) {
				return $r[2];
			}
		}
		return null;
	}

	/**
	 * Verständlicher Fehlertext.
	 *
	 * @param string $code Code.
	 */
	public static function fehlertext( string $code ): string {
		return array(
			'kein_schluessel'   => 'Für die Routenberechnung ist kein OpenRouteService-Schlüssel hinterlegt (Ledermair › Einstellungen).',
			'schluessel_falsch' => 'OpenRouteService lehnt den Schlüssel ab.',
			'zu_viele'          => 'OpenRouteService: zu viele Anfragen – bitte kurz warten.',
			'adresse_veraltet'  => 'Die Adresse von OpenRouteService hat sich geändert (Ledermair › Einstellungen › Erweitert).',
			'keine_route'       => 'OpenRouteService hat keine Busroute gefunden.',
			'ungueltig'         => 'OpenRouteService hat eine unerwartete Antwort geliefert.',
			'nicht_erreichbar'  => 'OpenRouteService ist nicht erreichbar.',
		)[ $code ] ?? 'Routenberechnung fehlgeschlagen.';
	}

	/**
	 * Verbindung zu ORS testen (kurze Strecke Schwaz–Innsbruck, ohne Zwischenspeicher).
	 *
	 * @return true|\WP_Error
	 */
	public static function testen() {
		try {
			$url  = rtrim( (string) ( Einstellungen::wert( 'ors_url', '' ) ?: self::ORS_URL ), '/' ) . '/v2/directions/driving-hgv/json';
			$data = self::anfrage(
				'POST',
				$url,
				(string) wp_json_encode(
					array(
						'coordinates' => array( array( 11.7084, 47.3445 ), array( 11.3928, 47.2654 ) ),
						'options'     => array( 'vehicle_type' => 'bus' ),
					)
				)
			);
			return isset( $data['routes'][0] ) ? true : new \WP_Error( 'ldm_route', self::fehlertext( 'ungueltig' ) );
		} catch ( \RuntimeException $e ) {
			return new \WP_Error( 'ldm_route', self::fehlertext( $e->getMessage() ) );
		}
	}

	/* ------------------------------------------------------------ Adresssuche */

	/**
	 * Adressen suchen (Photon/OpenStreetMap, Treffer in der Nähe des Betriebshofs bevorzugt).
	 *
	 * @param string $text   Suchtext.
	 * @param int    $anzahl Höchstens so viele Treffer.
	 * @return array<int, array{lat: float, lng: float, label: string}>|\WP_Error
	 */
	public static function adresse_suchen( string $text, int $anzahl = 6 ) {
		$text = trim( $text );
		if ( mb_strlen( $text ) < 3 ) {
			return array();
		}
		$anzahl  = max( 1, min( 10, $anzahl ) );
		$laender = array_filter( array_map( 'trim', explode( ',', strtoupper( (string) Einstellungen::wert( 'laender', 'AT,DE,IT,CH,LI' ) ) ) ) );
		$hof     = Saetze::lesen()['betriebshof'];
		$key     = 'ldm_geo1_' . md5( mb_strtolower( $text ) . '|' . implode( ',', $laender ) . '|' . $anzahl . '|' . $hof['lat'] . ',' . $hof['lng'] );
		$c       = get_transient( $key );
		if ( is_array( $c ) && $c ) {
			return $c;
		}
		$q = array(
			'q'     => $text,
			'lang'  => 'de',
			'limit' => min( 20, $anzahl + 6 ),
		);
		if ( null !== $hof['lat'] && null !== $hof['lng'] ) {
			$q['lat'] = round( (float) $hof['lat'], 4 );
			$q['lon'] = round( (float) $hof['lng'], 4 );
		}
		$url  = rtrim( (string) ( Einstellungen::wert( 'photon_url', '' ) ?: self::PHOTON_URL ), '/' ) . '/api/?' . http_build_query( $q, '', '&', PHP_QUERY_RFC3986 );
		$code = 0;
		$res  = null;
		for ( $versuch = 1; $versuch <= 2; $versuch++ ) {
			$res = wp_remote_get(
				$url,
				array(
					'timeout' => 10,
					'headers' => array( 'Accept' => 'application/json' ),
				)
			);
			if ( is_wp_error( $res ) ) {
				return new \WP_Error( 'ldm_adresse', 'Die Adresssuche ist gerade nicht erreichbar.' );
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( ( 503 !== $code && 429 !== $code ) || 2 === $versuch ) {
				break;
			}
			sleep( 1 );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			return new \WP_Error( 'ldm_adresse', 'Die Adresssuche ist gerade nicht erreichbar.' );
		}
		$out   = array();
		$schon = array();
		foreach ( (array) ( $data['features'] ?? array() ) as $f ) {
			$k = $f['geometry']['coordinates'] ?? null;
			$p = (array) ( $f['properties'] ?? array() );
			if ( ! is_array( $k ) || count( $k ) < 2 ) {
				continue;
			}
			$land = strtoupper( (string) ( $p['countrycode'] ?? '' ) );
			if ( $laender && '' !== $land && ! in_array( $land, $laender, true ) ) {
				continue;
			}
			$label = self::label( $p );
			if ( '' === $label || isset( $schon[ $label ] ) ) {
				continue;
			}
			$schon[ $label ] = true;
			$out[]           = array(
				'lat'   => round( (float) $k[1], 6 ),
				'lng'   => round( (float) $k[0], 6 ),
				'label' => $label,
			);
			if ( count( $out ) >= $anzahl ) {
				break;
			}
		}
		if ( $out ) {
			set_transient( $key, $out, self::CACHE );
		}
		return $out;
	}

	/**
	 * Lesbare Bezeichnung eines Treffers, z. B. „Bahnhofstraße 1, 6130 Schwaz“.
	 *
	 * @param array $p Eigenschaften.
	 */
	private static function label( array $p ): string {
		$name   = trim( (string) ( $p['name'] ?? '' ) );
		$strasse = trim( (string) ( $p['street'] ?? '' ) . ' ' . (string) ( $p['housenumber'] ?? '' ) );
		$ort    = trim( (string) ( $p['city'] ?? $p['town'] ?? $p['village'] ?? '' ) );
		if ( '' === $ort && 'place' === ( $p['osm_key'] ?? '' ) ) {
			$ort = $name;
		}
		$platz = trim( (string) ( $p['postcode'] ?? '' ) . ' ' . $ort );
		$teile = array();
		if ( '' !== $name && $name !== $ort ) {
			$teile[] = $name;
		}
		if ( '' !== $strasse && $strasse !== $name ) {
			$teile[] = $strasse;
		}
		if ( '' !== $platz ) {
			$teile[] = $platz;
		}
		$land = strtoupper( (string) ( $p['countrycode'] ?? '' ) );
		if ( '' !== $land && 'AT' !== $land ) {
			$teile[] = (string) ( $p['country'] ?? $land );
		}
		return implode( ', ', $teile );
	}
}
