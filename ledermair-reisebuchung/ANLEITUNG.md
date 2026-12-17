# Ledermair Reisebuchung – Anleitung (Version 2.0.0)

Online-Buchung der eigenen Busreisen: Reiseübersicht mit Kategorien, Länderfilter und Sortierung, Detailseite mit Abfahrts- und Rückkunftszeiten, Sitzplatzwahl im Bus (pro Reise abschaltbar), Preisgruppen (Erwachsene, Kinder, Senioren …), wählbare Zusatzleistungen, Buchung auf Rechnung, Rabattcodes und Gutscheine. Dazu ein Backend für Reisen, Buchungen, Busse, Kategorien, Abfahrtsorte, Codes, E-Mail-Texte und Einstellungen.

Ab Version 2.0.0 ist die Reisebuchung ein Modul der **Ledermair Business Suite** und läuft nur noch als WordPress-Plugin. Sie braucht das Plugin **„Ledermair Suite Core“** (ab 0.1.0).

Voraussetzungen: WordPress 6.5+, PHP 8.1+ mit PDO-MySQL, GD, mbstring, DOM und cURL (für PayPal).

## Update von 1.3.x auf 2.0.0 (zuerst auf wordpress.webscrew.de)

1. Datensicherung machen.
2. **Ledermair Suite Core** installieren und aktivieren, falls noch nicht geschehen.
3. `ledermair-reisebuchung-2.0.0.zip` hochladen › „Vorhandenes Plugin ersetzen“. Die PayPal-Zugangsdaten werden automatisch in die WordPress-Einstellungen übernommen. Sonst ändert sich nichts: Die Reisebuchung arbeitet weiter mit ihren eigenen Bussen.
4. **Ledermair › Import**, Schritt 2: Die Busse der Reisebuchung als Fahrzeuge übernehmen (identischer Sitzplan).
5. **Ledermair › Einstellungen**: Firma, Telefon, Bankverbindung, AGB- und Datenschutz-Link prüfen.
6. **Reisebuchung › Einrichtung › 3. Ledermair Suite Core**: Die Prüfliste muss überall grün sein. Dann auf **„Jetzt auf Core-Fahrzeuge umstellen“** klicken.
7. Kontrolle: eine Reise öffnen (Sitzplan, Foto), eine Testbuchung auf Rechnung durchführen, die E-Mail mit der Bankverbindung prüfen.

**Zurückstellen:** Über denselben Abschnitt jederzeit möglich. Die Reisen bekommen dann wieder ihre bisherigen Busse.

## Zuordnung ≠ Umstellung (ab 2.4.0)
Die Zuordnung unter **Ledermair › Import** sagt nur, welcher alte Bus zu welchem Core-Fahrzeug gehört. Umgeschaltet wird erst mit dem Knopf **„Jetzt auf Core-Fahrzeuge umstellen“**. Er steht jetzt auch im gelben Hinweis oben auf jeder Seite der Reisebuchung. Vorher prüfen: Stimmen Kontoinhaber und IBAN unter Ledermair › Einstellungen? Zurückstellen geht jederzeit unter Reisebuchung › Einrichtung.

## Nach der Umstellung

- **Busse** pflegen Sie unter *Ledermair › Fahrzeuge*. Das Menü „Busse“ der Reisebuchung zeigt sie nur noch an.
- Ein Sitzplan, bei dem gebuchte Plätze wegfallen würden, lässt sich im Core nicht speichern. Ein Fahrzeug, das Reisen nutzen, lässt sich nicht löschen.
- **Firma, Telefon, Bank, AGB/Datenschutz** pflegen Sie unter *Ledermair › Einstellungen*. In den Einstellungen der Reisebuchung sind diese Felder schreibgeschützt.

## Zahlungsarten

- **Rechnung** gibt es immer. **PayPal** wird unter Reisebuchung › Einstellungen eingerichtet; die Zugangsdaten liegen in WordPress (Option `ldm_rb_zahlung_paypal`) und können alternativ als Konstanten `LDM_RB_PAYPAL_CLIENT_ID` und `LDM_RB_PAYPAL_SECRET` in `wp-config.php` stehen.
- **Weitere Anbieter** (z. B. Kreditkarte/EPS) kommen als kleines Zusatz-Plugin über die Zahlungs-Schnittstelle dazu (siehe `app/zahlungen.php`). Sie erscheinen dann automatisch im Buchungsschritt „Zahlung“. Webhook-Adresse für den Anbieter: `https://ihre-domain/wp-admin/admin-ajax.php?action=lmr_zahlung_webhook&art=<kürzel>`.
- Jede Buchung zeigt im Dialog den **Zahlungsstatus** (offen, Zahlung läuft, bezahlt, teilweise erstattet, erstattet, storniert) und das **Zahlungsprotokoll**.

