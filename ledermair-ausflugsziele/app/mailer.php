<?php
declare(strict_types=1);
namespace Ledermair\Ausflugsziele;

use PDO; use PDOStatement; use PDOException; use RuntimeException; use Throwable;

if (!defined('ABSPATH')) exit;
/**
 * E-Mail-Versand – ab 4.0 ausschließlich über WordPress (wp_mail). Für den Versand über einen Mailserver
 * ein SMTP-Plugin (z. B. „WP Mail SMTP“) in WordPress einrichten.
 */

function mail_send(string $to, string $subject, string $text, ?string $html = null, ?string $replyTo = null): array {
  if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'Ungültige Empfängeradresse.'];
  $from = trim((string)setting('mail_from', ''));
  $fromName = trim((string)setting('mail_from_name', 'Ledermair Reisen'));
  return wp_mail_send($to, $subject, $text, $html, $replyTo, $from, $fromName);
}

/** Ohne eigenen SMTP-Server: Versand über WordPress (wp_mail – nutzt z. B. ein installiertes SMTP-Plugin) */
function wp_mail_send(string $to, string $subject, string $text, ?string $html, ?string $replyTo, string $from, string $fromName): array {
  $headers = [];
  if ($from) $headers[] = 'From: ' . ($fromName !== '' ? '"' . str_replace('"', '', $fromName) . '" ' : '') . '<' . $from . '>';
  if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $headers[] = 'Reply-To: <' . $replyTo . '>';
  $alt = null;
  if ($html) {
    $headers[] = 'Content-Type: text/html; charset=UTF-8';
    $alt = function ($m) use ($text) { $m->AltBody = $text; };
    add_action('phpmailer_init', $alt);
  }
  $err = '';
  $fail = function ($e) use (&$err) { $err = is_wp_error($e) ? $e->get_error_message() : ''; };
  add_action('wp_mail_failed', $fail);
  $ok = wp_mail($to, $subject, $html ?: $text, $headers);
  remove_action('wp_mail_failed', $fail);
  if ($alt) remove_action('phpmailer_init', $alt);
  return $ok ? ['ok' => true, 'via' => 'WordPress'] : ['ok' => false, 'error' => 'WordPress-Mailversand fehlgeschlagen' . ($err ? ": $err" : '') . '. Bitte in WordPress ein SMTP-Plugin (z. B. „WP Mail SMTP“) einrichten.'];
}

function enc_header(string $s): string { return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s; }
function mail_layout(string $title, string $inner): string {
  $t = htmlspecialchars($title);
  return "<!doctype html><html><body style=\"margin:0;background:#f2f7f7;font-family:Raleway,Segoe UI,Arial,sans-serif;color:#212121\">"
    . "<div style=\"max-width:620px;margin:0 auto;padding:24px\"><div style=\"background:#018184;color:#fff;border-radius:16px 16px 0 0;padding:18px 24px;font-size:20px;font-weight:700\">$t</div>"
    . "<div style=\"background:#fff;border-radius:0 0 16px 16px;padding:24px;line-height:1.55\">$inner</div>"
    . "<p style=\"font-size:12px;color:#5a6869;text-align:center;margin-top:16px\">Ledermair Reisen · 05242 66 3 55 · reisen@ledermair.at</p></div></body></html>";
}
