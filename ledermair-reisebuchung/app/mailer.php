<?php
declare(strict_types=1);
/**
 * E-Mail: eigener SMTP-Versand (SSL/TLS oder STARTTLS) ohne Zusatzbibliotheken.
 * Ohne SMTP-Daten: WordPress (wp_mail) bzw. PHP mail() auf der eigenständigen Website.
 */
namespace Ledermair\Reisen;

use RuntimeException; use Throwable;

function mail_send(string $to, string $subject, string $html): array {
  if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'Ungültige Empfängeradresse.'];
  $from = trim(setting('mail_from')); $fromName = trim(setting('mail_from_name', 'Ledermair Reisen'));
  $text = html_to_text($html);
  $full = mail_layout($subject, $html);
  // WordPress: immer über wp_mail (Mail-Einstellungen bzw. SMTP-Plugin von WordPress)
  $fn = env('mail_fn');
  if (is_callable($fn)) return $fn($to, $subject, $full, $text, $from, $fromName);
  $host = trim(setting('smtp_host'));
  if ($host === '') return php_mail_send($to, $subject, $full, $text, $from, $fromName);
  if (!$from) return ['ok' => false, 'error' => 'Absenderadresse fehlt (Einstellungen › E-Mail).'];
  [$headers, $body] = mime($to, $subject, $full, $text, $from, $fromName);
  try {
    smtp_deliver($host, (int)setting('smtp_port', '587'), setting('smtp_secure', 'tls'), setting('smtp_user'), setting('smtp_pass'), $from, $to, implode("\r\n", $headers) . "\r\n\r\n" . $body);
    return ['ok' => true, 'via' => 'SMTP'];
  } catch (Throwable $e) { return ['ok' => false, 'error' => 'SMTP: ' . $e->getMessage()]; }
}

function mime(string $to, string $subject, string $html, string $text, string $from, string $fromName, bool $withToSubject = true): array {
  $b = 'b' . bin2hex(random_bytes(8));
  $h = ['From: ' . enc_header($fromName) . ' <' . $from . '>', 'Date: ' . date('r'), 'MIME-Version: 1.0',
    'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (explode('@', $from)[1] ?? 'localhost') . '>', 'Content-Type: multipart/alternative; boundary="' . $b . '"'];
  if ($withToSubject) { array_unshift($h, 'To: <' . $to . '>', 'Subject: ' . enc_header($subject)); }
  $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
    . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$b--\r\n";
  return [$h, $body];
}
function php_mail_send(string $to, string $subject, string $html, string $text, string $from, string $fromName): array {
  if (!$from) $from = 'noreply@' . preg_replace('/^www\./', '', (string)($_SERVER['SERVER_NAME'] ?? 'localhost'));
  [$h, $body] = mime($to, $subject, $html, $text, $from, $fromName, false);
  $ok = @mail($to, enc_header($subject), $body, implode("\r\n", $h), '-f' . $from);
  return $ok ? ['ok' => true, 'via' => 'PHP mail()'] : ['ok' => false, 'error' => 'PHP mail() fehlgeschlagen – bitte SMTP-Daten in den Einstellungen eintragen.'];
}
function enc_header(string $s): string { return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s; }

function smtp_deliver(string $host, int $port, string $secure, string $user, string $pass, string $from, string $to, string $data): void {
  $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
  $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
  $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
  if (!$fp) throw new RuntimeException("Verbindung zu $host:$port fehlgeschlagen ($errstr)");
  stream_set_timeout($fp, 20);
  $read = function () use ($fp): array { $out = ''; while (($l = fgets($fp, 1024)) !== false) { $out .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; } return [(int)substr($out, 0, 3), $out]; };
  $cmd = function (string $c, array $ok, bool $secret = false) use ($fp, $read): string {
    fwrite($fp, $c . "\r\n"); [$code, $out] = $read();
    if (!in_array($code, $ok, true)) throw new RuntimeException(($secret ? '***' : $c) . ' → ' . trim($out));
    return $out;
  };
  [$code, $greet] = $read();
  if ($code !== 220) throw new RuntimeException('Server antwortet nicht: ' . trim($greet));
  $me = preg_replace('/[^a-z0-9.\-]/i', '', $_SERVER['SERVER_NAME'] ?? 'localhost') ?: 'localhost';
  $cmd("EHLO $me", [250]);
  if ($secure === 'tls') {
    $cmd('STARTTLS', [220]);
    if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException('STARTTLS fehlgeschlagen');
    $cmd("EHLO $me", [250]);
  }
  if ($user !== '') {
    $cmd('AUTH LOGIN', [334]); $cmd(base64_encode($user), [334], true);
    try { $cmd(base64_encode($pass), [235], true); } catch (RuntimeException $e) { throw new RuntimeException('Anmeldung am SMTP-Server abgelehnt (Benutzer/Passwort prüfen)'); }
  }
  $cmd("MAIL FROM:<$from>", [250]); $cmd("RCPT TO:<$to>", [250, 251]); $cmd('DATA', [354]);
  $data = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $data));
  $cmd($data . "\r\n.", [250]); $cmd('QUIT', [221]); fclose($fp);
}

