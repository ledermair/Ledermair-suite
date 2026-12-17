<?php
/**
 * Inhalt und Signatur der Webhook-Nachricht.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Integrations;

/**
 * JSON für CRM/Disposition (z. B. Kuschick BusPro.net). Server-zu-Server, daher inklusive Rechenweg.
 *
 * Signatur im Kopf „X-Ledermair-Signature: sha256=<HMAC des Inhalts mit dem Geheimnis>“.
 * Der Empfänger rechnet die HMAC nach und verwirft Nachrichten mit falscher Signatur.
 */
final class WebhookPayload {

	public const VERSION = 1;

	/**
	 * Nachricht für eine neue Anfrage.
	 *
	 * @param int                  $id      Nummer der Anfrage.
	 * @param array<string, mixed> $record  Gespeicherte Daten (contact, request, places, result, consent, created).
	 * @param string               $site    Website-Adresse.
	 *
	 * @return array<string, mixed>
	 */
	public static function inquiry_created( int $id, array $record, string $site ): array {
		$result = (array) ( $record['result'] ?? array() );
		return array(
			'event'      => 'inquiry.created',
			'version'    => self::VERSION,
			'id'         => $id,
			'created_at' => gmdate( 'c', (int) ( $record['created'] ?? time() ) ),
			'site'       => $site,
			'customer'   => (array) ( $record['contact'] ?? array() ),
			'trip'       => (array) ( $record['request'] ?? array() ),
			'places'     => (array) ( $record['places'] ?? array() ),
			'quote'      => array(
				'status'   => $result['status'] ?? '',
				'range'    => array(
					'low'  => $result['low'] ?? 0,
					'high' => $result['high'] ?? 0,
				),
				'net'      => $result['net'] ?? 0,
				'vat'      => $result['vat'] ?? 0,
				'gross'    => $result['gross'] ?? 0,
				'scenario' => $result['scenario'] ?? null,
				'buses'    => $result['buses'] ?? array(),
				'warnings' => $result['warnings'] ?? array(),
			),
			'consent'    => (array) ( $record['consent'] ?? array() ),
		);
	}

	/**
	 * Signatur des Inhalts.
	 *
	 * @param string $body   JSON-Text.
	 * @param string $secret Geheimnis.
	 */
	public static function sign( string $body, string $secret ): string {
		return 'sha256=' . hash_hmac( 'sha256', $body, $secret );
	}

	/**
	 * Signatur prüfen (für Empfänger und Tests).
	 *
	 * @param string $body      JSON-Text.
	 * @param string $signature Signatur aus dem Kopf.
	 * @param string $secret    Geheimnis.
	 */
	public static function verify( string $body, string $signature, string $secret ): bool {
		return hash_equals( self::sign( $body, $secret ), $signature );
	}
}
