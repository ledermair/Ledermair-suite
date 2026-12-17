<?php
/**
 * Admin-Menü „Ledermair“, Hinweise und gemeinsame Hilfen.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Admin;

use Ledermair\Suite\Core\Saetze;

defined( 'ABSPATH' ) || exit;

/**
 * Menü und Rahmen.
 */
final class Admin {

	public const SLUG = 'ldm';

	/**
	 * Hooks setzen.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menue' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'skripte' ) );
		add_filter( 'admin_body_class', static fn( $k ) => self::ist_ledermair_seite() ? $k . ' ldm-design' : $k );
		add_action( 'admin_notices', array( self::class, 'hinweise' ) );
		add_action( 'wp_ajax_ldm_adresse', array( self::class, 'ajax_adresse' ) );
		Seite_Bustypen::init();
		Seite_Fahrzeuge::init();
		Seite_Saetze::init();
		Seite_Einstellungen::init();
		Seite_Import::init();
		Seite_Email::init();
		Modul_Menue::init();
		Seite_Rabatte::init();
		Seite_Storno::init();
	}

	/**
	 * Menü „Ledermair“.
	 */
	public static function menue(): void {
		add_menu_page( 'Ledermair', 'Ledermair', 'ldm_zugang', self::SLUG, array( Seite_Uebersicht::class, 'anzeigen' ), 'dashicons-car', 26 );
		add_submenu_page( self::SLUG, 'Übersicht', 'Übersicht', 'ldm_zugang', self::SLUG, array( Seite_Uebersicht::class, 'anzeigen' ) );
		add_submenu_page( self::SLUG, 'Bustypen', 'Bustypen', 'ldm_fuhrpark_bearbeiten', 'ldm-bustypen', array( Seite_Bustypen::class, 'anzeigen' ) );
		add_submenu_page( self::SLUG, 'Fahrzeuge', 'Fahrzeuge', 'ldm_fuhrpark_bearbeiten', 'ldm-fahrzeuge', array( Seite_Fahrzeuge::class, 'anzeigen' ) );
		add_submenu_page( self::SLUG, 'Kalkulationssätze', 'Kalkulation', 'ldm_saetze_bearbeiten', 'ldm-kalkulation', array( Seite_Saetze::class, 'anzeigen' ) );
		add_submenu_page( self::SLUG, 'Kalkulation testen', 'Probe-Rechner', 'ldm_zugang', 'ldm-probe', array( Seite_Probe::class, 'anzeigen' ) );
		add_submenu_page( self::SLUG, 'Rabattcodes & Gutscheine', 'Rabattcodes', Seite_Rabatte::RECHT, Seite_Rabatte::SEITE, array( Seite_Rabatte::class, 'anzeigen' ) );
		add_submenu_page( self::SLUG, 'Stornobedingungen', 'Stornobedingungen', 'ldm_einstellungen_bearbeiten', Seite_Storno::SEITE, array( Seite_Storno::class, 'anzeigen' ) );
		/**
		 * Module hängen hier ihre Seiten unter „Ledermair“ ein.
		 *
		 * @param string $eltern Slug des Hauptmenüs („ldm“) für add_submenu_page().
		 */
		do_action( 'ldm_admin_menue', self::SLUG );
		add_submenu_page( self::SLUG, 'E-Mail', 'E-Mail', 'ldm_einstellungen_bearbeiten', 'ldm-email', array( Seite_Email::class, 'anzeigen' ) );
		add_submenu_page( self::SLUG, 'Einstellungen', 'Einstellungen', 'ldm_einstellungen_bearbeiten', 'ldm-einstellungen', array( Seite_Einstellungen::class, 'anzeigen' ) );
		add_submenu_page( self::SLUG, 'Import aus Modulen', 'Import', 'ldm_einstellungen_bearbeiten', 'ldm-import', array( Seite_Import::class, 'anzeigen' ) );
	}

