<?php
/**
 * Öffentliche Schnittstelle der Ledermair Suite (API-Stand 2).
 *
 * API-Stand 1 (Core 0.1): Allgemein, Fuhrpark, ldm_saetze, ldm_import_zuordnung.
 * API-Stand 2 (Core 0.2): Route, Adresssuche, Feiertage/Zuschläge, Lenkzeit, Einsatzplanung, Maut, Buskosten, Fahrtkosten, Kalkulation.
 *
 * Module verwenden AUSSCHLIESSLICH diese Funktionen und die dokumentierten Hooks.
 * Bestehende Funktionen werden nie still geändert: neue Wünsche kommen über
 * zusätzliche optionale Parameter oder neue Funktionen (siehe ARCHITEKTUR.md, Kapitel 7).
 *
 * Einheiten: Strecke km, Zeit Minuten, Geld € netto, Prozent als Zahl.
 *
 * @package Ledermair\Suite\Core
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

use Ledermair\Suite\Core\Ausstattung;
use Ledermair\Suite\Core\Bustypen;
use Ledermair\Suite\Core\Einstellungen;
use Ledermair\Suite\Core\Fahrzeuge;
use Ledermair\Suite\Core\Import;
use Ledermair\Suite\Core\Mail;
use Ledermair\Suite\Core\Rabatte;
use Ledermair\Suite\Core\Module;
use Ledermair\Suite\Core\Saetze;
use Ledermair\Suite\Core\Kalkulation\Kalender;
use Ledermair\Suite\Core\Kalkulation\Kosten;
use Ledermair\Suite\Core\Kalkulation\Planung;
use Ledermair\Suite\Core\Route\Route;

/* ------------------------------------------------------------------ Allgemein */

if ( ! function_exists( 'ldm_core_version' ) ) {
	/**
	 * Versionsnummer des Core, z. B. "0.1.0".
	 */
	function ldm_core_version(): string {
		return LDM_CORE_VERSION;
	}
}

if ( ! function_exists( 'ldm_core_api' ) ) {
	/**
	 * API-Stand. Module prüfen: ldm_core_api() >= benötigter Stand.
	 */
	function ldm_core_api(): int {
		return LDM_CORE_API;
	}
}

if ( ! function_exists( 'ldm_einstellung' ) ) {
	/**
	 * Eine allgemeine Einstellung lesen (Firma, Telefon, Bank, AGB-Link …).
	 *
	 * @param string $schluessel z. B. "telefon", "iban", "agb_url".
	 * @param mixed  $standard   Rückgabe, wenn es die Einstellung nicht gibt.
	 * @return mixed
	 */
	function ldm_einstellung( string $schluessel, $standard = null ) {
		if ( 'geheim' === ( Einstellungen::felder()[ $schluessel ][1] ?? '' ) ) {
			return $standard; // Schlüssel und Passwörter gibt der Core nicht heraus.
		}
		return Einstellungen::wert( $schluessel, $standard );
	}
}

if ( ! function_exists( 'ldm_modul_registrieren' ) ) {
	/**
	 * Modul beim Core anmelden (im Hook „ldm_module_registrieren“ aufrufen).
	 *
	 * @param array<string, mixed> $modul kuerzel (Pflicht, z. B. "rb"), name, version, api (benötigter API-Stand).
	 * @return true|WP_Error
	 */
	function ldm_modul_registrieren( array $modul ) {
		return Module::registrieren( $modul );
	}
}

if ( ! function_exists( 'ldm_shortcodes' ) ) {
	/**
	 * Shortcodes der Suite auf dieser Website (ab API 3).
	 *
	 * @return array<string, array<string, mixed>> tag => tag, modul, beschreibung, attribute (Name => Erklärung), beispiel, aktiv
	 */
	function ldm_shortcodes(): array {
		return Module::shortcodes();
	}
}

/* ------------------------------------------------------------------ Fuhrpark */

if ( ! function_exists( 'ldm_ausstattung_liste' ) ) {
	/**
	 * Alle Ausstattungsmerkmale: Schlüssel => Bezeichnung.
	 *
	 * @return array<string, string>
	 */
	function ldm_ausstattung_liste(): array {
		return Ausstattung::liste();
	}
}

if ( ! function_exists( 'ldm_bustypen' ) ) {
	/**
	 * Aktive Bustypen, sortiert nach Reihenfolge und Sitzen.
	 *
	 * Rückgabe je Bustyp: id, name, kurztext, sitze, achsen, ausstattung (eigene + die der
	 * aktiven Fahrzeuge), ausstattung_bustyp, anzahl_fahrzeuge, foto_id, foto_url, module, reihenfolge;
	 * mit Preisen zusätzlich grundpreis, preis_km, preis_stunde, mindestpreis, tagessatz,
	 * tagespauschale_standort, fahrer_stunde, fahrer_nacht, maut_km_at (null = Mauttabelle), ab API 8 pauschale.
	 * Ab API 8 immer: pauschale_stunden, pauschale_km (in der Pauschale enthaltene Leistung).
	 * Ab API 9 immer: saison_von, saison_bis (Einsatzzeitraum je Jahr als MM-TT, leer = ganzjährig).
	 *
	 * @param array<string, mixed> $filter modul (Kürzel), ausstattung (Liste, alle nötig),
	 *                                     mit_preisen (Standard false – Preise nie an den Browser!),
	 *                                     inaktive (Standard false).
	 * @return array<int, array<string, mixed>>
	 */
	function ldm_bustypen( array $filter = array() ): array {
		$out = array();
		foreach ( Bustypen::alle( empty( $filter['inaktive'] ) ) as $b ) {
			if ( ! empty( $filter['modul'] ) && $b['module'] && ! in_array( (string) $filter['modul'], $b['module'], true ) ) {
				continue;
			}
			$b = ldm_intern_bustyp_ergaenzen( $b, ! empty( $filter['mit_preisen'] ) );
			if ( ! empty( $filter['ausstattung'] ) && array_diff( (array) $filter['ausstattung'], $b['ausstattung'] ) ) {
				continue;
			}
			$out[] = $b;
		}
		return $out;
	}
}

