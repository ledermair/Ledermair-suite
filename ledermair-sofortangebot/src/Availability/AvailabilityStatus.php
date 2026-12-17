<?php
/**
 * Verfügbarkeit eines Busses an einem Tag.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Availability;

/**
 * Eigener Bus frei / nur Fremdanmietung (Aufschlag) / ausgebucht (nur Anfrage).
 */
enum AvailabilityStatus: string {
	case OWN_FREE   = 'own_free';
	case RENTAL     = 'rental';
	case BOOKED_OUT = 'booked_out';

	/**
	 * Rangfolge: je höher, desto schlechter.
	 */
	public function severity(): int {
		// Fehlalarm von PHPCompatibility: in Enum-Methoden ist $this erlaubt (PHP 8.1).
		return match ( $this ) { // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext
			self::OWN_FREE   => 0,
			self::RENTAL     => 1,
			self::BOOKED_OUT => 2,
		};
	}
}
