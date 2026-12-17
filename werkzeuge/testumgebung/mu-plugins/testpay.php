<?php
// NUR TESTUMGEBUNG: Dummy-Zahlungsanbieter mit Weiterleitung
add_filter('ldm_rb_zahlungsarten', function ($arten) {
  if (!class_exists('Ledermair\Reisen\Zahlungsart')) return $arten;
  $arten['testpay'] = new class extends \Ledermair\Reisen\Zahlungsart {
    public function schluessel(): string { return 'testpay'; }
    public function name(): string { return 'Testkarte'; }
    public function beschreibung(): string { return 'Testzahlung (nur Testserver).'; }
    public function verfuegbar(): bool { return true; }
    public function starten(array $b, array $r, string $url): array { update_option('testpay_letzte_url', $url); return ['url' => $url, 'referenz' => 'TP-' . $b['id']]; }
    public function pruefen(array $b): array { return get_option('testpay_abbruch') ? ['status' => 'abgebrochen'] : ['status' => 'bezahlt', 'referenz' => 'TPC-' . $b['id']]; }
    public function webhook(): ?array { $j = json_decode((string)file_get_contents('php://input'), true); return $j ? ['booking_id' => (int)$j['booking_id'], 'status' => $j['status'], 'referenz' => 'WH-' . $j['booking_id']] : null; }
    public function kann_erstatten(array $b): bool { return $b['pay_method'] === 'testpay' && (float)$b['refunded'] < (float)$b['total']; }
    public function erstatten(array $b, float $betrag): array { return ['ok' => true, 'referenz' => 'RF-' . $b['id']]; }
  };
  return $arten;
});
