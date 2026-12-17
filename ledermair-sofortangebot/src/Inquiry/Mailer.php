<?php
/**
 * E-Mails zu einer Anfrage.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Inquiry;

use Ledermair\Quote\Settings\InquirySettings;

/**
 * Interne Mail an Ledermair (mit Rechenweg, Antwort geht an den Kunden) und Bestätigung
 * an den Kunden (nur Zusammenfassung und Preisspanne).
 *
 * Versand über wp_mail() – ein SMTP-Plugin (z. B. für reisen@ledermair.at) wird automatisch verwendet.
 */
final class Mailer {

	private const CELL = 'padding:6px 8px;border-bottom:1px solid #e3e3e3;font-family:Arial,sans-serif;font-size:14px';

	/**
	 * Konstruktor.
	 *
	 * @param InquirySettings $settings Einstellungen.
	 */
	public function __construct( private readonly InquirySettings $settings ) {
	}

	/** Modulname für die zentrale E-Mail. */
	public const MODUL = 'Sofortangebot';

	/**
	 * Gehen die E-Mails über die zentrale E-Mail des Core (ab Core-API 5)?
	 */
	public static function zentral(): bool {
		return function_exists( 'ldm_core_api' ) && ldm_core_api() >= 5 && function_exists( 'ldm_mail_vorbereiten' );
	}

	/**
	 * Vorlagen beim Core anmelden (Hook „ldm_module_registrieren“) und einmalig die bisherigen Einstellungen übernehmen.
	 */
	public static function vorlagen_anmelden(): void {
		if ( ! self::zentral() ) {
			return;
		}
		$platz = array(
			'nr'           => 'Nummer der Anfrage',
			'name'         => 'Name des Kunden',
			'organisation' => 'Firma/Verein des Kunden (falls angegeben)',
			'kunde'        => 'Organisation, sonst Name',
			'strecke'      => 'Strecke (Start – Ziel)',
			'termin'       => 'Hinfahrt-Datum',
			'fahrt'        => 'Tabelle mit den Fahrtangaben',
			'bus'          => 'gewählte Busse',
			'preisspanne'  => 'unverbindliche Preisspanne',
			'datenschutz'  => 'Link zur Datenschutzerklärung',
		);
		ldm_mail_vorlage_registrieren(
			'sa_anfrage_kunde',
			array(
				'modul'        => self::MODUL,
				'name'         => 'Bestätigung der Anfrage',
				'beschreibung' => 'Geht nach dem Absenden des Formulars an den Kunden: Zusammenfassung und Preisspanne, ohne Rechenweg.',
				'betreff'      => 'Ihre Anfrage bei {firma} (Nr. {nr})',
				'format'       => 'html',
				'text'         => '<p>Guten Tag {name},</p><p>vielen Dank für Ihre Anfrage (Nr. {nr}). Wir prüfen Termin und Fahrzeug und senden Ihnen so rasch wie möglich ein verbindliches Angebot.</p>'
					. '<p><strong>Ihre Angaben im Überblick:</strong></p><p>{fahrt}</p>'
					. '<p>Die Preisspanne ist unverbindlich und inkl. MwSt. Den Endpreis erhalten Sie in unserem Angebot.</p>'
					. '<p>Fragen? Sie erreichen uns unter {telefon} · {email}.</p><p>{signatur}</p>'
					. '<p style="font-size:12px;color:#666">Informationen zum Datenschutz: {datenschutz}</p>',
				'platzhalter'  => $platz,
				'empfaenger'   => 'kunde',
			)
		);
		ldm_mail_vorlage_registrieren(
			'sa_anfrage_intern',
			array(
				'modul'        => self::MODUL,
				'name'         => 'Neue Anfrage (an das Team)',
				'beschreibung' => 'Alle Daten und der Rechenweg. „Antworten“ geht direkt an den Kunden.',
				'betreff'      => '[Sofortangebot] Anfrage #{nr} – {kunde} – {strecke} – {termin}',
				'format'       => 'html',
				'text'         => '<h2>Neue Anfrage #{nr}</h2><p>{admin_link}</p><h3>Kunde</h3><p>{kontakt}</p><h3>Fahrt</h3><p>{fahrt_intern}</p><h3>Preisberechnung (intern)</h3><p>{kalkulation}</p>',
				'platzhalter'  => array_merge(
					$platz,
					array(
						'admin_link'   => 'Link „Im Admin öffnen“',
						'kontakt'      => 'Tabelle mit den Kontaktdaten',
						'fahrt_intern' => 'Tabelle mit den Fahrtangaben',
						'kalkulation'  => 'Rechenweg (intern)',
					)
				),
				'empfaenger'   => 'intern',
			)
		);
		if ( get_option( 'lmq_mail_zentral' ) ) {
			return;
		}
		$s  = ( new InquirySettings() )->all();
		$an = (string) $s['recipients'];
		if ( '' !== $an && $an !== (string) ldm_einstellung( 'email_benachrichtigung', '' ) ) {
			ldm_mail_vorlage_uebernehmen( 'sa_anfrage_intern', array( 'an' => $an ) );
		}
		if ( empty( $s['confirm_customer'] ) ) {
			ldm_mail_vorlage_uebernehmen( 'sa_anfrage_kunde', array( 'aktiv' => false ) );
		}
		update_option( 'lmq_mail_zentral', 1, false );
	}

