# Changelog – Ledermair Suite Core

Alle Änderungen an diesem Plugin. Neuester Eintrag oben.
Versionen: Haupt.Neben.Fix · API-Stand = Stand der öffentlichen `ldm_`-Funktionen (steigt nur, sinkt nie).

## 0.15.0 – 2026-12-04 (API-Stand 14)

### Neu
- **Stornobedingungen zentral** unter Ledermair › Stornobedingungen: mehrere Bedingungen mit Staffel „ab … Tagen vor Beginn → … %“ und Servicepauschale je Person. Startwerte laut AGB auf ledermair-reisen.at: Pauschalreisen (bis 40. Tag 50 %, 39.–20. Tag 70 %, ab 19. Tag 100 %, + € 20 p. P.), Tagesfahrten (bis 14. Tag kostenlos, 13.–7. Tag 50 %, ab 6. Tag 100 %, + € 20 p. P.), Mietbus mit Kapitän und Busanmietung ohne Kapitän (bis 30. Tag 25 %, 29.–4. Tag 70 %, ab 3. Tag 100 %). Eigene Bedingungen lassen sich ergänzen; „Startwerte wiederherstellen“.
- Funktionen für alle Module: `ldm_stornobedingungen()`, `ldm_stornobedingung()`, `ldm_storno_berechnen()` (Gebühr, Erstattung, offener Betrag).

## 0.14.1 – 2026-12-03

### Behoben
- Fenster für AGB/Datenschutz: Das Theme der Website setzte bei Knöpfen jeden Wortanfang groß („Akzeptieren Und Weiter Zur …“). Das Fenster übernimmt Großschreibung, Buchstabenabstand und Schrift des Themes nicht mehr.

## 0.14.0 – 2026-12-03 (API-Stand 13)

### Neu
- **AGB/Reisebedingungen und Datenschutz im Fenster:** Auf der Website öffnen alle Links auf die beiden Seiten (Ledermair › Einstellungen › Rechtliches) ein Fenster mit dem Text statt der ganzen Seite. Steht der Link beim Häkchen eines Formulars, gibt es „Akzeptieren“ – sind AGB und Datenschutz verlinkt, führt das Fenster nacheinander durch beide und setzt dann das Häkchen. Gilt ohne Änderung für Reisebuchung, Oldtimer und alle Formulare, die diese Links verwenden. „In neuem Tab öffnen“ bleibt möglich; Esc oder × schließt.
- **Texte zentral:** Der Text wird automatisch von der verlinkten Seite gelesen (nur der Inhalt, ohne Menü/Fuß/Formulare) und 12 Stunden zwischengespeichert; ist die Seite kurz nicht erreichbar, gilt der letzte Stand. Optional eigener Text je Dokument im Editor. Knopf „AGB und Datenschutz jetzt von der Website laden“ mit Ergebnis.
- Neue Einstellungen: Text der AGB, Text der Datenschutzerklärung, „AGB und Datenschutz im Fenster öffnen“ (ein/aus).
- Neue Funktionen `ldm_rechtstext()` und `ldm_rechtstext_link()`, REST-Abfrage `/wp-json/ledermair/v1/rechtstext/agb|datenschutz`, Skript/Stil `ldm-rechtstexte` (`window.LdmRecht.oeffnen( art, haekchen )`).

## 0.13.0 – 2026-12-03 (API-Stand 12)

### Neu
- **Zahlungsabwicklung zentral für alle Module:** Rechnung und PayPal stehen unter Ledermair › Einstellungen › **Zahlungen**: Zahlungsziel und „spätestens … Tage vor der Leistung“ für Rechnungen, PayPal ein/aus, Testmodus (Sandbox), Client-ID, Secret (oder Konstanten `LDM_PAYPAL_CLIENT_ID`/`LDM_PAYPAL_SECRET` in wp-config.php) und Reservierungszeit. Knopf „PayPal-Verbindung testen“.
- Neue Funktionen für Module: `ldm_zahlungsarten`, `ldm_zahlung_bedingungen`, `ldm_zahlung_faellig`, `ldm_zahlung_starten`, `ldm_zahlung_kassieren`, `ldm_zahlung_status`, `ldm_zahlung_erstatten`, `ldm_zahlung_protokollieren`; weitere Anbieter über den Filter `ldm_zahlungsarten`.
- **Zentrales Zahlungsprotokoll** (Tabelle `wp_ldm_zahlungen`, unten auf der Einstellungsseite): Start, bezahlt, Rückzahlung, Fehler – aus allen Modulen.
- `ldm_einstellungen_uebernehmen()`: Module übernehmen ihre bisherigen Werte (z. B. Bankverbindung, PayPal-Zugang) einmalig in die Core-Einstellungen – nur leere Felder.

