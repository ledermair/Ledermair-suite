<?php
/**
 * Einstellungen des Oldtimer-Moduls.
 *
 * Ab 1.1.0 liegen alle Preise im Core: Pauschale, enthaltene Stunden und Kilometer, €/km und €/h stehen beim
 * Bustyp (Ledermair › Bustypen). Im Modul bleibt nur, wie das Formular arbeitet: Zählweise, Puffer, Vorlauf,
 * Stationen, Uhrzeit-Raster, Anlässe und der Hinweistext.
 */

namespace Ledermair\Oldtimer;

defined( 'ABSPATH' ) || exit;

final class Einstellungen {

	public const OPTION = 'ldm_ot_einstellungen';

	public static function standard(): array {
		return array(
			'zaehlung'      => 'betriebshof', // betriebshof | abholort
			'puffer'        => 60,
			'vorlauf'       => 2,
			'monate'        => 18,
			'max_stationen' => 5,
			'raster'        => 30, // Tagesansicht und Uhrzeitfelder (ab 1.3.0; ersetzt „takt“)
			'tag_von'       => 6,
			'tag_bis'       => 24,
			'anlaesse'      => "Hochzeit\nAusflug\nSommerfest / Firmenfeier\nJubiläum / Geburtstag\nFotoshooting\nSonstiges",
			'hinweis'       => 'Richtpreis inkl. USt. Das verbindliche Angebot schicken wir Ihnen nach Prüfung der Anfrage.',
			'storno_profil' => 'mietbus', // ab 1.4.0: Stornobedingung aus dem Core (Ledermair › Stornobedingungen)
		);
	}

	public static function alle(): array {
		$o = get_option( self::OPTION, array() );
		return array_merge( self::standard(), is_array( $o ) ? $o : array() );
	}

	public static function wert( string $k ) {
		return self::alle()[ $k ] ?? null;
	}

	/** Anlässe als Liste. */
	public static function anlaesse(): array {
		return array_values( array_filter( array_map( 'trim', explode( "\n", (string) self::wert( 'anlaesse' ) ) ) ) );
	}

	/**
	 * Oldtimer = Bustypen aus dem Core, bei denen „Oldtimer“ (Modul ot) ausdrücklich angehakt ist.
	 * (Bustypen ohne Modul-Einschränkung gelten sonst für alle Module – hier wäre das jeder Reisebus.)
	 * Buchbar ist ein Oldtimer, wenn er im Core aktiv ist und eine Pauschale mit enthaltenen Stunden hat.
	 *
	 * @param bool $nur_buchbar nur buchbare.
	 * @param bool $mit_preisen €/km, €/h und die übrigen Core-Sätze behalten (nur auf dem Server verwenden).
	 *                          Die Pauschale ist immer dabei – sie ist ein öffentlicher Preis.
	 */
	public static function fahrzeuge( bool $nur_buchbar = true, bool $mit_preisen = false ): array {
		if ( ! Plugin::core_ok() ) {
			return array();
		}
		$out = array();
		foreach ( ldm_bustypen( array( 'modul' => Plugin::MODUL, 'mit_preisen' => true, 'inaktive' => ! $nur_buchbar ) ) as $b ) {
			if ( ! in_array( Plugin::MODUL, (array) $b['module'], true ) ) {
				continue;
			}
			$b['pauschale']  = round( (float) ( $b['pauschale'] ?? 0 ), 2 );
			$b['buchbar']    = ! empty( $b['aktiv'] ) && $b['pauschale'] > 0 && (int) ( $b['pauschale_stunden'] ?? 0 ) > 0;
			$b['kapazitaet'] = max( 1, (int) ( $b['anzahl_fahrzeuge'] ?? 0 ) );
			if ( $nur_buchbar && ! $b['buchbar'] ) {
				continue;
			}
			if ( ! $mit_preisen ) {
				foreach ( array( 'grundpreis', 'preis_km', 'preis_stunde', 'mindestpreis', 'tagessatz', 'tagespauschale_standort', 'fahrer_stunde', 'fahrer_nacht', 'maut_km_at' ) as $f ) {
					unset( $b[ $f ] );
				}
			}
			$out[ $b['id'] ] = $b;
		}
		return $out;
	}

	/** „6 Stunden und 100 km inklusive“ */
	public static function inklusive( array $b ): string {
		return sprintf( '%d Stunden und %d km inklusive', (int) $b['pauschale_stunden'], (int) $b['pauschale_km'] );
	}

