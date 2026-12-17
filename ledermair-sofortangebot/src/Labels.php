<?php
/**
 * Übersetzbare Beschriftungen für Schlüssel aus der Preislogik.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote;

use Ledermair\Quote\Pricing\BreakdownLine;

/**
 * Zentrale Stelle für Texte, die in Admin, Formular und E-Mails gleich lauten sollen.
 */
final class Labels {

	/**
	 * Geldbetrag, z. B. „1.539,50 €“.
	 *
	 * @param float $amount Betrag.
	 */
	public static function money( float $amount ): string {
		/* translators: %s: amount in euro */
		return sprintf( __( '%s €', 'ledermair-quote' ), number_format_i18n( $amount, 2 ) );
	}

	/**
	 * Zahl mit Dezimalstellen.
	 *
	 * @param float $value    Zahl.
	 * @param int   $decimals Dezimalstellen.
	 */
	public static function number( float $value, int $decimals = 0 ): string {
		return number_format_i18n( $value, $decimals );
	}

	/**
	 * Minuten als „5:45 h“.
	 *
	 * @param int $minutes Minuten.
	 */
	public static function duration( int $minutes ): string {
		/* translators: 1: hours, 2: minutes */
		return sprintf( __( '%1$d:%2$02d h', 'ledermair-quote' ), intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * Wochentage (1 = Montag).
	 *
	 * @return array<int, string>
	 */
	public static function weekdays(): array {
		return array(
			1 => __( 'Montag', 'ledermair-quote' ),
			2 => __( 'Dienstag', 'ledermair-quote' ),
			3 => __( 'Mittwoch', 'ledermair-quote' ),
			4 => __( 'Donnerstag', 'ledermair-quote' ),
			5 => __( 'Freitag', 'ledermair-quote' ),
			6 => __( 'Samstag', 'ledermair-quote' ),
			7 => __( 'Sonntag', 'ledermair-quote' ),
		);
	}

	/**
	 * Ausstattung der Busse.
	 *
	 * @return array<string, string>
	 */
	public static function equipment(): array {
		return array(
			'wc'              => __( 'WC', 'ledermair-quote' ),
			'wifi'            => __( 'WLAN', 'ledermair-quote' ),
			'kitchen'         => __( 'Bordküche', 'ledermair-quote' ),
			'tow_hitch'       => __( 'Anhängerkupplung', 'ledermair-quote' ),
			'wheelchair_lift' => __( 'Rollstuhllift', 'ledermair-quote' ),
		);
	}

	/**
	 * Wünsche der Kunden.
	 *
	 * @return array<string, string>
	 */
	public static function wishes(): array {
		return array(
			'trailer'      => __( 'Anhänger', 'ledermair-quote' ),
			'bike_trailer' => __( 'Fahrradanhänger', 'ledermair-quote' ),
			'luggage'      => __( 'Viel Gepäck', 'ledermair-quote' ),
			'wheelchair'   => __( 'Rollstuhl (behindertengerecht)', 'ledermair-quote' ),
		);
	}

	/**
	 * Arten von Zwischenstopps.
	 *
	 * @return array<string, string>
	 */
	public static function stop_types(): array {
		return array(
			'boarding' => __( 'Zustieg', 'ledermair-quote' ),
			'break'    => __( 'Pause', 'ledermair-quote' ),
			'sight'    => __( 'Sehenswürdigkeit', 'ledermair-quote' ),
		);
	}

	/**
	 * Abläufe.
	 *
	 * @param string $key Schlüssel.
	 */
	public static function scenario( string $key ): string {
		$labels = array(
			'day_trip'   => __( 'Tagesfahrt', 'ledermair-quote' ),
			'stay'       => __( 'Mehrtägig – Bus bleibt vor Ort', 'ledermair-quote' ),
			'empty_runs' => __( 'Mehrtägig – Bus fährt leer heim und holt wieder ab', 'ledermair-quote' ),
		);
		return $labels[ $key ] ?? $key;
	}

	/**
	 * Gründe, warum keine Spanne angezeigt wird.
	 *
	 * @param string $code Schlüssel.
	 */
	public static function reason( string $code ): string {
		$labels = array(
			'date_in_past'          => __( 'Das Datum liegt in der Vergangenheit.', 'ledermair-quote' ),
			'short_notice'          => __( 'Für so kurzfristige Fahrten erstellen wir gerne ein persönliches Angebot.', 'ledermair-quote' ),
			'too_far'               => __( 'Für Fahrten dieser Entfernung erstellen wir gerne ein persönliches Angebot.', 'ledermair-quote' ),
			'no_matching_bus'       => __( 'Für diese Kombination an Wünschen erstellen wir gerne ein persönliches Angebot.', 'ledermair-quote' ),
			'too_many_persons'      => __( 'Für Gruppen dieser Größe erstellen wir gerne ein persönliches Angebot.', 'ledermair-quote' ),
			'booked_out'            => __( 'An diesem Termin sind wir voraussichtlich ausgebucht – fragen Sie trotzdem gerne an.', 'ledermair-quote' ),
			'driving_time'          => __( 'Diese Fahrt ist wegen der Lenkzeiten so nicht an einem Tag möglich – wir planen sie gerne mit Ihnen.', 'ledermair-quote' ),
			'return_before_arrival' => __( 'Die Rückfahrt liegt vor der voraussichtlichen Ankunft am Ziel. Bitte Uhrzeiten prüfen.', 'ledermair-quote' ),
			'no_core'               => __( 'Der Preis kann gerade nicht berechnet werden – wir erstellen Ihnen gerne ein persönliches Angebot.', 'ledermair-quote' ),
		);
		return $labels[ $code ] ?? $code;
	}

	/**
	 * Fehlermeldungen zu Formularfeldern (für Besucher).
	 *
	 * @param string $code Schlüssel aus QuoteRequest bzw. QuoteService.
	 */
	public static function field_error( string $code ): string {
		$labels = array(
			'required'         => __( 'Bitte ausfüllen.', 'ledermair-quote' ),
			'place_not_found'  => __( 'Diesen Ort haben wir nicht gefunden. Bitte einen Vorschlag aus der Liste wählen oder Ort und Straße angeben.', 'ledermair-quote' ),
			'invalid_date'     => __( 'Bitte ein gültiges Datum wählen.', 'ledermair-quote' ),
			'date_in_past'     => __( 'Das Datum liegt in der Vergangenheit.', 'ledermair-quote' ),
			'date_too_far'     => __( 'Für Fahrten mehr als zwei Jahre im Voraus bitte direkt anfragen.', 'ledermair-quote' ),
			'back_before_out'  => __( 'Die Rückfahrt liegt vor der Hinfahrt.', 'ledermair-quote' ),
			'too_many_days'    => __( 'Für Reisen über 30 Tage bitte direkt anfragen.', 'ledermair-quote' ),
			'invalid_time'     => __( 'Bitte eine gültige Uhrzeit wählen.', 'ledermair-quote' ),
			'invalid_persons'  => __( 'Bitte die Anzahl der Personen angeben (1–1000).', 'ledermair-quote' ),
			'too_many_stops'   => __( 'Höchstens 8 Zwischenstopps.', 'ledermair-quote' ),
			'invalid_stop'     => __( 'Unbekannte Art von Zwischenstopp.', 'ledermair-quote' ),
			'invalid_minutes'  => __( 'Bitte eine Aufenthaltsdauer zwischen 0 und 600 Minuten angeben.', 'ledermair-quote' ),
			'invalid_email'    => __( 'Bitte eine gültige E-Mail-Adresse angeben.', 'ledermair-quote' ),
			'invalid_phone'    => __( 'Bitte eine gültige Telefonnummer angeben.', 'ledermair-quote' ),
			'consent_required' => __( 'Bitte stimmen Sie der Verarbeitung Ihrer Daten zu.', 'ledermair-quote' ),
			'invalid_token'    => __( 'Bitte berechnen Sie zuerst den Preis.', 'ledermair-quote' ),
		);
		return $labels[ $code ] ?? $code;
	}

	/**
	 * Fehler bei Routing und Ortssuche (für Admin).
	 *
	 * @param string $code   Schlüssel aus RoutingException.
	 * @param string $detail Zusatzinformation (z. B. Ortsname).
	 */
	public static function routing_error( string $code, string $detail = '' ): string {
		if ( 'not_found' === $code && '' !== $detail ) {
			/* translators: %s: place entered */
			return sprintf( __( 'Ort nicht gefunden: „%s“. Tipp: Ortsname und Straße mit Komma trennen, z. B. „Bahnhofstraße 1, Wörgl“, oder nur den Ort eingeben.', 'ledermair-quote' ), $detail );
		}
		if ( 'invalid_response' === $code && '' !== $detail ) {
			/* translators: %s: technical details of the response */
			return sprintf( __( 'Unerwartete Antwort von OpenRouteService (%s).', 'ledermair-quote' ), $detail );
		}
		if ( in_array( $code, array( 'core', 'no_route', 'no_depot', 'http_error' ), true ) && '' !== $detail ) {
			// Meldung des Core (verständlicher Text auf Deutsch).
			return $detail;
		}
		if ( 'geocode_rejected' === $code ) {
			/* translators: %s: HTTP status code */
			return sprintf( __( 'Die Ortssuche hat die Anfrage abgelehnt (HTTP %s). Bitte im Reiter „Routing“ die Länderliste prüfen.', 'ledermair-quote' ), $detail );
		}
		$labels = array(
			'no_api_key'       => __( 'Es ist noch kein OpenRouteService-API-Schlüssel hinterlegt (Ledermair → Einstellungen).', 'ledermair-quote' ),
			'no_depot'         => __( 'Der Betriebshof hat noch keine Koordinaten (Ledermair → Kalkulationssätze).', 'ledermair-quote' ),
			'auth'             => __( 'OpenRouteService hat den API-Schlüssel abgelehnt.', 'ledermair-quote' ),
			'rate_limited'     => __( 'Der Dienst ist gerade überlastet bzw. das Kontingent ist ausgeschöpft – bitte in einigen Sekunden erneut versuchen.', 'ledermair-quote' ),
			'no_route'         => __( 'Für diese Orte wurde keine Busroute gefunden.', 'ledermair-quote' ),
			'not_found'        => __( 'Der Ort wurde nicht gefunden.', 'ledermair-quote' ),
			'http_error'       => __( 'OpenRouteService ist gerade nicht erreichbar.', 'ledermair-quote' ),
			'invalid_response' => __( 'Unerwartete Antwort von OpenRouteService.', 'ledermair-quote' ),
			'too_many_points'  => __( 'Zu viele Zwischenstopps.', 'ledermair-quote' ),
			'no_core'          => __( 'Das Plugin „Ledermair Suite Core“ ist nicht aktiv oder zu alt.', 'ledermair-quote' ),
			'core'             => __( 'Die Routenberechnung im Core ist fehlgeschlagen.', 'ledermair-quote' ),
		);
		return $labels[ $code ] ?? $code;
	}

	/**
	 * Interne Hinweise.
	 *
	 * @param string $code Schlüssel, ggf. mit „:Zusatz“.
	 */
	public static function warning( string $code ): string {
		list( $key, $detail ) = array_pad( explode( ':', $code, 2 ), 2, '' );
		switch ( $key ) {
			case 'toll_rate_missing':
				/* translators: %s: country code */
				return sprintf( __( 'Kein Maut-Tarif für %s hinterlegt – Maut dort nicht berechnet.', 'ledermair-quote' ), $detail );
			case 'toll_section_missing':
				/* translators: %s: name of toll section */
				return sprintf( __( 'Sondermautstrecke „%s“ ohne Betrag – nicht berechnet.', 'ledermair-quote' ), $detail );
			case 'rental_needed':
				return __( 'Laut Kalender nur mit Fremdanmietung möglich.', 'ledermair-quote' );
			default:
				return $code;
		}
	}

	/**
	 * Beschriftung einer Zeile im Rechenweg.
	 *
	 * @param BreakdownLine $line Zeile.
	 */
	public static function breakdown( BreakdownLine $line ): string {
		$p = $line->params;
		switch ( $line->key ) {
			case 'km':
				/* translators: 1: kilometres, 2: price per km */
				return sprintf( __( '%1$s km × %2$s', 'ledermair-quote' ), self::number( (float) $p['km'], 1 ), self::money( (float) $p['rate'] ) );
			case 'hours':
				/* translators: 1: hours, 2: price per hour */
				return sprintf( __( '%1$s Einsatzstunden × %2$s', 'ledermair-quote' ), self::number( (float) $p['hours'], 2 ), self::money( (float) $p['rate'] ) );
			case 'day_rate':
				/* translators: 1: number of days, 2: daily rate */
				return sprintf( _n( '%1$d Einsatztag × %2$s Tagessatz', '%1$d Einsatztage × %2$s Tagessatz', (int) $p['days'], 'ledermair-quote' ), (int) $p['days'], self::money( (float) $p['rate'] ) );
			case 'min_price':
				/* translators: 1: minimum price per day, 2: number of days */
				return sprintf( _n( 'Auffüllen auf Mindestpreis (%1$s × %2$d Tag)', 'Auffüllen auf Mindestpreis (%1$s × %2$d Tage)', (int) $p['days'], 'ledermair-quote' ), self::money( (float) $p['min_price'] ), (int) $p['days'] );
			case 'surcharge':
				/* translators: %s: percent */
				return sprintf( __( 'Zuschlag Wochentag/Feiertag/Saison %s %%', 'ledermair-quote' ), self::number( (float) $p['percent'], 2 ) );
			case 'base_fee':
				return __( 'Grundpreis', 'ledermair-quote' );
			case 'night':
				return '' !== (string) ( $p['text'] ?? '' ) ? (string) $p['text'] : __( 'Nachtzuschlag', 'ledermair-quote' );
			case 'rental':
				/* translators: %s: percent */
				return sprintf( __( 'Aufschlag Fremdanmietung %s %%', 'ledermair-quote' ), self::number( (float) $p['percent'], 1 ) );
			case 'second_driver':
				/* translators: 1: hours, 2: price per hour */
				return sprintf( __( 'Zweitfahrer %1$s h × %2$s', 'ledermair-quote' ), self::number( (float) $p['hours'], 2 ), self::money( (float) $p['rate'] ) );
			case 'driver_overnight':
				/* translators: 1: nights, 2: drivers, 3: price */
				return sprintf( _n( 'Fahrer-Übernachtung %1$d Nacht × %2$d Fahrer × %3$s', 'Fahrer-Übernachtung %1$d Nächte × %2$d Fahrer × %3$s', (int) $p['nights'], 'ledermair-quote' ), (int) $p['nights'], (int) $p['drivers'], self::money( (float) $p['rate'] ) );
			case 'toll':
				return __( 'Maut', 'ledermair-quote' ) . ' (' . self::toll_details( (array) $p['details'] ) . ')';
			case 'extra':
				$wish = self::wishes()[ (string) $p['wish'] ] ?? (string) $p['wish'];
				/* translators: 1: extra, 2: days, 3: price per day */
				return sprintf( _n( '%1$s: %2$d Tag × %3$s', '%1$s: %2$d Tage × %3$s', (int) $p['days'], 'ledermair-quote' ), $wish, (int) $p['days'], self::money( (float) $p['rate'] ) );
			default:
				return $line->key;
		}//end switch
	}

	/**
	 * Kurzbeschreibung der Maut-Aufschlüsselung.
	 *
	 * @param array<int, array<string, mixed>> $details Details.
	 */
	private static function toll_details( array $details ): string {
		$parts = array();
		foreach ( $details as $d ) {
			switch ( $d['type'] ?? '' ) {
				case 'country':
					/* translators: 1: country, 2: km, 3: rate */
					$parts[] = sprintf( __( '%1$s %2$s km × %3$s', 'ledermair-quote' ), $d['country'], self::number( (float) $d['km'], 1 ), self::money( (float) $d['rate'] ) );
					break;
				case 'section':
					/* translators: 1: section name, 2: passages */
					$parts[] = sprintf( __( '%1$s × %2$d', 'ledermair-quote' ), $d['name'], (int) $d['passages'] );
					break;
				case 'a12':
					/* translators: %s: km */
					$parts[] = sprintf( __( 'Zuschlag A12 Unterinntal %s km', 'ledermair-quote' ), self::number( (float) $d['km'], 1 ) );
					break;
				case 'flat':
					$parts[] = __( 'Pauschale', 'ledermair-quote' );
					break;
			}
		}
		return implode( ', ', $parts );
	}
}
