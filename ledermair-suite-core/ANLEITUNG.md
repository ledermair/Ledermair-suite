# Ledermair Suite Core – Anleitung (Version 0.2.0)

Der Core ist die gemeinsame Grundlage der Ledermair Business Suite. Hier werden **Busse, Kalkulationssätze und Einstellungen einmal gepflegt**; die Module (Reisebuchung, Sofortangebot, Tirol erFAHREN, Ausflugsziele, Wienwochen) holen sich diese Daten nach ihrer Umstellung von hier.

Voraussetzungen: WordPress 6.5 oder neuer, PHP 8.1 oder neuer.

## Installation (immer zuerst auf wordpress.webscrew.de)

1. Vorher eine **Datensicherung** der Website machen.
2. WP-Admin › Plugins › Installieren › **Plugin hochladen** › `ledermair-suite-core-0.1.0.zip` › Jetzt installieren › **Aktivieren**.
3. Links erscheint der Menüpunkt **„Ledermair“**.

Update auf eine neue Version: neue ZIP genauso hochladen und „Vorhandenes Plugin ersetzen“ wählen. Tabellen und Rechte werden automatisch nachgezogen.

## Erste Schritte

1. **Ledermair › Einstellungen**: Firma, Kontakt, Bankverbindung, Links zu AGB und Datenschutz prüfen. Auf dem Testserver „Testmodus“ anhaken.
2. **Ledermair › Import**
   - *Schritt 1 – Bustypen:* Die Busse aus Sofortangebot, Tirol erFAHREN und Wienwochen werden aufgelistet. Gleiche Busse **einmal** „als neuen Bustyp anlegen“ und bei den anderen Modulen „Zuordnen zu …“ wählen. Tipp: Erst die Busse eines Moduls anlegen (z. B. Sofortangebot), dann die anderen zuordnen – dafür einfach zweimal übernehmen.
   - *Schritt 2 – Fahrzeuge:* Jeder Bus der Reisebuchung wird ein Fahrzeug mit **genau demselben Sitzplan** (Platznummern bleiben gleich). Rechts den passenden Bustyp wählen.
   - *Schritt 3 – Sätze:* Zuschläge, Lenkzeiten und Maut aus dem Sofortangebot sowie Betriebshof und Sondermaut aus Tirol erFAHREN übernehmen.
   - Der Import **liest nur**. An den Modulen ändert sich nichts. Was übernommen wurde, steht im Protokoll unten auf der Seite.
3. **Ledermair › Bustypen**: Doppelte zusammenführen (überflüssige deaktivieren), Preise prüfen.
4. **Ledermair › Fahrzeuge**: Jedes Fahrzeug einem Bustyp zuordnen, Fotos prüfen.
5. **Ledermair › Kalkulation**: Alle Werte prüfen, „Geprüft“ anhaken, speichern.

## Routenberechnung und Kalkulation (ab 0.2.0)

1. **Ledermair › Einstellungen › Route & Adresssuche**: den OpenRouteService-Schlüssel eintragen. Den Schlüssel gibt es kostenlos auf openrouteservice.org › Dashboard › Token. Danach „Verbindung testen“ klicken.
   - Tipp: Im Import (Schritt 3) lässt sich der Schlüssel aus dem Sofortangebot, dem Wienwochen-Baukasten oder Tirol erFAHREN übernehmen.
   - Ohne Schlüssel rechnet der Core mit der Luftlinie und zeigt einen Hinweis.
2. **Ledermair › Kalkulation**:
   - Betriebshof über die Adresssuche setzen.
   - Bei den Sondermaut-Strecken einen Prüfpunkt eintragen (Breite, Länge, Umkreis). Ein guter Prüfpunkt ist die Mautstelle.
   - Den Zuschlag A12 prüfen.
3. **Ledermair › Probe-Rechner**: Abholort und Ziel suchen, Datum, Uhrzeiten und Personen eingeben, dann „Berechnen“. Angezeigt werden Strecke (km, Fahrzeit, Maut-km), Einsatzplanung (Tage, Lenk- und Einsatzzeit, Fahrer:innen) und der Rechenweg je Bus mit Netto, USt. und Brutto.

**So rechnet der Core** (wie das Sofortangebot):

- km × €/km
- \+ Einsatzstunden × €/Std. (alternativ Einsatztage × Tagessatz)
- \+ Grundpreis (falls hinterlegt)
- Die Summe beträgt mindestens Mindestpreis × Einsatztage.
- \+ Zuschläge (Wochentag/Feiertag und Saison)
- \+ zweite:r Fahrer:in, Übernachtung
- \+ Maut

Bei mehrtägigen Fahrten rechnet er zusätzlich die Variante „Leerfahrten“ und nimmt die günstigere.

**Unterschiede zum Sofortangebot:**

- Der A12-Zuschlag kommt dazu. Mit 0 % rechnet der Core wie bisher.
- Die USt. wird nach km je Land gewichtet.

