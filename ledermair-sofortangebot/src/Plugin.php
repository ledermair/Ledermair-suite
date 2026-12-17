<?php
/**
 * Zentrale Plugin-Klasse: verbindet alle Bausteine mit WordPress.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote;

use Ledermair\Quote\Admin\SettingsPage;
use Ledermair\Quote\Admin\SettingsSanitizer;
use Ledermair\Quote\Admin\TestCalculatorPage;
use Ledermair\Quote\Frontend\Block;
use Ledermair\Quote\Frontend\FormRenderer;
use Ledermair\Quote\Frontend\Shortcode;
use Ledermair\Quote\Inquiry\InquiryPostType;
use Ledermair\Quote\Inquiry\InquiryRepository;
use Ledermair\Quote\Inquiry\InquiryService;
use Ledermair\Quote\Inquiry\Mailer;
use Ledermair\Quote\Inquiry\Maintenance;
use Ledermair\Quote\Integrations\WebhookSender;
use Ledermair\Quote\Quote\TransientTokenStore;
use Ledermair\Quote\Rest\InquiryController;
use Ledermair\Quote\Rest\QuoteController;
use Ledermair\Quote\Security\CaptchaVerifier;
use Ledermair\Quote\Security\RateLimiter;
use Ledermair\Quote\Security\TransientCounterStore;
use Ledermair\Quote\Settings\InquirySettings;
use Ledermair\Quote\Settings\RoutingSettings;
use Ledermair\Quote\Settings\SettingsRepository;

/**
 * Startet das Plugin und meldet die Bausteine bei WordPress an.
 */
final class Plugin {

	/**
	 * Berechtigung für Einstellungen, Probe-Rechner und Anfragen.
	 * Standardmäßig nur für Administratoren; kann z. B. mit einem Rollen-Plugin weiteren Rollen gegeben werden.
	 */
	public const CAPABILITY = 'manage_ledermair_quote';

	/**
	 * Version der Rollenrechte – erhöhen, wenn sich die Rechte ändern.
	 */
	private const CAPS_VERSION = 1;

	/**
	 * Einzige Instanz.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Einstellungen.
	 *
	 * @var SettingsRepository
	 */
	private SettingsRepository $settings;

	/**
	 * Routing-Einstellungen.
	 *
	 * @var RoutingSettings
	 */
	private RoutingSettings $routing;

	/**
	 * Anfrage-Einstellungen.
	 *
	 * @var InquirySettings
	 */
	private InquirySettings $inquiry;

	/**
	 * Anfragen.
	 *
	 * @var InquiryRepository
	 */
	private InquiryRepository $inquiries;

	/**
	 * Konstruktor.
	 */
	private function __construct() {
		$this->settings  = new SettingsRepository();
		$this->routing   = new RoutingSettings( $this->settings );
		$this->inquiry   = new InquirySettings();
		$this->inquiries = new InquiryRepository();
	}

	/**
	 * Liefert die einzige Instanz.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Zugriff auf die Einstellungen (für weitere Bausteine).
	 */
	public function settings(): SettingsRepository {
		return $this->settings;
	}

	/**
	 * Zugriff auf die Routing-Einstellungen.
	 */
	public function routing(): RoutingSettings {
		return $this->routing;
	}

	/**
	 * Wird bei „plugins_loaded“ aufgerufen.
	 */
	public function boot(): void {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( $this, 'register_frontend' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest' ) );
		\Ledermair\Quote\Core\Bridge::register();

		( new InquiryPostType( $this->inquiries ) )->register();
		( new Maintenance( $this->inquiries, $this->inquiry ) )->register();
		add_action(
			InquiryService::HOOK_WEBHOOK,
			function ( $id ): void {
				( new WebhookSender( $this->inquiries, $this->inquiry ) )->send( (int) $id );
			}
		);

		if ( is_admin() ) {
			add_action( 'admin_init', array( self::class, 'maybe_upgrade' ) );
			( new SettingsPage( $this->settings, new SettingsSanitizer(), $this->routing, $this->inquiry ) )->register();
			( new TestCalculatorPage( $this->settings, $this->routing ) )->register();
		}
	}

	/**
	 * Formular als Shortcode und Gutenberg-Block anmelden.
	 */
	public function register_frontend(): void {
		FormRenderer::register_assets();
		$renderer = new FormRenderer( $this->inquiry, new CaptchaVerifier( $this->inquiry ) );
		( new Shortcode( $renderer ) )->register();
		( new Block( $renderer ) )->register();
	}

	/**
	 * REST-Schnittstellen anmelden (erst hier, weil wp_salt() vorher nicht sicher verfügbar ist).
	 */
	public function register_rest(): void {
		$limiter = new RateLimiter( new TransientCounterStore(), RateLimiter::default_limits(), wp_salt( 'nonce' ) );
		( new QuoteController( $this->settings, $this->routing, $limiter ) )->routes();

		$service = new InquiryService( new TransientTokenStore(), $this->inquiries, new Mailer( $this->inquiry ), $this->inquiry );
		( new InquiryController( $service, $this->inquiry, new CaptchaVerifier( $this->inquiry ), $limiter ) )->routes();
	}

	/**
	 * Übersetzungen laden (Deutsch ist Ausgangssprache, Englisch folgt).
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'ledermair-quote', false, dirname( plugin_basename( LEDERMAIR_QUOTE_FILE ) ) . '/languages' );
	}

	/**
	 * Beim Aktivieren: Rechte und Option anlegen.
	 */
	public static function activate(): void {
		self::grant_capabilities();
		SettingsRepository::ensure_exists();
		RoutingSettings::ensure_exists();
		InquirySettings::ensure_exists();
		Maintenance::schedule();
		update_option( 'lmq_version', LEDERMAIR_QUOTE_VERSION, false );
	}

	/**
	 * Beim Deaktivieren: geplante Läufe entfernen. Daten bleiben erhalten.
	 */
	public static function deactivate(): void {
		Maintenance::unschedule();
	}

	/**
	 * Nach einem Update per ZIP läuft die Aktivierung nicht erneut – daher hier nachziehen.
	 */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( 'lmq_caps_version', 0 ) < self::CAPS_VERSION ) {
			self::grant_capabilities();
		}
		SettingsRepository::ensure_exists();
		RoutingSettings::ensure_exists();
		InquirySettings::ensure_exists();
		Maintenance::schedule();
		if ( get_option( 'lmq_version' ) !== LEDERMAIR_QUOTE_VERSION ) {
			update_option( 'lmq_version', LEDERMAIR_QUOTE_VERSION, false );
		}
	}

	/**
	 * Administratoren die Plugin-Berechtigung geben.
	 */
	private static function grant_capabilities(): void {
		$role = get_role( 'administrator' );
		if ( null !== $role ) {
			$role->add_cap( self::CAPABILITY );
		}
		update_option( 'lmq_caps_version', self::CAPS_VERSION, false );
	}
}
