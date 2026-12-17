<?php
/**
 * Shortcode [ledermair_oldtimer]: Fahrzeug, Kalender mit reservierten Zeiten, Strecke, Richtpreis, Anfrage.
 */

namespace Ledermair\Oldtimer;

defined( 'ABSPATH' ) || exit;

final class Frontend {

	public static function init(): void {
		add_shortcode( 'ledermair_oldtimer', array( self::class, 'ausgabe' ) );
	}

	private static function feld( string $name, string $label, string $typ = 'text', array $extra = array(), string $hilfe = '' ): string {
		$id   = 'ldm-ot-' . $name . '-' . wp_unique_id();
		$attr = '';
		foreach ( $extra as $k => $v ) {
			$attr .= ' ' . esc_attr( $k ) . ( true === $v ? '' : '="' . esc_attr( (string) $v ) . '"' );
		}
		$h = '<div class="ldm-ot-feld"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		if ( 'textarea' === $typ ) {
			$h .= '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $attr . '></textarea>';
		} else {
			$h .= '<input id="' . esc_attr( $id ) . '" type="' . esc_attr( $typ ) . '" name="' . esc_attr( $name ) . '"' . $attr . '>';
		}
		if ( $hilfe ) {
			$h .= '<span class="ldm-ot-hilfe">' . esc_html( $hilfe ) . '</span>';
		}
		return $h . '</div>';
	}

	public static function ausgabe( $atts ): string {
		$atts = shortcode_atts( array( 'fahrzeug' => '' ), $atts, 'ledermair_oldtimer' );
		if ( ! Plugin::core_ok() ) {
			return '<p class="ldm-ot-hinweis">Die Online-Anfrage ist gerade nicht verfügbar. Bitte rufen Sie uns an.</p>';
		}
		$s  = Einstellungen::alle();
		$fz = Einstellungen::fahrzeuge();
		if ( $atts['fahrzeug'] ) {
			$fz = array_intersect_key( $fz, array( sanitize_key( $atts['fahrzeug'] ) => 1 ) );
		}
		$tel = (string) ldm_einstellung( 'telefon', '' );
		if ( ! $fz ) {
			return '<p class="ldm-ot-hinweis">Unsere Oldtimer sind gerade nicht online buchbar.' . ( $tel ? ' Rufen Sie uns an: ' . esc_html( $tel ) : '' ) . '</p>';
		}
		if ( wp_style_is( 'ldm-marke', 'registered' ) ) {
			wp_enqueue_style( 'ldm-marke' ); // Ledermair-Design (Raleway, Farben) aus dem Core
		}
		wp_enqueue_style( 'ldm-ot', LDM_OT_URL . 'assets/css/oldtimer.css', array(), LDM_OT_VERSION );
		wp_enqueue_script( 'ldm-ot', LDM_OT_URL . 'assets/js/oldtimer.js', array(), LDM_OT_VERSION, true );

		$cfg = array(
			'api'          => esc_url_raw( rest_url( Rest::NS . '/' ) ),
			'raster'       => (int) $s['raster'],
			'tagVon'       => (int) $s['tag_von'],
			'tagBis'       => (int) $s['tag_bis'],
			'puffer'       => (int) $s['puffer'],
			'maxStationen' => (int) $s['max_stationen'],
			'telefon'      => $tel,
		);
		ob_start();
		?>
		<div class="ldm-ot ldm-marke" data-ldm-ot="<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>">
			<div class="ldm-ot-anfrage-info" role="note"><b>Unverbindliche Anfrage – noch keine Buchung.</b> Sie fragen hier kostenlos an; wir merken den Termin für Sie vor und schicken Ihnen ein Angebot. Verbindlich gebucht ist Ihre Fahrt erst, wenn Sie unser Angebot annehmen und Sie unsere Buchungsbestätigung erhalten.</div>
			<form class="ldm-ot-form" novalidate>
				<fieldset class="ldm-ot-schritt">
					<legend><span class="ldm-ot-nr">1</span> Oldtimer wählen</legend>
					<div class="ldm-ot-fahrzeuge<?php echo 1 === count( $fz ) ? ' ist-einzeln' : ''; ?>">
						<?php foreach ( $fz as $b ) : ?>
							<label class="ldm-ot-fahrzeug">
								<input type="radio" name="bustyp" value="<?php echo esc_attr( $b['id'] ); ?>" data-sitze="<?php echo (int) $b['sitze']; ?>" data-saison-von="<?php echo esc_attr( (string) $b['saison_von'] ); ?>" data-saison-bis="<?php echo esc_attr( (string) $b['saison_bis'] ); ?>" data-saison-text="<?php echo esc_attr( Einstellungen::saison_text( $b ) ); ?>" data-name="<?php echo esc_attr( $b['name'] ); ?>" <?php checked( 1 === count( $fz ) ); ?>>
								<span class="ldm-ot-karte">
									<?php if ( ! empty( $b['foto_url'] ) ) : ?><img src="<?php echo esc_url( $b['foto_url'] ); ?>" alt="" loading="lazy"><?php endif; ?>
									<span class="ldm-ot-karte-text">
										<b><?php echo esc_html( $b['name'] ); ?></b>
										<?php if ( ! empty( $b['kurztext'] ) ) : ?><span class="ldm-ot-kurz"><?php echo esc_html( $b['kurztext'] ); ?></span><?php endif; ?>
										<span class="ldm-ot-meta"><?php echo (int) $b['sitze']; ?> Plätze<?php echo Einstellungen::saison_text( $b ) ? ' · Saison ' . esc_html( Einstellungen::saison_text( $b, true ) ) : ''; ?></span>
										<span class="ldm-ot-pauschale"><?php echo esc_html( Einstellungen::euro( Einstellungen::brutto( (float) $b['pauschale'] ) ) ); ?> <small>Pauschale · <?php echo esc_html( Einstellungen::inklusive( $b ) ); ?></small></span>
									</span>
								</span>
							</label>
						<?php endforeach; ?>
					</div>
					<p class="ldm-ot-fehler" data-fehler-fuer="bustyp" hidden></p>
				</fieldset>

				<fieldset class="ldm-ot-schritt">
					<legend><span class="ldm-ot-nr">2</span> Termin</legend>
					<p class="ldm-ot-saison" data-saison-hinweis hidden></p>
					<div class="ldm-ot-kalender" data-kalender aria-live="polite"><p class="ldm-ot-leise">Bitte zuerst einen Oldtimer wählen.</p></div>
					<input type="hidden" name="datum">
					<p class="ldm-ot-tag" data-tag-info aria-live="polite"></p>
					<p class="ldm-ot-fehler" data-fehler-fuer="datum" hidden></p>
					<div class="ldm-ot-reihe">
						<?php
						echo self::feld( 'beginn', 'Beginn (Abholung)', 'time', array( 'step' => (int) $s['raster'] * 60, 'required' => true ) );
						echo self::feld( 'ende', 'Ende', 'time', array( 'step' => (int) $s['raster'] * 60, 'required' => true ), 'Endet die Fahrt nach Mitternacht, einfach die Uhrzeit eintragen.' );
						?>
					</div>
					<div class="ldm-ot-reihe">
						<div class="ldm-ot-feld"><label for="ldm-ot-anlass">Anlass</label>
							<select id="ldm-ot-anlass" name="anlass" required><option value="">Bitte wählen</option>
								<?php foreach ( Einstellungen::anlaesse() as $a ) : ?><option><?php echo esc_html( $a ); ?></option><?php endforeach; ?>
							</select></div>
						<?php echo self::feld( 'personen', 'Personen', 'number', array( 'min' => 1, 'max' => 99, 'inputmode' => 'numeric', 'required' => true ) ); ?>
					</div>
				</fieldset>

				<fieldset class="ldm-ot-schritt">
					<legend><span class="ldm-ot-nr">3</span> Strecke</legend>
					<?php echo self::feld( 'abholort', 'Abholung', 'text', array( 'data-ort' => true, 'autocomplete' => 'off', 'placeholder' => 'z. B. Standesamt Schwaz', 'required' => true ) ); ?>
					<div class="ldm-ot-stationen" data-stationen></div>
					<?php if ( (int) $s['max_stationen'] > 0 ) : ?>
						<button type="button" class="ldm-ot-link" data-station-plus>+ Station dazwischen (z. B. Kirche, Fotolocation)</button>
					<?php endif; ?>
					<?php echo self::feld( 'ziel', 'Ende der Fahrt', 'text', array( 'data-ort' => true, 'autocomplete' => 'off', 'placeholder' => 'z. B. Gasthof Post, Kramsach', 'required' => true ) ); ?>
					<template data-station-vorlage>
						<div class="ldm-ot-station" data-station>
							<div class="ldm-ot-feld"><label>Station</label><input type="text" name="station" data-ort autocomplete="off" placeholder="Ort oder Adresse"></div>
							<button type="button" class="ldm-ot-weg" data-station-weg aria-label="Station entfernen">×</button>
						</div>
					</template>
				</fieldset>

				<div class="ldm-ot-aktion"><button type="button" class="ldm-ot-knopf ldm-ot-knopf-zweit" data-berechnen>Richtpreis berechnen</button></div>
				<div class="ldm-ot-ergebnis" data-ergebnis aria-live="polite" hidden></div>

				<fieldset class="ldm-ot-schritt" data-kontakt hidden>
					<legend><span class="ldm-ot-nr">4</span> Ihre Kontaktdaten</legend>
					<div class="ldm-ot-reihe">
						<?php
						echo self::feld( 'name', 'Name', 'text', array( 'autocomplete' => 'name', 'required' => true ) );
						echo self::feld( 'firma', 'Firma / Brautpaar (optional)', 'text', array( 'autocomplete' => 'organization' ) );
						?>
					</div>
					<div class="ldm-ot-reihe">
						<?php
						echo self::feld( 'email', 'E-Mail', 'email', array( 'autocomplete' => 'email', 'required' => true ) );
						echo self::feld( 'telefon', 'Telefon', 'tel', array( 'autocomplete' => 'tel', 'required' => true ) );
						?>
					</div>
					<?php echo self::feld( 'nachricht', 'Wünsche, Ablauf, Fragen (optional)', 'textarea', array( 'rows' => 3 ) ); ?>
					<div class="ldm-ot-falle" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
					<?php $ds = (string) ldm_einstellung( 'datenschutz_url', '' ); ?>
					<label class="ldm-ot-check"><input type="checkbox" name="datenschutz" value="1" required> <span>Ich bin einverstanden, dass Ledermair Reisen meine Angaben zur Bearbeitung der Anfrage verwendet<?php echo $ds ? ' (<a href="' . esc_url( $ds ) . '" target="_blank" rel="noopener">Datenschutz</a>)' : ''; ?>.</span></label>
					<p class="ldm-ot-fehler" data-fehler-fuer="datenschutz" hidden></p>
					<?php $sb = Einstellungen::storno(); // ab 1.4.0 ?>
					<?php if ( $sb ) : ?><details class="ldm-ot-storno"><summary>Stornobedingungen nach der Buchung</summary><p><?php echo esc_html( $sb['name'] . ': ' . $sb['text'] ); ?>. Für die Anfrage selbst fallen keine Kosten an.</p></details><?php endif; ?>
					<div class="ldm-ot-aktion"><button type="submit" class="ldm-ot-knopf" data-senden>Unverbindlich anfragen</button>
						<p class="ldm-ot-unverbindlich">Kostenlos und unverbindlich – das ist noch keine Buchung. Der Termin wird für Sie vorgemerkt, bis Sie unser Angebot erhalten.</p></div>
				</fieldset>
				<div class="ldm-ot-meldung" data-meldung role="alert" hidden></div>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
