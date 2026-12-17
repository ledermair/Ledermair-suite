<?php
/**
 * Allgemeine Einstellungen (Firma, Kontakt, Bank, Rechtliches, Darstellung).
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Option „ldm_einstellungen“.
 */
final class Einstellungen {

	public const OPTION = 'ldm_einstellungen';

	/**
	 * Felder: Schlüssel => [Bezeichnung, Typ, Startwert, Hilfetext, Gruppe].
	 *
	 * @return array<string, array{0: string, 1: string, 2: mixed, 3: string, 4: string}>
	 */
	public static function felder(): array {
		return array(
			'firma'                  => array( 'Firmenname', 'text', 'Ledermair Reisen', '', 'Firma & Kontakt' ),
			'strasse'                => array( 'Straße', 'text', '', '', 'Firma & Kontakt' ),
			'plz'                    => array( 'PLZ', 'text', '', '', 'Firma & Kontakt' ),
			'ort'                    => array( 'Ort', 'text', 'Schwaz', '', 'Firma & Kontakt' ),
			'telefon'                => array( 'Telefon', 'text', '05242 66 3 55', 'Erscheint in E-Mails und als Kontakthinweis, falls ein Rechner nicht verfügbar ist.', 'Firma & Kontakt' ),
			'email'                  => array( 'Kontakt-E-Mail', 'email', 'reisen@ledermair.at', 'Für Kunden sichtbar.', 'Firma & Kontakt' ),
			'email_benachrichtigung' => array( 'Benachrichtigungen an', 'email', 'reisen@ledermair.at', 'Standard-Adresse für E-Mails an das Team. Je E-Mail-Vorlage lässt sich unter „E-Mail“ eine andere Adresse eintragen.', 'E-Mail' ),
			'absender_name'          => array( 'Absender-Name', 'text', 'Ledermair Reisen', '', 'E-Mail' ),
			'absender_email'         => array( 'Absender-Adresse', 'email', '', 'Leer = Standard von WordPress bzw. vom SMTP-Plugin. Der Versand läuft immer über WordPress (z. B. „WP Mail SMTP“).', 'E-Mail' ),
			'mail_signatur'          => array( 'Signatur', 'editor', '<p>Herzliche Grüße<br>Ihr Team von Ledermair Reisen</p>', 'Steht unter jeder E-Mail an Kund:innen (Platzhalter {signatur}).', 'E-Mail' ),
			'mail_fusszeile'         => array( 'Fußzeile', 'editor', '', 'Klein am Ende jeder E-Mail, z. B. Firmenbuch, UID. Leer = Firma, Adresse, Telefon und E-Mail aus „Firma & Kontakt“.', 'E-Mail' ),
			'mail_protokoll_tage'    => array( 'Versandprotokoll aufbewahren (Tage)', 'zahl', 365, 'Danach werden Einträge im Protokoll automatisch gelöscht (Datenschutz).', 'E-Mail' ),
			'bank_inhaber'           => array( 'Kontoinhaber', 'text', '', '', 'Bankverbindung' ),
			'bank_name'              => array( 'Bank', 'text', '', '', 'Bankverbindung' ),
			'iban'                   => array( 'IBAN', 'iban', '', '', 'Bankverbindung' ),
			'bic'                    => array( 'BIC', 'text', '', '', 'Bankverbindung' ),
			// ab 0.13.0: Zahlungsabwicklung für alle Module
			'zahlungsziel_tage'      => array( 'Rechnung: zahlbar innerhalb von … Tagen', 'zahl', 14, 'Nach der Buchung.', 'Zahlungen' ),
			'zahlung_spaetestens_tage' => array( 'Rechnung: spätestens … Tage vor der Leistung', 'zahl', 7, 'Vor Reise bzw. Fahrt. Es gilt die frühere der beiden Fristen.', 'Zahlungen' ),
			'paypal_aktiv'           => array( 'PayPal anbieten', 'janein', false, 'Module mit Online-Zahlung (z. B. Reisebuchung) zeigen den PayPal-Button. Zugangsdaten: developer.paypal.com › Apps & Credentials › App anlegen.', 'Zahlungen' ),
			'paypal_test'            => array( 'PayPal-Testmodus (Sandbox, Spielgeld)', 'janein', true, 'Für den Testserver angehakt lassen. Für echte Zahlungen Haken entfernen und die Live-Zugangsdaten eintragen.', 'Zahlungen' ),
			'paypal_client_id'       => array( 'PayPal Client-ID', 'text', '', 'Alternativ als Konstante LDM_PAYPAL_CLIENT_ID in wp-config.php.', 'Zahlungen' ),
			'paypal_secret'          => array( 'PayPal Secret', 'geheim', '', 'Wird nie angezeigt. Alternativ als Konstante LDM_PAYPAL_SECRET in wp-config.php.', 'Zahlungen' ),
			'paypal_reservierung'    => array( 'Reservierung während der PayPal-Zahlung (Minuten)', 'zahl', 15, 'So lange bleiben Plätze bzw. Termine für den Kunden reserviert (5–60).', 'Zahlungen' ),
			'agb_url'                => array( 'Link zu den AGB', 'url', '', '', 'Rechtliches' ),
			'agb_version'            => array( 'Version der AGB', 'text', '1', 'Bei jeder inhaltlichen Änderung erhöhen – Module speichern, welcher Version zugestimmt wurde.', 'Rechtliches' ),
			'datenschutz_url'        => array( 'Link zur Datenschutzerklärung', 'url', '', '', 'Rechtliches' ),
			'agb_text'               => array( 'Text der AGB/Reisebedingungen', 'editor', '', 'Leer lassen = der Text wird automatisch von der Seite „Link zu den AGB“ gelesen (alle 12 Stunden neu). Nur ausfüllen, wenn im Fenster ein anderer Text stehen soll.', 'Rechtliches' ),
			'datenschutz_text'       => array( 'Text der Datenschutzerklärung', 'editor', '', 'Leer lassen = automatisch von der Seite „Link zur Datenschutzerklärung“.', 'Rechtliches' ),
			'rechtstexte_fenster'    => array( 'AGB und Datenschutz im Fenster öffnen', 'janein', true, 'Links auf diese beiden Seiten öffnen in allen Formularen und Buchungen ein Fenster mit dem Text und „Akzeptieren“ – das Häkchen wird dann gesetzt.', 'Rechtliches' ),
			'datenschutz_version'    => array( 'Version der Datenschutzerklärung', 'text', '1', '', 'Rechtliches' ),
			'ors_key'                => array( 'OpenRouteService-Schlüssel', 'geheim', '', 'Für Routen mit echten Straßen-km, Maut-km und km je Land (kostenlos auf openrouteservice.org › Dashboard › Token). Alternativ als Konstante LDM_ORS_KEY in wp-config.php. Ohne Schlüssel wird mit der Luftlinie geschätzt.', 'Route & Adresssuche' ),
			'fahrzeitfaktor'         => array( 'Faktor auf die Fahrzeit', 'zahl', 1.0, 'z. B. 1,1 = Bus braucht 10 % länger als von OpenRouteService berechnet.', 'Route & Adresssuche' ),
			'laender'                => array( 'Länder für die Adresssuche', 'text', 'AT,DE,IT,CH,LI', 'Ländercodes, kommagetrennt.', 'Route & Adresssuche' ),
			'ors_url'                => array( 'Adresse OpenRouteService', 'url', '', 'Nur ändern, wenn OpenRouteService umzieht. Leer = Standard (api.heigit.org/openrouteservice).', 'Route & Adresssuche' ),
			'photon_url'             => array( 'Adresse Adresssuche (Photon)', 'url', '', 'Leer = öffentlicher Server photon.komoot.io.', 'Route & Adresssuche' ),
			'farbe'                  => array( 'Markenfarbe', 'farbe', '#1d4e89', 'Für Schaltflächen und Überschriften in den Modulen.', 'Darstellung' ),
			'logo_id'                => array( 'Logo', 'bild', 0, 'Für E-Mails und PDF-Angebote.', 'Darstellung' ),
			'testmodus'              => array( 'Testmodus', 'janein', false, 'Hinweis „Testsystem“ in allen Modulen anzeigen (z. B. auf wordpress.webscrew.de).', 'System' ),
			'daten_loeschen'         => array( 'Daten beim Löschen entfernen', 'janein', false, 'Nur wenn angehakt, entfernt „Plugin löschen“ Bustypen, Fahrzeuge, Sätze und Einstellungen. Deaktivieren löscht nie etwas.', 'System' ),
		);
	}

