<?php
/**
 * E-Mails über die zentrale E-Mail des Core (Ledermair › E-Mail): Texte, Empfänger und Protokoll werden dort gepflegt.
 */

namespace Ledermair\Oldtimer;

defined( 'ABSPATH' ) || exit;

final class Mails {

	public const MODUL = 'Oldtimer';

	public static function init(): void {
		add_action( 'ldm_module_registrieren', array( self::class, 'anmelden' ), 20 );
	}

	public static function anmelden(): void {
		if ( ! Plugin::core_ok() ) {
			return;
		}
		$p = array(
			'nr'       => 'Nummer der Anfrage',
			'name'     => 'Name',
			'fahrzeug' => 'Oldtimer',
			'termin'   => 'Tag und Uhrzeit',
			'anlass'   => 'Anlass',
			'preis'    => 'Richtpreis inkl. USt.',
		);
		$g = 'Oldtimer-Anfragen';
		$v = array(
			'ot_anfrage_kunde'  => array(
				'name'         => 'Anfrage: Bestätigung an den Kunden',
				'beschreibung' => 'Gleich nach dem Absenden. Eingangsbestätigung der unverbindlichen Anfrage – noch keine Buchung; der Termin ist vorgemerkt.',
				'betreff'      => 'Ihre unverbindliche Oldtimer-Anfrage {nr} – {fahrzeug} am {termin}',
				'text'         => '<p>Guten Tag {name},</p><p>vielen Dank für Ihre Anfrage!</p><p><b>Bitte beachten: Das ist noch keine Buchung.</b> Wir haben den <b>{fahrzeug}</b> für Sie vorgemerkt, prüfen Ihre Angaben und schicken Ihnen in Kürze ein Angebot. Verbindlich gebucht ist die Fahrt erst, wenn Sie unser Angebot annehmen und Sie unsere Buchungsbestätigung erhalten.</p><h3>Ihre Angaben</h3><p>{angaben}</p><h3>Richtpreis (unverbindlich)</h3><p>{rechnung}</p><p><small>Stornobedingungen nach der Buchung: {stornobedingungen}</small></p>{signatur}',
				'platzhalter'  => $p + array( 'angaben' => 'Tabelle mit den Angaben', 'rechnung' => 'Richtpreis mit Pauschale, Mehrkilometern und -stunden', 'stornobedingungen' => 'Stornobedingungen (Ledermair › Stornobedingungen)' ),
			),
			'ot_anfrage_intern' => array(
				'name'         => 'Anfrage: an das Team',
				'beschreibung' => 'Jede neue Anfrage mit Rechenweg. „Antworten“ geht an den Kunden.',
				'empfaenger'   => 'intern',
				'betreff'      => 'Neue Oldtimer-Anfrage {nr}: {fahrzeug} am {termin}',
				'text'         => '<p>Neue Anfrage von <b>{name}</b> ({anlass}).</p><p>{angaben}</p><h3>Rechenweg</h3><p>{rechenweg}</p><p>{backend}</p>',
				'platzhalter'  => $p + array( 'angaben' => 'Tabelle mit den Angaben', 'rechenweg' => 'Rechenweg mit Sätzen (nur intern)', 'backend' => 'Link „Im Backend öffnen“' ),
			),
			'ot_bestaetigt'     => array(
				'name'         => 'Buchung bestätigt',
				'beschreibung' => 'Wenn das Team die Anfrage auf „Gebucht“ stellt und „Bestätigung senden“ anhakt.',
				'betreff'      => 'Bestätigung: {fahrzeug} am {termin} ({nr})',
				'text'         => '<p>Guten Tag {name},</p><p>wir freuen uns: Ihre Fahrt mit dem <b>{fahrzeug}</b> ist fix gebucht.</p><p>{angaben}</p><p>Preis: <b>{preis}</b></p><h3>Stornobedingungen</h3><p>{stornobedingungen}</p><p>Bei Fragen erreichen Sie uns jederzeit.</p>{signatur}',
				'platzhalter'  => $p + array( 'angaben' => 'Tabelle mit den Angaben', 'stornobedingungen' => 'Stornobedingungen (Ledermair › Stornobedingungen)' ),
			),
			'ot_storniert'      => array( // ab 1.4.0
				'name'         => 'Gebuchte Fahrt storniert',
				'beschreibung' => 'Wenn das Team eine gebuchte Fahrt auf „Abgesagt“ stellt und „Stornierung senden“ anhakt – mit Stornogebühr laut Stornobedingungen.',
				'betreff'      => 'Stornierung: {fahrzeug} am {termin} ({nr})',
				'text'         => '<p>Guten Tag {name},</p><p>Ihre Fahrt mit dem <b>{fahrzeug}</b> am {termin} ist storniert.</p><p>{storno_abrechnung}</p><p>Bei Fragen erreichen Sie uns jederzeit.</p>{signatur}',
				'platzhalter'  => $p + array( 'storno_abrechnung' => 'Stornogebühr bzw. Hinweis „keine Kosten“' ),
			),
		);
		foreach ( $v as $k => $x ) {
			ldm_mail_vorlage_registrieren( $k, $x + array( 'modul' => self::MODUL, 'format' => 'html', 'gruppe' => $g ) );
		}
	}