	/**
	 * Werte für die zentralen Vorlagen.
	 *
	 * @param int                  $id     Anfrage.
	 * @param array<string, mixed> $record Daten.
	 * @return array{0: array<string, string>, 1: array<string, string>} Text-Werte, HTML-Teile.
	 */
	private function werte( int $id, array $record ): array {
		$s    = $this->settings->all();
		$c    = (array) ( $record['contact'] ?? array() );
		$trip = (array) ( $record['request']['trip'] ?? array() );
		$org  = (string) ( $c['organization'] ?? '' );
		$rows = InquiryView::trip_rows( $record );
		$kd   = $rows;
		$kd[] = array( __( 'Bus', 'ledermair-quote' ), InquiryView::buses( $record ) );
		$kd[] = array( __( 'Unverbindliche Preisspanne', 'ledermair-quote' ), InquiryView::range( $record ) );
		$text = array(
			'nr'           => (string) $id,
			'name'         => (string) ( $c['name'] ?? '' ),
			'organisation' => $org,
			'kunde'        => '' !== $org ? $org : (string) ( $c['name'] ?? '' ),
			'strecke'      => InquiryView::route( $record ),
			'termin'       => InquiryView::when( (string) ( $trip['out_date'] ?? '' ) ),
			'bus'          => InquiryView::buses( $record ),
			'preisspanne'  => InquiryView::range( $record ),
			'datenschutz'  => (string) $s['privacy_url'],
		);
		$html = array(
			'fahrt'        => InquiryView::table( array_filter( $kd, static fn( array $r ) => '' !== $r[1] ), self::CELL ),
			'fahrt_intern' => InquiryView::table( $rows, self::CELL ),
			'kontakt'      => InquiryView::table( InquiryView::contact_rows( $record ), self::CELL ),
			'kalkulation'  => '<div style="font-size:14px">' . InquiryView::calculation( $record, self::CELL ) . '</div>',
			'admin_link'   => '<a href="' . esc_url( admin_url( 'post.php?post=' . $id . '&action=edit' ) ) . '">' . esc_html__( 'Im Admin öffnen', 'ledermair-quote' ) . '</a>',
		);
		return array( $text, $html );
	}

