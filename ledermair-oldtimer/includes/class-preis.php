<?php
/**
 * Richtpreis und Zeitfenster einer Oldtimer-Fahrt.
 *
 * Pauschale (Modul) + Mehrkilometer × €/km + angefangene Mehrstunden × €/h (beide Sätze aus dem Core-Bustyp),
 * USt. Österreich aus dem Core. Route über ldm_route() mit Betriebshof am Anfang und Ende.
 * Gerechnet wird nur auf dem Server; der Browser bekommt nur Beträge, keine Sätze.
 */

namespace Ledermair\Oldtimer;

defined( 'ABSPATH' ) || exit;

final class Preis {

	/** Uhrzeit HH:MM prüfen. */
	private static function zeit( string $z ): ?int {
		if ( ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', trim( $z ), $m ) ) {
			return null;
		}
		return (int) $m[1] * 60 + (int) $m[2];
	}

	/** Datum + Minuten seit Mitternacht → 'Y-m-d H:i:s'. */
	private static function dt( string $datum, int $min ): string {
		return gmdate( 'Y-m-d H:i:s', strtotime( $datum . ' 00:00:00 UTC' ) + $min * 60 );
	}

	/** Ort bereinigen; ohne Koordinaten über die Adresssuche des Core. */
	private static function ort( $o ): ?array {
		if ( is_string( $o ) ) {
			$o = array( 'label' => $o );
		}
		if ( ! is_array( $o ) ) {
			return null;
		}
		$label = sanitize_text_field( (string) ( $o['label'] ?? '' ) );
		if ( '' === $label ) {
			return null;
		}
		$lat = isset( $o['lat'] ) && is_numeric( $o['lat'] ) ? (float) $o['lat'] : null;
		$lng = isset( $o['lng'] ) && is_numeric( $o['lng'] ) ? (float) $o['lng'] : null;
		if ( null === $lat || null === $lng || abs( $lat ) > 90 || abs( $lng ) > 180 ) {
			$treffer = ldm_adresse_suchen( $label, array( 'anzahl' => 1 ) );
			if ( is_wp_error( $treffer ) || ! $treffer ) {
				return array( 'label' => $label, 'lat' => null, 'lng' => null );
			}
			$lat = (float) $treffer[0]['lat'];
			$lng = (float) $treffer[0]['lng'];
		}
		return array( 'label' => $label, 'lat' => round( $lat, 6 ), 'lng' => round( $lng, 6 ) );
	}

