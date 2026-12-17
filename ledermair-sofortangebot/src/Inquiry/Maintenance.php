<?php
/**
 * Tägliche Wartung und Datenschutz-Werkzeuge.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Inquiry;

use Ledermair\Quote\Settings\InquirySettings;

/**
 * - Löscht Anfragen automatisch nach dem Reiseende (Standard: am Tag danach).
 * - Hängt sich an die DSGVO-Werkzeuge von WordPress (Daten exportieren / löschen per E-Mail-Adresse).
 * - Schlägt einen Text für die Datenschutzerklärung vor (Einstellungen → Datenschutz → Leitfaden).
 */
final class Maintenance {

	public const HOOK_DAILY = 'lmq_daily_maintenance';

	/**
	 * Konstruktor.
	 *
	 * @param InquiryRepository $repository Anfragen.
	 * @param InquirySettings   $settings   Einstellungen.
	 */
	public function __construct(
		private readonly InquiryRepository $repository,
		private readonly InquirySettings $settings
	) {
	}

	/**
	 * Bei WordPress anmelden.
	 */
	public function register(): void {
		add_action( self::HOOK_DAILY, array( $this, 'run' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
		add_action( 'admin_init', array( $this, 'privacy_policy_text' ) );
	}

	/**
	 * Täglichen Lauf einplanen.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK_DAILY ) ) {
			wp_schedule_event( time() + 300, 'daily', self::HOOK_DAILY );
		}
	}

	/**
	 * Geplante Läufe entfernen (beim Deaktivieren).
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK_DAILY );
		wp_clear_scheduled_hook( InquiryService::HOOK_WEBHOOK );
	}

	/**
	 * Abgelaufene Anfragen löschen.
	 *
	 * @return int Anzahl gelöschter Anfragen.
	 */
	public function run(): int {
		$days   = (int) $this->settings->all()['retention_days'];
		$cutoff = wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		$count  = 0;
		foreach ( $this->repository->expired_ids( (string) $cutoff ) as $id ) {
			$this->repository->delete( $id );
			++$count;
		}
		return $count;
	}

	/**
	 * DSGVO-Export anmelden.
	 *
	 * @param array<string, mixed> $exporters Exporter.
	 *
	 * @return array<string, mixed>
	 */
	public function add_exporter( array $exporters ): array {
		$exporters['ledermair-quote'] = array(
			'exporter_friendly_name' => __( 'Sofortangebot – Anfragen', 'ledermair-quote' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * DSGVO-Löschung anmelden.
	 *
	 * @param array<string, mixed> $erasers Löscher.
	 *
	 * @return array<string, mixed>
	 */
	public function add_eraser( array $erasers ): array {
		$erasers['ledermair-quote'] = array(
			'eraser_friendly_name' => __( 'Sofortangebot – Anfragen', 'ledermair-quote' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Daten zu einer E-Mail-Adresse exportieren.
	 *
	 * @param string $email E-Mail.
	 *
	 * @return array{data: array<int, mixed>, done: bool}
	 */
	public function export( string $email ): array {
		$items = array();
		foreach ( $this->repository->ids_by_email( $email ) as $id ) {
			$record = $this->repository->record( $id ) ?? array();
			$data   = array();
			foreach ( array_merge( InquiryView::contact_rows( $record ), InquiryView::trip_rows( $record ) ) as $row ) {
				$data[] = array(
					'name'  => $row[0],
					'value' => $row[1],
				);
			}
			$data[]  = array(
				'name'  => __( 'Unverbindliche Preisspanne', 'ledermair-quote' ),
				'value' => InquiryView::range( $record ),
			);
			$items[] = array(
				'group_id'    => 'lmq-inquiries',
				'group_label' => __( 'Anfragen (Sofortangebot)', 'ledermair-quote' ),
				'item_id'     => 'lmq-inquiry-' . $id,
				'data'        => $data,
			);
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Daten zu einer E-Mail-Adresse löschen.
	 *
	 * @param string $email E-Mail.
	 *
	 * @return array{items_removed: int, items_retained: bool, messages: array<int, string>, done: bool}
	 */
	public function erase( string $email ): array {
		$count = 0;
		foreach ( $this->repository->ids_by_email( $email ) as $id ) {
			$this->repository->delete( $id );
			++$count;
		}
		return array(
			'items_removed'  => $count,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Textvorschlag für die Datenschutzerklärung.
	 */
	public function privacy_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<h2>' . esc_html__( 'Bus-Sofortangebot', 'ledermair-quote' ) . '</h2>';
		$text .= '<p>' . esc_html__( 'Für die unverbindliche Preisberechnung verarbeiten wir die von Ihnen eingegebenen Orte, Termine, die Personenzahl und Ihre Wünsche. Zur Berechnung von Strecke und Fahrzeit übermittelt unser Server die Koordinaten der Orte an OpenRouteService (HeiGIT gGmbH, Heidelberg). Für die Ortssuche übermittelt unser Server den eingegebenen Suchtext an Photon (komoot GmbH). Kartenbilder stammen von OpenStreetMap und werden über unseren Server geladen. Ihre IP-Adresse wird an diese Dienste nicht weitergegeben.', 'ledermair-quote' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Zum Schutz vor Missbrauch verarbeiten wir Ihre IP-Adresse kurzzeitig in verschlüsselter (gehashter) Form; sie wird nach höchstens einer Stunde verworfen.', 'ledermair-quote' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Wenn Sie ein verbindliches Angebot anfragen, speichern wir zusätzlich Name, Verein/Firma, E-Mail-Adresse, Telefonnummer und Ihre Nachricht, um Ihnen ein Angebot zu erstellen (Art. 6 Abs. 1 lit. b DSGVO). Die Anfrage wird automatisch nach dem Ende der angefragten Reise gelöscht. Kommt ein Auftrag zustande, werden die Daten in unserer Auftragsverwaltung nach den gesetzlichen Aufbewahrungsfristen gespeichert.', 'ledermair-quote' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Falls aktiviert: Zum Schutz des Anfrageformulars vor Spam nutzen wir Google reCAPTCHA (Google Ireland Ltd.). reCAPTCHA wird erst geladen, wenn Sie das Anfrageformular öffnen.', 'ledermair-quote' ) . '</p>';
		wp_add_privacy_policy_content( __( 'Ledermair Sofortangebot', 'ledermair-quote' ), wp_kses_post( $text ) );
	}
}
