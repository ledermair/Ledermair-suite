# Changelog – Ledermair Reisebuchung

Neuester Eintrag oben. Versionen: Haupt.Neben.Fix.

## 3.7.0 – 2026-12-04

### Neu
- **Stornieren mit Grund:** Kein Zahlungseingang · Widerspruch / Widerruf · Absage durch den Veranstalter · Absage durch den Kunden, dazu optionale Anmerkung.
- **Absage durch den Kunden:** Die Stornogebühr wird nach den Stornobedingungen des Core automatisch berechnet (Tage bis Abreise, Prozent, Servicepauschale je Person) und angezeigt: Gebühr, bereits bezahlt, Erstattung bzw. vom Kunden noch zu zahlen. Gebühr von Hand änderbar; „Kulanz: keine Stornogebühr – alles zurückerstatten“.
- **Erstattung:** PayPal-Zahlungen werden automatisch (ganz oder teilweise) zurückgezahlt; bei Rechnung/Überweisung wird die Erstattung vermerkt und nach dem Überweisen mit „Erstattung überwiesen“ abgeschlossen. Bei den anderen Gründen wird alles Bezahlte erstattet.
- **Offene Stornogebühr:** steht mit Bankverbindung und Frist in der E-Mail, in der Buchungsliste als „Storno € … offen“; „Stornogebühr eingegangen“ schließt sie ab.
- E-Mail „Stornierung“ mit neuem Platzhalter `{storno_abrechnung}` (Gebühr, Erstattung über PayPal oder aufs Konto, offener Betrag).
- **Pro Reise wählbar**, welche Stornobedingung gilt (Standard: mehrtägig = Pauschalreise, sonst Tagesfahrt); auf der Reiseseite aufklappbar „Stornobedingungen“.
- Reiseabsage (ganze Reise) gilt als „Absage durch den Veranstalter“: volle Erstattung, PayPal automatisch.

### Geändert
- Ein Code wird bei „Absage durch den Kunden“ standardmäßig nicht zurückgebucht, bei den anderen Gründen schon (im Dialog änderbar).
- Frühere Standardtexte der E-Mails gelten beim Abgleich mit Ledermair › E-Mail nicht mehr als eigene Anpassung.

### Achtung
- Wer den Text „Stornierung“ unter Ledermair › E-Mail selbst angepasst hat, sollte dort `{storno_abrechnung}` einfügen – sonst fehlt die Abrechnung in der E-Mail.
- Braucht Core 0.15.0 für die Berechnung; ohne ihn wird bei „Absage durch den Kunden“ der volle Preis vorgeschlagen (änderbar).

## 3.6.0 – 2026-12-04

### Neu
- **Zahlungsziel pro Reise:** Im Reise-Formular unter „Buchung & Anzeige“ ein Datum „Zahlungsziel (zahlbar bis)“. Es gilt für alle Buchungen der Reise auf Rechnung, steht in der Buchungs-E-Mail ({zahlungsfrist}), auf der Reiseseite („Zahlung auf Rechnung, zahlbar bis …“) und im Buchungsschritt.
- Leer = wie bisher die Standardfrist aus Ledermair › Einstellungen › Zahlungen (z. B. 14 Tage nach der Buchung, spätestens 7 Tage vor Abreise). Wer nach dem Zahlungsziel bucht, bekommt ebenfalls die Standardfrist.
- Wird das Zahlungsziel geändert, gilt das neue Datum auch für die offenen Buchungen der Reise (Meldung beim Speichern mit Anzahl).
- Ein Zahlungsziel nach dem Reisedatum wird abgelehnt.

### Achtung
- Neue Spalte `pay_until` in der Reisentabelle; bestehende Reisen haben kein Zahlungsziel (= Standardfrist wie bisher).

## 3.5.3 – 2026-12-04

### Behoben
- Auf der Reiseseite fehlte seit 3.5.2 die Kopfzeile mit Reisetitel sowie Kategorie und Land (beim Umbau der Vorschaubilder versehentlich entfernt). Ein automatischer Test prüft den Titel jetzt mit.

## 3.5.2 – 2026-12-04

