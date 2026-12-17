<?php
/**
 * Zahlungsabwicklung für alle Module (ab Core 0.13.0, API 12): Rechnung und PayPal.
 *
 * Der Core kennt die Zahlungsarten, ihre Zugangsdaten und spricht mit dem Anbieter.
 * Die Module behalten ihre Buchungen/Anfragen und deren Status – sie rufen nur die ldm_zahlung_…-Funktionen auf.
 * Jeder Schritt landet im zentralen Zahlungsprotokoll (Tabelle wp_ldm_zahlungen).
 *
 * Weitere Anbieter als eigenes kleines Plugin:
 *   add_filter( 'ldm_zahlungsarten', function ( array $arten ) { $arten['eps'] = new Mein_EPS(); return $arten; } );
 *   (Klasse erweitert \Ledermair\Suite\Core\Zahlungsart; Zugangsdaten nur in WordPress-Optionen oder wp-config.php.)
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Baustein einer Zahlungsart.
 */
abstract class Zahlungsart {
	/** Fester Schlüssel, z. B. „paypal“. */
	abstract public function schluessel(): string;
	/** Anzeigename. */
	abstract public function name(): string;
	/** Kurzer Text für Kund:innen. */
	public function beschreibung(): string { return ''; }
	/** Eingerichtet und eingeschaltet? */
	public function verfuegbar(): bool { return false; }
	/** „sofort“ (Rechnung), „paypal“ (Bezahlfenster im Browser) oder „weiterleitung“ (Bezahlseite des Anbieters). */
	public function ablauf(): string { return 'weiterleitung'; }
	/** Wie lange Plätze/Termine während der Zahlung reserviert bleiben. */
	public function reservierung_minuten(): int { return 15; }
	/** Testmodus? */
	public function test(): bool { return false; }
	/** Was der Browser braucht (nie Geheimnisse), z. B. PayPal-Client-ID. */
	public function browser(): array { return array(); }
	/**
	 * Zahlung beim Anbieter anlegen.
	 *
	 * @param array<string, mixed> $z modul, bezug, betrag, beschreibung, rueckkehr_url.
	 * @return array{referenz: string, weiterleitung?: string}|\WP_Error
	 */
	public function starten( array $z ) { return new \WP_Error( 'ldm_zahlung', 'Diese Zahlungsart kann keine Zahlung starten.' ); }
	/**
	 * Bestätigte Zahlung kassieren.
	 *
	 * @return array{ok: bool, referenz?: string, betrag?: float, ausstehend?: bool, problem?: string}
	 */
	public function kassieren( string $referenz ): array { return array( 'ok' => false, 'problem' => 'NICHT_MOEGLICH' ); }
	/** „bezahlt“, „bestaetigt“ (vom Kunden freigegeben, noch nicht kassiert), „offen“, „abgebrochen“ oder „“ (unbekannt). */
	public function status( string $referenz ): string { return ''; }
	/**
	 * Rückzahlung.
	 *
	 * @return array{ok: bool, betrag?: float, referenz?: string, fehler?: string}
	 */
	public function erstatten( string $zahlung, float $betrag, array $z ): array { return array( 'ok' => false, 'fehler' => 'Für diese Zahlungsart ist keine Rückzahlung möglich.' ); }
	/** Verbindung prüfen (Einstellungen). */
	public function testen() { return true; }
}

/**
 * Rechnung (Überweisung, Bankverbindung aus den Einstellungen).
 */
final class Zahlung_Rechnung extends Zahlungsart {
	public function schluessel(): string { return 'rechnung'; }
	public function name(): string { return 'Rechnung'; }
	public function verfuegbar(): bool { return true; }
	public function ablauf(): string { return 'sofort'; }
	public function beschreibung(): string {
		$b = Zahlungen::bedingungen();
		return 'Zahlbar innerhalb von ' . $b['zahlungsziel_tage'] . ' Tagen, spätestens ' . $b['spaetestens_tage'] . ' Tage vor der Leistung.';
	}
}

/**
 * PayPal Checkout (Orders API v2) ohne Zusatzbibliothek.
 */
final class Zahlung_PayPal extends Zahlungsart {
	private ?string $token = null;

