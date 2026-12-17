<?php
declare(strict_types=1);
/**
 * Zentrale E-Mail (ab 2.1.0): Ab Core-API 5 gehen alle E-Mails über Ledermair › E-Mail – mit Editor, Empfängern,
 * Ein/Aus und Versandprotokoll. Das Modul liefert nur Standardtexte und die Werte der Platzhalter.
 * Ohne passenden Core verschickt das Modul wie bisher selbst (app/mailer.php).
 */
namespace Ledermair\TirolErfahren;

if (!defined('ABSPATH')) exit;

const MAIL_PREFIX = 'te_';
const MAIL_MODUL = 'Tirol erFAHREN';

function mail_zentral(): bool { return function_exists('ldm_core_api') && ldm_core_api() >= 5 && function_exists('ldm_mail_vorbereiten'); }

add_action('ldm_module_registrieren', function (): void {
  if (!mail_zentral()) return;
  foreach (mail_vorlagen() as $k => $v) ldm_mail_vorlage_registrieren(MAIL_PREFIX . $k, $v + ['modul' => MAIL_MODUL, 'format' => 'html']);
  if (is_admin()) mail_uebernehmen();
}, 20);

/** Standardtexte der E-Mails */
function mail_vorlagen(): array {
  $anfrage = ['nr' => 'Nummer der Anfrage', 'name' => 'Name des Kunden', 'ziel' => 'Ausflugsziel bzw. Programm', 'zusammenfassung' => 'alle Angaben der Anfrage'];
  return [
    'anfrage_kunde' => ['name' => 'Kopie der Anfrage', 'gruppe' => 'An Kund:innen', 'empfaenger' => 'kunde',
      'beschreibung' => 'Geht an den Kunden, wenn er beim Absenden „Kopie an mich“ gewählt hat.',
      'betreff' => 'Ihre unverbindliche Anfrage {nr} bei {firma}',
      'text' => '<p>Guten Tag {name},</p><p>vielen Dank für Ihre Anfrage. Wir prüfen die Verfügbarkeit von Bus und Programm und senden Ihnen ein Angebot.</p><p><strong>Bitte beachten: Das ist noch keine Buchung.</strong> Verbindlich wird die Fahrt erst, wenn Sie unser Angebot bestätigen.</p><p>{zusammenfassung}</p><p>{foerderung}</p><h3>Stornobedingungen</h3><p>{stornobedingungen}</p><p>Bei Fragen erreichen Sie uns unter {telefon} oder {email}.</p><p>{signatur}</p>',
      'platzhalter' => $anfrage + ['foerderung' => 'Schritte zur WKO-Förderung (nur bei Schulfahrten)', 'stornobedingungen' => 'Stornobedingungen aus dem Core (gelten erst nach der Buchung)']],
    'passwort' => ['name' => 'Passwort zurücksetzen', 'gruppe' => 'An Kund:innen', 'empfaenger' => 'kunde',
      'beschreibung' => 'Für Konten in der App (z. B. Partner der Ausflugsziele), wenn jemand „Passwort vergessen“ wählt.',
      'betreff' => 'Passwort zurücksetzen – {app}',
      'text' => '<p>Hallo {name},</p><p>Sie haben ein neues Passwort für Ihr Konto bei {app} angefordert. Über diesen Button legen Sie es fest (gültig 1 Stunde):</p><p>{knopf}</p><p>Falls der Button nicht funktioniert, kopieren Sie diesen Link in den Browser: {link}</p><p>Wenn Sie das nicht angefordert haben, ignorieren Sie diese E-Mail einfach.</p><p>{signatur}</p>',
      'platzhalter' => ['name' => 'Name im Konto', 'app' => 'Name der App', 'knopf' => 'Button „Neues Passwort festlegen“', 'link' => 'Link zum Festlegen']],
    'anfrage_intern' => ['name' => 'Neue Anfrage (an das Team)', 'gruppe' => 'An das Team', 'empfaenger' => 'intern',
      'beschreibung' => 'Jede neue Anfrage mit interner Kalkulation. „Antworten“ geht direkt an den Kunden.',
      'betreff' => 'Neue Buchungsanfrage {nr} – {ziel}',
      'text' => '<p>Eine neue Anfrage ist eingegangen. Antworten Sie direkt auf diese E-Mail, um den Kunden zu erreichen.</p><p>{zusammenfassung}</p><p>{kalkulation}</p><p>{backend}</p>',
      'platzhalter' => $anfrage + ['kalkulation' => 'interne Kalkulation', 'backend' => 'Link „Im Backend öffnen“', 'backend_link' => 'Adresse des Backends']],
    'partner_neu' => ['name' => 'Neues Ausflugsziel zur Freigabe', 'gruppe' => 'An das Team', 'empfaenger' => 'intern',
      'beschreibung' => 'Wenn ein Partner ein Ausflugsziel einträgt, das noch freigegeben werden muss.',
      'betreff' => 'Neues Ausflugsziel zur Freigabe: {ziel}',
      'text' => '<p><strong>{ziel}</strong> wartet auf Freigabe.</p><p>Eingetragen von {partner} ({partner_email})</p><p>{backend}</p>',
      'platzhalter' => ['ziel' => 'Name des Ausflugsziels', 'partner' => 'Name des Partners', 'partner_email' => 'E-Mail des Partners', 'backend' => 'Link „Im Backend öffnen“', 'backend_link' => 'Adresse des Backends']],
  ];
}

/** Einmalig: bisherige Benachrichtigungs-Adresse des Moduls in die Team-Vorlagen übernehmen */
function mail_uebernehmen(): void {
  if (get_option('lte_mail_zentral')) return;
  try {
    $an = trim((string)setting('notify_email', ''));
    if ($an !== '' && $an !== (string)ldm_einstellung('email_benachrichtigung', '')) foreach (['anfrage_intern', 'partner_neu'] as $k) ldm_mail_vorlage_uebernehmen(MAIL_PREFIX . $k, ['an' => $an]);
    update_option('lte_mail_zentral', 1, false);
  } catch (\Throwable $e) { error_log('[ledermair-tirol-erfahren] Übernahme der E-Mail-Adresse: ' . $e->getMessage()); }
}

/** E-Mail über den Core senden; Rückgabe wie mail_send() */
function zmail(string $k, string $an, array $text, array $html = [], array $o = []): array {
  $ok = ldm_mail(MAIL_PREFIX . $k, $an, $text, $o + ['html' => $html, 'modul' => MAIL_MODUL]);
  return $ok ? ['ok' => true, 'via' => 'zentrale E-Mail'] : ['ok' => false, 'error' => 'Nicht versendet – Grund siehe Ledermair › E-Mail › Versandprotokoll (z. B. E-Mail abgeschaltet).'];
}
/** Mehrzeiliger Text als hervorgehobener Block */
function mail_block(string $txt): string {
  return '<div style="background:#f2f7f7;border-radius:12px;padding:14px;margin:0 0 14px;font-size:14px;line-height:1.5">' . nl2br(esc_html($txt), false) . '</div>';
}
function mail_link(string $url, string $text): string { return '<a href="' . esc_url($url) . '">' . esc_html($text) . '</a>'; }
function mail_knopf(string $url, string $text): string {
  return '<a href="' . esc_url($url) . '" style="display:inline-block;background:#F28D5F;color:#fff;padding:12px 24px;border-radius:50px;text-decoration:none;font-weight:600">' . esc_html($text) . '</a>';
}
