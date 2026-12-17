<?php
/**
 * Prüft und bereinigt die Eingaben der Einstellungsseite.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Admin;

/**
 * Reines PHP (ohne WordPress), damit es mit PHPUnit getestet werden kann.
 *
 * Jeder Reiter schickt nur seine Bereiche. Diese werden komplett ersetzt, alle anderen
 * gespeicherten Bereiche bleiben unverändert. Zahlen dürfen mit Komma eingegeben werden,
 * Tagesangaben als „TT.MM.“ oder „MM-TT“, Lenkzeiten in Stunden.
 */
final class SettingsSanitizer {

	public const TABS = array( 'prices', 'extras', 'availability' );

	public const EQUIPMENT = array( 'wc', 'wifi', 'kitchen', 'tow_hitch', 'wheelchair_lift' );

	public const EXTRAS = array( 'trailer', 'bike_trailer', 'luggage', 'wheelchair' );

	/**
	 * Lenkzeit-Werte, die im Formular in Stunden stehen und in Minuten gespeichert werden.
	 */
	public const DRIVER_HOURS = array( 'max_drive_single', 'max_shift_single', 'max_drive_double', 'max_shift_double', 'break_after' );

	/**
	 * Bereinigt eine Formular-Eingabe.
	 *
	 * @param array<string, mixed> $input   Formulardaten (lmq_pricing[…]) inkl. „_tab“.
	 * @param array<string, mixed> $current Bisher gespeicherte Werte.
	 *
	 * @return array<string, mixed> Neue Werte zum Speichern.
	 */
	public function sanitize( array $input, array $current ): array {
		$tab = (string) ( $input['_tab'] ?? '' );
		if ( ! in_array( $tab, self::TABS, true ) ) {
			return $current;
		}

		$out = $current;
		switch ( $tab ) {
			case 'prices':
				$range              = (array) ( $input['range'] ?? array() );
				$limits             = (array) ( $input['limits'] ?? array() );
				$out['range']       = array(
					'minus'    => self::num( $range['minus'] ?? 0, 0, 50 ),
					'plus'     => self::num( $range['plus'] ?? 0, 0, 100 ),
					'rounding' => (int) self::num( $range['rounding'] ?? 10, 1, 1000 ),
				);
				$out['max_buses']   = (int) self::num( $input['max_buses'] ?? 4, 1, 50 );
				$out['limits']      = array(
					'lead_time_hours' => (int) self::num( $limits['lead_time_hours'] ?? 0, 0, 24 * 365 ),
					'max_distance_km' => (int) self::num( $limits['max_distance_km'] ?? 2500, 1, 20000 ),
				);
				break;

			case 'extras':
				$stops        = (array) ( $input['stops'] ?? array() );
				$out['stops'] = array(
					'boarding' => (int) self::num( $stops['boarding'] ?? 5, 0, 240 ),
					'break'    => (int) self::num( $stops['break'] ?? 45, 0, 240 ),
					'sight'    => (int) self::num( $stops['sight'] ?? 60, 0, 1440 ),
				);
				$extras       = array();
				foreach ( self::EXTRAS as $key ) {
					$row            = (array) ( $input['extras'][ $key ] ?? array() );
					$requires       = (string) ( $row['requires'] ?? '' );
					$extras[ $key ] = array(
						'price_per_day' => self::num( $row['price_per_day'] ?? 0, 0, 10000 ),
						'requires'      => in_array( $requires, self::EQUIPMENT, true ) ? $requires : '',
					);
				}
				$out['extras'] = $extras;
				break;

			case 'availability':
				$a        = (array) ( $input['availability'] ?? array() );
				$calendar = array();
				foreach ( self::rows( $a['calendar'] ?? array() ) as $row ) {
					$from   = self::iso_date( (string) ( $row['from'] ?? '' ) );
					$to     = self::iso_date( (string) ( $row['to'] ?? '' ) ) ?? $from;
					$status = (string) ( $row['status'] ?? '' );
					if ( null === $from || ! in_array( $status, array( 'rental', 'booked_out' ), true ) ) {
						continue;
					}
					$calendar[] = array(
						'from'   => $from,
						'to'     => $to < $from ? $from : $to,
						'status' => $status,
						'note'   => self::text( $row['note'] ?? '' ),
					);
				}
				usort( $calendar, static fn( array $x, array $y ) => strcmp( $x['from'], $y['from'] ) );
				$out['availability'] = array(
					'rental_percent' => self::num( $a['rental_percent'] ?? 0, 0, 200 ),
					'calendar'       => $calendar,
				);
				break;
		}//end switch

		return $out;
	}

