const { chromium } = require('playwright'); const fs = require('fs'); const B = 'http://localhost:8080', log = (...a) => console.log(...a);
const lastMail = to => { const m = fs.readdirSync('/tmp/mails').sort().map(f => JSON.parse(fs.readFileSync('/tmp/mails/' + f))).filter(x => (x.to + '').includes(to)).pop(); if (!m) return '–'; const t = m.message.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' '); const i = t.indexOf('Grund:'); return t.slice(i, i + 420); };
(async () => {
  const browser = await chromium.launch(); const ctx = await browser.newContext({ viewport: { width: 1300, height: 950 } }); const p = await ctx.newPage(); const fehler = [];
  p.on('pageerror', e => { if (!/wp is not defined|moment|tinymce|reading 'editor'/.test(e.message)) fehler.push(e.message); });
  await p.goto(B + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
  await p.goto(B + '/wp-admin/admin.php?page=lmr-reisen'); await p.waitForTimeout(1200);
  const api = (r, data) => p.evaluate(async ([r, data]) => { const me = await (await fetch(LMR.api + 'r=auth/me', { credentials: 'same-origin' })).json();
    const init = { credentials: 'same-origin', headers: { 'X-LMR-CSRF': me.csrf } }; if (data) { init.method = 'POST'; init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(data); }
    const res = await fetch(LMR.api + 'r=' + r, init); return { status: res.status, js: await res.json() }; }, [r, data]);
  const pub = (await p.evaluate(async () => (await (await fetch(LMR.api + 'r=public/trips')).json()))).trips;
  let G = null; for (const x of pub.filter(x => x.title.includes('Gardasee'))) { const t = (await p.evaluate(async id => (await (await fetch(LMR.api + 'r=public/trip&id=' + id)).json()), x.id)).trip; if (!t.seat_select) G = t; }
  log('Reiseseite Stornobedingungen:', G.storno);
  const erw = G.cats.find(c => !c.is_child).id;
  const book = (email, pay) => p.evaluate(async ([t, st, erw, email, pay]) => (await (await fetch(LMR.api + 'r=public/book', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ trip_id: t, stop_id: st, travelers: [{ name: 'A', cat: erw, room: 'dz' }, { name: 'B', cat: erw, room: 'dz' }], contact: { name: 'Storno Test', email, phone: '0664 123456', street: 'x 1', zip: '6200', city: 'y' }, agb: true, pay_method: pay, extras: [] }) })).json()), [G.id, G.stops[0].id, erw, email, pay]);
  const id = async nr => (await api('admin/bookings')).js.bookings.find(b => b.number === nr).id;
  // 1) Kunde, Rechnung bezahlt → Erstattung per Überweisung
  let b = await book('st1@example.com', 'invoice'); let bid = await id(b.number); await api('admin/booking/paid', { id: bid });
  let r = await api('admin/booking/storno_vorschau', { id: bid, grund: 'kunde' }); log('Vorschau Kunde:', r.js.text, '| Gebühr', r.js.gebuehr, '| bezahlt', r.js.bezahlt, '| Erstattung', r.js.erstattung, '| offen', r.js.offen);
  r = await api('admin/booking/cancel', { id: bid, grund: 'kunde', notify: true }); log('Storno Kunde:', r.js.storno.gebuehr, r.js.storno.erstattung); log('  Mail:', lastMail('st1@'));
  let d = (await api('admin/booking&id=' + bid)).js.booking; log('  Detail:', JSON.stringify(d.storno));
  await api('admin/booking/storno_erledigt', { id: bid, art: 'erstattung' }); d = (await api('admin/booking&id=' + bid)).js.booking; log('  Erstattung erledigt:', d.storno.erstattung_offen, '| refunded', d.refunded);
  // 2) Kunde, nicht bezahlt → offen
  b = await book('st2@example.com', 'invoice'); bid = await id(b.number);
  r = await api('admin/booking/cancel', { id: bid, grund: 'kunde', notify: true, notiz: 'Krankheit' }); log('Kunde unbezahlt: offen', r.js.storno.offen); log('  Mail:', lastMail('st2@'));
  // 3) Kunde mit Kulanz
  b = await book('st3@example.com', 'invoice'); bid = await id(b.number); await api('admin/booking/paid', { id: bid });
  r = await api('admin/booking/cancel', { id: bid, grund: 'kunde', kulanz: true, notify: true }); log('Kulanz:', r.js.storno.gebuehr, r.js.storno.erstattung, '|', r.js.storno.text);
  // 4) Gebühr von Hand
  b = await book('st4@example.com', 'invoice'); bid = await id(b.number); await api('admin/booking/paid', { id: bid });
  r = await api('admin/booking/storno_vorschau', { id: bid, grund: 'kunde', gebuehr: 100 }); log('Gebühr von Hand 100:', r.js.gebuehr, r.js.erstattung, '|', r.js.text);
  // 5) PayPal + Veranstalter → automatische Rückzahlung
  b = await book('st5@example.com', 'paypal'); await fetch('http://127.0.0.1:8099/test/approve/' + b.order_id);
  await p.evaluate(async b => (await fetch(LMR.api + 'r=public/paypal/capture', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ booking_id: b.booking_id, token: b.token }) })).json(), b);
  r = await api('admin/booking/cancel', { id: b.booking_id, grund: 'veranstalter', notify: true }); log('Veranstalter PayPal:', JSON.stringify(r.js.refund), '| erstattung', r.js.storno.erstattung); log('  Mail:', lastMail('st5@'));
  // 6) PayPal + Kunde → Teil-Rückzahlung
  b = await book('st6@example.com', 'paypal'); await fetch('http://127.0.0.1:8099/test/approve/' + b.order_id);
  await p.evaluate(async b => (await fetch(LMR.api + 'r=public/paypal/capture', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ booking_id: b.booking_id, token: b.token }) })).json(), b);
  r = await api('admin/booking/cancel', { id: b.booking_id, grund: 'kunde', notify: true }); log('Kunde PayPal: Gebühr', r.js.storno.gebuehr, '| zurück', JSON.stringify(r.js.refund));
  // 7) Wiederherstellen setzt zurück
  r = await api('admin/booking/restore', { id: b.booking_id }); d = (await api('admin/booking&id=' + b.booking_id)).js.booking; log('Wiederhergestellt:', d.status, '| storno', d.storno);
  // UI-Dialog
  b = await book('st7@example.com', 'invoice'); bid = await id(b.number);
  await p.goto(B + '/wp-admin/admin.php?page=lmr-reisen#/admin/bookings'); await p.waitForSelector(`[data-cx="${bid}"]`); await p.click(`[data-cx="${bid}"]`);
  await p.check('input[name=lmr-sg][value=kunde]'); await p.waitForSelector('#lmr-sgb'); log('UI:', (await p.innerText('#lmr-sr')).replace(/\s+/g, ' ').slice(0, 220));
  await p.screenshot({ path: 'st37-dialog.png' }); await p.click('.lmr-dlg [data-ok]'); await p.waitForTimeout(1200);
  log('Liste Pill:', await p.evaluate(id => { const r = document.querySelector(`[data-det="${id}"]`); const tr = r && r.closest('tr'); return tr ? [...tr.querySelectorAll('.pill')].map(x => x.textContent).join(' | ') : '–'; }, bid));
  log('Fehler:', fehler.length ? fehler : 'keine'); await browser.close();
})();
