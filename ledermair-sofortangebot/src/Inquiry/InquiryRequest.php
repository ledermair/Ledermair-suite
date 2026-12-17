<?php
/**
 * Prüft die verbindliche Anfrage.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Inquiry;

/**
 * Reines PHP: Kontaktdaten, Einwilligung, Token und Spam-Merkmale prüfen.
 */
final class InquiryRequest {

	/**
	 * Konstruktor – bitte parse() verwenden.
	 *
	 * @param string       $token   Token der Berechnung.
	 * @param ContactInput $contact Kontaktdaten.
	 */
	private function __construct(
		public readonly string $token,
		public readonly ContactInput $contact
	) {
	}

	/**
	 * Daten prüfen.
	 *
	 * Ergebnis: [Anfrage|null, Feldfehler, Spam?]. Bei Spam wird nichts gespeichert, der Absender
	 * bekommt aber dieselbe Erfolgsmeldung (Bots sollen nicht lernen, was sie verraten hat).
	 *
	 * @param array<string, mixed> $data           Rohdaten.
	 * @param bool                 $phone_required Telefon ist Pflichtfeld.
	 *
	 * @return array{0: ?InquiryRequest, 1: array<string, string>, 2: bool}
	 */
	public static function parse( array $data, bool $phone_required = true ): array {
		// Honeypot: unsichtbares Feld, das nur Bots ausfüllen.
		if ( '' !== trim( (string) ( is_scalar( $data['website'] ?? '' ) ? $data['website'] ?? '' : 'x' ) ) ) {
			return array( null, array(), true );
		}

		$errors = array();
		$token  = (string) ( $data['token'] ?? '' );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			$errors['token'] = 'invalid_token';
		}

		$name = self::text( $data['name'] ?? '', 100 );
		if ( mb_strlen( $name ) < 2 ) {
			$errors['name'] = 'required';
		}

		$email = strtolower( trim( is_scalar( $data['email'] ?? '' ) ? (string) $data['email'] : '' ) );
		if ( '' === $email ) {
			$errors['email'] = 'required';
		} elseif ( strlen( $email ) > 190 || false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			$errors['email'] = 'invalid_email';
		}

		$phone  = (string) preg_replace( '/[^0-9+\/ ()-]/', '', self::text( $data['phone'] ?? '', 40 ) );
		$digits = strlen( (string) preg_replace( '/\D/', '', $phone ) );
		if ( '' === $phone && $phone_required ) {
			$errors['phone'] = 'required';
		} elseif ( '' !== $phone && ( $digits < 6 || $digits > 20 ) ) {
			$errors['phone'] = 'invalid_phone';
		}

		if ( true !== filter_var( $data['privacy'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) {
			$errors['privacy'] = 'consent_required';
		}

		if ( array() !== $errors ) {
			return array( null, $errors, false );
		}

		return array(
			new self(
				$token,
				new ContactInput(
					$name,
					self::text( $data['organization'] ?? '', 150 ),
					$email,
					trim( $phone ),
					self::text( $data['message'] ?? '', 2000, true )
				)
			),
			array(),
			false,
		);
	}

	/**
	 * Text ohne HTML/Steuerzeichen, gekürzt.
	 *
	 * @param mixed $value     Eingabe.
	 * @param int   $max       Höchstlänge.
	 * @param bool  $multiline Zeilenumbrüche erlauben.
	 */
	private static function text( mixed $value, int $max, bool $multiline = false ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		$value = (string) preg_replace( '/<[^>]*>/', '', $value );
		if ( $multiline ) {
			$value = (string) preg_replace( "/\r\n?/", "\n", $value );
			$value = (string) preg_replace( '/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $value );
			$value = (string) preg_replace( "/\n{3,}/", "\n\n", $value );
		} else {
			$value = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $value );
			$value = (string) preg_replace( '/\s+/u', ' ', $value );
		}
		return mb_substr( trim( $value ), 0, $max );
	}
}