## 0.12.0 – 2026-12-03 (API-Stand 11)

### Behoben
- **Bankverbindung in E-Mails:** Vorschau und Testnachricht unter Ledermair › E-Mail zeigten statt der Bankdaten nur „[bankverbindung]“. Jetzt werden die echten Daten aus Ledermair › Einstellungen › Bankverbindung eingesetzt.
- Platzhalter, die der Editor durch Formatierung „zerrissen“ hat (z. B. halb fett gesetzt), werden beim Versand wieder erkannt und ersetzt.

### Neu
- Allgemeine Platzhalter für **alle** Vorlagen aller Module: `{bankverbindung}` (Empfänger, Bank, IBAN, BIC), `{kontoinhaber}`, `{bank}`, `{iban}`, `{bic}`.
- **Editoren:** Der Reiter „Text“ heißt jetzt **„HTML“** – dort sieht und bearbeitet man den Code (überflüssige Zeichen, falsche Formatierungen löschen).
- Der Editor zeigt den Text in der Ledermair-Schrift (Raleway) mit Größen und Abständen wie in der E-Mail (neues Stylesheet `assets/editor-inhalt.css`).

### Geändert
- Schriftart, Schriftgröße und Zeilenabstand aus Word oder Webseiten werden beim Einfügen, beim Öffnen und beim Speichern entfernt (auch `font`-Tags, leere `span`, Word-Formate). Größen und Schrift kommen aus dem Stylesheet. Farbe, Fett, Listen und Ausrichtung bleiben.
- E-Mail-Rahmen in der Schrift Raleway (Ersatzschriften Segoe UI, Arial, wenn Raleway beim Empfänger fehlt).

## 0.11.0 – 2026-12-03 (API-Stand 11)

### Neu
- **Bildbearbeitung für alle Plugins:** Nach der Bildwahl öffnet sich ein Dialog, in dem man den **Ausschnitt** wählt (Rahmen verschieben, an den Ecken größer/kleiner ziehen, Regler „Größe“, „Drehen“, „Größtmöglich“; auch mit Tastatur und am Handy). Das Bild wird im Browser auf die **Zielgröße** gebracht (nie hochskaliert) und erst dann hochgeladen – kleinere Dateien, gleiche Bildausschnitte überall. Ist der Ausschnitt kleiner als empfohlen, erscheint eine Warnung.
- **Bildformate** mit empfohlener Größe, angezeigt bei jedem Upload: Foto Bustyp 1600 × 900 (16:9), Foto Fahrzeug 1600 × 800 (2:1), Sitzplan als Bild und Logo frei (höchstens 1600 × 1600 bzw. 600 × 300, PNG mit Transparenz bleibt). Module melden eigene Formate an.
- In der Mediathek (Bustypen, Fahrzeuge, Logo unter Einstellungen): Bild wählen oder hochladen → zuschneiden → wird als **neues Bild** in der Mediathek gespeichert, das Original bleibt erhalten. Bilder, die schon genau passen, werden ohne Dialog übernommen.
- Neue Funktionen `ldm_bildformat_registrieren`, `ldm_bildformat`, `ldm_bildformate`; Skript und Stil `ldm-bildbearbeitung` (JavaScript `LdmBild.bearbeiten`, `LdmBild.ausMediathek`, `LdmBild.hinweis`).

## 0.10.0 – 2026-12-03 (API-Stand 10)

