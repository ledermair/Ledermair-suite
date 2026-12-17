<?php
/**
 * Versand der Anfrage an die Schnittstelle (CRM/Disposition).
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Integrations;

use Ledermair\Quote\Inquiry\InquiryRepository;
use Ledermair\Quote\Inquiry\InquiryService;
use Ledermair\Quote\Settings\InquirySettings;

/**
 * POST mit JSON und Signatur. Bei Fehlern bis zu 5 Versuche mit wachsendem Abstand
 * (15 min, 30 min, 1 h, 2 h). Stand je Anfrage in „_lmq_sync“.
 *
 * Kuschick BusPro.net: Sobald die Schnittstellen-Dokumentation vorliegt, kommt hier ein eigener
 * Sender dazu; bis dahin kann ein Webhook-Empfänger (z. B. Make/Zapier oder ein kleines Skript)
 * die Daten weiterreichen.
 */
final class WebhookSender {

	public const MAX_ATTEMPTS = 5;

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
	 * Anfrage übertragen (vom Cron aufgerufen).
	 *
	 * @param int $id Anfrage.
	 */
	public function send( int $id ): void {
		$s      = $this->settings->all();
		$url    = (string) $s['webhook_url'];
		$record = $this->repository->record( $id );
		if ( null === $record ) {
			return;
		}
		if ( '' === $url ) {
			$this->repository->set_sync( $id, array( 'status' => 'disabled' ) );
			return;
		}

		$sync = $this->repository->sync( $id );
		if ( 'sent' === ( $sync['status'] ?? '' ) ) {
			return;
		}
		$attempts = (int) ( $sync['attempts'] ?? 0 ) + 1;

		$body     = (string) wp_json_encode( WebhookPayload::inquiry_created( $id, $record, home_url( '/' ) ) );
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type'          => 'application/json; charset=utf-8',
					'X-Ledermair-Event'     => 'inquiry.created',
					'X-Ledermair-Signature' => WebhookPayload::sign( $body, (string) $s['webhook_secret'] ),
				),
				'body'    => $body,
			)
		);

		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			$this->repository->set_sync(
				$id,
				array(
					'status'   => 'sent',
					'attempts' => $attempts,
					'sent_at'  => time(),
					'code'     => $code,
				)
			);
			return;
		}

		$error = is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . $code;
		$final = $attempts >= self::MAX_ATTEMPTS;
		$this->repository->set_sync(
			$id,
			array(
				'status'     => $final ? 'gave_up' : 'failed',
				'attempts'   => $attempts,
				'last_try'   => time(),
				'last_error' => mb_substr( $error, 0, 200 ),
			)
		);
		if ( ! $final ) {
			wp_schedule_single_event( time() + 900 * ( 2 ** ( $attempts - 1 ) ), InquiryService::HOOK_WEBHOOK, array( $id ) );
		}
	}
}
