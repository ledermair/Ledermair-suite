<?php
/**
 * Arten von Zwischenstopps.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

/**
 * Zustieg (kurz), Pause (zählt als Fahrerpause), Sehenswürdigkeit (Dauer vom Kunden).
 */
enum StopType: string {
	case BOARDING = 'boarding';
	case BREAK    = 'break';
	case SIGHT    = 'sight';
}