### Neu
- **Ledermair-Design für die Website:** Stylesheet `ldm-marke` (Schrift Raleway lokal, Ledermair-Farben als Variablen `--ldm-…`, Überschriften in Türkis). Module binden es ein und setzen die Klasse `.ldm-marke` auf ihr Hauptelement. Genutzt von Sofortangebot, Wienwochen-Baukasten und Oldtimer – gleiche Werte wie Reiseverwaltung, Ausflugsziele und Tirol erFAHREN.

## 0.9.0 – 2026-12-03 (API-Stand 9, Datenbank-Stand 6)

### Neu
- **Einsatzzeitraum am Bustyp:** unter Ledermair › Bustypen › Verwendung „Einsatzzeitraum (jedes Jahr)“ von TT.MM. bis TT.MM., z. B. Oldtimer 15.04. bis 31.10. Leer = ganzjährig. Auch über den Jahreswechsel möglich (z. B. 01.11. bis 31.03.). Die Bustyp-Liste zeigt „nur 15.04.–31.10.“.
- `ldm_bustypen()` / `ldm_bustyp()` liefern `saison_von` und `saison_bis` (MM-TT, leer = ganzjährig).
- Neue Funktion `ldm_bustyp_im_einsatz( $id, $datum )`: Ist der Bustyp an diesem Tag im Einsatzzeitraum?

### Achtung
- Zwei neue Spalten in `wp_ldm_bustypen` (automatisch beim Update). Bestehende Bustypen bleiben ganzjährig. Bisher berücksichtigt nur das Oldtimer-Modul den Zeitraum.

## 0.8.0 – 2026-12-03 (API-Stand 8, Datenbank-Stand 5)

### Neu
- **Pauschale am Bustyp:** neue Felder „Pauschale je Einsatz“ (€ netto) und „In der Pauschale enthalten“ (Stunden, km) unter Ledermair › Bustypen › Preise. Darüber gelten „Preis pro km“ und „Preis pro Einsatzstunde“. Gedacht für die Oldtimer (z. B. 6 h inkl. 100 km); andere Bustypen lassen die Felder leer.
- Modul **Oldtimer** (`ot`) in der Auswahl „In Modulen wählbar“.
- `ldm_bustypen()` / `ldm_bustyp()` liefern zusätzlich `pauschale_stunden` und `pauschale_km`, mit `mit_preisen` auch `pauschale`.
- Neue Funktion `ldm_bustyp_werte_uebernehmen( $id, $werte )`: Ein Modul kann bei seiner Umstellung Werte einmalig in einen Bustyp übernehmen. Es füllt nur leere Felder und überschreibt nie, was im Core eingetragen ist.

### Achtung
- Die Tabelle `wp_ldm_bustypen` bekommt drei Spalten; das passiert beim Update automatisch. Bestehende Bustypen bleiben unverändert (Pauschale 0 = keine Pauschale).

## 0.7.0 – 2026-12-02 (API-Stand 7, Datenbank-Stand 4)

### Neu
- **Ledermair › Rabattcodes:** Rabattcodes und Gutscheine für alle Module an einer Stelle.
  - Arten: Prozent, Betrag, Gutschein mit Guthaben, Freikarten, kostenlose Kilometer, Anfahrt kostenlos.
  - **Gilt in:** Auswahl der Bereiche (z. B. nur Reisebuchung); ohne Haken überall, wo die Art möglich ist. Module können zusätzliche Einschränkungen anbieten (Reisebuchung: nur für eine bestimmte Reise).
  - Zeitraum, höchstens so viele Einlösungen, Notiz, aktiv/inaktiv, Zufallscode für Gutscheine.
  - Übersicht der Einlösungen je Code (Bereich, Buchungs-/Anfragenummer, Betrag; zurückgenommene sind markiert).
  - Neues Recht `ldm_rabatte_bearbeiten` (Administrator:innen und Rolle „Ledermair Team“).
- Neue Funktionen: `ldm_rabatt_pruefen`, `ldm_rabatt_einloesen`, `ldm_rabatt_zuruecknehmen`, `ldm_rabatt_anlegen`, `ldm_rabatt_loeschen`; Filter `ldm_rabatt_einschraenkungen`; bei `ldm_modul_registrieren` die optionale Angabe `rabattarten`.
- **Einheitliches Ledermair-Design** im WordPress-Admin für alle Seiten unter „Ledermair“ – Core und Module: Schrift Raleway, Ledermair-Türkis, runde Knöpfe, Tabellen, Reiter und Formulare im gleichen Stil wie die Reiseverwaltung.

