# Changelog – Ledermair Sofortangebot

## 1.4.0 – 2026-12-03

### Geändert
- **Ledermair-Design** wie www.ledermair-reisen.at bzw. die Reiseverwaltung: Schrift Raleway, Ledermair-Türkis, Überschriften in Dunkeltürkis, runde Knöpfe, größere Rundungen. Schrift und Farben kommen aus dem Core (Stylesheet „ldm-marke“, ab Core 0.10.0); ohne Core gelten dieselben Werte als Standard. Bisher übernahm das Formular die Farben des WordPress-Themes.

## 1.3.0 – 2026-12-02

### Neu
- **Route als Liste wie bei Google Maps:** Abfahrtsort (A), Zwischenziele, Ziel und die Stopps der Rückfahrt stehen untereinander in Fahrtreihenfolge, mit Buchstaben A, B, C …
- **Zwischenziele verschiebbar:** am Griff ⠿ ziehen (Maus, Finger, Stift) – auch von der Hin- auf die Rückfahrt und zurück. Per Tastatur: Griff anwählen, Pfeil hoch/runter.
- **Fahrplan im Ergebnis:** Abfahrtszeit, Ankunft und Weiterfahrt an jedem Zwischenziel und Ankunft am Ziel – für Hin- und Rückfahrt. Gesetzliche Lenkpausen (Werte aus dem Core) werden eingerechnet und als eigene Zeile gezeigt; Ankunft am Folgetag mit Datum. Auch im Ausdruck.
- REST-Antwort der Berechnung: neues Feld `timetable` (optional, bestehende Felder unverändert).

### Geändert
- Die Auswahl „auf der Hinfahrt / auf der Rückfahrt“ je Stopp entfällt – die Richtung ergibt sich aus der Position in der Liste. Es gibt je einen Knopf „+ Zwischenziel auf der Hinfahrt“ und „+ Stopp auf der Rückfahrt“.

## 1.2.0 – 2026-12-01

### Geändert
- Das Menü „Sofortangebot“ steht jetzt unter **Ledermair › Sofortangebot** (ab Core 0.6.0); Anfragen, Einstellungen und Probe-Rechner erscheinen als Reiter oben.
- Mit einem älteren Core (vor 0.6.0) bleibt das eigene Hauptmenü wie bisher.

## 1.1.0 – 2026-12-01

### Neu
- **E-Mails zentral unter Ledermair › E-Mail** (ab Core 0.5.0): „Bestätigung der Anfrage“ an den Kunden und „Neue Anfrage (an das Team)“ mit Rechenweg. Tabellen (Fahrt, Kontakt, Kalkulation) kommen als Platzhalter in den Text.
- Einmalige Übernahme: „Empfänger der Anfragen“ wird zur Team-Adresse der Vorlage; war „Bestätigung an Kunden“ aus, ist die Vorlage abgeschaltet.

### Geändert
- Unter Einstellungen › Anfragen entfallen die E-Mail-Felder (Empfänger, Absender, Kontaktdaten, Bestätigung); stattdessen ein Hinweis mit Link. Die bisherigen Werte bleiben gespeichert.

## 1.0.0 – 2026-12-01

Umstellung auf den **Ledermair Suite Core** (ab 0.2.0, API-Stand 2). Das Plugin braucht jetzt den Core.

### Geändert
- Busse, Preise, Zuschläge, Saisonen, Lenkzeiten, Maut, Betriebshof, MwSt. und der OpenRouteService-Schlüssel kommen aus dem Core (Ledermair → Bustypen / Kalkulation / Einstellungen). Im Sofortangebot werden sie nicht mehr gepflegt.
- Route und Ortssuche laufen über `ldm_route()` und `ldm_adresse_suchen()` (Zwischenspeicher im Core).
- Die Kalkulation läuft über `ldm_kalkulation()` (Modul `sa`). Das Ergebnis ist bei gleichen Sätzen centgenau gleich wie in 0.7.0 (Vergleichstest mit 22 Fällen).
- Einstellungen: Reiter „Routing“, „Fuhrpark“, „Zuschläge“, „Fahrer“ und „Maut“ entfallen. Neu ist der Reiter „Fuhrpark & Sätze (Core)“ mit Verweisen in den Core, einer Übersicht der freigegebenen Busse und der Adresse der Kartenbilder. „Spanne & Grenzen“ enthält nur noch Preisspanne, max. Busse, Vorlauf und Höchstdistanz.
- MwSt.: Satz aus dem Core, nach Kilometern je Land gewichtet (in 0.7.0 pauschal).
- Rechenweg: neue Zeilen „Grundpreis“, „Nachtzuschlag“ und Maut-Zuschlag „A12 Unterinntal“, wenn sie im Core eingestellt sind.
- Ohne aktiven Core: Hinweis im Admin, das Formular zeigt keine Preise, sondern lädt zur Anfrage ein.

### Unverändert
- Formular, Shortcode und Block, Preisspanne mit Rundung, Aufpreise für größere Busse, Verfügbarkeitskalender mit Anmiet-Aufschlag, Extras (Anhänger usw.), Zwischenstopps, flexible Termine, Anfragen, E-Mails und Webhook.
- Die gespeicherten Werte von 0.7.0 bleiben in der Datenbank (für ein Zurückgehen auf 0.7.0).

### Entfernt
- Eigene Rechen- und Routing-Klassen (OpenRouteService-Client, Photon, Einsatzplanung, Busauswahl, Zuschläge, Feiertage, Maut).
