<?php
/**
 * Module unter „Ledermair“ einordnen (ab 0.6.0, API-Stand 6).
 *
 * Ein Modul nennt bei der Anmeldung sein eigenes Hauptmenü (Option „menue“). Der Core blendet dieses Hauptmenü aus
 * und zeigt das Modul stattdessen als einen Punkt unter „Ledermair“. Die Unterseiten des Moduls bleiben erreichbar
 * und erscheinen oben auf jeder Seite des Moduls als Reiter. So gibt es im WordPress-Menü nur noch „Ledermair“.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Admin;

use Ledermair\Suite\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Modul-Menüs unter „Ledermair“.
 */
final class Modul_Menue {

	/** Reihenfolge der bekannten Module im Menü. */
	private const REIHENFOLGE = array( 'rb', 'sa', 'te', 'az', 'ww' );

	/**
	 * Eingeordnete Module: Hauptmenü-Slug => [name, link, seiten].
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $module = array();

	/**
	 * Während der Menü-Ausgabe umgeleitete Hauptmenüs.
	 *
	 * @var array<int, string>
	 */
	private static array $umgeleitet = array();

	/** Modul der aktuellen Seite (Hauptmenü-Slug) und die ursprünglich aktive Unterseite. */
	private static string $aktiv = '';
	private static string $aktiv_seite = '';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'einordnen' ), 9999 );
		add_filter( 'parent_file', array( self::class, 'eltern' ), 9999 );
		add_filter( 'submenu_file', array( self::class, 'unterseite' ), 9999, 2 );
		add_action( 'all_admin_notices', array( self::class, 'reiter' ), 1 );
		add_filter( 'admin_body_class', array( self::class, 'body_klasse' ) );
		add_action( 'adminmenu', array( self::class, 'menue_fertig' ) );
	}

	/**
	 * Adresse eines Menü-Slugs.
	 *
	 * @param string $slug Slug aus add_menu_page/add_submenu_page.
	 */
	private static function url( string $slug ): string {
		return str_contains( $slug, '.php' ) ? $slug : 'admin.php?page=' . $slug;
	}

	/**
	 * Hauptmenüs der Module ausblenden und als Punkte unter „Ledermair“ einhängen.
	 */
	public static function einordnen(): void {
		global $menu, $submenu;
		if ( ! is_array( $menu ) ) {
			return;
		}
		// Benutzer ohne Recht auf die Core-Seiten (z. B. Redakteure) sehen unter „Ledermair“ nur ihre Module.
		if ( ! isset( $submenu[ Admin::SLUG ] ) ) {
			$submenu[ Admin::SLUG ] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
		$liste = Module::alle();
		uksort(
			$liste,
			static function ( $a, $b ) {
				$x = array_search( $a, self::REIHENFOLGE, true );
				$y = array_search( $b, self::REIHENFOLGE, true );
				return ( false === $x ? 99 : $x ) <=> ( false === $y ? 99 : $y );
			}
		);
		$neu = array();
		foreach ( $liste as $m ) {
			$slug = (string) ( $m['menue'] ?? '' );
			if ( '' === $slug ) {
				continue;
			}
			$haupt = null;
			foreach ( $menu as $i => $eintrag ) {
				if ( isset( $eintrag[2] ) && $eintrag[2] === $slug ) {
					$haupt = $i;
					break;
				}
			}
			if ( null === $haupt ) {
				continue;
			}
			$seiten = array_values( (array) ( $submenu[ $slug ] ?? array() ) );
			if ( ! $seiten ) {
				$seiten = array( array( $menu[ $haupt ][0], $menu[ $haupt ][1], $slug ) );
			}
			// Erste Seite, die der Benutzer sehen darf, ist das Ziel des Menüpunkts.
			$ziel = null;
			foreach ( $seiten as $s ) {
				if ( current_user_can( (string) $s[1] ) ) {
					$ziel = $s;
					break;
				}
			}
			unset( $menu[ $haupt ] ); // Unterseiten bleiben in $submenu und damit erreichbar.
			if ( ! $ziel ) {
				continue;
			}
			$link                   = self::url( (string) $ziel[2] );
			self::$module[ $slug ] = array( 'name' => $m['name'], 'link' => $link, 'seiten' => $seiten );
			$neu[]                  = array( $m['name'], (string) $ziel[1], $link, $m['name'] );
		}
		if ( ! $neu ) {
			if ( ! $submenu[ Admin::SLUG ] ) {
				unset( $submenu[ Admin::SLUG ] );
			}
			return;
		}
		// Bisherige Verweise der Module (über „ldm_admin_menue“) durch die neuen Punkte ersetzen.
		$links = array_column( $neu, 2 );
		$alt   = array_values(
			array_filter(
				$submenu[ Admin::SLUG ],
				static fn( $e ) => ! in_array( self::url( (string) $e[2] ), $links, true )
			)
		);
		$pos = count( $alt );
		foreach ( $alt as $i => $e ) {
			if ( 'ldm-email' === $e[2] ) {
				$pos = $i;
				break;
			}
		}
		array_splice( $alt, $pos, 0, $neu );
		$submenu[ Admin::SLUG ] = $alt; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Auf Seiten eines Moduls „Ledermair“ als aktives Hauptmenü markieren.
	 *
	 * @param string $eltern Hauptmenü der aktuellen Seite.
	 */
	public static function eltern( $eltern ) {
		$modul = self::zu_modul( (string) $eltern );
		if ( '' !== $modul ) {
			self::$aktiv = $modul;
			// WordPress ermittelt das Hauptmenü beim Zeichnen des Menüs mehrmals neu (get_admin_page_parent) und
			// überschreibt dabei diesen Filter. Darum nur für die Dauer der Menü-Ausgabe umleiten (siehe menue_fertig).
			global $_wp_real_parent_file;
			foreach ( array_keys( self::$module ) as $slug ) {
				if ( ! isset( $_wp_real_parent_file[ $slug ] ) ) {
					$_wp_real_parent_file[ $slug ] = Admin::SLUG; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
					self::$umgeleitet[]            = $slug;
				}
			}
			return Admin::SLUG;
		}
		return $eltern;
	}

	/**
	 * Hauptmenü-Slug des Moduls zu einem Menü-Slug (Hauptmenü oder eine seiner Unterseiten, z. B. eine Beitragsart).
	 *
	 * @param string $slug Slug.
	 */
	private static function zu_modul( string $slug ): string {
		if ( isset( self::$module[ $slug ] ) ) {
			return $slug;
		}
		foreach ( self::$module as $haupt => $m ) {
			foreach ( $m['seiten'] as $s ) {
				if ( (string) $s[2] === $slug ) {
					return $haupt;
				}
			}
		}
		return '';
	}

	/**
	 * Den Punkt des Moduls unter „Ledermair“ markieren.
	 *
	 * @param string|null $unter  Aktive Unterseite.
	 * @param string      $eltern Hauptmenü.
	 */
	public static function unterseite( $unter, $eltern = '' ) {
		if ( '' === self::$aktiv ) {
			return $unter;
		}
		global $plugin_page;
		self::$aktiv_seite = (string) ( $unter ?: $plugin_page );
		return self::$module[ self::$aktiv ]['link'];
	}

	/**
	 * Nach der Menü-Ausgabe die Umleitung wieder entfernen (Rechte und Seiten-Hooks bleiben unberührt).
	 */
	public static function menue_fertig(): void {
		global $_wp_real_parent_file;
		foreach ( self::$umgeleitet as $slug ) {
			unset( $_wp_real_parent_file[ $slug ] );
		}
		self::$umgeleitet = array();
	}

	/**
	 * CSS-Klasse für Seiten eines Moduls.
	 *
	 * @param string $klassen Klassen.
	 */
	public static function body_klasse( $klassen ) {
		return self::modul_der_seite() ? $klassen . ' ldm-modul-reiter' : $klassen;
	}

	/**
	 * Gehört die aktuelle Seite zu einem eingeordneten Modul?
	 */
	public static function ist_modulseite(): bool {
		return '' !== self::modul_der_seite();
	}

	/**
	 * Hauptmenü-Slug des Moduls der aktuellen Seite (auch bevor parent_file gefiltert wurde).
	 */
	private static function modul_der_seite(): string {
		if ( '' !== self::$aktiv ) {
			return self::$aktiv;
		}
		if ( ! function_exists( 'get_admin_page_parent' ) || ! self::$module ) {
			return '';
		}
		global $parent_file;
		$merken      = $parent_file;
		$p           = (string) get_admin_page_parent(); // setzt $parent_file – danach wiederherstellen
		$parent_file = $merken; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return self::zu_modul( $p );
	}

	/**
	 * Reiter mit den Unterseiten des Moduls oben auf jeder Seite des Moduls.
	 */
	public static function reiter(): void {
		$slug = self::modul_der_seite();
		if ( '' === $slug ) {
			return;
		}
		global $plugin_page, $typenow, $pagenow;
		$m     = self::$module[ $slug ];
		$jetzt = self::$aktiv_seite ?: (string) $plugin_page;
		if ( '' === $jetzt ) {
			$jetzt = $pagenow . ( $typenow ? '?post_type=' . $typenow : '' );
		}
		$links = array();
		foreach ( $m['seiten'] as $s ) {
			if ( ! current_user_can( (string) $s[1] ) ) {
				continue;
			}
			$aktiv   = (string) $s[2] === $jetzt || self::url( (string) $s[2] ) === $jetzt;
			$links[] = '<a href="' . esc_url( admin_url( self::url( (string) $s[2] ) ) ) . '"' . ( $aktiv ? ' class="aktiv" aria-current="page"' : '' ) . '>' . wp_kses( (string) $s[0], array( 'span' => array( 'class' => true ) ) ) . '</a>';
		}
		if ( count( $links ) < 2 ) {
			return;
		}
		echo '<style>.ldm-modul-nav{display:flex;flex-wrap:wrap;align-items:center;gap:4px;margin:12px 20px 4px 0;padding:6px 8px;background:#fff;border:1px solid #dcdcde;border-radius:6px}'
			. '.ldm-modul-nav b{margin-right:8px;font-size:13px}.ldm-modul-nav a{padding:5px 10px;border-radius:4px;text-decoration:none;font-size:13px;color:#1d2327}'
			. '.ldm-modul-nav a:hover{background:#f0f0f1}.ldm-modul-nav a.aktiv{background:#2271b1;color:#fff}.ldm-modul-nav .awaiting-mod,.ldm-modul-nav .update-plugins{display:inline-block;margin-left:4px;padding:0 6px;border-radius:9px;background:#d63638;color:#fff;font-size:11px}</style>';
		echo '<nav class="ldm-modul-nav" aria-label="' . esc_attr( $m['name'] ) . '"><b>' . esc_html( $m['name'] ) . '</b>' . implode( '', $links ) . '</nav>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
