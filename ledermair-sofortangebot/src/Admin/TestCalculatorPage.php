<?php
/**
 * Probe-Rechner im Admin.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Admin;

use DateTimeImmutable;
use DateTimeZone;
use Ledermair\Quote\Labels;
use Ledermair\Quote\Plugin;
use Ledermair\Quote\Pricing\FlexDates;
use Ledermair\Quote\Pricing\Leg;
use Ledermair\Quote\Pricing\QuoteResult;
use Ledermair\Quote\Pricing\RoutePlan;
use Ledermair\Quote\Pricing\Stop;
use Ledermair\Quote\Pricing\TripInput;
use Ledermair\Quote\Routing\GeoPoint;
use Ledermair\Quote\Routing\RoutingException;
use Ledermair\Quote\Settings\RoutingSettings;
use Ledermair\Quote\Settings\SettingsRepository;

/**
 * Rechnet eine Fahrt mit den gespeicherten Einstellungen und zeigt den vollständigen Rechenweg.
 *
 * Mit Start und Ziel als Ortsangabe wird die Route über OpenRouteService berechnet;
 * ohne Ortsangaben gelten die von Hand eingegebenen Kilometer und Fahrzeiten.
 */
final class TestCalculatorPage {

	public const SLUG = 'lmq-test';

	private const NONCE = 'lmq_test_calculator';

	/**
	 * Konstruktor.
	 *
	 * @param SettingsRepository $repository Einstellungen.
	 * @param RoutingSettings    $routing    Routing-Einstellungen.
	 */
	public function __construct(
		private readonly SettingsRepository $repository,
		private readonly RoutingSettings $routing
	) {
	}

	/**
	 * Bei WordPress anmelden.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 20 );
	}

	/**
	 * Untermenü.
	 */
	public function add_menu(): void {
		add_submenu_page(
			SettingsPage::SLUG,
			__( 'Probe-Rechner', 'ledermair-quote' ),
			__( 'Probe-Rechner', 'ledermair-quote' ),
			Plugin::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Standardwerte des Formulars.
	 *
	 * @return array<string, mixed>
	 */
	private function defaults(): array {
		$date = ( new DateTimeImmutable( 'now', new DateTimeZone( TripInput::TIMEZONE ) ) )->modify( '+30 days' )->format( 'Y-m-d' );
		return array(
			'start'        => '',
			'destination'  => '',
			'approach_km'  => '20',
			'approach_min' => '20',
			'outbound_km'  => '180',
			'outbound_min' => '150',
			'toll'         => 'AT:170',
			'deadhead_km'  => '20',
			'deadhead_min' => '20',
			'dd_km'        => '',
			'dd_min'       => '',
			'sections'     => array(),
			'out_date'     => $date,
			'out_time'     => '07:00',
			'back_date'    => $date,
			'back_time'    => '18:00',
			'persons'      => '45',
			'wishes'       => array(),
			'bus_needed'   => '1',
			'chosen_class' => '',
			'stops'        => array(),
			'flex'         => '',
		);
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'ledermair-quote' ) );
		}

		$input  = $this->defaults();
		$result = null;
		$flex   = array();
		$error  = '';
		$places = array();
		$route  = null;