	/**
	 * Ab 0.13.0: Werte eines Moduls einmalig übernehmen – nur leere bzw. noch nie gespeicherte Felder.
	 *
	 * @param array<string, mixed> $werte Schlüssel => Wert.
	 * @return string[] übernommene Schlüssel.
	 */
	public static function uebernehmen( array $werte ): array {
		$roh    = get_option( self::OPTION, array() );
		$roh    = is_array( $roh ) ? $roh : array();
		$felder = self::felder();
		$neu    = self::lesen();
		$liste  = array();
		foreach ( $werte as $k => $v ) {
			if ( ! isset( $felder[ $k ] ) || null === $v || '' === $v ) {
				continue;
			}
			$leer = in_array( $felder[ $k ][1], array( 'janein', 'zahl' ), true ) ? ! array_key_exists( $k, $roh ) : '' === trim( (string) ( $roh[ $k ] ?? '' ) );
			if ( $leer ) {
				$neu[ $k ] = $v;
				$liste[]   = $k;
			}
		}
		if ( $liste ) {
			update_option( self::OPTION, self::bereinigen( $neu ), false );
			do_action( 'ldm_einstellungen_gespeichert', self::lesen() );
		}
		return $liste;
	}

	/**
	 * Option anlegen, falls sie fehlt.
	 */
	public static function anlegen_falls_fehlt(): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::bereinigen( array() ), '', false );
		}
	}

	/**
	 * Alle Einstellungen.
	 *
	 * @return array<string, mixed>
	 */
	public static function lesen(): array {
		$g   = get_option( self::OPTION, array() );
		$g   = is_array( $g ) ? $g : array();
		$out = array();
		foreach ( self::felder() as $k => $f ) {
			$out[ $k ] = array_key_exists( $k, $g ) ? $g[ $k ] : $f[2];
		}
		return $out;
	}

	/**
	 * Eine Einstellung.
	 *
	 * @param string $k       Schlüssel.
	 * @param mixed  $standard Rückgabe, wenn unbekannt.
	 * @return mixed
	 */
	public static function wert( string $k, $standard = null ) {
		$alle = self::lesen();
		return array_key_exists( $k, $alle ) ? $alle[ $k ] : $standard;
	}

	/**
	 * Speichern.
	 *
	 * @param array<string, mixed> $d Eingaben.
	 * @return array<string, mixed>
	 */
	public static function speichern( array $d ): array {
		$neu = self::bereinigen( $d );
		update_option( self::OPTION, $neu, false );
		do_action( 'ldm_einstellungen_gespeichert', $neu );
		return $neu;
	}

	/**
	 * Werte prüfen.
	 *
	 * @param array<string, mixed> $d Eingaben.
	 * @return array<string, mixed>
	 */
	public static function bereinigen( array $d ): array {
		$out   = array();
		$jetzt = get_option( self::OPTION, array() );
		$jetzt = is_array( $jetzt ) ? $jetzt : array();
		foreach ( self::felder() as $k => $f ) {
			$v = $d[ $k ] ?? $f[2];
			switch ( $f[1] ) {
				case 'geheim':
					// Leeres Feld = gespeicherten Wert behalten (Schlüssel werden nie angezeigt).
					$v = trim( sanitize_text_field( (string) $v ) );
					if ( '' === $v && empty( $d[ $k . '_loeschen' ] ) ) {
						$v = (string) ( $jetzt[ $k ] ?? '' );
					}
					break;
				case 'zahl':
					$v = Bustypen::zahl( $v ) ?: (float) $f[2];
					break;
				case 'email':
					$v = sanitize_email( (string) $v );
					break;
				case 'url':
					$v = esc_url_raw( trim( (string) $v ) );
					break;
				case 'iban':
					$v = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $v ) );
					$v = trim( chunk_split( $v, 4, ' ' ) );
					break;
				case 'farbe':
					$v = sanitize_hex_color( (string) $v ) ?: (string) $f[2];
					break;
				case 'bild':
					$v = max( 0, (int) $v );
					break;
				case 'janein':
					$v = ! empty( $v );
					break;
				case 'mehrzeilig':
					$v = sanitize_textarea_field( (string) $v );
					break;
				case 'editor':
					$v = Mail::bereinigen( wp_kses_post( (string) $v ) );
					break;
				default:
					$v = sanitize_text_field( (string) $v );
			}
			$out[ $k ] = $v;
		}
		return $out;
	}
}
