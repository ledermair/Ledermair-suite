<?php
/**
 * Kartenbilder über den eigenen Server.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Maps;

/**
 * Holt Kartenkacheln (256×256 px) bei einem Kartendienst (Standard: OpenStreetMap), speichert sie
 * 30 Tage im Upload-Ordner und liefert sie aus. Besucher laden Kacheln nur von Ihrem Server –
 * ihre IP-Adresse geht an keinen Dritten, daher ist keine Einwilligung nötig.
 *
 * OpenStreetMap-Nutzungsregeln: Quellenangabe auf der Karte, Zwischenspeicher, gültige Kennung.
 * Bei hohem Aufkommen eigenen bzw. kommerziellen Kachel-Server eintragen (Routing → Erweitert).
 */
final class TileProxy {

	public const DEFAULT_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
	public const MIN_ZOOM    = 3;
	public const MAX_ZOOM    = 17;
	private const MAX_AGE    = 30 * DAY_IN_SECONDS;

	/**
	 * Konstruktor.
	 *
	 * @param string $template Adresse mit {z}, {x}, {y}.
	 * @param string $dir      Ablageordner.
	 */
	public function __construct(
		private readonly string $template,
		private readonly string $dir
	) {
	}

	/**
	 * Gültige Kachel-Koordinaten?
	 *
	 * @param int $z Zoom.
	 * @param int $x Spalte.
	 * @param int $y Zeile.
	 */
	public static function is_valid( int $z, int $x, int $y ): bool {
		if ( $z < self::MIN_ZOOM || $z > self::MAX_ZOOM ) {
			return false;
		}
		$max = 2 ** $z;
		return $x >= 0 && $y >= 0 && $x < $max && $y < $max;
	}

	/**
	 * Gültige Vorlage für die Kachel-Adresse?
	 *
	 * @param string $template Vorlage.
	 */
	public static function is_valid_template( string $template ): bool {
		return 1 === preg_match( '#^https://[a-z0-9.-]+(:\d+)?/\S*$#i', $template )
			&& str_contains( $template, '{z}' )
			&& str_contains( $template, '{x}' )
			&& str_contains( $template, '{y}' );
	}

	/**
	 * Kachel als PNG-Daten (aus dem Speicher oder frisch geholt).
	 *
	 * @param int $z Zoom.
	 * @param int $x Spalte.
	 * @param int $y Zeile.
	 *
	 * @return string|null PNG-Daten oder null bei Fehler.
	 */
	public function get( int $z, int $x, int $y ): ?string {
		if ( ! self::is_valid( $z, $x, $y ) ) {
			return null;
		}
		$file = sprintf( '%s/%d/%d/%d.png', rtrim( $this->dir, '/\\' ), $z, $x, $y );
		if ( is_readable( $file ) && ( time() - (int) filemtime( $file ) ) < self::MAX_AGE ) {
			$data = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei.
			return false === $data ? null : $data;
		}

		$url      = str_replace( array( '{z}', '{x}', '{y}' ), array( (string) $z, (string) $x, (string) $y ), $this->template );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 8,
				// OpenStreetMap verlangt eine eindeutige Kennung der Anwendung.
				'user-agent' => 'Ledermair-Sofortangebot/' . LEDERMAIR_QUOTE_VERSION . ' (+' . home_url( '/' ) . ')',
				'headers'    => array( 'Referer' => home_url( '/' ) ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$data = (string) wp_remote_retrieve_body( $response );
		// Nur Bilder ausliefern (PNG oder JPEG).
		if ( ! str_starts_with( $data, "\x89PNG" ) && ! str_starts_with( $data, "\xFF\xD8" ) ) {
			return null;
		}

		if ( wp_mkdir_p( dirname( $file ) ) ) {
			file_put_contents( $file, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Zwischenspeicher im Upload-Ordner.
		}
		return $data;
	}

	/**
	 * Ablageordner im Upload-Verzeichnis.
	 */
	public static function default_dir(): string {
		$upload = wp_upload_dir( null, false );
		return rtrim( (string) $upload['basedir'], '/\\' ) . '/lmq-tiles';
	}
}
