<?php
/**
 * Allgemeine Einstellungen.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Admin;

use Ledermair\Suite\Core\Einstellungen;
use Ledermair\Suite\Core\Installation;

defined( 'ABSPATH' ) || exit;

/**
 * Seite „Ledermair › Einstellungen“.
 */
final class Seite_Einstellungen {

	public const SEITE = 'ldm-einstellungen';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_ldm_einstellungen_speichern', array( self::class, 'speichern' ) );
		add_action( 'admin_post_ldm_ors_testen', array( self::class, 'ors_testen' ) );
		add_action( 'admin_post_ldm_paypal_testen', array( self::class, 'paypal_testen' ) );
		add_action( 'admin_post_ldm_rechtstexte_laden', array( self::class, 'rechtstexte_laden' ) );
	}

	/**
	 * Ausgabe.
	 */
	public static function anzeigen(): void {
		$w      = Einstellungen::lesen();
		$gruppe = '';
		?>
		<div class="wrap ldm-wrap">
			<h1>Einstellungen</h1>
			<p class="ldm-einleitung">Gilt für alle Module der Ledermair Business Suite. Zugangsdaten und Schlüssel stehen nur hier in WordPress – nie im Programmcode.</p>
			<?php Formular::start( 'ldm_einstellungen_speichern' ); ?>
			<?php
			foreach ( Einstellungen::felder() as $k => [ $label, $typ, , $hilfe, $g ] ) {
				if ( $g !== $gruppe ) {
					if ( '' !== $gruppe ) {
						echo '</table>';
					}
					$gruppe = $g;
					echo '<h2>' . esc_html( $g ) . '</h2><table class="form-table" role="presentation">';
				}
				switch ( $typ ) {
					case 'janein':
						$feld = Formular::janein( $k, (bool) $w[ $k ], $label );
						break;
					case 'bild':
						$feld = Formular::bild( $k, (int) $w[ $k ], 'logo_id' === $k ? 'logo' : '' );
						break;
					case 'farbe':
						$feld = Formular::text( $k, $w[ $k ], array( 'type' => 'color', 'class' => '' ) );
						break;
					case 'email':
						$feld = Formular::text( $k, $w[ $k ], array( 'type' => 'email' ) );
						break;
					case 'url':
						$feld = Formular::text( $k, $w[ $k ], array( 'type' => 'url', 'placeholder' => 'https://' ) );
						break;
					case 'geheim':
						$gesetzt = '' !== (string) $w[ $k ];
						$kname   = array( 'ors_key' => 'LDM_ORS_KEY', 'paypal_secret' => defined( 'LDM_RB_PAYPAL_SECRET' ) && ! defined( 'LDM_PAYPAL_SECRET' ) ? 'LDM_RB_PAYPAL_SECRET' : 'LDM_PAYPAL_SECRET' )[ $k ] ?? '';
						$konst   = '' !== $kname && defined( $kname ) && '' !== (string) constant( $kname );
						$feld    = $konst ? '<em>in wp-config.php als Konstante ' . esc_html( $kname ) . ' hinterlegt</em>'
							: Formular::text( $k, '', array( 'type' => 'password', 'autocomplete' => 'new-password', 'placeholder' => $gesetzt ? 'gespeichert – leer lassen zum Behalten' : '' ) )
							. ( $gesetzt ? ' ' . Formular::janein( $k . '_loeschen', false, 'löschen' ) : '' );
						break;
					case 'zahl':
						$feld = Formular::zahl( $k, (float) $w[ $k ], 2 );
						break;
					case 'mehrzeilig':
						$feld = Formular::textbereich( $k, (string) $w[ $k ], 3 );
						break;
					case 'editor':
						$feld = Formular::editor( $k, \Ledermair\Suite\Core\Mail::als_html( (string) $w[ $k ] ), 5, false );
						break;
					default:
						$feld = Formular::text( $k, $w[ $k ] );
				}
				Formular::zeile( $label, $feld, $hilfe, 'bild' === $typ || 'janein' === $typ || 'editor' === $typ ? '' : Formular::id( $k ) );
			}
			echo '</table>';
			?>
			<h2>Rechte</h2>
			<p>Administrator:innen haben alle Rechte. Die Rolle <b>„Ledermair Team“</b> (Benutzer › Rolle) darf das Menü „Ledermair“ sehen und den Fuhrpark pflegen. Weitere Rechte geben die Module ihren eigenen Seiten.</p>
			<table class="widefat striped ldm-tabelle ldm-schmal">
				<thead><tr><th>Recht</th><th>Bedeutung</th></tr></thead>
				<tbody>
				<?php foreach ( Installation::RECHTE as $r => $t ) : ?>
					<tr><td><code><?php echo esc_html( $r ); ?></code></td><td><?php echo esc_html( $t ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php submit_button( 'Einstellungen speichern' ); ?>
			</form>
			<p><?php echo Formular::knopf( 'ldm_ors_testen', array(), 'Verbindung zu OpenRouteService testen', '', 'button' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo Formular::knopf( 'ldm_paypal_testen', array(), 'PayPal-Verbindung testen', '', 'button' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo Formular::knopf( 'ldm_rechtstexte_laden', array(), 'AGB und Datenschutz jetzt von der Website laden', '', 'button' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<?php
			$zp = \Ledermair\Suite\Core\Zahlungen::letzte( 30 );
			if ( $zp ) {
				$arten = \Ledermair\Suite\Core\Zahlungen::arten();
				echo '<h2>Zahlungsprotokoll</h2><p class="description">Die letzten Schritte aller Module (Start, bezahlt, Rückzahlung …). Details stehen bei der Buchung im jeweiligen Modul.</p>';
				echo '<table class="widefat striped ldm-tabelle"><thead><tr><th>Zeit</th><th>Modul</th><th>Bezug</th><th>Art</th><th>Schritt</th><th class="num">Betrag</th><th>Ergebnis</th></tr></thead><tbody>';
				foreach ( $zp as $z ) {
					echo '<tr><td>' . esc_html( mysql2date( 'd.m.Y H:i', (string) $z['zeit'] ) ) . '</td><td>' . esc_html( (string) $z['modul'] ) . '</td><td>' . esc_html( (string) $z['bezug'] ) . '</td><td>' . esc_html( isset( $arten[ $z['art'] ] ) ? $arten[ $z['art'] ]->name() : (string) $z['art'] ) . '</td><td>' . esc_html( (string) $z['aktion'] ) . '</td><td class="num">' . ( null !== $z['betrag'] ? esc_html( number_format_i18n( (float) $z['betrag'], 2 ) . ' €' ) : '' ) . '</td><td>' . ( (int) $z['ok'] ? 'ok' : '<b>Fehler</b>' ) . ( '' !== (string) $z['info'] ? '<br><small>' . esc_html( (string) $z['info'] ) . '</small>' : '' ) . '</td></tr>';
				}
				echo '</tbody></table>';
			}
			?>
		</div>
		<?php
	}

	/**
	 * Speichern.
	 */
	public static function ors_testen(): void {
		Admin::pruefen( 'ldm_einstellungen_bearbeiten', 'ldm_ors_testen' );
		$r = \Ledermair\Suite\Core\Route\Route::testen();
		Admin::melden( is_wp_error( $r ) ? esc_html( $r->get_error_message() ) : 'OpenRouteService antwortet – die Routenberechnung funktioniert.', is_wp_error( $r ) ? 'error' : 'success' );
		Admin::zurueck( self::SEITE );
	}

	/**
	 * AGB und Datenschutz neu von der Website lesen (Zwischenspeicher erneuern) und Ergebnis melden.
	 */
	public static function rechtstexte_laden(): void {
		Admin::pruefen( 'ldm_einstellungen_bearbeiten', 'ldm_rechtstexte_laden' );
		$m = array(); $fehler = false;
		foreach ( \Ledermair\Suite\Core\Rechtstexte::ARTEN as $k => $a ) {
			$t = \Ledermair\Suite\Core\Rechtstexte::text( $k, true );
			$z = mb_strlen( wp_strip_all_tags( $t['html'] ) );
			if ( 'einstellungen' === $t['quelle'] ) {
				$m[] = esc_html( $a['kurz'] ) . ': eigener Text aus den Einstellungen (' . number_format_i18n( $z ) . ' Zeichen)';
			} elseif ( $z ) {
				$m[] = esc_html( $a['kurz'] ) . ': von der Website geladen (' . number_format_i18n( $z ) . ' Zeichen)' . ( ! empty( $t['fehler'] ) ? ' – <b>Achtung:</b> ' . esc_html( $t['fehler'] ) . ', letzter Stand wird verwendet' : '' );
			} else {
				$fehler = true;
				$m[]    = esc_html( $a['kurz'] ) . ': <b>kein Text</b> – ' . esc_html( $t['fehler'] ?? 'bitte den Link eintragen' );
			}
		}
		Admin::melden( implode( '<br>', $m ), $fehler ? 'error' : 'success' );
		Admin::zurueck( self::SEITE );
	}

	/**
	 * PayPal-Zugang prüfen.
	 */
	public static function paypal_testen(): void {
		Admin::pruefen( 'ldm_einstellungen_bearbeiten', 'ldm_paypal_testen' );
		$pp = \Ledermair\Suite\Core\Zahlungen::art( 'paypal' );
		if ( '' === \Ledermair\Suite\Core\Zahlung_PayPal::client_id() || '' === \Ledermair\Suite\Core\Zahlung_PayPal::secret() ) {
			Admin::melden( 'Bitte zuerst Client-ID und Secret von PayPal eintragen und speichern.', 'error' );
		} else {
			$r = $pp ? $pp->testen() : new \WP_Error( 'x', 'PayPal ist nicht angemeldet.' );
			Admin::melden( is_wp_error( $r ) ? esc_html( $r->get_error_message() ) : 'PayPal antwortet – Zugang funktioniert (' . ( $pp->test() ? 'Testmodus/Sandbox' : 'Live' ) . ').' . ( $pp->verfuegbar() ? '' : ' Hinweis: „PayPal anbieten“ ist noch nicht angehakt.' ), is_wp_error( $r ) ? 'error' : 'success' );
		}
		Admin::zurueck( self::SEITE );
	}

	/**
	 * Speichern.
	 */
	public static function speichern(): void {
		Admin::pruefen( 'ldm_einstellungen_bearbeiten', 'ldm_einstellungen_speichern' );
		Einstellungen::speichern( Admin::post() );
		Admin::melden( 'Einstellungen gespeichert.' );
		Admin::zurueck( self::SEITE );
	}
}
