<?php
/**
 * Token-Ablage in WordPress-Transients.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Quote;

/**
 * Speichert Berechnungen für kurze Zeit (Standard 60 Minuten).
 */
final class TransientTokenStore implements TokenStore {

	/**
	 * Daten ablegen.
	 *
	 * @param array<string, mixed> $data Daten.
	 * @param int                  $ttl  Lebensdauer.
	 */
	public function save( array $data, int $ttl ): string {
		$token = bin2hex( random_bytes( 16 ) );
		set_transient( 'lmq_q_' . $token, $data, $ttl );
		return $token;
	}

	/**
	 * Daten laden.
	 *
	 * @param string $token Token.
	 *
	 * @return array<string, mixed>|null
	 */
	public function load( string $token ): ?array {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return null;
		}
		$data = get_transient( 'lmq_q_' . $token );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Daten löschen.
	 *
	 * @param string $token Token.
	 */
	public function delete( string $token ): void {
		if ( preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			delete_transient( 'lmq_q_' . $token );
		}
	}
}
