<?php
/**
 * Status einer Preisberechnung.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

/**
 * OK = Spanne anzeigen · ON_REQUEST = keine Spanne, nur Anfrage · INVALID = Eingabe korrigieren.
 */
enum QuoteStatus: string {
	case OK         = 'ok';
	case ON_REQUEST = 'on_request';
	case INVALID    = 'invalid';
}