### Geändert
- **Fotos zuerst im Titelbild:** Ein Klick auf ein Vorschaubild zeigt dieses Foto im großen Titelbild (Hochformat vollständig auf dunklem Grund, Bildtext oben links); das gewählte Vorschaubild ist orange markiert. Erst ein Klick ins Titelbild öffnet die seitenfüllende Ansicht – beim gerade gezeigten Foto.
- Das Titelfoto der Reise steht als erstes Vorschaubild dabei, damit man zurückwechseln kann; bis zu 5 Vorschaubilder, das letzte mit „+N“.

## 3.5.1 – 2026-12-04

### Geändert
- **Vorschaubilder im Titelbild:** Die kleinen Bilder der Fotogalerie stehen nicht mehr als Reihe unter dem Titelbild, sondern unten rechts im Titelbild (bis zu 4, das letzte mit „+N“ für weitere Fotos). Ein Klick auf ein Vorschaubild oder auf das Titelbild öffnet die seitenfüllende Ansicht mit Seitenanzeige.
- Hat eine Reise kein eigenes Titelfoto, öffnet ein Klick auf die Illustration die Galerie ab dem ersten Foto.

## 3.5.0 – 2026-12-04

### Neu
- **Fotogalerie pro Reise:** Im Reise-Formular unter „Fotogalerie“ mehrere Fotos auf einmal hochladen (Hoch- und Querformat, höchstens 40, auf 1920 px verkleinert, dazu automatisch ein Vorschaubild), Reihenfolge mit Pfeilen ändern, optionaler Bildtext, einzeln entfernen.
- **Auf der Reiseseite** erscheinen die Fotos als kleine Bilder unter dem Titelbild. Ein Klick (auch auf das Titelbild) öffnet die große Ansicht: Foto mit Bildtext, Pfeile links/rechts, Wischen am Handy, Pfeiltasten und Esc; unten die Seitenanzeige „3 / 12“ mit den Vorschaubildern zum direkten Springen.
- Kopierte Reisen übernehmen die Fotos.

### Achtung
- Neue Spalte `gallery` in der Reisentabelle. Fotos liegen im Upload-Ordner der Reisebuchung (mit Vorschaubild „t-…“).

## 3.4.0 – 2026-12-04

### Neu
- **Kurzlink pro Reise:** z. B. ledermair-reisen.at/r/rotary-romreise – wird beim Update für alle Reisen aus dem Titel erzeugt (Umlaute ausgeschrieben, doppelte Namen bekommen -2, -3), im Reise-Formular unter „Kurzlink & QR-Code“ änderbar. Der Kurzlink leitet auf die Reise in der Reiseübersicht weiter und bleibt gleich, auch wenn sich der Titel ändert.
- **QR-Code pro Reise:** in Ledermair-Türkis, auf Wunsch mit dem Logo aus Ledermair › Einstellungen in der Mitte. Download als **SVG** (für den Druck, beliebig groß) und **PNG** (2000 × 2000 px).
- **Auswertung:** Aufrufe über den Link und Scans des QR-Codes werden getrennt gezählt (der QR-Code führt über den Kurzlink mit Kennzeichnung) und im Reise-Formular angezeigt. Link-Vorschauen von WhatsApp, Facebook & Co. zählen nicht mit.
- **„Reise teilen“ auf der Reiseseite:** QR-Code (zum Scannen vom Bildschirm), Kurzlink, „Link kopieren“ und – am Handy – „Teilen …“.
- Duplizierte Reisen bekommen einen eigenen Kurzlink (Titel + Monat).

### Achtung
- Neue Spalten `slug`, `link_klicks`, `link_scans` in der Reisentabelle. Die Adressen …/r/… werden beim ersten Aufruf nach dem Update eingerichtet; sollte …/r/… nicht funktionieren, einmal unter Einstellungen › Permalinks „Speichern“ klicken.
- Wird ein Kurzlink geändert, funktionieren bereits gedruckte QR-Codes nicht mehr.

## 3.3.2 – 2026-12-04

### Behoben
- Leistungen „zahlbar vor Ort“ (z. B. Kurtaxe) zeigten auf der Reiseseite und im Buchungsschritt zugleich „inklusive“ und „zahlbar vor Ort“. Jetzt steht nur noch „zahlbar vor Ort“ – „inklusive“ gilt nur für Leistungen, die im Reisepreis enthalten sind.

## 3.3.1 – 2026-12-04

