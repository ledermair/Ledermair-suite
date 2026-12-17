# Tirol erFAHREN – WordPress-Plugin (Ledermair Reisen)

Version 2.0.0 · WordPress 6.5+ · PHP 8.1+ · MySQL/MariaDB (die WordPress-Datenbank) · **braucht „Ledermair Suite Core“ ab 0.3.0**

Gleiche Funktionen wie die eigenständige Seite (v1.1): Touren-Katalog „Tirol erFAHREN“, Preisrechner nach WKO-Preistabelle mit 50 % Förderung und Eigenanteil pro Kind, passender Bus zur Gruppengröße, Anfrage an Ledermair, Backend für Touren, Anfragen, WKO-Preise, Bus## Update von 1.8 auf 2.0 (zuerst auf dem Testserver)

1. **Ledermair Suite Core 0.3.0** einspielen.
2. Im Core unter **Ledermair › Bustypen** bei den Bussen für Schulausflüge das Häkchen **„Tirol erFAHREN“** setzen (Sitzplätze und Foto prüfen). Die Preise je km und Stunde dieser Bustypen gelten für die Anfahrt ab dem Betriebshof.
3. **Ledermair › Kalkulation:** Betriebshof, USt. und Maut prüfen. **Ledermair › Einstellungen:** OpenRouteService-Schlüssel prüfen.
4. Tirol erFAHREN 2.0.0 als ZIP hochladen („Plugin ersetzen“).
5. Team-Mitglieder ohne Admin-Rechte bekommen in WordPress die Rolle **„Ledermair Team“**. Danach im WordPress anmelden und die Seite mit dem Shortcode öffnen – der Menüpunkt **Backend** erscheint automatisch.
6. Im App-Backend unter **WKO-Preise** den Schalter „Anfahrt ab Betriebshof verrechnen“ prüfen und speichern.
7. Ein paar Touren mit bekannten Schulen nachrechnen und eine Testanfrage schicken.

## Neuinstallation

1. Zuerst den **Ledermair Suite Core** installieren und einrichten.
2. Plugin hochladen und aktivieren. Dabei werden die Tabellen (`wp_lte_…`) angelegt.
3. Links im Admin-Menü **Tirol erFAHREN** › **Seite mit Shortcode anlegen** (oder den Shortcode aus **Ledermair › Übersicht** kopieren).
4. Im WordPress angemeldet die Seite öffnen › **Backend**: Touren importieren, Fotos laden, freigeben; WKO-Preise prüfen.

## Wie wird gerechnet?

| Teil | Berechnung | gefördert |
|---|---|---|
| Anfahrt Betriebshof → Schule und zurück | Ledermair-Sätze aus dem Core, ohne Zuschläge | nein |
| Fahrt mit der Klasse (Schule → Stationen → Schule) | WKO-Preistabelle, Mindestpreis je Fahrt | ja |
| Maut | Mauttabelle des Core | nein |
| Guide, Parken | WKO-Tabelle bzw. Parkgebühr der Tour | ja |

Alle Beträge inkl. USt. Gerechnet wird auf dem Server.

(Betriebshof, echte Busse mit Fotos) prüfen.

## Shortcode-Optionen

- `[tirol_erfahren]` – Standard
- Ab 2.4.0 ohne Kopfzeile (kein Logo, kein „Anmelden“/„Backend“). `kopfzeile="1"` zeigt sie wieder
- `logo="0"` – Ledermair-Logo ausblenden (nur mit Kopfzeile)
- `footer="0"` – Fußzeile der App ausblenden
- `theme="auto"` – dunkler Modus nach Geräte-Einstellung (Standard: immer hell)

## Technik

- Daten: eigene Tabellen mit Präfix `wp_lte_` in der WordPress-Datenbank, Bilder unter `wp-content/uploads/tirol-erfahren` (Skriptausführung per .htaccess gesperrt).
- Schnittstelle: `wp-admin/admin-ajax.php?action=lte_api&r=…` (eigene Session + CSRF-Schutz wie bisher).
- Darstellung: Das CSS gilt nur innerhalb von `#lte-app`; Theme-Styles werden dort zurückgesetzt, damit die App in jedem Theme gleich aussieht.
- PHP-Code im Namespace `Ledermair\TirolErfahren` – keine Konflikte mit WordPress oder anderen Plugins.
- Deaktivieren löscht nichts. Löschen des Plugins entfernt die Daten nur, wenn das im Admin unter „Daten“ angehakt ist.
- Update: neue ZIP-Version hochladen („Plugin ersetzen“) – Tabellen werden automatisch nachgezogen.

## Entwicklung

- Quellen: `src/js/*.js`, `src/app.css`; nach Änderungen `./build.sh` ausführen (erzeugt `assets/app.js` und das auf `#lte-app` begrenzte `assets/app.css`, braucht python3).
- Server: `app/` (API, Mailer, Preisrechnung `schule.php`, Schema), WordPress-Anbindung in `includes/plugin.php`, Anbindung an den Core in `includes/core-anbindung.php`, HTML-Gerüst in `includes/template.php`.

## Wichtig für die Förderung

Unverändert gegenüber der eigenständigen Seite: Ledermair muss bei der WKO die Einverständniserklärung für Busunternehmungen einreichen (https://forms.office.com/e/GFQxmhZbCc), damit Schulen Ledermair als Wunsch-Busunternehmen angeben können.

## E-Mails (ab 2.1.0)

Mit Core 0.5.0 stehen alle E-Mails dieses Plugins unter **Ledermair › E-Mail** (Gruppe „Tirol erFAHREN“): Texte im Editor, Team-Adressen, Ein/Aus, Vorschau und Versandprotokoll. Die frühere Einstellung „Benachrichtigungen an“ wurde dorthin übernommen. Server-Code: `app/mail-zentral.php`.
