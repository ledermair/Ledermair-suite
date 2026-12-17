<?php
/**
 * Schnittstelle für Verfügbarkeit.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Availability;

use DateTimeInterface;

/**
 * Heute: Admin-Kalender. Später: live aus Kuschick BusPro.net.
 */
interface AvailabilityProvider {

	/**
	 * Verfügbarkeit an einem Tag für eine bestimmte Anzahl Busse.
	 *
	 * @param DateTimeInterface $date  Tag.
	 * @param int               $buses Anzahl benötigter Busse.
	 */
	public function status( DateTimeInterface $date, int $buses ): AvailabilityStatus;
}
