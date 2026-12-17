<?php
/**
 * Anbindung an „Ledermair Suite Core“ (ab 1.0.0).
 *
 * Flotte, Kalkulationssätze, Route, Adresssuche und die Standard-Kalkulation kommen aus dem Core.
 * Zugriff NUR über die ldm_-Funktionen und Hooks (siehe ARCHITEKTUR.md, Kapitel 7).
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Core;

use Ledermair\Quote\Admin\SettingsPage;
use Ledermair\Quote\Plugin;

/**
 * Brücke zum Core.
 */
final class Bridge {

	/** Benötigter API-Stand des Core (Route und Kalkulation). */
	public const API = 2;

	/** Modul-Kürzel im Core. */
	public const MODUL = 'sa';

	/** Ausstattung: Schlüssel im Sofortangebot => Schlüssel im Core. */
	public const AUSSTATTUNG = array(
		'wc'              => 'wc',
		'wifi'            => 'wlan',
		'kitchen'         => 'kueche',
		'tow_hitch'       => 'anhaenger',
		'wheelchair_lift' => 'lift',
	);

	/**
	 * Ist der Core in passender Version aktiv?
	 */
	public static function ok(): bool {
		return function_exists( 'ldm_core_api' ) && ldm_core_api() >= self::API;
	}

	/**
	 * Hooks setzen.
	 */
	public static function register(): void {
		add_action(
			'ldm_module_registrieren',
			static function (): void {
				ldm_modul_registrieren(
					array(
						'kuerzel' => self::MODUL,
						'name'    => 'Sofortangebot',
						'version' => LEDERMAIR_QUOTE_VERSION,
						'api'     => self::API,
						'menue'   => SettingsPage::SLUG, // ab Core 0.6: Menü unter „Ledermair“
					)
				);
			}
		);
		add_action( 'ldm_module_registrieren', array( \Ledermair\Quote\Inquiry\Mailer::class, 'vorlagen_anmelden' ), 20 );
		add_action(
			'ldm_admin_menue',
			static function ( string $eltern ): void {
				if ( ldm_core_api() >= 6 ) {
					return; // der Core ordnet das Menü selbst ein
				}
				add_submenu_page( $eltern, 'Sofortangebot', 'Sofortangebot', Plugin::CAPABILITY, 'admin.php?page=' . SettingsPage::SLUG );
			}
		);
		add_action(
			'admin_notices',
			static function (): void {
				if ( self::ok() || ! current_user_can( 'activate_plugins' ) ) {
					return;
				}
				echo '<div class="notice notice-error"><p><b>Sofortangebot:</b> Diese Version braucht das Plugin <b>„Ledermair Suite Core“</b> ab Version 0.2 (API-Stand ' . (int) self::API . '). Bis dahin zeigt das Formular keine Preise, sondern lädt zur Anfrage ein.</p></div>';
			}
		);
	}

