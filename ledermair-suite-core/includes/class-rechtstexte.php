<?php
/**
 * AGB/Reisebedingungen und Datenschutzerklärung zentral (ab Core 0.14.0, API 13).
 *
 * Text aus den Einstellungen oder – wenn leer – automatisch von der Seite (Link in den Einstellungen) gelesen und
 * 12 Stunden zwischengespeichert. Auf der Website öffnen sich alle Links auf diese Seiten in einem Fenster
 * mit „Akzeptieren“; das zugehörige Häkchen im Formular wird gesetzt. Module brauchen dafür nichts zu ändern.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Rechtstexte.
 */
final class Rechtstexte {

	public const ARTEN = array(
		'agb'         => array( 'titel' => 'Allgemeine Geschäfts- und Reisebedingungen', 'kurz' => 'AGB', 'url' => 'agb_url', 'text' => 'agb_text', 'version' => 'agb_version' ),
		'datenschutz' => array( 'titel' => 'Datenschutzerklärung', 'kurz' => 'Datenschutzerklärung', 'url' => 'datenschutz_url', 'text' => 'datenschutz_text', 'version' => 'datenschutz_version' ),
	);

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'rest' ) );
		add_action( 'init', array( self::class, 'registrieren' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'einbinden' ), 20 );
		add_action( 'ldm_einstellungen_gespeichert', array( self::class, 'zwischenspeicher_leeren' ) );
	}

	/** Skript und Stil registrieren. */
	public static function registrieren(): void {
		wp_register_style( 'ldm-rechtstexte', LDM_CORE_URL . 'assets/rechtstexte.css', array(), LDM_CORE_VERSION );
		wp_register_script( 'ldm-rechtstexte', LDM_CORE_URL . 'assets/rechtstexte.js', array(), LDM_CORE_VERSION, true );
	}

	/** Auf jeder Seite der Website (klein, Text wird erst beim Klick geladen). */
	public static function einbinden(): void {
		$e = Einstellungen::lesen();
		if ( empty( $e['rechtstexte_fenster'] ) ) {
			return;
		}
		$urls = array();
		foreach ( self::ARTEN as $k => $a ) {
			$urls[ $k ] = (string) $e[ $a['url'] ];
		}
		wp_enqueue_style( 'ldm-rechtstexte' );
		wp_enqueue_script( 'ldm-rechtstexte' );
		wp_add_inline_script(
			'ldm-rechtstexte',
			'window.LDM_RECHT=' . wp_json_encode(
				array(
					'rest'   => esc_url_raw( rest_url( 'ledermair/v1/rechtstext/' ) ),
					'urls'   => $urls,
					'titel'  => array_map( static fn( $a ) => $a['titel'], self::ARTEN ),
					'kurz'   => array_map( static fn( $a ) => $a['kurz'], self::ARTEN ),
				)
			) . ';',
			'before'
		);
	}

	/** REST: GET /wp-json/ledermair/v1/rechtstext/agb|datenschutz */
	public static function rest(): void {
		register_rest_route(
			'ledermair/v1',
			'/rechtstext/(?P<art>agb|datenschutz)',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function ( \WP_REST_Request $r ) {
					$t = self::text( (string) $r['art'] );
					$res = new \WP_REST_Response( $t, '' === $t['html'] ? 404 : 200 );
					$res->header( 'Cache-Control', 'public, max-age=600' );
					return $res;
				},
			)
		);
	}

	/**
	 * Text einer Art.
	 *
	 * @return array{art: string, titel: string, html: string, url: string, version: string, quelle: string}
	 */
	public static function text( string $art, bool $neu_laden = false ): array {
		$a = self::ARTEN[ $art ] ?? null;
		if ( ! $a ) {
			return array( 'art' => $art, 'titel' => '', 'html' => '', 'url' => '', 'version' => '', 'quelle' => 'fehlt' );
		}
		$e   = Einstellungen::lesen();
		$out = array( 'art' => $art, 'titel' => $a['titel'], 'html' => '', 'url' => (string) $e[ $a['url'] ], 'version' => (string) $e[ $a['version'] ], 'quelle' => 'fehlt' );
		$eig = trim( (string) $e[ $a['text'] ] );
		if ( '' !== trim( wp_strip_all_tags( $eig ) ) ) {
			$out['html']   = wp_kses_post( $eig );
			$out['quelle'] = 'einstellungen';
			return $out;
		}
		if ( '' === $out['url'] ) {
			return $out;
		}
		$schluessel = 'ldm_recht_' . $art . '_' . md5( $out['url'] );
		$html       = $neu_laden ? false : get_transient( $schluessel );
		if ( false === $html ) {
			$html = self::von_seite( $out['url'] );
			if ( is_wp_error( $html ) ) {
				$out['fehler'] = $html->get_error_message();
				$alt           = get_option( $schluessel . '_alt', '' ); // letzter guter Stand, falls die Seite kurz nicht erreichbar ist
				$html          = is_string( $alt ) ? $alt : '';
				set_transient( $schluessel, $html, '' === $html ? 300 : HOUR_IN_SECONDS );
			} else {
				set_transient( $schluessel, $html, 12 * HOUR_IN_SECONDS );
				update_option( $schluessel . '_alt', $html, false );
			}
		}
		if ( '' !== $html ) {
			$out['html']   = (string) $html;
			$out['quelle'] = 'website';
		}
		return $out;
	}

	/** Nach dem Speichern der Einstellungen neu laden. */
	public static function zwischenspeicher_leeren(): void {
		$e = Einstellungen::lesen();
		foreach ( self::ARTEN as $k => $a ) {
			delete_transient( 'ldm_recht_' . $k . '_' . md5( (string) $e[ $a['url'] ] ) );
		}
	}

	/**
	 * Hauptinhalt einer Seite lesen (ohne Kopf, Menü, Fuß, Formulare, Skripte) und auf einfache Formatierung bringen.
	 *
	 * @return string|\WP_Error
	 */
	public static function von_seite( string $url ) {
		$r = wp_remote_get( $url, array( 'timeout' => 15, 'redirection' => 3, 'user-agent' => 'Ledermair Suite Core/' . LDM_CORE_VERSION ) );
		if ( is_wp_error( $r ) ) {
			return new \WP_Error( 'ldm_recht', 'Seite nicht erreichbar: ' . $r->get_error_message() );
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return new \WP_Error( 'ldm_recht', 'Seite antwortet mit Fehler ' . (int) wp_remote_retrieve_response_code( $r ) . '.' );
		}
		return self::auslesen( (string) wp_remote_retrieve_body( $r ), $url );
	}

	/**
	 * Hauptinhalt aus HTML.
	 *
	 * @return string|\WP_Error
	 */
	public static function auslesen( string $seite, string $url = '' ) {
		if ( '' === trim( $seite ) || ! class_exists( '\DOMDocument' ) ) {
			return new \WP_Error( 'ldm_recht', 'Seite leer oder PHP-Erweiterung DOM fehlt.' );
		}
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $seite, LIBXML_NONET );
		libxml_clear_errors();
		$xp     = new \DOMXPath( $doc );
		$wurzel = null;
		foreach ( array( '//main', '//*[@id="main"]', '//article', '//*[contains(concat(" ",normalize-space(@class)," ")," entry-content ")]', '//*[@id="content"]', '//body' ) as $q ) {
			$n = $xp->query( $q );
			if ( $n && $n->length ) {
				$wurzel = $n->item( 0 );
				break;
			}
		}
		if ( ! $wurzel ) {
			return new \WP_Error( 'ldm_recht', 'Kein Inhalt gefunden.' );
		}
		foreach ( array( 'script', 'style', 'noscript', 'form', 'nav', 'header', 'footer', 'iframe', 'svg', 'button', 'input', 'select', 'textarea', 'img', 'figure', 'video', 'aside' ) as $tag ) {
			$liste = iterator_to_array( $wurzel->getElementsByTagName( $tag ) );
			foreach ( $liste as $x ) {
				$x->parentNode && $x->parentNode->removeChild( $x );
			}
		}
		$html = '';
		foreach ( $wurzel->childNodes as $c ) {
			$html .= $doc->saveHTML( $c );
		}
		// Blöcke vereinfachen: div/section → Absätze, h1 entfällt (Titel steht im Fenster), Rest über wp_kses.
		$html = (string) preg_replace( '#<h1\b[^>]*>.*?</h1>#is', '', $html );
		$html = (string) preg_replace( '#</?(div|section|span|font|center)\b[^>]*>#i', "\n", $html );
		$html = wp_kses(
			$html,
			array(
				'p' => array(), 'br' => array(), 'strong' => array(), 'b' => array(), 'em' => array(), 'i' => array(), 'u' => array(),
				'h2' => array(), 'h3' => array(), 'h4' => array(), 'h5' => array(), 'ul' => array(), 'ol' => array(), 'li' => array(),
				'a' => array( 'href' => true ), 'table' => array(), 'thead' => array(), 'tbody' => array(), 'tr' => array(), 'th' => array(), 'td' => array(), 'blockquote' => array(), 'hr' => array(),
			)
		);
		$html = (string) preg_replace( '#<p>\s*(&nbsp;|\xC2\xA0)?\s*</p>#i', '', $html );
		$html = trim( wpautop( (string) preg_replace( "#\n\s*\n+#", "\n\n", $html ) ) );
		$html = (string) preg_replace( '#<p>\s*</p>#', '', $html );
		if ( mb_strlen( wp_strip_all_tags( $html ) ) < 200 ) {
			return new \WP_Error( 'ldm_recht', 'Auf der Seite wurde kaum Text gefunden.' );
		}
		// Links: relative Adressen absolut machen, extern im neuen Tab
		if ( '' !== $url ) {
			$port  = wp_parse_url( $url, PHP_URL_PORT );
			$basis = (string) wp_parse_url( $url, PHP_URL_SCHEME ) . '://' . (string) wp_parse_url( $url, PHP_URL_HOST ) . ( $port ? ':' . $port : '' );
			$html  = (string) preg_replace( '#href="/(?!/)#', 'href="' . $basis . '/', $html );
		}
		return (string) preg_replace( '#<a href=#', '<a target="_blank" rel="noopener" href=', $html );
	}
}