if ( ! function_exists( 'ldm_bustyp_werte_uebernehmen' ) ) {
	/**
	 * Ab API 8: Werte eines Moduls einmalig in einen Bustyp übernehmen (z. B. bei der Umstellung eines Moduls).
	 * Setzt nur Felder, die im Core noch leer bzw. 0 sind – überschreibt nie Einträge des Teams.
	 *
	 * @param string               $id    Schlüssel des Bustyps.
	 * @param array<string, mixed> $werte Preisfelder (außer maut_km_at) sowie pauschale_stunden, pauschale_km.
	 * @return bool true, wenn etwas übernommen wurde.
	 */
	function ldm_bustyp_werte_uebernehmen( string $id, array $werte ): bool {
		return Bustypen::werte_uebernehmen( sanitize_key( $id ), $werte );
	}
}

if ( ! function_exists( 'ldm_bustyp_im_einsatz' ) ) {
	/**
	 * Ab API 9: Ist der Bustyp an diesem Tag im Einsatzzeitraum (z. B. Oldtimer nur 15.04.–31.10.)?
	 * Ohne Einsatzzeitraum: immer true. Unbekannter Bustyp: false.
	 *
	 * @param string $id    Schlüssel des Bustyps.
	 * @param string $datum JJJJ-MM-TT.
	 */
	function ldm_bustyp_im_einsatz( string $id, string $datum ): bool {
		$b = Bustypen::hole( sanitize_key( $id ) );
		return $b ? Bustypen::im_einsatz( $b, $datum ) : false;
	}
}

if ( ! function_exists( 'ldm_bustyp' ) ) {
	/**
	 * Ein Bustyp (auch inaktive).
	 *
	 * @param string $id          Schlüssel, z. B. "reisebus-50".
	 * @param bool   $mit_preisen Preise mitliefern (nur serverseitig verwenden).
	 * @return array<string, mixed>|null
	 */
	function ldm_bustyp( string $id, bool $mit_preisen = false ): ?array {
		$b = Bustypen::hole( $id );
		return $b ? ldm_intern_bustyp_ergaenzen( $b, $mit_preisen ) : null;
	}
}

if ( ! function_exists( 'ldm_fahrzeuge' ) ) {
	/**
	 * Fahrzeuge.
	 *
	 * Rückgabe je Fahrzeug: id, name, kennzeichen, bustyp, sitzplan (Reihen à 5 Zeichen: S Sitz,
	 * R Reiseleitung, D Tür, W WC, . leer), fahrgastplaetze, plaetze_gesamt, gesperrte_plaetze,
	 * stil, ausstattung, foto_id, foto_url, sitzplan_bild_id, kurztext, aktiv, reihenfolge.
	 *
	 * @param array<string, mixed> $filter bustyp, ausstattung (Liste, alle nötig), aktiv (Standard true; null = alle).
	 * @return array<int, array<string, mixed>>
	 */
	function ldm_fahrzeuge( array $filter = array() ): array {
		$filter['aktiv'] = array_key_exists( 'aktiv', $filter ) ? $filter['aktiv'] : true;
		return array_map( 'ldm_intern_fahrzeug_ergaenzen', Fahrzeuge::alle( $filter ) );
	}
}

if ( ! function_exists( 'ldm_fahrzeug' ) ) {
	/**
	 * Ein Fahrzeug inkl. Sitzplan (auch inaktive).
	 *
	 * @param int $id Fahrzeug-ID.
	 * @return array<string, mixed>|null
	 */
	function ldm_fahrzeug( int $id ): ?array {
		$f = Fahrzeuge::hole( $id );
		return $f ? ldm_intern_fahrzeug_ergaenzen( $f ) : null;
	}
}

if ( ! function_exists( 'ldm_busplanung' ) ) {
	/**
	 * Passende Busse für eine Gruppe (Logik wie Sofortangebot):
	 * kleinster Bustyp, in den alle passen; sonst die größten Busse auffüllen und den Rest
	 * im kleinsten passenden Bus.
	 *
	 * @param int                  $personen Anzahl Fahrgäste.
	 * @param array<string, mixed> $optionen ausstattung (Liste), bustyp (Wunsch-Schlüssel), max_busse (0 = unbegrenzt), modul.
	 * @return array<string, mixed> moeglich, grund ('' | 'kein_passender_bus' | 'zu_viele_personen'),
	 *                              busse (Liste [bustyp, name, sitze, anzahl]), anzahl_busse, plaetze, groessere (Schlüssel).
	 */
	function ldm_busplanung( int $personen, array $optionen = array() ): array {
		$leer = array(
			'moeglich'     => false,
			'grund'        => '',
			'busse'        => array(),
			'anzahl_busse' => 0,
			'plaetze'      => 0,
			'groessere'    => array(),
		);
		$typen = ldm_bustypen(
			array(
				'modul'       => (string) ( $optionen['modul'] ?? '' ),
				'ausstattung' => (array) ( $optionen['ausstattung'] ?? array() ),
			)
		);
		$typen = array_values( array_filter( $typen, static fn( $b ) => $b['sitze'] > 0 ) );
		usort( $typen, static fn( $a, $b ) => $a['sitze'] <=> $b['sitze'] );
		if ( ! $typen || $personen < 1 ) {
			$leer['grund'] = 'kein_passender_bus';
			return $leer;
		}
		$liste = array();
		$einer = null;
		foreach ( $typen as $b ) {
			if ( $b['sitze'] >= $personen ) {
				$einer = $b;
				break;
			}
		}
		if ( $einer ) {
			$wunsch = (string) ( $optionen['bustyp'] ?? '' );
			foreach ( $typen as $b ) {
				if ( '' !== $wunsch && $b['id'] === $wunsch && $b['sitze'] >= $personen ) {
					$einer = $b;
				}
			}
			$liste[]           = array( $einer, 1 );
			$leer['groessere'] = array_values( array_map( static fn( $b ) => $b['id'], array_filter( $typen, static fn( $b ) => $b['sitze'] > $einer['sitze'] ) ) );
		} else {
			$gross = end( $typen );
			$n     = intdiv( $personen, $gross['sitze'] );
			$rest  = $personen - $n * $gross['sitze'];
			$liste[] = array( $gross, $n );
			if ( $rest > 0 ) {
				foreach ( $typen as $b ) {
					if ( $b['sitze'] >= $rest ) {
						if ( $b['id'] === $gross['id'] ) {
							$liste[0][1]++;
						} else {
							$liste[] = array( $b, 1 );
						}
						break;
					}
				}
			}
		}
		$anzahl = array_sum( array_map( static fn( $e ) => $e[1], $liste ) );
		$max    = (int) ( $optionen['max_busse'] ?? 0 );
		if ( $max > 0 && $anzahl > $max ) {
			$leer['grund'] = 'zu_viele_personen';
			return $leer;
		}
		$leer['moeglich']     = true;
		$leer['anzahl_busse'] = $anzahl;
		foreach ( $liste as [ $b, $n ] ) {
			$leer['busse'][]  = array(
				'bustyp' => $b['id'],
				'name'   => $b['name'],
				'sitze'  => $b['sitze'],
				'anzahl' => $n,
			);
			$leer['plaetze'] += $b['sitze'] * $n;
		}
		return $leer;
	}
}

