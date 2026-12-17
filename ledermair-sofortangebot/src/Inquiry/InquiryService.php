<?php
/**
 * Ablauf einer verbindlichen Anfrage.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Inquiry;

use Ledermair\Quote\Quote\TokenStore;
use Ledermair\Quote\Settings\InquirySettings;

/**
 * Token laden → Spam-Prüfung (Zeit) → speichern → Mails → Schnittstelle anstoßen.
 */
final class InquiryService {

	public const HOOK_WEBHOOK = 'lmq_send_webhook';

	/**
	 * Konstruktor.
	 *
	 * @param TokenStore        $tokens     Abgelegte Berechnungen.
	 * @param InquiryRepository $repository Anfragen.
	 * @param Mailer            $mailer     E-Mails.
	 * @param InquirySettings   $settings   Einstellungen.
	 */
	public function __construct(
		private readonly TokenStore $tokens,
		private readonly InquiryRepository $repository,
		private readonly Mailer $mailer,
		private readonly InquirySettings $settings
	) {
	}

	/**
	 * Anfrage verarbeiten.
	 *
	 * @param InquiryRequest $request Geprüfte Anfrage.
	 * @param int            $now     Jetzt (Unix-Zeit).
	 *
	 * @return array{status: string, id: int} status: ok | expired | too_fast | error
	 */
	public function submit( InquiryRequest $request, int $now ): array {
		$record = $this->tokens->load( $request->token );
		if ( null === $record ) {
			return array(
				'status' => 'expired',
				'id'     => 0,
			);
		}

		// Menschen brauchen ein paar Sekunden zwischen Berechnung und Absenden. Zu schnell → Hinweis
		// statt stiller Ablehnung, damit keine echte Anfrage verloren geht (die Berechnung bleibt gültig).
		$min = (int) $this->settings->all()['min_seconds'];
		if ( $now - (int) ( $record['created'] ?? 0 ) < $min ) {
			return array(
				'status' => 'too_fast',
				'id'     => 0,
			);
		}

		$id = $this->repository->create(
			$request->contact,
			$record,
			array(
				'time'        => $now,
				'privacy_url' => (string) $this->settings->all()['privacy_url'],
			)
		);
		if ( 0 === $id ) {
			return array(
				'status' => 'error',
				'id'     => 0,
			);
		}

		// Token nur einmal verwendbar (verhindert doppelte Anfragen).
		$this->tokens->delete( $request->token );

		$stored = $this->repository->record( $id ) ?? array();
		$this->mailer->send_internal( $id, $stored );
		$this->mailer->send_customer( $id, $stored );

		if ( '' !== (string) $this->settings->all()['webhook_url'] ) {
			wp_schedule_single_event( time(), self::HOOK_WEBHOOK, array( $id ) );
		} else {
			$this->repository->set_sync( $id, array( 'status' => 'disabled' ) );
		}

		return array(
			'status' => 'ok',
			'id'     => $id,
		);
	}
}
