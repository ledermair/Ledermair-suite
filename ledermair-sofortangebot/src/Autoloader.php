<?php
/**
 * Einfacher PSR-4-Autoloader.
 *
 * Damit braucht das Plugin auf dem Server kein Composer – Klassen werden
 * automatisch aus dem Ordner src/ geladen, sobald sie verwendet werden.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote;

/**
 * Lädt Klassen eines Namespace-Präfixes aus einem Basisordner.
 */
final class Autoloader {

	/**
	 * Namespace-Präfix, z. B. "Ledermair\Quote\".
	 *
	 * @var string
	 */
	private string $prefix;

	/**
	 * Basisordner mit abschließendem Schrägstrich.
	 *
	 * @var string
	 */
	private string $base_dir;

	/**
	 * Konstruktor.
	 *
	 * @param string $prefix   Namespace-Präfix.
	 * @param string $base_dir Basisordner.
	 */
	public function __construct( string $prefix, string $base_dir ) {
		$this->prefix   = trim( $prefix, '\\' ) . '\\';
		$this->base_dir = rtrim( $base_dir, '/\\' ) . '/';
	}

	/**
	 * Beim PHP-Autoloader anmelden.
	 */
	public function register(): void {
		spl_autoload_register( array( $this, 'load' ) );
	}

	/**
	 * Liefert den Dateipfad zu einer Klasse oder null, wenn sie nicht zum Präfix gehört.
	 *
	 * @param string $class_name Vollständiger Klassenname.
	 */
	public function path_for( string $class_name ): ?string {
		$class_name = ltrim( $class_name, '\\' );
		if ( ! str_starts_with( $class_name, $this->prefix ) ) {
			return null;
		}
		$relative = substr( $class_name, strlen( $this->prefix ) );
		if ( '' === $relative || str_contains( $relative, '..' ) ) {
			return null;
		}
		return $this->base_dir . str_replace( '\\', '/', $relative ) . '.php';
	}

	/**
	 * Lädt die Klassendatei, falls vorhanden.
	 *
	 * @param string $class_name Vollständiger Klassenname.
	 */
	public function load( string $class_name ): void {
		$file = $this->path_for( $class_name );
		if ( null !== $file && is_readable( $file ) ) {
			require_once $file;
		}
	}
}
