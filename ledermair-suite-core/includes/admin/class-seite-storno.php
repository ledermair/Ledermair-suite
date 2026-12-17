<?php
/**
 * Seite „Ledermair › Stornobedingungen“ (ab 0.15.0): Entschädigungspauschalen für alle Module.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Admin;

use Ledermair\Suite\Core\Storno;

defined( 'ABSPATH' ) || exit;

/**
 * Stornobedingungen.
 */
final class Seite_Storno {

	public const SEITE = 'ldm-storno';

	public static function init(): void {
		add_action( 'admin_post_ldm_storno_speichern', array( self::class, 'speichern' ) );
		add_action( 'admin_post_ldm_storno_zuruecksetzen', array( self::class, 'zuruecksetzen' ) );
	}

	public static function anzeigen(): void {
		$alle = Storno::alle();
		$alle['neu'] = array( 'name' => '', 'hinweis' => '', 'service' => 0, 'staffel' => array(), 'text' => '' );
		?>
		<div class="wrap ldm-wrap">
			<h1>Stornobedingungen</h1>
			<p class="ldm-einleitung">Entschädigungspauschalen bei Rücktritt des Kunden – gelten für alle Module (z. B. Reisebuchung: Absage durch den Kunden). Je Zeile: <b>ab wie vielen Tagen vor Beginn</b> welcher Prozentsatz vom Preis fällig wird; die Zeile „0“ gilt bis zum Tag der Leistung und bei Nicht-Erscheinen. Die Servicepauschale kommt je Person dazu. Startwerte laut AGB auf ledermair-reisen.at.</p>
			<?php Formular::start( 'ldm_storno_speichern' ); ?>
			<?php foreach ( $alle as $k => $b ) : $st = array_values( $b['staffel'] ); ?>
				<div class="ldm-karte" style="max-width:820px;margin-bottom:18px">
					<h2 style="margin-top:0"><?php echo 'neu' === $k ? 'Weitere Stornobedingung anlegen' : esc_html( $b['name'] ); ?> <code style="font-size:12px"><?php echo 'neu' === $k ? '' : esc_html( $k ); ?></code></h2>
					<?php if ( 'neu' === $k ) : ?><p class="description">Schlüssel (nur Kleinbuchstaben, z. B. „schulreise“): <input type="text" name="neu_schluessel" pattern="[a-z0-9_]+" style="width:160px"></p><?php endif; ?>
					<table class="form-table" role="presentation">
						<tr><th scope="row">Bezeichnung</th><td><input type="text" class="regular-text" name="s[<?php echo esc_attr( $k ); ?>][name]" value="<?php echo esc_attr( $b['name'] ); ?>"></td></tr>
						<tr><th scope="row">Hinweis / Quelle</th><td><input type="text" class="regular-text" name="s[<?php echo esc_attr( $k ); ?>][hinweis]" value="<?php echo esc_attr( (string) $b['hinweis'] ); ?>" placeholder="z. B. AGB Kapitel III, Punkt 12"></td></tr>
						<tr><th scope="row">Staffel</th><td>
							<table class="widefat ldm-tabelle ldm-schmal" style="max-width:420px"><thead><tr><th>ab … Tagen vor Beginn</th><th>Pauschale in %</th></tr></thead><tbody>
							<?php for ( $i = 0; $i < 6; $i++ ) : $z = $st[ $i ] ?? null; ?>
								<tr><td><input type="number" min="0" max="365" style="width:90px" name="s[<?php echo esc_attr( $k ); ?>][staffel][<?php echo (int) $i; ?>][ab]" value="<?php echo $z ? (int) $z['ab'] : ''; ?>"></td>
								<td><input type="number" min="0" max="100" step="0.5" style="width:90px" name="s[<?php echo esc_attr( $k ); ?>][staffel][<?php echo (int) $i; ?>][prozent]" value="<?php echo $z ? esc_attr( (string) (float) $z['prozent'] ) : ''; ?>"> %</td></tr>
							<?php endfor; ?>
							</tbody></table>
							<p class="description">Leere Zeilen werden ignoriert. Beispiel: 40 → 50 %, 20 → 70 %, 0 → 100 % heißt: bis 40. Tag vorher 50 %, 39. bis 20. Tag 70 %, ab dem 19. Tag 100 %.</p>
						</td></tr>
						<tr><th scope="row">Servicepauschale je Person</th><td><input type="number" min="0" step="0.5" style="width:110px" name="s[<?php echo esc_attr( $k ); ?>][service]" value="<?php echo esc_attr( (string) (float) $b['service'] ); ?>"> € <span class="description">wird bei jeder Stornierung durch den Kunden fällig (0 = keine)</span></td></tr>
						<?php if ( 'neu' !== $k ) : ?><tr><th scope="row">So lautet es</th><td><?php echo esc_html( (string) $b['text'] ); ?></td></tr><?php endif; ?>
					</table>
				</div>
			<?php endforeach; ?>
			<?php submit_button( 'Stornobedingungen speichern' ); ?>
			</form>
			<p><?php echo Formular::knopf( 'ldm_storno_zuruecksetzen', array(), 'Startwerte laut AGB wiederherstellen', 'Alle Stornobedingungen auf die Startwerte zurücksetzen? Eigene Bedingungen gehen verloren.', 'button' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
		</div>
		<?php
	}

	public static function speichern(): void {
		Admin::pruefen( 'ldm_einstellungen_bearbeiten', 'ldm_storno_speichern' );
		$p = Admin::post();
		$s = (array) ( $p['s'] ?? array() );
		$neu = sanitize_key( (string) ( $p['neu_schluessel'] ?? '' ) );
		if ( isset( $s['neu'] ) ) {
			if ( '' !== $neu && '' !== trim( (string) ( $s['neu']['name'] ?? '' ) ) && ! isset( $s[ $neu ] ) ) {
				$s[ $neu ] = $s['neu'];
			}
			unset( $s['neu'] );
		}
		Storno::speichern( $s );
		Admin::melden( 'Stornobedingungen gespeichert. Eine Bedingung entfernen: Bezeichnung leeren und speichern.' );
		Admin::zurueck( self::SEITE );
	}

	public static function zuruecksetzen(): void {
		Admin::pruefen( 'ldm_einstellungen_bearbeiten', 'ldm_storno_zuruecksetzen' );
		delete_option( Storno::OPTION );
		Admin::melden( 'Startwerte laut AGB wiederhergestellt.' );
		Admin::zurueck( self::SEITE );
	}
}