	/**
	 * Ausstattung Sofortangebot → Core.
	 *
	 * @param array<int, string> $keys Schlüssel des Sofortangebots.
	 * @return array<int, string>
	 */
	public static function zu_core( array $keys ): array {
		$out = array();
		foreach ( $keys as $k ) {
			if ( isset( self::AUSSTATTUNG[ $k ] ) ) {
				$out[] = self::AUSSTATTUNG[ $k ];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Ausstattung Core → Sofortangebot.
	 *
	 * @param array<int, string> $keys Schlüssel des Core.
	 * @return array<int, string>
	 */
	public static function von_core( array $keys ): array {
		$map = array_flip( self::AUSSTATTUNG );
		$out = array();
		foreach ( $keys as $k ) {
			if ( isset( $map[ $k ] ) ) {
				$out[] = $map[ $k ];
			}
		}
		return $out;
	}

	/**
	 * Bustypen des Core als Flotte im Format des Sofortangebots (für Anzeige und Upgrades).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function flotte(): array {
		if ( ! self::ok() ) {
			return array();
		}
		$out = array();
		foreach ( ldm_bustypen(
			array(
				'modul'       => self::MODUL,
				'mit_preisen' => true,
			)
		) as $b ) {
			$out[] = array(
				'id'          => $b['id'],
				'name'        => $b['name'],
				'seats'       => $b['sitze'],
				'price_km'    => $b['preis_km'],
				'price_hour'  => $b['preis_stunde'],
				'min_price'   => $b['mindestpreis'],
				'day_rate'    => $b['tagessatz'],
				'axles'       => $b['achsen'],
				'equipment'   => self::von_core( $b['ausstattung'] ),
				'image_id'    => $b['foto_id'],
				'seatplan_id' => 0,
				'active'      => true,
				'overnight'   => $b['fahrer_nacht'],
			);
		}
		return $out;
	}

	/**
	 * Gespeicherte Einstellungen des Sofortangebots mit den Werten aus dem Core überschreiben
	 * (Flotte, MwSt. AT, Zeiten, Zuschläge, Saisonen, Lenkzeiten, Maut).
	 *
	 * @param array<string, mixed> $s Zusammengeführte Einstellungen.
	 * @return array<string, mixed>
	 */
	public static function einstellungen( array $s ): array {
		if ( ! self::ok() ) {
			return $s;
		}
		$c     = ldm_saetze();
		// Immer die Flotte des Core – auch wenn sie (noch) leer ist; die alte Flotte des Sofortangebots gilt nicht mehr.
		$s['fleet'] = self::flotte();
		$s['vat_percent'] = (float) $c['ust']['AT'];
		$s['time']        = array_merge(
			(array) ( $s['time'] ?? array() ),
			array(
				'prep_minutes'                => (int) $c['zeit']['ruestzeit'],
				'hour_rounding_minutes'       => (int) $c['zeit']['abrechnungstakt'],
				'min_billable_hours_multiday' => (int) round( $c['zeit']['mindestzeit_mehrtaegig'] / 60 ),
				'local_km_per_day'            => (int) $c['zeit']['vorort_km_tag'],
				'local_hours_per_day'         => (int) round( $c['zeit']['vorort_zeit_tag'] / 60 ),
			)
		);
		$s['surcharges'] = array(
			'weekday'        => $c['zuschlaege']['wochentag'],
			'holiday'        => (float) $c['zuschlaege']['feiertag'],
			'extra_holidays' => $c['zuschlaege']['zusatz_feiertage'],
			'seasons'        => array_map(
				static fn( $x ) => array(
					'name'    => $x['name'],
					'from'    => $x['von'],
					'to'      => $x['bis'],
					'percent' => (float) $x['prozent'],
				),
				$c['saisonen']
			),
		);
		$s['driver'] = array_merge(
			(array) ( $s['driver'] ?? array() ),
			array(
				'max_drive_single'     => (int) $c['lenkzeit']['max_lenkzeit_1'],
				'max_shift_single'     => (int) $c['lenkzeit']['max_einsatz_1'],
				'max_drive_double'     => (int) $c['lenkzeit']['max_lenkzeit_2'],
				'max_shift_double'     => (int) $c['lenkzeit']['max_einsatz_2'],
				'break_after'          => (int) $c['lenkzeit']['pause_nach'],
				'break_minutes'        => (int) $c['lenkzeit']['pause_dauer'],
				'second_driver_hourly' => (float) $c['lenkzeit']['zweiter_fahrer_stunde'],
			)
		);
		$rates = array();
		foreach ( $c['maut']['tarife'] as $land => $a ) {
			$rates[ $land ] = array(
				2 => (float) $a[2],
				3 => (float) $a[3],
			);
		}
		$sections = array();
		foreach ( $c['maut']['sonderstrecken'] as $st ) {
			$sections[ sanitize_title( $st['name'] ) ] = array(
				'name'   => $st['name'],
				2        => (float) $st['betrag_2'],
				3        => (float) $st['betrag_3'],
				'lat'    => (float) ( $st['lat'] ?? 0 ),
				'lng'    => (float) ( $st['lng'] ?? 0 ),
				'radius' => (int) $st['radius'],
			);
		}
		$s['toll'] = array(
			'rates'            => $rates,
			'special_sections' => $sections,
			'flat'             => 0.0,
		);
		return $s;
	}
}
