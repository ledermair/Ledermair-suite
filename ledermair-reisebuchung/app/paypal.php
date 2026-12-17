<?php
declare(strict_types=1);
/**
 * PayPal Checkout (Orders API v2) ohne Zusatzbibliothek.
 * Ablauf: Buchung „pending“ mit Platzreservierung → PayPal-Order → Kunde bestätigt → Capture → „paid“.
 * Nicht abgeschlossene Zahlungen werden nach Ablauf der Reservierung geprüft (bestätigt → nachträglich kassiert, sonst storniert).
 */
namespace Ledermair\Reisen;

use RuntimeException; use Throwable;

// ab 3.2.0: Mit Core ab API 12 läuft PayPal über die zentrale Zahlungsabwicklung (ldm_zahlung_…); sonst wie bisher direkt.
function pp_core(): bool { return function_exists(__NAMESPACE__ . '\\core_zahlung') && core_zahlung(); }
function pp_enabled(): bool {
  if (pp_core()) return isset(ldm_zahlungsarten()['paypal']);
  return setting('paypal_enabled') === '1' && setting('paypal_client_id') !== '' && setting('paypal_secret') !== '';
}
function pp_sandbox(): bool { return pp_core() ? (bool)(ldm_zahlungsarten(false)['paypal']['test'] ?? true) : setting('paypal_mode', 'sandbox') !== 'live'; }
/** Was der Browser für den PayPal-Button braucht */
function pp_browser(): ?array {
  if (!pp_enabled()) return null;
  if (pp_core()) { $b = ldm_zahlungsarten()['paypal']['browser']; return ['client_id' => (string)$b['client_id'], 'sandbox' => (bool)$b['sandbox'], 'hold' => (int)$b['hold']]; }
  return ['client_id' => setting('paypal_client_id'), 'sandbox' => pp_sandbox(), 'hold' => (int)setting('paypal_hold', '15')];
}
function pp_base(): string {
  $o = getenv('LMR_PAYPAL_BASE'); if ($o) return rtrim($o, '/'); // nur für lokale Tests
  return pp_sandbox() ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
}
function pp_http(string $method, string $url, array $headers, ?string $body): array {
  if (!function_exists('curl_init')) throw new RuntimeException('Für PayPal wird die PHP-Erweiterung cURL benötigt.');
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10]);
  if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
  $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
  if ($res === false) throw new RuntimeException('PayPal nicht erreichbar: ' . $err);
  return [$code, json_decode((string)$res, true) ?: []];
}
function pp_token(bool $fresh = false): string {
  static $tok = null;
  if ($tok && !$fresh) return $tok;
  [$code, $js] = pp_http('POST', pp_base() . '/v1/oauth2/token', ['Accept: application/json', 'Authorization: Basic ' . base64_encode(setting('paypal_client_id') . ':' . setting('paypal_secret')), 'Content-Type: application/x-www-form-urlencoded'], 'grant_type=client_credentials');
  if ($code !== 200 || empty($js['access_token'])) throw new RuntimeException('PayPal-Anmeldung fehlgeschlagen – Client-ID, Secret und Modus (Test/Live) prüfen.' . (!empty($js['error_description']) ? ' (' . $js['error_description'] . ')' : ''));
  return $tok = $js['access_token'];
}
function pp(string $method, string $path, $body = null, array $extraHeaders = []): array {
  $h = array_merge(['Content-Type: application/json', 'Authorization: Bearer ' . pp_token(), 'Prefer: return=representation'], $extraHeaders);
  [$code, $js] = pp_http($method, pp_base() . $path, $h, $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
  return [$code, $js];
}
function pp_amount(float $v): string { return number_format($v, 2, '.', ''); }
function pp_issue(array $js): string { return (string)($js['details'][0]['issue'] ?? $js['name'] ?? ''); }

function pp_create_order(array $b, array $trip): string {
  if (pp_core()) {
    $r = ldm_zahlung_starten('paypal', ['modul' => 'rb', 'bezug' => (string)$b['number'], 'betrag' => (float)$b['total'], 'beschreibung' => $trip['title'] . ' am ' . fmt_date($trip['start_date'], false)]);
    if (is_wp_error($r)) throw new RuntimeException($r->get_error_message());
    return (string)$r['referenz'];
  }
  [$code, $js] = pp('POST', '/v2/checkout/orders', [
    'intent' => 'CAPTURE',
    'purchase_units' => [[ 'reference_id' => (string)$b['id'], 'custom_id' => (string)$b['id'], 'invoice_id' => (string)$b['number'],
      'description' => mb_substr($trip['title'] . ' am ' . fmt_date($trip['start_date'], false), 0, 120),
      'amount' => ['currency_code' => 'EUR', 'value' => pp_amount((float)$b['total'])] ]],
    'payment_source' => ['paypal' => ['experience_context' => ['brand_name' => mb_substr(setting('company', 'Ledermair Reisen'), 0, 120), 'locale' => 'de-AT', 'shipping_preference' => 'NO_SHIPPING', 'user_action' => 'PAY_NOW']]],
  ], ['PayPal-Request-Id: order-' . $b['number']]);
  if ($code >= 300 || empty($js['id'])) throw new RuntimeException('PayPal-Zahlung konnte nicht vorbereitet werden (' . (pp_issue($js) ?: $code) . ').');
  return (string)$js['id'];
}
/** Kassiert eine bestätigte Order. Rückgabe: ['ok'=>true,'capture'=>id] | ['ok'=>false,'issue'=>…] */
function pp_capture(string $orderId, string $bezug = ''): array {
  if (pp_core()) {
    $r = ldm_zahlung_kassieren('paypal', $orderId, ['modul' => 'rb', 'bezug' => $bezug]);
    return $r['ok'] ? ['ok' => true, 'capture' => (string)$r['referenz'], 'amount' => (float)($r['betrag'] ?? 0), 'pending' => !empty($r['ausstehend'])] : ['ok' => false, 'issue' => (string)($r['problem'] ?? 'UNKNOWN')];
  }
  [$code, $js] = pp('POST', '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture', new \stdClass(), ['PayPal-Request-Id: capture-' . $orderId]);
  if ($code === 422 && pp_issue($js) === 'ORDER_ALREADY_CAPTURED') { [$c2, $js] = pp('GET', '/v2/checkout/orders/' . rawurlencode($orderId)); }
  elseif ($code >= 300) return ['ok' => false, 'issue' => pp_issue($js) ?: 'HTTP ' . $code];
  $cap = $js['purchase_units'][0]['payments']['captures'][0] ?? null;
  if (($js['status'] ?? '') === 'COMPLETED' && $cap && in_array($cap['status'] ?? '', ['COMPLETED', 'PENDING'], true))
    return ['ok' => true, 'capture' => (string)$cap['id'], 'amount' => (float)($cap['amount']['value'] ?? 0), 'pending' => ($cap['status'] ?? '') === 'PENDING'];
  return ['ok' => false, 'issue' => (string)($js['status'] ?? 'UNKNOWN')];
}
function pp_order_status(string $orderId): string {
  if (pp_core()) return ['bezahlt' => 'COMPLETED', 'bestaetigt' => 'APPROVED', 'abgebrochen' => 'VOIDED', 'offen' => 'CREATED'][ldm_zahlung_status('paypal', $orderId)] ?? '';
  [$code, $js] = pp('GET', '/v2/checkout/orders/' . rawurlencode($orderId)); return $code < 300 ? (string)($js['status'] ?? '') : ''; }
/** Rückzahlung (ganz oder teilweise) bei PayPal auslösen. Datenbank und Protokoll: zahlung_erstatten() */
function pp_refund(array $b, float $amount): array {
  if (!$b['pay_capture']) return ['ok' => false, 'error' => 'Keine PayPal-Zahlung zu dieser Buchung gefunden.'];
  $amount = r2($amount);
  if ($amount <= 0) return ['ok' => false, 'error' => 'Der Betrag wurde bereits vollständig zurückgezahlt.'];
  if (pp_core()) {
    $r = ldm_zahlung_erstatten('paypal', (string)$b['pay_capture'], $amount, ['modul' => 'rb', 'bezug' => (string)$b['number'], 'schluessel' => pp_amount((float)$b['refunded'])]);
    return $r['ok'] ? ['ok' => true, 'amount' => $amount, 'referenz' => (string)($r['referenz'] ?? '')] : ['ok' => false, 'error' => (string)($r['fehler'] ?? 'Rückzahlung fehlgeschlagen.')];
  }
  try {
    [$code, $js] = pp('POST', '/v2/payments/captures/' . rawurlencode((string)$b['pay_capture']) . '/refund',
      ['amount' => ['currency_code' => 'EUR', 'value' => pp_amount($amount)], 'note_to_payer' => 'Rückzahlung ' . $b['number']],
      ['PayPal-Request-Id: refund-' . $b['number'] . '-' . pp_amount((float)$b['refunded'])]);
  } catch (Throwable $e) { return ['ok' => false, 'error' => $e->getMessage()]; }
  if ($code >= 300 || !in_array($js['status'] ?? '', ['COMPLETED', 'PENDING'], true)) return ['ok' => false, 'error' => 'PayPal hat die Rückzahlung abgelehnt (' . (pp_issue($js) ?: $code) . ').'];
  return ['ok' => true, 'amount' => $amount, 'referenz' => (string)($js['id'] ?? '')];
}

/** Buchung nach erfolgreicher PayPal-Zahlung abschließen (Status, Mails) – idempotent */
function pp_mark_paid(int $bookingId, string $captureId): bool { return zahlung_bezahlt($bookingId, 'paypal', $captureId); }
/** Abgelaufene Reservierungen aller Online-Zahlungsarten prüfen: bezahlt → abschließen, sonst stornieren und Plätze freigeben */
function expire_pending(): void {
  static $done = false; if ($done) return; $done = true;
  try { $list = all("SELECT * FROM {bookings} WHERE status='pending' AND hold_until < ? LIMIT 20", [now()]); } catch (Throwable $e) { return; }
  foreach ($list as $b) {
    $a = zahlungsart($b['pay_method']);
    try {
      if ($a) { $r = $a->pruefen($b); if (($r['status'] ?? '') === 'bezahlt') { zahlung_bezahlt((int)$b['id'], $a->schluessel(), (string)($r['referenz'] ?? '')); continue; } }
    } catch (Throwable $e) { if (strtotime((string)$b['hold_until']) > time() - 3600) continue; } // Anbieter kurz nicht erreichbar → später nochmal
    cancel_pending($b, zahlungsart_name($b['pay_method']) . '-Zahlung nicht abgeschlossen');
  }
}
function cancel_pending(array $b, string $reason): void {
  $n = q("UPDATE {bookings} SET status='cancelled', cancelled_at=?, cancel_reason=?, hold_until=NULL WHERE id=? AND status='pending'", [now(), $reason, $b['id']])->rowCount();
  if ($n) { release_booking($b, true); zahlung_log((int)$b['id'], (string)$b['pay_method'], 'abgebrochen', null, (string)($b['pay_ref'] ?? ''), true, $reason); }
}
