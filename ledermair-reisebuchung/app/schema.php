<?php
declare(strict_types=1);
/** Tabellen, Grunddaten und Standard-E-Mail-Texte. install() ist mehrfach aufrufbar – bestehende Daten bleiben. */
namespace Ledermair\Reisen;

function schema_sql(): array {
  $e = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
  return [
"CREATE TABLE IF NOT EXISTS {settings} (k VARCHAR(64) PRIMARY KEY, v MEDIUMTEXT) $e",
"CREATE TABLE IF NOT EXISTS {users} (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL UNIQUE, pass_hash VARCHAR(255) NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '', active TINYINT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, last_login DATETIME NULL) $e",
"CREATE TABLE IF NOT EXISTS {categories} (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, sort INT NOT NULL DEFAULT 0, active TINYINT NOT NULL DEFAULT 1) $e",
"CREATE TABLE IF NOT EXISTS {stops} (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL, sort INT NOT NULL DEFAULT 0, active TINYINT NOT NULL DEFAULT 1) $e",
"CREATE TABLE IF NOT EXISTS {buses} (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, rows_def VARCHAR(120) NOT NULL, door_mid INT NOT NULL DEFAULT 0, blocked VARCHAR(120) NOT NULL DEFAULT '', equipment TEXT, style VARCHAR(20) NOT NULL DEFAULT 'modern', image VARCHAR(190) NULL, sort INT NOT NULL DEFAULT 0) $e",
"CREATE TABLE IF NOT EXISTS {trips} (id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(190) NOT NULL, category_id INT NULL, country CHAR(2) NOT NULL DEFAULT 'AT', start_date DATE NOT NULL, end_date DATE NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0, single_supp DECIMAL(10,2) NULL, child_age VARCHAR(60) NOT NULL DEFAULT '', bus_id INT NULL, min_pax INT NOT NULL DEFAULT 0, break_even INT NOT NULL DEFAULT 0, bus_cost DECIMAL(10,2) NULL,
  short_text VARCHAR(300) NOT NULL DEFAULT '', description MEDIUMTEXT, services MEDIUMTEXT, image VARCHAR(190) NULL, status VARCHAR(12) NOT NULL DEFAULT 'draft', cancel_reason VARCHAR(500) NULL,
  created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX(start_date), INDEX(status)) $e",
"CREATE TABLE IF NOT EXISTS {trip_stops} (trip_id INT NOT NULL, stop_id INT NOT NULL, dep_time TIME NOT NULL, ret_time TIME NULL, PRIMARY KEY(trip_id, stop_id)) $e",
"CREATE TABLE IF NOT EXISTS {trip_admissions} (id INT AUTO_INCREMENT PRIMARY KEY, trip_id INT NOT NULL, name VARCHAR(190) NOT NULL, price_adult DECIMAL(10,2) NOT NULL DEFAULT 0, price_child DECIMAL(10,2) NOT NULL DEFAULT 0, mode VARCHAR(4) NOT NULL DEFAULT 'incl', sort INT NOT NULL DEFAULT 0, INDEX(trip_id)) $e",
"CREATE TABLE IF NOT EXISTS {bookings} (id INT AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NULL UNIQUE, trip_id INT NOT NULL, stop_id INT NOT NULL,
  name VARCHAR(190) NOT NULL, email VARCHAR(190) NOT NULL, phone VARCHAR(60) NOT NULL DEFAULT '', street VARCHAR(190) NOT NULL DEFAULT '', zip VARCHAR(20) NOT NULL DEFAULT '', city VARCHAR(120) NOT NULL DEFAULT '', note TEXT,
  subtotal DECIMAL(10,2) NOT NULL DEFAULT 0, discount DECIMAL(10,2) NOT NULL DEFAULT 0, total DECIMAL(10,2) NOT NULL DEFAULT 0, code VARCHAR(40) NULL, pay_method VARCHAR(20) NOT NULL DEFAULT 'invoice',
  status VARCHAR(12) NOT NULL DEFAULT 'open', due_date DATE NULL, created_at DATETIME NOT NULL, paid_at DATETIME NULL, cancelled_at DATETIME NULL, cancel_reason VARCHAR(500) NULL,
  reminders INT NOT NULL DEFAULT 0, last_reminder DATETIME NULL, INDEX(trip_id), INDEX(status)) $e",
