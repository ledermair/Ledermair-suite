<?php
/**
 * HTML des Sofortangebot-Formulars.
 *
 * @package Ledermair\Quote
 */

declare( strict_types=1 );

namespace Ledermair\Quote\Frontend;

use Ledermair\Quote\Labels;
use Ledermair\Quote\Quote\QuoteRequest;
use Ledermair\Quote\Security\CaptchaVerifier;
use Ledermair\Quote\Settings\InquirySettings;

/**
 * Gibt das Formular aus und lädt CSS/JS nur auf Seiten, die es enthalten.
 * Wird von Shortcode und Gutenberg-Block gemeinsam verwendet.
 */
final class FormRenderer {

	public const HANDLE = 'lmq-quote-form';

	/**
	 * Wurde die Konfiguration für das JavaScript schon ausgegeben?
	 *
	 * @var bool
	 */
	private static bool $config_printed = false;

	/**
	 * Konstruktor.
	 *
	 * @param InquirySettings $inquiry Anfrage-Einstellungen.
	 * @param CaptchaVerifier $captcha Captcha.
	 */
	public function __construct(
		private readonly InquirySettings $inquiry,
		private readonly CaptchaVerifier $captcha
	) {
	}

	/**
	 * CSS/JS registrieren (einmal bei „init“).
	 */
	public static function register_assets(): void {
		wp_register_style( self::HANDLE, LEDERMAIR_QUOTE_URL . 'assets/css/quote-form.css', array(), LEDERMAIR_QUOTE_VERSION );
		wp_register_script(
			self::HANDLE,
			LEDERMAIR_QUOTE_URL . 'assets/js/quote-form.js',
			array(),
			LEDERMAIR_QUOTE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Formular ausgeben.
	 *
	 * @param array<string, mixed> $atts Optionen: title, intro.
	 */
	public function render( array $atts = array() ): string {
		$this->enqueue();

		$title = isset( $atts['title'] ) ? (string) $atts['title'] : __( 'Ihr Bus-Sofortangebot', 'ledermair-quote' );
		$intro = isset( $atts['intro'] ) ? (string) $atts['intro'] : __( 'In unter einer Minute zur unverbindlichen Preisspanne – für Vereine, Schulen und Firmen.', 'ledermair-quote' );
		$id    = wp_unique_id( 'lmq-' );
		$today = wp_date( 'Y-m-d' );

		ob_start();
		?>
		<div class="lmq ldm-marke" data-lmq>
			<?php if ( '' !== $title ) : ?>
				<h2 class="lmq-title"><?php echo esc_html( $title ); ?></h2>
			<?php endif; ?>
			<?php if ( '' !== $intro ) : ?>
				<p class="lmq-intro"><?php echo esc_html( $intro ); ?></p>
			<?php endif; ?>

			<noscript>
				<p class="lmq-noscript"><?php esc_html_e( 'Für die Preisberechnung wird JavaScript benötigt. Gerne erstellen wir Ihnen auch telefonisch oder per E-Mail ein Angebot.', 'ledermair-quote' ); ?></p>
			</noscript>

			<form class="lmq-form" novalidate>
				<fieldset class="lmq-step">
					<legend class="lmq-step-title"><span class="lmq-step-no" aria-hidden="true">1</span> <?php esc_html_e( 'Wohin geht die Fahrt?', 'ledermair-quote' ); ?></legend>
					<?php // Ab 1.3.0: Route als Liste in Fahrtreihenfolge (wie bei Google Maps); Zwischenziele per Ziehen verschiebbar. ?>
					<div class="lmq-route" data-lmq-stops>
						<p class="lmq-route-section"><?php esc_html_e( 'Hinfahrt', 'ledermair-quote' ); ?></p>
						<div class="lmq-route-point" data-badge="A">
							<?php $this->place_field( $id, 'start', __( 'Abfahrtsort', 'ledermair-quote' ), __( 'z. B. Kramsach, Dorfplatz', 'ledermair-quote' ) ); ?>
						</div>
						<div class="lmq-stops" data-lmq-stops-list="out"></div>
						<button type="button" class="lmq-link-button lmq-route-add" data-lmq-add-stop="out">
							<?php esc_html_e( '+ Zwischenziel auf der Hinfahrt', 'ledermair-quote' ); ?>
						</button>
						<div class="lmq-route-point" data-badge="B">
							<?php $this->place_field( $id, 'destination', __( 'Ziel', 'ledermair-quote' ), __( 'z. B. Salzburg, Mirabellplatz', 'ledermair-quote' ) ); ?>
						</div>
						<p class="lmq-route-section"><?php esc_html_e( 'Rückfahrt zum Abfahrtsort', 'ledermair-quote' ); ?></p>
						<div class="lmq-stops" data-lmq-stops-list="back"></div>
						<button type="button" class="lmq-link-button lmq-route-add" data-lmq-add-stop="back">
							<?php esc_html_e( '+ Stopp auf der Rückfahrt', 'ledermair-quote' ); ?>
						</button>
						<p class="lmq-route-hint"><?php esc_html_e( 'Zwischenziele lassen sich am Griff ⠿ in die richtige Reihenfolge ziehen – auch von der Hin- auf die Rückfahrt.', 'ledermair-quote' ); ?></p>
					</div>
					<template data-lmq-stop-template>
						<?php $this->stop_row(); ?>
					</template>
				</fieldset>

				<fieldset class="lmq-step">
					<legend class="lmq-step-title"><span class="lmq-step-no" aria-hidden="true">2</span> <?php esc_html_e( 'Wann?', 'ledermair-quote' ); ?></legend>

					<div class="lmq-segmented" role="radiogroup" aria-label="<?php esc_attr_e( 'Art der Fahrt', 'ledermair-quote' ); ?>">
						<label><input type="radio" name="trip_type" value="day" checked /> <span><?php esc_html_e( 'Tagesfahrt', 'ledermair-quote' ); ?></span></label>
						<label><input type="radio" name="trip_type" value="multi" /> <span><?php esc_html_e( 'Mehrtägig', 'ledermair-quote' ); ?></span></label>
					</div>

					<div class="lmq-row">
						<?php
						$this->input( $id, 'out_date', __( 'Abfahrt am', 'ledermair-quote' ), 'date', '', array( 'min' => $today ) );
						$this->input( $id, 'out_time', __( 'um', 'ledermair-quote' ), 'time', '07:00', array( 'step' => '900' ) );
						?>
					</div>
					<div class="lmq-row">
						<?php
						$this->input( $id, 'back_date', __( 'Rückfahrt am', 'ledermair-quote' ), 'date', '', array( 'min' => $today ), 'data-lmq-multi hidden' );
						$this->input( $id, 'back_time', __( 'Rückfahrt ab Ziel um', 'ledermair-quote' ), 'time', '18:00', array( 'step' => '900' ) );
						?>
					</div>

					<label class="lmq-check">
						<input type="checkbox" name="flexible" value="1" />
						<span>
							<strong><?php esc_html_e( 'Ich bin flexibel', 'ledermair-quote' ); ?></strong>
							<small><?php esc_html_e( 'Preise für 3 Tage davor und danach zeigen – unter der Woche ist es oft günstiger.', 'ledermair-quote' ); ?></small>
						</span>
					</label>
				</fieldset>

				<fieldset class="lmq-step">
					<legend class="lmq-step-title"><span class="lmq-step-no" aria-hidden="true">3</span> <?php esc_html_e( 'Wer fährt mit?', 'ledermair-quote' ); ?></legend>
					<?php
					$this->input(
						$id,
						'persons',
						__( 'Anzahl Personen', 'ledermair-quote' ),
						'number',
						'',
						array(
							'min'       => '1',
							'max'       => (string) QuoteRequest::MAX_PERSONS,
							'inputmode' => 'numeric',
							'required'  => 'required',
						)
					);
					?>
					<p class="lmq-label"><?php esc_html_e( 'Besondere Wünsche', 'ledermair-quote' ); ?></p>
					<div class="lmq-chips">
						<?php foreach ( Labels::wishes() as $key => $label ) : ?>
							<label class="lmq-chip"><input type="checkbox" name="wishes" value="<?php echo esc_attr( $key ); ?>" /> <span><?php echo esc_html( $label ); ?></span></label>
						<?php endforeach; ?>
					</div>
					<label class="lmq-check" data-lmq-multi hidden>
						<input type="checkbox" name="bus_needed_on_site" value="1" checked />
						<span><?php esc_html_e( 'Wir brauchen den Bus auch am Zielort (Ausflüge vor Ort)', 'ledermair-quote' ); ?></span>
					</label>
				</fieldset>

				<div class="lmq-message" role="alert" hidden data-lmq-message></div>

				<button type="submit" class="lmq-button lmq-submit" data-lmq-submit>
					<?php esc_html_e( 'Preis berechnen', 'ledermair-quote' ); ?>
				</button>
			</form>

			<section class="lmq-result" aria-live="polite" tabindex="-1" hidden data-lmq-result></section>

			<?php $this->inquiry_form( $id ); ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Formular für die verbindliche Anfrage (wird nach der Berechnung eingeblendet).
	 *
	 * @param string $id Eindeutiger Präfix.
	 */
	private function inquiry_form( string $id ): void {
		$s        = $this->inquiry->all();
		$required = ! empty( $s['phone_required'] );
		$privacy  = (string) $s['privacy_url'];
		?>
		<section class="lmq-inquiry" hidden data-lmq-inquiry tabindex="-1" aria-labelledby="<?php echo esc_attr( $id . '-inq-title' ); ?>">
			<form class="lmq-card lmq-inquiry-form" novalidate data-lmq-inquiry-form>
				<h3 class="lmq-card-title" id="<?php echo esc_attr( $id . '-inq-title' ); ?>"><?php esc_html_e( 'Verbindliches Angebot anfragen', 'ledermair-quote' ); ?></h3>
				<p class="lmq-meta"><?php esc_html_e( 'Wir prüfen Termin und Fahrzeug und senden Ihnen ein verbindliches Angebot – kostenlos und unverbindlich bis zur Annahme.', 'ledermair-quote' ); ?></p>
				<?php
				$this->input(
					$id . '-inq',
					'name',
					__( 'Ihr Name', 'ledermair-quote' ),
					'text',
					'',
					array(
						'autocomplete' => 'name',
						'required'     => 'required',
						'maxlength'    => '100',
					)
				);
				$this->input(
					$id . '-inq',
					'organization',
					__( 'Verein, Schule oder Firma (optional)', 'ledermair-quote' ),
					'text',
					'',
					array(
						'autocomplete' => 'organization',
						'maxlength'    => '150',
					)
				);
				$this->input(
					$id . '-inq',
					'email',
					__( 'E-Mail', 'ledermair-quote' ),
					'email',
					'',
					array(
						'autocomplete' => 'email',
						'required'     => 'required',
						'inputmode'    => 'email',
					)
				);
				$phone_attrs = array(
					'autocomplete' => 'tel',
					'inputmode'    => 'tel',
				);
				if ( $required ) {
					$phone_attrs['required'] = 'required';
				}
				$this->input( $id . '-inq', 'phone', $required ? __( 'Telefon', 'ledermair-quote' ) : __( 'Telefon (optional)', 'ledermair-quote' ), 'tel', '', $phone_attrs );
				?>
				<div class="lmq-field" data-lmq-field="message">
					<label for="<?php echo esc_attr( $id . '-inq-message' ); ?>"><?php esc_html_e( 'Nachricht (optional)', 'ledermair-quote' ); ?></label>
					<textarea id="<?php echo esc_attr( $id . '-inq-message' ); ?>" name="message" rows="4" maxlength="2000" placeholder="<?php esc_attr_e( 'z. B. Programm vor Ort, Instrumente, Rollstuhlplätze …', 'ledermair-quote' ); ?>"></textarea>
				</div>

				<?php /* Fangfeld für Bots – für Menschen unsichtbar, nicht ausfüllen. */ ?>
				<div class="lmq-hp" aria-hidden="true">
					<label for="<?php echo esc_attr( $id . '-inq-website' ); ?>"><?php esc_html_e( 'Website (bitte leer lassen)', 'ledermair-quote' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $id . '-inq-website' ); ?>" name="website" tabindex="-1" autocomplete="off" />
				</div>

				<div class="lmq-field" data-lmq-field="privacy">
					<label class="lmq-check">
						<input type="checkbox" name="privacy" value="1" required aria-describedby="<?php echo esc_attr( $id . '-inq-privacy-error' ); ?>" />
						<span>
							<?php esc_html_e( 'Ich stimme zu, dass meine Angaben zur Bearbeitung der Anfrage gespeichert werden. Die Daten werden nach der Reise automatisch gelöscht.', 'ledermair-quote' ); ?>
							<?php if ( '' !== $privacy ) : ?>
								<a href="<?php echo esc_url( $privacy ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Datenschutzerklärung', 'ledermair-quote' ); ?></a>
							<?php endif; ?>
						</span>
					</label>
					<p class="lmq-error" id="<?php echo esc_attr( $id . '-inq-privacy-error' ); ?>" hidden></p>
				</div>

				<div class="lmq-message" role="alert" hidden data-lmq-inquiry-message></div>
				<button type="submit" class="lmq-button" data-lmq-inquiry-submit><?php esc_html_e( 'Anfrage absenden', 'ledermair-quote' ); ?></button>
				<?php if ( '' !== $this->captcha->site_key() ) : ?>
					<p class="lmq-meta lmq-captcha-note"><?php esc_html_e( 'Dieses Formular ist durch Google reCAPTCHA geschützt.', 'ledermair-quote' ); ?></p>
				<?php endif; ?>
			</form>
		</section>
		<?php
	}

	/**
	 * Ortsfeld mit Vorschlagsliste (ARIA-Combobox).
	 *
	 * @param string $id          Eindeutiger Präfix.
	 * @param string $name        Feldname.
	 * @param string $label       Beschriftung.
	 * @param string $placeholder Platzhalter.
	 */
	private function place_field( string $id, string $name, string $label, string $placeholder ): void {
		$field = $id . '-' . $name;
		?>
		<div class="lmq-field lmq-place" data-lmq-field="<?php echo esc_attr( $name ); ?>">
			<label for="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label>
			<input
				type="text"
				id="<?php echo esc_attr( $field ); ?>"
				name="<?php echo esc_attr( $name ); ?>"
				placeholder="<?php echo esc_attr( $placeholder ); ?>"
				autocomplete="off"
				role="combobox"
				aria-autocomplete="list"
				aria-expanded="false"
				aria-controls="<?php echo esc_attr( $field ); ?>-list"
				aria-describedby="<?php echo esc_attr( $field ); ?>-error"
				required
				data-lmq-place
			/>
			<ul class="lmq-suggestions" id="<?php echo esc_attr( $field ); ?>-list" role="listbox" hidden></ul>
			<p class="lmq-error" id="<?php echo esc_attr( $field ); ?>-error" hidden></p>
		</div>
		<?php
	}

	/**
	 * Vorlage für einen Zwischenstopp (wird per JavaScript geklont; IDs vergibt das JavaScript).
	 */
	private function stop_row(): void {
		?>
		<div class="lmq-stop lmq-route-point" data-lmq-stop data-badge="1">
			<div class="lmq-stop-head">
				<button type="button" class="lmq-drag" data-lmq-drag aria-label="<?php esc_attr_e( 'Verschieben – mit den Pfeiltasten nach oben oder unten', 'ledermair-quote' ); ?>" title="<?php esc_attr_e( 'Ziehen zum Verschieben', 'ledermair-quote' ); ?>">⠿</button>
				<select name="stop_type" aria-label="<?php esc_attr_e( 'Art des Stopps', 'ledermair-quote' ); ?>">
					<?php foreach ( Labels::stop_types() as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="hidden" name="stop_direction" value="out" />
				<button type="button" class="lmq-icon-button" data-lmq-remove-stop aria-label="<?php esc_attr_e( 'Zwischenstopp entfernen', 'ledermair-quote' ); ?>">×</button>
			</div>
			<div class="lmq-field lmq-place" data-lmq-field="stop">
				<label data-lmq-for="place"><?php esc_html_e( 'Ort', 'ledermair-quote' ); ?></label>
				<input type="text" name="stop_place" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" data-lmq-place placeholder="<?php esc_attr_e( 'Ort des Stopps', 'ledermair-quote' ); ?>" />
				<ul class="lmq-suggestions" role="listbox" hidden></ul>
				<p class="lmq-error" hidden></p>
			</div>
			<div class="lmq-field" data-lmq-sight hidden>
				<label data-lmq-for="minutes"><?php esc_html_e( 'Aufenthalt (Minuten)', 'ledermair-quote' ); ?></label>
				<input type="number" name="stop_minutes" min="0" max="600" step="15" value="60" inputmode="numeric" />
			</div>
		</div>
		<?php
	}

	/**
	 * Einfaches Eingabefeld.
	 *
	 * @param string                $id      Eindeutiger Präfix.
	 * @param string                $name    Feldname.
	 * @param string                $label   Beschriftung.
	 * @param string                $type    Typ.
	 * @param string                $value   Vorbelegung.
	 * @param array<string, string> $attrs   Weitere Attribute.
	 * @param string                $wrapper Zusätzliche Attribute am Rahmen (nur feste Werte).
	 */
	private function input( string $id, string $name, string $label, string $type, string $value = '', array $attrs = array(), string $wrapper = '' ): void {
		$field = $id . '-' . $name;
		echo '<div class="lmq-field" data-lmq-field="' . esc_attr( $name ) . '"' . ( 'data-lmq-multi hidden' === $wrapper ? ' data-lmq-multi hidden' : '' ) . '>';
		echo '<label for="' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label>';
		echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $field ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" aria-describedby="' . esc_attr( $field . '-error' ) . '"';
		foreach ( $attrs as $key => $val ) {
			echo ' ' . esc_attr( $key ) . '="' . esc_attr( $val ) . '"';
		}
		echo ' />';
		echo '<p class="lmq-error" id="' . esc_attr( $field . '-error' ) . '" hidden></p>';
		echo '</div>';
	}

	/**
	 * CSS/JS laden und Konfiguration einmalig ausgeben.
	 */
	private function enqueue(): void {
		// Ab 1.4.0: Ledermair-Design (Schrift Raleway, Farben) aus dem Core, Stylesheet „ldm-marke“ (Core ab 0.10.0).
		if ( wp_style_is( 'ldm-marke', 'registered' ) ) {
			wp_enqueue_style( 'ldm-marke' );
		}
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
		if ( self::$config_printed ) {
			return;
		}
		self::$config_printed = true;

		$config = array(
			'api'      => esc_url_raw( rest_url( 'ledermair/v1/' ) ),
			'maxStops' => QuoteRequest::MAX_STOPS,
			'siteName' => wp_strip_all_tags( (string) get_bloginfo( 'name' ) ),
			'siteUrl'  => esc_url_raw( home_url( '/' ) ),
			'wishes'   => Labels::wishes(),
			'captcha'  => $this->captcha->site_key(),
			'i18n'     => array(
				'sending'       => __( 'Wird gesendet …', 'ledermair-quote' ),
				'send'          => __( 'Anfrage absenden', 'ledermair-quote' ),
				'emailInvalid'  => __( 'Bitte eine gültige E-Mail-Adresse angeben.', 'ledermair-quote' ),
				'consent'       => __( 'Bitte stimmen Sie der Verarbeitung Ihrer Daten zu.', 'ledermair-quote' ),
				'expired'       => __( 'Ihre Berechnung ist abgelaufen. Bitte berechnen Sie den Preis neu.', 'ledermair-quote' ),
				'summaryTitle'  => __( 'Ihre Angaben', 'ledermair-quote' ),
				'stopsLabel'    => __( 'Zwischenstopps', 'ledermair-quote' ),
				'wishesLabel'   => __( 'Wünsche', 'ledermair-quote' ),
				/* translators: %d: number of persons */
				'persons'       => __( '%d Personen', 'ledermair-quote' ),
				'returnAt'      => __( 'Rückfahrt', 'ledermair-quote' ),
				'mapLabel'      => __( 'Karte der Route', 'ledermair-quote' ),
				'shareTitle'    => __( 'Preis weitergeben', 'ledermair-quote' ),
				'share'         => __( 'Teilen', 'ledermair-quote' ),
				'email'         => __( 'Per E-Mail', 'ledermair-quote' ),
				'whatsapp'      => __( 'WhatsApp', 'ledermair-quote' ),
				'print'         => __( 'Drucken / PDF', 'ledermair-quote' ),
				'copy'          => __( 'Link kopieren', 'ledermair-quote' ),
				'copied'        => __( 'Link kopiert', 'ledermair-quote' ),
				'shareSubject'  => __( 'Busfahrt: unverbindliche Preisspanne', 'ledermair-quote' ),
				'shareRange'    => __( 'Preisspanne', 'ledermair-quote' ),
				'shareNote'     => __( 'inkl. MwSt., unverbindlich – den Endpreis erhalten Sie im Angebot', 'ledermair-quote' ),
				'shareLink'     => __( 'Selbst nachrechnen und anfragen:', 'ledermair-quote' ),
				/* translators: %s: date */
				'calculatedOn'  => __( 'Berechnet am %s', 'ledermair-quote' ),
				'calculating'   => __( 'Wir rechnen …', 'ledermair-quote' ),
				'calculate'     => __( 'Preis berechnen', 'ledermair-quote' ),
				'recalculate'   => __( 'Neu berechnen', 'ledermair-quote' ),
				'noSuggestions' => __( 'Keine Vorschläge – Sie können den Ort auch ausschreiben.', 'ledermair-quote' ),
				'required'      => __( 'Bitte ausfüllen.', 'ledermair-quote' ),
				'network'       => __( 'Keine Verbindung. Bitte prüfen Sie Ihre Internetverbindung und versuchen Sie es erneut.', 'ledermair-quote' ),
				'resultTitle'   => __( 'Ihre unverbindliche Preisspanne', 'ledermair-quote' ),
				'ttTitle'       => __( 'Ihr Fahrplan (voraussichtlich)', 'ledermair-quote' ),
				/* translators: %s: date */
				'ttOut'         => __( 'Hinfahrt – %s', 'ledermair-quote' ),
				/* translators: %s: date */
				'ttBack'        => __( 'Rückfahrt – %s', 'ledermair-quote' ),
				'ttArr'         => __( 'an', 'ledermair-quote' ),
				'ttDep'         => __( 'ab', 'ledermair-quote' ),
				'ttPlace'       => __( 'Ort', 'ledermair-quote' ),
				'ttNote'        => __( 'Hinweis', 'ledermair-quote' ),
				/* translators: 1: position, 2: total */
				'stopMoved'     => __( 'Zwischenziel verschoben: Position %1$s von %2$s', 'ledermair-quote' ),
				'onRequest'     => __( 'Für diese Fahrt erstellen wir Ihnen gerne ein persönliches Angebot.', 'ledermair-quote' ),
				'busTitle'      => __( 'Unser Vorschlag', 'ledermair-quote' ),
				/* translators: %d: number of seats */
				'seats'         => __( '%d Sitzplätze', 'ledermair-quote' ),
				/* translators: %d: number of buses */
				'buses'         => __( '%d Busse', 'ledermair-quote' ),
				'twoDrivers'    => __( 'inkl. zweitem Fahrer (Lenkzeiten)', 'ledermair-quote' ),
				'seatplan'      => __( 'Sitzplan ansehen', 'ledermair-quote' ),
				'upgradeTitle'  => __( 'Lieber mehr Platz?', 'ledermair-quote' ),
				'resetBus'      => __( 'Zurück zu unserem Vorschlag', 'ledermair-quote' ),
				'upgradeUse'    => __( 'Diesen Bus wählen', 'ledermair-quote' ),
				'upgradeChosen' => __( 'Gewählt', 'ledermair-quote' ),
				'flexTitle'     => __( 'Preise rund um Ihr Wunschdatum', 'ledermair-quote' ),
				'flexBest'      => __( 'günstigster Tag', 'ledermair-quote' ),
				'flexChosen'    => __( 'Ihr Datum', 'ledermair-quote' ),
				/* translators: 1: distance in km, 2: driving time */
				'route'         => __( 'Strecke: %1$s km · Fahrzeit ca. %2$s (einfach)', 'ledermair-quote' ),
				'inquire'       => __( 'Verbindliches Angebot anfragen', 'ledermair-quote' ),
				'change'        => __( 'Angaben ändern', 'ledermair-quote' ),
			),
		);
		wp_add_inline_script( self::HANDLE, 'window.lmqQuote = ' . wp_json_encode( $config ) . ';', 'before' );
	}
}
