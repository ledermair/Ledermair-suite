# Changelog – Tirol erFAHREN

## 2.6.0 – 2026-12-09

### Neu
- **Datenschutz-Zustimmung** im Anfrageformular und bei „Konto anlegen“: Pflicht-Häkchen mit Link zur Datenschutzerklärung aus Ledermair › Einstellungen › Rechtliches; der Link öffnet das Fenster des Core mit „Akzeptieren“. Der Server prüft die Zustimmung und speichert Version und Zeitpunkt bei der Anfrage.
- **Stornobedingungen aus dem Core** (ab Core 0.15.0): aufklappbar im Formular und in der E-Mail an die Lehrperson (Platzhalter `{stornobedingungen}`). Standard „Mietbus mit Kapitän“, wählbar im Backend unter Einstellungen.

### Geändert
- **Klar als unverbindliche Anfrage erkennbar:** Hinweis oben im Formular, Knopf „Unverbindlich anfragen“, Danke-Meldung, Zusammenfassung und E-Mail (Betreff „Ihre unverbindliche Anfrage …“) sagen ausdrücklich, dass es noch keine Buchung ist.
- Firma, Telefon und Kontakt-E-Mail (Fußzeile, Hinweise, Ersatz-E-Mail-Rahmen) kommen aus Ledermair › Einstellungen statt fest aus dem Code.

### Achtung
- Wer die Vorlage „Kopie der Anfrage“ unter Ledermair › E-Mail angepasst hat, behält seine Fassung – dort ggf. selbst „unverbindlich“ und `{stornobedingungen}` ergänzen.
- Betrifft auch Ausflugsziele & Incentives (gleicher Code): Dort fehlen Datenschutz-Häkchen und Kontakt aus dem Core noch – nicht korrigiert.
- Ist unter Ledermair › Einstellungen kein Link zur Datenschutzerklärung eingetragen, erscheint das Häkchen ohne Link – bitte eintragen.

## 2.5.0 – 2026-12-03

### Neu
- **Bildgröße und Zuschnitt beim Hochladen** (Bildbearbeitung aus dem Core, ab Core 0.11.0) – für Partner auf der Website und das Team im Backend: Fotos 1600 × 1000 px (16:10, wie die Karten der Übersicht), Logo frei bis 400 × 400 px (PNG mit transparentem Hintergrund bleibt). Bei mehreren Fotos öffnet sich der Dialog für jedes Foto („Foto 1 von 3“); „Abbrechen“ überspringt ein Foto.
- Die empfohlene Größe steht bei „Logo hochladen“ und „Fotos hinzufügen“.
- Gleiche Änderung wie Ausflugsziele & Incentives 4.5.0 (gemeinsamer Code).

## 2.4.0 – 2026-12-03

### Geändert
- **Keine Kopfzeile mehr auf der Website:** Logo und Leiste mit „Touren“, „Anmelden“ und „Backend“ entfallen. Das Team arbeitet im WordPress-Admin (Ledermair › Tirol erFAHREN).
- Übrig bleibt eine schmale Zeile nur bei Bedarf: „← Alle Touren“ auf Detailseiten sowie „Mein Konto · Abmelden“, wenn eine Schule angemeldet ist. Schulen können sich bei der Anfrage weiter registrieren und anmelden.
- Neues Shortcode-Attribut `kopfzeile="1"` zeigt die alte Kopfzeile wieder (dann gilt auch `logo`).
- Gleiche Änderung wie Ausflugsziele & Incentives 4.4.0 (gemeinsamer Code).

## 2.3.0 – 2026-12-02

### Neu
- **Backend im WordPress-Admin:** Unter Ledermair › Tirol erFAHREN stehen jetzt Touren (anlegen und bearbeiten), Anfragen, WKO-Preise, Bus & Maut, App-Konten, Rollen & Rechte und Einstellungen als Reiter, dazu die Einrichtung. Bisher gab es dort nur die Einrichtungsseite; das Backend war nur auf der Website erreichbar.
- Zugriff: Administrator:innen alle Reiter, Rolle „Ledermair Team“ Touren und Anfragen.
- Der Link „Backend“ auf der Website führt in den WordPress-Admin. Knopf „+ Neue Tour“ statt „+ Neuer Eintrag“.

