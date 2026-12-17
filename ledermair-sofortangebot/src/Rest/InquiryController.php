<?php
/**
 * REST: verbindliche Anfrage.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Rest;

use Ledermair\Quote\Inquiry\InquiryRequest;
use Ledermair\Quote\Inquiry\InquiryService;
use Ledermair\Quote\Labels;
use Ledermair\Quote\Security\CaptchaVerifier;
use Ledermair\Quote\Security\RateLimiter;
use Ledermair\Quote\Settings\InquirySettings;
use WP_REST_Request;
use WP_REST_Response;

/**
 * POST /wp-json/ledermair/v1/inquiry
 *
 * Schutz: Rate-Limit (5/Stunde), Honeypot, Mindestzeit seit der Berechnung, optional reCAPTCHA.
 * Preise kommen ausschließlich aus der serverseitig abgelegten Berechnung (quote_token).
 */
final class InquiryController {

	/**
	 * Konstruktor.
	 *
	 * @param InquiryService  $service  Ablauf.
	 * @param InquirySettings $settings Einstellungen.
	 * @param CaptchaVerifier $captcha  Captcha.
	 * @param RateLimiter     $limiter  Rate-Limit.
	 */
	public function __construct(
		private readonly InquiryService $service,
		private readonly InquirySettings $settings,
		private readonly CaptchaVerifier $captcha,
		private readonly RateLimiter $limiter
	) {
	}

	/**
	 * Route registrieren.
	 */
	public function routes(): void {
		register_rest_route(
			QuoteController::NAMESPACE,
			'/inquiry',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'inquiry' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * REST: Anfrage.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public function inquiry( WP_REST_Request $request ): WP_REST_Response {
		$params                = $request->get_json_params();
		list( $status, $body ) = $this->handle( is_array( $params ) ? $params : array(), self::client_ip() );
		$response              = new WP_REST_Response( $body, $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Kern (ohne WordPress-Objekte, für Tests).
	 *
	 * @param array<string, mixed> $params Daten.
	 * @param string               $ip     IP.
	 *
	 * @return array{0: int, 1: array<string, mixed>}
	 */
	public function handle( array $params, string $ip ): array {
		$limit = $this->limiter->hit( 'inquiry', $ip, time() );
		if ( ! $limit['allowed'] ) {
			return array(
				429,
				array(
					'status'  => 'error',
					'message' => __( 'Zu viele Anfragen in kurzer Zeit. Bitte versuchen Sie es später erneut oder rufen Sie uns an.', 'ledermair-quote' ),
				),
			);
		}

		if ( ! $this->captcha->verify( is_scalar( $params['captcha'] ?? '' ) ? (string) ( $params['captcha'] ?? '' ) : '', $ip ) ) {
			return array(
				400,
				array(
					'status'  => 'invalid',
					'message' => __( 'Die Spamschutz-Prüfung ist fehlgeschlagen. Bitte versuchen Sie es noch einmal.', 'ledermair-quote' ),
				),
			);
		}

		list( $request, $errors, $spam ) = InquiryRequest::parse( $params, ! empty( $this->settings->all()['phone_required'] ) );
		if ( $spam ) {
			return array( 200, self::thanks( 0 ) );
		}
		if ( null === $request ) {
			return array(
				400,
				array(
					'status'  => 'invalid',
					'message' => __( 'Bitte prüfen Sie die markierten Angaben.', 'ledermair-quote' ),
					'errors'  => array_map( array( Labels::class, 'field_error' ), $errors ),
				),
			);
		}

		$result = $this->service->submit( $request, time() );
		switch ( $result['status'] ) {
			case 'ok':
				return array( 200, self::thanks( $result['id'] ) );
			case 'too_fast':
				return array(
					400,
					array(
						'status'  => 'invalid',
						'message' => __( 'Das ging sehr schnell – bitte prüfen Sie Ihre Angaben und senden Sie die Anfrage noch einmal ab.', 'ledermair-quote' ),
					),
				);
			case 'expired':
				return array(
					410,
					array(
						'status'  => 'expired',
						'message' => __( 'Ihre Berechnung ist abgelaufen (älter als 60 Minuten). Bitte berechnen Sie den Preis neu und senden Sie dann die Anfrage.', 'ledermair-quote' ),
					),
				);
			default:
				return array(
					500,
					array(
						'status'  => 'error',
						'message' => __( 'Die Anfrage konnte nicht gespeichert werden. Bitte rufen Sie uns an oder schreiben Sie uns eine E-Mail.', 'ledermair-quote' ),
					),
				);
		}//end switch
	}

	/**
	 * Erfolgsantwort.
	 *
	 * @param int $id Nummer (0 bei Spam – sieht für Bots gleich aus).
	 *
	 * @return array<string, mixed>
	 */
	private static function thanks( int $id ): array {
		return array(
			'status'  => 'ok',
			'id'      => $id,
			'title'   => __( 'Vielen Dank für Ihre Anfrage!', 'ledermair-quote' ),
			'message' => $id > 0
				/* translators: %d: number of inquiry */
				? sprintf( __( 'Ihre Anfrage Nr. %d ist bei uns eingegangen. Sie erhalten in Kürze eine Bestätigung per E-Mail. Wir melden uns so rasch wie möglich mit einem verbindlichen Angebot.', 'ledermair-quote' ), $id )
				: __( 'Ihre Anfrage ist bei uns eingegangen. Wir melden uns so rasch wie möglich mit einem verbindlichen Angebot.', 'ledermair-quote' ),
		);
	}

	/**
	 * IP des Besuchers.
	 */
	private static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}
}