	/**
	 * Interne Mail.
	 *
	 * @param int                  $id     Anfrage.
	 * @param array<string, mixed> $record Daten.
	 */
	public function send_internal( int $id, array $record ): bool {
		if ( self::zentral() ) {
			[ $text, $html ] = $this->werte( $id, $record );
			$c               = (array) ( $record['contact'] ?? array() );
			return ldm_mail( 'sa_anfrage_intern', '', $text, array( 'html' => $html, 'modul' => self::MODUL, 'bezug' => 'Anfrage ' . $id, 'antwort_an' => (string) ( $c['email'] ?? '' ) ) );
		}
		$to = $this->settings->recipients();
		if ( array() === $to ) {
			return false;
		}
		$c    = (array) ( $record['contact'] ?? array() );
		$trip = (array) ( $record['request']['trip'] ?? array() );
		$who  = (string) ( $c['organization'] ?? '' );
		if ( '' === $who ) {
			$who = (string) ( $c['name'] ?? '' );
		}

		$subject = sprintf(
			/* translators: 1: number, 2: customer, 3: route, 4: date */
			__( '[Sofortangebot] Anfrage #%1$d – %2$s – %3$s – %4$s', 'ledermair-quote' ),
			$id,
			$who,
			InquiryView::route( $record ),
			InquiryView::when( (string) ( $trip['out_date'] ?? '' ) )
		);

		$body  = $this->wrap_start();
		$body .= '<h2 style="font-family:Arial,sans-serif">' . esc_html( sprintf( /* translators: %d: number */ __( 'Neue Anfrage #%d', 'ledermair-quote' ), $id ) ) . '</h2>';
		$body .= '<p style="font-family:Arial,sans-serif"><a href="' . esc_url( admin_url( 'post.php?post=' . $id . '&action=edit' ) ) . '">' . esc_html__( 'Im Admin öffnen', 'ledermair-quote' ) . '</a></p>';
		$body .= '<h3 style="font-family:Arial,sans-serif">' . esc_html__( 'Kunde', 'ledermair-quote' ) . '</h3>' . InquiryView::table( InquiryView::contact_rows( $record ), self::CELL );
		$body .= '<h3 style="font-family:Arial,sans-serif">' . esc_html__( 'Fahrt', 'ledermair-quote' ) . '</h3>' . InquiryView::table( InquiryView::trip_rows( $record ), self::CELL );
		$body .= '<h3 style="font-family:Arial,sans-serif">' . esc_html__( 'Preisberechnung (intern)', 'ledermair-quote' ) . '</h3><div style="font-family:Arial,sans-serif;font-size:14px">' . InquiryView::calculation( $record, self::CELL ) . '</div>';
		$body .= $this->wrap_end();

		$headers = $this->headers();
		if ( ! empty( $c['email'] ) && is_email( (string) $c['email'] ) ) {
			$headers[] = 'Reply-To: ' . $this->address( (string) ( $c['name'] ?? '' ), (string) $c['email'] );
		}
		return (bool) wp_mail( $to, $subject, $body, $headers );
	}

