<?php
/**
 * Seite „Ledermair › Rabattcodes“ (ab 0.7.0): Codes und Gutscheine für alle Module, mit Auswahl, wo sie gelten.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Admin;

use Ledermair\Suite\Core\Rabatte;

defined( 'ABSPATH' ) || exit;

/**
 * Rabattcodes.
 */
final class Seite_Rabatte {

	public const SEITE = 'ldm-rabatte';
	public const RECHT = 'ldm_rabatte_bearbeiten';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_ldm_rabatt_speichern', array( self::class, 'speichern' ) );
		add_action( 'admin_post_ldm_rabatt_loeschen', array( self::class, 'loeschen' ) );
	}

	/**
	 * Einschränkungen, die Module anbieten (z. B. Reisebuchung: nur für eine bestimmte Reise).
	 *
	 * @return array<string, array<string, array{label: string, optionen: array<string, string>}>>
	 */
	private static function einschraenkungen(): array {
		/**
		 * Module bieten zusätzliche Einschränkungen für Rabattcodes an.
		 *
		 * @param array $e Modul-Kürzel => [Feld => ['label' => …, 'optionen' => [Wert => Text]]].
		 */
		return (array) apply_filters( 'ldm_rabatt_einschraenkungen', array() );
	}

	/**
	 * Ausgabe.
	 */
	public static function anzeigen(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reine Anzeige.
		$aktion = isset( $_GET['aktion'] ) ? sanitize_key( wp_unslash( $_GET['aktion'] ) ) : '';
		$id     = isset( $_GET['rabatt'] ) ? absint( $_GET['rabatt'] ) : 0;
		// phpcs:enable
		if ( 'neu' === $aktion || 'bearbeiten' === $aktion ) {
			self::formular( 'neu' === $aktion ? null : Rabatte::hole( $id ) );
			return;
		}
		self::liste();
	}

	/**
	 * Liste.
	 */
	private static function liste(): void {
		$module = Rabatte::module();
		$filter = isset( $_GET['modul'] ) ? sanitize_key( wp_unslash( $_GET['modul'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$alle   = Rabatte::alle( $filter );
		$url    = static fn( array $a = array() ) => esc_url( add_query_arg( array_merge( array( 'page' => self::SEITE ), $a ), admin_url( 'admin.php' ) ) );
		?>
		<div class="wrap ldm-wrap">
			<h1 class="wp-heading-inline">Rabattcodes &amp; Gutscheine</h1>
			<a href="<?php echo $url( array( 'aktion' => 'neu' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" class="page-title-action">Neuer Code</a>
			<a href="<?php echo $url( array( 'aktion' => 'neu', 'art' => 'gutschein' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" class="page-title-action">Neuer Gutschein</a>
			<hr class="wp-header-end">
			<p class="ldm-einleitung">Codes werden hier einmal angelegt und gelten in den angehakten Bereichen. Kund:innen geben den Code beim Buchen bzw. im Preisrechner ein. Ohne Haken gilt ein Code überall, wo seine Art möglich ist.</p>
			<?php if ( ! $module ) : ?>
				<div class="notice notice-warning inline"><p>Noch kein Modul nimmt Rabattcodes an. Die Reisebuchung (ab 2.3.0) und Ausflugsziele &amp; Incentives (ab 4.3.0) melden sich dafür an.</p></div>
			<?php endif; ?>
			<ul class="subsubsub" style="float:none;margin-bottom:8px">
				<li><a href="<?php echo $url(); // phpcs:ignore ?>"<?php echo '' === $filter ? ' class="current"' : ''; ?>>Alle</a></li>
				<?php foreach ( $module as $k => $m ) : ?>
					<li> | <a href="<?php echo $url( array( 'modul' => $k ) ); // phpcs:ignore ?>"<?php echo $k === $filter ? ' class="current"' : ''; ?>><?php echo esc_html( $m['name'] ); ?></a></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( ! $alle ) : ?>
				<p>Noch keine Codes.</p>
			<?php else : ?>
			<table class="widefat striped ldm-tabelle">
				<thead><tr><th>Code</th><th>Rabatt</th><th>Gilt in</th><th>Zeitraum</th><th class="num">Eingelöst</th><th>Status</th><th>Notiz</th><th></th></tr></thead>
				<tbody>
				<?php
				foreach ( $alle as $c ) :
					$wo = $c['module'] ? implode( ', ', array_map( static fn( $m ) => $module[ $m ]['name'] ?? $m, $c['module'] ) ) : 'überall';
					foreach ( $c['einschraenkung'] as $m => $felder ) {
						$wo .= '<br><span class="description">' . esc_html( ( $module[ $m ]['name'] ?? $m ) . ': eingeschränkt' ) . '</span>';
					}
					$zeit = trim( ( $c['gueltig_ab'] ? 'ab ' . wp_date( 'd.m.Y', strtotime( $c['gueltig_ab'] . ' 12:00' ) ) : '' ) . ' ' . ( $c['gueltig_bis'] ? 'bis ' . wp_date( 'd.m.Y', strtotime( $c['gueltig_bis'] . ' 12:00' ) ) : '' ) );
					$abg  = $c['gueltig_bis'] && $c['gueltig_bis'] < wp_date( 'Y-m-d' );
					$voll = ( $c['max_einloesungen'] && $c['eingeloest'] >= $c['max_einloesungen'] ) || ( 'gutschein' === $c['art'] && (float) $c['guthaben'] <= 0 );
					?>
					<tr class="<?php echo $c['aktiv'] && ! $abg && ! $voll ? '' : 'ldm-inaktiv'; ?>">
						<td><a class="row-title" href="<?php echo $url( array( 'aktion' => 'bearbeiten', 'rabatt' => $c['id'] ) ); // phpcs:ignore ?>"><code><?php echo esc_html( $c['code'] ); ?></code></a></td>
						<td><?php echo esc_html( Rabatte::label( $c ) ); ?></td>
						<td><?php echo $wo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- oben maskiert ?></td>
						<td><?php echo esc_html( $zeit ?: 'unbegrenzt' ); ?></td>
						<td class="num"><?php echo (int) $c['eingeloest'] . ( $c['max_einloesungen'] ? ' / ' . (int) $c['max_einloesungen'] : '' ); ?></td>
						<td><?php echo ! $c['aktiv'] ? 'inaktiv' : ( $abg ? 'abgelaufen' : ( $voll ? 'aufgebraucht' : '✓ aktiv' ) ); ?></td>
						<td><?php echo esc_html( $c['notiz'] ); ?></td>
						<td><?php echo $c['eingeloest'] ? '' : Formular::knopf( 'ldm_rabatt_loeschen', array( 'rabatt' => $c['id'] ), 'Löschen', 'Code „' . $c['code'] . '“ wirklich löschen?' ); // phpcs:ignore ?></td>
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
	 * @param array<string, mixed>|null $c Code oder null.
	 */
	private static function formular( ?array $c ): void {
		$neu    = null === $c;
		$art    = isset( $_GET['art'] ) ? sanitize_key( wp_unslash( $_GET['art'] ) ) : 'prozent'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$c      = $c ?? array(
			'id'               => 0,
			'code'             => 'gutschein' === $art ? Rabatte::neuer_code() : '',
			'art'              => isset( Rabatte::ARTEN[ $art ] ) ? $art : 'prozent',
			'wert'             => '',
			'guthaben'         => null,
			'max_einloesungen' => 'gutschein' === $art ? 0 : 0,
			'eingeloest'       => 0,
			'gueltig_ab'       => '',
			'gueltig_bis'      => '',
			'module'           => array(),
			'einschraenkung'   => array(),
			'notiz'            => '',
			'aktiv'            => true,
		);
		$module = Rabatte::module();
		$ein    = self::einschraenkungen();
		$arten  = array();
		foreach ( Rabatte::ARTEN as $k => $a ) {
			$wo          = array_keys( array_filter( $module, static fn( $m ) => in_array( $k, $m['arten'], true ) ) );
			$arten[ $k ] = $a[0] . ( $wo ? ' – ' . implode( ', ', array_map( static fn( $m ) => $module[ $m ]['name'], $wo ) ) : ' – derzeit in keinem Modul' );
		}
		?>
		<div class="wrap ldm-wrap">
			<h1><?php echo $neu ? 'Neuer Rabattcode' : 'Rabattcode ' . esc_html( $c['code'] ); ?></h1>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SEITE ) ); ?>">← Alle Codes</a></p>
			<?php Formular::start( 'ldm_rabatt_speichern', array( 'rabatt' => (int) $c['id'] ) ); ?>
			<table class="form-table" role="presentation">
				<?php
				Formular::zeile( 'Code', Formular::text( 'code', $c['code'], array( 'class' => 'regular-text', 'style' => 'text-transform:uppercase', 'required' => 'required', 'maxlength' => '40' ) ) . ' <button type="button" class="button" data-ldm-code-neu>Zufallscode</button>', 'Buchstaben, Ziffern, Bindestrich. Groß-/Kleinschreibung egal.', Formular::id( 'code' ) );
				Formular::zeile( 'Art', Formular::auswahl( 'art', $arten, (string) $c['art'] ), 'Hinter jeder Art steht, welche Bereiche sie verrechnen können.', Formular::id( 'art' ) );
				Formular::zeile( 'Wert', Formular::text( 'wert', '' === $c['wert'] ? '' : Formular::dez( (float) $c['wert'] ), array( 'class' => 'small-text', 'inputmode' => 'decimal' ) ) . ' <span data-ldm-einheit></span>', '% bei Prozent, € bei Betrag und Gutschein, Anzahl bei Freikarten, km bei kostenlosen Kilometern. Bei „Anfahrt kostenlos“ leer lassen.', Formular::id( 'wert' ) );
				if ( ! $neu && 'gutschein' === $c['art'] ) {
					Formular::zeile( 'Restguthaben', Formular::text( 'guthaben', Formular::dez( (float) $c['guthaben'] ), array( 'class' => 'small-text', 'inputmode' => 'decimal' ) ) . ' €', 'Wird bei jeder Einlösung automatisch kleiner. Nur ändern, wenn etwas korrigiert werden muss.', Formular::id( 'guthaben' ) );
				}
				Formular::zeile( 'Gültig ab', Formular::text( 'gueltig_ab', $c['gueltig_ab'], array( 'type' => 'date', 'class' => '' ) ), 'Bezieht sich auf das Reise- bzw. Fahrtdatum. Leer = sofort.', Formular::id( 'gueltig_ab' ) );
				Formular::zeile( 'Gültig bis', Formular::text( 'gueltig_bis', $c['gueltig_bis'], array( 'type' => 'date', 'class' => '' ) ), 'Letzter Tag, an dem der Code eingelöst werden kann. Leer = unbegrenzt.', Formular::id( 'gueltig_bis' ) );
				Formular::zeile( 'Einlösungen', Formular::text( 'max_einloesungen', $c['max_einloesungen'] ?: '', array( 'type' => 'number', 'min' => '0', 'class' => 'small-text' ) ) . ' höchstens · bisher <b>' . (int) $c['eingeloest'] . '</b>', 'Leer = beliebig oft.', Formular::id( 'max_einloesungen' ) );
				$k = '';
				foreach ( $module as $m => $info ) {
					$k .= '<label style="display:block;margin:2px 0"><input type="checkbox" name="module[]" value="' . esc_attr( $m ) . '" data-arten="' . esc_attr( implode( ' ', $info['arten'] ) ) . '"' . checked( in_array( $m, $c['module'], true ), true, false ) . '> ' . esc_html( $info['name'] ) . '</label>';
					foreach ( (array) ( $ein[ $m ] ?? array() ) as $feld => $e ) {
						$k .= '<div style="margin:2px 0 8px 24px">' . esc_html( (string) $e['label'] ) . ': ' . Formular::auswahl( 'einschraenkung[' . $m . '][' . $feld . ']', array( '' => '– keine Einschränkung –' ) + (array) $e['optionen'], (string) ( $c['einschraenkung'][ $m ][ $feld ] ?? '' ) ) . '</div>';
					}
				}
				Formular::zeile( 'Gilt in', $k ?: '<i>Noch kein Modul nimmt Codes an.</i>', 'Nichts angehakt = in allen Bereichen, die diese Art verrechnen können.' );
				Formular::zeile( 'Notiz', Formular::text( 'notiz', $c['notiz'], array( 'class' => 'large-text' ) ), 'Nur intern, z. B. „Aktion Herbst-Newsletter“.', Formular::id( 'notiz' ) );
				Formular::zeile( 'Status', Formular::janein( 'aktiv', (bool) $c['aktiv'], 'Code ist aktiv' ) );
				?>
			</table>
			<?php submit_button( $neu ? 'Code anlegen' : 'Speichern' ); ?>
			</form>
			<?php
			if ( ! $neu ) :
				$log = Rabatte::einloesungen( (int) $c['id'] );
				$mn  = static fn( $m ) => $module[ $m ]['name'] ?? $m;
				?>
				<h2>Einlösungen</h2>
				<?php if ( ! $log ) : ?>
					<p>Noch nicht eingelöst.</p>
				<?php else : ?>
					<table class="widefat striped ldm-tabelle ldm-schmal"><thead><tr><th>Zeit</th><th>Bereich</th><th>Bezug</th><th class="num">Rabatt</th><th></th></tr></thead><tbody>
					<?php foreach ( $log as $l ) : ?>
						<tr<?php echo (int) $l['storniert'] ? ' class="ldm-inaktiv"' : ''; ?>><td><?php echo esc_html( mysql2date( 'd.m.Y H:i', (string) $l['zeit'] ) ); ?></td><td><?php echo esc_html( $mn( (string) $l['modul'] ) ); ?></td><td><?php echo esc_html( (string) $l['bezug'] ); ?></td><td class="num">€ <?php echo esc_html( Formular::dez( (float) $l['betrag'] ) ); ?></td><td><?php echo (int) $l['storniert'] ? 'zurückgenommen' : ''; ?></td></tr>
					<?php endforeach; ?>
					</tbody></table>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<script>
		( function () {
			var art = document.getElementById( '<?php echo esc_js( Formular::id( 'art' ) ); ?>' );
			var ein = document.querySelector( '[data-ldm-einheit]' );
			var code = document.getElementById( '<?php echo esc_js( Formular::id( 'code' ) ); ?>' );
			var einh = <?php echo wp_json_encode( array_map( static fn( $a ) => $a[1], Rabatte::ARTEN ) ); ?>;
			function upd() {
				ein.textContent = einh[ art.value ] || '';
				document.querySelectorAll( 'input[name="module[]"]' ).forEach( function ( k ) {
					var ok = ( ' ' + k.getAttribute( 'data-arten' ) + ' ' ).indexOf( ' ' + art.value + ' ' ) >= 0;
					k.disabled = ! ok; k.parentNode.style.opacity = ok ? 1 : 0.45; if ( ! ok ) { k.checked = false; }
				} );
			}
			art.addEventListener( 'change', upd ); upd();
			document.querySelector( '[data-ldm-code-neu]' ).addEventListener( 'click', function () {
				var z = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789', c = art.value === 'gutschein' ? 'GS-' : '';
				for ( var i = 0; i < 6; i++ ) { c += z.charAt( Math.floor( Math.random() * z.length ) ); }
				code.value = c;
			} );
		}() );
		</script>
		<?php
	}

	/**
	 * Speichern.
	 */
	public static function speichern(): void {
		Admin::pruefen( self::RECHT, 'ldm_rabatt_speichern' );
		$p  = Admin::post();
		$id = absint( $p['rabatt'] ?? 0 );
		$r  = Rabatte::speichern(
			array(
				'code'             => (string) ( $p['code'] ?? '' ),
				'art'              => (string) ( $p['art'] ?? '' ),
				'wert'             => (string) ( $p['wert'] ?? '' ),
				'guthaben'         => $p['guthaben'] ?? '',
				'max_einloesungen' => (int) ( $p['max_einloesungen'] ?? 0 ),
				'gueltig_ab'       => (string) ( $p['gueltig_ab'] ?? '' ),
				'gueltig_bis'      => (string) ( $p['gueltig_bis'] ?? '' ),
				'module'           => (array) ( $p['module'] ?? array() ),
				'einschraenkung'   => (array) ( $p['einschraenkung'] ?? array() ),
				'notiz'            => (string) ( $p['notiz'] ?? '' ),
				'aktiv'            => ! empty( $p['aktiv'] ),
			),
			$id
		);
		if ( is_wp_error( $r ) ) {
			Admin::melden( $r->get_error_message(), 'error' );
			Admin::zurueck( self::SEITE, $id ? array( 'aktion' => 'bearbeiten', 'rabatt' => $id ) : array( 'aktion' => 'neu' ) );
		}
		Admin::melden( 'Code gespeichert.' );
		Admin::zurueck( self::SEITE, array( 'aktion' => 'bearbeiten', 'rabatt' => $r ) );
	}

	/**
	 * Löschen.
	 */
	public static function loeschen(): void {
		Admin::pruefen( self::RECHT, 'ldm_rabatt_loeschen' );
		$r = Rabatte::loeschen( absint( Admin::post()['rabatt'] ?? 0 ) );
		Admin::melden( is_wp_error( $r ) ? $r->get_error_message() : 'Code gelöscht.', is_wp_error( $r ) ? 'error' : 'success' );
		Admin::zurueck( self::SEITE );
	}
}
