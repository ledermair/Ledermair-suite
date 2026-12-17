<?php
/**
 * Einstellungsseite mit Reitern.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Admin;

use Ledermair\Quote\Core\Bridge;
use Ledermair\Quote\Labels;
use Ledermair\Quote\Plugin;
use Ledermair\Quote\Settings\InquirySettings;
use Ledermair\Quote\Settings\RoutingSettings;
use Ledermair\Quote\Settings\SettingsRepository;

/**
 * Menü „Sofortangebot“ mit den Preisbausteinen.
 * Gespeichert wird über die WordPress Settings API (inkl. Nonce-Prüfung durch options.php).
 */
final class SettingsPage {

	public const SLUG          = 'lmq-settings';
	public const GROUP         = 'lmq_pricing_group';
	public const GROUP_ROUTING = 'lmq_routing_group';
	public const GROUP_INQUIRY = 'lmq_inquiry_group';

	/**
	 * Konstruktor.
	 *
	 * @param SettingsRepository $repository Einstellungen.
	 * @param SettingsSanitizer  $sanitizer  Eingabeprüfung.
	 * @param RoutingSettings    $routing    Routing-Einstellungen.
	 * @param InquirySettings    $inquiry    Anfrage-Einstellungen.
	 */
	public function __construct(
		private readonly SettingsRepository $repository,
		private readonly SettingsSanitizer $sanitizer,
		private readonly RoutingSettings $routing,
		private readonly InquirySettings $inquiry
	) {
	}

	/**
	 * Bei WordPress anmelden.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'option_page_capability_' . self::GROUP, static fn() => Plugin::CAPABILITY );
		add_filter( 'option_page_capability_' . self::GROUP_ROUTING, static fn() => Plugin::CAPABILITY );
		add_filter( 'option_page_capability_' . self::GROUP_INQUIRY, static fn() => Plugin::CAPABILITY );
	}

	/**
	 * Menüeintrag.
	 */
	public function add_menu(): void {
		add_menu_page(
			__( 'Sofortangebot', 'ledermair-quote' ),
			__( 'Sofortangebot', 'ledermair-quote' ),
			Plugin::CAPABILITY,
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-location-alt',
			58
		);
		add_submenu_page(
			self::SLUG,
			__( 'Einstellungen', 'ledermair-quote' ),
			__( 'Einstellungen', 'ledermair-quote' ),
			Plugin::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Option registrieren.
	 */
	public function register_setting(): void {
		register_setting(
			self::GROUP,
			SettingsRepository::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
		register_setting(
			self::GROUP_ROUTING,
			RoutingSettings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_routing' ),
				'show_in_rest'      => false,
			)
		);
		register_setting(
			self::GROUP_INQUIRY,
			InquirySettings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_inquiry' ),
				'show_in_rest'      => false,
			)
		);
		// Bewusst ohne 'default': Sonst hält WordPress die (leer angelegte) Option für „nicht vorhanden“,
		// speichert über add_option() und schickt die Daten ein zweites Mal durch die Prüfung.
	}

	/**
	 * Ergebnis der letzten Prüfung in diesem Seitenaufruf – erkennt einen zweiten Durchlauf
	 * derselben, bereits geprüften Daten (WordPress macht das in Sonderfällen).
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $last_output = array();

	/**
	 * Eingaben zu den Kartenbildern prüfen (Routing selbst läuft über den Core).
	 *
	 * @param mixed $input Formulardaten.
	 *
	 * @return array<string, mixed>
	 */
	public function sanitize_routing( mixed $input ): array {
		$current = $this->routing->all();
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			return $current;
		}
		if ( isset( $this->last_output['routing'] ) && $input === $this->last_output['routing'] ) {
			return $this->last_output['routing'];
		}
		$out                          = $this->sanitizer->sanitize_routing( is_array( $input ) ? $input : array(), $current );
		$this->last_output['routing'] = $out;
		return $out;
	}

