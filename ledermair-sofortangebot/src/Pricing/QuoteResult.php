<?php
/**
 * Ergebnis einer Preisberechnung.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

/**
 * Enthält Spanne, Summen, Rechenweg je Bus, Ablauf und Upgrade-Möglichkeiten.
 *
 * Achtung: to_array() enthält den vollständigen Rechenweg und ist NUR für intern
 * (Speicherung, Mail an Ledermair). Für den Browser gibt es public_array().
 */
final class QuoteResult {

	/**
	 * Konstruktor.
	 *
	 * @param QuoteStatus                      $status    Status.
	 * @param array<int, string>               $reasons   Gründe bei ON_REQUEST/INVALID.
	 * @param array<int, BusQuote>             $buses     Preis je Bus.
	 * @param Scenario|null                    $scenario  Gewählter Ablauf.
	 * @param float                            $surcharge_percent Zuschlag in Prozent.
	 * @param float                            $net       Netto.
	 * @param float                            $vat       MwSt.
	 * @param float                            $gross     Brutto.
	 * @param float                            $low       Spanne von (brutto, gerundet).
	 * @param float                            $high      Spanne bis (brutto, gerundet).
	 * @param array<int, array<string, mixed>> $upgrades  Größere Busse mit Aufpreis.
	 * @param array<int, string>               $warnings  Interne Hinweise.
	 * @param array<int, array<string, mixed>> $alternatives Verworfene Abläufe (für den Rechenweg).
	 */
	public function __construct(
		public readonly QuoteStatus $status,
		public readonly array $reasons = array(),
		public readonly array $buses = array(),
		public readonly ?Scenario $scenario = null,
		public readonly float $surcharge_percent = 0.0,
		public readonly float $net = 0.0,
		public readonly float $vat = 0.0,
		public readonly float $gross = 0.0,
		public readonly float $low = 0.0,
		public readonly float $high = 0.0,
		public readonly array $upgrades = array(),
		public readonly array $warnings = array(),
		public readonly array $alternatives = array()
	) {
	}

	/**
	 * Keine Spanne, nur Anfrage möglich.
	 *
	 * @param string $reason Grund.
	 */
	public static function on_request( string $reason ): self {
		return new self( QuoteStatus::ON_REQUEST, array( $reason ) );
	}

	/**
	 * Eingabe ungültig.
	 *
	 * @param string $reason Grund.
	 */
	public static function invalid( string $reason ): self {
		return new self( QuoteStatus::INVALID, array( $reason ) );
	}

	/**
	 * Gibt es eine Spanne?
	 */
	public function is_ok(): bool {
		return QuoteStatus::OK === $this->status;
	}

	/**
	 * Gleiches Ergebnis mit Upgrade-Liste.
	 *
	 * @param array<int, array<string, mixed>> $upgrades Upgrades.
	 */
	public function with_upgrades( array $upgrades ): self {
		return new self(
			$this->status,
			$this->reasons,
			$this->buses,
			$this->scenario,
			$this->surcharge_percent,
			$this->net,
			$this->vat,
			$this->gross,
			$this->low,
			$this->high,
			$upgrades,
			$this->warnings,
			$this->alternatives
		);
	}

	/**
	 * Was der Browser sehen darf: Spanne, Busse (ohne Preise), Upgrades – kein Rechenweg.
	 *
	 * @return array<string, mixed>
	 */
	public function public_array(): array {
		return array(
			'status'   => $this->status->value,
			'reasons'  => $this->reasons,
			'low'      => $this->low,
			'high'     => $this->high,
			'buses'    => array_map( static fn( BusQuote $q ) => $q->bus->public_data(), $this->buses ),
			'drivers'  => $this->scenario?->drivers() ?? 0,
			'upgrades' => $this->upgrades,
		);
	}

	/**
	 * Vollständig, nur für intern.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'status'            => $this->status->value,
			'reasons'           => $this->reasons,
			'scenario'          => $this->scenario?->to_array(),
			'surcharge_percent' => $this->surcharge_percent,
			'buses'             => array_map( static fn( BusQuote $q ) => $q->to_array(), $this->buses ),
			'net'               => $this->net,
			'vat'               => $this->vat,
			'gross'             => $this->gross,
			'low'               => $this->low,
			'high'              => $this->high,
			'upgrades'          => $this->upgrades,
			'warnings'          => $this->warnings,
			'alternatives'      => $this->alternatives,
		);
	}
}
