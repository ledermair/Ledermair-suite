<?php
/**
 * Übersicht: Stand des Core, angemeldete Module, nächste Schritte.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Admin;

use Ledermair\Suite\Core\Bustypen;
use Ledermair\Suite\Core\Fahrzeuge;
use Ledermair\Suite\Core\Module;
use Ledermair\Suite\Core\Saetze;

defined( 'ABSPATH' ) || exit;

/**
 * Seite „Ledermair › Übersicht“.
 */
final class Seite_Uebersicht {

	/**
	 * Ausgabe.
	 */
	public static function anzeigen(): void {
		$bustypen  = Bustypen::alle();
		$fahrzeuge = Fahrzeuge::alle();
		$saetze    = Saetze::lesen();
		$module    = Module::alle();
		$aktiv_bt  = count( array_filter( $bustypen, static fn( $b ) => $b['aktiv'] ) );
		$aktiv_fz  = count( array_filter( $fahrzeuge, static fn( $f ) => $f['aktiv'] ) );
		?>
		<div class="wrap ldm-wrap">
			<h1>Ledermair Business Suite</h1>
			<p class="ldm-unterzeile">Core <?php echo esc_html( LDM_CORE_VERSION ); ?> · API-Stand <?php echo (int) LDM_CORE_API; ?></p>

			<div class="ldm-kacheln">
				<a class="ldm-kachel" href="<?php echo esc_url( admin_url( 'admin.php?page=ldm-bustypen' ) ); ?>">
					<span class="ldm-kachel-zahl"><?php echo (int) $aktiv_bt; ?></span>
					<span>aktive Bustypen<?php echo count( $bustypen ) > $aktiv_bt ? ' (' . (int) ( count( $bustypen ) - $aktiv_bt ) . ' inaktiv)' : ''; ?></span>
				</a>
				<a class="ldm-kachel" href="<?php echo esc_url( admin_url( 'admin.php?page=ldm-fahrzeuge' ) ); ?>">
					<span class="ldm-kachel-zahl"><?php echo (int) $aktiv_fz; ?></span>
					<span>aktive Fahrzeuge<?php echo count( $fahrzeuge ) > $aktiv_fz ? ' (' . (int) ( count( $fahrzeuge ) - $aktiv_fz ) . ' inaktiv)' : ''; ?></span>
				</a>
				<a class="ldm-kachel<?php echo $saetze['geprueft'] ? '' : ' ldm-kachel-warnung'; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=ldm-kalkulation' ) ); ?>">
					<span class="ldm-kachel-zahl"><?php echo $saetze['geprueft'] ? '✓' : '!'; ?></span>
					<span>Kalkulationssätze <?php echo $saetze['geprueft'] ? 'geprüft' : 'noch nicht geprüft'; ?></span>
				</a>
			</div>

			<h2>Angemeldete Module</h2>
			<?php if ( ! $module ) : ?>
				<p>Noch kein Modul nutzt den Core. Das ist in Version 0.1 normal: Die Module werden nacheinander umgestellt (zuerst die Reisebuchung).</p>
			<?php else : ?>
				<table class="widefat striped ldm-tabelle">
					<thead><tr><th>Modul</th><th>Version</th><th>benötigt API</th><th>Status</th></tr></thead>
					<tbody>
					<?php foreach ( $module as $m ) : ?>
						<tr>
							<td><?php echo esc_html( $m['name'] ); ?></td>
							<td><?php echo esc_html( $m['version'] ); ?></td>
							<td><?php echo (int) $m['api']; ?></td>
							<td><?php echo $m['passt'] ? '✓ passt' : '<b class="ldm-rot">Core zu alt – bitte Core aktualisieren</b>'; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<?php self::shortcodes(); ?>

			<?php if ( ! $bustypen && ! $fahrzeuge && current_user_can( 'ldm_einstellungen_bearbeiten' ) ) : ?>
				<h2>Erste Schritte</h2>
				<ol class="ldm-schritte">
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=ldm-einstellungen' ) ); ?>">Einstellungen</a> prüfen (Firma, Kontakt, Bank, AGB).</li>
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=ldm-import' ) ); ?>">Import</a>: vorhandene Busse aus Reisebuchung, Sofortangebot, Tirol erFAHREN und Wienwochen übernehmen. Die Module selbst bleiben dabei unverändert.</li>
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=ldm-bustypen' ) ); ?>">Bustypen</a> zusammenführen und Preise prüfen, <a href="<?php echo esc_url( admin_url( 'admin.php?page=ldm-fahrzeuge' ) ); ?>">Fahrzeuge</a> einem Bustyp zuordnen.</li>
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=ldm-kalkulation' ) ); ?>">Kalkulationssätze</a> prüfen und als „geprüft“ markieren.</li>
				</ol>
			<?php endif; ?>

			<p class="ldm-hinweis-box"><b>Übergangszeit:</b> Solange ein Modul noch nicht umgestellt ist, rechnet es weiter mit seinen eigenen Bussen. Änderungen an Bussen bitte bis dahin im Core <i>und</i> im alten Modul eintragen.</p>
		</div>
		<?php
	}