"CREATE TABLE IF NOT EXISTS {booking_travelers} (id INT AUTO_INCREMENT PRIMARY KEY, booking_id INT NOT NULL, trip_id INT NOT NULL, seat INT NOT NULL, seat_lock INT NULL, name VARCHAR(190) NOT NULL,
  type VARCHAR(6) NOT NULL DEFAULT 'adult', options VARCHAR(500) NOT NULL DEFAULT '[]', price DECIMAL(10,2) NOT NULL DEFAULT 0, INDEX(booking_id), UNIQUE KEY seat_unique (trip_id, seat_lock)) $e",
"CREATE TABLE IF NOT EXISTS {codes} (id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) NOT NULL UNIQUE, type VARCHAR(12) NOT NULL, value DECIMAL(10,2) NOT NULL DEFAULT 0, balance DECIMAL(10,2) NULL,
  max_uses INT NOT NULL DEFAULT 0, used INT NOT NULL DEFAULT 0, valid_until DATE NULL, trip_id INT NULL, note VARCHAR(300) NOT NULL DEFAULT '', active TINYINT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL) $e",
"CREATE TABLE IF NOT EXISTS {mail_templates} (k VARCHAR(30) PRIMARY KEY, subject VARCHAR(300) NOT NULL, body MEDIUMTEXT NOT NULL, active TINYINT NOT NULL DEFAULT 1, updated_at DATETIME NOT NULL) $e",
"CREATE TABLE IF NOT EXISTS {mail_log} (id INT AUTO_INCREMENT PRIMARY KEY, booking_id INT NULL, tpl VARCHAR(30) NOT NULL, to_addr VARCHAR(190) NOT NULL, subject VARCHAR(300) NOT NULL, ok TINYINT NOT NULL, error VARCHAR(500) NULL, created_at DATETIME NOT NULL, INDEX(booking_id)) $e",
  ];
}

/** Beschreibung der E-Mail-Vorlagen (Reihenfolge = Anzeige im Backend) */
const TEMPLATES = [
  'buchung'     => ['Buchungseingang', 'Geht sofort nach der Online-Buchung an den Kunden (mit Zahlungsinformationen).'],
  'bestaetigung'=> ['Buchungsbestätigung', 'Automatisch nach einer PayPal-Zahlung – und wenn Sie eine Rechnungsbuchung als bezahlt markieren (abschaltbar beim Klick).'],
  'erinnerung'  => ['Zahlungserinnerung', 'Vorschlag beim Klick auf „Erinnerung“ – vor dem Senden änderbar.'],
  'storno'      => ['Stornierung', 'Wenn Sie eine einzelne Buchung stornieren.'],
  'absage'      => ['Reiseabsage', 'Wenn Sie eine ganze Reise absagen – geht an alle Gebuchten.'],
  'sitzplatz'   => ['Sitzplatzänderung', 'Nach einem Buswechsel an Gäste, die umgesetzt wurden.'],
  'aenderung'   => ['Buchungsänderung', 'Wenn Sie eine Buchung im Backend ändern (Name, Zustieg, Zimmer …) und „Geänderte Buchung senden“ angehakt lassen.'],
  'reaktiviert' => ['Stornierung rückgängig', 'Wenn Sie eine Stornierung rückgängig machen.'],
  'intern'      => ['Info an Ledermair', 'Interne Benachrichtigung über jede neue Buchung an die Benachrichtigungs-Adresse.'],
];
const PLACEHOLDERS = [
  'name' => 'Name des Buchenden', 'buchungsnummer' => 'z. B. LR-26-0042', 'reise' => 'Titel der Reise', 'reisedatum' => 'Datum (bei Mehrtagesreisen von – bis)',
  'abfahrtsort' => 'gewählter Zustieg', 'abfahrtszeit' => 'Abfahrt am Zustieg', 'rueckkunft' => 'geplante Rückkunft am Zustieg', 'bus' => 'Bezeichnung des Busses',
  'sitzplaetze' => 'Platznummern', 'reisende' => 'Liste der Reisenden mit Platz', 'betrag' => 'Rechnungsbetrag', 'rabatt' => 'Rabatt/Gutschein (falls genutzt)',
  'zahlungsfrist' => 'Zahlbar bis', 'bankverbindung' => 'Bankdaten aus den Einstellungen', 'grund' => 'Grund (Storno/Absage)', 'zahlungshinweis' => 'Betrag bzw. Differenz nach einer Änderung', 'storno_abrechnung' => 'Stornogebühr, Erstattung bzw. offener Betrag nach einer Stornierung', 'firma' => 'Firmenname', 'telefon' => 'Hotline',
];

