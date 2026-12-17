# Changelog – Ledermair Ausflugsziele & Incentives

## 4.5.0 – 2026-12-03

### Neu
- **Bildgröße und Zuschnitt beim Hochladen** (Bildbearbeitung aus dem Core, ab Core 0.11.0) – für Partner auf der Website und das Team im Backend: Fotos 1600 × 1000 px (16:10, wie die Karten der Übersicht), Logo frei bis 400 × 400 px (PNG mit transparentem Hintergrund bleibt). Bei mehreren Fotos öffnet sich der Dialog für jedes Foto („Foto 1 von 3“); „Abbrechen“ überspringt ein Foto.
- Die empfohlene Größe steht bei „Logo hochladen“ und „Fotos hinzufügen“.
- Gleiche Änderung wie Tirol erFAHREN 2.5.0 (gemeinsamer Code).

## 4.4.0 – 2026-12-03

### Geändert
- **Keine Kopfzeile mehr auf der Website:** Logo und Leiste mit „Anmelden“, „Partner werden“ und „Backend“ entfallen. Das Team arbeitet im WordPress-Admin (Ledermair › Ausflugsziele & Incentives).
- Übrig bleibt eine schmale Zeile nur bei Bedarf: „← Alle Ausflugsziele“ auf Detailseiten sowie „Mein Konto · Abmelden“, wenn ein Kunde oder Partner angemeldet ist.
- Partner erreichen ihren Bereich weiterhin über den Link der Seite mit `#partner` (z. B. …/ausflugsziele/#partner) oder über „Als Ausflugsziel eintragen“; Kunden können sich bei der Anfrage weiter registrieren.
- Neues Shortcode-Attribut `kopfzeile="1"` zeigt die alte Kopfzeile wieder (dann gilt auch `logo`).

## 4.3.0 – 2026-12-02

### Neu
- **Rabattcodes zentral** unter Ledermair › Rabattcodes (ab Core 0.7.0): Prozent, Betrag (neu), kostenlose Kilometer, Anfahrt kostenlos. Beim ersten Aufruf werden die bisherigen Codes übernommen (gelten weiter nur hier). Jede Anfrage mit Code wird dort als Einlösung vermerkt.
- Der Reiter „Rabattcodes“ verschwindet, wenn der Core die Codes verwaltet.

## 4.2.0 – 2026-12-01

### Geändert
- Das Menü „Ledermair Ausflüge“ steht jetzt unter **Ledermair › Ausflugsziele & Incentives** (ab Core 0.6.0); Angebote, Anfragen, Bus & Preise, Rabattcodes, App-Konten, Rollen, Einstellungen und Einrichtung erscheinen als Reiter oben.
- Mit einem älteren Core (vor 0.6.0) bleibt das eigene Hauptmenü wie bisher.

## 4.1.0 – 2026-12-01

### Neu
- **E-Mails zentral unter Ledermair › E-Mail** (ab Core 0.5.0): Kopie der Anfrage an den Kunden, Neue Anfrage (an das Team), Neues Ausflugsziel zur Freigabe und Passwort zurücksetzen.
- Die bisherige Adresse „Benachrichtigungen an“ wird einmalig als Team-Adresse in die Vorlagen übernommen.
- Versandprotokoll mit Anfragenummer.

### Geändert
- Im App-Backend unter Einstellungen entfallen „Benachrichtigungen an“, Absender-Adresse und -Name; stattdessen ein Link zu Ledermair › E-Mail. Die Testmail schickt die Testnachricht des Core.

## 4.0.0 – 2026-12-01

Umstellung auf den **Ledermair Suite Core** (ab 0.3.0, API-Stand 3). Das Plugin braucht jetzt den Core.

### Achtung
- **Tirol erFAHREN ist wieder ein eigenes Plugin** (Architektur, Entscheidung 3). Dieses Plugin umfasst nur noch Ausflugsziele und Firmen-Incentives.
  - Der Shortcode `[tirol_erfahren]` und `bereich="schule"` entfallen hier.
  - Der Reiter „WKO-Preise“ und die Datenübernahme aus dem alten Tirol-erFAHREN-Plugin fallen weg.
  - Touren und Schulanfragen, die mit 3.x in dieses Plugin übernommen wurden, bleiben in der Datenbank. Sie werden aber nicht mehr angezeigt; alte Schulanfragen sind im Backend unter „Tirol erFAHREN (alt)“ lesbar.
- **Preise ändern sich:** Der Bus wird jetzt mit der Standard-Kalkulation des Core gerechnet (Logik des Sofortangebots):
  - km × €/km und Einsatzstunden × €/Std. bzw. Tagessatz, dazu Grundpreis und Mindestpreis je Einsatztag.
  - Zuschläge für Wochentag, Feiertag (neu) und Saison (neu), Nachtzuschlag, zweite:r Fahrer:in.
  - Maut nach Land und Achsen inkl. A12 und Sondermaut.
  - Umsatzsteuer nach km je Land gewichtet.

### Geändert
- **Busse, Preise, Betriebshof, Zuschläge, Lenkzeiten und Maut** kommen aus dem Core (Bustypen mit Häkchen „Ausflugsziele & Incentives“). Der Reiter „Bus-Tarife“ heißt jetzt „Bus & Preise“ und verweist in den Core.
- **Der Preis wird auf dem Server gerechnet.** Die Bus-Sätze kommen nie mehr in den Browser. Bei einer Anfrage rechnet der Server den Preis neu; Werte aus dem Browser werden nicht übernommen.
  - Die Übersicht schätzt mit der Luftlinie (spart Abfragen beim Routenplaner).
  - Die Detailseite rechnet mit dem Routenplaner, inkl. Busauswahl und Preisen 5 Tage davor und danach.
- **Rabattcodes** (erste km frei, Anfahrt kostenlos, Prozent) wirken wie bisher auf den Buspreis. „Anfahrt kostenlos“ zieht die Anfahrt ab dem Betriebshof mit den Sätzen des Bustyps ab.
- **Route und Adresssuche** über den Core. Der OpenRouteService-Schlüssel wird nur noch dort gepflegt.
- **E-Mails** gehen immer über WordPress (`wp_mail`). Die SMTP-Felder entfallen; für ein Postfach bitte ein SMTP-Plugin wie „WP Mail SMTP“ nutzen.
- Das Modul meldet sich beim Core an (Kürzel `az`) und meldet seine Shortcodes für die Übersicht unter „Ledermair“ an. Unter „Ledermair“ steht ein Menüpunkt „Ausflugsziele“.
- Die Rolle „Ledermair Team“ des Core bekommt das Recht `lma_team` (Angebote und Anfragen bearbeiten).

### Entfernt
- Eigener Routenplaner (`app/ors.php`), eigener SMTP-Versand, Tirol-erFAHREN-Bereich (`075-schule.js`, Touren-Erstbefüllung, `includes/migrate.php`).

### Unverändert
- Ausflugsziele, Incentives, Partner-Bereich, Eintritte, Freiplätze, Gruppenpreise, Parkgebühren, Öffnungszeiten, Anfragen, App-Konten, Backend im WordPress-Admin und Team-Login über WordPress.
- Alte Einstellungen (Bus-Tarife, SMTP, Schlüssel) bleiben ruhend in der Datenbank.

## 3.1.0 und älter
Siehe readme.txt.