## Menü (ab 0.6.0)

Im WordPress-Menü gibt es nur noch **Ledermair**. Darunter stehen die Core-Seiten und je ein Punkt pro Modul (Reisebuchung, Sofortangebot, Tirol erFAHREN, Ausflugsziele & Incentives, Wienwochen-Baukasten). Die Bereiche eines Moduls – z. B. Buchungen, Reisen, Sitzpläne – stehen als Reiter oben auf der Seite des Moduls.

## Rabattcodes (ab 0.7.0)

Unter **Ledermair › Rabattcodes** stehen alle Rabattcodes und Gutscheine.

- **Neuer Code** bzw. **Neuer Gutschein** (bekommt automatisch einen Zufallscode wie GS-K7M2QP).
- **Art:** Prozent, Betrag, Gutschein mit Guthaben, Freikarten (Reisebuchung), kostenlose Kilometer und Anfahrt kostenlos (Ausflugsziele). Hinter jeder Art steht, welche Bereiche sie verrechnen können.
- **Gilt in:** Bereiche anhaken. Nichts angehakt = überall, wo die Art möglich ist. Bei der Reisebuchung lässt sich ein Code zusätzlich auf eine Reise beschränken.
- **Gültig ab** bezieht sich auf das Reise- bzw. Fahrtdatum, **Gültig bis** auf den Tag der Einlösung.
- Unten im Code stehen alle **Einlösungen** mit Buchungs- bzw. Anfragenummer. Bei Storno kommt die Einlösung (und beim Gutschein das Guthaben) automatisch zurück.
- Eingelöste Codes lassen sich nicht löschen – bitte deaktivieren.

## E-Mail (ab 0.5.0: alle E-Mails zentral, mit Editor)

- **Versand:** Alle E-Mails gehen über WordPress hinaus. Damit sie zuverlässig über das Ledermair-Postfach laufen, in WordPress ein SMTP-Plugin einrichten (z. B. „WP Mail SMTP“).
- **Einstellungen › E-Mail:** Absender, Standard-Adresse für das Team („Benachrichtigungen an“), Signatur und Fußzeile (beide mit Editor), Aufbewahrung des Protokolls. Das Logo steht unter „Darstellung“.
- **Ledermair › E-Mail › Vorlagen:** Hier stehen alle E-Mails aller Module, nach Modul gruppiert. Oben lässt sich auf ein Modul filtern. „Bearbeiten“ öffnet eine E-Mail:
  - **An (Team)** – nur bei E-Mails an das Team: eine oder mehrere Adressen, mit Komma getrennt. Leer = Standard-Adresse aus den Einstellungen.
  - **Kopie (BCC) an** – optional, z. B. für die Ablage.
  - **Betreff** und **Text** im Editor wie in einem Textprogramm: fett, Farbe, Listen, Links, Überschriften, Bilder. Unter „Text“ steht das HTML.
  - **Platzhalter** in geschweiften Klammern füllt das System beim Versand, z. B. `{name}` oder `{signatur}`. Ein Klick auf einen Platzhalter-Knopf fügt ihn dort ein, wo Sie zuletzt geschrieben haben (Betreff oder Text). Manche Platzhalter sind ganze Bausteine (Tabellen, Buttons, Programm) – die bitte in einer eigenen Zeile lassen.
  - **Diese E-Mail wird verschickt** – abhaken schaltet sie ab (wird im Protokoll vermerkt).
  - **Vorschau** und **Test an mich senden** zeigen den Stand im Editor, auch vor dem Speichern.
  - **Zurücksetzen** holt Betreff und Text des Moduls zurück; Empfänger bleiben.
- **Versandprotokoll:** zeigt, ob eine E-Mail rausging oder warum nicht, mit Bezug (z. B. Buchungsnummer). Suche nach Empfänger, Betreff, Modul oder Nummer. Einträge werden nach der eingestellten Zahl von Tagen gelöscht.
- **Testnachricht:** einmal an sich selbst schicken und in Outlook bzw. am Handy ansehen.
- **Umstellung:** Beim ersten Aufruf nach dem Update übernimmt jedes Modul seine bisher angepassten Texte und Empfänger einmalig in die zentralen Vorlagen. Danach gilt nur noch Ledermair › E-Mail.

## Bustyp oder Fahrzeug?

| | Bustyp | Fahrzeug |
|---|---|---|
| Was ist das? | Eine Klasse von Bussen, z. B. „Reisebus 50“ | Ein konkreter Bus auf dem Hof |
| Wofür? | Damit rechnen die Module (Preise, Sitze, Maut-Achsen) | Sitzplan für die Reisebuchung, Ausstattung, Foto |
| Beispiel | Reisebus 50 · 2,05 €/km · 52 €/Std. · Mindestpreis 480 € | „Setra 517 – Rollstuhlbus“, Sitzplan mit Lift |

