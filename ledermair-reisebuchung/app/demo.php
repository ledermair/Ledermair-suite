<?php
declare(strict_types=1);
/**
 * Testdaten: Ab 2.5.0 legt die Reisebuchung keine Beispieldaten mehr an (keine Beispielreisen, -buchungen, -codes).
 * Wurden mit einer älteren Version Testdaten geladen (Einstellung „demo_data“), lassen sie sich hier vollständig entfernen –
 * eigene Reisen, Buchungen, Busse, Kategorien, Orte und Texte bleiben dabei erhalten.
 */
namespace Ledermair\Reisen;

use Throwable;

function demo_loaded(): bool { $d = json_decode(setting('demo_data'), true); return !empty($d['trips']); }

function demo_remove(): array {
  $d = json_decode(setting('demo_data'), true) ?: [];
  $trips = array_map('intval', $d['trips'] ?? []); $codes = array_map(fn($c) => str_starts_with((string)$c, 'core:') ? (string)$c : (int)$c, $d['codes'] ?? []);
  $cnt = ['trips' => 0, 'bookings' => 0, 'codes' => 0];
  $pdo = db(); $pdo->beginTransaction();
  try {
    if ($trips) {
      $in = implode(',', $trips);
      $cnt['bookings'] = (int)val("SELECT COUNT(*) FROM {bookings} WHERE trip_id IN ($in)");
      q("DELETE FROM {mail_log} WHERE booking_id IN (SELECT id FROM {bookings} WHERE trip_id IN ($in))");
      q("DELETE FROM {booking_travelers} WHERE trip_id IN ($in)");
      q("DELETE FROM {bookings} WHERE trip_id IN ($in)");
      q("DELETE FROM {trip_admissions} WHERE trip_id IN ($in)");
      q("DELETE FROM {trip_stops} WHERE trip_id IN ($in)");
      $cnt['trips'] = q("DELETE FROM {trips} WHERE id IN ($in)")->rowCount();
      q("UPDATE {codes} SET trip_id=NULL WHERE trip_id IN ($in)");
    }
    $kern = array_filter($codes, fn($c) => str_starts_with((string)$c, 'core:'));
    foreach ($kern as $c) if (function_exists('ldm_rabatt_loeschen') && ldm_rabatt_loeschen(substr((string)$c, 5)) === true) $cnt['codes'] = ($cnt['codes'] ?? 0) + 1;
    $codes = array_values(array_map('intval', array_diff($codes, $kern)));
    if ($codes) $cnt['codes'] = ($cnt['codes'] ?? 0) + q('DELETE FROM {codes} WHERE id IN (' . implode(',', $codes) . ')')->rowCount();
    q("DELETE FROM {settings} WHERE k='demo_data'");
    $pdo->commit();
  } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
  setting('__reset');
  return $cnt;
}
