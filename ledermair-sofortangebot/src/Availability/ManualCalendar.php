<?php
/**
 * Verfügbarkeit aus dem Admin-Kalender.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Availability;

use DateTimeInterface;

/**
 * Im Admin werden Zeiträume als „nur Anmietung“ oder „ausgebucht“ markiert.
 * Alle anderen Tage gelten als „eigener Bus frei“. Wird später durch Kuschick ersetzt.
 */
final class ManualCalendar implements AvailabilityProvider {

	/**
	 * Geprüfte Einträge.
	 *
	 * @var array<int, array{from: string, to: string, status: AvailabilityStatus}>
	 */
	private array $entries = array();

	/**
	 * Konstruktor.
	 *
	 * @param array<int, array<string, mixed>> $rows Einträge mit from, to (Y-m-d) und status (rental|booked_out).
	 */
	public function __construct( array $rows ) {
		foreach ( $rows as $row ) {
			$from   = (string) ( $row['from'] ?? '' );
			$to     = (string) ( $row['to'] ?? '' );
			$status = AvailabilityStatus::tryFrom( (string) ( $row['status'] ?? '' ) );
			if ( null === $status || ! self::is_date( $from ) ) {
				continue;
			}
			if ( ! self::is_date( $to ) || $to < $from ) {
				$to = $from;
			}
			$this->entries[] = array(
				'from'   => $from,
				'to'     => $to,
				'status' => $status,
			);
		}
	}

	/**
	 * Verfügbarkeit an einem Tag – der strengste passende Eintrag zählt.
	 *
	 * @param DateTimeInterface $date  Tag.
	 * @param int               $buses Anzahl Busse (im manuellen Kalender ohne Bedeutung).
	 */
	public function status( DateTimeInterface $date, int $buses ): AvailabilityStatus {
		$day    = $date->format( 'Y-m-d' );
		$result = AvailabilityStatus::OWN_FREE;
		foreach ( $this->entries as $entry ) {
			if ( $day >= $entry['from'] && $day <= $entry['to'] && $entry['status']->severity() > $result->severity() ) {
				$result = $entry['status'];
			}
		}
		return $result;
	}

	/**
	 * Prüft das Format Y-m-d.
	 *
	 * @param string $value Datum.
	 */
	private static function is_date( string $value ): bool {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}
}
