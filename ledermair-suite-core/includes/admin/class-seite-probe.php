<?php
/**
 * Probe-Rechner: Standard-Kalkulation mit echten Adressen ausprobieren und den Rechenweg sehen.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Admin;

use Ledermair\Suite\Core\Bustypen;
use Ledermair\Suite\Core\Kalkulation\Kalender;

defined( 'ABSPATH' ) || exit;

/**
 * Seite „Ledermair › Probe-Rechner“.
 */
final class Seite_Probe {

	/**
	 * Geld.
	 *
	 * @param float $b Betrag.
	 */
	private static function eur( float $b ): string {
		return number_format( $b, 2, ',', '.' ) . ' €';
	}

	/**
	 * Minuten als Std.
	 *
	 * @param int $m Minuten.
	 */
	private static function std( int $m ): string {
		return sprintf( '%d:%02d', intdiv( $m, 60 ), $m % 60 );
	}

	/**
	 * Ausgabe (Formular + Ergebnis).
	 */
	public static function anzeigen(): void {
		$morgen = ( new \DateTimeImmutable( 'now', Kalender::zone() ) )->modify( '+14 days' )->format( 'Y-m-d' );
		$e      = array(
			'start'       => 'Schwaz',
			'start_lat'   => '',
			'start_lng'   => '',
			'ziel'        => '',
			'ziel_lat'    => '',
			'ziel_lng'    => '',
			'ab_datum'    => $morgen,
			'ab_zeit'     => '07:00',
			'zu_datum'    => $morgen,
			'zu_zeit'     => '17:00',
			'personen'    => 40,
			'bleibt'      => '1',
			'bustyp'      => '',
			'ausstattung' => array(),
		);
		$ergebnis = null;
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['ldm_probe'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			check_admin_referer( 'ldm_probe' );
			$p = Admin::post();
			foreach ( $e as $k => $std ) {
				if ( 'ausstattung' === $k ) {
					$e[ $k ] = array_map( 'sanitize_key', (array) ( $p[ $k ] ?? array() ) );
				} elseif ( 'bleibt' === $k ) {
					$e[ $k ] = empty( $p[ $k ] ) ? '' : '1';
				} else {
					$e[ $k ] = sanitize_text_field( (string) ( $p[ $k ] ?? '' ) );
				}
			}
			$ergebnis = self::rechnen( $e );
		}
		$typen = array( '' => 'automatisch (kleinster passender)' );
		foreach ( Bustypen::alle( true ) as $b ) {
			$typen[ $b['id'] ] = $b['name'] . ' (' . $b['sitze'] . ')';
		}
		?>
		<div class="wrap ldm-wrap">
			<h1>Probe-Rechner</h1>
			<p class="ldm-einleitung">Rechnet eine Busfahrt mit der <b>Standard-Kalkulation des Core</b> (Logik des Sofortangebots) und zeigt den Rechenweg. Modulspezifisches wie Preisspanne, Verfügbarkeit, Eintritte oder WKO-Preise ist nicht enthalten. Alle Beträge netto, sofern nicht anders angegeben.</p>
			<form method="post" class="ldm-probe">
				<?php wp_nonce_field( 'ldm_probe' ); ?>
				<input type="hidden" name="ldm_probe" value="1">
				<table class="form-table" role="presentation">
					<?php
					foreach ( array(
						'start' => 'Abholort',
						'ziel'  => 'Ziel',
					) as $k => $label ) {
						Formular::zeile(
							$label,
							Formular::text( $k, $e[ $k ], array( 'required' => true ) )
							. '<input type="hidden" name="' . $k . '_lat" id="ldm-' . $k . '-lat" value="' . esc_attr( $e[ $k . '_lat' ] ) . '"><input type="hidden" name="' . $k . '_lng" id="ldm-' . $k . '-lng" value="' . esc_attr( $e[ $k . '_lng' ] ) . '">'
							. Formular::adresssuche( 'ldm-' . $k . '-lat', 'ldm-' . $k . '-lng', 'ldm-' . $k ),
							'Adresse suchen und einen Treffer anklicken (ohne Auswahl wird der erste Treffer genommen).',
							'ldm-' . $k
						);
					}
					Formular::zeile( 'Abfahrt am Abholort', Formular::text( 'ab_datum', $e['ab_datum'], array( 'type' => 'date', 'class' => '' ) ) . ' ' . Formular::text( 'ab_zeit', $e['ab_zeit'], array( 'type' => 'time', 'class' => '' ) ) );
					Formular::zeile( 'Rückfahrt ab Ziel', Formular::text( 'zu_datum', $e['zu_datum'], array( 'type' => 'date', 'class' => '' ) ) . ' ' . Formular::text( 'zu_zeit', $e['zu_zeit'], array( 'type' => 'time', 'class' => '' ) ) );
					Formular::zeile( 'Personen', Formular::text( 'personen', $e['personen'], array( 'type' => 'number', 'min' => 1, 'max' => 500, 'class' => 'small-text' ) ) );
					Formular::zeile( 'Bus', Formular::auswahl( 'bustyp', $typen, $e['bustyp'] ) );
					Formular::zeile( 'Mehrtägig', Formular::janein( 'bleibt', '1' === $e['bleibt'], 'Bus bleibt vor Ort (sonst wird zusätzlich „Leerfahrten“ gerechnet und die günstigere Variante gewählt)' ) );
					Formular::zeile( 'Ausstattung nötig', Formular::ausstattung( 'ausstattung', $e['ausstattung'] ) );
					?>
				</table>
				<?php submit_button( 'Berechnen' ); ?>
			</form>
			<?php
			if ( is_array( $ergebnis ) ) {
				self::ergebnis( $ergebnis );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Koordinaten eines Ortes (gewählter Treffer oder erster Treffer der Suche).
	 *
	 * @param array  $e Eingaben.
	 * @param string $k start|ziel.
	 * @return array{lat: float, lng: float, label: string}|string Fehlertext.
	 */
	private static function ort( array &$e, string $k ) {
		if ( is_numeric( $e[ $k . '_lat' ] ) && is_numeric( $e[ $k . '_lng' ] ) ) {
			return array(
				'lat'   => (float) $e[ $k . '_lat' ],
				'lng'   => (float) $e[ $k . '_lng' ],
				'label' => $e[ $k ],
			);
		}
		$t = ldm_adresse_suchen( $e[ $k ], array( 'anzahl' => 1 ) );
		if ( is_wp_error( $t ) ) {
			return $t->get_error_message();
		}
		if ( ! $t ) {
			return 'Für „' . $e[ $k ] . '“ wurde keine Adresse gefunden.';
		}
		$e[ $k ]          = $t[0]['label'];
		$e[ $k . '_lat' ] = (string) $t[0]['lat'];
		$e[ $k . '_lng' ] = (string) $t[0]['lng'];
		return $t[0];
	}

	/**
	 * Rechnen.
	 *
	 * @param array $e Eingaben.
	 * @return array<string, mixed>
	 */
	private static function rechnen( array &$e ): array {
		$a = self::ort( $e, 'start' );
		$z = self::ort( $e, 'ziel' );
		foreach ( array( $a, $z ) as $o ) {
			if ( is_string( $o ) ) {
				return array( 'fehler' => $o );
			}
		}
		$route = ldm_route(
			array( $a, $z, $a ),
			array(
				'betriebshof_start' => true,
				'betriebshof_ende'  => true,
			)
		);
		if ( is_wp_error( $route ) ) {
			return array( 'fehler' => $route->get_error_message() );
		}
		list( $anfahrt, $hin, $rueck, $heim ) = $route['abschnitte'];
		$strecken = array(
			'anfahrt'    => $anfahrt,
			'hinfahrt'   => $hin,
			'rueckfahrt' => $rueck,
			'heimfahrt'  => $heim,
		);
		$mehrtaegig = $e['zu_datum'] > $e['ab_datum'];
		if ( $mehrtaegig && '1' !== $e['bleibt'] ) {
			$hz = ldm_route( array( $z ), array( 'betriebshof_start' => true ) );
			if ( ! is_wp_error( $hz ) ) {
				$strecken['hof_ziel'] = $hz['gesamt'];
			}
		}
		$k = ldm_kalkulation(
			array(
				'abfahrt'            => $e['ab_datum'] . ' ' . $e['ab_zeit'],
				'rueckfahrt'         => $e['zu_datum'] . ' ' . $e['zu_zeit'],
				'strecken'           => $strecken,
				'bus_bleibt_vor_ort' => '1' === $e['bleibt'],
				'personen'           => max( 1, (int) $e['personen'] ),
			),
			array(
				'bustyp'      => $e['bustyp'],
				'ausstattung' => $e['ausstattung'],
			)
		);
		return array(
			'route'       => $route,
			'kalkulation' => $k,
			'start'       => $a,
			'ziel'        => $z,
		);
	}

	/**
	 * Ergebnis ausgeben.
	 *
	 * @param array $r Ergebnis.
	 */
	private static function ergebnis( array $r ): void {
		if ( isset( $r['fehler'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $r['fehler'] ) . '</p></div>';
			return;
		}
		$route = $r['route'];
		$k     = $r['kalkulation'];
		$namen = array(
			'Anfahrt Betriebshof → Abholort',
			'Hinfahrt Abholort → Ziel',
			'Rückfahrt Ziel → Abholort',
			'Heimfahrt Abholort → Betriebshof',
		);
		echo '<h2>Strecke</h2>';
		if ( $route['hinweis'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $route['hinweis'] ) . '</p></div>';
		}
		echo '<table class="widefat striped ldm-tabelle ldm-schmal"><thead><tr><th>Abschnitt</th><th class="num">km</th><th class="num">Fahrzeit</th><th>Maut-km</th><th>Sondermaut</th></tr></thead><tbody>';
		foreach ( $route['abschnitte'] as $i => $s ) {
			$maut = array();
			foreach ( $s['maut_km'] as $l => $km ) {
				$maut[] = $l . ' ' . number_format( (float) $km, 1, ',', '.' );
			}
			if ( $s['km_a12'] > 0 ) {
				$maut[] = '(davon A12 ' . number_format( (float) $s['km_a12'], 1, ',', '.' ) . ')';
			}
			printf(
				'<tr><td>%s</td><td class="num">%s</td><td class="num">%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( $namen[ $i ] ?? '' ),
				esc_html( number_format( (float) $s['km'], 1, ',', '.' ) ),
				esc_html( self::std( (int) $s['minuten'] ) ),
				esc_html( implode( ' · ', $maut ) ),
				esc_html( implode( ', ', $s['sonderstrecken'] ) )
			);
		}
		echo '</tbody></table>';
		echo '<p class="ldm-klein">Quelle: ' . ( 'route' === $route['quelle'] ? 'OpenRouteService (Busprofil)' : 'Schätzung über die Luftlinie' ) . ' · ' . esc_html( $r['start']['label'] ) . ' → ' . esc_html( $r['ziel']['label'] ) . '</p>';

		if ( ! $k['ok'] ) {
			echo '<div class="notice notice-error inline"><p><b>Keine Kalkulation möglich:</b> ' . esc_html( $k['text'] ?? $k['grund'] ) . '</p></div>';
			return;
		}
		$v      = $k['variante'];
		$vnamen = array(
			'tagesfahrt'     => 'Tagesfahrt',
			'bleibt_vor_ort' => 'Bus bleibt vor Ort',
			'leerfahrten'    => 'Leerfahrten (Bus fährt zwischendurch heim)',
		);
		echo '<h2>Einsatzplanung: ' . esc_html( $vnamen[ $v['schluessel'] ] ?? $v['schluessel'] ) . '</h2>';
		echo '<table class="widefat striped ldm-tabelle ldm-schmal"><thead><tr><th>Tag</th><th>Art</th><th class="num">km</th><th class="num">Lenkzeit</th><th class="num">Einsatz</th><th class="num">Fahrer:innen</th></tr></thead><tbody>';
		foreach ( $v['tage'] as $t ) {
			$d = Kalender::datum( $t['datum'] );
			printf(
				'<tr><td>%s</td><td>%s</td><td class="num">%s</td><td class="num">%s</td><td class="num">%s</td><td class="num">%d</td></tr>',
				esc_html( $d ? wp_date( 'D, d.m.Y', $d->getTimestamp() ) : $t['datum'] ),
				'fahrt' === $t['art'] ? 'Fahrt' : 'vor Ort',
				esc_html( number_format( (float) $t['km'], 1, ',', '.' ) ),
				esc_html( self::std( (int) $t['lenkzeit'] ) ),
				esc_html( self::std( (int) $t['einsatz'] ) ),
				(int) $t['fahrer']
			);
		}
		echo '</tbody></table>';
		foreach ( $k['alternativen'] as $alt ) {
			echo '<p class="ldm-klein">Alternative „' . esc_html( $vnamen[ $alt['variante'] ] ?? $alt['variante'] ) . '“: ' . esc_html( self::eur( $alt['netto'] ) ) . ' netto (teurer)</p>';
		}

		echo '<h2>Rechenweg</h2>';
		foreach ( $k['busse'] as $b ) {
			echo '<h3>' . (int) $b['anzahl'] . ' × ' . esc_html( $b['name'] ) . ' (' . (int) $b['sitze'] . ' Plätze)</h3>';
			echo '<table class="widefat striped ldm-tabelle ldm-schmal"><tbody>';
			foreach ( $b['zeilen'] as $z ) {
				echo '<tr><td>' . esc_html( $z['text'] ) . '</td><td class="num">' . esc_html( self::eur( $z['betrag'] ) ) . '</td></tr>';
			}
			echo '<tr><th>je Bus netto</th><th class="num">' . esc_html( self::eur( $b['netto_je_bus'] ) ) . '</th></tr>';
			echo '</tbody></table>';
			if ( $b['zuschlag']['tage'] ) {
				$t = array();
				foreach ( $b['zuschlag']['tage'] as $zt ) {
					$t[] = $zt['datum'] . ': ' . number_format( $zt['prozent'], 1, ',', '' ) . ' %' . ( $zt['feiertag'] ? ' (' . $zt['feiertag'] . ')' : '' ) . ( $zt['saison'] ? ' (' . $zt['saison'] . ')' : '' );
				}
				echo '<p class="ldm-klein">Zuschläge je Tag: ' . esc_html( implode( ' · ', $t ) ) . '</p>';
			}
		}
		echo '<table class="widefat ldm-tabelle ldm-schmal ldm-summe"><tbody>';
		echo '<tr><td>Summe netto</td><td class="num">' . esc_html( self::eur( $k['netto'] ) ) . '</td></tr>';
		echo '<tr><td>Umsatzsteuer (gewichtet nach km je Land)</td><td class="num">' . esc_html( self::eur( $k['ust'] ) ) . '</td></tr>';
		echo '<tr><th>Summe brutto</th><th class="num">' . esc_html( self::eur( $k['brutto'] ) ) . '</th></tr>';
		echo '</tbody></table>';
		if ( $k['warnungen'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( implode( ' · ', $k['warnungen'] ) ) . '</p></div>';
		}
	}
}