function mail_layout(string $title, string $inner): string {
  $t = e($title); $f = e(setting('company', 'Ledermair Reisen')) . ' · ' . e(setting('phone'));
  $inner = str_replace(['<p>', '<h3>', '<ul>'], ['<p style="margin:0 0 14px">', '<h3 style="margin:18px 0 8px;color:#016a6d">', '<ul style="margin:0 0 14px;padding-left:20px">'], $inner);
  return '<!doctype html><html><body style="margin:0;background:#f2f7f7;font-family:Raleway,Segoe UI,Arial,sans-serif;color:#212121">'
    . '<div style="max-width:620px;margin:0 auto;padding:24px"><div style="background:#018184;color:#fff;border-radius:16px 16px 0 0;padding:18px 24px;font-size:19px;font-weight:700">' . $t . '</div>'
    . '<div style="background:#fff;border-radius:0 0 16px 16px;padding:24px;line-height:1.55;font-size:15px">' . $inner . '</div>'
    . '<p style="font-size:12px;color:#5a6869;text-align:center;margin-top:16px">' . $f . '</p></div></body></html>';
}

/* ---------- Vorlagen mit Platzhaltern ---------- */
function booking_ctx(int $id): array {
  $b = one('SELECT * FROM {bookings} WHERE id=?', [$id]);
  if (!$b) fail('Buchung nicht gefunden.', 404);
  $trip = one('SELECT * FROM {trips} WHERE id=?', [$b['trip_id']]);
  $stop = one('SELECT s.name, ts.dep_time, ts.ret_time FROM {stops} s LEFT JOIN {trip_stops} ts ON ts.stop_id=s.id AND ts.trip_id=? WHERE s.id=?', [$b['trip_id'], $b['stop_id']]);
  $trav = all('SELECT * FROM {booking_travelers} WHERE booking_id=? ORDER BY seat', [$id]);
  $bus = $trip['bus_id'] ? bus_row((int)$trip['bus_id']) : null;
  $adm = all('SELECT id,name FROM {trip_admissions} WHERE trip_id=?', [$b['trip_id']]);
  return compact('b', 'trip', 'stop', 'trav', 'bus', 'adm');
}
function placeholder_values(array $ctx, array $extra = []): array {
  $b = $ctx['b']; $trip = $ctx['trip']; $stop = $ctx['stop'] ?: [];
  $admName = []; foreach ($ctx['adm'] as $a) $admName[(int)$a['id']] = $a['name'];
  $rows = ''; $mitPlatz = (int)($trip['seat_select'] ?? 1) === 1;
  foreach ($ctx['trav'] as $x) {
    $opts = array_filter(array_map(fn($o) => $admName[(int)$o] ?? '', json_decode((string)$x['options'], true) ?: []));
    $kat = (string)($x['cat_name'] ?? '') !== '' ? ' (' . e($x['cat_name']) . ')' : ($x['type'] === 'child' ? ' (Kind)' : '');
    $zi = ['ez' => ', Einzelzimmer', 'dz' => ', Doppelzimmer'][$x['room'] ?? ''] ?? '';
    if ($zi && $kat) $kat = substr($kat, 0, -1) . $zi . ')'; elseif ($zi) $kat = ' (' . substr($zi, 2) . ')';
    $rows .= '<li>' . ($mitPlatz ? 'Platz ' . (int)$x['seat'] . ': ' : '') . e($x['name']) . $kat . ($opts ? ' – ' . e(implode(', ', $opts)) : '') . '</li>';
  }
  // ab 3.0.0: Zusatzleistungen und was vor Ort zu zahlen ist
  $zl = ''; $vor = [];
  foreach (json_decode((string)($b['extras'] ?? ''), true) ?: [] as $z) {
    // ab 3.3.1: „Kurtaxe: 2 × € 22,50 = € 45“ statt „Kurtaxe (2 ×): € 45“
    $txt = e($z['name']) . ': ' . ((int)$z['menge'] > 1 ? (int)$z['menge'] . ' × ' . (isset($z['einzel']) && $z['einzel'] !== null ? money((float)$z['einzel']) . ' = ' : 'Personen, zusammen ') : '') . money((float)$z['betrag']);
    if (($z['pay'] ?? '') === 'vorort') $vor[] = $txt; elseif (empty($z['incl'])) $zl .= '<li>' . $txt . '</li>';
  }
  $extraHtml = ($zl ? '<p>Zusatzleistungen:</p><ul>' . $zl . '</ul>' : '')
    . ($vor ? '<p><strong>Zahlbar vor Ort</strong> (nicht im Rechnungsbetrag enthalten): ' . implode(', ', $vor) . '</p>' : '');
  // ab 3.1.1: fehlt die Bankverbindung in der Reisebuchung, gilt die aus Ledermair › Einstellungen (Core)
  $eigen = setting('bank_iban') !== '' || !function_exists('ldm_einstellung');
  $bw = fn(string $k, string $core) => $eigen ? setting($k) : (string)ldm_einstellung($core, '');
  $bank = array_filter([$bw('bank_owner', 'bank_inhaber') !== '' ? 'Empfänger: ' . e($bw('bank_owner', 'bank_inhaber')) : '', $bw('bank_name', 'bank_name') !== '' ? 'Bank: ' . e($bw('bank_name', 'bank_name')) : '',
    $bw('bank_iban', 'iban') !== '' ? 'IBAN: ' . e($bw('bank_iban', 'iban')) : '', $bw('bank_bic', 'bic') !== '' ? 'BIC: ' . e($bw('bank_bic', 'bic')) : '']);
  $date = $trip['end_date'] ? fmt_date($trip['start_date']) . ' – ' . fmt_date($trip['end_date']) : fmt_date($trip['start_date']);
  $seats = implode(', ', array_map(fn($x) => (int)$x['seat'], $ctx['trav']));
  return [
    'name' => e($b['name']), 'buchungsnummer' => e((string)$b['number']), 'reise' => e($trip['title']), 'reisedatum' => $date,
    'abfahrtsort' => e($stop['name'] ?? ''), 'abfahrtszeit' => hm($stop['dep_time'] ?? ''), 'rueckkunft' => hm($stop['ret_time'] ?? '') ?: '–', 'bus' => e($ctx['bus']['name'] ?? ''),
    'sitzplaetze' => $mitPlatz ? $seats : 'Platzvergabe durch uns', 'reisende' => '<ul>' . $rows . '</ul>' . $extraHtml, 'betrag' => money((float)$b['total']),
    'rabatt' => (float)$b['discount'] > 0 ? 'Abzug Code ' . e((string)$b['code']) . ': −' . money((float)$b['discount']) . '<br>' : '',
    'zahlungsfrist' => fmt_date($b['due_date'], false), 'bankverbindung' => $bank ? implode('<br>', $bank) : '(Bankverbindung unter Ledermair › Einstellungen eintragen)',
    // ab 3.3.0: nach Änderung/Wiederherstellung – mit Bankverbindung nur, wenn etwas zu zahlen ist
    'zahlungshinweis' => e((string)($extra['zahlungshinweis'] ?? ($b['status'] === 'paid' ? 'Der Reisepreis ist vollständig bezahlt.' : 'Bitte überweisen Sie ' . money((float)$b['total']) . ' bis ' . fmt_date($b['due_date'], false) . ' unter Angabe der Buchungsnummer ' . $b['number'] . '.')))
      . (($extra['zahlen'] ?? $b['status'] !== 'paid') && $bank ? '<br><br>' . implode('<br>', $bank) : ''),
    'storno_abrechnung' => storno_abrechnung($b, $bank),
    'grund' => e((string)($extra['grund'] ?? $b['cancel_reason'] ?? '')), 'firma' => e(setting('company', 'Ledermair Reisen')), 'telefon' => e(setting('phone')),
  ];
}
function fill(string $tpl, array $vals, bool $plain = false): string {
  return preg_replace_callback('/\{([a-z_]+)\}/', function ($m) use ($vals, $plain) {
    if (!array_key_exists($m[1], $vals)) return $m[0];
    return $plain ? html_entity_decode(strip_tags(str_replace('<br>', ' ', $vals[$m[1]])), ENT_QUOTES, 'UTF-8') : $vals[$m[1]];
  }, $tpl);
}
function render_tpl(string $key, int $bookingId, array $extra = []): array {
  if (function_exists(__NAMESPACE__ . '\\core_mail') && core_mail()) return core_render_tpl($key, placeholder_values(booking_ctx($bookingId), $extra));
  $t = one('SELECT subject, body FROM {mail_templates} WHERE k=?', [$key]);
  if (!$t) { $d = default_templates()[$key] ?? null; if (!$d) fail('Unbekannte Vorlage.'); $t = ['subject' => $d[0], 'body' => $d[1]]; }
  $vals = placeholder_values(booking_ctx($bookingId), $extra);
  return ['subject' => fill($t['subject'], $vals, true), 'body' => fill($t['body'], $vals)];
}
/** Info an das Team über eine neue Buchung (Adresse: zentrale Vorlage bzw. Einstellung „Benachrichtigung“) */
function send_intern(int $bookingId): ?array {
  if (function_exists(__NAMESPACE__ . '\\core_mail') && core_mail()) return send_tpl('intern', $bookingId);
  return setting('notify_email') ? send_tpl('intern', $bookingId, [], null, setting('notify_email')) : null;
}
/** Vorlage an Kunden (oder $to) senden; $override = vom Admin bearbeiteter Betreff/Text */
function send_tpl(string $key, int $bookingId, array $extra = [], ?array $override = null, ?string $to = null): array {
  if (function_exists(__NAMESPACE__ . '\\core_mail') && core_mail()) {
    try {
      $b = one('SELECT email, number FROM {bookings} WHERE id=?', [$bookingId]); if (!$b) fail('Buchung nicht gefunden.', 404);
      $to = $key === 'intern' ? '' : ($to ?: (string)$b['email']);
      $res = core_send_tpl($key, placeholder_values(booking_ctx($bookingId), $extra), $to, $override, (string)$b['number']);
      $subject = $res['subject'] ?? $key;
    } catch (Throwable $e) { $res = ['ok' => false, 'error' => $e->getMessage()]; $subject = $key; }
    try { q('INSERT INTO {mail_log} (booking_id,tpl,to_addr,subject,ok,error,created_at) VALUES (?,?,?,?,?,?,?)', [$bookingId, $key, $to ?: 'Team', mb_substr((string)$subject, 0, 300), $res['ok'] ? 1 : 0, $res['error'] ?? null, now()]); } catch (Throwable $e) {}
    return $res;
  }
  try {
    $r = render_tpl($key, $bookingId, $extra);
    if ($override) { $r['subject'] = mb_substr(trim((string)($override['subject'] ?? $r['subject'])), 0, 300); $r['body'] = sanitize_html((string)($override['body'] ?? $r['body'])); }
    $to = $to ?: (string)val('SELECT email FROM {bookings} WHERE id=?', [$bookingId]);
    $res = mail_send($to, $r['subject'], $r['body']);
  } catch (Throwable $e) { $res = ['ok' => false, 'error' => $e->getMessage()]; $r = $r ?? ['subject' => $key]; $to = $to ?? ''; }
  try { q('INSERT INTO {mail_log} (booking_id,tpl,to_addr,subject,ok,error,created_at) VALUES (?,?,?,?,?,?,?)', [$bookingId, $key, (string)$to, mb_substr($r['subject'], 0, 300), $res['ok'] ? 1 : 0, $res['error'] ?? null, now()]); } catch (Throwable $e) {}
  return $res;
}

