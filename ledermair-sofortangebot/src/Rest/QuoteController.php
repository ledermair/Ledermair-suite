<?php
/**
 * Öffentliche REST-Schnittstellen für das Formular.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Rest;

use DateTimeImmutable;
use DateTimeZone;
use Ledermair\Quote\Labels;
use Ledermair\Quote\Pricing\QuoteResult;
use Ledermair\Quote\Pricing\TripInput;
use Ledermair\Quote\Quote\QuoteOutcome;
use Ledermair\Quote\Quote\QuoteRequest;
use Ledermair\Quote\Quote\QuoteService;
use Ledermair\Quote\Quote\TransientTokenStore;
use Ledermair\Quote\Routing\GeoMath;
use Ledermair\Quote\Routing\RoutingException;
use Ledermair\Quote\Security\RateLimiter;
use Ledermair\Quote\Settings\RoutingSettings;
use Ledermair\Quote\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;

/**
 * GET  /wp-json/ledermair/v1/geocode?q=…   Ortsvorschläge beim Tippen
 * POST /wp-json/ledermair/v1/quote          Preisspanne
 *
 * Beide sind öffentlich (Besucher sind nicht angemeldet) und daher pro Besucher begrenzt.
 * Bewusst ohne Nonce: Bei zwischengespeicherten Seiten (Page-Cache) wären Nonces veraltet;
 * die Endpunkte ändern keine Daten. Die verbindliche Anfrage (Schritt 7) bekommt zusätzlichen Schutz.
 */
final class QuoteController {

	public const NAMESPACE = 'ledermair/v1';

	/**
	 * Konstruktor.
	 *
	 * @param SettingsRepository $pricing Preis-Einstellungen.
	 * @param RoutingSettings    $routing Routing-Einstellungen.
	 * @param RateLimiter        $limiter Rate-Limit.
	 */
	public function __construct(
		private readonly SettingsRepository $pricing,
		private readonly RoutingSettings $routing,
		private readonly RateLimiter $limiter
	) {
	}

