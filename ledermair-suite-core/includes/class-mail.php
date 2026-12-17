<?php
/**
 * Zentrale E-Mail (ab 0.4.0, API-Stand 4): Vorlagen mit Platzhaltern, einheitlicher Rahmen (Logo, Farbe, Signatur,
 * Fußzeile), Versand nur über wp_mail und ein Versandprotokoll.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * E-Mail-Versand der Suite.
 */
final class Mail {

	/** Gespeicherte Änderungen an Vorlagen: schluessel => [betreff, text, aktiv]. */
	public const OPTION = 'ldm_mail_vorlagen';

	/** Cron-Aufgabe zum Aufräumen des Protokolls. */
	public const CRON = 'ldm_mail_protokoll_aufraeumen';

	/**
	 * Angemeldete Vorlagen.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $vorlagen = array();

	/**
	 * Hooks setzen.
	 */
	public static function init(): void {
		self::registrieren(
			'core_test',
			array(
				'modul'        => 'Core',
				'name'         => 'Testnachricht',
				'beschreibung' => 'Wird über „E-Mail › Testnachricht senden“ verschickt.',
				'betreff'      => 'Testnachricht von {firma}',
				'text'         => "Guten Tag,\n\ndiese Testnachricht bestätigt, dass der E-Mail-Versand der Ledermair Business Suite funktioniert.\n\n{signatur}",
				'empfaenger'   => 'intern',
			)
		);
		add_action( self::CRON, array( self::class, 'aufraeumen' ) );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Vorlage anmelden (Module rufen das im Hook „ldm_module_registrieren“ oder „ldm_core_geladen“ auf).
	 *
	 * @param string               $schluessel z. B. „rb_buchung_kunde“ (Modul-Kürzel vorne).
	 * @param array<string, mixed> $v          modul, name, beschreibung, betreff, text (mit {platzhaltern}),
	 *                                         platzhalter (Name => Erklärung), empfaenger („kunde“ oder „intern“),
	 *                                         format („text“ = Standard, „html“ ab API 5), gruppe (Zwischenüberschrift).
	 * @return true|\WP_Error
	 */
	public static function registrieren( string $schluessel, array $v ) {
		$schluessel = sanitize_key( $schluessel );
		if ( '' === $schluessel || '' === trim( (string) ( $v['betreff'] ?? '' ) ) ) {
			return new \WP_Error( 'ldm_mail_vorlage', 'Vorlage braucht einen Schlüssel und einen Betreff.' );
		}
		$platz = array();
		foreach ( (array) ( $v['platzhalter'] ?? array() ) as $k => $t ) {
			$platz[ sanitize_key( (string) $k ) ] = sanitize_text_field( (string) $t );
		}
		$text = (string) ( $v['text'] ?? '' );
		$text = 'html' === ( $v['format'] ?? 'text' ) ? wp_kses_post( $text ) : self::als_html( sanitize_textarea_field( $text ) );
		self::$vorlagen[ $schluessel ] = array(
			'schluessel'   => $schluessel,
			'modul'        => sanitize_text_field( (string) ( $v['modul'] ?? '' ) ),
			'name'         => sanitize_text_field( (string) ( $v['name'] ?? $schluessel ) ),
			'beschreibung' => sanitize_text_field( (string) ( $v['beschreibung'] ?? '' ) ),
			'gruppe'       => sanitize_text_field( (string) ( $v['gruppe'] ?? '' ) ),
			'betreff'      => sanitize_text_field( (string) $v['betreff'] ),
			'text'         => $text,
			'platzhalter'  => $platz,
			'empfaenger'   => 'intern' === ( $v['empfaenger'] ?? '' ) ? 'intern' : 'kunde',
		);
		return true;
	}

	/**
	 * Text ohne HTML-Auszeichnung in HTML umwandeln (Absätze, Zeilenumbrüche). HTML bleibt unverändert.
	 *
	 * @param string $text Text oder HTML.
	 */
	public static function als_html( string $text ): string {
		if ( '' === trim( $text ) ) {
			return '';
		}
		if ( preg_match( '#<(p|br|div|ul|ol|li|h[1-6]|strong|b|em|a|table|span)\b[^>]*>#i', $text ) ) {
			return $text;
		}
		return trim( wpautop( esc_html( $text ) ) );
	}

	/**
	 * HTML in eine lesbare Textfassung (für E-Mail-Programme ohne HTML).
	 *
	 * @param string $html HTML.
	 */
	public static function als_text( string $html ): string {
		$t = preg_replace( '#<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', '$2 ($1)', $html );
		$t = preg_replace( '#<li[^>]*>#i', "\n- ", (string) $t );
		$t = preg_replace( '#<(br|/tr)\s*/?>\s*#i', "\n", (string) $t );
		$t = preg_replace( '#</t[dh]>#i', "  ", (string) $t );
		$t = preg_replace( '#</(p|div|h[1-6]|ul|ol|table)>#i', "\n\n", (string) $t );
		$t = html_entity_decode( wp_strip_all_tags( (string) $t ), ENT_QUOTES, 'UTF-8' );
		$t = preg_replace( "/[ \t]+\n/", "\n", $t );
		return trim( (string) preg_replace( "/\n{3,}/", "\n\n", (string) $t ) );
	}

	/**
	 * Alle Vorlagen inkl. gespeicherter Änderungen.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function vorlagen(): array {
		$g   = get_option( self::OPTION, array() );
		$g   = is_array( $g ) ? $g : array();
		$out = array();
		foreach ( self::$vorlagen as $k => $v ) {
			$e              = (array) ( $g[ $k ] ?? array() );
			$v['geaendert'] = isset( $e['betreff'] ) || isset( $e['text'] );
			$v['standard']  = array( 'betreff' => $v['betreff'], 'text' => $v['text'] );
			$v['betreff']   = (string) ( $e['betreff'] ?? $v['betreff'] );
			$v['text']      = isset( $e['text'] ) ? self::als_html( (string) $e['text'] ) : $v['text'];
			$v['aktiv']     = ! array_key_exists( 'aktiv', $e ) || ! empty( $e['aktiv'] );
			$v['an']        = (string) ( $e['an'] ?? '' );
			$v['kopie']     = (string) ( $e['kopie'] ?? '' );
			$out[ $k ]      = $v;
		}
		uasort( $out, static fn( $a, $b ) => strcmp( $a['modul'] . $a['gruppe'] . $a['name'], $b['modul'] . $b['gruppe'] . $b['name'] ) );
		return $out;
	}

	/**
	 * Adressliste (Komma, Strichpunkt oder Zeilenumbruch) prüfen.
	 *
	 * @param string|array<int, string> $liste Adressen.
	 * @return array<int, string>
	 */
	public static function adressen( $liste ): array {
		$a = is_array( $liste ) ? $liste : preg_split( '/[\s,;]+/', (string) $liste );
		return array_values( array_unique( array_filter( array_map( static fn( $x ) => sanitize_email( trim( (string) $x ) ), (array) $a ), 'is_email' ) ) );
	}

	/**
	 * Geänderte Vorlage speichern (leere Felder = Standard).
	 *
	 * @param string $schluessel Vorlage.
	 * @param string $betreff    Betreff.
	 * @param string $text       Text (HTML).
	 * @param bool   $aktiv      Wird versendet.
	 * @param string $an         Team-Adressen (nur Vorlagen an das Team).
	 * @param string $kopie      Kopie (BCC) an.
	 */
	public static function speichern( string $schluessel, string $betreff, string $text, bool $aktiv, string $an = '', string $kopie = '' ): void {
		$g    = get_option( self::OPTION, array() );
		$g    = is_array( $g ) ? $g : array();
		$k    = sanitize_key( $schluessel );
		$std  = self::$vorlagen[ $k ] ?? null;
		$e    = array( 'aktiv' => $aktiv );
		$text = self::bereinigen( wp_kses_post( $text ) );
		if ( '' !== trim( $betreff ) && ( ! $std || sanitize_text_field( $betreff ) !== $std['betreff'] ) ) {
			$e['betreff'] = sanitize_text_field( $betreff );
		}
		if ( '' !== trim( wp_strip_all_tags( $text ) ) && ( ! $std || self::gleich( $text, $std['text'] ) === false ) ) {
			$e['text'] = $text;
		}
		if ( $an = implode( ', ', self::adressen( $an ) ) ) {
			$e['an'] = $an;
		}
		if ( $kopie = implode( ', ', self::adressen( $kopie ) ) ) {
			$e['kopie'] = $kopie;
		}
		$g[ $k ] = $e;
		update_option( self::OPTION, $g, false );
	}

	/**
	 * Zwei HTML-Texte inhaltlich gleich (Leerraum und Absatz-Schreibweise des Editors egal)?
	 *
	 * @param string $a HTML.
	 * @param string $b HTML.
	 */
	private static function gleich( string $a, string $b ): bool {
		$n = static fn( $x ) => preg_replace( '/\s+/', '', str_replace( array( '<br />', '<br/>', '&nbsp;' ), array( '<br>', '<br>', ' ' ), trim( wpautop( $x ) ) ) );
		return $n( $a ) === $n( $b );
	}

	/**
	 * Bisher im Modul angepasste Texte und Einstellungen einmalig übernehmen (nur wenn im Core noch nichts gespeichert ist).
	 *
	 * @param string               $schluessel Vorlage.
	 * @param array<string, mixed> $d          betreff, text (HTML oder Text), aktiv, an, kopie – fehlende Felder = Standard.
	 */
	public static function uebernehmen( string $schluessel, array $d ): bool {
		$k = sanitize_key( $schluessel );
		$g = get_option( self::OPTION, array() );
		$g = is_array( $g ) ? $g : array();
		if ( isset( $g[ $k ] ) || ! isset( self::$vorlagen[ $k ] ) ) {
			return false;
		}
		$std = self::$vorlagen[ $k ];
		self::speichern(
			$k,
			(string) ( $d['betreff'] ?? $std['betreff'] ),
			self::als_html( (string) ( $d['text'] ?? $std['text'] ) ),
			! array_key_exists( 'aktiv', $d ) || ! empty( $d['aktiv'] ),
			is_array( $d['an'] ?? '' ) ? implode( ',', $d['an'] ) : (string) ( $d['an'] ?? '' ),
			(string) ( $d['kopie'] ?? '' )
		);
		return true;
	}

	/**
	 * Vorlage auf den Standardtext des Moduls zurücksetzen (Empfänger und „aktiv“ bleiben).
	 *
	 * @param string $schluessel Vorlage.
	 */
	public static function zuruecksetzen( string $schluessel ): void {
		$g = get_option( self::OPTION, array() );
		$g = is_array( $g ) ? $g : array();
		$k = sanitize_key( $schluessel );
		if ( isset( $g[ $k ] ) ) {
			unset( $g[ $k ]['betreff'], $g[ $k ]['text'] );
		}
		update_option( self::OPTION, $g, false );
	}

	/**
	 * Platzhalter, die in jeder Vorlage gelten.
	 *
	 * @return array<string, string>
	 */
	public static function standard_platzhalter(): array {
		$e = Einstellungen::lesen();
		return array(
			'firma'       => (string) $e['firma'],
			'telefon'     => (string) $e['telefon'],
			'email'       => (string) $e['email'],
			'adresse'     => trim( $e['strasse'] . ', ' . trim( $e['plz'] . ' ' . $e['ort'] ), ', ' ),
			'website'     => home_url( '/' ),
			'signatur'    => wp_strip_all_tags( str_replace( array( '<br>', '<br />', '</p>' ), "\n", (string) $e['mail_signatur'] ) ),
			'datum'       => wp_date( 'd.m.Y' ),
			// ab 0.12.0: Bankverbindung aus den Einstellungen – in jeder Vorlage verwendbar
			'bankverbindung' => implode( "\n", array_filter( array(
				'' !== (string) $e['bank_inhaber'] ? 'Empfänger: ' . $e['bank_inhaber'] : '',
				'' !== (string) $e['bank_name'] ? 'Bank: ' . $e['bank_name'] : '',
				'' !== (string) $e['iban'] ? 'IBAN: ' . $e['iban'] : '',
				'' !== (string) $e['bic'] ? 'BIC: ' . $e['bic'] : '',
			) ) ),
			'kontoinhaber' => (string) $e['bank_inhaber'],
			'bank'         => (string) $e['bank_name'],
			'iban'         => (string) $e['iban'],
			'bic'          => (string) $e['bic'],
		);
	}

	/**
	 * Erklärung der allgemeinen Platzhalter.
	 *
	 * @return array<string, string>
	 */
	public static function standard_erklaerung(): array {
		return array( 'firma' => 'Firmenname', 'telefon' => 'Telefon', 'email' => 'Kontakt-E-Mail', 'adresse' => 'Adresse', 'website' => 'Adresse der Website', 'signatur' => 'Signatur aus den Einstellungen', 'datum' => 'heutiges Datum', 'bankverbindung' => 'Bankverbindung aus den Einstellungen (Empfänger, Bank, IBAN, BIC)', 'iban' => 'IBAN', 'bic' => 'BIC' );
	}

	/**
	 * Betreff und Inhalt (HTML ohne Rahmen) einer Vorlage mit Werten füllen.
	 *
	 * @param string               $vorlage     Schlüssel.
	 * @param array<string, mixed> $platzhalter Werte (Text).
	 * @param array<string, mixed> $o           html (fertige HTML-Teile), betreff/inhalt (statt Vorlage).
	 * @return array{betreff: string, inhalt: string, vorlage: array<string, mixed>}|\WP_Error
	 */
	public static function vorbereiten( string $vorlage, array $platzhalter = array(), array $o = array() ) {
		$v = self::vorlagen()[ sanitize_key( $vorlage ) ] ?? null;
		if ( ! $v ) {
			return new \WP_Error( 'ldm_mail_vorlage', 'Vorlage nicht angemeldet.' );
		}
		$werte = array_merge( self::standard_platzhalter(), array_map( static fn( $x ) => is_scalar( $x ) ? (string) $x : '', $platzhalter ) );
		/**
		 * Weitere Platzhalter ergänzen.
		 *
		 * @param array<string, string> $werte   Name => Wert.
		 * @param string                $vorlage Schlüssel der Vorlage.
		 */
		$werte = (array) apply_filters( 'ldm_mail_platzhalter', $werte, $vorlage );
		$teile = array_map( 'strval', (array) ( $o['html'] ?? array() ) );
		if ( ! isset( $teile['signatur'] ) ) {
			$teile['signatur'] = wp_kses_post( self::als_html( (string) Einstellungen::lesen()['mail_signatur'] ) );
		}
		$betreff = '' !== trim( (string) ( $o['betreff'] ?? '' ) ) ? trim( (string) preg_replace( '/[\r\n\t]+/', ' ', (string) $o['betreff'] ) ) : $v['betreff'];
		$text    = self::platzhalter_reparieren( '' !== trim( (string) ( $o['inhalt'] ?? '' ) ) ? wp_kses_post( (string) $o['inhalt'] ) : $v['text'] );
		$roh     = array_map( static fn( $h ) => self::als_text( $h ), $teile );
		return array(
			'betreff' => self::ersetzen( $betreff, $werte, $roh ),
			'inhalt'  => self::fuellen( $text, $werte, $teile ),
			'vorlage' => $v,
		);
	}

	/**
	 * E-Mail aus einer Vorlage senden.
	 *
	 * @param string               $vorlage     Schlüssel.
	 * @param string|array         $an          Empfänger (eine oder mehrere Adressen). Bei Vorlagen an das Team leer
	 *                                          lassen: dann gilt die Adresse aus der Vorlage bzw. „Benachrichtigungen an“.
	 * @param array<string, mixed> $platzhalter Name => Wert (Text). Werte werden im HTML maskiert.
	 * @param array<string, mixed> $o           antwort_an, kopie_an (BCC), anhaenge (Pfade), modul (fürs Protokoll),
	 *                                          html (Name => fertiges HTML für Platzhalter, z. B. eine Tabelle),
	 *                                          titel (Überschrift im Rahmen, Standard = Betreff),
	 *                                          ab API 5: betreff/inhalt (vorher bearbeitet), bezug (z. B. Buchungsnummer).
	 * @return bool Versendet (bzw. Vorlage abgeschaltet → false, mit Protokolleintrag).
	 */
	public static function senden( string $vorlage, $an, array $platzhalter = array(), array $o = array() ): bool {
		$v     = self::vorlagen()[ sanitize_key( $vorlage ) ] ?? null;
		$an    = self::adressen( $an );
		$modul = (string) ( $o['modul'] ?? ( $v['modul'] ?? '' ) );
		$bezug = (string) ( $o['bezug'] ?? '' );
		if ( ! $v ) {
			self::protokoll( $modul, $vorlage, $an, '', false, 'Vorlage nicht angemeldet.', $bezug );
			return false;
		}
		if ( 'intern' === $v['empfaenger'] ) {
			$an = $an ?: ( self::adressen( $v['an'] ) ?: self::adressen( (string) Einstellungen::lesen()['email_benachrichtigung'] ) );
		}
		if ( ! $v['aktiv'] ) {
			self::protokoll( $modul, $vorlage, $an, $v['betreff'], false, 'Vorlage ist abgeschaltet.', $bezug );
			return false;
		}
		if ( ! $an ) {
			self::protokoll( $modul, $vorlage, array(), $v['betreff'], false, 'Keine gültige Empfängeradresse.', $bezug );
			return false;
		}
		$f = self::vorbereiten( $vorlage, $platzhalter, $o );
		if ( is_wp_error( $f ) ) {
			return false;
		}
		$o['kopie_an'] = array_merge( self::adressen( $o['kopie_an'] ?? array() ), self::adressen( $v['kopie'] ) );
		$html          = self::rahmen( $f['inhalt'], (string) ( $o['titel'] ?? $f['betreff'] ) );
		$ok            = self::wp_mail_senden( $an, $f['betreff'], $html, self::als_text( $f['inhalt'] ), $o, $fehler );
		self::protokoll( $modul, $vorlage, $an, $f['betreff'], $ok, $fehler, $bezug );
		return $ok;
	}

	/**
	 * Platzhalter {name} ersetzen (Textfassung, z. B. Betreff).
	 *
	 * @param string               $text  Text.
	 * @param array<string, string> $werte Werte.
	 * @param array<string, string> $roh   Zusätzliche Werte (vorrangig).
	 */
	/**
	 * Ab 0.12.0: Platzhalter, die der Editor mit Formatierung zerrissen hat (z. B. „{<strong>bankverbindung</strong>}“
	 * oder „{bank&shy;verbindung}“), wieder zusammensetzen, damit sie ersetzt werden.
	 *
	 * @param string $html Vorlage.
	 */
	public static function platzhalter_reparieren( string $html ): string {
		return (string) preg_replace_callback(
			'/\{((?:<[^>{}]*>|&[a-z#0-9]+;|\s|[A-Za-z0-9_])+)\}/',
			static function ( $m ) {
				$name = strtolower( (string) preg_replace( '/<[^>]*>|&[a-z#0-9]+;|\s/i', '', $m[1] ) );
				return preg_match( '/^[a-z0-9_]+$/', $name ) ? '{' . $name . '}' : $m[0];
			},
			$html
		);
	}

	/**
	 * Ab 0.12.0: Formatierungen entfernen, die die Darstellung über das Stylesheet stören
	 * (Schriftart, Schriftgröße, Zeilenabstand aus Word/Webseiten, font-Tags, leere span), Platzhalter reparieren.
	 *
	 * @param string $html HTML aus dem Editor.
	 */
	public static function bereinigen( string $html ): string {
		$html = (string) preg_replace( '#<!--.*?-->#s', '', $html );
		$html = (string) preg_replace( '#</?font\b[^>]*>#i', '', $html );
		$html = (string) preg_replace_callback(
			'#\sstyle=("|\')(.*?)\1#is',
			static function ( $m ) {
				$teile = array_filter( array_map( 'trim', explode( ';', html_entity_decode( $m[2] ) ) ), static fn( $d ) => '' !== $d && ! preg_match( '/^(font|font-family|font-size|line-height|mso-[a-z-]+|margin[a-z-]*|white-space|letter-spacing)\s*:/i', $d ) );
				return $teile ? ' style="' . esc_attr( implode( ';', $teile ) ) . '"' : '';
			},
			$html
		);
		$html = (string) preg_replace( '#\s(class|lang|dir)=("|\')[^"\']*\2#i', '', $html );
		for ( $i = 0; $i < 3; $i++ ) {
			$html = (string) preg_replace( '#<span>(.*?)</span>#is', '$1', $html );
		}
		$html = (string) preg_replace( '#(&nbsp;|\xC2\xA0){2,}#', ' ', $html );
		return trim( self::platzhalter_reparieren( $html ) );
	}

	private static function ersetzen( string $text, array $werte, array $roh ): string {
		return (string) preg_replace_callback(
			'/\{([a-z0-9_]+)\}/',
			static fn( $m ) => $roh[ $m[1] ] ?? $werte[ $m[1] ] ?? $m[0],
			$text
		);
	}

	/**
	 * Platzhalter im HTML der Vorlage füllen: Textwerte maskiert (Zeilenumbrüche bleiben), HTML-Teile unverändert.
	 * Steht ein HTML-Teil allein in einem Absatz, ersetzt er den ganzen Absatz.
	 *
	 * @param string               $html  Vorlage (HTML).
	 * @param array<string, string> $werte Werte.
	 * @param array<string, string> $teile HTML-Teile.
	 */
	private static function fuellen( string $html, array $werte, array $teile ): string {
		$html = (string) preg_replace_callback(
			'#<p[^>]*>\s*\{([a-z0-9_]+)\}\s*</p>#i',
			static fn( $m ) => isset( $teile[ $m[1] ] ) && '' !== trim( $teile[ $m[1] ] ) && preg_match( '#^\s*<(p|div|ul|ol|table|h[1-6])\b#i', $teile[ $m[1] ] ) ? $teile[ $m[1] ] : $m[0],
			$html
		);
		$html = (string) preg_replace_callback(
			'/\{([a-z0-9_]+)\}/',
			static function ( $m ) use ( $werte, $teile ) {
				if ( isset( $teile[ $m[1] ] ) ) {
					return $teile[ $m[1] ];
				}
				return isset( $werte[ $m[1] ] ) ? nl2br( esc_html( $werte[ $m[1] ] ), false ) : $m[0];
			},
			$html
		);
		$html = (string) preg_replace( '#<p[^>]*>\s*</p>#i', '', $html );
		return make_clickable( $html );
	}

	/**
	 * Einheitlicher E-Mail-Rahmen (Logo, Farbe, Inhalt, Fußzeile). Module können damit auch eigene HTML-Mails einrahmen.
	 *
	 * @param string $inhalt HTML.
	 * @param string $titel  Überschrift (optional).
	 */
	public static function rahmen( string $inhalt, string $titel = '' ): string {
		$e     = Einstellungen::lesen();
		$farbe = sanitize_hex_color( (string) $e['farbe'] ) ?: '#1d4e89';
		$logo  = (int) $e['logo_id'] ? wp_get_attachment_image_url( (int) $e['logo_id'], 'medium' ) : '';
		$fuss  = '' !== trim( wp_strip_all_tags( (string) $e['mail_fusszeile'] ) ) ? wp_kses_post( self::als_html( (string) $e['mail_fusszeile'] ) )
			: esc_html( implode( ' · ', array_filter( array( $e['firma'], trim( $e['strasse'] . ', ' . trim( $e['plz'] . ' ' . $e['ort'] ), ', ' ), $e['telefon'] ? 'Tel. ' . $e['telefon'] : '', $e['email'] ) ) ) );
		$test  = ! empty( $e['testmodus'] ) ? '<div style="background:#fff3cd;color:#7a5a00;padding:8px 12px;font-size:13px;text-align:center">Testsystem – diese E-Mail stammt nicht vom Live-System.</div>' : '';
		return '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . esc_html( $titel ) . '</title></head>'
			. '<body style="margin:0;padding:0;background:#f2f4f5;font-family:Raleway,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;color:#1f2a30">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f4f5"><tr><td align="center" style="padding:24px 12px">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;background:#ffffff;border-radius:12px;overflow:hidden">'
			. $test
			. '<tr><td style="border-top:6px solid ' . esc_attr( $farbe ) . ';padding:22px 28px 6px">'
			. ( $logo ? '<img src="' . esc_url( $logo ) . '" alt="' . esc_attr( (string) $e['firma'] ) . '" style="max-height:56px;max-width:220px;display:block;margin-bottom:14px">' : '' )
			. ( '' !== $titel ? '<h1 style="font-size:20px;line-height:1.3;margin:0 0 6px;color:' . esc_attr( $farbe ) . '">' . esc_html( $titel ) . '</h1>' : '' )
			. '</td></tr><tr><td style="padding:6px 28px 22px;font-size:15px;line-height:1.55">' . self::stile( $inhalt ) . '</td></tr>'
			. '<tr><td style="padding:14px 28px;background:#f7f9fa;font-size:12px;line-height:1.5;color:#5a6869">' . $fuss . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}

	/**
	 * Versand über wp_mail (HTML + Textfassung).
	 *
	 * @param array<int, string>   $an      Empfänger.
	 * @param string               $betreff Betreff.
	 * @param string               $html    HTML.
	 * @param string               $text    Textfassung.
	 * @param array<string, mixed> $o       antwort_an, kopie_an, anhaenge.
	 * @param string|null          $fehler  Fehlertext (Ausgabe).
	 */
	private static function wp_mail_senden( array $an, string $betreff, string $html, string $text, array $o, ?string &$fehler ): bool {
		$e       = Einstellungen::lesen();
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( is_email( (string) $e['absender_email'] ) ) {
			$headers[] = 'From: ' . str_replace( array( '"', "\r", "\n" ), '', (string) $e['absender_name'] ) . ' <' . $e['absender_email'] . '>';
		}
		if ( ! empty( $o['antwort_an'] ) && is_email( (string) $o['antwort_an'] ) ) {
			$headers[] = 'Reply-To: <' . $o['antwort_an'] . '>';
		}
		foreach ( array_filter( (array) ( $o['kopie_an'] ?? array() ), 'is_email' ) as $bcc ) {
			$headers[] = 'Bcc: <' . $bcc . '>';
		}
		$fehler = '';
		$alt    = static function ( $m ) use ( $text ) {
			$m->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		};
		$fail   = static function ( $err ) use ( &$fehler ) {
			$fehler = is_wp_error( $err ) ? $err->get_error_message() : 'Unbekannter Fehler';
		};
		add_action( 'phpmailer_init', $alt );
		add_action( 'wp_mail_failed', $fail );
		$ok = wp_mail( $an, $betreff, $html, $headers, array_filter( (array) ( $o['anhaenge'] ?? array() ), 'is_readable' ) );
		remove_action( 'phpmailer_init', $alt );
		remove_action( 'wp_mail_failed', $fail );
		return (bool) $ok;
	}

	/**
	 * Eintrag im Versandprotokoll.
	 *
	 * @param string             $modul   Modul.
	 * @param string             $vorlage Vorlage.
	 * @param array<int, string> $an      Empfänger.
	 * @param string             $betreff Betreff.
	 * @param bool               $ok      Erfolgreich.
	 * @param string|null        $fehler  Fehler.
	 * @param string             $bezug   Bezug (z. B. Buchungs- oder Anfragenummer).
	 */
	private static function protokoll( string $modul, string $vorlage, array $an, string $betreff, bool $ok, ?string $fehler, string $bezug = '' ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Installation::tabelle( 'mail_log' ),
			array(
				'zeit'    => current_time( 'mysql' ),
				'modul'   => mb_substr( $modul, 0, 60 ),
				'vorlage' => mb_substr( $vorlage, 0, 64 ),
				'an'      => mb_substr( implode( ', ', $an ), 0, 500 ),
				'betreff' => mb_substr( $betreff, 0, 255 ),
				'ok'      => $ok ? 1 : 0,
				'fehler'  => mb_substr( (string) $fehler, 0, 500 ),
				'user_id' => get_current_user_id(),
				'bezug'   => mb_substr( sanitize_text_field( $bezug ), 0, 100 ),
			)
		);
	}

