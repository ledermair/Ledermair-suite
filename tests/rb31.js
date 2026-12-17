const { chromium } = require('playwright');
const fs = require('fs');
const B = 'http://localhost:8080', log = (...a) => console.log(...a);
(async () => {
  const browser = await chromium.launch(); const ctx = await browser.newContext({ viewport: { width: 1300, height: 950 } });
  const page = await ctx.newPage(); const fehler = [];
  page.on('pageerror', e => { if (!/wp is not defined|moment is not defined|jQuery|wp\./.test(e.message)) fehler.push('JS: ' + e.message); });
  await page.goto(B + '/wp-login.php'); await page.fill('#user_login', 'admin'); await page.fill('#user_pass', 'admin12345');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  await page.goto(B + '/wp-admin/admin.php?page=lmr-reisen'); await page.waitForTimeout(1500);
  const api = (r, data) => page.evaluate(async ([r, data]) => {
    const me = await (await fetch(LMR.api + 'r=auth/me', { credentials: 'same-origin' })).json();
    const init = { credentials: 'same-origin', headers: { 'X-LMR-CSRF': me.csrf } };
    if (data) { init.method = 'POST'; init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(data); }
    const res = await fetch(LMR.api + 'r=' + r, init); return { status: res.status, js: await res.json() };
  }, [r, data]);
  const get = id => page.evaluate(async id => (await (await fetch(LMR.api + 'r=admin/trip&id=' + id, { credentials: 'same-origin' })).json()).trip, id);
  const alle = (await api('admin/trips')).js.trips; const alt = await get(alle[0].id);
  const start = new Date(Date.now() + 50 * 864e5).toISOString().slice(0, 10), ende = new Date(Date.now() + 53 * 864e5).toISOString().slice(0, 10);
  const neu = { id: 0, title: 'Testreise 3.1 Gardasee', category_id: alt.category_id, country: 'IT', start_date: start, end_date: ende, short_text: 'Mehrtagesreise', description: '<p>x</p>', services: '', image: '',
    cats: [{ name: 'Erwachsene', price: 400 }, { name: 'Kinder', note: 'bis 12', price: 250, is_child: true }],
    admissions: [{ name: 'Kurtaxe', price_adult: 3, price_child: 0, mode: 'opt', unit: 'person', pay: 'vorort' }, { name: 'Schifffahrt', price_adult: 25, mode: 'opt', unit: 'person', pay: 'online' }],
    room_mode: true, single_supp: null, seat_select: false, show_min: true, show_free: true, bus_id: alt.bus_id, min_pax: 20, break_even: 0, bus_cost: null, status: 'online',
    stops: alt.stops.map(s => ({ stop_id: s.stop_id, dep: s.dep, ret: s.ret })) };
  let r = await api('admin/trip/save', neu); log('ohne EZ-Zuschlag →', r.js.error);
  neu.single_supp = 90; r = await api('admin/trip/save', neu); const tid = r.js.id; log('gespeichert', r.status, tid);
  const T = await get(tid); log('Kurtaxe als „opt“ gespeichert →', T.admissions.map(a => a.name + ':' + a.mode + '/' + a.pay).join(', '), '| room_mode', T.room_mode, T.single_supp);
  // API: 1 Person mit dz → wird ez; 3 Personen alle dz → Fehler
  const book = (trav) => page.evaluate(async ([tid, stop, trav]) => (await (await fetch(LMR.api + 'r=public/book', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ trip_id: tid, stop_id: stop, travelers: trav,
    contact: { name: 'A B', email: 'ab@example.com', phone: '1', street: 'x', zip: '1', city: 'y' }, agb: true, pay_method: 'invoice', extras: [] }) })).json()), [tid, T.stops[0].stop_id, trav]);
  r = await book([{ name: 'Solo', cat: T.cats[0].id, room: 'dz', opts: [T.admissions[0].id] }]); log('1 Person „DZ“ →', r.total, '(400 + 90 EZ erwartet = 490), vor Ort', r.onsite);
  r = await book([1, 2, 3].map(i => ({ name: 'P' + i, cat: T.cats[0].id, room: 'dz', opts: [] }))); log('3 × DZ →', r.error);
  // Shop: 2 Erw + 1 Kind, Kind EZ? → 1 EZ
  const shop = await ctx.newPage(); shop.on('pageerror', e => fehler.push('Shop: ' + e.message));
  await shop.goto(B + '/?page_id=36#/reise/' + tid); await shop.waitForSelector('[data-go]');
  log('Detail:', (await shop.innerText('aside.box .price')).replace(/\s+/g, ' '), '|', (await shop.innerText('.ezinfo')).replace(/\s+/g, ' '), '| Kurtaxe wählbar-Pill:', /Kurtaxe\s*wählbar/.test(await shop.innerText('.prose')));
  await shop.click('[data-p][data-d="-1"] >> nth=0'); log('1 Person Gesamt:', (await shop.innerText('aside.box .sum')).replace(/\s+/g, ' '));
  await shop.click('[data-p][data-d="1"] >> nth=0'); await shop.click('[data-p][data-d="1"] >> nth=1');
  await shop.click('[data-go]'); await shop.waitForSelector('#lmr-f');
  log('Zimmer vorbelegt:', await shop.$$eval('[data-k=room]', e => e.map(x => x.value).join(',')), '| Kurtaxe-Checkbox vorhanden:', !!(await shop.$('text=Kurtaxe >> xpath=ancestor::div[contains(@class,"zlrow")]//input')));
  for (const [i, n] of ['Eva', 'Fritz', 'Gabi'].entries()) await shop.fill('#lmr-tn' + i, n + ' Test');
  await shop.selectOption('#lmr-tz2', 'dz'); await shop.waitForTimeout(200);
  await shop.fill('#lmr-fn', 'Eva Test'); await shop.fill('#lmr-fs', 'Weg 1'); await shop.fill('#lmr-fz', '6200'); await shop.fill('#lmr-fc', 'Jenbach'); await shop.fill('#lmr-fe', 'eva@example.com'); await shop.fill('#lmr-fp', '0664 1234567'); await shop.check('#lmr-agb');
  await shop.click('#lmr-f button[type=submit]'); await shop.waitForTimeout(500); log('3 × DZ im Shop →', await shop.innerText('.err[role=alert]'));
  await shop.selectOption('#lmr-tz2', 'ez'); await shop.waitForTimeout(200);
  log('Zusammenfassung:', (await shop.innerText('#lmr-lines')).replace(/\s+/g, ' '));
  await shop.click('#lmr-f button[type=submit]'); await shop.waitForSelector('.okbox', { timeout: 15000 });
  log('Danke:', (await shop.innerText('.narrow table')).replace(/\s+/g, ' '));
  const m = fs.readdirSync('/tmp/mails').sort().map(f => JSON.parse(fs.readFileSync('/tmp/mails/' + f))).filter(x => (x.to + '').includes('eva@example.com')).pop();
  const txt = m.message.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' '); const i = txt.indexOf('Eva Test (');
  log('Mail:', txt.slice(i, i + 380));
  await page.goto(B + '/wp-admin/admin.php?page=lmr-reisen#/admin/trip/' + tid); await page.waitForSelector('#lmr-erm');
  log('Editor: Preis gilt', await page.inputValue('#lmr-erm'), '| EZ-Feld sichtbar', await page.isVisible('#lmr-ez'), '| Kurtaxe-Art gesperrt', await page.isDisabled('#lmr-adm select[data-f=mode] >> nth=0'));
  await page.selectOption('#lmr-adm select[data-f=pay] >> nth=1', 'vorort'); log('Schifffahrt auf vor Ort → Art', await page.inputValue('#lmr-adm select[data-f=mode] >> nth=1'), 'gesperrt', await page.isDisabled('#lmr-adm select[data-f=mode] >> nth=1'));
  await page.screenshot({ path: 'rb31-editor.png', fullPage: true });
  await shop.setViewportSize({ width: 390, height: 900 }); await shop.goto(B + '/?page_id=36#/reise/' + tid); await shop.waitForSelector('[data-go]'); await shop.click('[data-go]'); await shop.waitForSelector('#lmr-f'); await shop.screenshot({ path: 'rb31-mobil.png', fullPage: false });
  log('Fehler:', fehler.length ? fehler : 'keine'); await browser.close();
})();