	/**
	 * Routen registrieren.
	 */
	public function routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/geocode',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'geocode' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'q' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/quote',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'quote' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/tile/(?P<z>\d{1,2})/(?P<x>\d{1,6})/(?P<y>\d{1,6})',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'tile' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * REST: Kartenbild (PNG) – wird direkt ausgegeben, nicht als JSON.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public function tile( WP_REST_Request $request ): WP_REST_Response {
		$limit = $this->limiter->hit( 'tile', self::client_ip(), time() );
		if ( ! $limit['allowed'] ) {
			return self::response( 429, array( 'retry_after' => $limit['retry_after'] ) );
		}
		$data = $this->routing->tile_proxy()->get( (int) $request['z'], (int) $request['x'], (int) $request['y'] );
		if ( null === $data ) {
			return self::response( 404, array( 'status' => 'error' ) );
		}
		header_remove( 'Cache-Control' );
		header_remove( 'Expires' );
		header_remove( 'Pragma' );
		header( 'Content-Type: ' . ( str_starts_with( $data, "\x89PNG" ) ? 'image/png' : 'image/jpeg' ) );
		header( 'Cache-Control: public, max-age=604800' );
		header( 'Content-Length: ' . strlen( $data ) );
		echo $data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binäre Bilddaten (geprüft: PNG/JPEG).
		exit;
	}

	/**
	 * REST: Ortsvorschläge.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public function geocode( WP_REST_Request $request ): WP_REST_Response {
		list( $status, $body ) = $this->handle_geocode( (string) $request->get_param( 'q' ), self::client_ip() );
		return self::response( $status, $body );
	}

	/**
	 * REST: Preisspanne.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public function quote( WP_REST_Request $request ): WP_REST_Response {
		$params                = $request->get_json_params();
		list( $status, $body ) = $this->handle_quote( is_array( $params ) ? $params : array(), self::client_ip() );
		return self::response( $status, $body );
	}

	/**
	 * Kern der Ortsvorschläge (ohne WordPress-Objekte, für Tests).
	 *
	 * @param string $query Suchtext.
	 * @param string $ip    IP des Besuchers.
	 *
	 * @return array{0: int, 1: array<string, mixed>} HTTP-Status und Inhalt.
	 */
	public function handle_geocode( string $query, string $ip ): array {
		$limit = $this->limiter->hit( 'geocode', $ip, time() );
		if ( ! $limit['allowed'] ) {
			return self::too_many( $limit['retry_after'] );
		}
		$query = mb_substr( trim( $query ), 0, 100 );
		if ( mb_strlen( $query ) < 3 ) {
			return array( 200, array( 'items' => array() ) );
		}
		try {
			$items = $this->routing->geocoder()->autocomplete( $query );
		} catch ( RoutingException $e ) {
			return array(
				503,
				array(
					'items'   => array(),
					'message' => __( 'Die Ortssuche ist gerade nicht erreichbar. Sie können den Ort auch einfach ausschreiben.', 'ledermair-quote' ),
				),
			);
		}
		return array( 200, array( 'items' => array_map( static fn( $p ) => $p->to_array(), $items ) ) );
	}

	/**
	 * Kern der Preisberechnung (ohne WordPress-Objekte, für Tests).
	 *
	 * @param array<string, mixed> $params Daten aus dem Formular.
	 * @param string               $ip     IP des Besuchers.
	 *
	 * @return array{0: int, 1: array<string, mixed>} HTTP-Status und Inhalt.
	 */
	public function handle_quote( array $params, string $ip ): array {
		$limit = $this->limiter->hit( 'quote', $ip, time() );
		if ( ! $limit['allowed'] ) {
			return self::too_many( $limit['retry_after'] );
		}
		if ( ! $this->routing->is_ready() ) {
			return array(
				503,
				array(
					'status'  => 'error',
					'message' => __( 'Das Sofortangebot ist gerade nicht verfügbar. Bitte rufen Sie uns an oder schreiben Sie uns.', 'ledermair-quote' ),
				),
			);
		}

		$now                      = new DateTimeImmutable( 'now', new DateTimeZone( TripInput::TIMEZONE ) );
		list( $request, $errors ) = QuoteRequest::parse( $params, $now );
		if ( null === $request ) {
			return array( 400, self::error_body( $errors ) );
		}

		try {
			$service = new QuoteService( $this->routing->geocoder(), $this->routing->planner(), $this->pricing->calculator(), new TransientTokenStore() );
			$outcome = $service->quote( $request, $now );
		} catch ( RoutingException $e ) {
			return array(
				503,
				array(
					'status'  => 'error',
					'message' => 'no_route' === $e->getMessage()
						? __( 'Für diese Orte konnten wir keine Busroute berechnen. Bitte prüfen Sie die Orte oder fragen Sie direkt an.', 'ledermair-quote' )
						: __( 'Die Routenberechnung ist gerade nicht erreichbar. Bitte versuchen Sie es in einigen Minuten erneut.', 'ledermair-quote' ),
				),
			);
		}

		if ( array() !== $outcome->errors ) {
			return array( 422, self::error_body( $outcome->errors ) );
		}
		return array( 200, $this->success_body( $outcome, $request ) );
	}

	/**
	 * Antwort bei erfolgreicher Berechnung (ohne Rechenweg und Einzelpreise).
	 *
	 * @param QuoteOutcome $outcome Ergebnis.
	 *
	 * @return array<string, mixed>
	 */
	private function success_body( QuoteOutcome $outcome, ?\Ledermair\Quote\Quote\QuoteRequest $request = null ): array {
		$result = $outcome->result;
		if ( ! $result instanceof QuoteResult ) {
			return array( 'status' => 'error' );
		}
		$public = $result->public_array();

		$body = array(
			'status'      => $public['status'],
			'message'     => implode( ' ', array_map( array( Labels::class, 'reason' ), $public['reasons'] ) ),
			'notice'      => __( 'Unverbindliche Preisspanne inkl. MwSt. – den Endpreis erhalten Sie in unserem Angebot.', 'ledermair-quote' ),
			'quote_token' => $outcome->token,
			'places'      => array_map( static fn( $p ) => $p->label, $outcome->places ),
		);

		if ( null !== $outcome->route ) {
			$markers = array();
			foreach ( $outcome->places as $key => $point ) {
				$markers[] = array(
					'type'  => str_starts_with( $key, 'stop_' ) ? 'stop' : $key,
					'label' => $point->label,
					'lat'   => round( $point->lat, 5 ),
					'lng'   => round( $point->lng, 5 ),
				);
			}
			$body['route'] = array(
				'distance_km' => round( $outcome->route->outbound->km ),
				'duration'    => Labels::duration( $outcome->route->outbound->drive_minutes ),
				'polyline'    => GeoMath::encode_polyline( $outcome->route->geometry ),
				'markers'     => $markers,
				'attribution' => __( '© OpenStreetMap-Mitwirkende', 'ledermair-quote' ),
			);
			// Ab 1.3.0: Fahrplan mit Uhrzeiten an jedem Halt.
			if ( $request ) {
				try {
					$fp = ( new \Ledermair\Quote\Quote\Timetable( $this->pricing->config() ) )->build( $request, $outcome->route, $outcome->places );
					if ( $fp ) {
						$body['timetable'] = $fp;
					}
				} catch ( \Throwable $e ) {
					unset( $e ); // Fahrplan ist eine Zugabe – Preis trotzdem zeigen.
				}
			}
		}

		if ( $result->is_ok() ) {
			$body['range']    = array(
				'low'       => $public['low'],
				'high'      => $public['high'],
				'currency'  => 'EUR',
				'formatted' => self::range_text( $public['low'], $public['high'] ),
			);
			$body['buses']    = array_map( array( $this, 'bus' ), $public['buses'] );
			$body['drivers']  = $public['drivers'];
			$body['upgrades'] = array_map(
				static fn( array $u ) => array(
					'id'              => $u['id'],
					'name'            => $u['name'],
					'seats'           => $u['seats'],
					'extra'           => $u['extra'],
					'extra_formatted' => '+ ' . self::euro( (float) $u['extra'] ),
				),
				$public['upgrades']
			);
		}

		if ( array() !== $outcome->flex ) {
			$weekdays     = Labels::weekdays();
			$body['flex'] = array_map(
				static fn( array $row ) => array(
					'date'      => $row['date'],
					'weekday'   => $weekdays[ (int) $row['weekday'] ] ?? '',
					'offset'    => $row['offset'],
					'status'    => $row['status'],
					'low'       => $row['low'],
					'high'      => $row['high'],
					'formatted' => 'ok' === $row['status'] ? self::range_text( (float) $row['low'], (float) $row['high'] ) : __( 'auf Anfrage', 'ledermair-quote' ),
					'best'      => $row['best'],
				),
				$outcome->flex
			);
		}
		return $body;
	}

	/**
	 * Busklasse für die Anzeige (mit Bild und Sitzplan).
	 *
	 * @param array<string, mixed> $bus Öffentliche Busdaten.
	 *
	 * @return array<string, mixed>
	 */
	private function bus( array $bus ): array {
		$equipment = Labels::equipment();
		$image     = $bus['image_id'] > 0 ? wp_get_attachment_image_url( (int) $bus['image_id'], 'medium_large' ) : false;
		$seatplan  = $bus['seatplan_id'] > 0 ? wp_get_attachment_url( (int) $bus['seatplan_id'] ) : false;
		return array(
			'id'        => $bus['id'],
			'name'      => $bus['name'],
			'seats'     => $bus['seats'],
			'equipment' => array_values(
				array_map(
					static fn( string $key ) => array(
						'key'   => $key,
						'label' => $equipment[ $key ] ?? $key,
					),
					(array) $bus['equipment']
				)
			),
			'image'     => false !== $image ? $image : null,
			'seatplan'  => false !== $seatplan ? $seatplan : null,
		);
	}

	/**
	 * Fehlerantwort mit Meldungen je Feld.
	 *
	 * @param array<string, string> $errors Feld => Schlüssel.
	 *
	 * @return array<string, mixed>
	 */
	private static function error_body( array $errors ): array {
		return array(
			'status'  => 'invalid',
			'message' => __( 'Bitte prüfen Sie die markierten Angaben.', 'ledermair-quote' ),
			'errors'  => array_map( array( Labels::class, 'field_error' ), $errors ),
		);
	}

	/**
	 * Antwort bei zu vielen Anfragen.
	 *
	 * @param int $retry_after Sekunden.
	 *
	 * @return array{0: int, 1: array<string, mixed>}
	 */
	private static function too_many( int $retry_after ): array {
		return array(
			429,
			array(
				'status'      => 'error',
				'message'     => __( 'Zu viele Anfragen in kurzer Zeit. Bitte warten Sie einen Moment.', 'ledermair-quote' ),
				'retry_after' => $retry_after,
			),
		);
	}

	/**
	 * „1.600 – 1.950 €“.
	 *
	 * @param float $low  Von.
	 * @param float $high Bis.
	 */
	private static function range_text( float $low, float $high ): string {
		/* translators: 1: lower price, 2: upper price */
		return sprintf( __( '%1$s – %2$s €', 'ledermair-quote' ), number_format_i18n( $low ), number_format_i18n( $high ) );
	}

	/**
	 * „180 €“.
	 *
	 * @param float $amount Betrag.
	 */
	private static function euro( float $amount ): string {
		/* translators: %s: amount */
		return sprintf( __( '%s €', 'ledermair-quote' ), number_format_i18n( $amount ) );
	}

	/**
	 * WordPress-Antwort mit Kopfzeilen.
	 *
	 * @param int                  $status HTTP-Status.
	 * @param array<string, mixed> $body   Inhalt.
	 */
	private static function response( int $status, array $body ): WP_REST_Response {
		$response = new WP_REST_Response( $body, $status );
		$response->header( 'Cache-Control', 'no-store' );
		if ( isset( $body['retry_after'] ) ) {
			$response->header( 'Retry-After', (string) $body['retry_after'] );
		}
		return $response;
	}

	/**
	 * IP des Besuchers (nur für das Rate-Limit, wird gehasht).
	 */
	private static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}
}