	/**
	 * Abschnitt „Shortcodes“: alle Shortcodes der Suite mit Attributen, Beispiel und Seiten, auf denen sie stehen.
	 */
	private static function shortcodes(): void {
		$liste = ldm_shortcodes();
		echo '<h2 id="ldm-shortcodes">Shortcodes</h2>';
		if ( ! $liste ) {
			echo '<p>Es ist noch kein Modul mit Shortcode aktiv.</p>';
			return;
		}
		echo '<p>Shortcode kopieren und auf einer Seite einfügen (Block „Shortcode“ bzw. in Elementor das Widget „Shortcode“). Jeder Shortcode darf pro Seite nur einmal vorkommen.</p>';
		echo '<table class="widefat striped ldm-tabelle ldm-shortcodes"><thead><tr><th>Shortcode</th><th>Modul</th><th>Wofür</th><th>Optionen</th><th>Verwendet auf</th></tr></thead><tbody>';
		foreach ( $liste as $sc ) {
			$seiten = self::seiten_mit( (string) $sc['tag'] );
			echo '<tr><td>';
			echo '<code class="ldm-sc">[' . esc_html( $sc['tag'] ) . ']</code> <button type="button" class="button button-small ldm-kopieren" data-text="[' . esc_attr( $sc['tag'] ) . ']">Kopieren</button>';
			if ( $sc['beispiel'] && $sc['beispiel'] !== '[' . $sc['tag'] . ']' ) {
				echo '<br><span class="description">Beispiel:</span> <code>' . esc_html( $sc['beispiel'] ) . '</code> <button type="button" class="button button-small ldm-kopieren" data-text="' . esc_attr( $sc['beispiel'] ) . '">Kopieren</button>';
			}
			if ( empty( $sc['aktiv'] ) ) {
				echo '<br><b class="ldm-rot">Plugin nicht aktiv</b>';
			}
			echo '</td><td>' . esc_html( $sc['modul'] ) . '</td><td>' . esc_html( $sc['beschreibung'] ) . '</td><td>';
			if ( $sc['attribute'] ) {
				echo '<ul class="ldm-liste">';
				foreach ( $sc['attribute'] as $name => $text ) {
					echo '<li><code>' . esc_html( $name ) . '</code> – ' . esc_html( $text ) . '</li>';
				}
				echo '</ul>';
			} else {
				echo '–';
			}
			echo '</td><td>';
			if ( $seiten ) {
				$links = array();
				foreach ( $seiten as $p ) {
					$status = 'publish' === $p->post_status ? '' : ' (' . get_post_status_object( $p->post_status )->label . ')';
					$links[] = '<a href="' . esc_url( (string) get_edit_post_link( $p->ID ) ) . '">' . esc_html( get_the_title( $p ) ?: '(ohne Titel)' ) . '</a>' . esc_html( $status );
				}
				echo wp_kses_post( implode( '<br>', $links ) );
			} else {
				echo '<span class="description">noch auf keiner Seite</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		?>
		<script>
		document.querySelectorAll( '.ldm-kopieren' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var t = b.getAttribute( 'data-text' ), fertig = function () { var alt = b.textContent; b.textContent = 'Kopiert ✓'; setTimeout( function () { b.textContent = alt; }, 1500 ); };
				if ( navigator.clipboard ) { navigator.clipboard.writeText( t ).then( fertig ); } else { var a = document.createElement( 'textarea' ); a.value = t; document.body.appendChild( a ); a.select(); document.execCommand( 'copy' ); a.remove(); fertig(); }
			} );
		} );
		</script>
		<?php
	}

	/**
	 * Seiten und Beiträge, die den Shortcode enthalten (auch Elementor-Seiten).
	 *
	 * @param string $tag Shortcode.
	 * @return array<int, \WP_Post>
	 */
	private static function seiten_mit( string $tag ): array {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( '[' . $tag ) . '%';
		$ids  = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','nav_menu_item') AND post_status IN ('publish','draft','private','pending','future') AND post_content LIKE %s
				 UNION SELECT p.ID FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND m.meta_value LIKE %s AND p.post_type NOT IN ('revision') AND p.post_status IN ('publish','draft','private','pending','future')
				 LIMIT 10",
				$like,
				$like
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_values( array_filter( array_map( 'get_post', array_map( 'intval', (array) $ids ) ) ) );
	}
}