	/** Einsatzzeitraum lesbar, z. B. „15. April bis 31. Oktober“; leer = ganzjährig. */
	public static function saison_text( array $b, bool $kurz = false ): string {
		$von = (string) ( $b['saison_von'] ?? '' );
		$bis = (string) ( $b['saison_bis'] ?? '' );
		if ( '' === $von || '' === $bis ) {
			return '';
		}
		$monate = array( 1 => 'Jänner', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' );
		$f      = static fn( string $md ) => $kurz ? substr( $md, 3, 2 ) . '.' . substr( $md, 0, 2 ) . '.' : (int) substr( $md, 3, 2 ) . '. ' . $monate[ (int) substr( $md, 0, 2 ) ];
		return $f( $von ) . ( $kurz ? '–' : ' bis ' ) . $f( $bis );
	}

	/** Link auf den Bustyp im Core. */
	public static function core_link( string $id ): string {
		return admin_url( 'admin.php?page=ldm-bustypen&aktion=bearbeiten&bustyp=' . rawurlencode( $id ) );
	}

	/**
	 * Einmalig (Update von 1.0.0): Pauschalen aus den Modul-Einstellungen in die Bustypen des Core übernehmen.
	 * Über ldm_bustyp_werte_uebernehmen() – füllt nur leere Felder, überschreibt nie Werte des Teams.
	 * Die alten Werte bleiben ruhend in der Option.
	 */
	public static function pauschalen_uebernehmen(): void {
		if ( get_option( 'ldm_ot_pauschalen_im_core' ) || ! function_exists( 'ldm_bustyp_werte_uebernehmen' ) ) {
			return;
		}
		$o = get_option( self::OPTION, array() );
		foreach ( (array) ( $o['pauschalen'] ?? array() ) as $id => $e ) {
			if ( (float) ( $e['pauschale'] ?? 0 ) > 0 ) {
				ldm_bustyp_werte_uebernehmen(
					(string) $id,
					array(
						'pauschale'         => (float) $e['pauschale'],
						'pauschale_stunden' => (int) ( $o['inkl_stunden'] ?? 6 ),
						'pauschale_km'      => (int) ( $o['inkl_km'] ?? 100 ),
					)
				);
			}
		}
		update_option( 'ldm_ot_pauschalen_im_core', 1, false );
	}

	/** Anzeigename eines Oldtimers (auch wenn er nicht mehr buchbar ist). */
	public static function name( string $bustyp ): string {
		$b = Plugin::core_ok() ? ldm_bustyp( $bustyp ) : null;
		return $b ? (string) $b['name'] : $bustyp;
	}

	/** Datum verschieben, unabhängig von Zeitzonen: plus( '2027-06-01', '+2 days' ). */
	public static function plus( string $datum, string $um ): string {
		return gmdate( 'Y-m-d', (int) strtotime( $datum . ' 12:00:00 UTC ' . $um ) );
	}

	/** Frühester und spätester Tag für Online-Anfragen. */
	public static function zeitraum(): array {
		$heute = wp_date( 'Y-m-d' );
		return array( self::plus( $heute, '+' . (int) self::wert( 'vorlauf' ) . ' days' ), self::plus( $heute, '+' . (int) self::wert( 'monate' ) . ' months' ) );
	}

	/** USt. Österreich in % (Core). */
	public static function ust(): float {
		$s = Plugin::core_ok() ? ldm_saetze() : array();
		return (float) ( $s['ust']['AT'] ?? 10 );
	}

	public static function brutto( float $netto ): float {
		return round( $netto * ( 1 + self::ust() / 100 ), 2 );
	}

	public static function euro( float $b ): string {
		return '€ ' . number_format( $b, ( floor( $b ) == $b ) ? 0 : 2, ',', '.' );
	}

	/** Speichern aus dem Formular (bereinigt). */
	public static function speichern( array $d ): void {
		$alt = self::alle();
		$neu = $alt;
		$neu['zaehlung']      = 'abholort' === ( $d['zaehlung'] ?? '' ) ? 'abholort' : 'betriebshof';
		$neu['puffer']        = max( 0, min( 480, (int) ( $d['puffer'] ?? 60 ) ) );
		$neu['vorlauf']       = max( 0, min( 90, (int) ( $d['vorlauf'] ?? 2 ) ) );
		$neu['monate']        = max( 1, min( 36, (int) ( $d['monate'] ?? 18 ) ) );
		$neu['max_stationen'] = max( 0, min( 10, (int) ( $d['max_stationen'] ?? 5 ) ) );
		$neu['raster']        = in_array( (int) ( $d['raster'] ?? 30 ), array( 15, 30, 60 ), true ) ? (int) $d['raster'] : 30;
		$neu['tag_von']       = max( 0, min( 23, (int) ( $d['tag_von'] ?? 6 ) ) );
		$neu['tag_bis']       = max( $neu['tag_von'] + 1, min( 24, (int) ( $d['tag_bis'] ?? 24 ) ) );
		$neu['anlaesse']      = sanitize_textarea_field( (string) ( $d['anlaesse'] ?? '' ) );
		$neu['hinweis']       = sanitize_textarea_field( (string) ( $d['hinweis'] ?? '' ) );
		$neu['storno_profil'] = sanitize_key( (string) ( $d['storno_profil'] ?? 'mietbus' ) ) ?: 'mietbus';
		update_option( self::OPTION, $neu, false );
	}

	/** ab 1.4.0: Stornobedingung (Core ab API 14) oder null */
	public static function storno(): ?array {
		return function_exists( 'ldm_stornobedingung' ) ? ldm_stornobedingung( (string) self::wert( 'storno_profil' ) ) : null;
	}
}
