# Changelog – Ledermair Oldtimer

Neuester Eintrag oben. Versionen: Haupt.Neben.Fix.

## 1.4.0 – 2026-12-09

### Geändert
- **Klar als unverbindliche Anfrage erkennbar:** Hinweis oben im Formular („Unverbindliche Anfrage – noch keine Buchung …“), Knopf „Unverbindlich anfragen“ mit Erklärung darunter, Danke-Meldung und E-Mail an den Kunden sagen ausdrücklich, dass es noch keine Buchung ist und erst mit Annahme des Angebots und der Buchungsbestätigung verbindlich wird. Der Termin heißt „vorgemerkt“, im Kalender stehen fremde Termine als „belegt“.
- E-Mail „Anfrage: Bestätigung an den Kunden“: Betreff „Ihre unverbindliche Oldtimer-Anfrage …“, Richtpreis als „unverbindlich“ bezeichnet.

### Neu
- **Stornobedingungen aus dem Core** (ab Core 0.15.0; Standard „Mietbus mit Kapitän“, unter Oldtimer › Einstellungen wählbar): aufklappbar im Formular, in der Eingangsbestätigung und in der Buchungsbestätigung (Platzhalter `{stornobedingungen}`).
- **Stornierung einer gebuchten Fahrt:** Wird eine „Gebucht“-Anfrage auf „Abgesagt“ gestellt, wählt man „Absage durch den Kunden“ (Stornogebühr laut Stornobedingungen, vorausgefüllt und änderbar) oder „Absage durch uns“ (keine Kosten). Neue E-Mail-Vorlage „Gebuchte Fahrt storniert“ mit der Gebühr; die Gebühr steht danach in der Anfrage.

### Achtung
- Neue Spalten `storno_gebuehr`, `storno_text` (Datenbank-Stand 2). Wer die Texte unter Ledermair › E-Mail angepasst hat, behält seine Fassung – dort ggf. selbst „unverbindlich“ und `{stornobedingungen}` ergänzen.

## 1.3.1 – 2026-12-03

### Geändert
- Schrift Raleway und Farben aus dem Ledermair-Design des Core (Stylesheet „ldm-marke“, ab Core 0.10.0) – wie Sofortangebot und Wienwochen-Baukasten.

## 1.3.0 – 2026-12-03

### Neu
- **Tagesansicht im 30-Minuten-Raster:** Nach dem Antippen eines Tages schaltet der Kalender auf diesen Tag um (06:00–24:00). Freie Zeiten sind weiß, reservierte grau schraffiert (inkl. An-/Rückfahrt der anderen Fahrt und Puffer).
- Zeit wählen mit zwei Klicks: zuerst die Abholzeit, dann die letzte halbe Stunde der Fahrt. Der Bereich wird farbig markiert, und **Beginn und Ende werden automatisch ins Formular übernommen** (die Felder leuchten kurz auf). Liegt eine Reservierung dazwischen, wird die angetippte Zeit zum neuen Beginn.
- In der Tagesansicht: Pfeile zum vorherigen/nächsten buchbaren Tag (über Monatsgrenzen hinweg) und „zurück zur Monatsansicht“.
- Werden Beginn oder Ende von Hand geändert, zieht die Tagesansicht mit.
- Einstellungen › Kalender: „Tagesansicht“ mit Raster (15, 30 oder 60 Minuten, Standard 30) und Uhrzeit von–bis (Standard 6–24 Uhr). Das Raster gilt auch für die Uhrzeitfelder; die bisherige Einstellung „Uhrzeiten im Raster“ entfällt.

## 1.2.0 – 2026-12-03

