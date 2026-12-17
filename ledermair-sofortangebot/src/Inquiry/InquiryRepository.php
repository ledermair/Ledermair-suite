<?php
/**
 * Speichern und Laden von Anfragen.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Inquiry;

/**
 * Anfragen sind Beiträge vom Typ „lmq_inquiry“ (Status „privat“, nie öffentlich).
 *
 * Meta-Felder:
 *   _lmq_record      alles zur Anfrage (contact, request, places, route, result, flex, consent, created)
 *   _lmq_status      Bearbeitungsstatus (new, progress, offer, accepted, declined, expired)
 *   _lmq_travel_end  letzter Reisetag (Y-m-d) – Grundlage der automatischen Löschung
 *   _lmq_email       E-Mail des Kunden (für Auskunft/Löschung nach DSGVO)
 *   _lmq_sync        Stand der Übertragung an die Schnittstelle (Webhook)
 */
final class InquiryRepository {

	public const TYPE = 'lmq_inquiry';

	/**
	 * Bearbeitungsstatus.
	 *
	 * @return array<string, string>
	 */
	public static function statuses(): array {
		return array(
			'new'      => __( 'Neu', 'ledermair-quote' ),
			'progress' => __( 'In Bearbeitung', 'ledermair-quote' ),
			'offer'    => __( 'Angebot online', 'ledermair-quote' ),
			'accepted' => __( 'Angenommen', 'ledermair-quote' ),
			'declined' => __( 'Abgelehnt', 'ledermair-quote' ),
			'expired'  => __( 'Abgelaufen', 'ledermair-quote' ),
		);
	}

	/**
	 * Neue Anfrage speichern.
	 *
	 * @param ContactInput         $contact Kontaktdaten.
	 * @param array<string, mixed> $record  Daten aus der Berechnung (request, places, route, result, flex, created).
	 * @param array<string, mixed> $consent Einwilligung (time, privacy_url).
	 *
	 * @return int Nummer der Anfrage (0 bei Fehler).
	 */
	public function create( ContactInput $contact, array $record, array $consent ): int {
		$record['contact'] = $contact->to_array();
		$record['consent'] = $consent;

		$places = (array) ( $record['places'] ?? array() );
		$trip   = (array) ( $record['request']['trip'] ?? array() );
		$title  = implode(
			' – ',
			array_filter(
				array(
					'' !== $contact->organization ? $contact->organization : $contact->name,
					trim( ( $places['start']['label'] ?? '' ) . ' → ' . ( $places['destination']['label'] ?? '' ), ' →' ),
					isset( $trip['out_date'] ) ? wp_date( 'd.m.Y', (int) strtotime( (string) $trip['out_date'] . ' 12:00' ) ) : '',
				)
			)
		);

		$id = wp_insert_post(
			array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				'post_title'  => $title,
				'post_author' => 0,
			),
			true
		);
		if ( is_wp_error( $id ) || 0 === (int) $id ) {
			return 0;
		}
		$id = (int) $id;

		update_post_meta( $id, '_lmq_record', $record );
		update_post_meta( $id, '_lmq_status', 'new' );
		update_post_meta( $id, '_lmq_travel_end', (string) ( $trip['back_date'] ?? $trip['out_date'] ?? '' ) );
		update_post_meta( $id, '_lmq_email', $contact->email );
		update_post_meta(
			$id,
			'_lmq_sync',
			array(
				'status'   => 'pending',
				'attempts' => 0,
			)
		);
		return $id;
	}

	/**
	 * Gespeicherte Daten.
	 *
	 * @param int $id Nummer.
	 *
	 * @return array<string, mixed>|null
	 */
	public function record( int $id ): ?array {
		if ( self::TYPE !== get_post_type( $id ) ) {
			return null;
		}
		$record = get_post_meta( $id, '_lmq_record', true );
		return is_array( $record ) ? $record : null;
	}

	/**
	 * Status.
	 *
	 * @param int $id Nummer.
	 */
	public function status( int $id ): string {
		$status = (string) get_post_meta( $id, '_lmq_status', true );
		return isset( self::statuses()[ $status ] ) ? $status : 'new';
	}

	/**
	 * Status setzen.
	 *
	 * @param int    $id     Nummer.
	 * @param string $status Status.
	 */
	public function set_status( int $id, string $status ): void {
		if ( isset( self::statuses()[ $status ] ) ) {
			update_post_meta( $id, '_lmq_status', $status );
		}
	}

	/**
	 * Stand der Schnittstelle.
	 *
	 * @param int $id Nummer.
	 *
	 * @return array<string, mixed>
	 */
	public function sync( int $id ): array {
		$sync = get_post_meta( $id, '_lmq_sync', true );
		return is_array( $sync ) ? $sync : array(
			'status'   => 'pending',
			'attempts' => 0,
		);
	}

	/**
	 * Stand der Schnittstelle speichern.
	 *
	 * @param int                  $id   Nummer.
	 * @param array<string, mixed> $sync Stand.
	 */
	public function set_sync( int $id, array $sync ): void {
		update_post_meta( $id, '_lmq_sync', $sync );
	}

	/**
	 * Anfragen, deren letzter Reisetag vor dem Stichtag liegt.
	 *
	 * @param string $before Stichtag (Y-m-d) – Reiseende muss davor liegen.
	 * @param int    $limit  Max. Anzahl.
	 *
	 * @return array<int, int>
	 */
	public function expired_ids( string $before, int $limit = 200 ): array {
		$query = new \WP_Query(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'any',
				'posts_per_page' => $limit,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Läuft einmal täglich per Cron.
				'meta_query'     => array(
					array(
						'key'     => '_lmq_travel_end',
						'value'   => $before,
						'compare' => '<',
						'type'    => 'DATE',
					),
				),
			)
		);
		return array_map( 'intval', $query->posts );
	}

	/**
	 * Anfragen einer E-Mail-Adresse (DSGVO-Auskunft/Löschung).
	 *
	 * @param string $email E-Mail.
	 *
	 * @return array<int, int>
	 */
	public function ids_by_email( string $email ): array {
		$query = new \WP_Query(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Nur bei DSGVO-Anfragen.
				'meta_key'       => '_lmq_email',
				'meta_value'     => strtolower( $email ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return array_map( 'intval', $query->posts );
	}

	/**
	 * Endgültig löschen (inkl. aller Meta-Daten).
	 *
	 * @param int $id Nummer.
	 */
	public function delete( int $id ): void {
		if ( self::TYPE === get_post_type( $id ) ) {
			wp_delete_post( $id, true );
		}
	}
}