### Geändert
- **Bus nur mit Platzanzeige:** Ist „Freie Plätze anzeigen“ bei einer Reise ausgeschaltet, zeigt die Reiseseite auch den Abschnitt „Ihr Bus“ nicht mehr (der Bus kann sich bis zur Reise noch ändern).
- **Klarere Beträge bei Zusatzleistungen:** Zusammenfassung und E-Mails zeigen Anzahl × Preis pro Person, z. B. „Kurtaxe 2 × € 22,50 = € 45“ statt „Kurtaxe (2 ×) € 45“ (das wie 2 × € 45 aussah). Haben Kinder einen anderen Preis, steht „2 Personen, zusammen …“.
- „Zahlbar vor Ort“ in der Zusammenfassung als ruhige Liste in einheitlicher Schriftgröße; „zusammen“ erst ab zwei Posten.
- Hinweise auf der Reiseseite (vor Ort zu zahlen, Einzelzimmerzuschlag) in kleinerer Schrift (14 px); „Zahlbar vor Ort“ steht nicht mehr doppelt: „Kurtaxe wird vor Ort bezahlt und ist nicht im Reisepreis enthalten.“

## 3.3.0 – 2026-12-03

### Neu
- **Buchung ändern:** In den Buchungsdetails „Bearbeiten“ – Kundendaten (Name, Adresse, E-Mail, Telefon), Zustieg, Anmerkung und je Reisendem Name, Preisgruppe, Doppel-/Einzelzimmer und wählbare Zusatzleistungen, dazu Leistungen pro Buchung. Der neue Betrag wird sofort angezeigt (bisher/neu/Differenz). Ein Rabatt bleibt mit seinem Betrag erhalten.
- **Geänderte Buchung senden:** neue E-Mail-Vorlage „Buchungsänderung“ mit aktuellem Stand; offene Buchung: Betrag und Frist mit Bankverbindung; bereits bezahlt: Nachforderung der Differenz bzw. Hinweis auf Rückerstattung.
- **Stornierung rückgängig machen** (Buchungsdetails und Liste „Wiederherstellen“): Plätze werden wieder belegt; sind sie inzwischen vergeben, kann mit anderen freien Plätzen wiederhergestellt werden. Ein bei der Stornierung zurückgebuchter Code wird erneut eingelöst (geht das nicht mehr: Wiederherstellung ohne Rabatt möglich). Bezahlte Buchungen werden wieder „bezahlt“, sonst „offen“ mit neuer Frist. Neue E-Mail-Vorlage „Stornierung rückgängig“.
- **Pflichtfelder bei der Buchung:** mit * markiert; jedes Feld wird einzeln geprüft und am Feld rot markiert, mit genauer Meldung – z. B. „Telefonnummer fehlt“ oder „In der E-Mail-Adresse steht ein Komma statt eines Punktes“ / „… fehlt das @-Zeichen“. Oben steht die Zusammenfassung, der Cursor springt zum ersten Feld.

### Geändert
- Die Buchungsseite passt sich der tatsächlichen Breite an (auch in schmalen Inhaltsbereichen des Themes einspaltig), die Reisenden-Zeilen umbrechen sauber.
- Knöpfe übernehmen keine Großschreibung am Wortanfang aus dem Theme mehr.
- Der Preis einer Buchung wird für Neubuchung und Änderung von derselben Funktion berechnet.

### Achtung
- Neue Spalte `code_restored` (merkt sich, ob ein Code bei der Stornierung zurückgebucht wurde). Bei Stornierungen vor 3.3.0 wird beim Wiederherstellen kein Code erneut eingelöst.

## 3.2.0 – 2026-12-03

### Geändert
- **Bankverbindung, Firma/Telefon, AGB-Links, Zahlungsfristen und PayPal kommen aus dem Core** (ab Core 0.13.0) – auch wenn die Reisebuchung noch nicht auf Core-Fahrzeuge umgestellt ist. Unter Reisebuchung › Einstellungen sind diese Felder nur noch zur Ansicht, mit Link auf Ledermair › Einstellungen.
- PayPal-Zahlungen (anlegen, kassieren, prüfen, zurückzahlen) laufen über die zentrale Zahlungsabwicklung des Core; jeder Schritt steht zusätzlich im zentralen Zahlungsprotokoll.
- E-Mails verschickt der Core (Ledermair › E-Mail) – wie seit 2.1.0.