/* ------------------------------------------------------------------ Kalkulation */

if ( ! function_exists( 'ldm_saetze' ) ) {
	/**
	 * Alle Kalkulationssätze: betriebshof, ust, zeit, lenkzeit, zuschlaege, saisonen, maut, schaetzung, geprueft.
	 * Nur serverseitig verwenden.
	 *
	 * @return array<string, mixed>
	 */
	function ldm_saetze(): array {
		return Saetze::lesen();
	}
}

/* ------------------------------------------------------------------ Route (API-Stand 2) */

if ( ! function_exists( 'ldm_route' ) ) {
	/**
	 * Route über mehrere Punkte (OpenRouteService, Busprofil; ohne Schlüssel oder bei Ausfall geschätzt).
	 *
	 * Jeder Abschnitt (Strecke zwischen zwei Punkten): km, minuten, km_je_land [Land => km], maut_km [Land => km],
	 * km_a12, sonderstrecken [Namen], quelle ('route' | 'schaetzung').
	 *
	 * @param array<int, mixed>    $punkte   Punkte als ['lat' => …, 'lng' => …] oder [lat, lng].
	 * @param array<string, mixed> $optionen betriebshof_start, betriebshof_ende (bool), schaetzung_erlaubt (Standard true), mit_geometrie (bool), nur_schaetzung (bool, ab API 3: ohne Routenplaner).
	 * @return array<string, mixed>|WP_Error abschnitte, gesamt, quelle, hinweis, geometrie
	 */
	function ldm_route( array $punkte, array $optionen = array() ) {
		return Route::berechnen( $punkte, $optionen );
	}
}

if ( ! function_exists( 'ldm_adresse_suchen' ) ) {
	/**
	 * Adressen suchen (OpenStreetMap/Photon; Treffer in der Nähe des Betriebshofs zuerst).
	 *
	 * @param string               $text     Suchtext (mind. 3 Zeichen).
	 * @param array<string, mixed> $optionen anzahl (Standard 6, höchstens 10).
	 * @return array<int, array{lat: float, lng: float, label: string}>|WP_Error
	 */
	function ldm_adresse_suchen( string $text, array $optionen = array() ) {
		return Route::adresse_suchen( $text, (int) ( $optionen['anzahl'] ?? 6 ) );
	}
}

/* ------------------------------------------------------------------ Kalkulation (API-Stand 2) */

if ( ! function_exists( 'ldm_feiertag' ) ) {
	/**
	 * Gesetzlicher Feiertag in Österreich (oder zusätzlicher Feiertag aus den Sätzen)?
	 *
	 * @param string $datum JJJJ-MM-TT.
	 * @return string|null Name oder null.
	 */
	function ldm_feiertag( string $datum ): ?string {
		$d = Kalender::datum( $datum );
		return $d ? Kalender::feiertag( $d ) : null;
	}
}

if ( ! function_exists( 'ldm_zuschlaege' ) ) {
	/**
	 * Zuschlag in Prozent über mehrere Tage (Durchschnitt; je Tag: max(Wochentag, Feiertag) + Saison).
	 *
	 * @param array<int, string> $daten Daten JJJJ-MM-TT.
	 * @return array{prozent: float, tage: array<int, array>}
	 */
	function ldm_zuschlaege( array $daten ): array {
		return Kalender::zuschlaege( $daten );
	}
}

if ( ! function_exists( 'ldm_lenkzeit' ) ) {
	/**
	 * Lenk- und Einsatzzeit eines Fahrtages (Pausen, Rüstzeit, zweite:r Fahrer:in).
	 *
	 * @param int                  $fahrzeit_min   Reine Fahrzeit des Tages.
	 * @param int                  $aufenthalt_min Wartezeit am Ziel.
	 * @param array<string, mixed> $optionen       lenkzeit_vorher, stopps_min, gutschrift_vorher, gutschrift_nachher, ruestzeit (bool).
	 * @return array<string, mixed> lenkzeit, pausen, stopps, aufenthalt, ruestzeit, einsatz, fahrer (1|2|0), machbar, grund
	 */
	function ldm_lenkzeit( int $fahrzeit_min, int $aufenthalt_min = 0, array $optionen = array() ): array {
		return Planung::lenkzeit( $fahrzeit_min, $aufenthalt_min, $optionen );
	}
}