		if ( isset( $_POST['lmq_test'] ) && check_admin_referer( self::NONCE ) ) {
			$posted = map_deep( wp_unslash( (array) $_POST['lmq_test'] ), 'sanitize_text_field' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- map_deep + sanitize_text_field.
			$input  = array_replace( $input, $posted );
			if ( ! isset( $posted['bus_needed'] ) ) {
				$input['bus_needed'] = '';
			}
			try {
				$trip = $this->trip( $input );
				if ( '' !== trim( (string) $input['start'] ) && '' !== trim( (string) $input['destination'] ) ) {
					list( $route, $places ) = $this->routed( $input, $trip );
				} else {
					$route = $this->route( $input );
				}
				$now        = new DateTimeImmutable( 'now', new DateTimeZone( TripInput::TIMEZONE ) );
				$calculator = $this->repository->calculator();
				$result     = $calculator->calculate( $trip, $route, $now );
				if ( ! empty( $input['flex'] ) ) {
					$flex = ( new FlexDates( $calculator ) )->calculate( $trip, $route, $now );
				}
			} catch ( RoutingException $e ) {
				$error = Labels::routing_error( $e->getMessage(), $e->detail );
			} catch ( \InvalidArgumentException | \ValueError $e ) {
				$error = __( 'Bitte Eingaben prüfen (Datum, Uhrzeit, Personen).', 'ledermair-quote' );
			}
		}//end if

		echo '<div class="wrap lmq-admin">';
		echo '<h1>' . esc_html__( 'Probe-Rechner', 'ledermair-quote' ) . '</h1>';
		echo '<p>' . esc_html__( 'Rechnet eine Fahrt mit Ihren gespeicherten Einstellungen und zeigt den kompletten Rechenweg. Mit Start und Ziel wird die Route automatisch berechnet; ohne Orte gelten die Kilometer von Hand.', 'ledermair-quote' ) . '</p>';
		if ( ! $this->routing->is_ready() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Routing ist noch nicht eingerichtet (Ledermair Suite Core: Betriebshof in den Kalkulationssätzen, Schlüssel in den Einstellungen). Bis dahin nur Handeingabe.', 'ledermair-quote' ) . '</p></div>';
		}

		if ( '' !== $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
		}

		echo '<div class="lmq-test-grid"><form method="post" class="lmq-test-form">';
		wp_nonce_field( self::NONCE );
		$this->form( $input );
		submit_button( __( 'Berechnen', 'ledermair-quote' ) );
		echo '</form>';

		echo '<div class="lmq-test-result">';
		if ( array() !== $places && null !== $route ) {
			$this->route_info( $places, $route );
		}
		if ( null !== $result ) {
			$this->result( $result );
		}
		if ( array() !== $flex ) {
			$this->flex( $flex );
		}
		echo '</div></div></div>';
	}

