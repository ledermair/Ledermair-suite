<?php
/**
 * Ein Saisonzeitraum mit Aufschlag.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

use DateTimeInterface;

/**
 * Saison, wiederkehrend jedes Jahr (MM-TT bis MM-TT, auch über den Jahreswechsel).
 */
final class Season {

	/**
	 * Konstruktor.
	 *
	 * @param string $name    Name, z. B. „Frühsommer“.
	 * @param string $from    Beginn im Format MM-TT.
	 * @param string $to      Ende im Format MM-TT (einschließlich).
	 * @param float  $percent Aufschlag in Prozent.
	 *
	 * @throws \InvalidArgumentException Bei ungültigem Datum.
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $from,
		public readonly string $to,
		public readonly float $percent
	) {
		foreach ( array( $from, $to ) as $value ) {
			if ( ! preg_match( '/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $value ) ) {
				throw new \InvalidArgumentException( 'Season: Datum im Format MM-TT erwartet.' );
			}
		}
	}

	/**
	 * Liegt der Tag in der Saison?
	 *
	 * @param DateTimeInterface $date Tag.
	 */
	public function contains( DateTimeInterface $date ): bool {
		$day = $date->format( 'm-d' );
		if ( $this->from <= $this->to ) {
			return $day >= $this->from && $day <= $this->to;
		}
		// Über den Jahreswechsel, z. B. 12-20 bis 01-06.
		return $day >= $this->from || $day <= $this->to;
	}
}