	/** Termin als Text, z. B. „Sa, 14.06.2027, 10:00–17:00 Uhr“. */
	public static function termin( array $a ): string {
		$tage = array( 1 => 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So' );
		$t    = strtotime( $a['datum'] . ' 12:00:00 UTC' );
		return $tage[ (int) gmdate( 'N', $t ) ] . ', ' . gmdate( 'd.m.Y', $t ) . ', ' . $a['beginn'] . '–' . $a['ende'] . ' Uhr';
	}

	private static function tabelle( array $zeilen ): string {
		$h = '<table cellpadding="6" cellspacing="0" style="border-collapse:collapse;width:100%">';
		foreach ( $zeilen as [ $k, $v ] ) {
			$h .= '<tr><td style="border-bottom:1px solid #e5e7eb;color:#52606d;width:38%;vertical-align:top">' . esc_html( $k ) . '</td><td style="border-bottom:1px solid #e5e7eb">' . nl2br( esc_html( (string) $v ) ) . '</td></tr>';
		}
		return $h . '</table>';
	}

	public static function angaben( array $a ): string {
		$o     = $a['orte'];
		$route = array( 'Abholung: ' . ( $o['abholort']['label'] ?? '' ) );
		foreach ( (array) ( $o['stationen'] ?? array() ) as $st ) {
			$route[] = 'Station: ' . $st['label'];
		}
		$route[] = 'Ende: ' . ( $o['ziel']['label'] ?? '' );
		$z = array(
			array( 'Oldtimer', Einstellungen::name( (string) $a['bustyp'] ) ),
			array( 'Termin', self::termin( $a ) ),
			array( 'Anlass', $a['anlass'] ),
			array( 'Personen', (string) $a['personen'] ),
			array( 'Strecke', implode( "\n", $route ) ),
			array( 'Name', $a['name'] ),
		);
		if ( '' !== (string) $a['firma'] ) {
			$z[] = array( 'Firma / Brautpaar', $a['firma'] );
		}
		$z[] = array( 'E-Mail', $a['email'] );
		$z[] = array( 'Telefon', $a['telefon'] );
		if ( '' !== trim( (string) $a['nachricht'] ) ) {
			$z[] = array( 'Nachricht', $a['nachricht'] );
		}
		return self::tabelle( $z );
	}

	public static function rechnung( array $zeilen, float $summe, bool $auf_anfrage ): string {
		$z = array();
		foreach ( $zeilen as $r ) {
			$z[] = array( $r['text'], null === $r['betrag'] ? 'im Angebot' : Einstellungen::euro( (float) $r['betrag'] ) );
		}
		$z[] = array( $auf_anfrage ? 'Summe (ohne Mehrstunden)' : 'Richtpreis inkl. USt.', Einstellungen::euro( $summe ) );
		return self::tabelle( $z );
	}

	private static function zahl( $z ): string {
		return number_format( (float) $z, 1, ',', '.' );
	}

	private static function rechenweg( array $a ): string {
		$r = (array) $a['rechnung'];
		$z = array(
			array( 'Zählweise', 'abholort' === ( $r['zaehlung'] ?? '' ) ? 'ab Abholort' : 'ab/bis Betriebshof' ),
			array( 'Strecke', sprintf( '%s km gesamt (Kunde %s km), gerechnet %s km, inkl. %d km → %d Mehr-km × € %s', self::zahl( $r['km_gesamt'] ?? 0 ), self::zahl( $r['km_kunde'] ?? 0 ), self::zahl( $a['km'] ), $r['inkl_km'] ?? 0, $r['mehr_km'] ?? 0, number_format( (float) ( $r['satz_km'] ?? 0 ), 2, ',', '.' ) ) ),
			array( 'Zeit', sprintf( '%d min gerechnet (Anfahrt %d, Heimfahrt %d), inkl. %d h → %d Mehrstunde(n) × € %s', $a['minuten'], $r['anfahrt'] ?? 0, $r['heimfahrt'] ?? 0, $r['inkl_stunden'] ?? 0, $r['mehr_std'] ?? 0, number_format( (float) ( $r['satz_std'] ?? 0 ), 2, ',', '.' ) ) ),
			array( 'Pauschale netto', Einstellungen::euro( (float) ( $r['pauschale_netto'] ?? 0 ) ) ),
			array( 'Summe netto / brutto', Einstellungen::euro( (float) ( $r['netto'] ?? 0 ) ) . ' / ' . Einstellungen::euro( (float) $a['preis_brutto'] ) . ' (USt. ' . ( $r['ust'] ?? '' ) . ' %)' ),
			array( 'Reserviert', substr( $a['block_von'], 11, 5 ) . ' – ' . substr( $a['block_bis'], 11, 5 ) . ( substr( $a['block_bis'], 0, 10 ) !== substr( $a['block_von'], 0, 10 ) ? ' (Folgetag)' : '' ) . ' inkl. Puffer ' . ( $r['puffer'] ?? 0 ) . ' min' ),
		);
		return self::tabelle( $z );
	}

	private static function werte( array $a ): array {
		return array(
			'nr'       => $a['nr'],
			'name'     => $a['name'],
			'fahrzeug' => Einstellungen::name( (string) $a['bustyp'] ),
			'termin'   => self::termin( $a ),
			'anlass'   => $a['anlass'],
			'preis'    => Einstellungen::euro( (float) $a['preis_brutto'] ),
			'stornobedingungen' => ( $sb = Einstellungen::storno() ) ? $sb['name'] . ': ' . $sb['text'] . '.' : 'laut unseren AGB',
		);
	}

	/** ab 1.4.0: Stornierung einer gebuchten Fahrt */
	public static function storniert( array $a ): bool {
		$g = (float) ( $a['storno_gebuehr'] ?? 0 );
		$t = $g > 0 ? 'Laut unseren Stornobedingungen fällt eine Stornogebühr von <b>' . esc_html( Einstellungen::euro( $g ) ) . '</b> an' . ( '' !== (string) ( $a['storno_text'] ?? '' ) ? ' (' . esc_html( (string) $a['storno_text'] ) . ')' : '' ) . '. Die Rechnung dazu erhalten Sie gesondert.' : 'Es entstehen Ihnen keine Kosten.';
		return ldm_mail( 'ot_storniert', $a['email'], self::werte( $a ), array( 'html' => array( 'storno_abrechnung' => $t ), 'modul' => self::MODUL, 'bezug' => 'Anfrage ' . $a['nr'], 'antwort_an' => (string) ldm_einstellung( 'email', '' ) ) );
	}

	public static function neue_anfrage( array $a ): void {
		$r      = (array) $a['rechnung'];
		$angab  = self::angaben( $a );
		$rech   = self::rechnung( (array) ( $r['zeilen'] ?? array() ), (float) $a['preis_brutto'], ! empty( $r['auf_anfrage'] ) );
		$bezug  = 'Anfrage ' . $a['nr'];
		ldm_mail( 'ot_anfrage_kunde', $a['email'], self::werte( $a ), array( 'html' => array( 'angaben' => $angab, 'rechnung' => $rech ), 'modul' => self::MODUL, 'bezug' => $bezug, 'antwort_an' => (string) ldm_einstellung( 'email', '' ) ) );
		$link = admin_url( 'admin.php?page=' . Admin::SLUG . '&anfrage=' . (int) $a['id'] );
		ldm_mail( 'ot_anfrage_intern', '', self::werte( $a ), array( 'html' => array( 'angaben' => $angab, 'rechenweg' => self::rechenweg( $a ) . $rech, 'backend' => '<a href="' . esc_url( $link ) . '">Im Backend öffnen</a>' ), 'modul' => self::MODUL, 'bezug' => $bezug, 'antwort_an' => $a['email'] ) );
	}

	public static function bestaetigung( array $a ): bool {
		return ldm_mail( 'ot_bestaetigt', $a['email'], self::werte( $a ), array( 'html' => array( 'angaben' => self::angaben( $a ) ), 'modul' => self::MODUL, 'bezug' => 'Anfrage ' . $a['nr'], 'antwort_an' => (string) ldm_einstellung( 'email', '' ) ) );
	}
}
