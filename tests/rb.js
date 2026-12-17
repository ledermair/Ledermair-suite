const { chromium } = require('playwright');
const B = 'http://localhost:8080';
const log = (...a) => console.log(...a);
(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1300, height: 950 } });
  const page = await ctx.newPage();
  const fehler = [];
  page.on('pageerror', e => { if (!/wp is not defined|moment is not defined|jQuery|wp\./.test(e.message)) fehler.push('JS: ' + e.message); });
  page.on('dialog', d => d.accept());
  await page.goto(B + '/wp-login.php'); await page.fill('#user_login', 'admin'); await page.fill('#user_pass', 'admin12345');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  // API-Helfer im Admin-Kontext
  await page.goto(B + '/wp-admin/admin.php?page=lmr-reisen-buses'); await page.waitForSelector('.busgrid, .ppinfo, .card', { timeout: 15000 });
  const api = (r, data) => page.evaluate(async ([r, data]) => {
    const me = await (await fetch(LMR.api + 'r=auth/me', { credentials: 'same-origin' })).json();
    const init = { credentials: 'same-origin', headers: { 'X-LMR-CSRF': me.csrf } };
    if (data) { init.method = 'POST'; init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(data); }
    const res = await fetch(LMR.api + 'r=' + r, init); return { status: res.status, js: await res.json() };
  }, [r, data]);
  let r = await api('admin/buses'); log('vor Umstellung: core=', r.js.core, 'Busse', r.js.buses.map(b => b.id + ':' + b.name).join(', '));
  // Einrichtung: Umstellen
  await page.goto(B + '/wp-admin/admin.php?page=ledermair-reisebuchung');
  log('Umstellen-Knopf aktiv:', await page.isEnabled('form:has(input[value=lmr_core]) [type=submit]'));
  await page.screenshot({ path: '/home/claude/tests/umstellung.png', fullPage: true });
  await Promise.all([page.waitForNavigation(), page.click('form:has(input[value=lmr_core]) [type=submit]')]);
  log('Meldung:', (await page.textContent('.notice')).trim());
  await page.goto(B + '/wp-admin/admin.php?page=lmr-reisen-buses'); await page.waitForSelector('.busgrid');
  r = await api('admin/buses'); log('nach Umstellung: core=', r.js.core, 'Busse', r.js.buses.map(b => b.id + ':' + b.name + (b.aktiv ? '' : '(inaktiv)')).join(', '));
  log('Ansicht Busse zeigt Core-Hinweis:', !!(await page.$('text=Die Busse werden zentral gepflegt')));
  r = await api('admin/bus/save', { id: 1, name: 'x', layout: ['SS.SS'] }); log('bus/save im Core-Modus:', r.status, r.js.error);
  r = await api('admin/trips'); log('Reisen mit Bus:', r.js.trips.slice(0, 4).map(t => t.title + ' → ' + t.bus_name + ' (' + t.cap + ' Plätze, ' + t.booked + ' gebucht)').join(' | '));
  r = await api('admin/settings'); log('Core-Felder:', r.js.core_felder.join(','), '| IBAN aus Core:', r.js.settings.bank_iban, '| PayPal client:', r.js.settings.paypal_client_id);
  await api('admin/settings/save', { bank_iban: 'XX00 1111', company: 'Ledermair Reisen', phone: '05242 66 3 55', pay_days: 14 });
  r = await api('admin/settings'); log('IBAN nach Speicherversuch (bleibt Core):', r.js.settings.bank_iban);
  // Mail-Vorschau mit Bank aus Core
  const bk = (await api('admin/bookings')).js.bookings.find(b => b.status === 'open');
  r = await api('admin/mail/preview', { tpl: 'buchung', booking_id: bk.id }); log('Mail-Bankdaten:', (r.js.body || r.js.html || JSON.stringify(r.js)).match(/IBAN[^<]*/)[0]);

  // Kundenseite: Reise mit Sitzplan aus Core, Buchung auf Rechnung
  const pub = await page.evaluate(async () => (await (await fetch(LMR.api + 'r=public/trips')).json()));
  const trip = pub.trips.find(t => t.free > 4);
  const det = await page.evaluate(async id => (await (await fetch(LMR.api + 'r=public/trip&id=' + id)).json()), trip.id);
  const t = det.trip; const frei = []; let n = 0;
  t.bus.layout.forEach(row => row.split('').forEach(c => { if (c === 'S' || c === 'R') { n++; if (c === 'S' && !t.taken.includes(n)) frei.push(n); } }));
  log('Kundenseite:', t.title, 'Bus', t.bus.name, 'Foto', t.bus.image_url ? 'ja' : 'nein', 'freie Plätze', frei.length);
  const buche = (pay, seat) => page.evaluate(async ([tid, stop, seat, pay]) => (await (await fetch(LMR.api + 'r=public/book', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({
    trip_id: tid, stop_id: stop, travelers: [{ seat, name: 'Test Person', type: 'adult', opts: [] }], contact: { name: 'Test Kunde', email: 'kunde@example.com', phone: '0664 1234567', street: 'Weg 1', zip: '6130', city: 'Schwaz' }, agb: 1, pay_method: pay }) })).json()), [t.id, t.stops[0].id, seat, pay]);
  r = await buche('invoice', frei[0]); log('Buchung Rechnung:', r.number || r.error, r.paid);
  r = await buche('invoice', frei[0]); log('Doppelbuchung desselben Platzes:', r.error);
  // Online-Zahlung mit Weiterleitung (Testanbieter)
  const cfg = await page.evaluate(async () => (await (await fetch(LMR.api + 'r=public/config')).json()));
  log('Zahlungsarten für Kunden:', JSON.stringify(cfg.zahlungsarten), '| PayPal angeboten:', !!cfg.paypal);
  r = await buche('testpay', frei[1]); log('Buchung Testkarte → weiterleitung:', r.weiterleitung);
  const kunde = await ctx.newPage(); kunde.on('pageerror', e => fehler.push('Kunde JS: ' + e.message));
  await kunde.goto(r.weiterleitung); await kunde.waitForSelector('.okbox', { timeout: 15000 });
  log('Danke-Seite:', (await kunde.textContent('.okbox')).replace(/\s+/g, ' ').trim().slice(0, 160), '| URL:', kunde.url());
  await kunde.screenshot({ path: '/home/claude/tests/danke.png', fullPage: false });
  const bid = r.booking_id;
  let d = (await api('admin/booking&id=' + bid)).js.booking;
  log('Admin: Status', d.status, '|', d.pay_method_name, '|', d.pay_status, '| erstattbar', d.refundable, '| Protokoll:', d.payments.map(z => z.aktion).join(','));
  r = await api('admin/booking/refund', { id: bid, amount: 10 }); log('Teil-Rückzahlung:', JSON.stringify(r.js));
  d = (await api('admin/booking&id=' + bid)).js.booking; log('nach Rückzahlung:', d.pay_status, d.refunded);
  // Webhook + Abbruch
  r = await buche('testpay', frei[2]);
  const wh = await page.evaluate(async b => (await fetch('/wp-admin/admin-ajax.php?action=lmr_zahlung_webhook&art=testpay', { method: 'POST', body: JSON.stringify({ booking_id: b, status: 'bezahlt' }) })).status, r.booking_id);
  d = (await api('admin/booking&id=' + r.booking_id)).js.booking; log('Webhook:', wh, '→', d.status, d.pay_ref);
  // Buchungsdialog im Admin ansehen
  await page.goto(B + '/wp-admin/admin.php?page=lmr-reisen'); await page.waitForSelector('[data-bk], table', { timeout: 15000 });
  // Core: Sitzplan verkleinern, obwohl gebucht → muss abgelehnt werden
  const fz = t.bus.id;
  await page.goto(B + '/wp-admin/admin.php?page=ldm-fahrzeuge&aktion=bearbeiten&fahrzeug=' + fz);
  while ((await page.$$('.ldm-sp-reihe')).length > 3) { const w = await page.$$('.ldm-sp-weg'); await w[w.length - 1].click(); }
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  log('Core-Sitzplan verkleinern:', (await page.textContent('.notice-error, .notice-success')).trim());
  // Core: Fahrzeug löschen, das Reisen nutzt
  await page.goto(B + '/wp-admin/admin.php?page=ldm-fahrzeuge');
  await Promise.all([page.waitForNavigation(), page.click(`form:has(input[name=fahrzeug][value="${fz}"]) button`)]);
  log('Core-Fahrzeug löschen:', (await page.textContent('.notice-error, .notice-success')).trim());
  // Ledermair-Menü: Modul angemeldet + Link
  await page.goto(B + '/wp-admin/admin.php?page=ldm');
  log('Übersicht Module:', (await page.textContent('.ldm-tabelle')).replace(/\s+/g, ' ').trim(), '| Menülink:', await page.getAttribute('#adminmenu a[href*="lmr-reisen"]', 'href'));
  // Zurückstellen
  await page.goto(B + '/wp-admin/admin.php?page=ledermair-reisebuchung');
  await Promise.all([page.waitForNavigation(), page.click('form:has(input[name=zurueck]) [type=submit]')]);
  log('Zurück:', (await page.textContent('.notice')).trim());
  await page.goto(B + '/wp-admin/admin.php?page=lmr-reisen-buses'); await page.waitForSelector('.busgrid');
  r = await api('admin/buses'); log('nach Zurückstellen: core=', r.js.core, r.js.buses.map(b => b.id + ':' + b.name).join(', '));
  r = await api('admin/trips'); log('Reisen:', r.js.trips.slice(0, 3).map(t => t.title + ' → ' + t.bus_name).join(' | '));
  log('Fehler:', fehler.length ? fehler : 'keine');
  await browser.close();
})();
