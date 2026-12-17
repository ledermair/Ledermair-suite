<?php
/**
 * Kontaktdaten aus dem Anfrageformular.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Inquiry;

/**
 * Geprüfte Kontaktdaten.
 */
final class ContactInput {

	/**
	 * Konstruktor.
	 *
	 * @param string $name         Name.
	 * @param string $organization Verein/Firma/Schule.
	 * @param string $email        E-Mail.
	 * @param string $phone        Telefon.
	 * @param string $message      Nachricht.
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $organization,
		public readonly string $email,
		public readonly string $phone,
		public readonly string $message
	) {
	}

	/**
	 * Für Speicherung.
	 *
	 * @return array<string, string>
	 */
	public function to_array(): array {
		return array(
			'name'         => $this->name,
			'organization' => $this->organization,
			'email'        => $this->email,
			'phone'        => $this->phone,
			'message'      => $this->message,
		);
	}
}
