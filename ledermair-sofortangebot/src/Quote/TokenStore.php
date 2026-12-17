<?php
/**
 * Serverseitige Ablage einer Berechnung.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Quote;

/**
 * Der Browser bekommt nur den Token; die vollständige Rechnung bleibt auf dem Server.
 * Eine spätere Anfrage verweist auf den Token – so kann niemand Preise im Formular manipulieren.
 */
interface TokenStore {

	/**
	 * Daten ablegen.
	 *
	 * @param array<string, mixed> $data Daten.
	 * @param int                  $ttl  Lebensdauer in Sekunden.
	 *
	 * @return string Token (32 Hex-Zeichen).
	 */
	public function save( array $data, int $ttl ): string;

	/**
	 * Daten laden.
	 *
	 * @param string $token Token.
	 *
	 * @return array<string, mixed>|null
	 */
	public function load( string $token ): ?array;

	/**
	 * Daten löschen (nach Verwendung).
	 *
	 * @param string $token Token.
	 */
	public function delete( string $token ): void;
}