	public function schluessel(): string { return 'paypal'; }
	public function name(): string { return 'PayPal'; }
	public function beschreibung(): string { return 'Sofort bezahlen mit PayPal' . ( $this->test() ? '' : ', Lastschrift oder Karte' ) . '.'; }
	public function ablauf(): string { return 'paypal'; }
	public function test(): bool { return (bool) Einstellungen::wert( 'paypal_test', true ); }
	public function reservierung_minuten(): int { return max( 5, min( 60, (int) Einstellungen::wert( 'paypal_reservierung', 15 ) ) ); }

	/** Client-ID: Konstante LDM_PAYPAL_CLIENT_ID (bzw. LDM_RB_PAYPAL_CLIENT_ID) oder Einstellung. */
	public static function client_id(): string {
		foreach ( array( 'LDM_PAYPAL_CLIENT_ID', 'LDM_RB_PAYPAL_CLIENT_ID' ) as $k ) {
			if ( defined( $k ) && '' !== (string) constant( $k ) ) {
				return (string) constant( $k );
			}
		}
		return trim( (string) Einstellungen::wert( 'paypal_client_id', '' ) );
	}
	/** Secret: Konstante LDM_PAYPAL_SECRET (bzw. LDM_RB_PAYPAL_SECRET) oder Einstellung. */
	public static function secret(): string {
		foreach ( array( 'LDM_PAYPAL_SECRET', 'LDM_RB_PAYPAL_SECRET' ) as $k ) {
			if ( defined( $k ) && '' !== (string) constant( $k ) ) {
				return (string) constant( $k );
			}
		}
		return trim( (string) Einstellungen::wert( 'paypal_secret', '' ) );
	}
	public function verfuegbar(): bool {
		return (bool) Einstellungen::wert( 'paypal_aktiv', false ) && '' !== self::client_id() && '' !== self::secret();
	}
	public function browser(): array {
		return array( 'client_id' => self::client_id(), 'sandbox' => $this->test(), 'hold' => $this->reservierung_minuten() );
	}
	private function basis(): string {
		if ( defined( 'LDM_PAYPAL_TESTSERVER' ) && LDM_PAYPAL_TESTSERVER ) { // nur für automatische Tests
			return rtrim( (string) LDM_PAYPAL_TESTSERVER, '/' );
		}
		return $this->test() ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
	}
	/** @return array{0: int, 1: array<string, mixed>} */
	private function http( string $methode, string $pfad, array $kopf, ?string $inhalt ): array {
		$r = wp_remote_request(
			$this->basis() . $pfad,
			array( 'method' => $methode, 'headers' => $kopf, 'body' => $inhalt, 'timeout' => 25 )
		);
		if ( is_wp_error( $r ) ) {
			throw new \RuntimeException( 'PayPal nicht erreichbar: ' . $r->get_error_message() );
		}
		$js = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		return array( (int) wp_remote_retrieve_response_code( $r ), is_array( $js ) ? $js : array() );
	}
	private function anmelden( bool $neu = false ): string {
		if ( $this->token && ! $neu ) {
			return $this->token;
		}
		[ $code, $js ] = $this->http( 'POST', '/v1/oauth2/token', array( 'Accept' => 'application/json', 'Authorization' => 'Basic ' . base64_encode( self::client_id() . ':' . self::secret() ), 'Content-Type' => 'application/x-www-form-urlencoded' ), 'grant_type=client_credentials' );
		if ( 200 !== $code || empty( $js['access_token'] ) ) {
			throw new \RuntimeException( 'PayPal-Anmeldung fehlgeschlagen – Client-ID, Secret und Testmodus prüfen.' . ( ! empty( $js['error_description'] ) ? ' (' . $js['error_description'] . ')' : '' ) );
		}
		return $this->token = (string) $js['access_token'];
	}
	/** @return array{0: int, 1: array<string, mixed>} */
	private function api( string $methode, string $pfad, $inhalt = null, array $kopf = array() ): array {
		$h = array_merge( array( 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $this->anmelden(), 'Prefer' => 'return=representation' ), $kopf );
		return $this->http( $methode, $pfad, $h, null === $inhalt ? null : (string) wp_json_encode( $inhalt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}
	private static function problem( array $js ): string { return (string) ( $js['details'][0]['issue'] ?? $js['name'] ?? '' ); }
	private static function betrag( float $v ): string { return number_format( $v, 2, '.', '' ); }

	public function testen() {
		try {
			$this->anmelden( true );
			return true;
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'ldm_paypal', $e->getMessage() );
		}
	}
	public function starten( array $z ) {
		$bezug = (string) ( $z['bezug'] ?? '' );
		try {
			[ $code, $js ] = $this->api(
				'POST',
				'/v2/checkout/orders',
				array(
					'intent'         => 'CAPTURE',
					'purchase_units' => array( array(
						'reference_id' => $bezug,
						'custom_id'    => (string) ( $z['modul'] ?? '' ) . ':' . $bezug,
						'invoice_id'   => $bezug,
						'description'  => mb_substr( (string) ( $z['beschreibung'] ?? $bezug ), 0, 120 ),
						'amount'       => array( 'currency_code' => 'EUR', 'value' => self::betrag( (float) $z['betrag'] ) ),
					) ),
					'payment_source' => array( 'paypal' => array( 'experience_context' => array( 'brand_name' => mb_substr( (string) Einstellungen::wert( 'firma', 'Ledermair Reisen' ), 0, 120 ), 'locale' => 'de-AT', 'shipping_preference' => 'NO_SHIPPING', 'user_action' => 'PAY_NOW' ) ) ),
				),
				array( 'PayPal-Request-Id' => 'order-' . ( $z['modul'] ?? '' ) . '-' . $bezug . '-' . self::betrag( (float) $z['betrag'] ) )
			);
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'ldm_paypal', $e->getMessage() );
		}
		if ( $code >= 300 || empty( $js['id'] ) ) {
			return new \WP_Error( 'ldm_paypal', 'PayPal-Zahlung konnte nicht vorbereitet werden (' . ( self::problem( $js ) ?: $code ) . ').' );
		}
		return array( 'referenz' => (string) $js['id'] );
	}
	public function kassieren( string $referenz ): array {
		try {
			[ $code, $js ] = $this->api( 'POST', '/v2/checkout/orders/' . rawurlencode( $referenz ) . '/capture', new \stdClass(), array( 'PayPal-Request-Id' => 'capture-' . $referenz ) );
			if ( 422 === $code && 'ORDER_ALREADY_CAPTURED' === self::problem( $js ) ) {
				[ , $js ] = $this->api( 'GET', '/v2/checkout/orders/' . rawurlencode( $referenz ) );
			} elseif ( $code >= 300 ) {
				return array( 'ok' => false, 'problem' => self::problem( $js ) ?: 'HTTP ' . $code );
			}
		} catch ( \Throwable $e ) {
			return array( 'ok' => false, 'problem' => $e->getMessage() );
		}
		$cap = $js['purchase_units'][0]['payments']['captures'][0] ?? null;
		if ( 'COMPLETED' === ( $js['status'] ?? '' ) && $cap && in_array( $cap['status'] ?? '', array( 'COMPLETED', 'PENDING' ), true ) ) {
			return array( 'ok' => true, 'referenz' => (string) $cap['id'], 'betrag' => (float) ( $cap['amount']['value'] ?? 0 ), 'ausstehend' => 'PENDING' === ( $cap['status'] ?? '' ) );
		}
		return array( 'ok' => false, 'problem' => (string) ( $js['status'] ?? 'UNKNOWN' ) );
	}
	public function status( string $referenz ): string {
		try {
			[ $code, $js ] = $this->api( 'GET', '/v2/checkout/orders/' . rawurlencode( $referenz ) );
		} catch ( \Throwable $e ) {
			return '';
		}
		if ( $code >= 300 ) {
			return '';
		}
		return array( 'COMPLETED' => 'bezahlt', 'APPROVED' => 'bestaetigt', 'VOIDED' => 'abgebrochen' )[ (string) ( $js['status'] ?? '' ) ] ?? 'offen';
	}
	public function erstatten( string $zahlung, float $betrag, array $z ): array {
		if ( '' === $zahlung ) {
			return array( 'ok' => false, 'fehler' => 'Keine PayPal-Zahlung zu dieser Buchung gefunden.' );
		}
		try {
			[ $code, $js ] = $this->api(
				'POST',
				'/v2/payments/captures/' . rawurlencode( $zahlung ) . '/refund',
				array( 'amount' => array( 'currency_code' => 'EUR', 'value' => self::betrag( $betrag ) ), 'note_to_payer' => 'Rückzahlung ' . ( $z['bezug'] ?? '' ) ),
				array( 'PayPal-Request-Id' => 'refund-' . ( $z['bezug'] ?? $zahlung ) . '-' . ( $z['schluessel'] ?? self::betrag( $betrag ) ) )
			);
		} catch ( \Throwable $e ) {
			return array( 'ok' => false, 'fehler' => $e->getMessage() );
		}
		if ( $code >= 300 || ! in_array( $js['status'] ?? '', array( 'COMPLETED', 'PENDING' ), true ) ) {
			return array( 'ok' => false, 'fehler' => 'PayPal hat die Rückzahlung abgelehnt (' . ( self::problem( $js ) ?: $code ) . ').' );
		}
		return array( 'ok' => true, 'betrag' => $betrag, 'referenz' => (string) ( $js['id'] ?? '' ) );
	}
}