### Neu
- **Nur in der Saison buchbar:** Hat der Oldtimer im Core einen Einsatzzeitraum (z. B. Steyr 15.04.–31.10.), sind Tage außerhalb im Kalender ausgegraut und nicht wählbar. Über dem Kalender steht „Der Oldtimer Steyr fährt von 15. April bis 31. Oktober. Für Sonderwünsche außerhalb der Saison rufen Sie uns bitte an: …“. Die Karte des Oldtimers zeigt „Saison 15.04.–31.10.“.
- Liegt heute außerhalb der Saison, öffnet der Kalender gleich beim ersten buchbaren Monat.
- Der Server lehnt Online-Anfragen außerhalb der Saison ab. Das Team kann im Backend Termine trotzdem auf einen Tag außerhalb legen (Sonderwunsch).
- Einstellungen › Übersicht: Spalte „Saison“.

### Achtung
- Braucht **Ledermair Suite Core 0.9.0** (API-Stand 9).

## 1.1.0 – 2026-12-03

### Geändert
- **Alle Preise im Core:** Pauschale, enthaltene Stunden und Kilometer stehen jetzt beim Bustyp unter Ledermair › Bustypen › Preise (neu in Core 0.8.0) – wie €/km und €/h. Jeder Oldtimer kann ein eigenes Paket haben (z. B. Steyr 6 h / 100 km, Chrysler 4 h / 80 km).
- Einstellungen › „Oldtimer und Pauschalen“ ist nur noch eine Übersicht mit Links in den Core. Die Felder „Pauschale“, „buchbar“, „Stunden inklusive“ und „Kilometer inklusive“ entfallen.
- Online buchbar ist ein Oldtimer, wenn er im Core aktiv ist, „Oldtimer“ angehakt hat und eine Pauschale mit enthaltenen Stunden hat.

### Achtung
- Braucht **Ledermair Suite Core 0.8.0** (API-Stand 8). Mit älterem Core erscheint ein Hinweis, und das Formular ist nicht verfügbar.
- Beim ersten Aufruf nach dem Update werden die bisher hier eingetragenen Pauschalen einmalig in die Bustypen übernommen (nur in leere Felder). Die alten Werte bleiben ruhend gespeichert.

## 1.0.0 – 2026-12-03

### Neu
- Neues Modul der Ledermair Business Suite (Kürzel `ot`, braucht Ledermair Suite Core ab 0.6.0 / API 6; ab 1.1.0 Core 0.8.0).
- **Anfrageformular** (Shortcode `[ledermair_oldtimer]`, optional `fahrzeug="…"`): Oldtimer wählen → Tag im Kalender → Beginn, Ende, Anlass, Personen → Abholung, bis zu 5 Stationen, Ende der Fahrt → Richtpreis → Kontaktdaten → Anfrage.
- **Pauschale** je Oldtimer (Standard: 6 Stunden inkl. 100 km). Darüber automatisch: Mehrkilometer × €/km und jede angefangene Mehrstunde × €/h – beide Sätze aus dem Core-Bustyp. Kilometer und Zeit zählen wahlweise ab/bis Betriebshof (Standard) oder ab dem Abholort. Route über den Core.
- **Reservierung nach Zeitfenster:** Jede Anfrage blockt sofort ihr Zeitfenster – Abfahrt am Betriebshof bis Rückkehr, jeweils plus Puffer (Standard 60 min). Im Kalender der Website erscheinen diese Zeiten als „reserviert“ (ohne Kundendaten); ein zweiter Einsatz am selben Tag davor oder danach bleibt möglich. Überschneidungen werden auf dem Server abgelehnt, auch bei gleichzeitigen Anfragen.
- **Backend** unter Ledermair › Oldtimer: Anfragen (Status Neu, In Bearbeitung, Angebot gesendet, Gebucht, Abgesagt; „Abgesagt“ gibt den Termin frei), Kalender für alle Oldtimer mit Sperrzeiten (Wartung, Einsatz in der Reisebuchung …), Einstellungen (Pauschalen, inkl. Stunden/km, Zählweise, Puffer, Vorlauf, Anlässe).
- **E-Mails** zentral unter Ledermair › E-Mail: Bestätigung an den Kunden, Anfrage an das Team (mit Rechenweg), „Buchung bestätigt“.
- Meldet neue Anfragen über `ldm_anfrage_eingegangen` (Nummer `OT-JJJJ-0001`).
