# Ledermair Ausflugsziele & Incentives – WordPress-Plugin (Ledermair Reisen)

Version 4.0.0 · WordPress 6.5+ · PHP 8.1+ · MySQL/MariaDB (die WordPress-Datenbank) · **braucht „Ledermair Suite Core“ ab 0.3.0**

Zwei Bereiche mit gemeinsamen Konten und einem Backend:

| Bereich | Shortcode | Angebote kommen von |
|---|---|---|
| Ausflugsziele | `[ledermair_ausflugsziele]` | Partner registrieren sich selbst („Partner werden“), Ledermair gibt frei |
| Firmen-Incentives | `[ledermair_ausflugsziele bereich="incentives"]` (oder `[ledermair_incentives]`) | wie Ausflugsziele |

Tirol erFAHREN ist ein eigenes Plugin (Shortcode `[tirol_erfahren]`). Alle Shortcodes der Suite mit Kopier-Knopf stehen unter **Ledermair › Übersicht**.

## Update von 3.x auf 4.0 (zuerst auf dem Testserver)

1. **Ledermair Suite Core 0.3.0** einspielen.
2. Wurden mit 3.x Daten aus „Tirol erFAHREN“ übernommen? Dann bitte vorher klären, welche Touren und Schulanfragen nach dem Update im Plugin **Tirol erFAHREN 2.0** weiterlaufen sollen. In diesem Plugin werden sie ab 4.0 nicht mehr angezeigt, bleiben aber in der Datenbank.
3. Im Core unter **Ledermair › Bustypen** bei den Bussen für Ausflüge das Häkchen **„Ausflugsziele & Incentives“** setzen und die Preise prüfen (€/km, €/Std., Grundpreis, Mindestpreis, ggf. Tagessatz).
4. **Ledermair › Kalkulation:** Betriebshof, USt., Zuschläge (Wochentag, Feiertag, Saison, Nacht), Lenkzeiten und Maut prüfen. **Ledermair › Einstellungen:** OpenRouteService-Schlüssel prüfen.
5. Plugin-ZIP 4.0.0 hochladen („Plugin ersetzen“).
6. Ein paar bekannte Fahrten im Rechner nachrechnen (Detailseite) und mit dem **Probe-Rechner** des Core vergleichen. Eine Testanfrage schicken.

## Neuinstallation

1. Zuerst den **Ledermair Suite Core** installieren und einrichten.
2. Plugin hochladen und aktivieren (Tabellen `wp_lma_…` werden angelegt).
3. **Ledermair Ausflüge › Einrichtung**: je Bereich „Seite anlegen“ (Entwurf), veröffentlichen und ins WordPress-Menü hängen.
4. **Ledermair Ausflüge › Angebote**: Ausflugsziele und Incentives importieren, Fotos laden, freigeben.

## Wie wird gerechnet?

- **Bus:** Standard-Kalkulation des Core (wie Sofortangebot). Strecke Betriebshof → Abholort → Ziel → Abholort → Betriebshof.
  - km und Einsatzzeit bzw. Tagessatz, Grundpreis, Mindestpreis.
  - Zuschläge für Wochentag, Feiertag und Saison; ohne Datum ohne Zuschläge.
  - Nachtzuschlag, zweite:r Fahrer:in, Maut.
- **Im Plugin:** Rabattcode, Eintritte (Tarife, Gruppenpreis, Freiplätze), Parkgebühr, Preis pro Person.
- Alle Beträge inkl. USt. Gerechnet wird auf dem Server. Die Übersicht schätzt über die Luftlinie („ca.“), die Detailseite rechnet mit dem Routenplaner.

## Backend (WordPress-Admin › Ledermair Ausflüge)

Angebote, Anfragen, Bus & Preise (Hinweis auf den Core), Rabattcodes, App-Konten, Rollen & Rechte, Einstellungen, Einrichtung.

**Zugang:**
- WordPress-Administratoren haben alle Rechte.
- Redakteure und die Rolle „Ledermair Team“ sehen Angebote und Anfragen.
- Partner und Kunden haben eigene App-Konten.

## Shortcode-Optionen

Ab 4.4.0 ohne Kopfzeile (kein Logo, kein „Anmelden“/„Backend“ auf der Website). `kopfzeile="1"` zeigt sie wieder, dann `logo="1"` mit Logo · `footer="1"` Fußzeile mit Hotline · `theme="auto"`/`"dark"` dunkler Modus. Pro Seite nur einmal einbindbar.

## Partner und Kunden ohne Kopfzeile (ab 4.4.0)
- **Partner** (Ausflugsziele): Link auf die Seite mit `#partner` anhängen, z. B. `…/ausflugsziele/#partner` – dort „Anmelden“ oder „Als Ausflugsziel registrieren“. Diesen Link z. B. im Website-Menü oder in der Partner-E-Mail verwenden.
- **Kunden** registrieren sich bei der Anfrage; angemeldet sehen sie oben „Mein Konto · Abmelden“.

## Technik

- Daten: Tabellen `wp_lma_…`, Bilder `wp-content/uploads/ledermair-ausflugsziele`. Namespace `Ledermair\Ausflugsziele`, CSS auf `#lma-app` begrenzt.
- Schnittstelle: `admin-ajax.php?action=lma_api&r=…`. Preise über `POST preis` (Detailseite) und `POST preise` (Übersicht).
- Anbindung an den Core: `includes/core-anbindung.php`. Preisrechnung: `app/preis.php`.
- Deaktivieren löscht nichts; Löschen entfernt Daten nur, wenn im Admin angehakt.

## Entwicklung

Quellen `src/js/*.js`, `src/app.css`; danach `./build.sh` (erzeugt `assets/app.js` und `assets/app.css`, braucht python3).

## E-Mails (ab 4.1.0)

Mit Core 0.5.0 stehen alle E-Mails dieses Plugins unter **Ledermair › E-Mail** (Gruppe „Ausflugsziele & Incentives“): Texte im Editor, Team-Adressen, Ein/Aus, Vorschau und Versandprotokoll. Die frühere Einstellung „Benachrichtigungen an“ wurde dorthin übernommen. Server-Code: `app/mail-zentral.php`.
