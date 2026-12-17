<?php
/**
 * Seite „Ledermair › E-Mail“: Vorlagen der Module, Vorschau, Testnachricht, Versandprotokoll.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

namespace Ledermair\Suite\Core\Admin;

use Ledermair\Suite\Core\Einstellungen;
use Ledermair\Suite\Core\Mail;

defined( 'ABSPATH' ) || exit;

/**
 * Seite „E-Mail“.
 */
final class Seite_Email {

	public const SEITE = 'ldm-email';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_ldm_mail_vorlage', array( self::class, 'vorlage_speichern' ) );
		add_action( 'admin_post_ldm_mail_zuruecksetzen', array( self::class, 'vorlage_zuruecksetzen' ) );
		add_action( 'admin_post_ldm_mail_test', array( self::class, 'test' ) );
		add_action( 'admin_post_ldm_mail_vorschau', array( self::class, 'vorschau' ) );
		add_action( 'admin_post_ldm_mail_vorlage_test', array( self::class, 'vorlage_test' ) );
	}

	/**
	 * Ausgabe.
	 */
	public static function anzeigen(): void {
		$reiter   = isset( $_GET['reiter'] ) ? sanitize_key( wp_unslash( $_GET['reiter'] ) ) : 'vorlagen'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$bearbeit = isset( $_GET['vorlage'] ) ? sanitize_key( wp_unslash( $_GET['vorlage'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$url      = static fn( array $a ) => esc_url( add_query_arg( array_merge( array( 'page' => self::SEITE ), $a ), admin_url( 'admin.php' ) ) );
		$e        = Einstellungen::lesen();
		?>
		<div class="wrap ldm-wrap">
			<h1>E-Mail</h1>
			<p class="ldm-einleitung">Alle E-Mails der Suite gehen über WordPress hinaus (für ein Postfach z. B. mit dem Plugin „WP Mail SMTP“). Absender, Benachrichtigungs-Adresse, Signatur, Fußzeile und Logo stehen unter <a href="<?php echo esc_url( admin_url( 'admin.php?page=ldm-einstellungen' ) ); ?>">Einstellungen</a>.</p>
			<nav class="nav-tab-wrapper">
				<?php foreach ( array( 'vorlagen' => 'Vorlagen', 'protokoll' => 'Versandprotokoll', 'test' => 'Testnachricht' ) as $k => $t ) : ?>
					<a class="nav-tab<?php echo $k === $reiter ? ' nav-tab-active' : ''; ?>" href="<?php echo $url( array( 'reiter' => $k ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php echo esc_html( $t ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( 'protokoll' === $reiter ) {
				self::protokoll();
			} elseif ( 'test' === $reiter ) {
				self::test_formular( $e );
			} elseif ( '' !== $bearbeit ) {
				self::bearbeiten( $bearbeit, $url );
			} else {
				self::liste( $url );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Liste der Vorlagen, nach Modul gruppiert.
	 *
	 * @param callable $url URL-Helfer.
	 */
	private static function liste( callable $url ): void {
		$alle   = Mail::vorlagen();
		$module = array_values( array_unique( array_map( static fn( $x ) => $x['modul'], $alle ) ) );
		$filter = isset( $_GET['modul'] ) ? sanitize_text_field( wp_unslash( $_GET['modul'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<p>Hier stehen alle E-Mails der Suite. Klicken Sie auf „Bearbeiten“, um Betreff und Text im Editor zu ändern, Empfänger festzulegen oder eine E-Mail abzuschalten. Platzhalter in geschweiften Klammern (z. B. <code>{name}</code>) füllt das Modul beim Versand.</p>';
		echo '<ul class="subsubsub" style="float:none;margin-bottom:10px">';
		$links = array( '<a href="' . $url( array() ) . '"' . ( '' === $filter ? ' class="current"' : '' ) . '>Alle <span class="count">(' . count( $alle ) . ')</span></a>' ); // phpcs:ignore
		foreach ( $module as $m ) {
			$n       = count( array_filter( $alle, static fn( $x ) => $x['modul'] === $m ) );
			$links[] = '<a href="' . $url( array( 'modul' => $m ) ) . '"' . ( $m === $filter ? ' class="current"' : '' ) . '>' . esc_html( $m ) . ' <span class="count">(' . $n . ')</span></a>'; // phpcs:ignore
		}
		echo '<li>' . implode( ' | </li><li>', $links ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$team = (string) Einstellungen::lesen()['email_benachrichtigung'];
		foreach ( $module as $m ) {
			if ( '' !== $filter && $m !== $filter ) {
				continue;
			}
			echo '<h2>' . esc_html( $m ) . '</h2>';
			echo '<table class="widefat striped ldm-tabelle"><thead><tr><th style="width:30%">E-Mail</th><th>An</th><th>Betreff</th><th>Status</th><th></th></tr></thead><tbody>';
			$gruppe = null;
			foreach ( $alle as $k => $x ) {
				if ( $x['modul'] !== $m ) {
					continue;
				}
				if ( '' !== $x['gruppe'] && $x['gruppe'] !== $gruppe ) {
					echo '<tr><td colspan="5"><b>' . esc_html( $x['gruppe'] ) . '</b></td></tr>';
				}
				$gruppe = $x['gruppe'];
				$an     = 'intern' === $x['empfaenger'] ? 'Team: ' . ( $x['an'] ?: $team ) : 'Kund:in';
				printf(
					'<tr><td><b>%1$s</b><br><span class="description">%2$s</span></td><td>%3$s%4$s</td><td>%5$s</td><td>%6$s</td><td><a class="button button-small" href="%7$s">Bearbeiten</a></td></tr>',
					esc_html( $x['name'] ),
					esc_html( $x['beschreibung'] ),
					esc_html( $an ),
					$x['kopie'] ? '<br><span class="description">Kopie: ' . esc_html( $x['kopie'] ) . '</span>' : '', // phpcs:ignore
					esc_html( $x['betreff'] ),
					( $x['aktiv'] ? '✓ aktiv' : '<b class="ldm-rot">abgeschaltet</b>' ) . ( $x['geaendert'] ? '<br><span class="description">Text angepasst</span>' : '' ), // phpcs:ignore
					$url( array( 'vorlage' => $k ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				);
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * Formular für eine Vorlage mit WYSIWYG-Editor.
	 *
	 * @param string   $k   Schlüssel.
	 * @param callable $url URL-Helfer.
	 */
	private static function bearbeiten( string $k, callable $url ): void {
		$x = Mail::vorlagen()[ $k ] ?? null;
		if ( ! $x ) {
			echo '<div class="notice notice-error"><p>Diese Vorlage ist nicht (mehr) angemeldet – ist das Modul aktiv?</p></div>';
			return;
		}
		$platz = array_merge( $x['platzhalter'], Mail::standard_erklaerung() );
		echo '<p><a href="' . $url( array( 'modul' => $x['modul'] ) ) . '">← Alle E-Mails von ' . esc_html( $x['modul'] ) . '</a></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<h2>' . esc_html( $x['modul'] . ': ' . $x['name'] ) . '</h2>';
		if ( $x['beschreibung'] ) {
			echo '<p>' . esc_html( $x['beschreibung'] ) . '</p>';
		}
		echo '<div class="ldm-mail-editor">';
		Formular::start( 'ldm_mail_vorlage', array( 'vorlage' => $k ) );
		echo '<table class="form-table" role="presentation">';
		if ( 'intern' === $x['empfaenger'] ) {
			$std = (string) Einstellungen::lesen()['email_benachrichtigung'];
			Formular::zeile( 'An (Team)', Formular::text( 'an', $x['an'], array( 'class' => 'large-text', 'placeholder' => $std ) ), 'Eine oder mehrere Adressen, mit Komma getrennt. Leer = „Benachrichtigungen an“ aus den Einstellungen (' . esc_html( $std ?: 'nicht eingetragen' ) . ').', Formular::id( 'an' ) );
		} else {
			Formular::zeile( 'An', '<i>die Kundin bzw. den Kunden (vom Modul)</i>' );
		}
		Formular::zeile( 'Kopie (BCC) an', Formular::text( 'kopie', $x['kopie'], array( 'class' => 'large-text' ) ), 'Optional, z. B. für die Ablage. Unsichtbar für die übrigen Empfänger.', Formular::id( 'kopie' ) );
		Formular::zeile( 'Betreff', Formular::text( 'betreff', $x['betreff'], array( 'class' => 'large-text' ) ), '', Formular::id( 'betreff' ) );
		echo '<tr><th scope="row">Platzhalter</th><td><div class="ldm-platzhalter" data-editor="' . esc_attr( Formular::id( 'text' ) ) . '">';
		foreach ( $platz as $p => $t ) {
			echo '<button type="button" class="button button-small" data-p="{' . esc_attr( $p ) . '}" title="' . esc_attr( $t ) . '">{' . esc_html( $p ) . '}</button> ';
		}
		echo '<p class="description">Klick fügt den Platzhalter an der Schreibmarke ein – im Betreff oder im Text, je nachdem, wo Sie zuletzt geschrieben haben. Mit der Maus darauf zeigen erklärt ihn.</p></div></td></tr>';
		echo '<tr><th scope="row"><label for="' . esc_attr( Formular::id( 'text' ) ) . '">Text</label></th><td>' . Formular::editor( 'text', $x['text'], 16 ) . '<p class="description">Wie in einem Textprogramm: fett, Listen, Links, Farbe, Überschriften. Unter „Text“ lässt sich das HTML direkt bearbeiten. Logo, Rahmen und Fußzeile kommen automatisch dazu.</p></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		Formular::zeile( 'Versand', Formular::janein( 'aktiv', (bool) $x['aktiv'], 'Diese E-Mail wird verschickt' ), 'Abgeschaltete E-Mails werden nicht versendet, aber im Protokoll vermerkt.' );
		echo '</table>';
		echo '<p class="submit">';
		echo '<button type="submit" class="button button-primary">Speichern</button> ';
		echo '<button type="submit" class="button" name="action" value="ldm_mail_vorschau" formtarget="_blank">Vorschau</button> ';
		echo '<button type="submit" class="button" name="action" value="ldm_mail_vorlage_test">Test an mich senden (' . esc_html( wp_get_current_user()->user_email ) . ')</button>';
		echo '</p><p class="description">Vorschau und Test zeigen den Stand im Editor (auch ungespeichert), Platzhalter erscheinen als [name].</p>';
		echo '</form></div>';
		if ( $x['geaendert'] ) {
			echo '<p>' . Formular::knopf( 'ldm_mail_zuruecksetzen', array( 'vorlage' => $k ), 'Betreff und Text auf den Standard des Moduls zurücksetzen', 'Eigene Änderungen an Betreff und Text verwerfen?' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<details><summary>Standardtext des Moduls ansehen</summary><p><b>' . esc_html( $x['standard']['betreff'] ) . '</b></p><div class="ldm-karte" style="max-width:680px">' . wp_kses_post( $x['standard']['text'] ) . '</div></details>';
		}
	}

	/**
	 * Versandprotokoll.
	 */
	private static function protokoll(): void {
		$suche = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$liste = Mail::protokoll_lesen( 300, $suche );
		$tage  = (int) Einstellungen::lesen()['mail_protokoll_tage'];
		echo '<form method="get" style="margin:12px 0"><input type="hidden" name="page" value="' . esc_attr( self::SEITE ) . '"><input type="hidden" name="reiter" value="protokoll">';
		echo '<input type="search" name="s" value="' . esc_attr( $suche ) . '" placeholder="Empfänger, Betreff, Modul oder Nummer"> <button class="button">Suchen</button></form>';
		echo '<p class="description">Die letzten 300 Einträge. Einträge älter als ' . (int) $tage . ' Tage werden automatisch gelöscht.</p>';
		if ( ! $liste ) {
			echo '<p>Noch keine Einträge.</p>';
			return;
		}
		echo '<table class="widefat striped ldm-tabelle"><thead><tr><th>Zeit</th><th>Modul</th><th>Vorlage</th><th>Bezug</th><th>An</th><th>Betreff</th><th>Ergebnis</th></tr></thead><tbody>';
		foreach ( $liste as $r ) {
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td><code>%3$s</code></td><td>%7$s</td><td>%4$s</td><td>%5$s</td><td>%6$s</td></tr>',
				esc_html( mysql2date( 'd.m.Y H:i', (string) $r['zeit'] ) ),
				esc_html( (string) $r['modul'] ),
				esc_html( (string) $r['vorlage'] ),
				esc_html( (string) $r['an'] ),
				esc_html( (string) $r['betreff'] ),
				(int) $r['ok'] ? '✓ versendet' : '<b class="ldm-rot">nicht versendet</b>' . ( $r['fehler'] ? '<br><span class="description">' . esc_html( (string) $r['fehler'] ) . '</span>' : '' ), // phpcs:ignore
				esc_html( (string) ( $r['bezug'] ?? '' ) )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * Testnachricht.
	 *
	 * @param array<string, mixed> $e Einstellungen.
	 */
	private static function test_formular( array $e ): void {
		echo '<p>Schickt die Vorlage „Testnachricht“ im Rahmen der Suite (Logo, Farbe, Signatur, Fußzeile). So sehen Sie, wie die E-Mails beim Empfänger ankommen.</p>';
		Formular::start( 'ldm_mail_test' );
		echo '<table class="form-table" role="presentation">';
		Formular::zeile( 'An', Formular::text( 'an', (string) ( $e['email_benachrichtigung'] ?: wp_get_current_user()->user_email ), array( 'type' => 'email' ) ), '', Formular::id( 'an' ) );
		echo '</table>';
		submit_button( 'Testnachricht senden' );
		echo '</form>';
	}

	/**
	 * Vorlage speichern.
	 */
	public static function vorlage_speichern(): void {
		Admin::pruefen( 'ldm_einstellungen_bearbeiten', 'ldm_mail_vorlage' );
		$p = Admin::post();
		$k = sanitize_key( (string) ( $p['vorlage'] ?? '' ) );
		Mail::speichern( $k, (string) ( $p['betreff'] ?? '' ), (string) ( $p['text'] ?? '' ), ! empty( $p['aktiv'] ), (string) ( $p['an'] ?? '' ), (string) ( $p['kopie'] ?? '' ) );
		Admin::melden( 'Vorlage gespeichert.' );
		Admin::zurueck( self::SEITE, array( 'vorlage' => $k ) );
	}

	/**
	 * Vorlage zurücksetzen.
	 */
	public static function vorlage_zuruecksetzen(): void {
		Admin::pruefen( 'ldm_einstellungen_bearbeiten', 'ldm_mail_zuruecksetzen' );
		$k = sanitize_key( (string) ( Admin::post()['vorlage'] ?? '' ) );
		Mail::zuruecksetzen( $k );
		Admin::melden( 'Betreff und Text auf den Standard des Moduls zurückgesetzt.' );
		Admin::zurueck( self::SEITE, array( 'vorlage' => $k ) );
	}

	/**
	 * Testnachricht senden.
	 */
	public static function test(): void {
		Admin::pruefen( 'ldm_einstellungen_bearbeiten', 'ldm_mail_test' );
		$an = sanitize_email( (string) ( Admin::post()['an'] ?? '' ) );
		$ok = Mail::senden( 'core_test', $an, array(), array( 'modul' => 'Core' ) );
		Admin::melden( $ok ? 'Testnachricht an ' . esc_html( $an ) . ' versendet.' : 'Die Testnachricht konnte nicht versendet werden – Details im Versandprotokoll.', $ok ? 'success' : 'error' );
		Admin::zurueck( self::SEITE, array( 'reiter' => $ok ? 'test' : 'protokoll' ) );
	}

	/**
	 * Vorschau einer Vorlage im Browser (Stand im Editor oder gespeicherter Stand).
	 */
	public static function vorschau(): void {
		if ( ! current_user_can( 'ldm_einstellungen_bearbeiten' ) ) {
			wp_die( 'Dafür fehlt Ihnen die Berechtigung.', '', array( 'response' => 403 ) );
		}
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			check_admin_referer( 'ldm_mail_vorlage' );
			$p = Admin::post();
			$v = Mail::vorschau( sanitize_key( (string) ( $p['vorlage'] ?? '' ) ), (string) ( $p['betreff'] ?? '' ), (string) ( $p['text'] ?? '' ) );
		} else {
			check_admin_referer( 'ldm_mail_vorschau' );
			$v = Mail::vorschau( sanitize_key( (string) ( $_GET['vorlage'] ?? '' ) ) );
		}
		if ( ! $v ) {
			wp_die( 'Vorlage nicht gefunden.' );
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		echo str_replace( '<body style="', '<body style="padding-top:0;', $v['html'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- im Core erzeugt, Werte maskiert.
		echo '<div style="font:13px Arial,sans-serif;text-align:center;color:#5a6869;padding:0 0 20px">Vorschau · Betreff: <b>' . esc_html( $v['betreff'] ) . '</b></div>';
		exit;
	}

	/**
	 * Vorlage (Stand im Editor) mit Beispielwerten an die eigene Adresse senden.
	 */
	public static function vorlage_test(): void {
		Admin::pruefen( 'ldm_einstellungen_bearbeiten', 'ldm_mail_vorlage' );
		$p  = Admin::post();
		$k  = sanitize_key( (string) ( $p['vorlage'] ?? '' ) );
		$an = wp_get_current_user()->user_email;
		$f  = Mail::vorbereiten( $k, Mail::beispielwerte( $k ), array( 'betreff' => (string) ( $p['betreff'] ?? '' ), 'inhalt' => (string) ( $p['text'] ?? '' ) ) );
		$ok = ! is_wp_error( $f ) && Mail::senden( 'core_test', $an, array(), array( 'modul' => 'Core', 'betreff' => '[Test] ' . $f['betreff'], 'inhalt' => $f['inhalt'], 'bezug' => 'Test ' . $k ) );
		Admin::melden( $ok ? 'Test an ' . esc_html( $an ) . ' versendet (Stand im Editor, noch nicht gespeichert).' : 'Der Test konnte nicht versendet werden – Details im Versandprotokoll.', $ok ? 'success' : 'error' );
		Admin::zurueck( self::SEITE, array( 'vorlage' => $k ) );
	}
}