	/**
	 * Bestätigung an den Kunden.
	 *
	 * @param int                  $id     Anfrage.
	 * @param array<string, mixed> $record Daten.
	 */
	public function send_customer( int $id, array $record ): bool {
		$s = $this->settings->all();
		$c = (array) ( $record['contact'] ?? array() );
		if ( self::zentral() ) {
			if ( empty( $c['email'] ) || ! is_email( (string) $c['email'] ) ) {
				return false;
			}
			[ $text, $html ] = $this->werte( $id, $record );
			return ldm_mail( 'sa_anfrage_kunde', (string) $c['email'], $text, array( 'html' => $html, 'modul' => self::MODUL, 'bezug' => 'Anfrage ' . $id, 'antwort_an' => (string) ldm_einstellung( 'email', '' ) ) );
		}
		if ( empty( $s['confirm_customer'] ) || empty( $c['email'] ) || ! is_email( (string) $c['email'] ) ) {
			return false;
		}
		$company = (string) ( '' !== (string) $s['from_name'] ? $s['from_name'] : get_bloginfo( 'name' ) );

		/* translators: 1: company, 2: number */
		$subject = sprintf( __( 'Ihre Anfrage bei %1$s (Nr. %2$d)', 'ledermair-quote' ), $company, $id );

		$rows   = InquiryView::trip_rows( $record );
		$rows[] = array( __( 'Bus', 'ledermair-quote' ), InquiryView::buses( $record ) );
		$rows[] = array( __( 'Unverbindliche Preisspanne', 'ledermair-quote' ), InquiryView::range( $record ) );

		$p    = 'style="font-family:Arial,sans-serif;font-size:15px;line-height:1.5"';
		$body = $this->wrap_start();
		/* translators: %s: customer name */
		$body .= '<p ' . $p . '>' . esc_html( sprintf( __( 'Guten Tag %s,', 'ledermair-quote' ), (string) ( $c['name'] ?? '' ) ) ) . '</p>';
		/* translators: %d: number */
		$body .= '<p ' . $p . '>' . esc_html( sprintf( __( 'vielen Dank für Ihre Anfrage (Nr. %d). Wir prüfen Termin und Fahrzeug und senden Ihnen so rasch wie möglich ein verbindliches Angebot.', 'ledermair-quote' ), $id ) ) . '</p>';
		$body .= '<p ' . $p . '><strong>' . esc_html__( 'Ihre Angaben im Überblick:', 'ledermair-quote' ) . '</strong></p>';
		$body .= InquiryView::table( array_filter( $rows, static fn( array $r ) => '' !== $r[1] ), self::CELL );
		$body .= '<p ' . $p . '>' . esc_html__( 'Die Preisspanne ist unverbindlich und inkl. MwSt. Den Endpreis erhalten Sie in unserem Angebot.', 'ledermair-quote' ) . '</p>';

		$contact = array_filter( array( (string) $s['company_phone'], (string) $s['company_email'] ) );
		if ( array() !== $contact ) {
			/* translators: %s: phone and/or e-mail */
			$body .= '<p ' . $p . '>' . esc_html( sprintf( __( 'Fragen? Sie erreichen uns unter %s.', 'ledermair-quote' ), implode( ' · ', $contact ) ) ) . '</p>';
		}
		$body .= '<p ' . $p . '>' . esc_html__( 'Freundliche Grüße', 'ledermair-quote' ) . '<br />' . esc_html( $company ) . '</p>';
		if ( '' !== (string) $s['privacy_url'] ) {
			$body .= '<p style="font-family:Arial,sans-serif;font-size:12px;color:#666">' . esc_html__( 'Informationen zum Datenschutz:', 'ledermair-quote' ) . ' <a href="' . esc_url( (string) $s['privacy_url'] ) . '">' . esc_html( (string) $s['privacy_url'] ) . '</a></p>';
		}
		$body .= $this->wrap_end();

		$headers = $this->headers();
		$reply   = (string) ( $s['company_email'] ?? '' );
		if ( '' !== $reply && is_email( $reply ) ) {
			$headers[] = 'Reply-To: ' . $this->address( $company, $reply );
		}
		return (bool) wp_mail( (string) $c['email'], $subject, $body, $headers );
	}

	/**
	 * Kopfzeilen (HTML, optional Absender).
	 *
	 * @return array<int, string>
	 */
	private function headers(): array {
		$s       = $this->settings->all();
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( '' !== (string) $s['from_email'] && is_email( (string) $s['from_email'] ) ) {
			$headers[] = 'From: ' . $this->address( (string) $s['from_name'], (string) $s['from_email'] );
		}
		return $headers;
	}

	/**
	 * „Name <mail>“ ohne Zeichen, die Kopfzeilen verfälschen könnten.
	 *
	 * @param string $name  Name.
	 * @param string $email E-Mail.
	 */
	private function address( string $name, string $email ): string {
		$name = trim( (string) preg_replace( '/[\r\n"<>,;]+/', ' ', $name ) );
		return '' !== $name ? '"' . $name . '" <' . $email . '>' : $email;
	}

	/**
	 * Beginn des HTML-Gerüsts.
	 */
	private function wrap_start(): string {
		return '<!doctype html><html><body style="margin:0;padding:16px;background:#f6f5f1"><div style="max-width:680px;margin:0 auto;background:#fff;padding:20px;border-radius:8px">';
	}

	/**
	 * Ende des HTML-Gerüsts.
	 */
	private function wrap_end(): string {
		return '</div></body></html>';
	}
}