### Achtung
- Beim ersten Aufruf im Admin werden die bisherigen Werte der Reisebuchung einmalig in Ledermair › Einstellungen übernommen – nur in leere Felder: Zahlungsfristen, PayPal (Client-ID, Secret, ein/aus, Testmodus, Reservierung), Firma/Telefon/Links und – wenn im Core noch keine IBAN steht – die Bankverbindung. Bitte danach Ledermair › Einstellungen › Bankverbindung und Zahlungen kontrollieren.
- Ohne Core 0.13.0 arbeitet die Reisebuchung wie bisher mit ihren eigenen Einstellungen.

## 3.1.1 – 2026-12-03

### Behoben
- **Bankverbindung in E-Mails:** Ist in der Reisebuchung keine eigene IBAN eingetragen (Reisebuchung noch nicht auf den Core umgestellt), kommt die Bankverbindung jetzt aus Ledermair › Einstellungen statt des Hinweises „Bankverbindung eintragen“.

### Neu
- **HTML-Ansicht in den Editoren** (Beschreibung, Leistungen, E-Mail-Texte): Knopf „HTML“ in der Leiste zeigt den Code zum Bearbeiten; beim Zurückschalten wird er bereinigt (Schriftart, -größe und andere Formatierungen fallen weg, die Darstellung kommt aus dem Stylesheet).

## 3.1.0 – 2026-12-03

### Neu
- **Zimmerpreise für Mehrtagesreisen:** Im Reise-Formular unter „Fahrpreise pro Person“ wählbar, ob der Preis **pro Person** (z. B. Tagesfahrt) oder **pro Person im Doppelzimmer** gilt. Im zweiten Fall gibt es einen Einzelzimmerzuschlag; Gäste wählen bei der Buchung pro Person Doppel- oder Einzelzimmer.
- **Eine Person = immer Einzelzimmer:** Bucht nur eine Person, wird der Einzelzimmerzuschlag automatisch dazugerechnet (auch schon im Gesamtpreis auf der Reiseseite).
- Doppelzimmer werden zu zweit belegt: Bei ungerader Personenzahl muss eine Person das Einzelzimmer wählen (Hinweis im Formular, Prüfung auch auf dem Server).
- Zimmer erscheint in Zusammenfassung, Danke-Seite, E-Mail („Einzelzimmerzuschlag“ als eigene Zeile), Buchungsdetails, Sitzbelegung (EZ/DZ) und CSV-Passagierliste (Spalte „Zimmer“).

### Geändert
- **„Zahlbar vor Ort“ ist nie wählbar:** Solche Leistungen (z. B. Kurtaxe) sind immer dabei und werden nur als Hinweis angezeigt; im Formular ist die Art dann gesperrt. Auch der Server speichert sie immer als „immer dabei“.
- Der bisherige Hinweis „Einzelzimmerzuschlag bitte als Anmerkung angeben“ entfällt.

### Achtung
- Beim Update werden Mehrtagesreisen, bei denen ein Einzelzimmerzuschlag eingetragen ist, automatisch auf „pro Person im Doppelzimmer“ umgestellt. Bitte diese Reisen kurz prüfen.
- Bereits angelegte wählbare Leistungen mit „zahlbar vor Ort“ werden auf „immer dabei“ gesetzt.

## 3.0.0 – 2026-12-03