/** Frühere Standardtexte (Vorlage => [Text, …]) – gelten beim Übernehmen nicht als eigene Anpassung */
const ALTE_STANDARDTEXTE = [
  'storno' => ['<p>Grüß Gott {name},</p><p>Ihre Buchung <strong>{buchungsnummer}</strong> für „{reise}“ am {reisedatum} wurde storniert.</p><p>Grund: {grund}</p><p>Falls Sie bereits bezahlt haben, melden wir uns wegen der Rückerstattung. Bei Fragen erreichen Sie uns unter {telefon}.</p><p>Herzliche Grüße<br>Ihr Team von {firma}<br>Telefon {telefon}</p>'],
];
function default_templates(): array {
  $sig = '<p>Herzliche Grüße<br>Ihr Team von {firma}<br>Telefon {telefon}</p>';
  return [
    'buchung' => ['Ihre Buchung {buchungsnummer} – {reise}',
      '<p>Grüß Gott {name},</p><p>vielen Dank für Ihre Buchung! Wir haben folgende Plätze für Sie reserviert:</p>'
      . '<p><strong>{reise}</strong><br>{reisedatum}<br>Zustieg: {abfahrtsort}, Abfahrt {abfahrtszeit} Uhr – Rückkunft ca. {rueckkunft} Uhr</p><p>{reisende}</p>'
      . '<p>{rabatt}Rechnungsbetrag: <strong>{betrag}</strong></p><p>Bitte überweisen Sie den Betrag bis <strong>{zahlungsfrist}</strong> unter Angabe der Buchungsnummer <strong>{buchungsnummer}</strong>:</p><p>{bankverbindung}</p>'
      . '<p>Sobald Ihre Zahlung eingegangen ist, erhalten Sie von uns die Buchungsbestätigung.</p>' . $sig],
    'bestaetigung' => ['Buchungsbestätigung {buchungsnummer} – {reise}',
      '<p>Grüß Gott {name},</p><p>Ihre Zahlung ist eingegangen – herzlichen Dank! Ihre Reise ist damit fix gebucht.</p>'
      . '<p><strong>{reise}</strong><br>{reisedatum}<br>Zustieg: {abfahrtsort}, Abfahrt {abfahrtszeit} Uhr – Rückkunft ca. {rueckkunft} Uhr<br>Bus: {bus}</p><p>{reisende}</p>'
      . '<p>Bitte seien Sie 10 Minuten vor der Abfahrt am Zustieg. Wir freuen uns auf Sie!</p>' . $sig],
    'erinnerung' => ['Zahlungserinnerung – {reise} ({buchungsnummer})',
      '<p>Grüß Gott {name},</p><p>vielen Dank für Ihre Buchung „{reise}“ am {reisedatum}. Laut unseren Unterlagen ist der Rechnungsbetrag von <strong>{betrag}</strong> noch offen (fällig bis {zahlungsfrist}).</p>'
      . '<p>Bitte überweisen Sie den Betrag unter Angabe der Buchungsnummer {buchungsnummer}:</p><p>{bankverbindung}</p>'
      . '<p>Ihre Sitzplätze {sitzplaetze} sind bis dahin für Sie reserviert. Ohne Zahlungseingang müssen wir die Plätze leider wieder freigeben.</p>'
      . '<p>Sollte sich Ihre Zahlung mit dieser E-Mail überschnitten haben, betrachten Sie diese bitte als gegenstandslos.</p>' . $sig],
    'storno' => ['Stornierung Ihrer Buchung {buchungsnummer}',
      '<p>Grüß Gott {name},</p><p>Ihre Buchung <strong>{buchungsnummer}</strong> für „{reise}“ am {reisedatum} wurde storniert.</p><p>Grund: {grund}</p>'
      . '<p>{storno_abrechnung}</p><p>Bei Fragen erreichen Sie uns unter {telefon}.</p>' . $sig],
    'absage' => ['Absage: {reise} am {reisedatum}',
      '<p>Grüß Gott {name},</p><p>leider müssen wir die Reise <strong>{reise}</strong> am {reisedatum} absagen.</p><p>Grund: {grund}</p>'
      . '<p>Ihre Buchung {buchungsnummer} ist damit aufgehoben. Bereits bezahlte Beträge erstatten wir Ihnen vollständig. Gerne finden wir gemeinsam eine andere Reise für Sie.</p>'
      . '<p>Wir bitten um Ihr Verständnis.</p>' . $sig],
    'sitzplatz' => ['Neue Sitzplätze für {reise}',
      '<p>Grüß Gott {name},</p><p>wegen der großen Nachfrage setzen wir für „{reise}“ am {reisedatum} einen anderen Bus ein: <strong>{bus}</strong>.</p>'
      . '<p>Dadurch haben sich Ihre Sitzplätze geändert. Ihre neuen Plätze:</p><p>{reisende}</p><p>Alles andere bleibt wie gebucht.</p>' . $sig],
    'aenderung' => ['Geänderte Buchung {buchungsnummer} – {reise}',
      '<p>Grüß Gott {name},</p><p>wir haben Ihre Buchung wie besprochen geändert. Hier der aktuelle Stand:</p>'
      . '<p><strong>{reise}</strong><br>{reisedatum}<br>Zustieg: {abfahrtsort}, Abfahrt {abfahrtszeit} Uhr – Rückkunft ca. {rueckkunft} Uhr</p><p>{reisende}</p>'
      . '<p>{rabatt}Reisepreis: <strong>{betrag}</strong><br>{zahlungshinweis}</p>'
      . '<p>Bitte prüfen Sie die Angaben. Stimmt etwas nicht, melden Sie sich gerne unter {telefon}.</p>' . $sig],
    'reaktiviert' => ['Ihre Buchung {buchungsnummer} gilt wieder',
      '<p>Grüß Gott {name},</p><p>die Stornierung Ihrer Buchung <strong>{buchungsnummer}</strong> wurde rückgängig gemacht – Ihre Reise ist wieder gebucht:</p>'
      . '<p><strong>{reise}</strong><br>{reisedatum}<br>Zustieg: {abfahrtsort}, Abfahrt {abfahrtszeit} Uhr – Rückkunft ca. {rueckkunft} Uhr</p><p>{reisende}</p>'
      . '<p>{rabatt}Reisepreis: <strong>{betrag}</strong><br>{zahlungshinweis}</p>' . $sig],
    'intern' => ['Neue Buchung {buchungsnummer}: {reise}',
      '<p>Neue Online-Buchung:</p><p><strong>{reise}</strong> ({reisedatum})<br>{name} – Zustieg {abfahrtsort}</p><p>{reisende}</p><p>{rabatt}Betrag: {betrag}, zahlbar bis {zahlungsfrist}</p>'],
  ];
}

