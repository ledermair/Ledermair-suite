<?php
/**
 * Öffentliche Schnittstelle für das Formular (REST, Namensraum ledermair-oldtimer/v1).
 */

namespace Ledermair\Oldtimer;

defined( 'ABSPATH' ) || exit;

final class Rest {

	public const NS = 'ledermair-oldtimer/v1';

	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'routen' ) );
	}

	public static function routen(): void {
		$offen = '__return_true';
		register_rest_route( self::NS, '/belegung', array( 'methods' => 'GET', 'callback' => array( self::class, 'belegung' ), 'permission_callback' => $offen ) );
		register_rest_route( self::NS, '/orte', array( 'methods' => 'GET', 'callback' => array( self::class, 'orte' ), 'permission_callback' => $offen ) );
		register_rest_route( self::NS, '/preis', array( 'methods' => 'POST', 'callback' => array( self::class, 'preis' ), 'permission_callback' => $offen ) );
		register_rest_route( self::NS, '/anfrage', array( 'methods' => 'POST', 'callback' => array( self::class, 'anfrage' ), 'permission_callback' => $offen ) );
	}

	/** Einfache Bremse je IP und Aktion. */
	private static function bremse( string $art, int $max ): bool {
		$ip  = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
		$k   = 'ldm_ot_' . $art . '_' . md5( $ip );
		$n   = (int) get_transient( $k );
		if ( $n >= $max ) {
			return false;
		}
		set_transient( $k, $n + 1, HOUR_IN_SECONDS );
		return true;
	}

	private static function fehler( string $text, int $status = 400, array $felder = array() ): \WP_REST_Response {
		return new \WP_REST_Response( array( 'ok' => false, 'meldung' => $text, 'fehler' => (object) $felder ), $status );
	}

	/** Reservierte Zeiten eines Oldtimers für einen Monat (ohne Kundendaten). */
	public static function belegung( \WP_REST_Request $r ): \WP_REST_Response {
		$fz    = Einstellungen::fahrzeuge();
		$bt    = $fz[ sanitize_key( (string) $r['bustyp'] ) ] ?? null;
		$monat = preg_match( '/^\d{4}-\d{2}$/', (string) $r['monat'] ) ? (string) $r['monat'] : wp_date( 'Y-m' );
		if ( ! $bt ) {
			return self::fehler( 'Unbekanntes Fahrzeug.', 404 );
		}
		$von  = $monat . '-01 00:00:00';
		$bis  = gmdate( 'Y-m-d 00:00:00', strtotime( $monat . '-01 00:00:00 UTC +1 month' ) );
		$tage = array();
		foreach ( Anfragen::reserviert( $bt['id'], gmdate( 'Y-m-d H:i:s', strtotime( $von . ' UTC' ) - DAY_IN_SECONDS ), $bis, (int) $bt['kapazitaet'] ) as $z ) {
			// auf die einzelnen Tage verteilen
			$t = strtotime( substr( $z['von'], 0, 10 ) . ' 00:00:00 UTC' );
			$e = strtotime( substr( $z['bis'], 0, 10 ) . ' 00:00:00 UTC' );
			for ( ; $t <= $e; $t += DAY_IN_SECONDS ) {
				$tag = gmdate( 'Y-m-d', $t );
				if ( substr( $tag, 0, 7 ) !== $monat ) {
					continue;
				}
				$a = $tag === substr( $z['von'], 0, 10 ) ? substr( $z['von'], 11, 5 ) : '00:00';
				$b = $tag === substr( $z['bis'], 0, 10 ) ? substr( $z['bis'], 11, 5 ) : '24:00';
				if ( $a !== $b ) {
					$tage[ $tag ][] = array( 'von' => $a, 'bis' => $b );
				}
			}
		}
		[ $min, $max ] = Einstellungen::zeitraum();
		return new \WP_REST_Response(
			array(
				'monat' => $monat,
				'tage'  => (object) $tage,
				'min'   => $min,
				'max'   => $max,
			)
		);
	}

	public static function orte( \WP_REST_Request $r ): \WP_REST_Response {
		$q = sanitize_text_field( (string) $r['q'] );
		if ( mb_strlen( $q ) < 3 ) {
			return new \WP_REST_Response( array() );
		}
		if ( ! self::bremse( 'orte', 300 ) ) {
			return self::fehler( 'Zu viele Anfragen – bitte kurz warten.', 429 );
		}
		$t = ldm_adresse_suchen( $q, array( 'anzahl' => 6 ) );
		return new \WP_REST_Response( is_wp_error( $t ) ? array() : array_values( $t ) );
	}

	private static function eingabe( \WP_REST_Request $r ): array {
		$d = (array) $r->get_json_params();
		return array(
			'bustyp'    => sanitize_key( (string) ( $d['bustyp'] ?? '' ) ),
			'datum'     => (string) ( $d['datum'] ?? '' ),
			'beginn'    => (string) ( $d['beginn'] ?? '' ),
			'ende'      => (string) ( $d['ende'] ?? '' ),
			'personen'  => (int) ( $d['personen'] ?? 0 ),
			'abholort'  => $d['abholort'] ?? null,
			'stationen' => is_array( $d['stationen'] ?? null ) ? $d['stationen'] : array(),
			'ziel'      => $d['ziel'] ?? null,
		);
	}

	public static function preis( \WP_REST_Request $r ): \WP_REST_Response {
		if ( ! self::bremse( 'preis', 120 ) ) {
			return self::fehler( 'Zu viele Berechnungen – bitte versuchen Sie es in einer Stunde noch einmal.', 429 );
		}
		$p = Preis::berechnen( self::eingabe( $r ) );
		if ( ! $p['ok'] ) {
			return self::fehler( $p['fehler'][''] ?? 'Bitte prüfen Sie die markierten Angaben.', 422, $p['fehler'] );
		}
		return new \WP_REST_Response( Preis::oeffentlich( $p ) );
	}

	public static function anfrage( \WP_REST_Request $r ): \WP_REST_Response {
		$d = (array) $r->get_json_params();
		if ( '' !== trim( (string) ( $d['website'] ?? '' ) ) ) { // Falle für Spam-Programme
			return new \WP_REST_Response( array( 'ok' => true, 'nr' => '', 'meldung' => 'Danke!' ) );
		}
		if ( ! self::bremse( 'anfrage', 8 ) ) {
			return self::fehler( 'Sie haben in der letzten Stunde schon mehrere Anfragen geschickt. Bitte rufen Sie uns an.', 429 );
		}
		$f = array();
		$name    = sanitize_text_field( (string) ( $d['name'] ?? '' ) );
		$email   = sanitize_email( (string) ( $d['email'] ?? '' ) );
		$telefon = sanitize_text_field( (string) ( $d['telefon'] ?? '' ) );
		$anlass  = sanitize_text_field( (string) ( $d['anlass'] ?? '' ) );
		if ( '' === $name ) {
			$f['name'] = 'Bitte geben Sie Ihren Namen an.';
		}
		if ( ! is_email( $email ) ) {
			$f['email'] = 'Bitte geben Sie eine gültige E-Mail-Adresse an.';
		}
		if ( strlen( preg_replace( '/\D/', '', $telefon ) ) < 6 ) {
			$f['telefon'] = 'Bitte geben Sie eine Telefonnummer an – für Rückfragen zum Ablauf.';
		}
		if ( ! in_array( $anlass, Einstellungen::anlaesse(), true ) ) {
			$f['anlass'] = 'Bitte wählen Sie den Anlass.';
		}
		if ( empty( $d['datenschutz'] ) ) {
			$f['datenschutz'] = 'Bitte stimmen Sie der Verarbeitung Ihrer Angaben zu.';
		}
		$p = Preis::berechnen( self::eingabe( $r ) );
		if ( ! $p['ok'] ) {
			$f = array_merge( $f, $p['fehler'] );
		}
		if ( $f ) {
			return self::fehler( $f[''] ?? 'Bitte prüfen Sie die markierten Angaben.', 422, $f );
		}
		if ( $p['konflikt'] ) {
			return self::fehler( $p['konflikt'], 409, array( 'datum' => $p['konflikt'] ) );
		}
		$fz = Einstellungen::fahrzeuge();
		$a  = Anfragen::anlegen(
			array(
				'status'       => 'neu',
				'bustyp'       => $p['fahrzeug']['id'],
				'datum'        => $p['datum'],
				'beginn'       => $p['beginn'],
				'ende'         => $p['ende'],
				'block_von'    => $p['block_von'],
				'block_bis'    => $p['block_bis'],
				'anlass'       => $anlass,
				'personen'     => (int) $d['personen'],
				'orte'         => $p['orte'],
				'km'           => $p['km'],
				'minuten'      => $p['minuten'],
				'preis_brutto' => $p['summe'],
				'rechnung'     => $p['rechnung'] + array( 'zeilen' => $p['zeilen'], 'netto' => $p['netto'], 'auf_anfrage' => $p['auf_anfrage'], 'mehr_km' => $p['mehr_km'], 'mehr_std' => $p['mehr_std'], 'anfahrt' => $p['anfahrt'], 'heimfahrt' => $p['heimfahrt'] ),
				'name'         => $name,
				'email'        => $email,
				'telefon'      => $telefon,
				'firma'        => sanitize_text_field( (string) ( $d['firma'] ?? '' ) ),
				'nachricht'    => sanitize_textarea_field( (string) ( $d['nachricht'] ?? '' ) ),
			),
			(int) $fz[ $p['fahrzeug']['id'] ]['kapazitaet']
		);
		if ( is_wp_error( $a ) ) {
			return self::fehler( $a->get_error_message(), 'ldm_ot_belegt' === $a->get_error_code() ? 409 : 500 );
		}
		Mails::neue_anfrage( $a );
		/** Siehe ARCHITEKTUR.md 5.4: Modul meldet neue Anfragen, der Core speichert nichts. */
		do_action( 'ldm_anfrage_eingegangen', Plugin::MODUL, $a['nr'], array( 'name' => $name, 'email' => $email, 'datum' => $a['datum'], 'personen' => (int) $a['personen'], 'richtpreis' => (float) $a['preis_brutto'] ) );
		return new \WP_REST_Response(
			array(
				'ok'      => true,
				'nr'      => $a['nr'],
				// ab 1.4.0: deutlich machen, dass es (noch) keine Buchung ist
				'meldung' => sprintf( 'Danke, %s! Ihre unverbindliche Anfrage %s ist bei uns – das ist noch keine Buchung. Wir haben den %s für Sie am %s vorgemerkt und schicken Ihnen in Kürze ein Angebot. Verbindlich gebucht ist die Fahrt erst, wenn Sie das Angebot annehmen und unsere Buchungsbestätigung erhalten. Eine Kopie Ihrer Anfrage ist unterwegs an %s.', $name, $a['nr'], $p['fahrzeug']['name'], Mails::termin( $a ), $email ),
			)
		);
	}
}