## A) WordPress-Plugin

1. WP-Admin › Plugins › Installieren › **Plugin hochladen** › ZIP wählen › Aktivieren. Die Tabellen (`wp_lmr_…`) werden angelegt.
2. Neuer Menüpunkt **Reisebuchung** im WordPress-Admin mit Buchungen, Reisen, Neue Reise, Sitzpläne, Busse, Kategorien & Orte, Codes & Gutscheine, E-Mail-Texte, Einstellungen und Einrichtung. **Die gesamte Pflege läuft dort** – Anmeldung mit dem WordPress-Benutzer, keine eigenen Zugänge. Berechtigt sind Administratoren und (abschaltbar unter Einrichtung) Redakteure.
3. Reisebuchung › **Einrichtung**: „Seite ‚Unsere Reisen‘ anlegen“ – oder auf einer Seite den Shortcode einfügen (Block „Shortcode“):
   - `[ledermair_reisen]` – Standard: 3 Reisen nebeneinander
   - `spalten="2"`, `"3"`, `"4"` oder `"auto"` – Reisen nebeneinander; auf Tablet und Handy automatisch weniger
   - `breite="voll"` – nutzt die ganze Bildschirmbreite, auch wenn das Theme nur eine schmale Inhaltsspalte hat
   - `theme="auto"` – dunkler Modus nach Geräte-Einstellung
   - Beispiel: `[ledermair_reisen spalten="3" breite="voll"]`
4. Alle E-Mails gehen über den Mailversand von WordPress raus (Einstellungen von WordPress bzw. ein SMTP-Plugin wie „WP Mail SMTP“). Ab Version 2.1.0 (mit Core 0.5.0) werden die E-Mail-Texte und die Adresse für neue Buchungen zentral unter **Ledermair › E-Mail** gepflegt – mit Editor, Vorschau und Versandprotokoll.
5. Bilder liegen unter `wp-content/uploads/ledermair-reisebuchung`. Deaktivieren löscht nichts; beim Löschen werden Daten nur entfernt, wenn das unter Einrichtung angehakt ist.

Hinweis: Wenn ein Caching-Plugin aktiv ist, die Seite mit dem Shortcode vom Cache ausnehmen (freie Plätze sollen immer aktuell sein).

## B) Eigenständige Website (IONOS) – wird nicht mehr weiterentwickelt

Die folgenden Schritte gelten nur noch für die alte Version 1.3.1.

1. Bei IONOS eine MySQL-Datenbank anlegen (Hosting › Datenbanken) und Host, Datenbankname, Benutzer und Passwort notieren.
2. ZIP entpacken und den Ordner `ledermair-reisebuchung` per SFTP hochladen, z. B. in das Verzeichnis einer Subdomain.
3. Im Browser `https://ihre-domain/install.php` öffnen, Datenbankdaten, Firmenname und Administrator eintragen → **Jetzt installieren**. Die Datei `config.php` wird geschrieben.
4. Danach ist `install.php` gesperrt. Sie dient nur noch zum Zurücksetzen eines Administrator-Passworts (dazu ist das Datenbank-Passwort nötig).
5. Backend: `https://ihre-domain/#/admin` (Link „Backend“ in der Fußzeile). Bei der WordPress-Variante gibt es stattdessen das Menü „Reisebuchung“ im WordPress-Admin.
6. E-Mail: Unter Einstellungen die SMTP-Daten eintragen (IONOS: `smtp.ionos.de`, Port 587, STARTTLS, Benutzer = vollständige E-Mail-Adresse). Ohne SMTP wird PHP `mail()` verwendet – das landet öfter im Spam.
7. Geschützt per `.htaccess`: `config.php`, Ordner `app/`; in `uploads/` werden keine Skripte ausgeführt.

## Testdaten

Ab Version 2.5.0 legt die Reisebuchung **keine Beispieldaten** mehr an – weder Beispielreisen, Testbuchungen und Beispiel-Codes noch Beispiel-Kategorien, -Zustiegsorte oder -Busse bei einer Neuinstallation. Kategorien und Orte legen Sie unter **Kategorien & Orte** selbst an, die Busse kommen aus **Ledermair › Fahrzeuge**.

