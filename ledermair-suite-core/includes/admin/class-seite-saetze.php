<?php
/**
 * Kalkulationssätze bearbeiten.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Admin;

use Ledermair\Suite\Core\Saetze;

defined( 'ABSPATH' ) || exit;

/**
 * Seite „Ledermair › Kalkulation“.
 */
final class Seite_Saetze {

	public const SEITE = 'ldm-kalkulation';

	/** Wochentage 1 = Montag. */
	private const TAGE = array(
		1 => 'Montag',
		2 => 'Dienstag',
		3 => 'Mittwoch',
		4 => 'Donnerstag',
		5 => 'Freitag',
		6 => 'Samstag',
		7 => 'Sonntag',
	);

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_ldm_saetze_speichern', array( self::class, 'speichern' ) );
		add_action( 'admin_post_ldm_saetze_zuruecksetzen', array( self::class, 'zuruecksetzen' ) );
	}

	/**
	 * MM-TT → TT.MM.
	 *
	 * @param string $mt MM-TT.
	 */
	private static function tm( string $mt ): string {
		return preg_match( '/^(\d{2})-(\d{2})$/', $mt, $m ) ? $m[2] . '.' . $m[1] . '.' : '';
	}

	/**
	 * Minuten als Hinweis in Stunden.
	 *
	 * @param int $min Minuten.
	 */
	private static function std( int $min ): string {
		return sprintf( '%d:%02d Std.', intdiv( $min, 60 ), $min % 60 );
	}

	/**
	 * Ausgabe.
	 */
	public static function anzeigen(): void {
		$s = Saetze::lesen();
		$z = static fn( string $name, $wert, int $stellen = 2, string $einheit = '' ) => Formular::zahl( $name, $wert, $stellen, $einheit );
		?>
		<div class="wrap ldm-wrap">
			<h1>Kalkulationssätze</h1>
			<p class="ldm-einleitung">Diese Werte gelten für alle Busse und alle Module, die mit der Standard-Kalkulation rechnen (Logik des Sofortangebots). Busbezogene Preise (€/km, €/Std., Mindestpreis) stehen bei den <a href="<?php echo esc_url( admin_url( 'admin.php?page=ldm-bustypen' ) ); ?>">Bustypen</a>. Alle Beträge netto. Beim Speichern wird der vorherige Stand als Sicherung behalten.</p>
			<?php Formular::start( 'ldm_saetze_speichern' ); ?>

			<h2>Betriebshof</h2>
			<table class="form-table" role="presentation">
				<?php
				Formular::zeile( 'Adresse / Ort', Formular::text( 'betriebshof[adresse]', $s['betriebshof']['adresse'] ), 'Start und Ende jeder Fahrt.', 'ldm-betriebshof-adresse' );
				Formular::zeile( 'Koordinaten', $z( 'betriebshof[lat]', $s['betriebshof']['lat'], 6, 'Breite' ) . ' &nbsp; ' . $z( 'betriebshof[lng]', $s['betriebshof']['lng'], 6, 'Länge' ) . Formular::adresssuche( 'ldm-betriebshof-lat', 'ldm-betriebshof-lng', 'ldm-betriebshof-adresse' ), 'Adresse suchen und Treffer anklicken – oder Koordinaten z. B. aus Google Maps eintragen (Rechtsklick auf den Ort).' );
				?>
			</table>

			<h2>Umsatzsteuer</h2>
			<table class="form-table" role="presentation">
				<?php
				$felder = '';
				foreach ( Saetze::LAENDER as $l ) {
					$felder .= '<span class="ldm-paar"><b>' . esc_html( $l ) . '</b> ' . $z( 'ust[' . $l . ']', $s['ust'][ $l ], 2, '%' ) . '</span>';
				}
				Formular::zeile( 'USt.-Satz je Land', $felder, 'Wird nach gefahrenen km je Land gewichtet. Bitte mit der Steuerberatung abstimmen.' );
				?>
			</table>

			<h2>Zeiten</h2>
			<table class="form-table" role="presentation">
				<?php
				$zeit = array(
					'ruestzeit'              => array( 'Rüstzeit je Einsatztag', 'Vor- und Nachbereitung (Fahrzeugcheck, Reinigung).' ),
					'abrechnungstakt'        => array( 'Abrechnung der Einsatzzeit auf volle', 'z. B. 15 = auf Viertelstunden aufrunden.' ),
					'mindesteinsatz'         => array( 'Mindesteinsatz je Tag', '0 = keiner (der Mindestpreis des Bustyps greift trotzdem).' ),
					'mindestzeit_mehrtaegig' => array( 'Mindestzeit je Tag bei mehrtägigen Fahrten', '' ),
					'vorort_zeit_tag'        => array( 'Fahrten am Zielort je Aufenthaltstag (Zeit)', 'Mehrtägig, Bus bleibt vor Ort.' ),
				);
				foreach ( $zeit as $k => [ $label, $hilfe ] ) {
					Formular::zeile( $label, $z( 'zeit[' . $k . ']', $s['zeit'][ $k ], 0, 'Min.' ) . ' <span class="ldm-klein">= ' . esc_html( self::std( (int) $s['zeit'][ $k ] ) ) . '</span>', $hilfe );
				}
				Formular::zeile( 'Fahrten am Zielort je Aufenthaltstag (Strecke)', $z( 'zeit[vorort_km_tag]', $s['zeit']['vorort_km_tag'], 0, 'km' ) );
				?>
			</table>

			<h2>Lenk- und Einsatzzeiten</h2>
			<table class="form-table" role="presentation">
				<?php
				$lenk = array(
					'max_lenkzeit_1' => 'Max. Lenkzeit, 1 Fahrer:in',
					'max_einsatz_1'  => 'Max. Einsatzzeit (Schicht), 1 Fahrer:in',
					'max_lenkzeit_2' => 'Max. Lenkzeit, 2 Fahrer:innen',
					'max_einsatz_2'  => 'Max. Einsatzzeit, 2 Fahrer:innen',
					'pause_nach'     => 'Pause nach Lenkzeit von',
					'pause_dauer'    => 'Dauer der Pause',
				);
				foreach ( $lenk as $k => $label ) {
					Formular::zeile( $label, $z( 'lenkzeit[' . $k . ']', $s['lenkzeit'][ $k ], 0, 'Min.' ) . ' <span class="ldm-klein">= ' . esc_html( self::std( (int) $s['lenkzeit'][ $k ] ) ) . '</span>' );
				}
				Formular::zeile( 'Kosten zweite:r Fahrer:in', $z( 'lenkzeit[zweiter_fahrer_stunde]', $s['lenkzeit']['zweiter_fahrer_stunde'], 2, '€ je Std.' ), 'Wird verrechnet, wenn die Regeln oben eine zweite Person verlangen.' );
				?>
			</table>

			<h2>Zuschläge</h2>
			<table class="form-table" role="presentation">
				<?php
				$felder = '';
				foreach ( self::TAGE as $t => $name ) {
					$felder .= '<span class="ldm-paar"><b>' . esc_html( mb_substr( $name, 0, 2 ) ) . '</b> ' . $z( 'zuschlaege[wochentag][' . $t . ']', $s['zuschlaege']['wochentag'][ $t ], 2, '%' ) . '</span>';
				}
				Formular::zeile( 'Je Wochentag', $felder, 'Aufschlag auf km- und Zeitpreis. Negative Werte = Rabatt.' );
				Formular::zeile( 'An Feiertagen', $z( 'zuschlaege[feiertag]', $s['zuschlaege']['feiertag'], 2, '%' ), 'Österreichische gesetzliche Feiertage (inkl. Ostern, Pfingsten, Fronleichnam) werden automatisch erkannt. Es zählt der höhere Wert: Wochentag oder Feiertag.' );
				Formular::zeile( 'Zusätzliche Feiertage', Formular::textbereich( 'zuschlaege[zusatz_feiertage]', implode( "\n", array_map( array( self::class, 'tm' ), $s['zuschlaege']['zusatz_feiertage'] ) ), 3 ), 'Ein Tag je Zeile, Format TT.MM. (z. B. 24.12.).' );
				Formular::zeile( 'Nachtzuschlag', Formular::text( 'zuschlaege[nacht_von]', $s['zuschlaege']['nacht_von'], array( 'class' => 'small-text', 'placeholder' => '00:00' ) ) . ' bis ' . Formular::text( 'zuschlaege[nacht_bis]', $s['zuschlaege']['nacht_bis'], array( 'class' => 'small-text', 'placeholder' => '05:00' ) ) . ' Uhr: ' . $z( 'zuschlaege[nacht_prozent]', $s['zuschlaege']['nacht_prozent'], 2, '%' ), 'Optional (aus den Ausflugszielen). Das Sofortangebot kennt keinen Nachtzuschlag – 0 % = rechnet wie das Sofortangebot.' );
				?>
			</table>

			<h2>Saisonen</h2>
			<p>Auf- oder Abschlag in einem Zeitraum (jedes Jahr gleich). Zeitraum über den Jahreswechsel, z. B. 20.12. bis 06.01., ist möglich.</p>
			<table class="widefat ldm-wiederholen" data-ldm-wiederholen>
				<thead><tr><th>Name</th><th>von (TT.MM.)</th><th>bis (TT.MM.)</th><th>Auf-/Abschlag</th><th></th></tr></thead>
				<tbody>
				<?php foreach ( $s['saisonen'] as $i => $sa ) : ?>
					<?php self::saison_zeile( (string) $i, $sa ); ?>
				<?php endforeach; ?>
				</tbody>
				<template><?php self::saison_zeile( '__i__', array( 'name' => '', 'von' => '', 'bis' => '', 'prozent' => 0 ) ); ?></template>
			</table>
			<p><button type="button" class="button" data-ldm-zeile-neu>+ Saison hinzufügen</button></p>

			<h2>Maut</h2>
			<table class="widefat ldm-tabelle ldm-maut">
				<thead><tr><th>Land</th><th>2 Achsen</th><th>3 Achsen</th><th>4 Achsen</th></tr></thead>
				<tbody>
				<?php foreach ( Saetze::LAENDER as $l ) : ?>
					<tr><th><?php echo esc_html( $l ); ?></th>
					<?php foreach ( Saetze::ACHSEN as $a ) : ?>
						<td><?php echo $z( 'maut[tarife][' . $l . '][' . $a . ']', $s['maut']['tarife'][ $l ][ $a ], 4, '€/km' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description">€ netto je mautpflichtigem km. Ein Bustyp kann für Österreich einen eigenen Satz haben (Bustyp › „Eigener Mautsatz“).</p>
			<table class="form-table" role="presentation">
				<?php Formular::zeile( 'Zuschlag A12 Unterinntal', $z( 'maut[zuschlag_a12_prozent]', $s['maut']['zuschlag_a12_prozent'], 2, '%' ), 'Aufschlag auf den Österreich-Satz für die km zwischen Kufstein und Innsbruck-Amras (lt. ASFINAG derzeit 25 %).' ); ?>
			</table>
			<h3>Sondermaut-Strecken</h3>
			<p>Pauschalbetrag je Durchfahrt (z. B. Brenner, Felbertauern, Arlberg). Wird fällig, wenn die berechnete Route am <b>Prüfpunkt</b> vorbeiführt (Breite/Länge mit Umkreis, z. B. die Mautstelle) oder die Fahrt einen der genannten <b>Orte</b> als Ziel hat.</p>
			<table class="widefat ldm-wiederholen" data-ldm-wiederholen>
				<thead><tr><th>Strecke</th><th>Betrag 2 Achsen</th><th>Betrag 3+ Achsen</th><th>Orte (kommagetrennt)</th><th>Prüfpunkt Breite / Länge / Umkreis (m)</th><th></th></tr></thead>
				<tbody>
				<?php foreach ( $s['maut']['sonderstrecken'] as $i => $st ) : ?>
					<?php self::strecke_zeile( (string) $i, $st ); ?>
				<?php endforeach; ?>
				</tbody>
				<template><?php self::strecke_zeile( '__i__', array( 'name' => '', 'betrag_2' => 0, 'betrag_3' => 0, 'orte' => array(), 'lat' => null, 'lng' => null, 'radius' => 300 ) ); ?></template>
			</table>
			<p><button type="button" class="button" data-ldm-zeile-neu>+ Strecke hinzufügen</button></p>

			<h2>Schätzung ohne Routenplaner</h2>
			<table class="form-table" role="presentation">
				<?php
				Formular::zeile( 'Umwegfaktor zur Luftlinie', $z( 'schaetzung[umwegfaktor]', $s['schaetzung']['umwegfaktor'], 2 ), 'Nur wenn OpenRouteService nicht erreichbar ist: Straßen-km = Luftlinie × Faktor.' );
				Formular::zeile( 'Durchschnittsgeschwindigkeit', $z( 'schaetzung[geschwindigkeit]', $s['schaetzung']['geschwindigkeit'], 0, 'km/h' ) );
				Formular::zeile( 'Autobahnanteil (für die Maut)', $z( 'schaetzung[autobahnanteil]', $s['schaetzung']['autobahnanteil'], 2, '%' ) );
				?>
			</table>

			<h2>Freigabe</h2>
			<table class="form-table" role="presentation">
				<?php Formular::zeile( 'Geprüft', Formular::janein( 'geprueft', (bool) $s['geprueft'], 'Ich habe die Sätze geprüft – sie sind keine Platzhalter mehr.' ), 'Solange nicht angehakt, erscheint im Admin ein Hinweis.' ); ?>
			</table>
			<?php submit_button( 'Kalkulationssätze speichern' ); ?>
			</form>
			<?php if ( false !== get_option( Saetze::OPTION . '_vorher', false ) ) : ?>
				<p><?php echo Formular::knopf( 'ldm_saetze_zuruecksetzen', array(), 'Vorherigen Stand wiederherstellen', 'Die aktuellen Sätze durch den Stand vor dem letzten Speichern ersetzen?', 'ldm-link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Zeile Saison.
	 *
	 * @param string               $i  Index.
	 * @param array<string, mixed> $sa Saison.
	 */
	private static function saison_zeile( string $i, array $sa ): void {
		$n = 'saisonen[' . $i . ']';
		echo '<tr><td>' . Formular::text( $n . '[name]', $sa['name'], array( 'class' => 'regular-text', 'id' => false ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td>' . Formular::text( $n . '[von]', self::tm( (string) $sa['von'] ), array( 'class' => 'small-text', 'placeholder' => 'TT.MM.', 'id' => false ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td>' . Formular::text( $n . '[bis]', self::tm( (string) $sa['bis'] ), array( 'class' => 'small-text', 'placeholder' => 'TT.MM.', 'id' => false ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td>' . Formular::text( $n . '[prozent]', Formular::dez( (float) $sa['prozent'] ), array( 'class' => 'small-text', 'inputmode' => 'decimal', 'id' => false ) ) . ' %</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td><button type="button" class="button-link ldm-entfernen" data-ldm-zeile-weg aria-label="Zeile entfernen">✕</button></td></tr>';
	}

	/**
	 * Zeile Sondermaut.
	 *
	 * @param string               $i  Index.
	 * @param array<string, mixed> $st Strecke.
	 */
	private static function strecke_zeile( string $i, array $st ): void {
		$n = 'maut[sonderstrecken][' . $i . ']';
		echo '<tr><td>' . Formular::text( $n . '[name]', $st['name'], array( 'class' => 'regular-text', 'id' => false ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td>' . Formular::text( $n . '[betrag_2]', Formular::dez( (float) $st['betrag_2'] ), array( 'class' => 'small-text', 'inputmode' => 'decimal', 'id' => false ) ) . ' €</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td>' . Formular::text( $n . '[betrag_3]', Formular::dez( (float) $st['betrag_3'] ), array( 'class' => 'small-text', 'inputmode' => 'decimal', 'id' => false ) ) . ' €</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td>' . Formular::text( $n . '[orte]', implode( ', ', (array) $st['orte'] ), array( 'class' => 'large-text', 'id' => false ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td class="ldm-nowrap">' . Formular::text( $n . '[lat]', null === ( $st['lat'] ?? null ) ? '' : Formular::dez( (float) $st['lat'], 5 ), array( 'class' => 'ldm-zahl', 'inputmode' => 'decimal', 'id' => false, 'placeholder' => 'Breite' ) )
			. ' ' . Formular::text( $n . '[lng]', null === ( $st['lng'] ?? null ) ? '' : Formular::dez( (float) $st['lng'], 5 ), array( 'class' => 'ldm-zahl', 'inputmode' => 'decimal', 'id' => false, 'placeholder' => 'Länge' ) )
			. ' ' . Formular::text( $n . '[radius]', (string) (int) ( $st['radius'] ?? 300 ), array( 'class' => 'small-text', 'inputmode' => 'numeric', 'id' => false ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td><button type="button" class="button-link ldm-entfernen" data-ldm-zeile-weg aria-label="Zeile entfernen">✕</button></td></tr>';
	}

	/**
	 * Speichern.
	 */
	public static function speichern(): void {
		Admin::pruefen( 'ldm_saetze_bearbeiten', 'ldm_saetze_speichern' );
		$p = Admin::post();
		// Leere Listen ausdrücklich setzen, sonst kämen die Startwerte zurück.
		$p['saisonen']                       = array_values( (array) ( $p['saisonen'] ?? array() ) );
		$p['maut']                           = (array) ( $p['maut'] ?? array() );
		$p['maut']['sonderstrecken']         = array_values( (array) ( $p['maut']['sonderstrecken'] ?? array() ) );
		$p['zuschlaege']                     = (array) ( $p['zuschlaege'] ?? array() );
		$p['zuschlaege']['zusatz_feiertage'] = (string) ( $p['zuschlaege']['zusatz_feiertage'] ?? '' );
		foreach ( $p['saisonen'] as &$sa ) {
			foreach ( array( 'von', 'bis' ) as $k ) {
				$mt       = Saetze::monatstage( array( (string) ( $sa[ $k ] ?? '' ) ) );
				$sa[ $k ] = $mt[0] ?? '';
			}
		}
		unset( $sa );
		$verworfen = count( array_filter( $p['saisonen'], static fn( $sa ) => '' !== trim( (string) ( $sa['name'] ?? '' ) ) && ( '' === $sa['von'] || '' === $sa['bis'] ) ) );
		Saetze::speichern( $p );
		Admin::melden( 'Kalkulationssätze gespeichert.' );
		if ( $verworfen ) {
			Admin::melden( sprintf( '%d Saison(en) wurden nicht übernommen, weil „von“ oder „bis“ kein gültiges Datum (TT.MM.) war.', $verworfen ), 'warning' );
		}
		Admin::zurueck( self::SEITE );
	}

	/**
	 * Vorherigen Stand wiederherstellen.
	 */
	public static function zuruecksetzen(): void {
		Admin::pruefen( 'ldm_saetze_bearbeiten', 'ldm_saetze_zuruecksetzen' );
		$vorher = get_option( Saetze::OPTION . '_vorher', null );
		if ( is_array( $vorher ) ) {
			Saetze::speichern( $vorher );
			Admin::melden( 'Vorheriger Stand wiederhergestellt. (Der Stand davor ist jetzt die neue Sicherung.)' );
		}
		Admin::zurueck( self::SEITE );
	}
}
