<?php
/**
 * Ein Zwischenstopp.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Pricing;

/**
 * Zwischenstopp auf der Hin- oder Rückfahrt.
 */
final class Stop {

	public const OUT  = 'out';
	public const BACK = 'back';

	/**
	 * Konstruktor.
	 *
	 * @param StopType $type      Art des Stopps.
	 * @param string   $direction Stop::OUT oder Stop::BACK.
	 * @param int|null $minutes   Dauer in Minuten; null = Standardwert aus den Einstellungen.
	 * @param string   $label     Ortsname (nur für Anzeige und Rechenweg).
	 *
	 * @throws \InvalidArgumentException Bei ungültiger Richtung oder Dauer.
	 */
	public function __construct(
		public readonly StopType $type,
		public readonly string $direction = self::OUT,
		public readonly ?int $minutes = null,
		public readonly string $label = ''
	) {
		if ( ! in_array( $direction, array( self::OUT, self::BACK ), true ) ) {
			throw new \InvalidArgumentException( 'Stop: ungültige Richtung.' );
		}
		if ( null !== $minutes && ( $minutes < 0 || $minutes > 1440 ) ) {
			throw new \InvalidArgumentException( 'Stop: ungültige Dauer.' );
		}
	}

	/**
	 * Dauer in Minuten; Zustieg und Pause immer nach Einstellung, Sehenswürdigkeit nach Kundenangabe.
	 *
	 * @param array<string, int> $defaults Standarddauern je Typ.
	 */
	public function duration( array $defaults ): int {
		if ( StopType::SIGHT === $this->type && null !== $this->minutes ) {
			return $this->minutes;
		}
		return (int) ( $defaults[ $this->type->value ] ?? 0 );
	}

	/**
	 * Erstellt einen Stopp aus einem Array.
	 *
	 * @param array<string, mixed> $data Daten mit type, direction, minutes, label.
	 */
	public static function from_array( array $data ): self {
		return new self(
			StopType::from( (string) ( $data['type'] ?? '' ) ),
			(string) ( $data['direction'] ?? self::OUT ),
			isset( $data['minutes'] ) ? (int) $data['minutes'] : null,
			(string) ( $data['label'] ?? '' )
		);
	}

	/**
	 * Für Speicherung.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'type'      => $this->type->value,
			'direction' => $this->direction,
			'minutes'   => $this->minutes,
			'label'     => $this->label,
		);
	}
}