/**
 * Verwaltung der Zahlungsarten und Protokoll.
 */
final class Zahlungen {

	/** @var array<string, Zahlungsart>|null */
	private static ?array $arten = null;

	/** @return array<string, Zahlungsart> */
	public static function arten(): array {
		if ( null !== self::$arten ) {
			return self::$arten;
		}
		$basis = array( 'rechnung' => new Zahlung_Rechnung(), 'paypal' => new Zahlung_PayPal() );
		/**
		 * Weitere Zahlungsarten anmelden (Objekte, die Zahlungsart erweitern).
		 *
		 * @param array<string, Zahlungsart> $arten Schlüssel => Objekt.
		 */
		$liste = (array) apply_filters( 'ldm_zahlungsarten', $basis );
		$out   = array();
		foreach ( $liste as $a ) {
			if ( $a instanceof Zahlungsart && preg_match( '/^[a-z][a-z0-9_]{1,19}$/', $a->schluessel() ) ) {
				$out[ $a->schluessel() ] = $a;
			}
		}
		$out['rechnung'] = $basis['rechnung'];
		return self::$arten = $out;
	}

	public static function art( string $k ): ?Zahlungsart {
		return self::arten()[ $k ] ?? null;
	}

	/** @return array{zahlungsziel_tage: int, spaetestens_tage: int} */
	public static function bedingungen(): array {
		$e = Einstellungen::lesen();
		return array( 'zahlungsziel_tage' => max( 0, (int) $e['zahlungsziel_tage'] ), 'spaetestens_tage' => max( 0, (int) $e['zahlung_spaetestens_tage'] ) );
	}

