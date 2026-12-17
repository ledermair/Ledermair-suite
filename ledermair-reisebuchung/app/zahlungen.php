<?php
declare(strict_types=1);
/**
 * Zahlungs-Schnittstelle der Reisebuchung (ab 2.0.0).
 *
 * Jede Zahlungsart ist ein Baustein mit denselben Aufgaben: anzeigen, ob verfügbar · Zahlung starten ·
 * Zahlung bestätigen (Rückkehr/Webhook) · Rückerstattung. Eingebaut: Rechnung und PayPal.
 *
 * Neue Anbieter (z. B. Kreditkarte/EPS) als eigenes kleines Plugin anmelden:
 *
 *   add_filter('ldm_rb_zahlungsarten', function (array $arten) {
 *     $arten['stripe'] = new Mein_Stripe();   // extends \Ledermair\Reisen\Zahlungsart
 *     return $arten;
 *   });
 *
 * Ablauf „weiterleitung“: Buchung wird mit Platzreservierung angelegt → starten() liefert die URL der Bezahlseite →
 * der Anbieter schickt den Kunden zurück auf die Reiseseite (…?lmr_zahlung=<art>&lmr_b=<id>&lmr_t=<token>#/zahlung) →
 * pruefen() bestätigt. Zusätzlich kann der Anbieter seinen Webhook auf
 *   wp-admin/admin-ajax.php?action=lmr_zahlung_webhook&art=<art>
 * senden; webhook() MUSS die Signatur des Anbieters prüfen. Zugangsdaten nur in WordPress-Optionen
 * („ldm_rb_zahlung_<art>“) oder Konstanten in wp-config.php – nie im Code.
 */
namespace Ledermair\Reisen;

use Throwable;

abstract class Zahlungsart {
  /** Kurzer Schlüssel, z. B. "invoice", "paypal", "stripe" (max. 20 Zeichen, a–z) */
  abstract public function schluessel(): string;
  /** Anzeigename, z. B. "Kreditkarte" */
  abstract public function name(): string;
  /** Text für Kunden unter dem Namen */
  public function beschreibung(): string { return ''; }
  /** Darf die Zahlungsart gerade angeboten werden? (Zugangsdaten vorhanden, aktiviert …) */
  public function verfuegbar(): bool { return false; }
  /** "sofort" (keine Online-Zahlung), "paypal" (eingebaut), "weiterleitung" (Bezahlseite des Anbieters) */
  public function ablauf(): string { return 'weiterleitung'; }
  /** Wie lange die Plätze während der Zahlung reserviert bleiben */
  public function reservierung_minuten(): int { return 15; }
  /**
   * Zahlung starten (nur "weiterleitung").
   * @return array{url: string, referenz?: string}
   */
  public function starten(array $buchung, array $reise, string $rueckkehr_url): array { throw new \RuntimeException('Diese Zahlungsart kann keine Zahlung starten.'); }
  /**
   * Stand der Zahlung beim Anbieter abfragen.
   * @return array{status: string, referenz?: string} status: "bezahlt" | "offen" | "abgebrochen"
   */
  public function pruefen(array $buchung): array { return ['status' => 'offen']; }
  /**
   * Benachrichtigung des Anbieters verarbeiten (Signatur prüfen!).
   * @return array{booking_id: int, status: string, referenz?: string}|null
   */
  public function webhook(): ?array { return null; }
  /** Kann diese Buchung über den Anbieter zurückgezahlt werden? */
  public function kann_erstatten(array $buchung): bool { return false; }
  /**
   * Rückzahlung beim Anbieter auslösen (ändert NICHT die Datenbank – das macht zahlung_erstatten()).
   * @return array{ok: bool, error?: string, referenz?: string}
   */
  public function erstatten(array $buchung, float $betrag): array { return ['ok' => false, 'error' => 'Für diese Zahlungsart ist keine Rückzahlung möglich.']; }
}

final class Zahlung_Rechnung extends Zahlungsart {
  public function schluessel(): string { return 'invoice'; }
  public function name(): string { return 'Rechnung'; }
  public function verfuegbar(): bool { return true; }
  public function ablauf(): string { return 'sofort'; }
}