if ( ! function_exists( 'ldm_einsatzplanung' ) ) {
	/**
	 * Einsatzplanung: Tagesfahrt bzw. mehrtägig „Bus bleibt vor Ort“ und (optional) „Leerfahrten“.
	 *
	 * @param array<string, mixed> $fahrt abfahrt, rueckfahrt ('JJJJ-MM-TT HH:MM'), strecken (anfahrt, hinfahrt, rueckfahrt, heimfahrt, hof_ziel),
	 *                                    stopps_hin, stopps_rueck ([minuten, pause]), bus_bleibt_vor_ort (Standard true).
	 * @return array<int, array<string, mixed>>|WP_Error Varianten.
	 */
	function ldm_einsatzplanung( array $fahrt ) {
		return Planung::einsatz( $fahrt );
	}
}

if ( ! function_exists( 'ldm_maut' ) ) {
	/**
	 * Maut eines Bustyps inkl. A12-Zuschlag und Sondermaut.
	 *
	 * @param array<string, float> $maut_km   Maut-km je Land.
	 * @param string               $bustyp_id Bustyp.
	 * @param array<string, mixed> $optionen  sonderstrecken (Namen je Durchfahrt), orte (Ortsnamen), km_a12.
	 * @return array{betrag: float, zeilen: array, warnungen: array}|WP_Error
	 */
	function ldm_maut( array $maut_km, string $bustyp_id, array $optionen = array() ) {
		$bt = Bustypen::hole( $bustyp_id );
		return $bt ? Kosten::maut( $maut_km, $bt, $optionen ) : new WP_Error( 'ldm_bustyp', 'Bustyp nicht gefunden.' );
	}
}

if ( ! function_exists( 'ldm_buskosten' ) ) {
	/**
	 * Standard-Kalkulation für einen Bustyp (Logik Sofortangebot): km, Zeit bzw. Tagessatz, Grundpreis, Mindestpreis,
	 * Zuschläge, zweite:r Fahrer:in, Übernachtung, Maut. Nur serverseitig verwenden.
	 *
	 * @param array<string, mixed> $fahrt bustyp, anzahl, variante (aus ldm_einsatzplanung) oder tage + naechte_vorort,
	 *                                    reisedaten, zuschlaege (bool), nachtminuten, orte.
	 * @return array<string, mixed>|WP_Error zeilen, netto_je_bus, netto, ust_satz, ust, brutto, zuschlag, fahrer, km, warnungen
	 */
	function ldm_buskosten( array $fahrt ) {
		return Kosten::bus( $fahrt );
	}
}

if ( ! function_exists( 'ldm_fahrtkosten' ) ) {
	/**
	 * Einfache Teilstrecke: km × €/km + Zeit × €/Std. des Bustyps, ohne Mindestpreis und ohne Zuschläge
	 * (z. B. Anfahrt Betriebshof ↔ Schule bei Tirol erFAHREN).
	 *
	 * @param string               $bustyp_id Bustyp.
	 * @param float                $km        Kilometer.
	 * @param int                  $minuten   Fahrzeit.
	 * @param array<string, mixed> $optionen  anzahl_busse.
	 * @return array<string, mixed>|WP_Error zeilen, netto_je_bus, netto
	 */
	function ldm_fahrtkosten( string $bustyp_id, float $km, int $minuten, array $optionen = array() ) {
		return Kosten::fahrt( $bustyp_id, $km, $minuten, $optionen );
	}
}

if ( ! function_exists( 'ldm_kalkulation' ) ) {
	/**
	 * Komplette Kalkulation: Busauswahl + Einsatzplanung + Kosten je Variante, günstigste Variante.
	 * Modulspezifisches (Preisspanne, Verfügbarkeit, Extras, Eintritte) rechnet das Modul selbst dazu.
	 *
	 * @param array<string, mixed> $fahrt    wie ldm_einsatzplanung() plus personen, reisedaten, orte, nachtminuten.
	 * @param array<string, mixed> $optionen ausstattung, bustyp, max_busse, modul, zuschlaege (bool).
	 * @return array<string, mixed> ok, grund, text, variante, busse, anzahl_busse, netto, ust, brutto, alternativen, groessere, warnungen
	 */
	function ldm_kalkulation( array $fahrt, array $optionen = array() ): array {
		return Kosten::gesamt( $fahrt, $optionen );
	}
}

/* ------------------------------------------------------------------ E-Mail (API-Stand 4) */

if ( ! function_exists( 'ldm_mail_vorlage_registrieren' ) ) {
	/**
	 * E-Mail-Vorlage anmelden (im Hook „ldm_module_registrieren“). Das Team kann Betreff und Text unter
	 * Ledermair › E-Mail anpassen; das Modul liefert nur den Standardtext.
	 *
	 * @param string               $schluessel z. B. „ww_anfrage_kunde“ (Modul-Kürzel vorne).
	 * @param array<string, mixed> $vorlage    modul, name, beschreibung, betreff, text (mit {platzhaltern}),
	 *                                         platzhalter (Name => Erklärung), empfaenger („kunde“ oder „intern“);
	 *                                         ab API 5: format („html“ für HTML-Text), gruppe (Zwischenüberschrift).
	 * @return true|WP_Error
	 */
	function ldm_mail_vorlage_registrieren( string $schluessel, array $vorlage ) {
		return Mail::registrieren( $schluessel, $vorlage );
	}
}

