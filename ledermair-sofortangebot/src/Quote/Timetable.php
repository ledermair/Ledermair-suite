<?php
/**
 * Fahrplan der Fahrt (ab 1.3.0): Abfahrt, Ankunft und Weiterfahrt an jedem Zwischenziel, am Ziel und auf der Rückfahrt –
 * mit gesetzlichen Lenkpausen.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Quote;

use DateTimeImmutable;
use Ledermair\Quote\Labels;
use Ledermair\Quote\Pricing\PricingConfig;
use Ledermair\Quote\Pricing\RoutePlan;
use Ledermair\Quote\Pricing\Stop;
use Ledermair\Quote\Pricing\StopType;
use Ledermair\Quote\Routing\GeoPoint;

/**
 * Fahrplan berechnen.
 */
final class Timetable {

	/** Zeiten im Fahrplan auf so viele Minuten runden. */
	private const RASTER = 5;

	private int $seit_pause = 0;
	private int $pause_nach;
	private int $pause_dauer;

	/**
	 * Konstruktor.
	 *
	 * @param PricingConfig $config Stopp-Dauern und (ohne Core) Lenkzeit-Regeln.
	 */
	public function __construct( private readonly PricingConfig $config ) {
		$lz                = function_exists( 'ldm_saetze' ) ? (array) ( ldm_saetze()['lenkzeit'] ?? array() ) : array();
		$this->pause_nach  = (int) ( $lz['pause_nach'] ?? $config->driver['break_after'] ?? 270 );
		$this->pause_dauer = (int) ( $lz['pause_dauer'] ?? $config->driver['break_minutes'] ?? 45 );
	}

	/**
	 * Fahrplan.
	 *
	 * @param QuoteRequest             $request Anfrage.
	 * @param RoutePlan                $route   Route mit Teilstrecken.
	 * @param array<string, GeoPoint>  $places  Orte in Fahrtreihenfolge (start, stop_i, destination).
	 * @return array<string, mixed>|null hin/rueck mit Datum und Zeilen; null ohne Teilstrecken.
	 */
	public function build( QuoteRequest $request, RoutePlan $route, array $places ): ?array {
		$seg = $route->segments;
		if ( ! $seg ) {
			return null;
		}
		$trip  = $request->trip;
		$hin   = array();
		$rueck = array();
		foreach ( $request->stops as $i => $s ) {
			$eintrag = array(
				'stop' => $s['stop'],
				'ort'  => isset( $places[ 'stop_' . $i ] ) ? $places[ 'stop_' . $i ]->label : '',
				'hat'  => isset( $places[ 'stop_' . $i ] ),
			);
			if ( Stop::BACK === $s['stop']->direction ) {
				$rueck[] = $eintrag;
			} else {
				$hin[] = $eintrag;
			}
		}
		$n = 0;

		// Hinfahrt.
		$this->seit_pause = 0;
		$t                = $trip->departure();
		$zeilen           = array( $this->zeile( 'start', $places['start']->label, null, $t ) );
		foreach ( $hin as $e ) {
			$this->stopp( $zeilen, $t, $e, $seg, $n );
		}
		$this->fahren( $zeilen, $t, (int) ( $seg[ $n++ ]['minutes'] ?? 0 ) );
		$zeilen[] = $this->zeile( 'ziel', $places['destination']->label, $t, null );
		$ankunft  = $t;
		$out      = array( 'hin' => array( 'datum' => $this->datum( $trip->departure() ), 'zeilen' => $zeilen ) );

		// Rückfahrt.
		$this->seit_pause = 0;
		$t                = $trip->back_date->setTime( intdiv( $trip->back_time, 60 ), $trip->back_time % 60 );
		if ( $t < $ankunft ) {
			$t = $ankunft; // Rückfahrt vor der Ankunft: gleich weiter (der Rechner weist darauf hin)
		}
		$abfahrt = $t;
		$zeilen  = array( $this->zeile( 'start', $places['destination']->label, null, $t ) );
		foreach ( $rueck as $e ) {
			$this->stopp( $zeilen, $t, $e, $seg, $n );
		}
		$this->fahren( $zeilen, $t, (int) ( $seg[ $n ]['minutes'] ?? 0 ) );
		$zeilen[]     = $this->zeile( 'ziel', $places['start']->label, $t, null );
		$out['rueck'] = array( 'datum' => $this->datum( $abfahrt ), 'zeilen' => $zeilen );
		$out['hinweis'] = sprintf(
			/* translators: 1: Minuten Pause, 2: Stunden Lenkzeit */
			__( 'Geplante Zeiten bei normalem Verkehr. Gesetzliche Lenkpausen (%1$d Minuten nach spätestens %2$s Stunden Fahrt) sind eingerechnet. Die genauen Zeiten stimmen wir mit Ihnen ab.', 'ledermair-quote' ),
			$this->pause_dauer,
			rtrim( rtrim( number_format( $this->pause_nach / 60, 1, ',', '' ), '0' ), ',' )
		);
		return $out;
	}