final class Zahlung_PayPal extends Zahlungsart {
  public function schluessel(): string { return 'paypal'; }
  public function name(): string { return 'PayPal'; }
  public function verfuegbar(): bool { return pp_enabled(); }
  public function ablauf(): string { return 'paypal'; }
  public function reservierung_minuten(): int { return max(5, (int)(pp_browser()['hold'] ?? setting('paypal_hold', '15'))); }
  public function pruefen(array $b): array {
    if (!$b['pay_ref'] || !pp_enabled()) return ['status' => 'offen'];
    $st = pp_order_status((string)$b['pay_ref']);
    if ($st === 'APPROVED' || $st === 'COMPLETED') { $c = pp_capture((string)$b['pay_ref'], (string)$b['number']); if ($c['ok']) return ['status' => 'bezahlt', 'referenz' => $c['capture']]; }
    return ['status' => 'offen'];
  }
  public function kann_erstatten(array $b): bool { return $b['pay_method'] === 'paypal' && $b['pay_capture'] && (float)$b['refunded'] < (float)$b['total'] - 0.004; }
  public function erstatten(array $b, float $betrag): array { return pp_refund($b, $betrag); }
}

/** Alle angemeldeten Zahlungsarten (Schlüssel => Objekt) */
function zahlungsarten(): array {
  static $arten = null;
  if ($arten !== null) return $arten;
  $basis = ['invoice' => new Zahlung_Rechnung(), 'paypal' => new Zahlung_PayPal()];
  $liste = function_exists('apply_filters') ? apply_filters('ldm_rb_zahlungsarten', $basis) : $basis;
  $arten = [];
  foreach ((array)$liste as $a) if ($a instanceof Zahlungsart && preg_match('/^[a-z][a-z0-9_]{1,19}$/', $a->schluessel())) $arten[$a->schluessel()] = $a;
  $arten['invoice'] = $basis['invoice']; // Rechnung gibt es immer
  return $arten;
}
function zahlungsart(?string $k): ?Zahlungsart { return zahlungsarten()[(string)$k] ?? null; }
function zahlungsart_name(?string $k): string { $a = zahlungsart($k); return $a ? $a->name() : (string)$k; }

/** Zahlungsarten mit Weiterleitung für die Kundenseite */
function zahlungsarten_oeffentlich(): array {
  $out = [];
  foreach (zahlungsarten() as $k => $a) if ($a->ablauf() === 'weiterleitung' && $a->verfuegbar()) $out[] = ['key' => $k, 'name' => $a->name(), 'text' => $a->beschreibung(), 'hold' => $a->reservierung_minuten()];
  return $out;
}

/** Eintrag im Zahlungsprotokoll */
function zahlung_log(int $bookingId, string $art, string $aktion, ?float $betrag = null, string $referenz = '', bool $ok = true, string $info = ''): void {
  try { q('INSERT INTO {payments} (booking_id,art,aktion,betrag,referenz,ok,info,created_at) VALUES (?,?,?,?,?,?,?,?)', [$bookingId, mb_substr($art, 0, 20), mb_substr($aktion, 0, 20), $betrag, mb_substr($referenz, 0, 80), $ok ? 1 : 0, mb_substr($info, 0, 300), now()]); }
  catch (Throwable $e) { error_log('[ledermair-reisebuchung] Zahlungsprotokoll: ' . $e->getMessage()); }
}

/** Zahlungsstatus für die Anzeige */
function zahlungsstatus(array $b): string {
  if ($b['status'] === 'pending') return 'Zahlung läuft';
  $ref = (float)$b['refunded']; $tot = (float)$b['total'];
  if ($ref > 0) return $ref >= $tot - 0.004 ? 'erstattet' : 'teilweise erstattet';
  if ($b['status'] === 'paid') return 'bezahlt';
  if ($b['status'] === 'cancelled') return 'storniert';
  return 'offen';
}

/** Buchung nach erfolgreicher Online-Zahlung abschließen (Status, Mails, Protokoll) – mehrfach aufrufbar */
function zahlung_bezahlt(int $bookingId, string $art, string $referenz): bool {
  $n = q("UPDATE {bookings} SET status='paid', paid_at=?, pay_capture=?, hold_until=NULL WHERE id=? AND status='pending'", [now(), $referenz, $bookingId])->rowCount();
  if ($n) {
    $b = one('SELECT total FROM {bookings} WHERE id=?', [$bookingId]);
    zahlung_log($bookingId, $art, 'bezahlt', $b ? (float)$b['total'] : null, $referenz);
    send_tpl('bestaetigung', $bookingId); send_intern($bookingId);
  }
  return (bool)$n;
}