	/**
	 * Anfrage-Einstellungen prüfen; ein fehlendes Webhook-Geheimnis wird zufällig erzeugt.
	 *
	 * @param mixed $input Formulardaten.
	 *
	 * @return array<string, mixed>
	 */
	public function sanitize_inquiry( mixed $input ): array {
		$current = $this->inquiry->all();
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			return $current;
		}
		if ( isset( $this->last_output['inquiry'] ) && $input === $this->last_output['inquiry'] ) {
			return $this->last_output['inquiry'];
		}
		$out = $this->sanitizer->sanitize_inquiry( is_array( $input ) ? $input : array(), $current );
		if ( '' !== $out['webhook_url'] && '' === $out['webhook_secret'] ) {
			$out['webhook_secret'] = wp_generate_password( 40, false, false );
		}
		$this->last_output['inquiry'] = $out;
		return $out;
	}

	/**
	 * Eingaben prüfen (wird von WordPress beim Speichern aufgerufen).
	 *
	 * @param mixed $input Formulardaten.
	 *
	 * @return array<string, mixed>
	 */
	public function sanitize( mixed $input ): array {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			return $this->repository->raw();
		}
		if ( isset( $this->last_output['pricing'] ) && $input === $this->last_output['pricing'] ) {
			return $this->last_output['pricing'];
			// Zweiter Durchlauf derselben, bereits geprüften Daten.
		}
		// options.php hat die Eingabe bereits mit wp_unslash() bereinigt.
		$out                          = $this->sanitizer->sanitize( is_array( $input ) ? $input : array(), $this->repository->raw() );
		$this->last_output['pricing'] = $out;
		return $out;
	}

	/**
	 * CSS/JS nur auf den Plugin-Seiten laden.
	 *
	 * @param string $hook Seitenkennung.
	 */
	public function enqueue( string $hook ): void {
		if ( ! str_contains( $hook, self::SLUG ) && ! str_contains( $hook, TestCalculatorPage::SLUG ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'lmq-admin', LEDERMAIR_QUOTE_URL . 'assets/css/admin.css', array(), LEDERMAIR_QUOTE_VERSION );
		wp_enqueue_script( 'lmq-admin', LEDERMAIR_QUOTE_URL . 'assets/js/admin.js', array(), LEDERMAIR_QUOTE_VERSION, true );
		wp_localize_script(
			'lmq-admin',
			'lmqAdmin',
			array(
				'chooseImage' => __( 'Bild auswählen', 'ledermair-quote' ),
				'useImage'    => __( 'Verwenden', 'ledermair-quote' ),
				'confirm'     => __( 'Zeile wirklich entfernen?', 'ledermair-quote' ),
			)
		);
	}

	/**
	 * Reiter.
	 *
	 * @return array<string, string>
	 */
	private function tabs(): array {
		return array(
			'core'         => __( 'Fuhrpark & Sätze (Core)', 'ledermair-quote' ),
			'prices'       => __( 'Spanne & Grenzen', 'ledermair-quote' ),
			'extras'       => __( 'Stopps & Extras', 'ledermair-quote' ),
			'availability' => __( 'Verfügbarkeit', 'ledermair-quote' ),
			'inquiry'      => __( 'Anfragen & E-Mail', 'ledermair-quote' ),
		);
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'ledermair-quote' ) );
		}

		$tabs = $this->tabs();
		// Nur Anzeige-Umschaltung, keine Datenänderung – daher ohne Nonce.
		$default = 'core';
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : $default; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = $default;
		}
		$s = $this->repository->merged();

		echo '<div class="wrap lmq-admin">';
		echo '<h1>' . esc_html__( 'Sofortangebot – Einstellungen', 'ledermair-quote' ) . '</h1>';
		settings_errors();

		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab %2$s">%3$s</a>',
				esc_url( add_query_arg( 'tab', $key, admin_url( 'admin.php?page=' . self::SLUG ) ) ),
				$key === $tab ? 'nav-tab-active' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		echo '<p class="lmq-note">' . esc_html__( 'Alle Beträge netto in Euro. Ergebnis im Probe-Rechner kontrollieren.', 'ledermair-quote' ) . '</p>';

		if ( 'core' === $tab ) {
			$this->tab_core();
			echo '</div>';
			return;
		}
		if ( 'inquiry' === $tab ) {
			$this->tab_inquiry();
			echo '</div>';
			return;
		}

		echo '<form method="post" action="options.php">';
		settings_fields( self::GROUP );
		echo '<input type="hidden" name="' . esc_attr( Fields::name( '_tab' ) ) . '" value="' . esc_attr( $tab ) . '" />';

		$method = 'tab_' . $tab;
		$this->$method( $s );

		submit_button( __( 'Speichern', 'ledermair-quote' ) );
		echo '</form></div>';
	}

	/**
	 * Reiter Anfragen & E-Mail (eigene Option, eigenes Formular).
	 */
	private function tab_inquiry(): void {
		$s    = $this->inquiry->all();
		$name = static fn( string $key ) => InquirySettings::OPTION . '[' . $key . ']';

		echo '<form method="post" action="options.php">';
		settings_fields( self::GROUP_INQUIRY );

		echo '<h2>' . esc_html__( 'E-Mails', 'ledermair-quote' ) . '</h2>';
		if ( \Ledermair\Quote\Inquiry\Mailer::zentral() ) {
			echo '<p>Die E-Mails des Sofortangebots (Bestätigung an den Kunden, neue Anfrage an das Team) werden zentral unter <a href="' . esc_url( ldm_mail_vorlagen_url( \Ledermair\Quote\Inquiry\Mailer::MODUL ) ) . '">Ledermair › E-Mail</a> verwaltet – Texte, Empfänger und Ein/Aus. Absender und Kontaktdaten stehen unter Ledermair › Einstellungen.</p>';
		} else {
			echo '<h2>' . esc_html__( 'E-Mails', 'ledermair-quote' ) . '</h2>';
			$this->table_start();
			$this->row(
				__( 'Empfänger der Anfragen', 'ledermair-quote' ),
				fn() => Fields::text( $name( 'recipients' ), $s['recipients'], 'large-text', 'reisen@ledermair.at' ),
				__( 'Mehrere Adressen mit Komma trennen. Diese Mail enthält alle Daten und den Rechenweg; „Antworten“ geht direkt an den Kunden.', 'ledermair-quote' )
			);
			$this->row(
				__( 'Absender', 'ledermair-quote' ),
				function () use ( $name, $s ) {
					Fields::text( $name( 'from_name' ), $s['from_name'], 'regular-text', 'Ledermair Reisen' );
					echo ' ';
					Fields::text( $name( 'from_email' ), $s['from_email'], 'regular-text', 'reisen@ledermair.at', 'email' );
				},
				__( 'Leer = Absender aus WordPress bzw. Ihrem SMTP-Plugin. Damit Mails sicher ankommen, sollte die Absenderadresse zur Domain passen (SPF/DKIM).', 'ledermair-quote' )
			);
			$this->row(
				__( 'Bestätigung an Kunden', 'ledermair-quote' ),
				fn() => Fields::checkbox( $name( 'confirm_customer' ), ! empty( $s['confirm_customer'] ), __( 'Kunde erhält eine Bestätigung mit Zusammenfassung und Preisspanne', 'ledermair-quote' ) )
			);
			$this->row(
				__( 'Ihre Kontaktdaten', 'ledermair-quote' ),
				function () use ( $name, $s ) {
					Fields::text( $name( 'company_phone' ), $s['company_phone'], 'regular-text', '+43 …' );
					echo ' ';
					Fields::text( $name( 'company_email' ), $s['company_email'], 'regular-text', 'reisen@ledermair.at', 'email' );
				},
				__( 'Erscheinen in der Bestätigung an den Kunden.', 'ledermair-quote' )
			);
			$this->table_end();
		}

		echo '<h2>' . esc_html__( 'Anfrageformular & Datenschutz', 'ledermair-quote' ) . '</h2>';
		$this->table_start();
		$this->row(
			__( 'Link Datenschutzerklärung', 'ledermair-quote' ),
			fn() => Fields::text( $name( 'privacy_url' ), $s['privacy_url'], 'large-text', 'https://ledermair-reisen.at/datenschutz/', 'url' ),
			__( 'Wird bei der Einwilligung verlinkt. Einen Textvorschlag finden Sie unter Einstellungen → Datenschutz → „Leitfaden für Datenschutzerklärungen“.', 'ledermair-quote' )
		);
		$this->row(
			__( 'Telefon Pflichtfeld', 'ledermair-quote' ),
			fn() => Fields::checkbox( $name( 'phone_required' ), ! empty( $s['phone_required'] ), __( 'Telefonnummer muss angegeben werden', 'ledermair-quote' ) )
		);
		$this->row(
			__( 'Automatisch löschen', 'ledermair-quote' ),
			fn() => Fields::number( $name( 'retention_days' ), $s['retention_days'], '1', __( 'Tage nach dem letzten Reisetag (0 = am Tag danach)', 'ledermair-quote' ) ),
			__( 'Gelöscht wird endgültig, inklusive aller Kundendaten. Kommt ein Auftrag zustande, liegen die Daten ohnehin in Ihrer Auftragsverwaltung.', 'ledermair-quote' )
		);
		$this->table_end();

		echo '<h2>' . esc_html__( 'Spamschutz', 'ledermair-quote' ) . '</h2>';
		echo '<p>' . esc_html__( 'Immer aktiv: unsichtbares Fangfeld (Honeypot), Mindestzeit seit der Berechnung und höchstens 5 Anfragen pro Stunde je Besucher.', 'ledermair-quote' ) . '</p>';
		$this->table_start();
		$this->row(
			__( 'Mindestzeit', 'ledermair-quote' ),
			fn() => Fields::number( $name( 'min_seconds' ), $s['min_seconds'], '1', __( 'Sekunden zwischen Berechnung und Absenden', 'ledermair-quote' ) )
		);
		$this->row(
			__( 'Zusätzliches Captcha', 'ledermair-quote' ),
			fn() => Fields::select(
				$name( 'captcha' ),
				array(
					'none'      => __( 'keines (empfohlen, solange kein Spam auftritt)', 'ledermair-quote' ),
					'recaptcha' => __( 'Google reCAPTCHA v3 (unsichtbar)', 'ledermair-quote' ),
				),
				(string) $s['captcha']
			),
			__( 'reCAPTCHA lädt erst, wenn der Besucher das Anfrageformular öffnet, und überträgt Daten an Google (USA). Bitte in der Datenschutzerklärung erwähnen und ggf. im Consent-Tool berücksichtigen. Friendly Captcha folgt in Phase 3.', 'ledermair-quote' )
		);
		$this->row(
			__( 'reCAPTCHA-Schlüssel', 'ledermair-quote' ),
			function () use ( $name, $s ) {
				Fields::text( $name( 'recaptcha_site' ), $s['recaptcha_site'], 'regular-text', __( 'Websiteschlüssel', 'ledermair-quote' ) );
				echo ' ';
				printf(
					'<input type="password" name="%1$s" value="" class="regular-text" autocomplete="new-password" placeholder="%2$s" />',
					esc_attr( $name( 'recaptcha_secret' ) ),
					esc_attr( '' !== (string) $s['recaptcha_secret'] ? __( '•••• gespeichert – leer lassen zum Behalten', 'ledermair-quote' ) : __( 'Geheimer Schlüssel', 'ledermair-quote' ) )
				);
				echo ' ' . esc_html__( 'Mindestwert', 'ledermair-quote' ) . ' ';
				Fields::number( $name( 'recaptcha_score' ), $s['recaptcha_score'], '0.1', '', 0 );
			}
		);
		$this->table_end();

		echo '<h2>' . esc_html__( 'Schnittstelle (Webhook)', 'ledermair-quote' ) . '</h2>';
		echo '<p>' . esc_html__( 'Jede neue Anfrage wird als JSON (inkl. Kundendaten und Rechenweg) an diese Adresse geschickt – z. B. an einen Empfänger, der sie in Kuschick BusPro.net anlegt. Bei Fehlern wird bis zu 5-mal erneut versucht. Den Stand sehen Sie bei jeder Anfrage.', 'ledermair-quote' ) . '</p>';
		$this->table_start();
		$this->row(
			__( 'Webhook-Adresse', 'ledermair-quote' ),
			fn() => Fields::text( $name( 'webhook_url' ), $s['webhook_url'], 'large-text', 'https://…', 'url' ),
			__( 'Nur https. Leer = keine Übertragung.', 'ledermair-quote' )
		);
		$this->row(
			__( 'Geheimnis (Signatur)', 'ledermair-quote' ),
			fn() => Fields::text( $name( 'webhook_secret' ), $s['webhook_secret'], 'large-text code', __( 'wird beim Speichern automatisch erzeugt', 'ledermair-quote' ) ),
			__( 'Der Empfänger prüft damit die Kopfzeile „X-Ledermair-Signature: sha256=…“ (HMAC-SHA256 des Inhalts). Geheim halten.', 'ledermair-quote' )
		);
		$this->table_end();

		submit_button( __( 'Speichern', 'ledermair-quote' ) );
		echo '</form>';
	}

	/**
	 * Reiter „Fuhrpark & Sätze“: Hinweis auf den Core, Übersicht der Busse und Kartenbilder.
	 */
	private function tab_core(): void {
		$r    = $this->routing->all();
		$name = static fn( string $key ) => RoutingSettings::OPTION . '[' . $key . ']';
		$link = static fn( string $page, string $text ) => '<a href="' . esc_url( admin_url( 'admin.php?page=' . $page ) ) . '">' . esc_html( $text ) . '</a>';

		if ( ! Bridge::ok() ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Das Plugin „Ledermair Suite Core“ (ab 0.2) ist nicht aktiv. Ohne Core zeigt das Formular keine Preise, sondern lädt zur Anfrage ein.', 'ledermair-quote' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Ab Version 1.0 werden Busse, Preise, Zuschläge, Lenkzeiten, Maut, Betriebshof und der Routing-Schlüssel nur noch zentral im „Ledermair Suite Core“ gepflegt – sie gelten dann für alle Ledermair-Plugins gleich.', 'ledermair-quote' ) . '</p><ul class="ul-disc">';
			echo '<li>' . wp_kses_post( $link( 'ldm-bustypen', __( 'Bustypen (Sitze, Preise, Ausstattung)', 'ledermair-quote' ) ) ) . ' – ' . esc_html__( 'Häkchen „Sofortangebot“ setzen, damit ein Bustyp hier angeboten wird.', 'ledermair-quote' ) . '</li>';
			echo '<li>' . wp_kses_post( $link( 'ldm-kalkulation', __( 'Kalkulationssätze', 'ledermair-quote' ) ) ) . ' – ' . esc_html__( 'Betriebshof, MwSt., Zeiten, Zuschläge, Saisonen, Lenkzeiten, Maut.', 'ledermair-quote' ) . '</li>';
			echo '<li>' . wp_kses_post( $link( 'ldm-einstellungen', __( 'Einstellungen', 'ledermair-quote' ) ) ) . ' – ' . esc_html__( 'OpenRouteService-Schlüssel, Fahrzeit-Faktor, Länder der Ortssuche.', 'ledermair-quote' ) . '</li>';
			echo '<li>' . wp_kses_post( $link( 'ldm-probe', __( 'Probe-Rechner des Core', 'ledermair-quote' ) ) ) . '</li>';
			echo '</ul></div>';

			$depot = $this->routing->depot();
			echo '<p><strong>' . esc_html__( 'Betriebshof:', 'ledermair-quote' ) . '</strong> ' . ( null !== $depot ? esc_html( sprintf( '%s (%s, %s)', $depot->label, $depot->lat, $depot->lng ) ) : esc_html__( 'noch ohne Koordinaten', 'ledermair-quote' ) ) . '</p>';

			$fleet = $this->repository->config()->fleet;
			echo '<h2>' . esc_html__( 'Busse im Sofortangebot', 'ledermair-quote' ) . '</h2>';
			if ( array() === $fleet ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Im Core ist noch kein Bustyp für das Sofortangebot freigegeben (oder es fehlen Preise). Bis dahin gibt es keine Preisspanne.', 'ledermair-quote' ) . '</p></div>';
			} else {
				echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Bustyp', 'ledermair-quote' ) . '</th><th>' . esc_html__( 'Sitze', 'ledermair-quote' ) . '</th><th>' . esc_html__( '€/km', 'ledermair-quote' ) . '</th><th>' . esc_html__( '€/Std.', 'ledermair-quote' ) . '</th><th>' . esc_html__( 'Mindestpreis', 'ledermair-quote' ) . '</th><th>' . esc_html__( 'Tagessatz', 'ledermair-quote' ) . '</th><th>' . esc_html__( 'Ausstattung', 'ledermair-quote' ) . '</th></tr></thead><tbody>';
				foreach ( $fleet as $bus ) {
					printf(
						'<tr><td>%1$s</td><td>%2$d</td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$s</td><td>%7$s</td></tr>',
						esc_html( $bus->name ),
						(int) $bus->seats,
						esc_html( number_format_i18n( $bus->price_km, 2 ) ),
						esc_html( number_format_i18n( $bus->price_hour, 2 ) ),
						esc_html( number_format_i18n( $bus->min_price, 2 ) ),
						esc_html( $bus->day_rate > 0 ? number_format_i18n( $bus->day_rate, 2 ) : '–' ),
						esc_html( implode( ', ', array_map( static fn( $e ) => Labels::equipment()[ $e ] ?? $e, $bus->equipment ) ) )
					);
				}
				echo '</tbody></table>';
			}
		}//end if

		echo '<h2>' . esc_html__( 'Kartenbilder', 'ledermair-quote' ) . '</h2>';
		echo '<form method="post" action="options.php">';
		settings_fields( self::GROUP_ROUTING );
		$this->table_start();
		$this->row(
			__( 'Adresse der Kartenbilder', 'ledermair-quote' ),
			fn() => Fields::text( $name( 'tile_url' ), $r['tile_url'], 'large-text', \Ledermair\Quote\Maps\TileProxy::DEFAULT_URL ),
			__( 'Adresse mit {z}, {x}, {y}. Standard: OpenStreetMap (bei geringem Aufkommen frei nutzbar). Für viel Verkehr einen kommerziellen Anbieter mit Schlüssel eintragen. Kacheln werden 30 Tage in wp-content/uploads/lmq-tiles gespeichert.', 'ledermair-quote' )
		);
		$this->table_end();
		submit_button( __( 'Speichern', 'ledermair-quote' ) );
		echo '</form>';
	}

	/**
	 * Reiter Preise & Spanne.
	 *
	 * @param array<string, mixed> $s Einstellungen.
	 */
	private function tab_prices( array $s ): void {
		$this->table_start();
		$this->row(
			__( 'Preisspanne', 'ledermair-quote' ),
			function () use ( $s ) {
				echo esc_html__( 'von −', 'ledermair-quote' ) . ' ';
				Fields::number( Fields::name( 'range', 'minus' ), $s['range']['minus'], '0.5', '%' );
				echo ' &nbsp; ' . esc_html__( 'bis +', 'ledermair-quote' ) . ' ';
				Fields::number( Fields::name( 'range', 'plus' ), $s['range']['plus'], '0.5', '%' );
				echo ' &nbsp; ' . esc_html__( 'gerundet auf', 'ledermair-quote' ) . ' ';
				Fields::number( Fields::name( 'range', 'rounding' ), $s['range']['rounding'], '1', '€', 1 );
			},
			__( 'Der berechnete Preis wird zur Spanne „von – bis“. Untergrenze wird ab-, Obergrenze aufgerundet.', 'ledermair-quote' )
		);
		$this->row(
			__( 'Max. Busse pro Anfrage', 'ledermair-quote' ),
			fn() => Fields::number( Fields::name( 'max_buses' ), $s['max_buses'], '1', '', 1 ),
			__( 'Bei größeren Gruppen gibt es keine Spanne, sondern nur das Anfrageformular.', 'ledermair-quote' )
		);
		$this->row(
			__( 'Mindestvorlauf', 'ledermair-quote' ),
			fn() => Fields::number( Fields::name( 'limits', 'lead_time_hours' ), $s['limits']['lead_time_hours'], '1', __( 'Stunden', 'ledermair-quote' ) )
		);
		$this->row(
			__( 'Höchstdistanz Start → Ziel', 'ledermair-quote' ),
			fn() => Fields::number( Fields::name( 'limits', 'max_distance_km' ), $s['limits']['max_distance_km'], '1', 'km', 1 )
		);
		$this->table_end();
	}

	/**
	 * Reiter Stopps & Extras.
	 *
	 * @param array<string, mixed> $s Einstellungen.
	 */
	private function tab_extras( array $s ): void {
		echo '<h2>' . esc_html__( 'Zwischenstopps', 'ledermair-quote' ) . '</h2>';
		$this->table_start();
		$this->row(
			__( 'Zustieg', 'ledermair-quote' ),
			fn() => Fields::number( Fields::name( 'stops', 'boarding' ), $s['stops']['boarding'], '1', __( 'Minuten', 'ledermair-quote' ) )
		);
		$this->row(
			__( 'Pause', 'ledermair-quote' ),
			fn() => Fields::number( Fields::name( 'stops', 'break' ), $s['stops']['break'], '1', __( 'Minuten', 'ledermair-quote' ) ),
			__( 'Ab 45 Minuten zählt die Pause als Fahrer-Pflichtpause.', 'ledermair-quote' )
		);
		$this->row(
			__( 'Sehenswürdigkeit (Vorschlag)', 'ledermair-quote' ),
			fn() => Fields::number( Fields::name( 'stops', 'sight' ), $s['stops']['sight'], '5', __( 'Minuten – der Kunde kann die Dauer ändern', 'ledermair-quote' ) )
		);
		$this->table_end();

		echo '<h2>' . esc_html__( 'Wünsche', 'ledermair-quote' ) . '</h2>';
		$equipment = array( '' => __( '– keine –', 'ledermair-quote' ) ) + Labels::equipment();
		$this->table_start();
		foreach ( Labels::wishes() as $key => $label ) {
			$extra = (array) ( $s['extras'][ $key ] ?? array() );
			$this->row(
				$label,
				function () use ( $key, $extra, $equipment ) {
					Fields::number( Fields::name( 'extras', $key, 'price_per_day' ), $extra['price_per_day'] ?? 0, '1', __( '€ pro Tag', 'ledermair-quote' ) );
					echo ' &nbsp; ' . esc_html__( 'benötigt:', 'ledermair-quote' ) . ' ';
					Fields::select( Fields::name( 'extras', $key, 'requires' ), $equipment, (string) ( $extra['requires'] ?? '' ) );
				}
			);
		}
		$this->table_end();
	}

	/**
	 * Reiter Verfügbarkeit.
	 *
	 * @param array<string, mixed> $s Einstellungen.
	 */
	private function tab_availability( array $s ): void {
		$a = (array) ( $s['availability'] ?? array() );
		echo '<p>' . esc_html__( 'Bis zur Anbindung an Kuschick BusPro.net: Zeiträume, in denen kein eigener Bus frei ist. „Nur Anmietung“ rechnet den Aufschlag ein, „ausgebucht“ zeigt keine Spanne, sondern lädt zur Anfrage ein.', 'ledermair-quote' ) . '</p>';
		$this->table_start();
		$this->row(
			__( 'Aufschlag Fremdanmietung', 'ledermair-quote' ),
			fn() => Fields::number( Fields::name( 'availability', 'rental_percent' ), $a['rental_percent'] ?? 0, '0.5', '%' )
		);
		$this->table_end();

		echo '<table class="widefat lmq-repeater"><thead><tr><th>' . esc_html__( 'von', 'ledermair-quote' ) . '</th><th>' . esc_html__( 'bis', 'ledermair-quote' ) . '</th><th>' . esc_html__( 'Status', 'ledermair-quote' ) . '</th><th>' . esc_html__( 'Notiz (intern)', 'ledermair-quote' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( array_values( (array) ( $a['calendar'] ?? array() ) ) as $i => $row ) {
			$this->calendar_row( (string) $i, (array) $row );
		}
		echo '</tbody></table><template class="lmq-template">';
		$this->calendar_row( '__i__', array() );
		echo '</template><p><button type="button" class="button lmq-add-row">' . esc_html__( '+ Zeitraum hinzufügen', 'ledermair-quote' ) . '</button></p>';
	}

	/**
	 * Zeile Kalender.
	 *
	 * @param string               $i   Index.
	 * @param array<string, mixed> $row Werte.
	 */
	private function calendar_row( string $i, array $row ): void {
		echo '<tr><td>';
		Fields::text( Fields::name( 'availability', 'calendar', $i, 'from' ), $row['from'] ?? '', '', '', 'date' );
		echo '</td><td>';
		Fields::text( Fields::name( 'availability', 'calendar', $i, 'to' ), $row['to'] ?? '', '', '', 'date' );
		echo '</td><td>';
		Fields::select(
			Fields::name( 'availability', 'calendar', $i, 'status' ),
			array(
				'rental'     => __( 'Nur Anmietung', 'ledermair-quote' ),
				'booked_out' => __( 'Ausgebucht', 'ledermair-quote' ),
			),
			(string) ( $row['status'] ?? 'rental' )
		);
		echo '</td><td>';
		Fields::text( Fields::name( 'availability', 'calendar', $i, 'note' ), $row['note'] ?? '' );
		echo '</td><td><button type="button" class="button-link-delete lmq-remove-row">' . esc_html__( 'Entfernen', 'ledermair-quote' ) . '</button></td></tr>';
	}

	/**
	 * Beginn einer Formulartabelle.
	 */
	private function table_start(): void {
		echo '<table class="form-table" role="presentation"><tbody>';
	}

	/**
	 * Ende einer Formulartabelle.
	 */
	private function table_end(): void {
		echo '</tbody></table>';
	}

	/**
	 * Eine Zeile mit Beschriftung, Feld(ern) und Hilfetext.
	 *
	 * @param string   $label Beschriftung.
	 * @param callable $field Gibt das Feld aus.
	 * @param string   $help  Hilfetext.
	 */
	private function row( string $label, callable $field, string $help = '' ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
		$field();
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}
}