	/**
	 * Protokolleinträge lesen.
	 *
	 * @param int    $anzahl Höchstens.
	 * @param string $suche  Suchtext (Empfänger, Betreff, Modul).
	 * @return array<int, array<string, mixed>>
	 */
	public static function protokoll_lesen( int $anzahl = 200, string $suche = '' ): array {
		global $wpdb;
		$t = Installation::tabelle( 'mail_log' );
		if ( '' !== $suche ) {
			$like = '%' . $wpdb->esc_like( $suche ) . '%';
			return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE an LIKE %s OR betreff LIKE %s OR modul LIKE %s OR bezug LIKE %s ORDER BY id DESC LIMIT %d", $like, $like, $like, $like, $anzahl ), ARRAY_A ); // phpcs:ignore
		}
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} ORDER BY id DESC LIMIT %d", $anzahl ), ARRAY_A ); // phpcs:ignore
	}

	/**
	 * Alte Protokolleinträge löschen (Einstellung „Versandprotokoll aufbewahren“).
	 */
	public static function aufraeumen(): void {
		global $wpdb;
		$tage = max( 1, (int) Einstellungen::lesen()['mail_protokoll_tage'] );
		$t    = Installation::tabelle( 'mail_log' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE zeit < %s", gmdate( 'Y-m-d H:i:s', time() - $tage * DAY_IN_SECONDS ) ) ); // phpcs:ignore
	}

	/**
	 * Vorschau einer Vorlage mit Beispielwerten (Name des Platzhalters in eckigen Klammern).
	 *
	 * @param string      $schluessel Vorlage.
	 * @param string|null $betreff    Ungespeicherter Betreff (optional).
	 * @param string|null $text       Ungespeicherter Text (optional).
	 * @return array{betreff: string, html: string}|null
	 */
	public static function vorschau( string $schluessel, ?string $betreff = null, ?string $text = null ): ?array {
		$f = self::vorbereiten( $schluessel, self::beispielwerte( $schluessel ), array( 'betreff' => (string) $betreff, 'inhalt' => (string) $text ) );
		if ( is_wp_error( $f ) ) {
			return null;
		}
		return array( 'betreff' => $f['betreff'], 'html' => self::rahmen( $f['inhalt'], $f['betreff'] ), 'inhalt' => $f['inhalt'] );
	}

	/**
	 * Beispielwerte für Vorschau und Test: [name des platzhalters].
	 *
	 * @param string $schluessel Vorlage.
	 * @return array<string, string>
	 */
	public static function beispielwerte( string $schluessel ): array {
		$v = self::$vorlagen[ sanitize_key( $schluessel ) ] ?? array( 'platzhalter' => array() );
		$w = array();
		$std = self::standard_platzhalter();
		foreach ( array_keys( $v['platzhalter'] ) as $k ) {
			if ( isset( $std[ $k ] ) && '' !== $std[ $k ] ) {
				continue; // ab 0.12.0: z. B. {bankverbindung} in Vorschau und Test mit den echten Daten
			}
			$w[ $k ] = '[' . $k . ']';
		}
		return $w;
	}

	/**
	 * Abstände im E-Mail-Inhalt (viele E-Mail-Programme kennen keine Stilvorlagen).
	 *
	 * @param string $html Inhalt.
	 */
	private static function stile( string $html ): string {
		$farbe = sanitize_hex_color( (string) Einstellungen::lesen()['farbe'] ) ?: '#1d4e89';
		return (string) preg_replace(
			array( '#<p>#i', '#<h2>#i', '#<h3>#i', '#<ul>#i', '#<ol>#i' ),
			array( '<p style="margin:0 0 14px">', '<h2 style="font-size:18px;margin:20px 0 8px;color:' . $farbe . '">', '<h3 style="font-size:16px;margin:18px 0 8px;color:' . $farbe . '">', '<ul style="margin:0 0 14px;padding-left:22px">', '<ol style="margin:0 0 14px;padding-left:22px">' ),
			$html
		);
	}
}