Die Ausstattung eines Bustyps = seine Grundausstattung **plus** alles, was mindestens ein aktives Fahrzeug dieses Typs hat. So findet z. B. die Busauswahl „Rollstuhllift“, sobald ein Fahrzeug mit Lift dem Typ zugeordnet ist.

### Pauschale (ab 0.8.0, z. B. Oldtimer)
Unter **Preise** gibt es die **Pauschale je Einsatz** und darunter **In der Pauschale enthalten** (Stunden und km). Beispiel Steyr-Bus: 890 € netto, 6 Stunden, 100 km. Was darüber hinausgeht, rechnet das Modul mit „Preis pro km“ und „Preis pro Einsatzstunde“. Bustypen ohne Pauschale lassen die Felder leer. Damit ein Oldtimer im Oldtimer-Formular erscheint, unter „In Modulen wählbar“ zusätzlich **Oldtimer** anhaken.

### Einsatzzeitraum (ab 0.9.0)
Unter **Verwendung › Einsatzzeitraum (jedes Jahr)** z. B. „15.04.“ bis „31.10.“ eintragen, wenn ein Bustyp nur in einer Saison fährt (Oldtimer). Leer = ganzjährig. Das Oldtimer-Formular zeigt Tage außerhalb ausgegraut und nimmt dort keine Online-Anfragen an.

### Design auf der Website (ab 0.10.0)
Sofortangebot, Wienwochen-Baukasten und Oldtimer holen Schrift (Raleway) und Farben aus dem Core – wie die Reiseverwaltung. Nichts einzustellen.

### Bilder und Bildbearbeitung (ab 0.11.0)
Bei jedem Bild steht die empfohlene Größe (z. B. „1600 × 900 px, Querformat 16:9“). Nach „Bild wählen“ (Mediathek oder Hochladen) öffnet sich der Zuschnitt-Dialog: Rahmen mit der Maus/dem Finger verschieben, an den Ecken größer oder kleiner ziehen, „Drehen“, „Größtmöglich“, dann „Übernehmen“. Gespeichert wird ein neues Bild in der Mediathek, das Original bleibt. Gleiches gilt in Reisebuchung, Ausflugsziele, Tirol erFAHREN und Wienwochen-Baukasten.

## Sitzplan-Editor

- Werkzeug wählen (Sitz, Reiseleitung, Tür, WC, Leer) und Felder anklicken. Nochmal klicken = Feld leeren.
- „+“ links fügt eine Reihe davor ein, „×“ rechts löscht die Reihe, „Reihe hinten anfügen“ unten.
- „Vorlage laden“ ersetzt den ganzen Plan.
- Die Nummern vergibt das System Reihe für Reihe von links nach rechts. Reiseleitungs-Plätze bekommen eine Nummer, sind aber nicht buchbar.
- **Achtung:** Wird das Fahrzeug schon für Reisen mit Buchungen verwendet, verschiebt ein Umbau die Nummern. Dann lieber ein neues Fahrzeug anlegen.

## Rechte

| Wer | Darf |
|---|---|
| Administrator:in | alles |
| Rolle **„Ledermair Team“** (Benutzer › Bearbeiten › Rolle) | Menü „Ledermair“ sehen, Bustypen und Fahrzeuge pflegen, Bilder hochladen |

Kalkulationssätze, Einstellungen und Import bleiben Administrator:innen vorbehalten.

## Wichtig in der Übergangszeit

Solange ein Modul noch nicht umgestellt ist, rechnet es mit **seinen eigenen** Bussen. Änderungen an Bussen bis dahin im Core **und** im alten Modul eintragen. Reihenfolge der Umstellung: Reisebuchung → Sofortangebot → Tirol erFAHREN → Ausflugsziele → Wienwochen.

## Deaktivieren und Löschen

- **Deaktivieren** löscht nie etwas.
- **Löschen** entfernt die Daten nur, wenn unter Einstellungen › System „Daten beim Löschen entfernen“ angehakt ist.

## Technik (für Entwickler:innen)

- Tabellen: `wp_ldm_bustypen` (ab 0.8.0 mit `pauschale`, `pauschale_stunden`, `pauschale_km`; ab 0.9.0 `saison_von`, `saison_bis`), `wp_ldm_fahrzeuge`. Optionen: `ldm_saetze`, `ldm_saetze_vorher`, `ldm_einstellungen`, `ldm_import_zuordnung`, `ldm_import_protokoll`.
- Module greifen **nur** über die Funktionen in `includes/funktionen.php` und die Hooks zu (siehe CHANGELOG und Architektur-Dokument, Kapitel 7). Preisfelder liefern `ldm_bustypen()` / `ldm_bustyp()` nur mit `mit_preisen`, und nur serverseitig verwenden.
- Einheiten: km, Minuten, € netto, Prozent als Zahl.