	/**
	 * CSS/JS nur auf eigenen Seiten.
	 *
	 * @param string $hook Seitenkennung.
	 */
	public static function skripte( string $hook ): void {
		$seite = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::ist_ledermair_seite() ) {
			wp_enqueue_style( 'ldm-design', LDM_CORE_URL . 'assets/design.css', array(), LDM_CORE_VERSION );
		}
		if ( self::SLUG !== $seite && ! str_starts_with( $seite, 'ldm-' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'ldm-core-admin', LDM_CORE_URL . 'assets/admin.css', array(), LDM_CORE_VERSION );
		wp_enqueue_style( 'ldm-bildbearbeitung' );
		wp_enqueue_script( 'ldm-core-admin', LDM_CORE_URL . 'assets/admin.js', array( 'ldm-bildbearbeitung', 'wp-api-fetch' ), LDM_CORE_VERSION, true );
	}

	/**
	 * Seite des Core oder eines Moduls unter „Ledermair“ (bekommt das Ledermair-Design)?
	 */
	public static function ist_ledermair_seite(): bool {
		$seite = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return self::SLUG === $seite || str_starts_with( $seite, 'ldm-' ) || Modul_Menue::ist_modulseite();
	}

	/**
	 * Adresssuche für Admin-Formulare (admin-ajax.php?action=ldm_adresse&q=…).
	 */
	public static function ajax_adresse(): void {
		if ( ! current_user_can( 'ldm_zugang' ) ) {
			wp_send_json_error( 'Keine Berechtigung.', 403 );
		}
		check_ajax_referer( 'ldm_adresse' );
		$r = ldm_adresse_suchen( sanitize_text_field( wp_unslash( (string) ( $_GET['q'] ?? '' ) ) ) );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( $r->get_error_message() );
		}
		wp_send_json_success( $r );
	}

	/**
	 * Rückmeldung für die nächste Seite merken.
	 *
	 * @param string $text Text.
	 * @param string $art  success | error | warning | info.
	 */
	public static function melden( string $text, string $art = 'success' ): void {
		$k   = 'ldm_hinweis_' . get_current_user_id();
		$alt = get_transient( $k );
		$alt = is_array( $alt ) ? $alt : array();
		$alt[] = array( $text, $art );
		set_transient( $k, $alt, 120 );
	}

	/**
	 * Gemerkte Rückmeldungen und allgemeine Warnungen anzeigen.
	 */
	public static function hinweise(): void {
		$seite = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::SLUG !== $seite && ! str_starts_with( $seite, 'ldm-' ) ) {
			return;
		}
		$k = 'ldm_hinweis_' . get_current_user_id();
		foreach ( (array) get_transient( $k ) as $h ) {
			if ( is_array( $h ) && 2 === count( $h ) ) {
				printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $h[1] ), wp_kses_post( $h[0] ) );
			}
		}
		delete_transient( $k );
		if ( ! Saetze::lesen()['geprueft'] && current_user_can( 'ldm_saetze_bearbeiten' ) && 'ldm-kalkulation' !== $seite ) {
			printf(
				'<div class="notice notice-warning"><p><b>Kalkulationssätze noch nicht geprüft.</b> Die Werte sind Platzhalter bzw. frisch übernommen. <a href="%s">Jetzt prüfen</a></p></div>',
				esc_url( admin_url( 'admin.php?page=ldm-kalkulation' ) )
			);
		}
	}

	/**
	 * Berechtigung und Nonce eines Formulars prüfen, sonst abbrechen.
	 *
	 * @param string $recht  Benötigtes Recht.
	 * @param string $aktion Nonce-Aktion.
	 */
	public static function pruefen( string $recht, string $aktion ): void {
		if ( ! current_user_can( $recht ) ) {
			wp_die( 'Dafür fehlt Ihnen die Berechtigung.', 'Keine Berechtigung', array( 'response' => 403 ) );
		}
		check_admin_referer( $aktion );
	}

	/**
	 * Zurück zu einer Seite.
	 *
	 * @param string               $seite Slug.
	 * @param array<string, mixed> $args  Weitere Parameter.
	 */
	public static function zurueck( string $seite, array $args = array() ): void {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $seite ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * POST-Daten ohne WordPress-Slashes.
	 *
	 * @return array<string, mixed>
	 */
	public static function post(): array {
		return wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce wird in pruefen() geprüft.
	}
}
