<?php
/**
 * Bustypen verwalten.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Admin;

use Ledermair\Suite\Core\Bustypen;
use Ledermair\Suite\Core\Fahrzeuge;
use Ledermair\Suite\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Seite „Ledermair › Bustypen“.
 */
final class Seite_Bustypen {

	public const SEITE = 'ldm-bustypen';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_ldm_bustyp_speichern', array( self::class, 'speichern' ) );
		add_action( 'admin_post_ldm_bustyp_loeschen', array( self::class, 'loeschen' ) );
	}

	/**
	 * Liste oder Formular.
	 */
	public static function anzeigen(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reine Anzeige.
		$aktion = isset( $_GET['aktion'] ) ? sanitize_key( wp_unslash( $_GET['aktion'] ) ) : '';
		$id     = isset( $_GET['bustyp'] ) ? sanitize_key( wp_unslash( $_GET['bustyp'] ) ) : '';
		// phpcs:enable
		if ( 'neu' === $aktion || 'bearbeiten' === $aktion ) {
			self::formular( 'neu' === $aktion ? null : Bustypen::hole( $id ) );
			return;
		}
		self::liste();
	}

	/**
	 * Liste aller Bustypen.
	 */
	private static function liste(): void {
		$alle   = Bustypen::alle();
		$module = Module::auswahl();
		?>
		<div class="wrap ldm-wrap">
			<h1 class="wp-heading-inline">Bustypen</h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SEITE . '&aktion=neu' ) ); ?>" class="page-title-action">Neuer Bustyp</a>
			<hr class="wp-header-end">
			<p class="ldm-einleitung">Ein <b>Bustyp</b> legt fest, womit gerechnet wird: Sitzplätze, Preise und Maut-Achsen (z. B. „Reisebus 50“). Die konkreten Busse mit Sitzplan stehen unter <a href="<?php echo esc_url( admin_url( 'admin.php?page=ldm-fahrzeuge' ) ); ?>">Fahrzeuge</a>. Preise werden nie an Website-Besucher übertragen.</p>
			<?php if ( ! $alle ) : ?>
				<p>Noch keine Bustypen angelegt. Tipp: Über <a href="<?php echo esc_url( admin_url( 'admin.php?page=ldm-import' ) ); ?>">Import</a> lassen sich die Busse der vorhandenen Module übernehmen.</p>
			<?php else : ?>
			<table class="widefat striped ldm-tabelle">
				<thead><tr>
					<th>Name</th><th class="num">Sitze</th><th class="num">Achsen</th><th class="num">€/km</th><th class="num">€/Std.</th><th class="num">Mindestpreis</th><th class="num">Fahrzeuge</th><th>Module</th><th>Status</th><th></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $alle as $b ) : ?>
					<?php $n = count( Fahrzeuge::alle( array( 'bustyp' => $b['id'] ) ) ); ?>
					<tr class="<?php echo $b['aktiv'] ? '' : 'ldm-inaktiv'; ?>">
						<td><a class="row-title" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SEITE . '&aktion=bearbeiten&bustyp=' . rawurlencode( $b['id'] ) ) ); ?>"><?php echo esc_html( $b['name'] ); ?></a><br><code><?php echo esc_html( $b['id'] ); ?></code></td>
						<td class="num"><?php echo (int) $b['sitze']; ?></td>
						<td class="num"><?php echo (int) $b['achsen']; ?></td>
						<td class="num"><?php echo esc_html( Formular::dez( $b['preis_km'], 4 ) ); ?></td>
						<td class="num"><?php echo esc_html( $b['tagessatz'] > 0 ? 'Tagessatz ' . Formular::dez( $b['tagessatz'] ) : Formular::dez( $b['preis_stunde'] ) ); ?></td>
						<td class="num"><?php echo esc_html( Formular::dez( $b['mindestpreis'] ) ); ?></td>
						<td class="num"><?php echo (int) $n; ?></td>
						<td><?php echo esc_html( $b['module'] ? implode( ', ', array_map( static fn( $k ) => $module[ $k ] ?? $k, $b['module'] ) ) : 'alle' ); ?></td>
						<td><?php echo $b['aktiv'] ? 'aktiv' : 'inaktiv'; ?><?php if ( '' !== $b['saison_von'] ) : ?><br><span class="ldm-klein">nur <?php echo esc_html( substr( $b['saison_von'], 3, 2 ) . '.' . substr( $b['saison_von'], 0, 2 ) . '.–' . substr( $b['saison_bis'], 3, 2 ) . '.' . substr( $b['saison_bis'], 0, 2 ) . '.' ); ?></span><?php endif; ?></td>
						<td><?php echo Formular::knopf( 'ldm_bustyp_loeschen', array( 'bustyp' => $b['id'] ), 'Löschen', 'Bustyp „' . $b['name'] . '“ wirklich löschen? Tipp: Deaktivieren ist meist besser, weil Module oder alte Anfragen darauf verweisen können.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Formular.
	 *
	 * @param array<string, mixed>|null $b Bustyp oder null für neu.
	 */
	private static function formular( ?array $b ): void {
		$neu = null === $b;
		$b   = $b ?? array(
			'id'          => '',
			'name'        => '',
			'kurztext'    => '',
			'sitze'       => '',
			'achsen'      => 2,
			'ausstattung' => array(),
			'foto_id'     => 0,
			'module'      => array(),
			'aktiv'       => true,
			'reihenfolge' => 0,
		) + array_fill_keys( Bustypen::PREISFELDER, null ) + array_fill_keys( Bustypen::PAUSCHALE_INKL, 0 ) + array( 'saison_von' => '', 'saison_bis' => '' );
		?>
		<div class="wrap ldm-wrap">
			<h1><?php echo $neu ? 'Neuer Bustyp' : 'Bustyp bearbeiten: ' . esc_html( $b['name'] ); ?></h1>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SEITE ) ); ?>">← Zurück zur Liste</a></p>
			<?php Formular::start( 'ldm_bustyp_speichern', array( 'bustyp' => $b['id'] ) ); ?>
			<h2>Allgemein</h2>
			<table class="form-table" role="presentation">
				<?php
				Formular::zeile( 'Name', Formular::text( 'name', $b['name'], array( 'required' => true ) ), 'z. B. „Reisebus“ oder „Oldtimer Steyr“.', 'ldm-name' );
				if ( $neu ) {
					Formular::zeile( 'Schlüssel (optional)', Formular::text( 'schluessel', '', array( 'class' => 'regular-text code', 'placeholder' => 'wird automatisch erzeugt, z. B. reisebus-50' ) ), 'Feste Kennung für die Module. Kann später nicht mehr geändert werden.', 'ldm-schluessel' );
				} else {
					Formular::zeile( 'Schlüssel', '<code>' . esc_html( $b['id'] ) . '</code>', 'Feste Kennung, über die die Module diesen Bustyp ansprechen – nicht änderbar.' );
				}
				Formular::zeile( 'Sitzplätze für Fahrgäste', Formular::text( 'sitze', $b['sitze'], array( 'type' => 'number', 'min' => 1, 'max' => 120, 'class' => 'small-text', 'required' => true ) ), 'Ohne Fahrer:in. Danach richtet sich die automatische Busauswahl.', 'ldm-sitze' );
				Formular::zeile( 'Achsen', Formular::auswahl( 'achsen', array( '2' => '2 Achsen', '3' => '3 Achsen', '4' => '4 Achsen' ), (string) $b['achsen'] ), 'Bestimmt den Mautsatz aus der Mauttabelle.' );
				Formular::zeile( 'Kurzbeschreibung', Formular::textbereich( 'kurztext', (string) $b['kurztext'], 2 ), 'Für Kunden sichtbar (z. B. im Wienwochen-Baukasten).' );
				Formular::zeile( 'Grundausstattung', Formular::ausstattung( 'ausstattung', $b['ausstattung'] ), 'Was jeder Bus dieses Typs hat. Zusätzliche Ausstattung einzelner Fahrzeuge kommt automatisch dazu.' );
				Formular::zeile( 'Foto', Formular::bild( 'foto_id', (int) $b['foto_id'], 'bustyp' ) );
				?>
			</table>

			<h2>Preise <span class="ldm-klein">(alle Beträge netto, nur intern)</span></h2>
			<table class="form-table" role="presentation">
				<?php
				foreach ( Bustypen::preisfelder_info() as $k => [ $label, $typ, $hilfe ] ) {
					$wert = $b[ $k ];
					if ( null !== $wert ) {
						$wert = (float) $wert;
					}
					Formular::zeile( $label, Formular::zahl( $k, $neu && 'maut_km_at' !== $k ? null : $wert, 'geld4' === $typ ? 4 : 2, '€' ), $hilfe, Formular::id( $k ) );
				}
				Formular::zeile(
					'In der Pauschale enthalten',
					Formular::text( 'pauschale_stunden', (int) $b['pauschale_stunden'] ?: '', array( 'type' => 'number', 'min' => 0, 'max' => 48, 'class' => 'small-text', 'id' => 'ldm-pauschale-stunden' ) ) . ' Stunden &nbsp; '
					. Formular::text( 'pauschale_km', (int) $b['pauschale_km'] ?: '', array( 'type' => 'number', 'min' => 0, 'max' => 5000, 'class' => 'small-text', 'aria-label' => 'Kilometer in der Pauschale' ) ) . ' km',
					'Nur nötig, wenn oben eine Pauschale steht (z. B. 6 Stunden und 100 km).',
					'ldm-pauschale-stunden'
				);
				?>
			</table>

			<h2>Verwendung</h2>
			<table class="form-table" role="presentation">
				<?php
				Formular::zeile( 'In Modulen wählbar', Formular::kaestchen( 'module', Module::auswahl(), $b['module'] ), 'Nichts angehakt = in allen Modulen.' );
				$tm = static fn( string $md ) => '' === $md ? '' : substr( $md, 3, 2 ) . '.' . substr( $md, 0, 2 ) . '.';
				Formular::zeile(
					'Einsatzzeitraum (jedes Jahr)',
					'von ' . Formular::text( 'saison_von', $tm( (string) $b['saison_von'] ), array( 'class' => 'small-text', 'placeholder' => 'TT.MM.', 'id' => 'ldm-saison-von', 'inputmode' => 'numeric' ) )
					. ' bis ' . Formular::text( 'saison_bis', $tm( (string) $b['saison_bis'] ), array( 'class' => 'small-text', 'placeholder' => 'TT.MM.', 'aria-label' => 'Einsatzzeitraum bis', 'inputmode' => 'numeric' ) ),
					'Leer = ganzjährig. Beispiel Oldtimer: 15.04. bis 31.10. Außerhalb ist der Bustyp in Modulen, die das berücksichtigen (Oldtimer), online nicht buchbar.',
					'ldm-saison-von'
				);
				Formular::zeile( 'Reihenfolge', Formular::text( 'reihenfolge', $b['reihenfolge'], array( 'type' => 'number', 'class' => 'small-text' ) ), 'Kleinere Zahl = weiter oben. Bei gleicher Zahl nach Sitzplätzen.' );
				Formular::zeile( 'Status', Formular::janein( 'aktiv', (bool) $b['aktiv'], 'aktiv (wird in Kalkulationen verwendet)' ) );
				?>
			</table>
			<?php submit_button( $neu ? 'Bustyp anlegen' : 'Änderungen speichern' ); ?>
			</form>
			<?php if ( ! $neu && ! empty( $b['geaendert_am'] ) ) : ?>
				<p class="ldm-klein">Zuletzt geändert am <?php echo esc_html( mysql2date( 'd.m.Y H:i', (string) $b['geaendert_am'] ) ); ?><?php $u = get_userdata( (int) $b['geaendert_von'] ); echo $u ? ' von ' . esc_html( $u->display_name ) : ''; ?>.</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Speichern.
	 */
	public static function speichern(): void {
		Admin::pruefen( 'ldm_fuhrpark_bearbeiten', 'ldm_bustyp_speichern' );
		$p          = Admin::post();
		$schluessel = sanitize_key( (string) ( $p['bustyp'] ?? '' ) );
		$r          = Bustypen::speichern( $p, $schluessel );
		if ( is_wp_error( $r ) ) {
			Admin::melden( esc_html( $r->get_error_message() ), 'error' );
			Admin::zurueck( self::SEITE, '' === $schluessel ? array( 'aktion' => 'neu' ) : array( 'aktion' => 'bearbeiten', 'bustyp' => $schluessel ) );
		}
		Admin::melden( 'Bustyp gespeichert.' );
		Admin::zurueck( self::SEITE, array( 'aktion' => 'bearbeiten', 'bustyp' => $r ) );
	}

	/**
	 * Löschen.
	 */
	public static function loeschen(): void {
		Admin::pruefen( 'ldm_fuhrpark_bearbeiten', 'ldm_bustyp_loeschen' );
		$r = Bustypen::loeschen( sanitize_key( (string) ( Admin::post()['bustyp'] ?? '' ) ) );
		Admin::melden( is_wp_error( $r ) ? esc_html( $r->get_error_message() ) : 'Bustyp gelöscht.', is_wp_error( $r ) ? 'error' : 'success' );
		Admin::zurueck( self::SEITE );
	}
}