	/**
	 * Zwischenstopp: hinfahren (wenn er einen Ort hat), dann Aufenthalt.
	 *
	 * @param array<int, array<string, string>>                   $zeilen Zeilen.
	 * @param DateTimeImmutable                                   $t      Uhrzeit (wird fortgeschrieben).
	 * @param array{stop: Stop, ort: string, hat: bool}           $e      Stopp.
	 * @param array<int, array{km: float, minutes: int}>          $seg    Teilstrecken.
	 * @param int                                                 $n      Nächste Teilstrecke.
	 */
	private function stopp( array &$zeilen, DateTimeImmutable &$t, array $e, array &$seg, int &$n ): void {
		if ( $e['hat'] ) {
			$this->fahren( $zeilen, $t, (int) ( $seg[ $n++ ]['minutes'] ?? 0 ) );
		} elseif ( isset( $seg[ $n ] ) ) {
			// Stopp ohne Ort (z. B. „Pause“): ungefähr auf halber Strecke zum nächsten Ort.
			$halb                  = intdiv( (int) $seg[ $n ]['minutes'], 2 );
			$seg[ $n ]['minutes'] -= $halb;
			$this->fahren( $zeilen, $t, $halb );
		}
		$dauer = $e['stop']->duration( $this->config->stops );
		$an    = $t;
		$t     = $t->modify( '+' . $dauer . ' minutes' );
		$art   = $e['stop']->type->value;
		$typ   = Labels::stop_types()[ $art ] ?? $art;
		$zeilen[] = $this->zeile( $art, '' !== $e['ort'] ? $e['ort'] : $typ . ' ' . __( 'unterwegs', 'ledermair-quote' ), $an, $dauer > 0 ? $t : null, $typ . ( $dauer > 0 ? ' · ' . Labels::duration( $dauer ) : '' ) );
		if ( $dauer >= $this->pause_dauer || StopType::BREAK === $e['stop']->type ) {
			$this->seit_pause = 0; // längerer Aufenthalt zählt als Lenkpause
		}
	}

	/**
	 * Fahren – mit Lenkpause, sobald die Lenkzeit seit der letzten Pause überschritten würde.
	 *
	 * @param array<int, array<string, string>> $zeilen  Zeilen.
	 * @param DateTimeImmutable                 $t       Uhrzeit.
	 * @param int                               $minuten Fahrzeit.
	 */
	private function fahren( array &$zeilen, DateTimeImmutable &$t, int $minuten ): void {
		while ( $this->pause_nach > 0 && $this->seit_pause + $minuten > $this->pause_nach ) {
			$bis              = $this->pause_nach - $this->seit_pause;
			$t                = $t->modify( '+' . $bis . ' minutes' );
			$minuten         -= $bis;
			$an               = $t;
			$t                = $t->modify( '+' . $this->pause_dauer . ' minutes' );
			$zeilen[]         = $this->zeile( 'lenkpause', __( 'Lenkpause unterwegs', 'ledermair-quote' ), $an, $t, __( 'gesetzliche Pause', 'ledermair-quote' ) . ' · ' . Labels::duration( $this->pause_dauer ) );
			$this->seit_pause = 0;
		}
		$t                 = $t->modify( '+' . $minuten . ' minutes' );
		$this->seit_pause += $minuten;
	}

	/**
	 * Eine Zeile.
	 *
	 * @param string                 $art     start, ziel, boarding, break, sight, lenkpause.
	 * @param string                 $ort     Ort bzw. Bezeichnung.
	 * @param DateTimeImmutable|null $an      Ankunft.
	 * @param DateTimeImmutable|null $ab      Abfahrt.
	 * @param string                 $hinweis Zusatz.
	 * @return array<string, string>
	 */
	private function zeile( string $art, string $ort, ?DateTimeImmutable $an, ?DateTimeImmutable $ab, string $hinweis = '' ): array {
		return array(
			'art'     => $art,
			'ort'     => $ort,
			'an'      => $an ? $this->zeit( $an ) : '',
			'ab'      => $ab ? $this->zeit( $ab ) : '',
			'tag'     => $an ? $this->kurzdatum( $an ) : ( $ab ? $this->kurzdatum( $ab ) : '' ),
			'hinweis' => $hinweis,
		);
	}

	/**
	 * Uhrzeit, auf das Raster gerundet.
	 *
	 * @param DateTimeImmutable $t Zeit.
	 */
	private function zeit( DateTimeImmutable $t ): string {
		$min = (int) $t->format( 'H' ) * 60 + (int) $t->format( 'i' );
		$min = (int) ( round( $min / self::RASTER ) * self::RASTER ) % 1440;
		return sprintf( '%02d:%02d', intdiv( $min, 60 ), $min % 60 );
	}

	/**
	 * Datum für die Überschrift, z. B. „Montag, 15.03.2027“.
	 *
	 * @param DateTimeImmutable $t Zeit.
	 */
	private function datum( DateTimeImmutable $t ): string {
		return ( Labels::weekdays()[ (int) $t->format( 'N' ) ] ?? '' ) . ', ' . $t->format( 'd.m.Y' );
	}

	/**
	 * Datum je Zeile (für Fahrten über Mitternacht).
	 *
	 * @param DateTimeImmutable $t Zeit.
	 */
	private function kurzdatum( DateTimeImmutable $t ): string {
		return $t->format( 'd.m.' );
	}
}
