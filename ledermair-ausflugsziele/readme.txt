=== Ledermair Ausflugsziele & Incentives ===
Requires at least: 6.5
Requires Plugins: ledermair-suite-core
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 4.5.0
License: Proprietär

Ausflugsziele und Firmen-Incentives. Teil der Ledermair Business Suite (braucht den Ledermair Suite Core). Shortcodes: [ledermair_ausflugsziele], bereich="incentives".

== Beschreibung ==
Ausflugsziele in Tirol und Umgebung tragen sich selbst als Partner ein. Kunden (Vereine, Firmen, Gruppen) wählen Ausflugsziel oder Incentive, Teilnehmerzahl und Startadresse und sehen sofort eine grobe Schätzung für Bus und Eintritt. Die Anfrage geht direkt an Ledermair Reisen.

== Installation ==
Siehe ANLEITUNG.md im Plugin-Ordner.

== Changelog ==
= 4.0.0 =
* Umstellung auf den Ledermair Suite Core, Preis auf dem Server, Tirol erFAHREN wieder eigenes Plugin (siehe CHANGELOG.md).
= 3.1.0 =
* Backend im WordPress-Admin (Menü „Ledermair Ausflüge“), Anmeldung des Teams über den WordPress-Login; Administratoren = alle Rechte, Redakteure = Mitarbeiter.
* Seiten ohne App-Logo, Bereichs-Reiter und Fußzeile – nur kleine Kontoleiste; Umschalten der Bereiche über das WordPress-Menü.
* E-Mail-Links führen ins WordPress-Backend.
= 3.0.0 =
* Plugins „Ausflugsziele & Firmen-Incentives“ und „Tirol erFAHREN“ zusammengelegt: ein Plugin, drei Bereiche, gemeinsame Konten, Busflotte und ein Backend.
* Shortcode-Attribut bereich="ausflugsziele|incentives|schule"; [tirol_erfahren] und [ledermair_incentives] als Kurzformen.
* Tirol erFAHREN: Touren nur vom Team, Registrierung nur für Lehrpersonen; Schulrechner wählt den passenden Bus aus dem Fuhrpark („Ihr Bus“).
* Backend: Filter nach Bereich bei Angeboten und Anfragen, Reiter WKO-Preise.
* Datenübernahme aus dem Plugin „Tirol erFAHREN“ im WordPress-Admin.
= 2.0.1 =
* Anmeldung ohne PHP-Session (signierte Cookies): behebt „Sitzung abgelaufen“ auf Hosts bzw. mit Plugins, bei denen PHP-Sessions nicht erhalten bleiben.
* Veraltetes Sicherheits-Token wird automatisch erneuert.
= 2.0.0 =
* Erste Version als WordPress-Plugin (Basis: eigenständige Seite v1.6 / Code 1.7.0, Ausgabe „Ausflugsziele & Firmen-Incentives“).