if ( ! function_exists( 'ldm_mail' ) ) {
	/**
	 * E-Mail aus einer Vorlage senden (über wp_mail, im einheitlichen Rahmen, mit Protokolleintrag).
	 * Immer verfügbar: {firma}, {telefon}, {email}, {adresse}, {website}, {signatur}, {datum}.
	 *
	 * @param string               $vorlage     Schlüssel.
	 * @param string|array         $an          Empfänger.
	 * @param array<string, mixed> $platzhalter Name => Text.
	 * @param array<string, mixed> $optionen    antwort_an, kopie_an (BCC), anhaenge, modul, html (Name => fertiges HTML), titel;
	 *                                          ab API 5: betreff, inhalt (vorher bearbeitet), bezug (fürs Protokoll).
	 *                                          Vorlagen an das Team: Empfänger aus der Vorlage bzw. „Benachrichtigungen an“.
	 */
	function ldm_mail( string $vorlage, $an, array $platzhalter = array(), array $optionen = array() ): bool {
		return Mail::senden( $vorlage, $an, $platzhalter, $optionen );
	}
}

if ( ! function_exists( 'ldm_mail_rahmen' ) ) {
	/**
	 * Fertiges HTML im einheitlichen E-Mail-Rahmen (Logo, Farbe, Fußzeile) – für Module mit eigenen Mails (ab API 4).
	 *
	 * @param string $html  Inhalt.
	 * @param string $titel Überschrift.
	 */
	function ldm_mail_rahmen( string $html, string $titel = '' ): string {
		return Mail::rahmen( $html, $titel );
	}
}

/* ------------------------------------------------------------------ E-Mail (API-Stand 5) */

if ( ! function_exists( 'ldm_mail_vorbereiten' ) ) {
	/**
	 * Betreff und Inhalt einer Vorlage mit Werten füllen, ohne zu senden – z. B. damit das Team den Text vor dem
	 * Versand im Modul noch bearbeiten kann (danach ldm_mail() mit den Optionen „betreff“ und „inhalt“).
	 *
	 * @param string               $vorlage     Schlüssel.
	 * @param array<string, mixed> $platzhalter Name => Text.
	 * @param array<string, mixed> $optionen    html (Name => fertiges HTML).
	 * @return array{betreff: string, inhalt: string}|WP_Error inhalt = HTML ohne Rahmen.
	 */
	function ldm_mail_vorbereiten( string $vorlage, array $platzhalter = array(), array $optionen = array() ) {
		$f = Mail::vorbereiten( $vorlage, $platzhalter, $optionen );
		return is_wp_error( $f ) ? $f : array( 'betreff' => $f['betreff'], 'inhalt' => $f['inhalt'] );
	}
}

if ( ! function_exists( 'ldm_mail_vorlage_uebernehmen' ) ) {
	/**
	 * Im Modul bisher angepasste Texte bzw. Empfänger einmalig in die zentrale Vorlage übernehmen. Wirkt nur, solange
	 * die Vorlage im Core noch nie gespeichert wurde; Änderungen des Teams werden nie überschrieben.
	 *
	 * @param string               $schluessel Vorlage (vorher angemeldet).
	 * @param array<string, mixed> $daten      betreff, text (HTML oder Text), aktiv (bool), an (Team-Adressen), kopie (BCC).
	 */
	function ldm_mail_vorlage_uebernehmen( string $schluessel, array $daten ): bool {
		return Mail::uebernehmen( $schluessel, $daten );
	}
}

if ( ! function_exists( 'ldm_mail_vorlagen_url' ) ) {
	/**
	 * Link zur Seite „Ledermair › E-Mail“, auf ein Modul gefiltert (für Hinweise in den Modulen).
	 *
	 * @param string $modul Modulname wie bei den Vorlagen angegeben (leer = alle).
	 */
	function ldm_mail_vorlagen_url( string $modul = '' ): string {
		return add_query_arg( array_filter( array( 'page' => 'ldm-email', 'modul' => $modul ) ), admin_url( 'admin.php' ) );
	}
}

/* ------------------------------------------------------------------ Rabattcodes (API-Stand 7) */

if ( ! function_exists( 'ldm_rabatt_pruefen' ) ) {
	/**
	 * Rabattcode prüfen. Das Modul rechnet den Rabatt danach selbst (es kennt seinen Preis).
	 * Gültig ist ein Code, wenn er aktiv ist, das Modul angehakt ist (bzw. keins), das Modul die Art kann
	 * (Angabe „rabattarten“ bei ldm_modul_registrieren), die Zeit stimmt und Einlösungen bzw. Guthaben übrig sind.
	 *
	 * @param string               $code    Eingabe des Kunden.
	 * @param string               $modul   Modul-Kürzel, z. B. „rb“.
	 * @param array<string, mixed> $kontext datum (Reise- bzw. Fahrtdatum JJJJ-MM-TT; „gültig ab“ bezieht sich darauf).
	 * @return array<string, mixed> ok (bool), fehler (Text für den Kunden), code (id, code, art, wert, guthaben, label,
	 *                              einschraenkung = Einschränkungen dieses Moduls, z. B. ['reise' => '12']).
	 */
	function ldm_rabatt_pruefen( string $code, string $modul, array $kontext = array() ): array {
		return Rabatte::pruefen( $code, $modul, $kontext );
	}
}

if ( ! function_exists( 'ldm_rabatt_einloesen' ) ) {
	/**
	 * Einlösung buchen (Zähler +1, bei Gutscheinen Guthaben − Betrag) – mit erneuter Prüfung unter Sperre.
	 *
	 * @param string $code   Code.
	 * @param string $modul  Modul-Kürzel.
	 * @param float  $betrag Gewährter Rabatt in €.
	 * @param string $bezug  Buchungs- bzw. Anfragenummer (für Zurücknehmen und Übersicht).
	 * @return true|WP_Error
	 */
	function ldm_rabatt_einloesen( string $code, string $modul, float $betrag, string $bezug ) {
		return Rabatte::einloesen( $code, $modul, $betrag, $bezug );
	}
}

