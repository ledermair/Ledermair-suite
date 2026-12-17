<?php
/**
 * Standard: immer verfügbar.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Availability;

use DateTimeInterface;

/**
 * Wird verwendet, solange kein Kalender bzw. keine Kuschick-Anbindung aktiv ist.
 */
final class AlwaysAvailable implements AvailabilityProvider {

	/**
	 * Immer „eigener Bus frei“.
	 *
	 * @param DateTimeInterface $date  Tag.
	 * @param int               $buses Anzahl Busse.
	 */
	public function status( DateTimeInterface $date, int $buses ): AvailabilityStatus {
		return AvailabilityStatus::OWN_FREE;
	}
}