const KLEINBUS_22 = ['SS.SS', 'SS.SS', 'SS.SS', 'SS.SS', 'SS.DD', 'SS.SS'];
function col_exists(string $table, string $col): bool {
  return (bool)one('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [t($table), $col]);
}
function ensure_column(string $table, string $col, string $def): void {
  if (!one('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [t($table), $col])) q("ALTER TABLE {{$table}} ADD COLUMN $col $def");
}
function install(string $adminEmail = ''): void {
  foreach (schema_sql() as $sql) q($sql);
  // Ergänzungen ab 1.1.0 (PayPal)
  ensure_column('bookings', 'pay_ref', 'VARCHAR(64) NULL');
  ensure_column('bookings', 'pay_capture', 'VARCHAR(64) NULL');
  ensure_column('bookings', 'hold_until', 'DATETIME NULL');
  ensure_column('bookings', 'access_token', 'VARCHAR(64) NULL');
  ensure_column('bookings', 'refunded', 'DECIMAL(10,2) NOT NULL DEFAULT 0');
  // ab 1.2.0: frei gestaltbarer Sitzplan
  ensure_column('buses', 'layout', 'TEXT NULL');
  // ab 2.0.0: Umstellung auf Core-Fahrzeuge (bisherige Bus-Nummer bleibt erhalten) und Zahlungsprotokoll
  ensure_column('trips', 'bus_id_alt', 'INT NULL');
  q("CREATE TABLE IF NOT EXISTS {payments} (id INT AUTO_INCREMENT PRIMARY KEY, booking_id INT NOT NULL, art VARCHAR(20) NOT NULL, aktion VARCHAR(20) NOT NULL, betrag DECIMAL(10,2) NULL,
    referenz VARCHAR(80) NOT NULL DEFAULT '', ok TINYINT NOT NULL DEFAULT 1, info VARCHAR(300) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, INDEX(booking_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  // ab 3.0.0: Preiskategorien, Zusatzleistungen (wählbar, pro Person/Buchung, online oder vor Ort), Reise ohne Sitzplatzwahl
  ensure_column('trips', 'seat_select', 'TINYINT NOT NULL DEFAULT 1');
  ensure_column('trips', 'show_min', 'TINYINT NOT NULL DEFAULT 1');
  ensure_column('trips', 'show_free', 'TINYINT NOT NULL DEFAULT 1');
  q("CREATE TABLE IF NOT EXISTS {trip_prices} (id INT AUTO_INCREMENT PRIMARY KEY, trip_id INT NOT NULL, name VARCHAR(120) NOT NULL, note VARCHAR(120) NOT NULL DEFAULT '',
    price DECIMAL(10,2) NOT NULL DEFAULT 0, is_child TINYINT NOT NULL DEFAULT 0, sort INT NOT NULL DEFAULT 0, INDEX(trip_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  ensure_column('trip_admissions', 'description', "VARCHAR(300) NOT NULL DEFAULT ''");
  ensure_column('trip_admissions', 'unit', "VARCHAR(8) NOT NULL DEFAULT 'person'");
  ensure_column('trip_admissions', 'pay', "VARCHAR(8) NOT NULL DEFAULT 'online'");
  q('ALTER TABLE {trip_admissions} MODIFY price_child DECIMAL(10,2) NULL'); // leer = gleicher Preis wie Erwachsene
  ensure_column('booking_travelers', 'price_cat', 'INT NULL');
  ensure_column('booking_travelers', 'cat_name', "VARCHAR(120) NOT NULL DEFAULT ''");
  ensure_column('bookings', 'extras', 'TEXT NULL');
  ensure_column('bookings', 'onsite', 'DECIMAL(10,2) NOT NULL DEFAULT 0');
  ensure_column('bookings', 'code_restored', 'TINYINT NOT NULL DEFAULT 0'); // ab 3.3.0: Code bei Stornierung zurückgebucht?
  // ab 3.1.0: Zimmerpreise (pro Person im Doppelzimmer, Einzelzimmer mit Zuschlag); „zahlbar vor Ort“ ist nie wählbar
  $neuZimmer = !col_exists('trips', 'room_mode');
  ensure_column('trips', 'room_mode', 'TINYINT NOT NULL DEFAULT 0');
  if ($neuZimmer) q('UPDATE {trips} SET room_mode=1 WHERE end_date IS NOT NULL AND single_supp IS NOT NULL'); // Mehrtagesreisen mit EZ-Zuschlag
  ensure_column('booking_travelers', 'room', 'VARCHAR(2) NULL');
  // ab 3.4.0: Kurzlink (…/r/<kurzname>) mit Zählern für Aufrufe und QR-Scans
  $neuKurz = !col_exists('trips', 'slug');
  ensure_column('trips', 'slug', 'VARCHAR(80) NULL');
  ensure_column('trips', 'link_klicks', 'INT NOT NULL DEFAULT 0');
  ensure_column('trips', 'link_scans', 'INT NOT NULL DEFAULT 0');
  ensure_column('trips', 'gallery', 'TEXT NULL');
  ensure_column('trips', 'pay_until', 'DATE NULL'); // ab 3.6.0: Zahlungsziel der Reise
  // ab 3.7.0: Stornierung mit Grund und Stornobedingungen aus dem Core
  ensure_column('trips', 'storno_profil', "VARCHAR(30) NOT NULL DEFAULT ''");
  ensure_column('bookings', 'storno_grund', 'VARCHAR(20) NULL');
  ensure_column('bookings', 'storno_text', "VARCHAR(300) NOT NULL DEFAULT ''");
  ensure_column('bookings', 'storno_gebuehr', 'DECIMAL(10,2) NOT NULL DEFAULT 0');
  ensure_column('bookings', 'storno_rueck', 'DECIMAL(10,2) NOT NULL DEFAULT 0');
  ensure_column('bookings', 'storno_erstattung', 'DECIMAL(10,2) NOT NULL DEFAULT 0');
  ensure_column('bookings', 'storno_offen', 'DECIMAL(10,2) NOT NULL DEFAULT 0'); // ab 3.5.0: Fotogalerie (JSON: file, text)
  if ($neuKurz) { try { q('CREATE UNIQUE INDEX slug_unique ON {trips} (slug)'); } catch (\Throwable $e) {} }
  foreach (all("SELECT id, title FROM {trips} WHERE slug IS NULL OR slug=''") as $t) q('UPDATE {trips} SET slug=? WHERE id=?', [kurzname_frei((string)$t['title'], (int)$t['id']), $t['id']]);
  q("UPDATE {trip_admissions} SET mode='incl' WHERE pay='vorort' AND mode<>'incl'");
  // Einmalig: bestehende Reisen bekommen die Kategorien „Erwachsene“ (Fahrpreis) und – wenn es Kinderpreise gab – „Kinder“
  foreach (all('SELECT t.id, t.price, t.child_age FROM {trips} t WHERE NOT EXISTS (SELECT 1 FROM {trip_prices} p WHERE p.trip_id=t.id)') as $t) {
    q('INSERT INTO {trip_prices} (trip_id,name,note,price,is_child,sort) VALUES (?,?,?,?,0,0)', [$t['id'], 'Erwachsene', '', $t['price']]);
    $kinder = trim((string)$t['child_age']) !== '' || (bool)val('SELECT COUNT(*) FROM {trip_admissions} WHERE trip_id=? AND price_child IS NOT NULL AND price_child<>price_adult', [$t['id']]);
    if ($kinder) q('INSERT INTO {trip_prices} (trip_id,name,note,price,is_child,sort) VALUES (?,?,?,?,1,1)', [$t['id'], 'Kinder', (string)$t['child_age'], $t['price']]);
  }
  $n = now();
  $defaults = ['company' => 'Ledermair Reisen', 'phone' => '05242 66 3 55', 'notify_email' => $adminEmail ?: 'reisen@ledermair.at', 'mail_from' => '', 'mail_from_name' => 'Ledermair Reisen',
    'bank_owner' => 'Ledermair Reisen', 'bank_iban' => '', 'bank_bic' => '', 'bank_name' => '', 'pay_days' => '14', 'pay_before' => '7', 'max_persons' => '20',
    'agb_url' => '', 'privacy_url' => '', 'smtp_host' => '', 'smtp_port' => '587', 'smtp_secure' => 'tls', 'smtp_user' => '', 'smtp_pass' => '', 'number_prefix' => 'LR', 'paypal_enabled' => '0', 'paypal_mode' => 'sandbox', 'paypal_client_id' => '', 'paypal_secret' => '', 'paypal_hold' => '15'];
  foreach ($defaults as $k => $v) q('INSERT IGNORE INTO {settings} (k,v) VALUES (?,?)', [$k, $v]);
  // Ab 2.5.0 ohne Beispieldaten: Kategorien, Zustiegsorte und Busse legt das Team selbst an
  // (Busse kommen nach der Umstellung aus Ledermair › Fahrzeuge). Bestehende Einträge bleiben unverändert.
  // Kleinbus 22 aus der Grundausstattung, noch nie bearbeitet → auf den echten Plan (Hintertür rechts, letzte Reihe 4) umstellen
  q("UPDATE {buses} SET layout=? WHERE name='Kleinbus 22' AND rows_def='6x3,4' AND (layout IS NULL OR layout='')", [json_encode(KLEINBUS_22)]);
  foreach (default_templates() as $k => [$s, $b]) q('INSERT IGNORE INTO {mail_templates} (k,subject,body,updated_at) VALUES (?,?,?,?)', [$k, $s, $b, $n]);
  foreach (ALTE_STANDARDTEXTE as $k => $alte) foreach ($alte as $alt) q('UPDATE {mail_templates} SET body=?, updated_at=? WHERE k=? AND body=?', [default_templates()[$k][1], $n, $k, $alt]); // ab 3.7.0
  setting_set('db_version', VERSION);
}