if ( ! function_exists( 'ldm_rabatt_zuruecknehmen' ) ) {
	/**
	 * Einlösungen zu einem Bezug zurücknehmen (z. B. Storno): Zähler −1, Gutschein-Guthaben zurück.
	 *
	 * @param string $modul Modul-Kürzel.
	 * @param string $bezug Bezug wie beim Einlösen.
	 * @return int Anzahl zurückgenommener Einlösungen.
	 */
	function ldm_rabatt_zuruecknehmen( string $modul, string $bezug ): int {
		return Rabatte::zuruecknehmen( $modul, $bezug );
	}
}

if ( ! function_exists( 'ldm_rabatt_anlegen' ) ) {
	/**
	 * Code anlegen – für die einmalige Übernahme der Codes eines Moduls und für Testdaten.
	 *
	 * @param array<string, mixed> $daten code, art, wert, guthaben, max_einloesungen, eingeloest, gueltig_ab, gueltig_bis,
	 *                                    module (Kürzel), einschraenkung (Modul => [Feld => Wert]), notiz, aktiv.
	 * @return int|WP_Error ID (gibt es den Code schon: WP_Error „ldm_rabatt_doppelt“ mit der ID in den Daten).
	 */
	function ldm_rabatt_anlegen( array $daten ) {
		$alt = Rabatte::hole( Rabatte::norm( (string) ( $daten['code'] ?? '' ) ) );
		if ( $alt ) {
			return new WP_Error( 'ldm_rabatt_doppelt', 'Den Code gibt es schon.', $alt['id'] );
		}
		return Rabatte::speichern( $daten + array( 'aktiv' => true ) );
	}
}

if ( ! function_exists( 'ldm_rabatt_loeschen' ) ) {
	/**
	 * Code löschen (nur ohne Einlösungen, z. B. beim Entfernen von Testdaten).
	 *
	 * @param string $code Code.
	 * @return true|WP_Error
	 */
	function ldm_rabatt_loeschen( string $code ) {
		$c = Rabatte::hole( Rabatte::norm( $code ) );
		return $c ? Rabatte::loeschen( (int) $c['id'] ) : true;
	}
}

/* ------------------------------------------------------------------ Umstellung */

if ( ! function_exists( 'ldm_import_zuordnung' ) ) {
	/**
	 * Zuordnung alter Modul-Busse zu Core-Daten (aus dem Import-Assistenten).
	 * Module nutzen sie bei ihrer Umstellung, z. B. Reisebuchung: alte Bus-ID => Fahrzeug-ID.
	 *
	 * @param string $quelle "reisebuchung" (=> Fahrzeug-ID), "sofortangebot", "tirol_erfahren", "wienwochen" (=> Bustyp-Schlüssel).
	 * @return array<string, int|string>
	 */
	function ldm_import_zuordnung( string $quelle ): array {
		return Import::zuordnung( $quelle );
	}
}

/* ------------------------------------------------------------------ intern */

/**
 * Bustyp für die Ausgabe ergänzen (nicht für Module gedacht).
 *
 * @internal
 * @param array<string, mixed> $b           Bustyp.
 * @param bool                 $mit_preisen Preise behalten.
 * @return array<string, mixed>
 */
function ldm_intern_bustyp_ergaenzen( array $b, bool $mit_preisen ): array {
	$fahrzeuge               = Fahrzeuge::alle(
		array(
			'bustyp' => $b['id'],
			'aktiv'  => true,
		)
	);
	$ausstattung             = $b['ausstattung'];
	foreach ( $fahrzeuge as $f ) {
		$ausstattung = array_merge( $ausstattung, $f['ausstattung'] );
	}
	$b['ausstattung_bustyp'] = $b['ausstattung'];
	$b['ausstattung']        = Ausstattung::bereinigen( $ausstattung );
	$b['anzahl_fahrzeuge']   = count( $fahrzeuge );
	$b['foto_url']           = $b['foto_id'] ? (string) wp_get_attachment_image_url( $b['foto_id'], 'large' ) : '';
	unset( $b['geaendert_von'], $b['geaendert_am'] );
	if ( ! $mit_preisen ) {
		foreach ( Bustypen::PREISFELDER as $f ) {
			unset( $b[ $f ] );
		}
	}
	return $b;
}

/**
 * Fahrzeug für die Ausgabe ergänzen (nicht für Module gedacht).
 *
 * @internal
 * @param array<string, mixed> $f Fahrzeug.
 * @return array<string, mixed>
 */
function ldm_intern_fahrzeug_ergaenzen( array $f ): array {
	$f['foto_url'] = $f['foto_id'] ? (string) wp_get_attachment_image_url( $f['foto_id'], 'large' ) : '';
	unset( $f['geaendert_von'], $f['geaendert_am'] );
	return $f;
}

/* ---------- Bildformate (ab API 11) ---------- */

if ( ! function_exists( 'ldm_bildformat_registrieren' ) ) {
	/**
	 * Ab API 11: Bildformat anmelden (spätestens bei „ldm_module_registrieren“).
	 *
	 * @param string               $schluessel z. B. "rb_reise".
	 * @param array<string, mixed> $format     label, breite, hoehe (px), frei (bool, Seitenverhältnis frei), ausgabe ("jpg"|"auto"),
	 *                                         min_breite, modul, verwendung.
	 * @return true|WP_Error
	 */
	function ldm_bildformat_registrieren( string $schluessel, array $format ) {
		return \Ledermair\Suite\Core\Bildformate::registrieren( $schluessel, $format );
	}
}

if ( ! function_exists( 'ldm_bildformat' ) ) {
	/**
	 * Ab API 11: ein Bildformat (label, breite, hoehe, frei, verhaeltnis, ausgabe, min_breite, hinweis) oder null.
	 *
	 * @param string $schluessel Schlüssel.
	 */
	function ldm_bildformat( string $schluessel ): ?array {
		return \Ledermair\Suite\Core\Bildformate::hole( $schluessel );
	}
}

