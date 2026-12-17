<?php
/**
 * Backend: Ledermair › Oldtimer mit den Reitern Anfragen, Kalender und Einstellungen.
 */

namespace Ledermair\Oldtimer;

defined( 'ABSPATH' ) || exit;

final class Admin {

	public const SLUG = 'ldm-oldtimer';

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menue' ) );
		add_action( 'admin_post_ldm_ot_speichern', array( self::class, 'speichern' ) );
		add_action( 'admin_post_ldm_ot_loeschen', array( self::class, 'loeschen' ) );
		add_action( 'admin_post_ldm_ot_sperre', array( self::class, 'sperre' ) );
		add_action( 'admin_post_ldm_ot_einstellungen', array( self::class, 'einstellungen_speichern' ) );
		add_action( 'admin_head', array( self::class, 'stile' ) );
	}

	public static function menue(): void {
		add_menu_page( 'Oldtimer', 'Oldtimer', Plugin::RECHT, self::SLUG, array( self::class, 'seite_anfragen' ), 'dashicons-car', 27 );
		add_submenu_page( self::SLUG, 'Anfragen – Oldtimer', 'Anfragen', Plugin::RECHT, self::SLUG, array( self::class, 'seite_anfragen' ) );
		add_submenu_page( self::SLUG, 'Kalender – Oldtimer', 'Kalender', Plugin::RECHT, self::SLUG . '-kalender', array( self::class, 'seite_kalender' ) );
		add_submenu_page( self::SLUG, 'Einstellungen – Oldtimer', 'Einstellungen', 'manage_options', self::SLUG . '-einstellungen', array( self::class, 'seite_einstellungen' ) );
	}

	public static function stile(): void {
		if ( 0 !== strpos( (string) ( $_GET['page'] ?? '' ), self::SLUG ) ) {
			return;
		}
		echo '<style>
		.ldm-ot-st{display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:600;background:#eef2f2;color:#1f2a2a;white-space:nowrap}
		.ldm-ot-st-neu{background:#fff4d6;color:#7a5600}.ldm-ot-st-bearbeitung{background:#e6f0ff;color:#1d4ed8}.ldm-ot-st-angebot{background:#ede7ff;color:#5b21b6}
		.ldm-ot-st-gebucht{background:#dcf5e7;color:#0f6b3a}.ldm-ot-st-abgesagt{background:#f1f1f1;color:#777;text-decoration:line-through}.ldm-ot-st-sperre{background:#e5e7eb;color:#374151}
		.ldm-ot-kal{border-collapse:collapse;width:100%;table-layout:fixed;background:#fff}.ldm-ot-kal th{padding:6px;background:#f6f8f8}
		.ldm-ot-kal td{border:1px solid #e3e8e8;vertical-align:top;height:92px;padding:4px;font-size:12px}.ldm-ot-kal td.leer{background:#fafbfb}
		.ldm-ot-kal .tag{font-weight:700;color:#016a6d}.ldm-ot-kal .heute .tag{background:#018184;color:#fff;border-radius:50%;padding:1px 6px}
		.ldm-ot-kal a.e{display:block;margin:3px 0;padding:2px 5px;border-radius:6px;text-decoration:none;line-height:1.35}
		.ldm-ot-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;align-items:start}
		.ldm-ot-box{background:#fff;border:1px solid #dfe6e6;border-radius:12px;padding:14px 16px}
		.ldm-ot-box h2{margin-top:0}.ldm-ot-tab td,.ldm-ot-tab th{padding:6px 8px;vertical-align:top;text-align:left}.ldm-ot-tab th{width:34%;color:#52606d;font-weight:600}
		</style>';
	}

	private static function status( string $s ): string {
		return '<span class="ldm-ot-st ldm-ot-st-' . esc_attr( $s ) . '">' . esc_html( Anfragen::STATUS[ $s ] ?? $s ) . '</span>';
	}

	private static function zurueck( string $seite, array $arg, string $meldung, string $art = 'success' ): void {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $seite, 'ldm_ot_msg' => rawurlencode( $meldung ), 'ldm_ot_art' => $art ), $arg ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function meldung(): void {
		if ( empty( $_GET['ldm_ot_msg'] ) ) {
			return;
		}
		$art = 'error' === ( $_GET['ldm_ot_art'] ?? '' ) ? 'error' : ( 'warning' === ( $_GET['ldm_ot_art'] ?? '' ) ? 'warning' : 'success' );
		echo '<div class="notice notice-' . esc_attr( $art ) . ' is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['ldm_ot_msg'] ) ) ) . '</p></div>';
	}

	private static function hinweis_einrichtung(): void {
		if ( Einstellungen::fahrzeuge() ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><b>Noch kein Oldtimer buchbar.</b> Unter <a href="' . esc_url( admin_url( 'admin.php?page=ldm-bustypen' ) ) . '">Ledermair › Bustypen</a> beim Steyr-Bus und beim Chrysler unter „In Modulen wählbar“ <b>Oldtimer</b> anhaken und unter „Preise“ Pauschale, enthaltene Stunden und km, Preis pro km und pro Einsatzstunde eintragen. Übersicht: <a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-einstellungen' ) ) . '">Einstellungen</a>.</p></div>';
	}

	/* ---------------- Anfragen ---------------- */

	public static function seite_anfragen(): void {
		if ( ! current_user_can( Plugin::RECHT ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		if ( ! empty( $_GET['anfrage'] ) ) {
			self::detail( (int) $_GET['anfrage'] );
			return;
		}
		$f = array(
			'status'     => sanitize_key( (string) ( $_GET['status'] ?? '' ) ),
			'bustyp'     => sanitize_key( (string) ( $_GET['bustyp'] ?? '' ) ),
			'suche'      => sanitize_text_field( wp_unslash( (string) ( $_GET['s'] ?? '' ) ) ),
			'von'        => empty( $_GET['alle'] ) ? wp_date( 'Y-m-d' ) : '',
			'nach_datum' => empty( $_GET['alle'] ),
		);
		$liste = Anfragen::liste( $f );
		$fz    = Einstellungen::fahrzeuge( false );
		echo '<div class="wrap"><h1 class="wp-heading-inline">Oldtimer – Anfragen</h1><hr class="wp-header-end">';
		self::meldung();
		self::hinweis_einrichtung();
		echo '<form method="get" style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		echo '<select name="status"><option value="">Alle Status</option>';
		foreach ( Anfragen::STATUS as $k => $t ) {
			if ( 'sperre' !== $k ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $f['status'], $k, false ) . '>' . esc_html( $t ) . '</option>';
			}
		}
		echo '</select><select name="bustyp"><option value="">Alle Oldtimer</option>';
		foreach ( $fz as $b ) {
			echo '<option value="' . esc_attr( $b['id'] ) . '"' . selected( $f['bustyp'], $b['id'], false ) . '>' . esc_html( $b['name'] ) . '</option>';
		}
		echo '</select><label><input type="checkbox" name="alle" value="1"' . checked( ! empty( $_GET['alle'] ), true, false ) . '> auch vergangene</label>';
		echo '<input type="search" name="s" value="' . esc_attr( $f['suche'] ) . '" placeholder="Nr., Name, E-Mail"><button class="button">Filtern</button></form>';
		echo '<table class="widefat striped"><thead><tr><th>Termin</th><th>Oldtimer</th><th>Kunde</th><th>Anlass</th><th>Richtpreis</th><th>Status</th><th>Nr. / eingegangen</th></tr></thead><tbody>';
		if ( ! $liste ) {
			echo '<tr><td colspan="7">Keine Anfragen' . ( empty( $_GET['alle'] ) ? ' für kommende Termine' : '' ) . '.</td></tr>';
		}
		foreach ( $liste as $a ) {
			$link = admin_url( 'admin.php?page=' . self::SLUG . '&anfrage=' . $a['id'] );
			echo '<tr><td><a href="' . esc_url( $link ) . '"><b>' . esc_html( Mails::termin( $a ) ) . '</b></a></td><td>' . esc_html( Einstellungen::name( $a['bustyp'] ) ) . '</td>';
			echo '<td>' . esc_html( $a['name'] ) . ( $a['firma'] ? '<br><span class="description">' . esc_html( $a['firma'] ) . '</span>' : '' ) . '</td><td>' . esc_html( $a['anlass'] ) . '</td>';
			echo '<td>' . esc_html( Einstellungen::euro( (float) $a['preis_brutto'] ) ) . '</td><td>' . self::status( $a['status'] ) . '</td><td>' . esc_html( $a['nr'] ) . '<br><span class="description">' . esc_html( mysql2date( 'd.m.Y H:i', $a['erstellt'] ) ) . '</span></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function detail( int $id ): void {
		$a = Anfragen::hole( $id );
		if ( ! $a ) {
			echo '<div class="wrap"><p>Diese Anfrage gibt es nicht.</p></div>';
			return;
		}
		$r = (array) $a['rechnung'];
		$o = $a['orte'];
		echo '<div class="wrap"><h1>' . esc_html( ( $a['nr'] ?: 'Sperrzeit' ) . ' – ' . Einstellungen::name( $a['bustyp'] ) ) . ' ' . self::status( $a['status'] ) . '</h1>';
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">← alle Anfragen</a> · <a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-kalender&monat=' . substr( $a['datum'], 0, 7 ) ) ) . '">im Kalender</a></p>';
		self::meldung();
		echo '<div class="ldm-ot-grid"><div class="ldm-ot-box"><h2>Angaben</h2><table class="ldm-ot-tab">';
		$zeilen = array(
			'Termin'      => Mails::termin( $a ),
			'Reserviert'  => mysql2date( 'd.m. H:i', $a['block_von'] ) . ' – ' . mysql2date( 'd.m. H:i', $a['block_bis'] ) . ' (inkl. An-/Rückfahrt und Puffer)',
			'Anlass'      => $a['anlass'],
			'Personen'    => (string) $a['personen'],
			'Name'        => $a['name'],
			'Firma / Paar' => $a['firma'],
			'E-Mail'      => $a['email'],
			'Telefon'     => $a['telefon'],
			'Nachricht'   => $a['nachricht'],
		);
		foreach ( $zeilen as $k => $v ) {
			if ( '' === (string) $v ) {
				continue;
			}
			$v = esc_html( (string) $v );
			if ( 'E-Mail' === $k ) {
				$v = '<a href="mailto:' . esc_attr( $a['email'] ) . '">' . $v . '</a>';
			} elseif ( 'Telefon' === $k ) {
				$v = '<a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $a['telefon'] ) ) . '">' . $v . '</a>';
			}
			echo '<tr><th>' . esc_html( $k ) . '</th><td>' . nl2br( $v ) . '</td></tr>';
		}
		if ( $o ) {
			$st = array( 'Abholung: ' . ( $o['abholort']['label'] ?? '' ) );
			foreach ( (array) ( $o['stationen'] ?? array() ) as $s ) {
				$st[] = 'Station: ' . $s['label'];
			}
			$st[] = 'Ende: ' . ( $o['ziel']['label'] ?? '' );
			echo '<tr><th>Strecke</th><td>' . nl2br( esc_html( implode( "\n", $st ) ) ) . '</td></tr>';
		}
		echo '</table></div>';

		if ( $r ) {
			echo '<div class="ldm-ot-box"><h2>Richtpreis und Rechenweg</h2><table class="ldm-ot-tab">';
			foreach ( (array) ( $r['zeilen'] ?? array() ) as $z ) {
				echo '<tr><td>' . esc_html( $z['text'] ) . '</td><td style="text-align:right">' . esc_html( null === $z['betrag'] ? 'im Angebot' : Einstellungen::euro( (float) $z['betrag'] ) ) . '</td></tr>';
			}
			echo '<tr><td><b>Richtpreis inkl. USt.</b></td><td style="text-align:right"><b>' . esc_html( Einstellungen::euro( (float) $a['preis_brutto'] ) ) . '</b></td></tr></table>';
			echo '<p class="description">' . esc_html(
				sprintf(
					'%s km gerechnet (%s; gesamt %s km, beim Kunden %s km) · %d min Einsatz (Anfahrt %d, Heimfahrt %d) · inkl. %d h / %d km · €/km %s, €/h %s (Core) · Pauschale netto %s · USt. %s %% · Puffer %d min',
					$a['km'],
					'abholort' === ( $r['zaehlung'] ?? '' ) ? 'ab Abholort' : 'ab/bis Betriebshof',
					$r['km_gesamt'] ?? '',
					$r['km_kunde'] ?? '',
					$a['minuten'],
					$r['anfahrt'] ?? 0,
					$r['heimfahrt'] ?? 0,
					$r['inkl_stunden'] ?? 0,
					$r['inkl_km'] ?? 0,
					number_format( (float) ( $r['satz_km'] ?? 0 ), 2, ',', '.' ),
					number_format( (float) ( $r['satz_std'] ?? 0 ), 2, ',', '.' ),
					Einstellungen::euro( (float) ( $r['pauschale_netto'] ?? 0 ) ),
					$r['ust'] ?? '',
					$r['puffer'] ?? 0
				)
			) . '</p></div>';
		}

		echo '<div class="ldm-ot-box"><h2>Bearbeiten</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ldm_ot_speichern_' . $id );
		echo '<input type="hidden" name="action" value="ldm_ot_speichern"><input type="hidden" name="id" value="' . (int) $id . '"><table class="form-table" role="presentation">';
		echo '<tr><th><label for="ot-status">Status</label></th><td><select id="ot-status" name="status">';
		foreach ( Anfragen::STATUS as $k => $t ) {
			if ( ( 'sperre' === $k ) !== ( 'sperre' === $a['status'] ) ) {
				continue;
			}
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $a['status'], $k, false ) . '>' . esc_html( $t ) . '</option>';
		}
		echo '</select><p class="description">„Abgesagt“ gibt den Termin wieder frei. Alle anderen Status halten ihn reserviert.</p></td></tr>';
		echo '<tr><th><label for="ot-datum">Tag</label></th><td><input type="date" id="ot-datum" name="datum" value="' . esc_attr( $a['datum'] ) . '"> <input type="time" name="beginn" value="' . esc_attr( $a['beginn'] ) . '" aria-label="Beginn"> – <input type="time" name="ende" value="' . esc_attr( $a['ende'] ) . '" aria-label="Ende"><p class="description">Bei einer Änderung wird das reservierte Zeitfenster mit derselben An- und Rückfahrtszeit neu gesetzt.</p></td></tr>';
		if ( 'sperre' !== $a['status'] ) {
			echo '<tr><th><label for="ot-preis">Preis inkl. USt.</label></th><td><input type="number" step="0.01" min="0" id="ot-preis" name="preis_brutto" value="' . esc_attr( $a['preis_brutto'] ) . '"> €<p class="description">z. B. der Preis aus dem Angebot – erscheint in der Bestätigung.</p></td></tr>';
		}
		// ab 1.4.0: Stornierung einer gebuchten Fahrt mit Stornogebühr laut Stornobedingungen
		if ( 'gebucht' === $a['status'] && function_exists( 'ldm_storno_berechnen' ) ) {
			$c = ldm_storno_berechnen( (float) $a['preis_brutto'], (string) $a['datum'], array( 'profil' => (string) Einstellungen::wert( 'storno_profil' ), 'personen' => 0 ) );
			echo '<tr class="ldm-ot-storno-zeile"><th>Bei Absage</th><td><p class="description">Nur wenn Sie oben „Abgesagt“ wählen: </p>';
			echo '<label><input type="radio" name="storno_grund" value="kunde" checked> Absage durch den Kunden – Stornogebühr laut ' . esc_html( $c['name'] ) . ': ' . esc_html( $c['text'] ) . '</label><br>';
			echo '<label><input type="radio" name="storno_grund" value="ledermair"> Absage durch uns (Ledermair) – keine Kosten für den Kunden</label><br>';
			echo '<label>Stornogebühr <input type="number" step="0.01" min="0" name="storno_gebuehr" value="' . esc_attr( number_format( (float) $c['gebuehr'], 2, '.', '' ) ) . '" style="width:110px"> € (inkl. USt., änderbar)</label><br>';
			echo '<label><input type="checkbox" name="storno_senden" value="1" checked> Stornierung per E-Mail an ' . esc_html( $a['email'] ) . ' senden (Vorlage „Gebuchte Fahrt storniert“)</label></td></tr>';
		}
		if ( 'abgesagt' === $a['status'] && ( (float) ( $a['storno_gebuehr'] ?? 0 ) > 0 || '' !== (string) ( $a['storno_text'] ?? '' ) ) ) {
			echo '<tr><th>Stornierung</th><td>Stornogebühr <b>' . esc_html( Einstellungen::euro( (float) $a['storno_gebuehr'] ) ) . '</b>' . ( '' !== (string) $a['storno_text'] ? '<br><span class="description">' . esc_html( (string) $a['storno_text'] ) . '</span>' : '' ) . '</td></tr>';
		}
		echo '<tr><th><label for="ot-notiz">Interne Notiz</label></th><td><textarea id="ot-notiz" name="notiz" rows="4" class="large-text">' . esc_textarea( (string) $a['notiz'] ) . '</textarea></td></tr>';
		if ( 'sperre' !== $a['status'] ) {
			echo '<tr><th>E-Mail</th><td><label><input type="checkbox" name="bestaetigen" value="1"> Bestätigung „Buchung bestätigt“ an ' . esc_html( $a['email'] ) . ' senden (nur bei Status „Gebucht“)</label></td></tr>';
		}
		echo '<tr><th>Überschneidung</th><td><label><input type="checkbox" name="trotzdem" value="1"> trotzdem speichern, auch wenn sich der Termin mit einem anderen überschneidet</label></td></tr>';
		echo '</table>';
		submit_button( 'Speichern' );
		echo '</form>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'Wirklich endgültig löschen? Besser: Status „Abgesagt“.\');">';
			wp_nonce_field( 'ldm_ot_loeschen_' . $id );
			echo '<input type="hidden" name="action" value="ldm_ot_loeschen"><input type="hidden" name="id" value="' . (int) $id . '"><button class="button-link-delete" style="background:none;border:0;cursor:pointer;padding:0">Endgültig löschen</button></form>';
		}
		echo '</div></div></div>';
	}

	public static function speichern(): void {
		$id = (int) ( $_POST['id'] ?? 0 );
		if ( ! current_user_can( Plugin::RECHT ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'ldm_ot_speichern_' . $id );
		$a = Anfragen::hole( $id );
		if ( ! $a ) {
			wp_die( 'Unbekannte Anfrage.' );
		}
		$ziel   = array( 'anfrage' => $id );
		$status = sanitize_key( (string) ( $_POST['status'] ?? $a['status'] ) );
		if ( ! isset( Anfragen::STATUS[ $status ] ) || ( ( 'sperre' === $status ) !== ( 'sperre' === $a['status'] ) ) ) {
			$status = $a['status'];
		}
		$d = array(
			'status' => $status,
			'notiz'  => sanitize_textarea_field( wp_unslash( (string) ( $_POST['notiz'] ?? '' ) ) ),
		);
		if ( isset( $_POST['preis_brutto'] ) ) {
			$d['preis_brutto'] = max( 0, round( (float) str_replace( ',', '.', (string) $_POST['preis_brutto'] ), 2 ) );
		}
		$datum  = sanitize_text_field( (string) ( $_POST['datum'] ?? $a['datum'] ) );
		$beginn = sanitize_text_field( (string) ( $_POST['beginn'] ?? $a['beginn'] ) );
		$ende   = sanitize_text_field( (string) ( $_POST['ende'] ?? $a['ende'] ) );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $datum ) || ! preg_match( '/^\d{2}:\d{2}$/', $beginn ) || ! preg_match( '/^\d{2}:\d{2}$/', $ende ) ) {
			self::zurueck( self::SLUG, $ziel, 'Bitte Tag und Uhrzeiten vollständig angeben.', 'error' );
		}
		if ( $datum !== $a['datum'] || $beginn !== $a['beginn'] || $ende !== $a['ende'] ) {
			$r   = (array) $a['rechnung'];
			$min = static fn( string $z ) => (int) substr( $z, 0, 2 ) * 60 + (int) substr( $z, 3, 2 );
			$b   = $min( $beginn );
			$z   = $min( $ende );
			if ( $z <= $b ) {
				$z += 1440;
			}
			$vor  = 'sperre' === $a['status'] ? 0 : (int) ( $r['anfahrt'] ?? 0 ) + (int) ( $r['puffer'] ?? 0 );
			$nach = 'sperre' === $a['status'] ? 0 : (int) ( $r['heimfahrt'] ?? 0 ) + (int) ( $r['puffer'] ?? 0 );
			$tag0 = strtotime( $datum . ' 00:00:00 UTC' );
			$d   += array(
				'datum'     => $datum,
				'beginn'    => $beginn,
				'ende'      => $ende,
				'block_von' => gmdate( 'Y-m-d H:i:s', $tag0 + ( $b - $vor ) * 60 ),
				'block_bis' => gmdate( 'Y-m-d H:i:s', $tag0 + ( $z + $nach ) * 60 ),
			);
		}
		$von = $d['block_von'] ?? $a['block_von'];
		$bis = $d['block_bis'] ?? $a['block_bis'];
		if ( 'abgesagt' !== $status && empty( $_POST['trotzdem'] ) && ( isset( $d['block_von'] ) || 'abgesagt' === $a['status'] ) ) {
			$fz = Einstellungen::fahrzeuge( false );
			$k  = Anfragen::konflikt( $a['bustyp'], $von, $bis, (int) ( $fz[ $a['bustyp'] ]['kapazitaet'] ?? 1 ), $id );
			if ( $k ) {
				self::zurueck( self::SLUG, $ziel, 'Nicht gespeichert: ' . Anfragen::belegt_text( $k ) . ' Zum Speichern „trotzdem speichern“ anhaken.', 'error' );
			}
		}
		$storno = 'abgesagt' === $status && 'gebucht' === $a['status'] && isset( $_POST['storno_grund'] );
		if ( $storno ) { // ab 1.4.0
			$kunde                = 'kunde' === $_POST['storno_grund'];
			$d['storno_gebuehr']  = $kunde ? max( 0, min( (float) $a['preis_brutto'], round( (float) str_replace( ',', '.', (string) ( $_POST['storno_gebuehr'] ?? 0 ) ), 2 ) ) ) : 0;
			$c                    = $kunde && function_exists( 'ldm_storno_berechnen' ) ? ldm_storno_berechnen( (float) $a['preis_brutto'], (string) $a['datum'], array( 'profil' => (string) Einstellungen::wert( 'storno_profil' ) ) ) : null;
			$d['storno_text']     = $kunde ? mb_substr( ( $c ? $c['name'] . ': ' . $c['text'] : '' ) . ( $c && abs( $c['gebuehr'] - $d['storno_gebuehr'] ) > 0.004 ? ' – angepasst auf ' . Einstellungen::euro( $d['storno_gebuehr'] ) : '' ), 0, 300 ) : 'Absage durch Ledermair';
		}
		Anfragen::aendern( $id, $d );
		$text = 'Gespeichert.';
		if ( $storno ) {
			$text .= ' Storniert' . ( $d['storno_gebuehr'] > 0 ? ' – Stornogebühr ' . Einstellungen::euro( $d['storno_gebuehr'] ) . ' (Rechnung bitte gesondert stellen).' : ' – ohne Kosten für den Kunden.' );
			if ( ! empty( $_POST['storno_senden'] ) ) {
				$text .= Mails::storniert( Anfragen::hole( $id ) ) ? ' Die Stornierung ist an ' . $a['email'] . ' unterwegs.' : ' Die E-Mail konnte nicht gesendet werden (siehe Ledermair › E-Mail › Protokoll).';
			}
		}
		if ( ! empty( $_POST['bestaetigen'] ) ) {
			if ( 'gebucht' === $status ) {
				$text .= Mails::bestaetigung( Anfragen::hole( $id ) ) ? ' Die Bestätigung ist an ' . $a['email'] . ' unterwegs.' : ' Die Bestätigung konnte nicht gesendet werden (siehe Ledermair › E-Mail › Protokoll).';
			} else {
				$text .= ' Keine Bestätigung gesendet – dafür muss der Status „Gebucht“ sein.';
			}
		}
		self::zurueck( self::SLUG, $ziel, $text );
	}

	public static function loeschen(): void {
		$id = (int) ( $_POST['id'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'ldm_ot_loeschen_' . $id );
		$a = Anfragen::hole( $id );
		Anfragen::loeschen( $id );
		self::zurueck( $a && 'sperre' === $a['status'] ? self::SLUG . '-kalender' : self::SLUG, array(), 'Gelöscht.' );
	}

	/* ---------------- Kalender ---------------- */

	public static function seite_kalender(): void {
		if ( ! current_user_can( Plugin::RECHT ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		$monat = preg_match( '/^\d{4}-\d{2}$/', (string) ( $_GET['monat'] ?? '' ) ) ? (string) $_GET['monat'] : wp_date( 'Y-m' );
		$erst  = strtotime( $monat . '-01 12:00:00 UTC' );
		$tage  = (int) gmdate( 't', $erst );
		$liste = Anfragen::liste( array( 'von' => $monat . '-01', 'bis' => $monat . '-' . $tage, 'mit_sperren' => true, 'nach_datum' => true ) );
		$je    = array();
		foreach ( $liste as $a ) {
			if ( 'abgesagt' !== $a['status'] ) {
				$je[ $a['datum'] ][] = $a;
			}
		}
		$fz     = Einstellungen::fahrzeuge( false );
		$farben = array( '#018184', '#b45309', '#7c3aed', '#be123c', '#0369a1' );
		$farbe  = array();
		$i      = 0;
		foreach ( $fz as $b ) {
			$farbe[ $b['id'] ] = $farben[ $i++ % count( $farben ) ];
		}
		$monate = array( '', 'Jänner', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' );
		$vor    = gmdate( 'Y-m', strtotime( $monat . '-15 12:00:00 UTC -1 month' ) );
		$nach   = gmdate( 'Y-m', strtotime( $monat . '-15 12:00:00 UTC +1 month' ) );
		$basis  = admin_url( 'admin.php?page=' . self::SLUG . '-kalender&monat=' );
		echo '<div class="wrap"><h1>Oldtimer – Kalender</h1>';
		self::meldung();
		self::hinweis_einrichtung();
		echo '<p style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><a class="button" href="' . esc_url( $basis . $vor ) . '">‹</a> <b style="font-size:16px">' . esc_html( $monate[ (int) gmdate( 'n', $erst ) ] . ' ' . gmdate( 'Y', $erst ) ) . '</b> <a class="button" href="' . esc_url( $basis . $nach ) . '">›</a> <a href="' . esc_url( $basis . wp_date( 'Y-m' ) ) . '">heute</a>';
		foreach ( $fz as $b ) {
			echo ' <span style="display:inline-flex;align-items:center;gap:4px"><span style="width:12px;height:12px;border-radius:3px;background:' . esc_attr( $farbe[ $b['id'] ] ) . '"></span>' . esc_html( $b['name'] ) . '</span>';
		}
		echo '</p><table class="ldm-ot-kal"><thead><tr>';
		foreach ( array( 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So' ) as $t ) {
			echo '<th>' . esc_html( $t ) . '</th>';
		}
		echo '</tr></thead><tbody><tr>';
		$versatz = (int) gmdate( 'N', $erst ) - 1;
		for ( $x = 0; $x < $versatz; $x++ ) {
			echo '<td class="leer"></td>';
		}
		$heute = wp_date( 'Y-m-d' );
		for ( $d = 1; $d <= $tage; $d++ ) {
			$tag = $monat . '-' . sprintf( '%02d', $d );
			echo '<td' . ( $tag === $heute ? ' class="heute"' : '' ) . '><span class="tag">' . $d . '</span>';
			foreach ( $je[ $tag ] ?? array() as $a ) {
				$f    = $farbe[ $a['bustyp'] ] ?? '#555';
				$titel = 'sperre' === $a['status'] ? 'Sperre: ' . $a['name'] : $a['name'] . ' · ' . $a['anlass'];
				echo '<a class="e" style="background:' . esc_attr( $f ) . '1a;border-left:3px solid ' . esc_attr( $f ) . ';color:#1f2a2a' . ( 'sperre' === $a['status'] ? ';background-image:repeating-linear-gradient(135deg,transparent,transparent 4px,#0000000d 4px,#0000000d 8px)' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&anfrage=' . $a['id'] ) ) . '" title="' . esc_attr( Einstellungen::name( $a['bustyp'] ) . ' · ' . ( Anfragen::STATUS[ $a['status'] ] ?? '' ) ) . '"><b>' . esc_html( $a['beginn'] . '–' . $a['ende'] ) . '</b> ' . esc_html( $titel ) . '<br>' . self::status( $a['status'] ) . '</a>';
			}
			echo '</td>';
			if ( 0 === ( $versatz + $d ) % 7 && $d < $tage ) {
				echo '</tr><tr>';
			}
		}
		$rest = ( 7 - ( $versatz + $tage ) % 7 ) % 7;
		for ( $x = 0; $x < $rest; $x++ ) {
			echo '<td class="leer"></td>';
		}
		echo '</tr></tbody></table>';

		echo '<div class="ldm-ot-box" style="max-width:720px;margin-top:16px"><h2>Sperrzeit eintragen</h2><p class="description">Für Zeiten, in denen ein Oldtimer nicht verfügbar ist (Wartung, Einsatz in der Reisebuchung, telefonische Buchung …). Erscheint auf der Website als „reserviert“.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ldm_ot_sperre' );
		echo '<input type="hidden" name="action" value="ldm_ot_sperre"><p style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><select name="bustyp" required aria-label="Oldtimer">';
		foreach ( $fz as $b ) {
			echo '<option value="' . esc_attr( $b['id'] ) . '">' . esc_html( $b['name'] ) . '</option>';
		}
		echo '</select><input type="date" name="datum" required aria-label="von Tag"> <input type="time" name="beginn" value="00:00" required aria-label="von Uhrzeit"> bis <input type="date" name="datum_bis" aria-label="bis Tag (leer = gleicher Tag)"> <input type="time" name="ende" value="23:59" required aria-label="bis Uhrzeit"></p>';
		echo '<p><input type="text" name="grund" class="regular-text" placeholder="Grund, z. B. Pickerl-Überprüfung" required aria-label="Grund"> ';
		submit_button( 'Sperrzeit eintragen', 'secondary', 'submit', false );
		echo '</p></form></div></div>';
	}

	public static function sperre(): void {
		if ( ! current_user_can( Plugin::RECHT ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'ldm_ot_sperre' );
		$bt     = sanitize_key( (string) ( $_POST['bustyp'] ?? '' ) );
		$datum  = sanitize_text_field( (string) ( $_POST['datum'] ?? '' ) );
		$bis_d  = sanitize_text_field( (string) ( $_POST['datum_bis'] ?? '' ) ) ?: $datum;
		$beginn = sanitize_text_field( (string) ( $_POST['beginn'] ?? '00:00' ) );
		$ende   = sanitize_text_field( (string) ( $_POST['ende'] ?? '23:59' ) );
		$monat  = array( 'monat' => substr( $datum, 0, 7 ) );
		if ( ! isset( Einstellungen::fahrzeuge( false )[ $bt ] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $datum ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $bis_d ) || ! preg_match( '/^\d{2}:\d{2}$/', $beginn ) || ! preg_match( '/^\d{2}:\d{2}$/', $ende ) ) {
			self::zurueck( self::SLUG . '-kalender', $monat, 'Bitte Oldtimer, Tag und Uhrzeiten angeben.', 'error' );
		}
		$von = $datum . ' ' . $beginn . ':00';
		$bis = $bis_d . ' ' . $ende . ':00';
		if ( $bis <= $von ) {
			self::zurueck( self::SLUG . '-kalender', $monat, 'Das Ende muss nach dem Beginn liegen.', 'error' );
		}
		$r = Anfragen::anlegen( array( 'status' => 'sperre', 'bustyp' => $bt, 'datum' => $datum, 'beginn' => $beginn, 'ende' => $ende, 'block_von' => $von, 'block_bis' => $bis, 'name' => sanitize_text_field( wp_unslash( (string) ( $_POST['grund'] ?? '' ) ) ) ), 1 );
		if ( is_wp_error( $r ) ) {
			self::zurueck( self::SLUG . '-kalender', $monat, $r->get_error_message(), 'error' );
		}
		$ueber = Anfragen::blockend( $bt, $von, $bis, (int) $r['id'] );
		self::zurueck( self::SLUG . '-kalender', $monat, 'Sperrzeit eingetragen.' . ( $ueber ? ' Achtung: Sie überschneidet sich mit ' . implode( ', ', array_filter( array_column( $ueber, 'nr' ) ) ) . '.' : '' ), $ueber ? 'warning' : 'success' );
	}

	/* ---------------- Einstellungen ---------------- */

	public static function seite_einstellungen(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		$s   = Einstellungen::alle();
		$fz  = Einstellungen::fahrzeuge( false, true );
		$ust = Einstellungen::ust();
		echo '<div class="wrap"><h1>Oldtimer – Einstellungen</h1>';
		self::meldung();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ldm_ot_einstellungen' );
		echo '<input type="hidden" name="action" value="ldm_ot_einstellungen">';
		echo '<h2>Oldtimer und Pauschalen</h2><p class="description">Alle Preise stehen im Core unter <a href="' . esc_url( admin_url( 'admin.php?page=ldm-bustypen' ) ) . '">Ledermair › Bustypen</a>: beim Oldtimer „Oldtimer“ unter „In Modulen wählbar“ anhaken und unter „Preise“ <b>Pauschale</b>, <b>in der Pauschale enthalten</b> (Stunden, km), <b>Preis pro km</b> und <b>Preis pro Einsatzstunde</b> eintragen, unter „Verwendung“ den <b>Einsatzzeitraum</b> (z. B. 15.04. bis 31.10.). Hier nur zur Übersicht.</p>';
		echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>Oldtimer</th><th>Plätze</th><th>Pauschale</th><th>enthalten</th><th>Mehr-km</th><th>Mehrstunde</th><th>Saison</th><th>Fahrzeuge</th><th>Online buchbar</th></tr></thead><tbody>';
		if ( ! $fz ) {
			echo '<tr><td colspan="9">Noch kein Bustyp mit dem Häkchen „Oldtimer“.</td></tr>';
		}
		$geld = static fn( float $z, int $st = 2 ) => '€ ' . number_format( $z, $st, ',', '.' );
		foreach ( $fz as $b ) {
			$fehlt = array();
			if ( empty( $b['aktiv'] ) ) {
				$fehlt[] = 'im Core inaktiv';
			}
			if ( $b['pauschale'] <= 0 ) {
				$fehlt[] = 'Pauschale fehlt';
			}
			if ( (int) $b['pauschale_stunden'] <= 0 ) {
				$fehlt[] = 'enthaltene Stunden fehlen';
			}
			echo '<tr><td><a href="' . esc_url( Einstellungen::core_link( $b['id'] ) ) . '"><b>' . esc_html( $b['name'] ) . '</b></a><br><code>' . esc_html( $b['id'] ) . '</code></td><td>' . (int) $b['sitze'] . '</td>';
			echo '<td>' . esc_html( $geld( (float) $b['pauschale'] ) ) . ' netto<br><span class="description">' . esc_html( Einstellungen::euro( Einstellungen::brutto( (float) $b['pauschale'] ) ) ) . ' inkl. ' . esc_html( (string) $ust ) . ' % USt.</span></td>';
			echo '<td>' . (int) $b['pauschale_stunden'] . ' h · ' . (int) $b['pauschale_km'] . ' km</td>';
			echo '<td>' . esc_html( $geld( (float) $b['preis_km'] ) ) . ' / km</td><td>' . ( (float) $b['preis_stunde'] > 0 ? esc_html( $geld( (float) $b['preis_stunde'] ) ) : '<span style="color:#b32d2e">fehlt – Mehrstunden „im Angebot“</span>' ) . '</td>';
			echo '<td>' . esc_html( Einstellungen::saison_text( $b, true ) ?: 'ganzjährig' ) . '</td>';
			echo '<td>' . (int) $b['anzahl_fahrzeuge'] . ' <span class="description">(gleichzeitig: ' . (int) $b['kapazitaet'] . ')</span></td>';
			echo '<td>' . ( $b['buchbar'] ? '<span style="color:#007017">✓ ja</span>' : '<span style="color:#b32d2e">nein – ' . esc_html( implode( ', ', $fehlt ) ) . '</span>' ) . ' <a href="' . esc_url( Einstellungen::core_link( $b['id'] ) ) . '">im Core bearbeiten</a></td></tr>';
		}
		echo '</tbody></table>';
		$zahl = static function ( string $k, string $label, string $hilfe = '', int $max = 999 ) use ( $s ) {
			echo '<tr><th><label for="ot-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td><input type="number" min="0" max="' . (int) $max . '" id="ot-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $s[ $k ] ) . '" class="small-text">' . ( $hilfe ? '<p class="description">' . esc_html( $hilfe ) . '</p>' : '' ) . '</td></tr>';
		};
		echo '<h2>Berechnung</h2><table class="form-table" role="presentation">';
		echo '<tr><th>Kilometer und Zeit zählen</th><td><label><input type="radio" name="zaehlung" value="betriebshof"' . checked( $s['zaehlung'], 'betriebshof', false ) . '> ab/bis Betriebshof (inkl. An- und Rückfahrt)</label><br><label><input type="radio" name="zaehlung" value="abholort"' . checked( $s['zaehlung'], 'abholort', false ) . '> erst ab dem Abholort bis zum Ende der Fahrt</label></td></tr>';
		echo '</table><h2>Kalender</h2><table class="form-table" role="presentation">';
		$zahl( 'puffer', 'Puffer (Minuten)', 'Vor der Abfahrt am Betriebshof und nach der Rückkehr (Putzen, Tanken, Verspätung). Zählt zur reservierten Zeit.', 480 );
		$zahl( 'vorlauf', 'Vorlauf (Tage)', 'Online anfragen frühestens so viele Tage im Voraus.', 90 );
		$zahl( 'monate', 'Buchbar bis (Monate)', '', 36 );
		$zahl( 'max_stationen', 'Stationen dazwischen (höchstens)', '', 10 );
		echo '<tr><th><label for="ot-raster">Tagesansicht</label></th><td><select id="ot-raster" name="raster">';
		foreach ( array( 15, 30, 60 ) as $t ) {
			echo '<option value="' . (int) $t . '"' . selected( (int) $s['raster'], $t, false ) . '>' . (int) $t . '-Minuten-Raster</option>';
		}
		echo '</select> von <input type="number" min="0" max="23" name="tag_von" value="' . (int) $s['tag_von'] . '" class="small-text" aria-label="Tagesansicht ab Uhr"> bis <input type="number" min="1" max="24" name="tag_bis" value="' . (int) $s['tag_bis'] . '" class="small-text" aria-label="Tagesansicht bis Uhr"> Uhr<p class="description">Nach der Wahl eines Tages sehen Kunden den Tag in diesem Raster, sehen freie und reservierte Zeiten und tippen Beginn und Ende an.</p></td></tr></table><h2>Formular</h2><table class="form-table" role="presentation">';
		echo '<tr><th><label for="ot-anlaesse">Anlässe</label></th><td><textarea id="ot-anlaesse" name="anlaesse" rows="6" class="large-text">' . esc_textarea( (string) $s['anlaesse'] ) . '</textarea><p class="description">Einer pro Zeile.</p></td></tr>';
		if ( function_exists( 'ldm_stornobedingungen' ) ) { // ab 1.4.0
			echo '<tr><th><label for="ot-storno">Stornobedingungen</label></th><td><select id="ot-storno" name="storno_profil">';
			foreach ( ldm_stornobedingungen() as $k => $b ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $s['storno_profil'] ?? 'mietbus', $k, false ) . '>' . esc_html( $b['name'] ) . '</option>';
			}
			echo '</select><p class="description">Steht im Anfrageformular und in den E-Mails; damit wird bei der Absage einer gebuchten Fahrt die Stornogebühr berechnet. Gepflegt unter <a href="' . esc_url( admin_url( 'admin.php?page=ldm-storno' ) ) . '">Ledermair › Stornobedingungen</a>.</p></td></tr>';
		}
		echo '<tr><th><label for="ot-hinweis">Hinweis unter dem Preis</label></th><td><textarea id="ot-hinweis" name="hinweis" rows="3" class="large-text">' . esc_textarea( (string) $s['hinweis'] ) . '</textarea></td></tr>';
		echo '</table>';
		submit_button( 'Einstellungen speichern' );
		echo '</form><p class="description">E-Mail-Texte: <a href="' . esc_url( function_exists( 'ldm_mail_vorlagen_url' ) ? ldm_mail_vorlagen_url( Mails::MODUL ) : admin_url( 'admin.php?page=ldm-email' ) ) . '">Ledermair › E-Mail</a> · Shortcode für die Website: <code>[ledermair_oldtimer]</code></p></div>';
	}

	public static function einstellungen_speichern(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'ldm_ot_einstellungen' );
		Einstellungen::speichern( wp_unslash( $_POST ) );
		self::zurueck( self::SLUG . '-einstellungen', array(), 'Einstellungen gespeichert.' );
	}
}