	/**
	 * Routing-Einstellungen bereinigen (eigene Option „lmq_routing“).
	 *
	 * @param array<string, mixed> $input   Formulardaten.
	 * @param array<string, mixed> $current Bisher gespeicherte Werte.
	 *
	 * @return array<string, mixed>
	 */
	public function sanitize_routing( array $input, array $current ): array {
		// Ab 1.0 nur noch die Kartenbilder; alte Routing-Werte bleiben unverändert erhalten.
		$tile = trim( (string) ( $input['tile_url'] ?? '' ) );
		return array_merge(
			$current,
			array(
				'tile_url' => \Ledermair\Quote\Maps\TileProxy::is_valid_template( $tile ) ? $tile : '',
			)
		);
	}

	/**
	 * Anfrage-Einstellungen bereinigen (eigene Option „lmq_inquiry“).
	 *
	 * @param array<string, mixed> $input   Formulardaten.
	 * @param array<string, mixed> $current Bisher gespeicherte Werte.
	 *
	 * @return array<string, mixed>
	 */
	public function sanitize_inquiry( array $input, array $current ): array {
		$emails = static function ( mixed $value ): array {
			$out = array();
			foreach ( preg_split( '/[\s,;]+/', is_scalar( $value ) ? (string) $value : '' ) as $email ) {
				if ( false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
					$out[] = strtolower( $email );
				}
			}
			return array_values( array_unique( $out ) );
		};

		$secret = trim( self::text( $input['webhook_secret'] ?? '' ) );
		$key    = trim( self::text( $input['recaptcha_secret'] ?? '' ) );
		$from   = $emails( $input['from_email'] ?? '' );
		$mail   = $emails( $input['company_email'] ?? '' );
		$hook   = trim( (string) ( $input['webhook_url'] ?? '' ) );
		$url    = trim( (string) ( $input['privacy_url'] ?? '' ) );

		// Zentrale E-Mail (Core ab API 5): die E-Mail-Felder stehen nicht im Formular – bisherige Werte behalten.
		if ( ! array_key_exists( 'recipients', $input ) && array_key_exists( 'recipients', $current ) ) {
			$input = array_merge( array_intersect_key( $current, array_flip( array( 'recipients', 'from_name', 'from_email', 'company_phone', 'company_email', 'confirm_customer' ) ) ), $input );
			$from  = $emails( $input['from_email'] ?? '' );
			$mail  = $emails( $input['company_email'] ?? '' );
		}

		return array(
			'recipients'       => implode( ', ', $emails( $input['recipients'] ?? '' ) ),
			'from_name'        => self::text( $input['from_name'] ?? '' ),
			'from_email'       => $from[0] ?? '',
			'company_phone'    => (string) preg_replace( '/[^0-9+\/ ()-]/', '', self::text( $input['company_phone'] ?? '' ) ),
			'company_email'    => $mail[0] ?? '',
			'privacy_url'      => preg_match( '#^https?://\S+$#i', $url ) ? $url : '',
			'confirm_customer' => ! empty( $input['confirm_customer'] ),
			'phone_required'   => ! empty( $input['phone_required'] ),
			'min_seconds'      => (int) self::num( $input['min_seconds'] ?? 5, 0, 120 ),
			'retention_days'   => (int) self::num( $input['retention_days'] ?? 0, 0, 3650 ),
			'captcha'          => 'recaptcha' === ( $input['captcha'] ?? '' ) ? 'recaptcha' : 'none',
			'recaptcha_site'   => (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $input['recaptcha_site'] ?? '' ) ),
			// Leeres Feld = bisheriges Geheimnis behalten (wird nie angezeigt).
			'recaptcha_secret' => '' !== $key ? (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $key ) : (string) ( $current['recaptcha_secret'] ?? '' ),
			'recaptcha_score'  => self::num( $input['recaptcha_score'] ?? 0.5, 0, 1 ),
			'webhook_url'      => preg_match( '#^https://\S+$#i', $hook ) ? $hook : '',
			'webhook_secret'   => '' !== $secret ? $secret : (string) ( $current['webhook_secret'] ?? '' ),
		);
	}

	/**
	 * Nur https-Adressen ohne Query, ohne abschließenden Schrägstrich; sonst leer (= Standard).
	 *
	 * @param mixed $value Eingabe.
	 */
	public static function https_url( mixed $value ): string {
		$value = trim( is_scalar( $value ) ? (string) $value : '' );
		if ( ! preg_match( '#^https://[a-z0-9.-]+(?::\d+)?(/[A-Za-z0-9._~/-]*)?$#i', $value ) ) {
			return '';
		}
		return rtrim( $value, '/' );
	}

	/**
	 * Zahl aus Formulareingabe (Komma oder Punkt, Leerzeichen und € erlaubt), begrenzt auf min–max.
	 *
	 * @param mixed $value Eingabe.
	 * @param float $min   Untergrenze.
	 * @param float $max   Obergrenze.
	 */
	public static function num( mixed $value, float $min, float $max ): float {
		if ( is_int( $value ) || is_float( $value ) ) {
			$number = (float) $value;
		} else {
			$clean = str_replace( array( ' ', '€', "\u{00A0}" ), '', (string) $value );
			if ( str_contains( $clean, ',' ) ) {
				$clean = str_replace( array( '.', ',' ), array( '', '.' ), $clean );
				// 1.234,50 → 1234.50.
			}
			$number = is_numeric( $clean ) ? (float) $clean : 0.0;
		}
		return round( min( $max, max( $min, $number ) ), 4 );
	}

	/**
	 * Datum „JJJJ-MM-TT“ oder „TT.MM.JJJJ“ → „JJJJ-MM-TT“, sonst null.
	 *
	 * @param string $value Eingabe.
	 */
	public static function iso_date( string $value ): ?string {
		$value = trim( $value );
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			list( $year, $month, $day ) = array( (int) $m[1], (int) $m[2], (int) $m[3] );
		} elseif ( preg_match( '/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $value, $m ) ) {
			list( $year, $month, $day ) = array( (int) $m[3], (int) $m[2], (int) $m[1] );
		} else {
			return null;
		}
		return checkdate( $month, $day, $year ) ? sprintf( '%04d-%02d-%02d', $year, $month, $day ) : null;
	}

	/**
	 * Kurzer Text ohne HTML und Steuerzeichen.
	 *
	 * @param mixed $value Eingabe.
	 */
	public static function text( mixed $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( function_exists( 'sanitize_text_field' ) ) {
			return sanitize_text_field( $value );
		}
		$value = (string) preg_replace( '/<[^>]*>/', '', $value );
		$value = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $value );
		return trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
	}

	/**
	 * Schlüssel aus Text, z. B. „Großraum-Bus 60“ → „grossraum-bus-60“.
	 *
	 * @param string $value Text.
	 */
	public static function slug( string $value ): string {
		$value = strtr(
			mb_strtolower( $value ),
			array(
				'ä' => 'ae',
				'ö' => 'oe',
				'ü' => 'ue',
				'ß' => 'ss',
			)
		);
		return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', $value ), '-' );
	}

	/**
	 * Nur Zeilen, die Arrays sind (Wiederholer-Felder), ohne die Vorlagenzeile „__i__“.
	 *
	 * @param mixed $rows Eingabe.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( mixed $rows ): array {
		$out = array();
		foreach ( (array) $rows as $key => $row ) {
			if ( '__i__' !== (string) $key && is_array( $row ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}
}
