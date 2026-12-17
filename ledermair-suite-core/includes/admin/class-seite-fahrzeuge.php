<?php
/**
 * Fahrzeuge verwalten (mit Sitzplan-Editor).
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Admin;

use Ledermair\Suite\Core\Bustypen;
use Ledermair\Suite\Core\Fahrzeuge;
use Ledermair\Suite\Core\Sitzplan;

defined( 'ABSPATH' ) || exit;

/**
 * Seite „Ledermair › Fahrzeuge“.
 */
final class Seite_Fahrzeuge {

	public const SEITE = 'ldm-fahrzeuge';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_ldm_fahrzeug_speichern', array( self::class, 'speichern' ) );
		add_action( 'admin_post_ldm_fahrzeug_loeschen', array( self::class, 'loeschen' ) );
	}

	/**
	 * Liste oder Formular.
	 */
	public static function anzeigen(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reine Anzeige.
		$aktion = isset( $_GET['aktion'] ) ? sanitize_key( wp_unslash( $_GET['aktion'] ) ) : '';
		$id     = isset( $_GET['fahrzeug'] ) ? absint( $_GET['fahrzeug'] ) : 0;
		// phpcs:enable
		if ( 'neu' === $aktion || 'bearbeiten' === $aktion ) {
			self::formular( 'neu' === $aktion ? null : Fahrzeuge::hole( $id ) );
			return;
		}
		self::liste();
	}

	/**
	 * Bustypen als Auswahl.
	 *
	 * @return array<string, string>
	 */
	private static function bustyp_auswahl(): array {
		$out = array( '' => '– noch keinem Bustyp zugeordnet –' );
		foreach ( Bustypen::alle() as $b ) {
			$out[ $b['id'] ] = $b['name'] . ' (' . $b['sitze'] . ' Plätze)' . ( $b['aktiv'] ? '' : ' – inaktiv' );
		}
		return $out;
	}

	/**
	 * Liste.
	 */
	private static function liste(): void {
		$alle  = Fahrzeuge::alle();
		$typen = self::bustyp_auswahl();
		?>
		<div class="wrap ldm-wrap">
			<h1 class="wp-heading-inline">Fahrzeuge</h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SEITE . '&aktion=neu' ) ); ?>" class="page-title-action">Neues Fahrzeug</a>
			<hr class="wp-header-end">
			<p class="ldm-einleitung">Ein <b>Fahrzeug</b> ist ein konkreter Bus auf dem Hof – mit Sitzplan, Ausstattung und Foto. Die Reisebuchung verwendet die Sitzpläne, die Rechner verwenden den zugeordneten Bustyp.</p>
			<?php if ( ! $alle ) : ?>
				<p>Noch keine Fahrzeuge angelegt.</p>
			<?php else : ?>
			<table class="widefat striped ldm-tabelle">
				<thead><tr><th>Name</th><th>Kennzeichen</th><th>Bustyp</th><th class="num">Fahrgastplätze</th><th>Status</th><th></th></tr></thead>
				<tbody>
				<?php foreach ( $alle as $f ) : ?>
					<tr class="<?php echo $f['aktiv'] ? '' : 'ldm-inaktiv'; ?>">
						<td><a class="row-title" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SEITE . '&aktion=bearbeiten&fahrzeug=' . (int) $f['id'] ) ); ?>"><?php echo esc_html( $f['name'] ); ?></a></td>
						<td><?php echo esc_html( $f['kennzeichen'] ); ?></td>
						<td><?php echo '' === $f['bustyp'] ? '<span class="ldm-rot">nicht zugeordnet</span>' : esc_html( $typen[ $f['bustyp'] ] ?? $f['bustyp'] ); ?></td>
						<td class="num"><?php echo (int) $f['fahrgastplaetze']; ?></td>
						<td><?php echo $f['aktiv'] ? 'aktiv' : 'inaktiv'; ?></td>
						<td><?php echo Formular::knopf( 'ldm_fahrzeug_loeschen', array( 'fahrzeug' => $f['id'] ), 'Löschen', 'Fahrzeug „' . $f['name'] . '“ wirklich löschen?' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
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
	 * @param array<string, mixed>|null $f Fahrzeug oder null.
	 */
	private static function formular( ?array $f ): void {
		$neu = null === $f;
		$f   = $f ?? array(
			'id'               => 0,
			'name'             => '',
			'kennzeichen'      => '',
			'bustyp'           => '',
			'sitzplan'         => Sitzplan::vorlagen()['reisebus']['reihen'],
			'stil'             => 'modern',
			'ausstattung'      => array(),
			'foto_id'          => 0,
			'sitzplan_bild_id' => 0,
			'kurztext'         => '',
			'aktiv'            => true,
			'reihenfolge'      => 0,
		);
		$sitze_typ = array();
		foreach ( Bustypen::alle() as $b ) {
			$sitze_typ[ $b['id'] ] = $b['sitze'];
		}
		$vorlagen = Sitzplan::vorlagen();
		?>
		<div class="wrap ldm-wrap">
			<h1><?php echo $neu ? 'Neues Fahrzeug' : 'Fahrzeug bearbeiten: ' . esc_html( $f['name'] ); ?></h1>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SEITE ) ); ?>">← Zurück zur Liste</a></p>
			<?php Formular::start( 'ldm_fahrzeug_speichern', array( 'fahrzeug' => (int) $f['id'] ) ); ?>
			<table class="form-table" role="presentation">
				<?php
				Formular::zeile( 'Name', Formular::text( 'name', $f['name'], array( 'required' => true ) ), 'z. B. „Setra 517 – Rollstuhlbus“.', 'ldm-name' );
				Formular::zeile( 'Kennzeichen', Formular::text( 'kennzeichen', $f['kennzeichen'], array( 'class' => 'regular-text code' ) ), 'Nur intern.', 'ldm-kennzeichen' );
				Formular::zeile( 'Bustyp', Formular::auswahl( 'bustyp', self::bustyp_auswahl(), (string) $f['bustyp'], array( 'id' => 'ldm-bustyp' ) ), 'Damit rechnen die Module (Preise, Sitzplätze).', 'ldm-bustyp' );
				Formular::zeile( 'Ausstattung', Formular::ausstattung( 'ausstattung', $f['ausstattung'] ), 'Nur was dieses Fahrzeug zusätzlich zur Grundausstattung des Bustyps hat – oder alles, wenn kein Bustyp zugeordnet ist.' );
				Formular::zeile( 'Kurzbeschreibung', Formular::textbereich( 'kurztext', (string) $f['kurztext'], 2 ) );
				Formular::zeile( 'Foto', Formular::bild( 'foto_id', (int) $f['foto_id'], 'fahrzeug' ) );
				?>
			</table>

			<h2>Sitzplan</h2>
			<p class="ldm-einleitung">Jede Reihe hat 5 Felder: 2 links, Gang, 2 rechts. Werkzeug wählen und Felder anklicken. Die Platznummern vergibt das System automatisch, Reihe für Reihe von links nach rechts. <b>Achtung:</b> Wird ein Fahrzeug schon für Reisen mit Buchungen verwendet, verschieben größere Umbauten die Nummern – dann lieber ein neues Fahrzeug anlegen.</p>
			<div class="ldm-sitzplan" data-ldm-sitzplan data-vorlagen="<?php echo esc_attr( (string) wp_json_encode( $vorlagen ) ); ?>" data-sitze-typ="<?php echo esc_attr( (string) wp_json_encode( $sitze_typ ) ); ?>">
				<input type="hidden" name="sitzplan" value="<?php echo esc_attr( (string) wp_json_encode( $f['sitzplan'] ) ); ?>">
				<noscript><p class="ldm-rot">Für den Sitzplan-Editor wird JavaScript benötigt.</p></noscript>
			</div>
			<table class="form-table" role="presentation">
				<?php
				Formular::zeile( 'Darstellung', Formular::auswahl( 'stil', Fahrzeuge::STILE, (string) $f['stil'] ), 'Wie der Sitzplan für Kunden aussieht (Reisebuchung).' );
				Formular::zeile( 'Sitzplan als Bild (optional)', Formular::bild( 'sitzplan_bild_id', (int) $f['sitzplan_bild_id'], 'sitzplan' ), 'Z. B. für Angebote als PDF.' );
				Formular::zeile( 'Reihenfolge', Formular::text( 'reihenfolge', $f['reihenfolge'], array( 'type' => 'number', 'class' => 'small-text' ) ) );
				Formular::zeile( 'Status', Formular::janein( 'aktiv', (bool) $f['aktiv'], 'aktiv (im Einsatz)' ) );
				?>
			</table>
			<?php submit_button( $neu ? 'Fahrzeug anlegen' : 'Änderungen speichern' ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Speichern.
	 */
	public static function speichern(): void {
		Admin::pruefen( 'ldm_fuhrpark_bearbeiten', 'ldm_fahrzeug_speichern' );
		$p  = Admin::post();
		$id = absint( $p['fahrzeug'] ?? 0 );
		$r  = Fahrzeuge::speichern( $p, $id );
		if ( is_wp_error( $r ) ) {
			Admin::melden( esc_html( $r->get_error_message() ), 'error' );
			Admin::zurueck( self::SEITE, $id ? array( 'aktion' => 'bearbeiten', 'fahrzeug' => $id ) : array( 'aktion' => 'neu' ) );
		}
		$f = Fahrzeuge::hole( (int) $r );
		$b = $f && '' !== $f['bustyp'] ? Bustypen::hole( $f['bustyp'] ) : null;
		Admin::melden( 'Fahrzeug gespeichert.' );
		if ( $f && $b && $b['sitze'] !== $f['fahrgastplaetze'] ) {
			Admin::melden( sprintf( 'Hinweis: Der Sitzplan hat %d Fahrgastplätze, der Bustyp „%s“ rechnet mit %d.', $f['fahrgastplaetze'], esc_html( $b['name'] ), $b['sitze'] ), 'warning' );
		}
		Admin::zurueck( self::SEITE, array( 'aktion' => 'bearbeiten', 'fahrzeug' => $r ) );
	}

	/**
	 * Löschen.
	 */
	public static function loeschen(): void {
		Admin::pruefen( 'ldm_fuhrpark_bearbeiten', 'ldm_fahrzeug_loeschen' );
		$r = Fahrzeuge::loeschen( absint( Admin::post()['fahrzeug'] ?? 0 ) );
		Admin::melden( is_wp_error( $r ) ? esc_html( $r->get_error_message() ) : 'Fahrzeug gelöscht.', is_wp_error( $r ) ? 'error' : 'success' );
		Admin::zurueck( self::SEITE );
	}
}
