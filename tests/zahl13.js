const { chromium } = require('playwright'); const B = 'http://localhost:8080', log = (...a) => console.log(...a);
(async () => {
  const browser = await chromium.launch(); const ctx = await browser.newContext({ viewport: { width: 1300, height: 950 } }); const p = await ctx.newPage(); const fehler = [];
  p.on('pageerror', e => { if (!/wp is not defined|moment is not defined|tinymce|jQuery|reading 'editor'/.test(e.message)) fehler.push(e.message); });
  await p.goto(B + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
  await p.goto(B + '/wp-admin/admin.php?page=ldm-einstellungen'); await p.goto(B + '/wp-admin/admin.php?page=ldm-einstellungen');
  const g = async n => p.evaluate(n => { const e = document.querySelector('[name="' + n + '"]'); return e ? (e.type === 'checkbox' ? e.checked : e.value) : '(fehlt)'; }, n);
  log('Core übernommen: Ziel', await g('zahlungsziel_tage'), '| spätestens', await g('zahlung_spaetestens_tage'), '| PayPal aktiv', await g('paypal_aktiv'), '| Test', await g('paypal_test'), '| Client', await g('paypal_client_id'), '| Reservierung', await g('paypal_reservierung'), '| Secret-Feld:', await p.getAttribute('[name="paypal_secret"]', 'placeholder'));
  await p.click('form:has(input[value=ldm_paypal_testen]) button, form:has(input[value=ldm_paypal_testen]) [type=submit]'); await p.waitForLoadState();
  log('PayPal testen:', (await p.textContent('.notice')).trim().replace(/\s+/g, ' '));
  await p.goto(B + '/wp-admin/admin.php?page=lmr-reisen'); await p.waitForTimeout(1200);
  const api = (r, data) => p.evaluate(async ([r, data]) => { const me = await (await fetch(LMR.api + 'r=auth/me', { credentials: 'same-origin' })).json();
    const init = { credentials: 'same-origin', headers: { 'X-LMR-CSRF': me.csrf } }; if (data) { init.method = 'POST'; init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(data); }
    const res = await fetch(LMR.api + 'r=' + r, init); return { status: res.status, js: await res.json() }; }, [r, data]);
  let r = await api('admin/settings'); log('RB-Einstellungen: zentral', !!r.js.zahlung_zentral, '| core_felder', r.js.core_felder.join(','), '| pay_days', r.js.settings.pay_days, '| paypal', r.js.settings.paypal_enabled, r.js.settings.paypal_mode, r.js.settings.paypal_client_id, '| secret sichtbar?', r.js.settings.paypal_secret_set);
  await api('admin/settings/save', { pay_days: 99, bank_iban: 'XX', paypal_enabled: '0' }); r = await api('admin/settings'); log('nach Speicherversuch im Modul: pay_days', r.js.settings.pay_days, '| paypal', r.js.settings.paypal_enabled, '| IBAN', r.js.settings.bank_iban);
  await p.goto(B + '/wp-admin/admin.php?page=lmr-reisen#/admin/settings'); await p.waitForSelector('#lmr-sf'); log('RB-Einstellungsseite: PayPal-Felder', !!(await p.$('#lmr-s-ppc')), '| Hinweis:', (await p.innerText('#lmr-sf .ppinfo >> nth=-1')).slice(0, 120));
  const cfg = await p.evaluate(async () => (await (await fetch(LMR.api + 'r=public/config')).json())); log('Kundenseite PayPal:', JSON.stringify(cfg.paypal), '| Frist', cfg.pay_days, cfg.pay_before);
  // PayPal-Buchung
  const pub = (await p.evaluate(async () => (await (await fetch(LMR.api + 'r=public/trips')).json()))).trips; const t = pub.find(x => x.title.includes('Bozen')) || pub[0];
  const det = (await p.evaluate(async id => (await (await fetch(LMR.api + 'r=public/trip&id=' + id)).json()), t.id)).trip;
  const frei = Array.from({ length: det.bus.total }, (_, i) => i + 1).filter(s => !det.taken.includes(s) && !det.bus.blocked.includes(s));
  const book = await p.evaluate(async ([t, st, seat]) => (await (await fetch(LMR.api + 'r=public/book', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ trip_id: t, stop_id: st, travelers: [{ seat, name: 'Pay Pal', cat: 0 }], contact: { name: 'Pay Pal', email: 'pp@example.com', phone: '1', street: 'x', zip: '1', city: 'y' }, agb: true, pay_method: 'paypal', extras: [] }) })).json()), [t.id, det.stops[0].id, frei[0]]);
  log('Buchung PayPal:', book.number, book.order_id, book.total);
  await fetch('http://127.0.0.1:8099/test/approve/' + book.order_id);
  const cap = await p.evaluate(async b => (await (await fetch(LMR.api + 'r=public/paypal/capture', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ booking_id: b.booking_id, token: b.token }) })).json()), book);
  log('Capture:', JSON.stringify(cap).slice(0, 120));
  const bid = book.booking_id; let d = (await api('admin/booking&id=' + bid)).js.booking; log('Admin: Status', d.status, d.pay_status, '| erstattbar', d.refundable);
  r = await api('admin/booking/refund', { id: bid, amount: 5 }); log('Rückzahlung:', JSON.stringify(r.js));
  await p.goto(B + '/wp-admin/admin.php?page=ldm-einstellungen'); const prot = await p.$$eval('table.ldm-tabelle:last-of-type tbody tr', rs => rs.slice(0, 4).map(x => x.innerText.replace(/\s+/g, ' ')));
  log('Zahlungsprotokoll Core:', prot.join(' || '));
  log('Mock-Aufrufe:', (await (await fetch('http://127.0.0.1:8099/test/log')).json()).slice(-6).join(', '));
  log('Fehler:', fehler.length ? fehler : 'keine'); await browser.close();
})();
