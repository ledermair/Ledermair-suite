# Anleitung – Ledermair Oldtimer 1.3

## Einrichten (zuerst auf wordpress.webscrew.de)
1. **Ledermair Suite Core** ab **0.9.0** muss aktiv sein (zuerst den Core aktualisieren).
2. Plugin-ZIP hochladen und aktivieren. Es erscheint unter **Ledermair › Oldtimer**.
3. **Ledermair › Bustypen** – hier stehen **alle Preise**. Beim Steyr-Bus und beim Chrysler (ggf. neu anlegen: Plätze, Foto, Kurztext):
   - unter „In Modulen wählbar“ **Oldtimer** anhaken (beim Steyr den Haken „Reisebuchung“ behalten),
   - unter „Preise“: **Pauschale je Einsatz** (netto), **In der Pauschale enthalten** (z. B. 6 Stunden, 100 km), **Preis pro km** (Mehrkilometer) und **Preis pro Einsatzstunde** (Mehrstunden),
   - unter „Verwendung“: **Einsatzzeitraum** (Sommersaison 15.04. bis 31.10.; leer = ganzjährig).
4. **Ledermair › Fahrzeuge:** Gibt es je Oldtimer ein Fahrzeug? Die Anzahl der Fahrzeuge eines Typs bestimmt, wie viele Einsätze gleichzeitig möglich sind (ohne Fahrzeug: 1).
5. **Ledermair › Oldtimer › Einstellungen:** In der Übersicht muss bei jedem Oldtimer „✓ ja“ stehen. Dazu Zählweise, Puffer und Vorlauf prüfen.
6. Eine Seite anlegen, z. B. „Oldtimer mieten“, mit dem Shortcode `[ledermair_oldtimer]`. Nur ein Fahrzeug: `[ledermair_oldtimer fahrzeug="oldtimer-steyr-28"]` (Schlüssel siehe Bustypen).
7. **Ledermair › E-Mail** (Filter „Oldtimer“): Texte ansehen, ggf. anpassen.
8. Probe-Anfrage schicken, im Backend ansehen, im Kalender prüfen – auch am Handy.

## So rechnet das Formular
- Pauschale mit den enthaltenen Stunden und km – je Oldtimer aus dem Core (Bustyp).
- Mehrkilometer: jeder km über den enthaltenen × Preis pro km des Bustyps.
- Mehrstunden: jede angefangene Stunde über den enthaltenen × Preis pro Einsatzstunde des Bustyps. Fehlt der Stundensatz, steht „im Angebot“.
- Standard: Kilometer und Zeit zählen **ab/bis Betriebshof** (Anfahrt und Heimfahrt sind dabei). Umstellbar auf „ab Abholort“.
- Angezeigt wird der Richtpreis inkl. USt. (Satz Österreich aus dem Core).

## So wählt der Kunde Tag und Uhrzeit (ab 1.3)
1. Im Monatskalender den Tag antippen – der Kalender schaltet auf die **Tagesansicht** im 30-Minuten-Raster um.
2. Grau = schon reserviert, weiß = frei.
3. Zuerst die **Abholzeit** antippen, dann die **letzte halbe Stunde** der Fahrt (z. B. 10:00 und 18:00 → 10:00–18:30).
4. Beginn und Ende stehen sofort unten im Formular. Ändern geht durch erneutes Antippen oder direkt in den Feldern.
Raster und Uhrzeiten der Tagesansicht: Oldtimer › Einstellungen › Kalender.

## Saison
- Außerhalb des Einsatzzeitraums sind die Tage im Kalender ausgegraut, darüber steht ein Hinweis mit der Telefonnummer. Online-Anfragen für diese Tage nimmt das System nicht an.
- Sonderwunsch im Winter: Das Team kann eine bestehende Anfrage im Backend trotzdem auf einen Tag außerhalb der Saison legen.

## Reservierung
- Jede Anfrage reserviert sofort: von der Abfahrt am Betriebshof bis zur Rückkehr, plus Puffer.
- Auf der Website sieht man nur „reserviert 09:00–19:50“ – keine Namen.
- **Abgesagt** gibt die Zeit wieder frei. Alle anderen Status halten sie.
- Wird der Oldtimer anderweitig gebraucht (Wartung, Reise in der Reisebuchung, telefonische Buchung): **Kalender › Sperrzeit eintragen**.
- Beim Ändern von Tag oder Uhrzeit im Backend prüft das System Überschneidungen; „trotzdem speichern“ überstimmt das.

## Buchung bestätigen
Anfrage öffnen → Status „Gebucht“ → Preis aus dem Angebot eintragen → „Bestätigung senden“ anhaken → Speichern.