Wurden mit einer früheren Version Testdaten geladen, erscheint unter **Einrichtung** bzw. **Einstellungen** der Knopf **„Testdaten entfernen“**. Er löscht nur die Beispielreisen mit ihren Testbuchungen und die Beispiel-Codes – eigene Reisen, Busse, Kategorien, Orte und E-Mail-Texte bleiben erhalten.

## Erste Schritte im Backend

1. **Einstellungen**: Bankverbindung (steht in der Buchungs-Mail), Zahlungsziel, Absender, Benachrichtigungs-Adresse, Links zu AGB und Datenschutz.
2. **Busse**: Sitzplan im **Editor** gestalten. Jede Reihe hat 5 Felder (2 links, Gang, 2 rechts). Werkzeug wählen (Sitz, Reiseleitung, Tür, WC, Leer) und die Felder anklicken; Reihen mit „+“ einfügen, mit „×“ löschen, „Reihe hinten anfügen“. So lassen sich z. B. eine Hintertür rechts (links daneben weiter Sitze) oder eine letzte Reihe mit 4 oder 5 Sitzen abbilden. Die Nummern vergibt das System automatisch, Reihe für Reihe von links nach rechts. Rechts daneben sehen Sie, wie Kunden den Plan sehen. Ausstattung anklicken, Foto hochladen. Hinweis: Ist der Bus schon Reisen mit Buchungen zugeordnet, müssen die gebuchten Platznummern erhalten bleiben; verschiebt sich durch Änderungen die Nummerierung, behalten Gäste ihre Nummer – größere Umbauten daher lieber als neuen Bus anlegen und bei der Reise wechseln.
3. **Kategorien & Orte**: eigene Kategorien und Abfahrtsorte anlegen, umbenennen, sortieren, deaktivieren. Löschen nur, wenn keine Reise sie verwendet.
4. **E-Mail-Texte**: sieben Vorlagen (Buchungseingang, Buchungsbestätigung, Zahlungserinnerung, Stornierung, Reiseabsage, Sitzplatzänderung, Info an Ledermair) mit Editor und Platzhaltern wie `{name}`, `{reise}`, `{reisende}`, `{betrag}`, `{zahlungsfrist}`, `{bankverbindung}`, `{rueckkunft}`, `{grund}`. Vorschau und Test-Mail an sich selbst.
5. **Reisen**: Titel, Kategorie, Land, Datum (bei Mehrtagesreisen Rückreise + EZ-Zuschlag), Kurztext, Beschreibung und Leistungen im Editor, Foto, **Buchung & Anzeige** (Sitzplatzwahl ein/aus, Mindestteilnehmer und freie Plätze anzeigen ja/nein), **Fahrpreise pro Person** („Preis gilt“: pro Person oder pro Person im Doppelzimmer mit Einzelzimmerzuschlag – eine Person allein zahlt immer den Zuschlag) als Preisgruppen (z. B. Erwachsene, Kinder 6–14 Jahre, Senioren ab 65 – „Kind“ ankreuzen für Kinderpreise), **Zusatzleistungen** (Preis, Kinderpreis optional, pro Person oder pro Buchung, wählbar oder immer dabei, mit dem Reisepreis oder **zahlbar vor Ort** wie die Kurtaxe – vor Ort ist immer dabei und nie wählbar), Bus, Mindestteilnehmer, „Rentabel ab“ (mit Rechenhilfe), Abfahrtsorte mit **Abfahrt und Rückkunft**. Status „Online“ macht die Reise buchbar.

## Abläufe