### Neu
- **Buchung ohne Sitzplatzwahl** (pro Reise abschaltbar unter „Buchung & Anzeige“): Der Schritt „Sitzplätze“ entfällt, der Button auf der Reiseseite heißt „Weiter zu den Reisenden“. Die Plätze vergibt das System automatisch (möglichst nebeneinander); sie lassen sich im Reiter Sitzbelegung umsetzen. In der E-Mail steht „Platzvergabe durch uns“.
- **Preisgruppen pro Reise** statt eines Fahrpreises für alle: beliebig viele Zeilen wie Erwachsene, Kinder, Senioren, Mitglieder – mit Hinweis (z. B. „6–14 Jahre“, „ab 65“) und Preis. „Kind“ ankreuzen, damit der Kinderpreis der Zusatzleistungen gilt. Gäste wählen die Anzahl je Gruppe und pro Person die Gruppe.
- **Mindestteilnehmer und freie Plätze optional anzeigen** (je Reise ein Häkchen). „Ausgebucht“ wird immer angezeigt.
- **Zusatzleistungen** (bisher „Eintritte“): mit Beschreibung, Preis und optionalem Kinderpreis, **pro Person oder pro Buchung**, **wählbar oder immer dabei**. Wählbare Leistungen kreuzen Gäste im Schritt „Reisende & Daten“ an (pro Person, mit „für alle“) – der Betrag kommt am Schluss zum Reisepreis.
- **„Zahlbar vor Ort“** (z. B. Kurtaxe): deutlich gekennzeichnet auf der Reiseseite, in der Zusammenfassung, auf der Danke-Seite und in der E-Mail – nicht im Rechnungsbetrag enthalten.
- Buchungen speichern Preisgruppe je Reisendem, gewählte Zusatzleistungen und den Betrag „vor Ort“; sichtbar in Buchungsdetails, Sitzbelegung („Zusatzleistungen bestellen“ mit Personen bzw. Buchungen) und CSV-Passagierliste.

### Geändert
- Der „ab“-Preis einer Reise ist der niedrigste Erwachsenen-Preis inkl. der immer enthaltenen Leistungen.
- Freikarten-Codes ziehen den Preis der teuersten Personen ab (Fahrpreis ihrer Preisgruppe + inkludierte Leistungen).
- Neue Buchungen sperren die Reise kurz, damit die automatische Platzvergabe nie doppelt vergibt.

### Achtung
- **Automatische Umstellung bestehender Reisen:** Jede Reise erhält die Preisgruppe „Erwachsene“ (bisheriger Fahrpreis) und – falls Kinderpreise hinterlegt waren – „Kinder“ (gleicher Fahrpreis, Hinweis = bisherige Altersangabe). Bisherige Eintritte werden zu Zusatzleistungen „pro Person, mit dem Reisepreis“. Sitzplatzwahl und Anzeigen bleiben eingeschaltet – für Gäste ändert sich nichts, bis Sie es im Reise-Formular ändern.
- Die Schnittstelle bleibt abwärtskompatibel: Buchungen mit `type: adult/child` statt Preisgruppe werden weiter angenommen.
- Bitte nach dem Update zuerst auf dem Testserver eine Reise öffnen, speichern und eine Testbuchung machen.

## 2.6.0 – 2026-12-03

### Neu
- **Bildgröße und Zuschnitt beim Hochladen** (Bildbearbeitung aus dem Core, ab Core 0.11.0): Bild der Reise 1920 × 1080 px (16:9), Foto des Busses 1200 × 600 px (2:1). Nach der Dateiwahl wählt man den Ausschnitt; hochgeladen wird das zugeschnittene Bild. Die empfohlene Größe steht beim Feld.

### Geändert
- Bilder der Reisen werden in voller Breite (1920 px) gespeichert, bisher 1600 px. Die Bildbreite beim Hochladen ist auf 200–2400 px begrenzt.

## 2.5.0 – 2026-12-03

### Geändert
- **Ohne Beispieldaten:** Der Knopf „Testdaten laden“ (10 Beispielreisen, rund 75 Testbuchungen, 4 Beispiel-Codes) entfällt – in der Einrichtung und unter Einstellungen.
- Eine Neuinstallation legt keine Beispiel-Kategorien, -Zustiegsorte und -Busse mehr an. Kategorien und Orte legt das Team selbst an, die Busse kommen aus Ledermair › Fahrzeuge.

### Achtung
- Bestehende Daten bleiben unverändert – auch Kategorien, Orte und Busse, die eine frühere Version angelegt hat.
- Sind auf einer Website noch Testdaten aus einer früheren Version geladen, erscheint unter Einrichtung und Einstellungen „Alte Testdaten – Testdaten entfernen“. Das löscht nur die Beispielreisen mit ihren Testbuchungen und die Beispiel-Codes (mit Rückfrage). Automatisch gelöscht wird nichts.

## 2.4.0 – 2026-12-02