### Behoben
- Auf Seiten der Module klappte das Menü „Ledermair“ zu (WordPress hat das aktive Hauptmenü beim Zeichnen neu ermittelt). Jetzt bleibt „Ledermair“ offen und das Modul markiert.

## 0.6.0 – 2026-12-01 (API-Stand 6)

### Neu
- **Nur noch ein Menü „Ledermair“.** Module nennen bei der Anmeldung ihr eigenes Hauptmenü (`ldm_modul_registrieren`, neue optionale Angabe `menue`). Der Core blendet dieses Hauptmenü aus und zeigt das Modul als einen Punkt unter „Ledermair“ – zwischen „Probe-Rechner“ und „E-Mail“, in der Reihenfolge Reisebuchung, Sofortangebot, Tirol erFAHREN, Ausflugsziele & Incentives, Wienwochen-Baukasten.
- **Reiter je Modul:** Oben auf jeder Seite eines Moduls stehen dessen Unterseiten als Reiter (z. B. Buchungen · Reisen · Sitzpläne … · Einrichtung). Die aktive Seite ist markiert, im Menü links bleibt „Ledermair › Modul“ hervorgehoben.
- Benutzer sehen nur die Reiter, für die sie das Recht haben. Der Menüpunkt führt zur ersten erlaubten Seite.

### Geändert
- Die bisherigen Verweise der Module unter „Ledermair“ (Hook `ldm_admin_menue`) werden durch die neuen Punkte ersetzt, damit nichts doppelt steht.

## 0.5.0 – 2026-12-01 (API-Stand 5, Datenbank-Stand 3)

Alle E-Mails der Suite zentral verwalten, mit WYSIWYG-Editor.

### Neu
- **Editor wie in einem Textprogramm** (WordPress-Editor) für jede E-Mail-Vorlage: fett, kursiv, Farbe, Listen, Links, Überschriften, Bilder aus der Mediathek. Unter „Text“ lässt sich das HTML direkt bearbeiten.
- **Platzhalter-Knöpfe:** Ein Klick fügt `{platzhalter}` an der Schreibmarke ein – im Betreff oder im Text. Mit der Maus darauf zeigen erklärt den Platzhalter.
- **Empfänger je Vorlage:** Bei E-Mails an das Team steht die Adresse direkt in der Vorlage (mehrere mit Komma). Leer = „Benachrichtigungen an“ aus den Einstellungen. Bei jeder Vorlage optional **Kopie (BCC) an**, z. B. für die Ablage.
- **Vorschau und „Test an mich senden“** zeigen den Stand im Editor, auch ungespeichert.
- **Liste nach Modul gruppiert** mit Filter je Modul und Zwischenüberschriften („An Kund:innen“, „An das Team“ …).
- **Versandprotokoll mit Spalte „Bezug“** (Buchungs- bzw. Anfragenummer), auch danach suchbar.
- **Signatur und Fußzeile** unter Einstellungen › E-Mail ebenfalls mit Editor.
- Neue Funktionen für Module (API-Stand 5):
  - `ldm_mail_vorbereiten( $vorlage, $platzhalter, $optionen )` – Betreff und Text ausgefüllt, ohne zu senden (z. B. um eine Zahlungserinnerung vor dem Versand zu bearbeiten).
  - `ldm_mail_vorlage_uebernehmen( $schluessel, $daten )` – im Modul angepasste Texte und Empfänger einmalig übernehmen. Wirkt nur, solange die Vorlage im Core nie gespeichert wurde.
  - `ldm_mail_vorlagen_url( $modul )` – Link auf die Seite „E-Mail“, gefiltert auf ein Modul.
- Erweiterungen bestehender Funktionen (nur neue, optionale Angaben):
  - `ldm_mail_vorlage_registrieren`: `format` („html“) und `gruppe`.
  - `ldm_mail`: Optionen `betreff`, `inhalt` (vorher bearbeitet) und `bezug`. Bei Vorlagen an das Team darf die Adresse leer bleiben.