/** ab 3.7.0: Abrechnung nach einer Stornierung für {storno_abrechnung} (HTML) */
function storno_abrechnung(array $b, array $bank): string {
  if (empty($b['storno_grund'])) return (float)$b['refunded'] > 0 ? 'Bereits bezahlte Beträge erstatten wir Ihnen.' : '';
  $t = []; $geb = (float)$b['storno_gebuehr']; $rueck = (float)$b['storno_rueck']; $offen = (float)$b['storno_offen'];
  if ($b['storno_grund'] === 'kunde') $t[] = $geb > 0 ? 'Laut unseren Stornobedingungen fällt eine Stornogebühr von <strong>' . money($geb) . '</strong> an' . ($b['storno_text'] !== '' ? ' (' . e((string)$b['storno_text']) . ')' : '') . '.' : 'Es fällt keine Stornogebühr an.';
  if ($rueck > 0) $t[] = 'Wir erstatten Ihnen <strong>' . money($rueck) . '</strong>' . ((float)$b['storno_erstattung'] > 0 ? ' auf Ihr Konto – falls wir Ihre Bankverbindung (IBAN) nicht haben, teilen Sie sie uns bitte kurz mit.' : ' über ' . e(zahlungsart_name($b['pay_method'])) . '.');
  if ($offen > 0) $t[] = 'Bitte überweisen Sie <strong>' . money($offen) . '</strong> bis ' . fmt_date($b['due_date'], false) . ' unter Angabe der Buchungsnummer ' . e((string)$b['number']) . ($bank ? ':<br>' . implode('<br>', $bank) : '.');
  if (!$t) $t[] = 'Es entstehen Ihnen keine Kosten.';
  return implode('<br>', $t);
}