### Neu
- **Hinweis mit Umstellen-Knopf:** Solange die Reisebuchung noch ihre eigenen Busse nutzt, obwohl unter Ledermair › Import schon Busse zugeordnet sind, erscheint auf allen Seiten der Reisebuchung sowie auf Ledermair › Import und Ledermair › Fahrzeuge ein Hinweis. Ist alles bereit, kann man dort direkt „Jetzt auf Core-Fahrzeuge umstellen“ klicken; fehlt noch etwas, nennt der Hinweis die offenen Punkte.
- Der Hinweis warnt, wenn Stammdaten (z. B. IBAN, Kontoinhaber) im Core anders eingetragen sind als in der Reisebuchung – nach der Umstellung gelten die Core-Werte.

### Geändert
- Klarstellung: Die Zuordnung allein schaltet nicht um. Das bleibt bewusst so (Umstellung hängt Reisen auf die Core-Fahrzeuge um und übernimmt Bankdaten aus dem Core), ist jetzt aber nicht mehr zu übersehen.

## 2.3.0 – 2026-12-02

### Neu
- **Rabattcodes und Gutscheine zentral** unter Ledermair › Rabattcodes (ab Core 0.7.0). Beim ersten Aufruf werden die bisherigen Codes übernommen (gelten weiter nur in der Reisebuchung; Einlösungen, Guthaben, Ablaufdatum und „nur für Reise“ bleiben). Bei Storno bzw. Reiseabsage kommt die Einlösung zurück, beim Gutschein auch das Guthaben. Testdaten legen ihre Codes ebenfalls dort an.

### Geändert
- Reiter **„Busse“** erscheint nach der Umstellung auf Core-Fahrzeuge nicht mehr (Busse und Sitzpläne stehen unter Ledermair › Fahrzeuge). Vor der Umstellung zeigt er einen Hinweis mit Link zur Umstellung.
- Reiter **„Sitzpläne“ heißt jetzt „Sitzbelegung“** – dort steht, wer auf welchem Platz einer Reise sitzt.
- Reiter **„E-Mail-Texte“** und **„Codes & Gutscheine“** erscheinen nicht mehr, wenn der Core sie zentral verwaltet.

## 2.2.0 – 2026-12-01

### Geändert
- Das Menü „Reisebuchung“ steht jetzt unter **Ledermair › Reisebuchung** (ab Core 0.6.0). Die Bereiche (Buchungen, Reisen, Sitzpläne …, Einrichtung) erscheinen als Reiter oben; die eigene Reiterleiste der App ist dann ausgeblendet.
- Mit einem älteren Core (vor 0.6.0) bleibt das eigene Hauptmenü wie bisher.

## 2.1.0 – 2026-12-01

### Neu
- **E-Mails zentral unter Ledermair › E-Mail** (ab Core 0.5.0, API-Stand 5): Buchungseingang, Buchungsbestätigung, Zahlungserinnerung, Stornierung, Reiseabsage, Sitzplatzänderung und „Neue Buchung (an das Team)“. Texte, Empfänger und Ein/Aus werden dort gepflegt; jede E-Mail steht im Versandprotokoll mit der Buchungsnummer.
- Beim ersten Aufruf werden in der Reisebuchung angepasste Texte und die Adresse „Benachrichtigung bei neuer Buchung“ einmalig übernommen.
- Die Zahlungserinnerung lässt sich weiterhin vor dem Versand bearbeiten (Text kommt aus der zentralen Vorlage).

### Geändert
- Reiter „E-Mail-Texte“ verweist auf Ledermair › E-Mail. In den Einstellungen entfallen Absender und Benachrichtigungs-Adresse (stehen im Core).
- Der Gruß in den Standardtexten kommt aus der Signatur des Core (`{signatur}`).
- Ohne Core ab API-Stand 5 arbeitet die Reisebuchung unverändert mit ihren eigenen Texten. Der E-Mail-Verlauf je Buchung bleibt erhalten.

## 2.0.0 – 2026-12-01

Erste Version als Modul der **Ledermair Business Suite**. Benötigt **Ledermair Suite Core 0.1.0** (API-Stand 1), WordPress 6.5 und PHP 8.1.