### Geändert
- Vorlagen werden als HTML gespeichert. Texte ohne HTML (Module bis API 4, Änderungen aus 0.4.0) werden automatisch in Absätze umgewandelt.
- „Zurücksetzen“ setzt nur Betreff und Text zurück; Empfänger und Ein/Aus bleiben.
- Die Textfassung jeder E-Mail (für Programme ohne HTML) entsteht aus dem HTML, inkl. Links und Listen.

## 0.4.0 – 2026-12-01 (API-Stand 4)

Zentrale E-Mail laut Architektur 5.5.

### Neu
- **Ledermair › E-Mail** mit drei Reitern:
  - **Vorlagen:** Die Module melden ihre E-Mails hier an. Das Team passt Betreff und Text an, schaltet einzelne E-Mails ab, sieht eine Vorschau und kann auf den Standardtext zurücksetzen.
  - **Versandprotokoll:** wer, wann, an wen, Betreff, versendet ja/nein mit Fehlertext. Mit Suche; alte Einträge werden nach der eingestellten Zahl von Tagen gelöscht (Standard 365).
  - **Testnachricht:** zeigt, wie E-Mails beim Empfänger ankommen.
- **Einheitlicher Rahmen** für alle E-Mails: Logo, Markenfarbe, Signatur, Fußzeile (Firma, Adresse, Telefon, E-Mail) und im Testmodus ein Hinweis „Testsystem“. Neben dem HTML wird immer auch eine reine Textfassung mitgeschickt.
- **Einstellungen › E-Mail:** neue Felder Signatur, Fußzeile und Aufbewahrung des Versandprotokolls.
- **Neue Funktionen** (API-Stand 4) und Filter:
  - `ldm_mail_vorlage_registrieren()` meldet eine Vorlage an.
  - `ldm_mail()` versendet über `wp_mail`. Platzhalter werden im HTML maskiert; fertiges HTML (z. B. eine Tabelle) geht über die Option `html`. Weitere Optionen: Antwort-an, BCC, Anhänge.
  - `ldm_mail_rahmen()` rahmt eigene HTML-Mails von Modulen ein.
  - Filter `ldm_mail_platzhalter`. Standard-Platzhalter: `{firma}`, `{telefon}`, `{email}`, `{adresse}`, `{website}`, `{signatur}`, `{datum}`.
- Neue Tabelle `wp_ldm_mail_log` (Datenbank-Version 2).

## 0.3.0 – 2026-12-01 (API-Stand 3)

### Neu
- **Übersicht › Shortcodes:** Die Übersicht unter „Ledermair“ listet alle Shortcodes der Suite. Zu jedem Shortcode zeigt sie Modul, Zweck, Optionen und ein Beispiel, jeweils mit Knopf „Kopieren“. Außerdem steht dort, auf welchen Seiten der Shortcode schon steht (auch bei Elementor-Seiten).
- `ldm_shortcodes()`: Liste der Shortcodes für Module. Module melden ihre Shortcodes über den optionalen Schlüssel `shortcodes` bei `ldm_modul_registrieren()` an. Für Plugins, die das noch nicht tun, kennt der Core die Shortcodes der Suite selbst. Weitere lassen sich über den Filter `ldm_shortcodes` ergänzen.
- `ldm_route()`: neue Option `nur_schaetzung`. Sie rechnet bewusst nur mit der Luftlinie, ohne Abfrage beim Routenplaner, z. B. für Preis-Übersichten mit vielen Zielen (Tirol erFAHREN).

## 0.2.0 – 2026-12-01 (API-Stand 2)

Stufe 2 laut Architektur: **Routenberechnung und Standard-Kalkulation** (Logik des Sofortangebots).

### Neu
- **Route** (`ldm_route`): OpenRouteService mit Busprofil. Je Abschnitt liefert sie km, Fahrzeit, km je Land, Maut-km je Land, km auf der A12 und erkannte Sondermaut-Strecken.
  - Ohne Schlüssel oder bei Ausfall schätzt sie über die Luftlinie (Umwegfaktor, Durchschnittsgeschwindigkeit, Autobahnanteil) und gibt einen Hinweis aus.
  - Ergebnisse werden 30 Tage zwischengespeichert.