	/**
	 * Berechnen.
	 *
	 * @param array $e bustyp, datum, beginn, ende, abholort, stationen[], ziel, personen.
	 * @param int   $ausser Eintrag, der bei der Belegung nicht zählt (Bearbeiten im Backend).
	 * @return array ok, fehler, …
	 */
	public static function berechnen( array $e, int $ausser = 0, bool $pruefe_termin = true ): array {
		$s      = Einstellungen::alle();
		$fehler = array();
		$alle   = Einstellungen::fahrzeuge( true, true );
		$bt     = $alle[ (string) ( $e['bustyp'] ?? '' ) ] ?? null;
		if ( ! $bt ) {
			$fehler['bustyp'] = 'Bitte wählen Sie einen Oldtimer.';
		}
		$datum = (string) ( $e['datum'] ?? '' );
		[ $min, $max ] = Einstellungen::zeitraum();
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $datum ) || ! strtotime( $datum . ' 12:00:00 UTC' ) ) {
			$fehler['datum'] = 'Bitte wählen Sie einen Tag.';
		} elseif ( $pruefe_termin && $datum < $min ) {
			$fehler['datum'] = (int) $s['vorlauf'] > 0 ? sprintf( 'Online anfragen können Sie ab %s. Für kurzfristige Fahrten rufen Sie uns bitte an.', gmdate( 'd.m.Y', strtotime( $min . ' 12:00:00 UTC' ) ) ) : 'Dieser Tag liegt in der Vergangenheit.';
		} elseif ( $pruefe_termin && $datum > $max ) {
			$fehler['datum'] = 'So weit im Voraus nehmen wir online noch keine Anfragen an – bitte melden Sie sich direkt bei uns.';
		}
		if ( $bt && $pruefe_termin && ! isset( $fehler['datum'] ) && ! ldm_bustyp_im_einsatz( $bt['id'], $datum ) ) {
			$tel             = (string) ldm_einstellung( 'telefon', '' );
			$fehler['datum'] = sprintf( 'Der %s fährt nur von %s. Für Sonderwünsche außerhalb der Saison rufen Sie uns bitte an%s.', $bt['name'], Einstellungen::saison_text( $bt ), $tel ? ': ' . $tel : '' );
		}
		$b = self::zeit( (string) ( $e['beginn'] ?? '' ) );
		$z = self::zeit( (string) ( $e['ende'] ?? '' ) );
		if ( null === $b ) {
			$fehler['beginn'] = 'Bitte geben Sie an, wann es losgeht.';
		}
		if ( null === $z ) {
			$fehler['ende'] = 'Bitte geben Sie an, wann die Fahrt endet.';
		}
		if ( null !== $b && null !== $z ) {
			if ( $z <= $b ) {
				$z += 1440; // über Mitternacht
			}
			if ( $z - $b > 16 * 60 ) {
				$fehler['ende'] = 'Ein Einsatz dauert höchstens 16 Stunden. Für längere Fahrten melden Sie sich bitte direkt bei uns.';
			}
		}
		$personen = (int) ( $e['personen'] ?? 0 );
		if ( $personen < 1 ) {
			$fehler['personen'] = 'Bitte geben Sie die Anzahl der Personen an.';
		} elseif ( $bt && $bt['sitze'] && $personen > (int) $bt['sitze'] ) {
			$fehler['personen'] = sprintf( 'Der %s hat %d Plätze.', $bt['name'], (int) $bt['sitze'] );
		}
		$abhol = self::ort( $e['abholort'] ?? null );
		$ziel  = self::ort( $e['ziel'] ?? null );
		if ( ! $abhol ) {
			$fehler['abholort'] = 'Bitte geben Sie an, wo wir Sie abholen.';
		} elseif ( null === $abhol['lat'] ) {
			$fehler['abholort'] = 'Diesen Ort finden wir nicht. Bitte wählen Sie einen Vorschlag aus der Liste.';
		}
		if ( ! $ziel ) {
			$fehler['ziel'] = 'Bitte geben Sie an, wo die Fahrt endet.';
		} elseif ( null === $ziel['lat'] ) {
			$fehler['ziel'] = 'Diesen Ort finden wir nicht. Bitte wählen Sie einen Vorschlag aus der Liste.';
		}
		$stationen = array();
		foreach ( array_slice( (array) ( $e['stationen'] ?? array() ), 0, (int) $s['max_stationen'] ) as $i => $o ) {
			$o = self::ort( $o );
			if ( ! $o ) {
				continue;
			}
			if ( null === $o['lat'] ) {
				$fehler[ 'stationen.' . $i ] = 'Diesen Ort finden wir nicht. Bitte wählen Sie einen Vorschlag aus der Liste.';
			}
			$stationen[] = $o;
		}
		if ( $fehler ) {
			return array( 'ok' => false, 'fehler' => $fehler );
		}

		$punkte = array_merge( array( $abhol ), $stationen, array( $ziel ) );
		$route  = ldm_route( array_map( static fn( $p ) => array( 'lat' => $p['lat'], 'lng' => $p['lng'] ), $punkte ), array( 'betriebshof_start' => true, 'betriebshof_ende' => true ) );
		if ( is_wp_error( $route ) || empty( $route['abschnitte'] ) ) {
			return array( 'ok' => false, 'fehler' => array( '' => 'Die Strecke lässt sich gerade nicht berechnen. Bitte versuchen Sie es später noch einmal oder rufen Sie uns an.' ) );
		}
		$ab        = $route['abschnitte'];
		$anfahrt   = (int) $ab[0]['minuten'];
		$heimfahrt = (int) end( $ab )['minuten'];
		$km_ges    = array_sum( array_map( static fn( $a ) => (float) $a['km'], $ab ) );
		$kunde     = array_slice( $ab, 1, -1 );
		$km_kunde  = array_sum( array_map( static fn( $a ) => (float) $a['km'], $kunde ) );
		$fahr_kunde = array_sum( array_map( static fn( $a ) => (int) $a['minuten'], $kunde ) );
		$dauer     = $z - $b;
		$ab_hof    = 'betriebshof' === $s['zaehlung'];
		$km        = round( $ab_hof ? $km_ges : $km_kunde, 1 );
		$minuten   = $ab_hof ? $anfahrt + $dauer + $heimfahrt : $dauer;

		$inkl_km  = (int) $bt['pauschale_km'];
		$inkl_min = (int) $bt['pauschale_stunden'] * 60;
		$mehr_km  = max( 0, (int) ceil( $km - $inkl_km ) );
		$mehr_std = max( 0, (int) ceil( ( $minuten - $inkl_min ) / 60 ) );
		$satz_km  = (float) ( $bt['preis_km'] ?? 0 );
		$satz_std = (float) ( $bt['preis_stunde'] ?? 0 );

		$zeilen = array();
		$netto  = (float) $bt['pauschale'];
		$zeilen[] = array( 'text' => sprintf( 'Pauschale %s (%d Stunden, %d km inklusive)', $bt['name'], (int) $bt['pauschale_stunden'], $inkl_km ), 'betrag' => Einstellungen::brutto( $netto ) );
		$auf_anfrage = false;
		if ( $mehr_km ) {
			$k        = round( $mehr_km * $satz_km, 2 );
			$netto   += $k;
			$zeilen[] = array( 'text' => sprintf( 'Mehrkilometer: %d km', $mehr_km ), 'betrag' => Einstellungen::brutto( $k ) );
		}
		if ( $mehr_std ) {
			if ( $satz_std > 0 ) {
				$k        = round( $mehr_std * $satz_std, 2 );
				$netto   += $k;
				$zeilen[] = array( 'text' => sprintf( 'Mehrstunden: %d %s (je angefangene Stunde)', $mehr_std, 1 === $mehr_std ? 'Stunde' : 'Stunden' ), 'betrag' => Einstellungen::brutto( $k ) );
			} else {
				$auf_anfrage = true;
				$zeilen[]    = array( 'text' => sprintf( 'Mehrstunden: %d (Preis im Angebot)', $mehr_std ), 'betrag' => null );
			}
		}

		$puffer    = (int) $s['puffer'];
		$rund      = static fn( int $m, bool $ab ) => (int) ( $ab ? floor( $m / 5 ) * 5 : ceil( $m / 5 ) * 5 );
		$block_von = self::dt( $datum, $rund( $b - $anfahrt - $puffer, true ) );
		$block_bis = self::dt( $datum, $rund( $z + $heimfahrt + $puffer, false ) );

		$hinweise = array();
		if ( $fahr_kunde > $dauer ) {
			$hinweise[] = sprintf( 'Die reine Fahrzeit zwischen Ihren Orten beträgt etwa %d Minuten – bitte planen Sie das Ende entsprechend später.', $fahr_kunde );
		}
		if ( 'schaetzung' === ( $route['quelle'] ?? '' ) ) {
			$hinweise[] = 'Die Kilometer sind geschätzt; im Angebot rechnen wir mit der genauen Strecke.';
		}
		$konflikt = null;
		if ( $pruefe_termin ) {
			$k = Anfragen::konflikt( $bt['id'], $block_von, $block_bis, (int) $bt['kapazitaet'], $ausser );
			$konflikt = $k ? Anfragen::belegt_text( $k ) : null;
		}

		return array(
			'ok'          => true,
			'fahrzeug'    => array( 'id' => $bt['id'], 'name' => $bt['name'], 'kapazitaet' => (int) $bt['kapazitaet'] ),
			'datum'       => $datum,
			'beginn'      => sprintf( '%02d:%02d', intdiv( $b, 60 ), $b % 60 ),
			'ende'        => sprintf( '%02d:%02d', intdiv( $z % 1440, 60 ), $z % 60 ),
			'ueber_nacht' => $z >= 1440,
			'orte'        => array( 'abholort' => $abhol, 'stationen' => $stationen, 'ziel' => $ziel ),
			'km'          => $km,
			'km_ab_hof'   => $ab_hof,
			'minuten'     => $minuten,
			'anfahrt'     => $anfahrt,
			'heimfahrt'   => $heimfahrt,
			'mehr_km'     => $mehr_km,
			'mehr_std'    => $mehr_std,
			'zeilen'      => $zeilen,
			'summe'       => Einstellungen::brutto( $netto ),
			'netto'       => round( $netto, 2 ),
			'auf_anfrage' => $auf_anfrage,
			'block_von'   => $block_von,
			'block_bis'   => $block_bis,
			'konflikt'    => $konflikt,
			'hinweise'    => $hinweise,
			'hinweis'     => (string) $s['hinweis'],
			'rechnung'    => array( 'pauschale_netto' => (float) $bt['pauschale'], 'satz_km' => $satz_km, 'satz_std' => $satz_std, 'km_gesamt' => round( $km_ges, 1 ), 'km_kunde' => round( $km_kunde, 1 ), 'ust' => Einstellungen::ust(), 'zaehlung' => $s['zaehlung'], 'inkl_km' => $inkl_km, 'inkl_stunden' => (int) $bt['pauschale_stunden'], 'puffer' => $puffer, 'quelle' => (string) ( $route['quelle'] ?? '' ) ),
		);
	}

	/** Für den Browser: ohne interne Sätze. */
	public static function oeffentlich( array $r ): array {
		unset( $r['rechnung'], $r['netto'], $r['block_von'], $r['block_bis'] );
		return $r;
	}
}