	/** Fälligkeit: Zahlungsziel nach Buchung, spätestens X Tage vor der Leistung – die frühere Frist, nie vor dem Buchungstag. */
	public static function faellig( string $gebucht, string $leistung ): string {
		$b     = self::bedingungen();
		$tag   = substr( $gebucht, 0, 10 );
		$ziel  = gmdate( 'Y-m-d', (int) strtotime( $tag . ' 12:00 UTC' ) + $b['zahlungsziel_tage'] * 86400 );
		$spaet = '' !== $leistung ? gmdate( 'Y-m-d', (int) strtotime( substr( $leistung, 0, 10 ) . ' 12:00 UTC' ) - $b['spaetestens_tage'] * 86400 ) : $ziel;
		return max( min( $ziel, $spaet ), $tag );
	}

	/** Eintrag im Zahlungsprotokoll. */
	public static function protokoll( string $modul, string $bezug, string $art, string $aktion, ?float $betrag = null, string $referenz = '', bool $ok = true, string $info = '' ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Installation::tabelle( 'zahlungen' ),
			array(
				'modul'    => mb_substr( $modul, 0, 20 ),
				'bezug'    => mb_substr( $bezug, 0, 100 ),
				'art'      => mb_substr( $art, 0, 20 ),
				'aktion'   => mb_substr( $aktion, 0, 20 ),
				'betrag'   => $betrag,
				'referenz' => mb_substr( $referenz, 0, 100 ),
				'ok'       => $ok ? 1 : 0,
				'info'     => mb_substr( $info, 0, 300 ),
				'zeit'     => current_time( 'mysql' ),
			)
		);
	}

	/** Letzte Einträge (für die Einstellungsseite). */
	public static function letzte( int $n = 50 ): array {
		global $wpdb;
		$t = Installation::tabelle( 'zahlungen' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} ORDER BY id DESC LIMIT %d", $n ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}
}