- **Adresssuche** (`ldm_adresse_suchen`) über OpenStreetMap/Photon. Treffer in der Nähe des Betriebshofs kommen zuerst.
- **Feiertage und Zuschläge** (`ldm_feiertag`, `ldm_zuschlaege`): österreichische Feiertage inkl. Ostern, Pfingsten, Fronleichnam und zusätzlicher Feiertage. Je Tag gilt max(Wochentag, Feiertag) + Saison, über mehrere Tage der Durchschnitt.
- **Lenkzeit** (`ldm_lenkzeit`): Pausen nach den eingestellten Regeln. Stopps können als Pause zählen, die Wartezeit am Ziel ebenso. Dazu Rüstzeit, Einsatzzeit und 1 oder 2 Fahrer:innen.
- **Einsatzplanung** (`ldm_einsatzplanung`) mit den Varianten Tagesfahrt, „Bus bleibt vor Ort“ und „Leerfahrten“.
- **Maut** (`ldm_maut`): nach Land und Achsen, eigener AT-Satz je Bustyp, Zuschlag A12 Unterinntal, Sondermaut per Prüfpunkt auf der Route oder per Ortsname.
- **Buskosten** (`ldm_buskosten`): km, Stunden bzw. Tagessatz, optionaler Grundpreis, Mindestpreis, Zuschläge, optionaler Nachtzuschlag, zweite:r Fahrer:in, Übernachtung und Maut. Die Umsatzsteuer wird nach km je Land gewichtet. Jede Zeile erscheint im Rechenweg. Filter `ldm_buskosten`.
- **Fahrtkosten** (`ldm_fahrtkosten`): km × €/km + Zeit × €/Std., ohne Mindestpreis und ohne Zuschläge (für die Anfahrt bei Tirol erFAHREN).
- **Gesamtkalkulation** (`ldm_kalkulation`): Busauswahl, Einsatzplanung und Kosten je Variante. Die günstigste Variante gewinnt.
- **Probe-Rechner** (Ledermair › Probe-Rechner): eine Fahrt mit echten Adressen rechnen und den Rechenweg sehen.
- **Einstellungen › Route & Adresssuche**:
  - OpenRouteService-Schlüssel. Er wird nie angezeigt und ist alternativ als Konstante `LDM_ORS_KEY` möglich.
  - Fahrzeitfaktor, Länder, Server-Adressen.
  - Knopf „Verbindung testen“.
- **Kalkulation › Betriebshof**: Adresssuche trägt die Koordinaten ein.
- **Sondermaut-Strecken**: Prüfpunkt (Breite, Länge, Umkreis) wie im Sofortangebot.
- **Import**: Sondermaut-Prüfpunkte aus dem Sofortangebot. Gleichnamige Strecken werden zusammengeführt. Der OpenRouteService-Schlüssel und der Fahrzeitfaktor lassen sich aus den Modulen übernehmen.

### Geprüft
- **Vergleichstest:** 20 Beispielfahrten liefern im Core denselben Nettopreis, denselben Bus und dieselbe Variante wie das Sofortangebot 0.7.0. Abgedeckt sind Tagesfahrten, Feiertag, Saison, zweite:r Fahrer:in, nicht machbare Fahrten, Stopps, mehrtägig mit und ohne Leerfahrten, mehrere Busse, Maut DE/IT, Tagessatz und 3 Achsen.
- Die Auswertung einer OpenRouteService-Antwort (km, Fahrzeit, Maut-km je Land, Sondermaut) ist identisch mit dem Sofortangebot.

### Achtung – bewusste Unterschiede zum Sofortangebot
- **Zuschlag A12 Unterinntal** (Standard 25 %, unter Kalkulation › Maut) kommt neu dazu. Wer exakt wie das Sofortangebot rechnen will, stellt ihn auf 0 %.
- **Umsatzsteuer:** Das Sofortangebot rechnet pauschal 10 %, der Core gewichtet nach km je Land. Bei Fahrten ins Ausland wird der Bruttobetrag dadurch niedriger. Die Sätze für DE, IT und CH bitte mit der Steuerberatung klären.
- Die Module nutzen die Kalkulation erst nach ihrer Umstellung (zuerst das Sofortangebot).

