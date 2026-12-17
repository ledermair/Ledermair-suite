<?php
/**
 * Import-Assistent im Admin.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Admin;

use Ledermair\Suite\Core\Bustypen;
use Ledermair\Suite\Core\Fahrzeuge;
use Ledermair\Suite\Core\Import;
use Ledermair\Suite\Core\Sitzplan;

defined( 'ABSPATH' ) || exit;

/**
 * Seite „Ledermair › Import“.
 */
final class Seite_Import {

	public const SEITE = 'ldm-import';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_ldm_import_bustypen', array( self::class, 'bustypen_uebernehmen' ) );
		add_action( 'admin_post_ldm_import_fahrzeuge', array( self::class, 'fahrzeuge_uebernehmen' ) );
		add_action( 'admin_post_ldm_import_saetze', array( self::class, 'saetze_uebernehmen' ) );
	}

	/**
	 * Schlüssel eines Eintrags im Formular.
	 *
	 * @param array<string, mixed> $e Eintrag.
	 */
	private static function k( array $e ): string {
		return $e['quelle'] . '|' . $e['alt_id'];
	}

	/**
	 * Ausgabe.
	 */
	public static function anzeigen(): void {
		$f         = Import::finden();
		$bustypen  = Bustypen::alle();
		$fahrzeuge = Fahrzeuge::alle();
		?>
		<div class="wrap ldm-wrap">
			<h1>Import aus den Modulen</h1>
			<p class="ldm-einleitung">Der Assistent findet die Busse, die die Module bisher selbst gespeichert haben, und übernimmt sie in den Core. <b>Er liest nur</b> – an den Modulen und ihren Daten ändert sich nichts. Fotos werden als Kopie in die Mediathek übernommen. Was übernommen oder zugeordnet wurde, merkt sich der Core; die Module nutzen diese Zuordnung später bei ihrer Umstellung.</p>
			<p class="ldm-hinweis-box">Gleiche Busse aus mehreren Modulen (z. B. „Reisebus 50“ im Sofortangebot und in Tirol erFAHREN): einmal <b>als neuen Bustyp anlegen</b>, beim zweiten <b>„Zuordnen zu …“</b> wählen. Beim Zuordnen werden keine Preise überschrieben – die Preise im Vergleich unten helfen bei der Entscheidung. Die Ausflugsziele laufen noch auf einem eigenen Server (IONOS); ihre Busse bitte von Hand anlegen oder zuordnen.</p>

			<?php foreach ( $f['hinweise'] as $q => $text ) : ?>
				<p class="ldm-klein"><b><?php echo esc_html( Import::QUELLEN[ $q ] ); ?>:</b> <?php echo esc_html( $text ); ?></p>
			<?php endforeach; ?>

			<h2>Schritt 1: Bustypen</h2>
			<?php if ( ! $f['bustypen'] ) : ?>
				<p>Keine Bustypen in den Modulen gefunden.</p>
			<?php else : ?>
				<?php Formular::start( 'ldm_import_bustypen' ); ?>
				<table class="widefat striped ldm-tabelle">
					<thead><tr><th>Quelle</th><th>Name</th><th class="num">Sitze</th><th class="num">€/km</th><th class="num">€/Std.</th><th class="num">Mindest</th><th class="num">Grundpreis</th><th>Aktion</th></tr></thead>
					<tbody>
					<?php foreach ( $f['bustypen'] as $e ) : ?>
						<?php
						$d   = $e['daten'];
						$opt = array(
							'neu'  => 'Als neuen Bustyp anlegen',
							'skip' => 'Überspringen',
						);
						foreach ( $bustypen as $b ) {
							$opt[ 'zu:' . $b['id'] ] = 'Zuordnen zu: ' . $b['name'] . ' (' . $b['sitze'] . ')';
						}
						$standard = null !== $e['zugeordnet'] ? 'skip' : 'neu';
						?>
						<tr>
							<td><?php echo esc_html( Import::QUELLEN[ $e['quelle'] ] ); ?></td>
							<td><?php echo esc_html( $e['name'] ); ?>
								<?php if ( null !== $e['zugeordnet'] ) : ?><br><span class="ldm-gruen">bereits übernommen → <code><?php echo esc_html( (string) $e['zugeordnet'] ); ?></code></span><?php endif; ?>
								<?php if ( ! empty( $e['hinweis'] ) ) : ?><br><span class="ldm-klein"><?php echo esc_html( $e['hinweis'] ); ?></span><?php endif; ?>
							</td>
							<td class="num"><?php echo (int) ( $d['sitze'] ?? 0 ); ?></td>
							<td class="num"><?php echo esc_html( Formular::dez( (float) ( $d['preis_km'] ?? 0 ), 4 ) ); ?></td>
							<td class="num"><?php echo esc_html( ! empty( $d['tagessatz'] ) ? 'Tagessatz ' . Formular::dez( (float) $d['tagessatz'] ) : Formular::dez( (float) ( $d['preis_stunde'] ?? 0 ) ) ); ?></td>
							<td class="num"><?php echo esc_html( Formular::dez( (float) ( $d['mindestpreis'] ?? 0 ) ) ); ?></td>
							<td class="num"><?php echo esc_html( Formular::dez( (float) ( $d['grundpreis'] ?? 0 ) ) ); ?></td>
							<td><?php echo Formular::auswahl( 'aktion[' . self::k( $e ) . ']', $opt, $standard, array( 'id' => 'ldm-a-' . md5( self::k( $e ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php submit_button( 'Bustypen übernehmen', 'primary', 'submit', true ); ?>
				</form>
			<?php endif; ?>

			<h2>Schritt 2: Fahrzeuge aus der Reisebuchung</h2>
			<?php if ( ! $f['fahrzeuge'] ) : ?>
				<p>Keine Busse der Reisebuchung gefunden.</p>
			<?php else : ?>
				<p>Jeder Bus der Reisebuchung wird ein Fahrzeug mit <b>identischem Sitzplan</b> – so bleiben die gebuchten Platznummern gültig. Wählen Sie, zu welchem Bustyp das Fahrzeug gehört (geht auch später).</p>
				<?php Formular::start( 'ldm_import_fahrzeuge' ); ?>
				<table class="widefat striped ldm-tabelle">
					<thead><tr><th>Bus</th><th class="num">Fahrgastplätze</th><th>Sitzplan</th><th>Aktion</th><th>Bustyp (bei „neu“)</th></tr></thead>
					<tbody>
					<?php foreach ( $f['fahrzeuge'] as $e ) : ?>
						<?php
						$plan  = $e['daten']['sitzplan'];
						$plaetze = Sitzplan::fahrgastplaetze( $plan );
						$opt   = array(
							'neu'  => 'Als neues Fahrzeug anlegen',
							'skip' => 'Überspringen',
						);
						foreach ( $fahrzeuge as $fz ) {
							$opt[ 'zu:' . $fz['id'] ] = 'Zuordnen zu: ' . $fz['name'];
						}
						$typ_opt = array( '' => '– später zuordnen –' );
						$vorschlag = '';
						foreach ( $bustypen as $b ) {
							$typ_opt[ $b['id'] ] = $b['name'] . ' (' . $b['sitze'] . ')';
							if ( '' === $vorschlag && $b['sitze'] === $plaetze ) {
								$vorschlag = $b['id'];
							}
						}
						?>
						<tr>
							<td><?php echo esc_html( $e['name'] ); ?> <span class="ldm-klein">(Nr. <?php echo esc_html( $e['alt_id'] ); ?>)</span>
								<?php if ( null !== $e['zugeordnet'] ) : ?><br><span class="ldm-gruen">bereits übernommen → Fahrzeug Nr. <?php echo (int) $e['zugeordnet']; ?></span><?php endif; ?>
							</td>
							<td class="num"><?php echo (int) $plaetze; ?></td>
							<td><?php echo self::mini_plan( $plan ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td><?php echo Formular::auswahl( 'aktion[' . self::k( $e ) . ']', $opt, null !== $e['zugeordnet'] ? 'skip' : 'neu', array( 'id' => 'ldm-a-' . md5( self::k( $e ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td><?php echo Formular::auswahl( 'bustyp[' . self::k( $e ) . ']', $typ_opt, $vorschlag, array( 'id' => 'ldm-t-' . md5( self::k( $e ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php submit_button( 'Fahrzeuge übernehmen' ); ?>
				</form>
			<?php endif; ?>

			<h2>Schritt 3: Kalkulationssätze</h2>
			<?php
			$sa = Import::saetze_aus_sofortangebot();
			$te = Import::saetze_aus_tirol_erfahren();
			?>
			<?php $ro = Import::route_aus_modulen(); $hat_key = '' !== \Ledermair\Suite\Core\Route\Route::schluessel(); ?>
			<?php if ( ! $sa && ! $te && ( '' === $ro['ors_key'] || $hat_key ) ) : ?>
				<p>Keine gespeicherten Sätze in den Modulen gefunden. Bitte die Sätze unter <a href="<?php echo esc_url( admin_url( 'admin.php?page=ldm-kalkulation' ) ); ?>">Kalkulation</a> von Hand prüfen.</p>
			<?php else : ?>
				<?php Formular::start( 'ldm_import_saetze' ); ?>
				<p>
					<?php if ( $sa ) : ?>
						<label><input type="checkbox" name="quelle[]" value="sofortangebot"> <b>Aus dem Sofortangebot:</b> Wochentags-, Feiertags- und Saisonzuschläge, Lenkzeit-Regeln, Zeiten, Mauttabelle, USt. Österreich (die Rechenlogik des Core stammt von dort).</label><br>
					<?php endif; ?>
					<?php if ( $te ) : ?>
						<label><input type="checkbox" name="quelle[]" value="tirol_erfahren"> <b>Aus Tirol erFAHREN:</b> Betriebshof mit Koordinaten, Sondermaut-Strecken, Schätzwerte ohne Routenplaner.</label><br>
					<?php endif; ?>
					<?php if ( '' !== $ro['ors_key'] && ! $hat_key ) : ?>
						<label><input type="checkbox" name="quelle[]" value="route"> <b>OpenRouteService-Schlüssel</b> aus <?php echo esc_html( $ro['quelle'] ); ?><?php echo null !== $ro['fahrzeitfaktor'] ? ' und Fahrzeitfaktor aus dem Sofortangebot' : ''; ?> übernehmen (der Schlüssel wird nicht angezeigt).</label>
					<?php endif; ?>
				</p>
				<p class="description">Die aktuellen Sätze werden vorher gesichert und lassen sich unter „Kalkulation“ wiederherstellen. Danach gelten die Sätze als „nicht geprüft“.</p>
				<?php submit_button( 'Sätze übernehmen', 'secondary' ); ?>
				</form>
			<?php endif; ?>

			<?php $p = array_reverse( (array) get_option( Import::OPTION_PROTOKOLL, array() ) ); ?>
			<?php if ( $p ) : ?>
				<h2>Protokoll</h2>
				<table class="widefat striped ldm-tabelle ldm-schmal">
					<thead><tr><th>Zeit</th><th>Benutzer</th><th>Was</th></tr></thead>
					<tbody>
					<?php foreach ( array_slice( $p, 0, 50 ) as $z ) : ?>
						<tr><td><?php echo esc_html( mysql2date( 'd.m.Y H:i', (string) $z['zeit'] ) ); ?></td><td><?php echo esc_html( (string) $z['benutzer'] ); ?></td><td><?php echo esc_html( (string) $z['text'] ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Kleine Vorschau eines Sitzplans.
	 *
	 * @param array<int, string> $plan Reihen.
	 */
	private static function mini_plan( array $plan ): string {
		$html = '<div class="ldm-mini-plan" aria-hidden="true">';
		foreach ( $plan as $r ) {
			$html .= '<div>';
			foreach ( str_split( $r ) as $c ) {
				$html .= '<i class="ldm-f-' . esc_attr( '.' === $c ? 'L' : $c ) . '"></i>';
			}
			$html .= '</div>';
		}
		return $html . '</div>';
	}

	/**
	 * Gewählte Aktionen.
	 *
	 * @return array<string, string>
	 */
	private static function aktionen(): array {
		$p = Admin::post();
		return array_map( 'strval', (array) ( $p['aktion'] ?? array() ) );
	}

	/**
	 * Schritt 1 ausführen.
	 */
	public static function bustypen_uebernehmen(): void {
		Admin::pruefen( 'ldm_einstellungen_bearbeiten', 'ldm_import_bustypen' );
		$aktion = self::aktionen();
		$neu    = 0;
		$zu     = 0;
		foreach ( Import::finden()['bustypen'] as $e ) {
			$a = $aktion[ self::k( $e ) ] ?? 'skip';
			if ( 'neu' === $a ) {
				$r = Import::bustyp_anlegen( $e );
				is_wp_error( $r ) ? Admin::melden( esc_html( $e['name'] . ': ' . $r->get_error_message() ), 'error' ) : ++$neu;
			} elseif ( str_starts_with( $a, 'zu:' ) ) {
				$r = Import::zuordnen( $e, substr( $a, 3 ) );
				is_wp_error( $r ) ? Admin::melden( esc_html( $e['name'] . ': ' . $r->get_error_message() ), 'error' ) : ++$zu;
			}
		}
		Admin::melden( sprintf( '%d Bustyp(en) neu angelegt, %d zugeordnet. Bitte die Preise unter „Bustypen“ prüfen.', $neu, $zu ) );
		Admin::zurueck( self::SEITE );
	}

	/**
	 * Schritt 2 ausführen.
	 */
	public static function fahrzeuge_uebernehmen(): void {
		Admin::pruefen( 'ldm_einstellungen_bearbeiten', 'ldm_import_fahrzeuge' );
		$aktion = self::aktionen();
		$typen  = array_map( 'sanitize_key', (array) ( Admin::post()['bustyp'] ?? array() ) );
		$neu    = 0;
		$zu     = 0;
		foreach ( Import::finden()['fahrzeuge'] as $e ) {
			$a = $aktion[ self::k( $e ) ] ?? 'skip';
			if ( 'neu' === $a ) {
				$r = Import::fahrzeug_anlegen( $e, (string) ( $typen[ self::k( $e ) ] ?? '' ) );
				is_wp_error( $r ) ? Admin::melden( esc_html( $e['name'] . ': ' . $r->get_error_message() ), 'error' ) : ++$neu;
			} elseif ( str_starts_with( $a, 'zu:' ) ) {
				$r = Import::zuordnen( $e, (int) substr( $a, 3 ) );
				is_wp_error( $r ) ? Admin::melden( esc_html( $e['name'] . ': ' . $r->get_error_message() ), 'error' ) : ++$zu;
			}
		}
		Admin::melden( sprintf( '%d Fahrzeug(e) neu angelegt, %d zugeordnet.', $neu, $zu ) );
		Admin::zurueck( self::SEITE );
	}

	/**
	 * Schritt 3 ausführen.
	 */
	public static function saetze_uebernehmen(): void {
		Admin::pruefen( 'ldm_einstellungen_bearbeiten', 'ldm_import_saetze' );
		$quellen = array_map( 'strval', (array) ( Admin::post()['quelle'] ?? array() ) );
		if ( ! $quellen ) {
			Admin::melden( 'Bitte mindestens eine Quelle anhaken.', 'warning' );
			Admin::zurueck( self::SEITE );
		}
		if ( in_array( 'sofortangebot', $quellen, true ) && ( $t = Import::saetze_aus_sofortangebot() ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			Import::saetze_uebernehmen( $t, 'Sofortangebot' );
		}
		if ( in_array( 'tirol_erfahren', $quellen, true ) && ( $t = Import::saetze_aus_tirol_erfahren() ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			Import::saetze_uebernehmen( $t, 'Tirol erFAHREN' );
		}
		if ( in_array( 'route', $quellen, true ) ) {
			$ro = Import::route_aus_modulen();
			if ( '' !== $ro['ors_key'] && '' === \Ledermair\Suite\Core\Route\Route::schluessel() ) {
				$e            = \Ledermair\Suite\Core\Einstellungen::lesen();
				$e['ors_key'] = $ro['ors_key'];
				if ( null !== $ro['fahrzeitfaktor'] ) {
					$e['fahrzeitfaktor'] = $ro['fahrzeitfaktor'];
				}
				\Ledermair\Suite\Core\Einstellungen::speichern( $e );
				Import::protokoll( 'OpenRouteService-Schlüssel aus ' . $ro['quelle'] . ' übernommen.' );
			}
		}
		Admin::melden( 'Sätze übernommen. Bitte unter <a href="' . esc_url( admin_url( 'admin.php?page=ldm-kalkulation' ) ) . '">Kalkulation</a> prüfen und als „geprüft“ markieren.' );
		Admin::zurueck( self::SEITE );
	}
}
