<?php
/**
 * Darstellung einer Anfrage (Admin und E-Mail).
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Inquiry;

use Ledermair\Quote\Labels;
use Ledermair\Quote\Pricing\BreakdownLine;

/**
 * Baut maskierte (escaped) HTML-Tabellen und Textzeilen aus den gespeicherten Daten.
 */
final class InquiryView {

	/**
	 * Datum Y-m-d + Uhrzeit → „Mi., 09.06.2027, 07:00“.
	 *
	 * @param string $date Datum.
	 * @param string $time Uhrzeit.
	 */
	public static function when( string $date, string $time = '' ): string {
		$ts = strtotime( $date . ' 12:00' );
		if ( false === $ts ) {
			return $date;
		}
		return trim( wp_date( 'D, d.m.Y', $ts ) . ( '' !== $time ? ', ' . $time : '' ) );
	}

	/**
	 * Route in Fahrtreihenfolge.
	 *
	 * @param array<string, mixed> $record Daten.
	 */
	public static function route( array $record ): string {
		$labels = array();
		foreach ( (array) ( $record['places'] ?? array() ) as $place ) {
			$labels[] = (string) ( $place['label'] ?? '' );
		}
		return implode( ' → ', array_filter( $labels ) );
	}

	/**
	 * Kontaktdaten als Zeilen [Beschriftung, Wert].
	 *
	 * @param array<string, mixed> $record Daten.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function contact_rows( array $record ): array {
		$c    = (array) ( $record['contact'] ?? array() );
		$rows = array(
			array( __( 'Name', 'ledermair-quote' ), (string) ( $c['name'] ?? '' ) ),
			array( __( 'Verein / Firma', 'ledermair-quote' ), (string) ( $c['organization'] ?? '' ) ),
			array( __( 'E-Mail', 'ledermair-quote' ), (string) ( $c['email'] ?? '' ) ),
			array( __( 'Telefon', 'ledermair-quote' ), (string) ( $c['phone'] ?? '' ) ),
		);
		if ( '' !== (string) ( $c['message'] ?? '' ) ) {
			$rows[] = array( __( 'Nachricht', 'ledermair-quote' ), (string) $c['message'] );
		}
		return array_values( array_filter( $rows, static fn( array $r ) => '' !== $r[1] ) );
	}

	/**
	 * Fahrt als Zeilen [Beschriftung, Wert].
	 *
	 * @param array<string, mixed> $record Daten.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function trip_rows( array $record ): array {
		$req  = (array) ( $record['request'] ?? array() );
		$trip = (array) ( $req['trip'] ?? array() );
		$rows = array(
			array( __( 'Route', 'ledermair-quote' ), self::route( $record ) ),
			array( __( 'Abfahrt', 'ledermair-quote' ), self::when( (string) ( $trip['out_date'] ?? '' ), (string) ( $trip['out_time'] ?? '' ) ) ),
			array( __( 'Rückfahrt ab Ziel', 'ledermair-quote' ), self::when( (string) ( $trip['back_date'] ?? '' ), (string) ( $trip['back_time'] ?? '' ) ) ),
			array( __( 'Personen', 'ledermair-quote' ), (string) (int) ( $trip['persons'] ?? 0 ) ),
		);

		$types = Labels::stop_types();
		$stops = array();
		foreach ( (array) ( $req['stops'] ?? array() ) as $stop ) {
			$text = ( $types[ $stop['type'] ?? '' ] ?? '' ) . ' ' . ( 'back' === ( $stop['direction'] ?? '' ) ? __( '(Rückfahrt)', 'ledermair-quote' ) : __( '(Hinfahrt)', 'ledermair-quote' ) );
			if ( ! empty( $stop['place']['label'] ) ) {
				$text .= ': ' . $stop['place']['label'];
			}
			if ( 'sight' === ( $stop['type'] ?? '' ) && null !== ( $stop['minutes'] ?? null ) ) {
				/* translators: %d: minutes */
				$text .= ', ' . sprintf( __( '%d Min.', 'ledermair-quote' ), (int) $stop['minutes'] );
			}
			$stops[] = $text;
		}
		if ( array() !== $stops ) {
			$rows[] = array( __( 'Zwischenstopps', 'ledermair-quote' ), implode( "\n", $stops ) );
		}

		$wishes = Labels::wishes();
		$chosen = array_map( static fn( $w ) => $wishes[ $w ] ?? (string) $w, (array) ( $trip['wishes'] ?? array() ) );
		if ( array() !== $chosen ) {
			$rows[] = array( __( 'Wünsche', 'ledermair-quote' ), implode( ', ', $chosen ) );
		}
		if ( ( $trip['back_date'] ?? '' ) !== ( $trip['out_date'] ?? '' ) ) {
			$rows[] = array( __( 'Bus vor Ort benötigt', 'ledermair-quote' ), ! empty( $trip['bus_needed_on_site'] ) ? __( 'ja', 'ledermair-quote' ) : __( 'nein', 'ledermair-quote' ) );
		}
		if ( ! empty( $trip['chosen_class'] ) ) {
			$rows[] = array( __( 'Gewählte Busklasse', 'ledermair-quote' ), (string) $trip['chosen_class'] );
		}
		if ( ! empty( $req['flexible'] ) ) {
			$rows[] = array( __( 'Flexibel (±3 Tage)', 'ledermair-quote' ), __( 'ja', 'ledermair-quote' ) );
		}
		return $rows;
	}

	/**
	 * Preisspanne als Text.
	 *
	 * @param array<string, mixed> $record Daten.
	 */
	public static function range( array $record ): string {
		$result = (array) ( $record['result'] ?? array() );
		if ( 'ok' !== ( $result['status'] ?? '' ) ) {
			return implode( ' ', array_map( array( Labels::class, 'reason' ), (array) ( $result['reasons'] ?? array() ) ) );
		}
		/* translators: 1: lower price, 2: upper price */
		return sprintf( __( '%1$s – %2$s €', 'ledermair-quote' ), number_format_i18n( (float) $result['low'] ), number_format_i18n( (float) $result['high'] ) );
	}

	/**
	 * Busse als Text („Reisebus (50 Plätze)“).
	 *
	 * @param array<string, mixed> $record Daten.
	 */
	public static function buses( array $record ): string {
		$names = array();
		foreach ( (array) ( $record['result']['buses'] ?? array() ) as $quote ) {
			/* translators: 1: bus name, 2: seats */
			$names[] = sprintf( __( '%1$s (%2$d Plätze)', 'ledermair-quote' ), $quote['bus']['name'] ?? '', (int) ( $quote['bus']['seats'] ?? 0 ) );
		}
		return implode( ', ', $names );
	}

	/**
	 * Tabelle aus Zeilen (für Admin und E-Mail).
	 *
	 * @param array<int, array{0: string, 1: string}> $rows  Zeilen.
	 * @param string                                  $style Zusätzliches Inline-CSS für Zellen (E-Mail).
	 */
	public static function table( array $rows, string $style = '' ): string {
		$html = '<table class="widefat striped lmq-detail" style="border-collapse:collapse;width:100%"><tbody>';
		foreach ( $rows as $row ) {
			$html .= '<tr><th style="text-align:left;vertical-align:top;width:35%;' . esc_attr( $style ) . '">' . esc_html( $row[0] ) . '</th>'
				. '<td style="' . esc_attr( $style ) . '">' . nl2br( esc_html( $row[1] ) ) . '</td></tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * Preisberechnung mit Rechenweg (nur intern!).
	 *
	 * @param array<string, mixed> $record Daten.
	 * @param string               $style  Zusätzliches Inline-CSS für Zellen (E-Mail).
	 */
	public static function calculation( array $record, string $style = '' ): string {
		$result = (array) ( $record['result'] ?? array() );
		$cell   = 'style="' . esc_attr( $style ) . '"';
		$num    = 'style="text-align:right;white-space:nowrap;' . esc_attr( $style ) . '"';

		$html  = '<p><strong>' . esc_html__( 'Preisspanne (Kunde):', 'ledermair-quote' ) . '</strong> ' . esc_html( self::range( $record ) ) . '</p>';
		$scene = (array) ( $result['scenario'] ?? array() );
		if ( array() !== $scene ) {
			$html .= '<p>' . esc_html( Labels::scenario( (string) ( $scene['key'] ?? '' ) ) );
			/* translators: 1: km, 2: drivers */
			$html .= ' · ' . esc_html( sprintf( __( '%1$s km gesamt · %2$d Fahrer', 'ledermair-quote' ), number_format_i18n( (float) ( $scene['km'] ?? 0 ), 1 ), (int) ( $scene['drivers'] ?? 1 ) ) ) . '</p>';
			$html .= '<table class="widefat striped" style="border-collapse:collapse;width:100%"><thead><tr>'
				. '<th ' . $cell . '>' . esc_html__( 'Tag', 'ledermair-quote' ) . '</th><th ' . $num . '>km</th><th ' . $num . '>' . esc_html__( 'Lenkzeit', 'ledermair-quote' ) . '</th><th ' . $num . '>' . esc_html__( 'Schicht', 'ledermair-quote' ) . '</th><th ' . $num . '>' . esc_html__( 'Fahrer', 'ledermair-quote' ) . '</th></tr></thead><tbody>';
			foreach ( (array) ( $scene['days'] ?? array() ) as $day ) {
				$html .= '<tr><td ' . $cell . '>' . esc_html( self::when( (string) $day['date'] ) . ( 'local' === $day['kind'] ? ' ' . __( '(vor Ort)', 'ledermair-quote' ) : '' ) ) . '</td>'
					. '<td ' . $num . '>' . esc_html( number_format_i18n( (float) $day['km'], 1 ) ) . '</td>'
					. '<td ' . $num . '>' . esc_html( Labels::duration( (int) $day['drive'] ) ) . '</td>'
					. '<td ' . $num . '>' . esc_html( Labels::duration( (int) $day['shift'] ) ) . '</td>'
					. '<td ' . $num . '>' . (int) $day['drivers'] . '</td></tr>';
			}
			$html .= '</tbody></table>';
		}

		foreach ( (array) ( $result['buses'] ?? array() ) as $i => $quote ) {
			/* translators: 1: number, 2: bus name, 3: seats */
			$html .= '<h4 style="margin:16px 0 4px">' . esc_html( sprintf( __( 'Bus %1$d: %2$s (%3$d Plätze)', 'ledermair-quote' ), $i + 1, $quote['bus']['name'] ?? '', (int) ( $quote['bus']['seats'] ?? 0 ) ) ) . '</h4>';
			$html .= '<table class="widefat striped" style="border-collapse:collapse;width:100%"><tbody>';
			foreach ( (array) ( $quote['lines'] ?? array() ) as $line ) {
				$obj   = new BreakdownLine( (string) $line['key'], (array) $line['params'], (float) $line['amount'] );
				$html .= '<tr><td ' . $cell . '>' . esc_html( Labels::breakdown( $obj ) ) . '</td><td ' . $num . '>' . esc_html( Labels::money( $obj->amount ) ) . '</td></tr>';
			}
			$html .= '<tr><td ' . $cell . '><strong>' . esc_html__( 'Summe netto', 'ledermair-quote' ) . '</strong></td><td ' . $num . '><strong>' . esc_html( Labels::money( (float) ( $quote['net'] ?? 0 ) ) ) . '</strong></td></tr>';
			$html .= '</tbody></table>';
		}

		if ( isset( $result['net'] ) && 'ok' === ( $result['status'] ?? '' ) ) {
			$html .= '<table class="widefat" style="border-collapse:collapse;width:100%;margin-top:8px"><tbody>'
				. '<tr><td ' . $cell . '>' . esc_html__( 'Netto gesamt', 'ledermair-quote' ) . '</td><td ' . $num . '>' . esc_html( Labels::money( (float) $result['net'] ) ) . '</td></tr>'
				. '<tr><td ' . $cell . '>' . esc_html__( 'MwSt', 'ledermair-quote' ) . '</td><td ' . $num . '>' . esc_html( Labels::money( (float) $result['vat'] ) ) . '</td></tr>'
				. '<tr><td ' . $cell . '><strong>' . esc_html__( 'Brutto', 'ledermair-quote' ) . '</strong></td><td ' . $num . '><strong>' . esc_html( Labels::money( (float) $result['gross'] ) ) . '</strong></td></tr>'
				. '</tbody></table>';
		}

		$warnings = (array) ( $result['warnings'] ?? array() );
		if ( array() !== $warnings ) {
			$html .= '<p><strong>' . esc_html__( 'Hinweise:', 'ledermair-quote' ) . '</strong> ' . esc_html( implode( ' · ', array_map( array( Labels::class, 'warning' ), $warnings ) ) ) . '</p>';
		}
		return $html;
	}
}