/** Rückzahlung über den Anbieter der Buchung */
function zahlung_erstatten(array $b, float $betrag): array {
  $a = zahlungsart($b['pay_method']);
  if (!$a || !$a->kann_erstatten($b)) return ['ok' => false, 'error' => 'Für diese Buchung ist keine Rückzahlung über ' . zahlungsart_name($b['pay_method']) . ' möglich.'];
  $betrag = r2(min($betrag, (float)$b['total'] - (float)$b['refunded']));
  if ($betrag <= 0) return ['ok' => false, 'error' => 'Der Betrag wurde bereits vollständig zurückgezahlt.'];
  $r = $a->erstatten($b, $betrag);
  zahlung_log((int)$b['id'], $a->schluessel(), 'erstattet', $betrag, (string)($r['referenz'] ?? ''), (bool)$r['ok'], $r['ok'] ? '' : (string)($r['error'] ?? ''));
  if (!$r['ok']) return ['ok' => false, 'error' => (string)($r['error'] ?? 'Rückzahlung fehlgeschlagen.')];
  q('UPDATE {bookings} SET refunded=refunded+? WHERE id=?', [$betrag, $b['id']]);
  return ['ok' => true, 'amount' => $betrag, 'art' => $a->name()];
}

/** Rückkehr-Adresse für Anbieter mit Weiterleitung */
function zahlung_rueckkehr_url(string $art, int $bookingId, string $token): string {
  $basis = (string)get_option('lmr_page_url', '') ?: home_url('/');
  return add_query_arg(['lmr_zahlung' => $art, 'lmr_b' => $bookingId, 'lmr_t' => $token], $basis) . '#/zahlung';
}

/** Ergebnis für die Danke-Seite nach einer Online-Zahlung */
function zahlung_ergebnis(array $b): array {
  $tr = all('SELECT seat, name, type, options, price_cat, room FROM {booking_travelers} WHERE booking_id=? ORDER BY seat', [$b['id']]);
  return ['ok' => true, 'number' => $b['number'], 'total' => (float)$b['total'], 'due_date' => $b['due_date'], 'email' => $b['email'], 'paid' => $b['status'] === 'paid',
    'online' => true, 'art' => zahlungsart_name($b['pay_method']), 'paypal' => $b['pay_method'] === 'paypal', 'mail_ok' => true,
    'trip_id' => (int)$b['trip_id'], 'stop_id' => (int)$b['stop_id'], 'subtotal' => (float)$b['subtotal'], 'discount' => (float)$b['discount'],
    'onsite' => (float)($b['onsite'] ?? 0), 'extras' => array_values(array_map(fn($e) => (int)($e['id'] ?? 0), array_filter(json_decode((string)($b['extras'] ?? ''), true) ?: [], fn($e) => ($e['einheit'] ?? '') === 'buchung'))),
    'travelers' => array_map(fn($x) => ['seat' => (int)$x['seat'], 'name' => $x['name'], 'type' => $x['type'], 'cat' => $x['price_cat'] !== null ? (int)$x['price_cat'] : 0, 'room' => $x['room'], 'opts' => array_map('intval', json_decode((string)$x['options'], true) ?: [])], $tr)];
}

/** Benachrichtigung eines Anbieters (admin-ajax.php?action=lmr_zahlung_webhook&art=…) */
function zahlung_webhook(): void {
  nocache_headers();
  $a = zahlungsart(sanitize_key((string)($_GET['art'] ?? '')));
  if (!$a || $a->ablauf() !== 'weiterleitung') { status_header(404); wp_send_json(['error' => 'Unbekannte Zahlungsart.'], 404); }
  try {
    $r = $a->webhook();
    if ($r && !empty($r['booking_id'])) {
      $b = one('SELECT * FROM {bookings} WHERE id=? AND pay_method=?', [(int)$r['booking_id'], $a->schluessel()]);
      if ($b && $b['status'] === 'pending') {
        if (($r['status'] ?? '') === 'bezahlt') zahlung_bezahlt((int)$b['id'], $a->schluessel(), (string)($r['referenz'] ?? ''));
        elseif (($r['status'] ?? '') === 'abgebrochen') cancel_pending($b, $a->name() . '-Zahlung abgebrochen');
      }
    }
    wp_send_json(['ok' => true]);
  } catch (Throwable $e) { error_log('[ledermair-reisebuchung] Webhook ' . $a->schluessel() . ': ' . $e->getMessage()); wp_send_json(['error' => 'Fehler'], 500); }
}