- **Buchung**: Kunde wählt die Anzahl je Preisgruppe und den Zustieg, dann die Plätze im Bus (entfällt ohne Sitzplatzwahl – Button „Weiter zu den Reisenden“, Plätze vergibt das System), trägt die Namen ein, wählt bei Zimmerpreisen Doppel- oder Einzelzimmer, wählt wählbare Zusatzleistungen (kommen zum Reisepreis; „zahlbar vor Ort“ wird extra ausgewiesen und nicht verrechnet), löst ggf. einen Code ein und bucht auf Rechnung. Doppelbuchungen eines Platzes sind auf Datenbankebene ausgeschlossen. Er erhält „Buchungseingang“, Ledermair „Info an Ledermair“.
- **Zahlungsfrist**: Buchung + Zahlungsziel, spätestens X Tage vor Abreise. Überfällige Buchungen sind rot markiert.
- **Bezahlt**: Buchungen › „Bezahlt“ (optional mit Buchungsbestätigung). **Erinnerung**: Text vor dem Senden anpassbar. **Stornieren**: Grund, Plätze sofort frei, Code wird zurückgebucht, optional Mail.
- **Reise absagen**: in der Reise › „Reise absagen“ – storniert alle Buchungen, bucht Codes zurück, verschickt die Absage-Mail.
- **Buswechsel**: im Reise-Formular einen anderen Bus wählen. Platznummern bleiben, wo möglich; sonst Vorschlag zur Umsetzung + Mail „Sitzplatzänderung“.
- **Sitzpläne**: Belegung je Reise, Passagierliste, Zustiege mit Personenzahl, Summe „Zusatzleistungen bestellen“ (Personen bzw. Buchungen, „vor Ort“ markiert) und Passagierliste als CSV (Excel).
- **Duplizieren**: Reise mit neuem Datum als Entwurf kopieren.
- **Codes**: Ermäßigung in % oder €, Freikarten, Wertgutschein mit Restguthaben (Gutschein-Ansicht zum Verschenken), max. Einlösungen, Ablaufdatum, auf eine Reise beschränkbar.

## PayPal (ab Version 1.3.1)

1. **PayPal-Geschäftskonto** eröffnen bzw. verwenden und von PayPal verifizieren lassen.
2. Auf **developer.paypal.com** mit diesem Konto anmelden › „Apps & Credentials“ › oben **Sandbox** wählen › „Create App“. **Client-ID** und **Secret** kopieren.
3. Backend › **Einstellungen › PayPal**: Modus „Testmodus (Sandbox)“, Client-ID und Secret eintragen, „PayPal als Zahlungsart anbieten“ anhaken, speichern, **PayPal-Verbindung testen**.
4. **Testen**: Auf der Website eine Reise buchen, Zahlungsart PayPal, mit dem Test-Käuferkonto aus „Sandbox › Accounts“ bezahlen. Die Buchung steht danach im Backend als „bezahlt“ mit PayPal-Transaktionsnummer, der Kunde erhält die Buchungsbestätigung. Im Sandbox-Händlerkonto (sandbox.paypal.com) sehen Sie die Zahlung.
5. **Live schalten**: In developer.paypal.com auf **Live** umschalten, dort eine App anlegen, die Live-Client-ID und das Live-Secret eintragen, Modus „Live“ wählen, speichern, Verbindung testen.

Ablauf und Regeln:
- Beim Klick auf den PayPal-Button wird die Buchung angelegt und die Plätze werden **reserviert** (Standard 15 Minuten, einstellbar). Im Backend steht sie als „PayPal läuft“.
- Zahlung bestätigt → Status „bezahlt“, Buchungsbestätigung an den Kunden, Info an Ledermair.
- Zahlung abgebrochen → der Kunde kann erneut zahlen, **stattdessen auf Rechnung buchen** oder die Plätze freigeben.
- Fenster geschlossen oder Internet weg → nach Ablauf der Reservierung prüft das System bei PayPal: bereits bestätigt → wird kassiert und bestätigt, sonst Storno und die Plätze werden frei. Es wird nie etwas abgebucht, ohne dass die Buchung gilt.
- **Rückzahlung**: beim Stornieren per Haken (ganz oder Teilbetrag, z. B. abzüglich Stornogebühr), in den Buchungsdetails „Über PayPal zurückzahlen“ oder automatisch bei „Reise absagen“.
- Codes und Gutscheine funktionieren auch mit PayPal; bezahlt wird der Betrag nach Abzug. Ist der Betrag 0 €, ist keine Zahlung nötig.
- Voraussetzung am Server: PHP-Erweiterung **cURL** (bei IONOS und üblichen WordPress-Hostings vorhanden). Die Datenschutzerklärung um PayPal ergänzen.

## Noch nicht enthalten

Rechnungs-PDF, Online-Verkauf von Gutscheinen, Kundenkonto, zweiter Bus gleichzeitig pro Reise.

## Entwicklung

Quellcode: `src/app` (PHP-Kern, gemeinsam), `src/assets/js` (Oberfläche), `src/assets/app.src.css`, `standalone/`, `wordpress/`. `./build.sh` erzeugt beide ZIPs (CSS wird auf `#lmr-app` begrenzt, Schrift Raleway lokal eingebunden).
