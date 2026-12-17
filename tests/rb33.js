const { chromium } = require('playwright'); const fs = require('fs'); const B = 'http://localhost:8080', log = (...a) => console.log(...a);
const lastMail = to => { const m = fs.readdirSync('/tmp/mails').sort().map(f => JSON.parse(fs.readFileSync('/tmp/mails/' + f))).filter(x => (x.to + '').includes(to)).pop(); return m ? m.subject + ' | ' + m.message.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ') : '–'; };
(async () => {
  const browser = await chromium.launch(); const ctx = await browser.newContext({ viewport: { width: 1300, height: 950 } }); const p = await ctx.newPage(); const fehler = [];
  p.on('pageerror', e => { if (!/wp is not defined|moment|tinymce|reading 'editor'/.test(e.message)) fehler.push(e.message); });
  await p.goto(B + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
  await p.goto(B + '/wp-admin/admin.php?page=lmr-reisen'); await p.waitForTimeout(1200);
  const api = (r, data) => p.evaluate(async ([r, data]) => { const me = await (await fetch(LMR.api + 'r=auth/me', { credentials: 'same-origin' })).json();
    const init = { credentials: 'same-origin', headers: { 'X-LMR-CSRF': me.csrf } }; if (data) { init.method = 'POST'; init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(data); }
    const res = await fetch(LMR.api + 'r=' + r, init); return { status: res.status, js: await res.json() }; }, [r, data]);
  const pub = (await p.evaluate(async () => (await (await fetch(LMR.api + 'r=public/trips')).json()))).trips;
  const gar = pub.filter(x => x.title.includes('Gardasee')).pop(), boz = pub.find(x => x.title.includes('Bozen'));
  let G = null; for (const x of pub.filter(x => x.title.includes('Gardasee'))) { const t = (await p.evaluate(async id => (await (await fetch(LMR.api + 'r=public/trip&id=' + id)).json()), x.id)).trip; if (!t.seat_select) G = t; }
  log('Gardasee-Reise:', G && G.id, G && G.seat_select);
  const bookPub = (trip, trav, email) => p.evaluate(async ([t, st, trav, email]) => (await (await fetch(LMR.api + 'r=public/book', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ trip_id: t, stop_id: st, travelers: trav, contact: { name: 'Maier Hans', email, phone: '0664 123456', street: 'Weg 1', zip: '6200', city: 'Jenbach' }, agb: true, pay_method: 'invoice', extras: [] }) })).json()), [trip.id, trip.stops[0].id, trav, email]);
  const erw = G.cats.find(c => !c.is_child).id;
  let r0 = await bookPub(G, [{ name: 'Hans Maier', cat: erw, room: 'dz' }, { name: 'Gretl Maier', cat: erw, room: 'dz' }], 'maier@example.com');
  log('Buchung:', r0.number, r0.total, r0.error || '');
  const bk = (await api('admin/bookings')).js.bookings.find(b => b.number === r0.number); const d = (await api('admin/booking&id=' + bk.id)).js.booking;
  const tr = d.travelers;
  let r = await api('admin/booking/update', { id: d.id, vorschau: true, contact: { name: 'Hans Mayer', email: 'maier@example.com', phone: d.phone, street: d.street, zip: d.zip, city: d.city }, travelers: [{ id: tr[0].id, room: 'ez' }] });
  log('Ungerade DZ:', r.js.error);
  r = await api('admin/booking/update', { id: d.id, vorschau: true, contact: { name: 'Hans Mayer', email: 'maier@example.com', phone: d.phone, street: d.street, zip: d.zip, city: d.city }, travelers: [{ id: tr[0].id, room: 'ez', name: 'Hans Mayer' }, { id: tr[1].id, room: 'ez' }] });
  log('Vorschau beide EZ:', r.js.total, 'bisher', r.js.alt, 'Diff', r.js.differenz);
  r = await api('admin/booking/update', { id: d.id, contact: { name: 'Hans Mayer', email: 'maier@example.com', phone: d.phone, street: d.street, zip: d.zip, city: d.city }, stop_id: G.stops[G.stops.length - 1].id, travelers: [{ id: tr[0].id, room: 'ez', name: 'Hans Mayer' }, { id: tr[1].id, room: 'ez' }], notify: true });
  log('Gespeichert:', r.js.total, '| Mail ok', r.js.mail && r.js.mail.ok); log('  Mail:', lastMail('maier@example.com').slice(0, 520));
  r = await api('admin/booking/update', { id: d.id, contact: { name: 'Hans Mayer', email: 'falsch', phone: d.phone, street: d.street, zip: d.zip, city: d.city } }); log('E-Mail falsch:', r.js.error);
  await api('admin/booking/paid', { id: d.id });
  r = await api('admin/booking/update', { id: d.id, vorschau: true, contact: { name: 'Hans Mayer', email: 'maier@example.com', phone: d.phone, street: d.street, zip: d.zip, city: d.city }, travelers: [{ id: tr[0].id, room: 'dz' }, { id: tr[1].id, room: 'dz' }] });
  log('Bezahlt, zurück auf DZ:', r.js.hinweis);
  // Storno + Rückgängig
  await api('admin/booking/cancel', { id: d.id, reason: 'Kunde storniert', notify: false });
  r = await api('admin/booking/restore', { id: d.id, notify: true }); log('Wiederhergestellt:', JSON.stringify(r.js)); log('  Mail:', lastMail('maier@example.com').slice(0, 300));
  // Platzkonflikt (Bozen mit Sitzplatzwahl)
  let Z = null; for (const x of pub) { const t = (await p.evaluate(async id => (await (await fetch(LMR.api + 'r=public/trip&id=' + id)).json()), x.id)).trip; if (t.seat_select && t.bus.total - t.taken.length > 5 && !t.room_mode) { Z = t; break; } }
  const frei = Array.from({ length: Z.bus.total }, (_, i) => i + 1).filter(s => !Z.taken.includes(s) && !Z.bus.blocked.includes(s));
  const a = await bookPub(Z, [{ seat: frei[0], name: 'A Eins', cat: 0 }], 'a@example.com');
  if (!a.number) log('A-Buchung:', JSON.stringify(a)); const ab = (await api('admin/bookings')).js.bookings.find(b => b.number === a.number);
  await api('admin/booking/cancel', { id: ab.id, reason: 'x' }); await bookPub(Z, [{ seat: frei[0], name: 'B Zwei', cat: 0 }], 'b@example.com');
  r = await api('admin/booking/restore', { id: ab.id }); log('Konflikt:', r.js.konflikt, '|', r.js.error);
  r = await api('admin/booking/restore', { id: ab.id, andere_plaetze: true }); log('Mit anderen Plätzen:', JSON.stringify(r.js));
  // UI: Bearbeiten-Dialog
  await p.goto(B + '/wp-admin/admin.php?page=lmr-reisen#/admin/bookings'); await p.waitForSelector('[data-det]', { timeout: 8000 }).catch(() => {});
  await p.click(`[data-det="${d.id}"]`);
  await p.waitForTimeout(800);
  const ed = await p.$('[data-ed]');
  if (ed) { await ed.click(); await p.waitForSelector('#lmr-be-name'); await p.selectOption('[data-tr] [data-k=room] >> nth=0', 'ez'); await p.selectOption('[data-tr] [data-k=room] >> nth=1', 'ez'); await p.waitForTimeout(800);
    log('UI-Vorschau:', (await p.innerText('#lmr-be-sum')).replace(/\s+/g, ' ')); await p.screenshot({ path: 'rb33-edit.png' }); await p.click('.dlg [data-x], [data-x] >> nth=-1').catch(() => {}); }
  else log('UI: Bearbeiten-Knopf nicht gefunden (Dialog?)');
  // Shop: Pflichtfelder
  const s = await ctx.newPage(); s.on('pageerror', e => fehler.push('Shop: ' + e.message));
  await s.goto(B + '/?page_id=36#/reise/' + G.id); await s.waitForSelector('[data-go]'); await s.click('[data-go]'); await s.waitForSelector('#lmr-f');
  await s.fill('#lmr-tn0', 'Eva'); await s.fill('#lmr-fn', 'Eva'); await s.fill('#lmr-fs', 'Weg 1'); await s.fill('#lmr-fz', '6200'); await s.fill('#lmr-fc', 'Jenbach'); await s.fill('#lmr-fe', 'eva@beispiel,at');
  await s.click('#lmr-f button[type=submit]'); await s.waitForTimeout(300);
  log('Shop-Prüfung:', await s.innerText('.err[role=alert]'), '| Feldmeldungen:', (await s.$$eval('.ferr', e => e.map(x => x.id.replace('err-', '') + ': ' + x.textContent))).join(' / '), '| Pflicht-Sterne:', await s.locator('.pflicht').count());
  await s.screenshot({ path: 'rb33-pflicht.png', fullPage: false });
  log('Fehler:', fehler.length ? fehler : 'keine'); await browser.close();
})();