## 2.2.0 – 2026-12-01

### Geändert
- Das Menü „Tirol erFAHREN“ steht jetzt unter **Ledermair › Tirol erFAHREN** (ab Core 0.6.0).
- Mit einem älteren Core (vor 0.6.0) bleibt das eigene Hauptmenü wie bisher.

## 2.1.0 – 2026-12-01

### Neu
- **E-Mails zentral unter Ledermair › E-Mail** (ab Core 0.5.0): Kopie der Anfrage an den Kunden, mit den Schritten zur WKO-Förderung, Neue Anfrage (an das Team), Neues Ausflugsziel zur Freigabe und Passwort zurücksetzen.
- Die bisherige Adresse „Benachrichtigungen an“ wird einmalig als Team-Adresse in die Vorlagen übernommen.
- Versandprotokoll mit Anfragenummer.

### Geändert
- Im App-Backend unter Einstellungen entfallen „Benachrichtigungen an“, Absender-Adresse und -Name; stattdessen ein Link zu Ledermair › E-Mail. Die Testmail schickt die Testnachricht des Core.

## 2.0.0 – 2026-12-01

Umstellung auf den **Ledermair Suite Core** (ab 0.3.0, API-Stand 3). Das Plugin braucht jetzt den Core.

### Achtung
- **Team-Anmeldung über WordPress:** Das Ledermair-Team meldet sich mit dem WordPress-Login an (WordPress-Administratoren haben vollen Zugriff, die Rolle „Ledermair Team“ hat Zugriff auf Touren und Anfragen über das neue Recht `ldm_te_backend`). Die bisherigen App-Passwörter für Team-Konten gelten nicht mehr. Lehrpersonen und Schulen melden sich weiter mit ihrem App-Konto an.
- **Preise ändern sich** (Entscheidungen 8–10 der Architektur):
  - Die Anfahrt Betriebshof ↔ Schule wird mit den Ledermair-Sätzen aus dem Core gerechnet (km × €/km + Fahrzeit × €/Std., ohne Zuschläge) statt mit den WKO-Sätzen. Sie wird nie gefördert.
  - Der WKO-Mindestpreis gilt nur noch für die Fahrt mit der Klasse (Schule → Stationen → Schule).
  - Maut nach der Mauttabelle des Core (Land, Achsen, A12-Zuschlag, Sondermaut) statt pauschal je km. Sie wird nicht gefördert.
  - Der Schalter „Leerfahrt ist förderbar“ entfällt. Der Schalter „Anfahrt verrechnen“ bleibt (z. B. für Aktionen).

### Geändert
- **Busse:** Sitzplätze und Fotos kommen aus dem Core (Bustypen mit Häkchen „Tirol erFAHREN“). Der Reiter „Bus & Maut“ im App-Backend zeigt nur noch den Stand und verweist in den Core.
- **Route und Adresssuche** über den Core. Die Übersicht rechnet mit der Luftlinie (spart Abfragen), die Detailseite mit dem Routenplaner.
- **Der Preis wird auf dem Server gerechnet.** Die Buspreise des Fuhrparks kommen nie in den Browser. Bei einer Anfrage rechnet der Server den Preis neu, Werte aus dem Browser werden nicht übernommen.
- Hinweis bei voraussichtlich zweiter Fahrerin bzw. zweitem Fahrer (Lenkzeit-Regeln aus dem Core).
- **E-Mails** gehen immer über WordPress (`wp_mail`). Die eigenen SMTP-Felder entfallen. Für ein Postfach bitte ein SMTP-Plugin wie „WP Mail SMTP“ nutzen.
- Der OpenRouteService-Schlüssel wird nur noch im Core gepflegt.
- Das Modul meldet sich beim Core an (inkl. Shortcode für die Übersicht unter „Ledermair“) und erscheint dort im Menü.

### Entfernt
- Eigener Routenplaner (`app/ors.php`) und eigener SMTP-Versand.

### Unverändert
- Touren, WKO-Preistabelle, Förderung, Guide, Anfragen, Konten der Schulen, Shortcode `[tirol_erfahren]`.
- Alte Einstellungen (Tarif, SMTP, Schlüssel) bleiben ruhend in der Datenbank. Ein Zurück auf 1.8.0 ist möglich.