## 0.1.0 – 2026-12-01 (API-Stand 1)

Erste Version – Stufe 1 laut Architektur (Fuhrpark, Sätze, Einstellungen, Import). Noch keine Preisberechnung.

### Neu
- Admin-Menü **„Ledermair“** mit Übersicht, Bustypen, Fahrzeuge, Kalkulation, Einstellungen und Import. Module hängen ihre Seiten über den Hook `ldm_admin_menue` darunter ein.
- **Bustypen** (womit gerechnet wird): Sitze, Achsen, €/km, €/Std., Mindestpreis, Tagessatz, optional Grundpreis, Fahrer-Übernachtung, Fahrerstunde, Tagespauschale vor Ort, eigener Mautsatz AT, Grundausstattung, Foto, Kurztext, „in welchen Modulen wählbar“. Fester, unveränderlicher Schlüssel (z. B. `reisebus-50`).
- **Fahrzeuge** (die konkreten Busse) mit **Sitzplan-Editor** im Format der Reisebuchung (Reihen à 5 Felder: Sitz, Reiseleitung, Tür, WC, leer), Vorlagen, automatischer Platznummerierung, Warnung bei abweichender Sitzzahl zum Bustyp.
- **Kalkulationssätze**: Betriebshof, USt. je Land, Zeiten, Lenk- und Einsatzzeiten, Wochentags-/Feiertags-/Nachtzuschlag, zusätzliche Feiertage, Saisonen, Mauttabelle (Land × Achsen), A12-Zuschlag, Sondermaut-Strecken, Schätzwerte ohne Routenplaner. Startwerte = Platzhalter des Sofortangebots. Sicherung des vorherigen Stands mit „Wiederherstellen“. Hinweis im Admin, solange nicht als „geprüft“ markiert.
- **Einstellungen**: Firma, Kontakt, Benachrichtigungs-Adresse, Absender, Bankverbindung, AGB/Datenschutz mit Versionsnummer, Markenfarbe, Logo, Testmodus, „Daten beim Löschen entfernen“.
- **Import-Assistent** (liest nur, ändert keine Moduldaten): Busse aus Reisebuchung (→ Fahrzeuge mit identischem Sitzplan und Foto-Kopie), Sofortangebot, Tirol erFAHREN und Wienwochen (→ Bustypen); Zuordnen statt Anlegen für doppelte Busse; Kalkulationssätze aus Sofortangebot bzw. Betriebshof/Sondermaut aus Tirol erFAHREN; Protokoll.
- **Rechte**: `ldm_zugang`, `ldm_fuhrpark_bearbeiten`, `ldm_saetze_bearbeiten`, `ldm_einstellungen_bearbeiten`. Neue Rolle **„Ledermair Team“** (Menü sehen, Fuhrpark pflegen, Bilder hochladen).
- **Öffentliche Funktionen (API-Stand 1)**: `ldm_core_version()`, `ldm_core_api()`, `ldm_einstellung()`, `ldm_modul_registrieren()`, `ldm_ausstattung_liste()`, `ldm_bustypen()`, `ldm_bustyp()`, `ldm_fahrzeuge()`, `ldm_fahrzeug()`, `ldm_busplanung()`, `ldm_saetze()`, `ldm_import_zuordnung()`.
- **Hooks**: `ldm_module_registrieren`, `ldm_core_geladen`, `ldm_admin_menue`, `ldm_bustyp_gespeichert`, `ldm_bustyp_geloescht`, `ldm_fahrzeug_gespeichert`, `ldm_fahrzeug_geloescht`, `ldm_saetze_gespeichert`, `ldm_einstellungen_gespeichert`; Filter `ldm_ausstattung_liste`, `ldm_bustyp_loeschen_erlaubt`, `ldm_fahrzeug_loeschen_erlaubt`, `ldm_sitzplan_aendern_erlaubt`.

### Achtung
- Die Module nutzen den Core in dieser Version noch **nicht**. Bis zu ihrer Umstellung pflegen sie ihre Busse weiter selbst.
- Saisonen über den Jahreswechsel (z. B. 20.12.–06.01.) werden gespeichert; ausgewertet werden sie ab Core 0.2 (Kalkulation).
