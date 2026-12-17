const { chromium } = require('playwright'); const fs = require('fs'); const B = 'http://localhost:8080', log = (...a) => console.log(...a);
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
  const ziel = new Date(Date.now() + 30 * 864e5).toISOString().slice(0, 10);
  // Editor: Zahlungsziel setzen
  await p.goto(B + '/wp-admin/admin.php?page=lmr-reisen#/admin/trip/' + G.id); await p.waitForSelector('#lmr-epu');
  await p.fill('#lmr-epu', ziel); await p.click('#lmr-te button[type=submit]'); await p.waitForTimeout(1500);
  log('Gespeichert, Meldung:', await p.evaluate(() => [...document.querySelectorAll('.toast,[role=status]')].map(e => e.textContent).join(' | ')));
  const book = await p.evaluate(async ([t, st, erw]) => (await (await fetch(LMR.api + 'r=public/book', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ trip_id: t, stop_id: st, travelers: [{ name: 'Z A', cat: erw, room: 'dz' }, { name: 'Z B', cat: erw, room: 'dz' }], contact: { name: 'Ziel Test', email: 'ziel@example.com', phone: '0664 123456', street: 'x 1', zip: '6200', city: 'y' }, agb: true, pay_method: 'invoice', extras: [] }) })).json()), [G.id, G.stops[0].id, G.cats.find(c => !c.is_child).id]);
  log('Buchung fällig:', book.due_date, '(erwartet', ziel + ')');
  const m = fs.readdirSync('/tmp/mails').sort().map(f => JSON.parse(fs.readFileSync('/tmp/mails/' + f))).filter(x => (x.to + '').includes('ziel@example.com')).pop();
  const t = m.message.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' '); const i = t.indexOf('Bitte überweisen'); log('Mail:', t.slice(i, i + 110));
  const s = await ctx.newPage(); await s.goto(B + '/?page_id=36#/reise/' + G.id); await s.waitForSelector('[data-go]');
  log('Reiseseite:', (await s.innerText('aside.box p.small.muted >> nth=-1')).slice(0, 80));
  await s.click('[data-go]'); await s.waitForSelector('.pay'); log('Zahlungstext:', (await s.innerText('.pay label >> nth=0')).replace(/\s+/g, ' ').slice(0, 110));
  // Leeren → Standard + offene Buchungen angepasst
  await p.goto(B + '/wp-admin/admin.php?page=lmr-reisen#/admin/trip/' + G.id); await p.waitForSelector('#lmr-epu'); await p.fill('#lmr-epu', ''); await p.click('#lmr-te button[type=submit]'); await p.waitForTimeout(1500);
  const b2 = (await api('admin/bookings')).js.bookings.find(b => b.number === book.number); log('Nach Leeren fällig:', b2.due_date, '| Ungültig (nach Reisedatum):', (await api('admin/trip/save', Object.assign({}, (await p.evaluate(async id => (await (await fetch(LMR.api + 'r=admin/trip&id=' + id, { credentials: 'same-origin' })).json()).trip, G.id)), { pay_until: '2099-01-01' }))).js.error);
  log('Fehler:', fehler.length ? fehler : 'keine'); await browser.close();
})();