### Neu
- **Anbindung an den Core.** Das Plugin meldet sich als Modul „rb“ an und erscheint unter „Ledermair“ in der Liste der Module sowie als Menüpunkt „Ledermair › Reisebuchung“.
- **Umstellung auf Core-Fahrzeuge** (Reisebuchung › Einrichtung, Abschnitt 3):
  - Die Prüfliste zeigt, ob jeder Bus einem Core-Fahrzeug zugeordnet ist (Ledermair › Import, Schritt 2) und ob alle gebuchten Plätze im Fahrzeug existieren. Außerdem vergleicht sie die Stammdaten.
  - Nach der Umstellung kommen die Busse mit Sitzplan, Ausstattung und Foto aus *Ledermair › Fahrzeuge*.
  - Firma, Telefon, Bankverbindung und AGB-/Datenschutz-Links kommen dann aus *Ledermair › Einstellungen*.
  - Die bisherige Bus-Nummer jeder Reise bleibt gespeichert (Spalte `bus_id_alt`). **Zurückstellen** ist jederzeit möglich.
- **Schutz gebuchter Plätze im Core.** Ein Fahrzeug-Sitzplan, bei dem gebuchte Plätze wegfallen oder gesperrt würden, lässt sich nicht speichern. Ein Fahrzeug, das Reisen nutzen, lässt sich nicht löschen. Dafür nutzt die Reisebuchung die Filter `ldm_sitzplan_aendern_erlaubt` und `ldm_fahrzeug_loeschen_erlaubt`.
- **Zahlungs-Schnittstelle** (`app/zahlungen.php`):
  - Rechnung und PayPal sind Bausteine derselben Schnittstelle.
  - Weitere Anbieter melden sich über den Filter `ldm_rb_zahlungsarten` an, und zwar mit Weiterleitung zur Bezahlseite, Rückkehr auf die Reiseseite (`#/zahlung`), Webhook (`admin-ajax.php?action=lmr_zahlung_webhook&art=…`) und Rückzahlung.
- **Zahlungsstatus** je Buchung: offen, Zahlung läuft, bezahlt, teilweise erstattet, erstattet oder storniert.
- **Zahlungsprotokoll** je Buchung (neue Tabelle `wp_lmr_payments`): Start, Zahlung, Rückzahlung, Abbruch, Umstellung auf Rechnung und manuelle Bestätigung. Sichtbar im Buchungsdialog.
- Kunden sehen weitere Zahlungsarten automatisch im Buchungsschritt „Zahlung“.

### Geändert
- **PayPal-Zugangsdaten** stehen jetzt in der WordPress-Option `ldm_rb_zahlung_paypal` statt in der eigenen Einstellungstabelle. Optional lassen sie sich über die Konstanten `LDM_RB_PAYPAL_CLIENT_ID` und `LDM_RB_PAYPAL_SECRET` in `wp-config.php` setzen. Die Werte werden beim Update automatisch übernommen, Client-ID und Secret danach in der alten Tabelle geleert.
- Reservierungen aller Online-Zahlungsarten werden nach Ablauf geprüft, nicht nur PayPal.
- Der Status „PayPal läuft“ heißt jetzt „Zahlung läuft“.
- Rückzahlungen laufen über die Zahlungsart der Buchung. Die Schaltfläche heißt „Über <Zahlungsart> zurückzahlen“.
- „Zahlung zurücknehmen“ gibt es nur noch bei Rechnungsbuchungen. Das war vorher schon so gemeint, ist jetzt aber auch serverseitig abgesichert.
- Der Mailer holt den Busnamen über die gemeinsame Bus-Abfrage (eigener Bus oder Core-Fahrzeug).

### Achtung
- **Vor dem Update** muss *Ledermair Suite Core* installiert und aktiv sein.
- Nach dem Update ändert sich an Bussen und Stammdaten **nichts**, bis Sie unter *Einrichtung* auf „Jetzt auf Core-Fahrzeuge umstellen“ klicken.
- Nach der Umstellung lassen sich im Menü „Busse“ der Reisebuchung keine Busse mehr bearbeiten. Die Seite zeigt die Fahrzeuge und verlinkt in den Core.
- Nach der Umstellung sind die Felder Firma, Telefon, Bank und AGB/Datenschutz in den Einstellungen der Reisebuchung schreibgeschützt.
- Die Website-Variante (ohne WordPress) wird nicht weiterentwickelt.

## 1.3.1 und älter

Ohne Changelog. Funktionsumfang laut ANLEITUNG.md der Version 1.3.1: Reiseübersicht, Sitzplatzwahl, Buchung auf Rechnung und PayPal, Codes und Gutscheine, E-Mail-Vorlagen, Sitzplan-Editor, Testdaten.
