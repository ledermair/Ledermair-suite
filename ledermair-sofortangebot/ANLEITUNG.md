# Anleitung – Ledermair Sofortangebot 1.0

## Neu in 1.3: Route wie bei Google Maps und Fahrplan
- Im Formular stehen Abfahrtsort, Zwischenziele und Ziel untereinander in Fahrtreihenfolge (A, B, C …). Darunter folgen die Stopps der Rückfahrt.
- Zwischenziele verschieben: am Griff ⠿ links neben dem Stopp anfassen und an die richtige Stelle ziehen – auch auf die Rückfahrt. Am Handy mit dem Finger.
- Nach „Preis berechnen“ zeigt die Karte **„Ihr Fahrplan“** Abfahrt, Ankunft und Weiterfahrt an jedem Halt sowie die Ankunft am Ziel. Die Aufenthaltsdauer kommt aus den Einstellungen (Zustieg, Pause, Sehenswürdigkeit) bzw. aus den Minuten, die der Kunde einträgt. Lenkpausen kommen aus **Ledermair → Kalkulation** (Lenkzeit).
- Testen auf wordpress.webscrew.de: eine Fahrt mit 2–3 Zwischenzielen anlegen, verschieben, rechnen, Fahrplan prüfen – auch am Handy.

## Was ist neu?
Das Sofortangebot rechnet jetzt mit den zentralen Daten des **Ledermair Suite Core**. Busse, Preise und Sätze pflegen Sie nur noch an einer Stelle – sie gelten dann gleich für alle Ledermair-Plugins.

## Update (zuerst auf dem Testserver wordpress.webscrew.de)
1. **Ledermair Suite Core 0.2.0** muss installiert und aktiv sein.
2. Im Core unter **Ledermair → Import** die Busse und Sätze aus dem Sofortangebot übernehmen (falls noch nicht geschehen).
3. Unter **Ledermair → Bustypen** bei allen Bustypen, die im Sofortangebot angeboten werden sollen, das Häkchen **„Sofortangebot“** setzen. Wichtig: Ein Bustyp *ohne* Häkchen bei irgendeinem Modul gilt für alle Module – dann bietet auch das Sofortangebot ihn an.
4. Unter **Ledermair → Einstellungen** den OpenRouteService-Schlüssel prüfen („Verbindung testen“).
5. Unter **Ledermair → Kalkulation** den Betriebshof (mit Koordinaten) prüfen.
6. Sofortangebot 1.0.0 als ZIP hochladen („Plugin ersetzen“).
7. **Sofortangebot → Einstellungen → Fuhrpark & Sätze (Core)**: Stimmt die Busliste?
8. **Sofortangebot → Probe-Rechner**: ein paar bekannte Fahrten rechnen und mit früheren Angeboten vergleichen.
9. Erst dann auf www.ledermair-reisen.at einspielen.

## Wo stelle ich was ein?
| Was | Wo |
|---|---|
| Busse, Sitze, €/km, €/Std., Mindestpreis, Tagessatz, Ausstattung | Ledermair → Bustypen |
| Betriebshof, MwSt., Rüstzeit, Zuschläge, Saisonen, Lenkzeiten, Zweitfahrer, Maut | Ledermair → Kalkulation |
| OpenRouteService-Schlüssel, Fahrzeit-Faktor, Länder der Ortssuche | Ledermair → Einstellungen |
| Preisspanne, max. Busse, Mindestvorlauf, Höchstdistanz | Sofortangebot → Einstellungen → Spanne & Grenzen |
| Stopp-Dauern, Extras (Anhänger …) | Sofortangebot → Einstellungen → Stopps & Extras |
| Verfügbarkeit, Anmiet-Aufschlag | Sofortangebot → Einstellungen → Verfügbarkeit |
| Anfragen, Webhook, reCAPTCHA | Sofortangebot → Einstellungen → Anfragen & E-Mail |
| E-Mail-Texte, Empfänger, Ein/Aus (ab 1.1.0) | Ledermair → E-Mail |
| Kartenbilder | Sofortangebot → Einstellungen → Fuhrpark & Sätze (Core) |

## Zurück auf 0.7.0
Die alten Einstellungen bleiben gespeichert. Einfach das ZIP von 0.7.0 wieder einspielen.