	/**
	 * Formular.
	 *
	 * @param array<string, mixed> $in Werte.
	 */
	private function form( array $in ): void {
		$f = static fn( string ...$path ) => 'lmq_test[' . implode( '][', $path ) . ']';

		echo '<h2>' . esc_html__( 'Orte', 'ledermair-quote' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Abfahrtsort', 'ledermair-quote' ) . '</th><td>';
		Fields::text( $f( 'start' ), $in['start'], 'regular-text', __( 'z. B. Wörgl, Bahnhofstraße 1', 'ledermair-quote' ) );
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Ziel', 'ledermair-quote' ) . '</th><td>';
		Fields::text( $f( 'destination' ), $in['destination'], 'regular-text', __( 'z. B. Salzburg, Mirabellplatz', 'ledermair-quote' ) );
		echo '<p class="description">' . esc_html__( 'Zwischenstopps mit Ort werden in die Route eingebaut (unten bei „Zwischenstopps“).', 'ledermair-quote' ) . '</p>';
		echo '</td></tr></tbody></table>';

		echo '<details' . ( '' === (string) $in['start'] && ! $this->routing->is_ready() ? ' open' : '' ) . '><summary><strong>' . esc_html__( '… oder Strecke von Hand eingeben', 'ledermair-quote' ) . '</strong></summary>';
		echo '<table class="form-table" role="presentation"><tbody>';
		$pairs = array(
			array( __( 'Leerfahrt Depot → Start', 'ledermair-quote' ), 'approach' ),
			array( __( 'Start → Ziel (Rückfahrt gleich)', 'ledermair-quote' ), 'outbound' ),
			array( __( 'Leerfahrt Start → Depot', 'ledermair-quote' ), 'deadhead' ),
			array( __( 'Depot ↔ Ziel (nur mehrtägig, optional)', 'ledermair-quote' ), 'dd' ),
		);
		foreach ( $pairs as $pair ) {
			echo '<tr><th scope="row">' . esc_html( $pair[0] ) . '</th><td>';
			Fields::number( $f( $pair[1] . '_km' ), $in[ $pair[1] . '_km' ], '0.1', 'km' );
			echo ' &nbsp; ';
			Fields::number( $f( $pair[1] . '_min' ), $in[ $pair[1] . '_min' ], '1', __( 'Min. Fahrzeit', 'ledermair-quote' ) );
			echo '</td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'Mautpflichtige km je Richtung', 'ledermair-quote' ) . '</th><td>';
		Fields::text( $f( 'toll' ), $in['toll'], 'regular-text', 'AT:170; IT:40' );
		echo '<p class="description">' . esc_html__( 'Format Land:km, mehrere mit Strichpunkt getrennt.', 'ledermair-quote' ) . '</p>';
		$sections = (array) ( $this->repository->merged()['toll']['special_sections'] ?? array() );
		foreach ( $sections as $id => $section ) {
			$sname = (string) ( $section['name'] ?? $id );
			Fields::checkbox( $f( 'sections' ) . '[]', in_array( $sname, (array) $in['sections'], true ), $sname, $sname );
		}
		echo '</td></tr></tbody></table></details>';

		echo '<h2>' . esc_html__( 'Fahrt', 'ledermair-quote' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Hinfahrt', 'ledermair-quote' ) . '</th><td>';
		Fields::text( $f( 'out_date' ), $in['out_date'], '', '', 'date' );
		echo ' ';
		Fields::text( $f( 'out_time' ), $in['out_time'], '', '', 'time' );
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Rückfahrt ab Ziel', 'ledermair-quote' ) . '</th><td>';
		Fields::text( $f( 'back_date' ), $in['back_date'], '', '', 'date' );
		echo ' ';
		Fields::text( $f( 'back_time' ), $in['back_time'], '', '', 'time' );
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Personen', 'ledermair-quote' ) . '</th><td>';
		Fields::number( $f( 'persons' ), $in['persons'], '1', '', 1 );
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Wünsche', 'ledermair-quote' ) . '</th><td>';
		foreach ( Labels::wishes() as $key => $label ) {
			Fields::checkbox( $f( 'wishes' ) . '[]', in_array( $key, (array) $in['wishes'], true ), $label, $key );
		}
		echo '<br />';
		Fields::checkbox( $f( 'bus_needed' ), ! empty( $in['bus_needed'] ), __( 'Mehrtägig: Bus wird vor Ort gebraucht', 'ledermair-quote' ) );
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Busklasse', 'ledermair-quote' ) . '</th><td>';
		$classes = array( '' => __( 'automatisch', 'ledermair-quote' ) );
		foreach ( $this->repository->config()->fleet as $bus ) {
			/* translators: 1: bus name, 2: seats */
			$classes[ $bus->id ] = sprintf( __( '%1$s (%2$d Plätze)', 'ledermair-quote' ), $bus->name, $bus->seats );
		}
		Fields::select( $f( 'chosen_class' ), $classes, (string) $in['chosen_class'] );
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Zwischenstopps', 'ledermair-quote' ) . '</th><td>';
		$types      = array( '' => '–' ) + Labels::stop_types();
		$directions = array(
			'out'  => __( 'Hinfahrt', 'ledermair-quote' ),
			'back' => __( 'Rückfahrt', 'ledermair-quote' ),
		);
		for ( $i = 0; $i < 3; $i++ ) {
			$stop = (array) ( $in['stops'][ $i ] ?? array() );
			echo '<div class="lmq-stop">';
			Fields::select( $f( 'stops', (string) $i, 'type' ), $types, (string) ( $stop['type'] ?? '' ) );
			Fields::select( $f( 'stops', (string) $i, 'direction' ), $directions, (string) ( $stop['direction'] ?? 'out' ) );
			Fields::text( $f( 'stops', (string) $i, 'place' ), $stop['place'] ?? '', 'regular-text', __( 'Ort (optional)', 'ledermair-quote' ) );
			Fields::number( $f( 'stops', (string) $i, 'minutes' ), $stop['minutes'] ?? '', '5', __( 'Min. (nur Sehenswürdigkeit)', 'ledermair-quote' ) );
			echo '</div>';
		}
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Flexibel', 'ledermair-quote' ) . '</th><td>';
		Fields::checkbox( $f( 'flex' ), ! empty( $in['flex'] ), __( '±3 Tage mitrechnen', 'ledermair-quote' ) );
		echo '</td></tr></tbody></table>';
	}

	/**
	 * Route über den Core: Orte suchen, dann planen.
	 *
	 * @param array<string, mixed> $in   Werte.
	 * @param TripInput            $trip Fahrt.
	 *
	 * @return array{0: RoutePlan, 1: array<string, GeoPoint>}
	 *
	 * @throws RoutingException Wenn ein Ort nicht gefunden wird oder das Routing scheitert.
	 */
	private function routed( array $in, TripInput $trip ): array {
		$planner = $this->routing->planner();
		$client  = $this->routing->geocoder();
		$find    = static function ( string $text ) use ( $client ): GeoPoint {
			$point = $client->search( $text );
			if ( null === $point ) {
				throw RoutingException::with( 'not_found', $text ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Detail wird erst bei der Ausgabe mit esc_html() maskiert.
			}
			return $point;
		};

		$places = array(
			__( 'Abfahrtsort', 'ledermair-quote' ) => $find( (string) $in['start'] ),
			__( 'Ziel', 'ledermair-quote' )        => $find( (string) $in['destination'] ),
		);
		$out    = array();
		$back   = array();
		foreach ( (array) $in['stops'] as $i => $stop ) {
			$place = trim( (string) ( $stop['place'] ?? '' ) );
			if ( '' === (string) ( $stop['type'] ?? '' ) || '' === $place ) {
				continue;
			}
			$point = $find( $place );
			/* translators: %d: number of stop */
			$places[ sprintf( __( 'Stopp %d', 'ledermair-quote' ), (int) $i + 1 ) ] = $point;
			if ( Stop::BACK === ( $stop['direction'] ?? 'out' ) ) {
				$back[] = $point;
			} else {
				$out[] = $point;
			}
		}

		$depot  = $this->routing->depot();
		$places = array( __( 'Betriebsstandort', 'ledermair-quote' ) => $depot ) + $places;
		$plan   = $planner->plan(
			$places[ __( 'Abfahrtsort', 'ledermair-quote' ) ],
			$places[ __( 'Ziel', 'ledermair-quote' ) ],
			$out,
			$back,
			! $trip->is_day_trip()
		);
		return array( $plan, array_filter( $places ) );
	}

	/**
	 * Gefundene Orte und berechnete Strecken anzeigen.
	 *
	 * @param array<string, GeoPoint> $places Orte.
	 * @param RoutePlan               $route  Strecken.
	 */
	private function route_info( array $places, RoutePlan $route ): void {
		echo '<h2>' . esc_html__( 'Route', 'ledermair-quote' ) . '</h2><ul>';
		foreach ( $places as $label => $point ) {
			printf(
				'<li><strong>%1$s:</strong> %2$s <span class="description">(%3$s, %4$s)</span></li>',
				esc_html( $label ),
				esc_html( $point->label ),
				esc_html( (string) round( $point->lat, 5 ) ),
				esc_html( (string) round( $point->lng, 5 ) )
			);
		}
		echo '</ul><table class="widefat striped"><thead><tr><th></th><th>km</th><th>' . esc_html__( 'Fahrzeit', 'ledermair-quote' ) . '</th><th>' . esc_html__( 'Maut-km', 'ledermair-quote' ) . '</th><th>' . esc_html__( 'Sondermaut', 'ledermair-quote' ) . '</th></tr></thead><tbody>';
		$rows = array(
			__( 'Leerfahrt Depot → Start', 'ledermair-quote' ) => $route->approach,
			__( 'Hinfahrt', 'ledermair-quote' )  => $route->outbound,
			__( 'Rückfahrt', 'ledermair-quote' ) => $route->inbound,
			__( 'Leerfahrt Start → Depot', 'ledermair-quote' ) => $route->deadhead,
		);
		if ( null !== $route->depot_destination ) {
			$rows[ __( 'Depot → Ziel (Leerfahrt-Variante)', 'ledermair-quote' ) ] = $route->depot_destination;
		}
		foreach ( $rows as $label => $leg ) {
			$toll = array();
			foreach ( $leg->toll_km as $country => $km ) {
				$toll[] = $country . ' ' . Labels::number( $km, 1 );
			}
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td></tr>',
				esc_html( $label ),
				esc_html( Labels::number( $leg->km, 1 ) ),
				esc_html( Labels::duration( $leg->drive_minutes ) ),
				esc_html( implode( ', ', $toll ) ),
				esc_html( implode( ', ', $leg->special_sections ) )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * Fahrt aus dem Formular.
	 *
	 * @param array<string, mixed> $in Werte.
	 */
	private function trip( array $in ): TripInput {
		$stops = array();
		foreach ( (array) $in['stops'] as $stop ) {
			if ( '' === (string) ( $stop['type'] ?? '' ) ) {
				continue;
			}
			$stops[] = array(
				'type'      => (string) $stop['type'],
				'direction' => (string) ( $stop['direction'] ?? 'out' ),
				'minutes'   => '' !== (string) ( $stop['minutes'] ?? '' ) ? (int) SettingsSanitizer::num( $stop['minutes'], 0, 1440 ) : null,
			);
		}
		return TripInput::from_array(
			array(
				'out_date'           => (string) $in['out_date'],
				'out_time'           => (string) $in['out_time'],
				'back_date'          => (string) $in['back_date'],
				'back_time'          => (string) $in['back_time'],
				'persons'            => (int) SettingsSanitizer::num( $in['persons'], 0, 10000 ),
				'stops'              => $stops,
				'wishes'             => array_intersect( array_keys( Labels::wishes() ), (array) $in['wishes'] ),
				'bus_needed_on_site' => ! empty( $in['bus_needed'] ),
				'chosen_class'       => (string) $in['chosen_class'],
			)
		);
	}

	/**
	 * Strecken aus dem Formular.
	 *
	 * @param array<string, mixed> $in Werte.
	 */
	private function route( array $in ): RoutePlan {
		$num  = static fn( string $key, float $max ) => SettingsSanitizer::num( $in[ $key ] ?? 0, 0, $max );
		$toll = array();
		foreach ( explode( ';', (string) $in['toll'] ) as $part ) {
			$bits = array_map( 'trim', explode( ':', $part ) );
			if ( 2 === count( $bits ) && preg_match( '/^[A-Za-z]{2}$/', $bits[0] ) ) {
				$toll[ strtoupper( $bits[0] ) ] = SettingsSanitizer::num( $bits[1], 0, 20000 );
			}
		}
		$sections = array_values( array_map( 'strval', (array) $in['sections'] ) );
		$outbound = new Leg( $num( 'outbound_km', 20000 ), (int) $num( 'outbound_min', 20000 ), $toll, $sections );
		$dd       = '' !== (string) $in['dd_km']
			? new Leg( $num( 'dd_km', 20000 ), (int) $num( 'dd_min', 20000 ), $toll )
			: null;

		return new RoutePlan(
			new Leg( $num( 'approach_km', 20000 ), (int) $num( 'approach_min', 20000 ) ),
			$outbound,
			$outbound,
			new Leg( $num( 'deadhead_km', 20000 ), (int) $num( 'deadhead_min', 20000 ) ),
			$dd
		);
	}

	/**
	 * Ergebnis mit Rechenweg.
	 *
	 * @param QuoteResult $result Ergebnis.
	 */
	private function result( QuoteResult $result ): void {
		echo '<h2>' . esc_html__( 'Ergebnis', 'ledermair-quote' ) . '</h2>';

		if ( ! $result->is_ok() ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Keine Spanne – Kunde wird um Anfrage gebeten:', 'ledermair-quote' ) . '</strong> ';
			echo esc_html( implode( ' ', array_map( array( Labels::class, 'reason' ), $result->reasons ) ) ) . '</p></div>';
			return;
		}

		echo '<p class="lmq-range">' . esc_html( Labels::money( $result->low ) . ' – ' . Labels::money( $result->high ) ) . '</p>';
		echo '<p>' . esc_html__( 'So sieht es der Kunde (brutto, unverbindlich).', 'ledermair-quote' ) . '</p>';

		$scenario = $result->scenario;
		if ( null !== $scenario ) {
			echo '<h3>' . esc_html( Labels::scenario( $scenario->key ) ) . '</h3>';
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Tag', 'ledermair-quote' ) . '</th><th>km</th><th>' . esc_html__( 'Lenkzeit', 'ledermair-quote' ) . '</th><th>' . esc_html__( 'Schicht', 'ledermair-quote' ) . '</th><th>' . esc_html__( 'Fahrer', 'ledermair-quote' ) . '</th></tr></thead><tbody>';
			foreach ( $scenario->days as $day ) {
				printf(
					'<tr><td>%1$s%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$d</td></tr>',
					esc_html( wp_date( 'D, d.m.Y', $day->date->getTimestamp(), $day->date->getTimezone() ) ),
					'local' === $day->kind ? ' ' . esc_html__( '(vor Ort)', 'ledermair-quote' ) : '',
					esc_html( Labels::number( $day->km, 1 ) ),
					esc_html( Labels::duration( $day->drive_minutes ) ),
					esc_html( Labels::duration( $day->shift_minutes ) ),
					(int) $day->drivers
				);
			}
			echo '</tbody></table>';
		}

		foreach ( $result->buses as $index => $quote ) {
			/* translators: 1: number of bus, 2: bus name, 3: seats */
			echo '<h3>' . esc_html( sprintf( __( 'Bus %1$d: %2$s (%3$d Plätze)', 'ledermair-quote' ), $index + 1, $quote->bus->name, $quote->bus->seats ) ) . '</h3>';
			echo '<table class="widefat striped lmq-breakdown"><tbody>';
			foreach ( $quote->lines as $line ) {
				echo '<tr><td>' . esc_html( Labels::breakdown( $line ) ) . '</td><td class="num">' . esc_html( Labels::money( $line->amount ) ) . '</td></tr>';
			}
			echo '<tr class="total"><td>' . esc_html__( 'Summe netto', 'ledermair-quote' ) . '</td><td class="num">' . esc_html( Labels::money( $quote->net() ) ) . '</td></tr>';
			echo '</tbody></table>';
		}

		echo '<table class="widefat lmq-breakdown lmq-totals"><tbody>';
		echo '<tr><td>' . esc_html__( 'Netto gesamt', 'ledermair-quote' ) . '</td><td class="num">' . esc_html( Labels::money( $result->net ) ) . '</td></tr>';
		echo '<tr><td>' . esc_html__( 'MwSt', 'ledermair-quote' ) . '</td><td class="num">' . esc_html( Labels::money( $result->vat ) ) . '</td></tr>';
		echo '<tr class="total"><td>' . esc_html__( 'Brutto', 'ledermair-quote' ) . '</td><td class="num">' . esc_html( Labels::money( $result->gross ) ) . '</td></tr>';
		echo '</tbody></table>';

		if ( array() !== $result->upgrades ) {
			echo '<h3>' . esc_html__( 'Größere Busse (Angebot an den Kunden)', 'ledermair-quote' ) . '</h3><ul>';
			foreach ( $result->upgrades as $upgrade ) {
				/* translators: 1: bus name, 2: seats, 3: extra price */
				echo '<li>' . esc_html( sprintf( __( '%1$s (%2$d Plätze): + %3$s', 'ledermair-quote' ), $upgrade['name'], $upgrade['seats'], Labels::money( (float) $upgrade['extra'] ) ) ) . '</li>';
			}
			echo '</ul>';
		}

		if ( array() !== $result->alternatives ) {
			echo '<h3>' . esc_html__( 'Verworfene Variante', 'ledermair-quote' ) . '</h3><ul>';
			foreach ( $result->alternatives as $alt ) {
				echo '<li>' . esc_html( Labels::scenario( (string) $alt['key'] ) . ': ' . Labels::money( (float) $alt['net'] ) ) . ' ' . esc_html__( 'netto', 'ledermair-quote' ) . '</li>';
			}
			echo '</ul>';
		}

		if ( array() !== $result->warnings ) {
			echo '<div class="notice notice-info inline"><ul>';
			foreach ( $result->warnings as $warning ) {
				echo '<li>' . esc_html( Labels::warning( $warning ) ) . '</li>';
			}
			echo '</ul></div>';
		}
	}

	/**
	 * Flex-Leiste.
	 *
	 * @param array<int, array<string, mixed>> $rows Tage.
	 */
	private function flex( array $rows ): void {
		echo '<h3>' . esc_html__( 'Flexibel ±3 Tage', 'ledermair-quote' ) . '</h3><table class="widefat striped"><tbody>';
		foreach ( $rows as $row ) {
			$date  = new DateTimeImmutable( (string) $row['date'], new DateTimeZone( TripInput::TIMEZONE ) );
			$price = 'ok' === $row['status']
				? Labels::money( (float) $row['low'] ) . ' – ' . Labels::money( (float) $row['high'] )
				: __( 'auf Anfrage', 'ledermair-quote' );
			printf(
				'<tr class="%1$s"><td>%2$s</td><td>%3$s</td><td>%4$s</td></tr>',
				$row['best'] ? 'lmq-best' : '',
				esc_html( wp_date( 'D, d.m.Y', $date->getTimestamp(), $date->getTimezone() ) ),
				esc_html( $price ),
				$row['best'] ? esc_html__( 'günstigster Tag', 'ledermair-quote' ) : ''
			);
		}
		echo '</tbody></table>';
	}
}