if ( ! function_exists( 'ldm_bildformate' ) ) {
	/**
	 * Ab API 11: alle Bildformate.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	function ldm_bildformate(): array {
		return \Ledermair\Suite\Core\Bildformate::alle();
	}
}

/* ---------- Zahlungen (ab API 12) ---------- */

if ( ! function_exists( 'ldm_zahlungsarten' ) ) {
	/**
	 * Ab API 12: Zahlungsarten mit Schlüssel => name, beschreibung, ablauf („sofort“|„paypal“|„weiterleitung“), verfuegbar, test,
	 * reservierung_minuten, browser (öffentliche Werte, z. B. PayPal-Client-ID – nie Geheimnisse).
	 *
	 * @param bool $nur_verfuegbare Nur eingerichtete/eingeschaltete.
	 * @return array<string, array<string, mixed>>
	 */
	function ldm_zahlungsarten( bool $nur_verfuegbare = true ): array {
		$out = array();
		foreach ( \Ledermair\Suite\Core\Zahlungen::arten() as $k => $a ) {
			if ( $nur_verfuegbare && ! $a->verfuegbar() ) {
				continue;
			}
			$out[ $k ] = array( 'name' => $a->name(), 'beschreibung' => $a->beschreibung(), 'ablauf' => $a->ablauf(), 'verfuegbar' => $a->verfuegbar(), 'test' => $a->test(),
				'reservierung_minuten' => $a->reservierung_minuten(), 'browser' => $a->verfuegbar() ? $a->browser() : array() );
		}
		return $out;
	}
}

if ( ! function_exists( 'ldm_zahlung_bedingungen' ) ) {
	/**
	 * Ab API 12: Bedingungen für Rechnungen: zahlungsziel_tage, spaetestens_tage (vor der Leistung).
	 *
	 * @return array{zahlungsziel_tage: int, spaetestens_tage: int}
	 */
	function ldm_zahlung_bedingungen(): array {
		return \Ledermair\Suite\Core\Zahlungen::bedingungen();
	}
}

if ( ! function_exists( 'ldm_zahlung_faellig' ) ) {
	/**
	 * Ab API 12: Fälligkeit einer Rechnung (JJJJ-MM-TT): Zahlungsziel nach Buchung, spätestens X Tage vor der Leistung.
	 *
	 * @param string $gebucht  Buchungsdatum.
	 * @param string $leistung Datum der Reise/Fahrt (leer = nur Zahlungsziel).
	 */
	function ldm_zahlung_faellig( string $gebucht, string $leistung = '' ): string {
		return \Ledermair\Suite\Core\Zahlungen::faellig( $gebucht, $leistung );
	}
}

if ( ! function_exists( 'ldm_zahlung_starten' ) ) {
	/**
	 * Ab API 12: Online-Zahlung beim Anbieter anlegen. $z: modul (Kürzel), bezug (Buchungs-/Anfragenummer), betrag (€ brutto),
	 * beschreibung, rueckkehr_url (nur Anbieter mit Weiterleitung). Rückgabe: referenz (z. B. PayPal-Order), ggf. weiterleitung.
	 *
	 * @return array{referenz: string, weiterleitung?: string}|WP_Error
	 */
	function ldm_zahlung_starten( string $art, array $z ) {
		$a = \Ledermair\Suite\Core\Zahlungen::art( $art );
		if ( ! $a || ! $a->verfuegbar() ) {
			return new WP_Error( 'ldm_zahlung', 'Diese Zahlungsart ist derzeit nicht verfügbar.' );
		}
		if ( (float) ( $z['betrag'] ?? 0 ) <= 0 ) {
			return new WP_Error( 'ldm_zahlung', 'Kein Betrag zu zahlen.' );
		}
		$r = $a->starten( $z );
		\Ledermair\Suite\Core\Zahlungen::protokoll( (string) ( $z['modul'] ?? '' ), (string) ( $z['bezug'] ?? '' ), $art, 'start', (float) $z['betrag'], is_wp_error( $r ) ? '' : (string) $r['referenz'], ! is_wp_error( $r ), is_wp_error( $r ) ? $r->get_error_message() : '' );
		return $r;
	}
}

if ( ! function_exists( 'ldm_zahlung_kassieren' ) ) {
	/**
	 * Ab API 12: vom Kunden bestätigte Zahlung kassieren (PayPal: Capture). Rückgabe: ok, referenz (Zahlungs-ID für Rückzahlungen),
	 * betrag, ausstehend (Zahlung wird vom Anbieter noch geprüft) bzw. problem (z. B. INSTRUMENT_DECLINED).
	 *
	 * @param array<string, mixed> $z modul, bezug (für das Protokoll).
	 */
	function ldm_zahlung_kassieren( string $art, string $referenz, array $z = array() ): array {
		$a = \Ledermair\Suite\Core\Zahlungen::art( $art );
		$r = $a ? $a->kassieren( $referenz ) : array( 'ok' => false, 'problem' => 'UNBEKANNTE_ZAHLUNGSART' );
		\Ledermair\Suite\Core\Zahlungen::protokoll( (string) ( $z['modul'] ?? '' ), (string) ( $z['bezug'] ?? '' ), $art, $r['ok'] ? 'bezahlt' : 'fehler', $r['ok'] ? (float) ( $r['betrag'] ?? 0 ) : null, (string) ( $r['referenz'] ?? $referenz ), (bool) $r['ok'], (string) ( $r['problem'] ?? '' ) );
		return $r;
	}
}

if ( ! function_exists( 'ldm_zahlung_status' ) ) {
	/**
	 * Ab API 12: Stand einer Online-Zahlung beim Anbieter: „bezahlt“, „bestaetigt“ (freigegeben, noch nicht kassiert), „offen“,
	 * „abgebrochen“ oder „“ (Anbieter nicht erreichbar/unbekannt).
	 */
	function ldm_zahlung_status( string $art, string $referenz ): string {
		$a = \Ledermair\Suite\Core\Zahlungen::art( $art );
		return $a && '' !== $referenz ? $a->status( $referenz ) : '';
	}
}

if ( ! function_exists( 'ldm_zahlung_erstatten' ) ) {
	/**
	 * Ab API 12: Rückzahlung (ganz oder teilweise) über den Anbieter. $zahlung = Referenz aus ldm_zahlung_kassieren().
	 * $z: modul, bezug, schluessel (macht wiederholte Aufrufe eindeutig, z. B. bisher erstatteter Betrag).
	 *
	 * @return array{ok: bool, betrag?: float, referenz?: string, fehler?: string}
	 */
	function ldm_zahlung_erstatten( string $art, string $zahlung, float $betrag, array $z = array() ): array {
		$a = \Ledermair\Suite\Core\Zahlungen::art( $art );
		$betrag = round( $betrag, 2 );
		if ( $betrag <= 0 ) {
			return array( 'ok' => false, 'fehler' => 'Kein Betrag zum Zurückzahlen.' );
		}
		$r = $a ? $a->erstatten( $zahlung, $betrag, $z ) : array( 'ok' => false, 'fehler' => 'Unbekannte Zahlungsart.' );
		\Ledermair\Suite\Core\Zahlungen::protokoll( (string) ( $z['modul'] ?? '' ), (string) ( $z['bezug'] ?? '' ), $art, 'erstattet', $betrag, (string) ( $r['referenz'] ?? '' ), (bool) $r['ok'], (string) ( $r['fehler'] ?? '' ) );
		return $r;
	}
}

if ( ! function_exists( 'ldm_zahlung_protokollieren' ) ) {
	/**
	 * Ab API 12: eigenen Schritt ins zentrale Zahlungsprotokoll schreiben (z. B. „abgebrochen“, „auf_rechnung“, „bezahlt“ bei Überweisung).
	 */
	function ldm_zahlung_protokollieren( string $modul, string $bezug, string $art, string $aktion, ?float $betrag = null, string $referenz = '', bool $ok = true, string $info = '' ): void {
		\Ledermair\Suite\Core\Zahlungen::protokoll( $modul, $bezug, $art, $aktion, $betrag, $referenz, $ok, $info );
	}
}

/* ---------- Einstellungen übernehmen (ab API 12) ---------- */

if ( ! function_exists( 'ldm_einstellungen_uebernehmen' ) ) {
	/**
	 * Ab API 12: Werte eines Moduls einmalig in die Core-Einstellungen übernehmen (z. B. Bankverbindung, PayPal-Zugang).
	 * Füllt nur leere bzw. noch nie gespeicherte Felder, überschreibt nie Einträge des Teams. Rückgabe: übernommene Schlüssel.
	 *
	 * @param array<string, mixed> $werte Core-Schlüssel => Wert.
	 * @return string[]
	 */
	function ldm_einstellungen_uebernehmen( array $werte ): array {
		return \Ledermair\Suite\Core\Einstellungen::uebernehmen( $werte );
	}
}

/* ---------- AGB und Datenschutz (ab API 13) ---------- */

if ( ! function_exists( 'ldm_rechtstext' ) ) {
	/**
	 * Ab API 13: Text der AGB/Reisebedingungen („agb“) bzw. Datenschutzerklärung („datenschutz“):
	 * art, titel, html, url, version, quelle („einstellungen“|„website“|„fehlt“).
	 */
	function ldm_rechtstext( string $art ): array {
		return \Ledermair\Suite\Core\Rechtstexte::text( $art );
	}
}

if ( ! function_exists( 'ldm_rechtstext_link' ) ) {
	/**
	 * Ab API 13: Link auf AGB bzw. Datenschutz, der auf der Website das Fenster mit „Akzeptieren“ öffnet
	 * (steht er in einem label mit Häkchen, wird das Häkchen gesetzt).
	 *
	 * @param string $art  „agb“ oder „datenschutz“.
	 * @param string $text Linktext (leer = AGB bzw. Datenschutzerklärung).
	 */
	function ldm_rechtstext_link( string $art, string $text = '' ): string {
		$a = \Ledermair\Suite\Core\Rechtstexte::ARTEN[ $art ] ?? null;
		if ( ! $a ) {
			return esc_html( $text );
		}
		$url = (string) ldm_einstellung( $a['url'], '' );
		return '<a href="' . esc_url( $url ?: '#' ) . '" data-ldm-recht="' . esc_attr( $art ) . '" target="_blank" rel="noopener">' . esc_html( '' !== $text ? $text : $a['kurz'] ) . '</a>';
	}
}

/* ---------- Stornobedingungen (ab API 14) ---------- */

if ( ! function_exists( 'ldm_stornobedingungen' ) ) {
	/**
	 * Ab API 14: alle Stornobedingungen (Schlüssel ⇒ name, hinweis, service, staffel [ab, prozent], text).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	function ldm_stornobedingungen(): array {
		return \Ledermair\Suite\Core\Storno::alle();
	}
}

if ( ! function_exists( 'ldm_stornobedingung' ) ) {
	/**
	 * Ab API 14: eine Stornobedingung (z. B. „pauschalreise“, „tagesfahrt“, „mietbus“, „busanmietung“) oder null.
	 */
	function ldm_stornobedingung( string $schluessel ): ?array {
		return \Ledermair\Suite\Core\Storno::hole( $schluessel );
	}
}

if ( ! function_exists( 'ldm_storno_berechnen' ) ) {
	/**
	 * Ab API 14: Stornogebühr bei Rücktritt des Kunden. $o: profil, datum (Tag der Stornierung), personen (Servicepauschale), bezahlt.
	 * Rückgabe: tage, stufe, prozent, pauschale, service, gebuehr, bezahlt, erstattung, offen, text.
	 */
	function ldm_storno_berechnen( float $preis, string $leistung, array $o = array() ): array {
		return \Ledermair\Suite\Core\Storno::berechnen( $preis, $leistung, $o );
	}
}
