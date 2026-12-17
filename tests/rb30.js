const { chromium } = require('playwright');
const fs = require('fs');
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
  await page.goto(B + '/wp-admin/admin.php?page=lmr-reisen'); await page.waitForTimeout(1500);
  const api = (r, data) => page.evaluate(async ([r, data]) => {
    const me = await (await fetch(LMR.api + 'r=auth/me', { credentials: 'same-origin' })).json();
    const init = { credentials: 'same-origin', headers: { 'X-LMR-CSRF': me.csrf } };
    if (data) { init.method = 'POST'; init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(data); }
    const res = await fetch(LMR.api + 'r=' + r, init); return { status: res.status, js: await res.json() };
  }, [r, data]);
  // Migration geprüft: bestehende Reise hat Preiskategorien
  const alle = (await api('admin/trips')).js.trips;
  const alt = (await api('admin/trip?id=' + alle[0].id)).js.trip || (await page.evaluate(async id => (await (await fetch(LMR.api + 'r=admin/trip&id=' + id, { credentials: 'same-origin' })).json()), alle[0].id)).trip;
  log('Migration – Kategorien alte Reise:', alt.cats.map(c => c.name + ' ' + c.price + (c.is_child ? ' (Kind ' + c.note + ')' : '')).join(' | '), '| Flags', alt.seat_select, alt.show_min, alt.show_free);
  log('Migration – Zusatzleistungen:', alt.admissions.map(a => a.name + ' ' + a.mode + '/' + a.unit + '/' + a.pay + ' K=' + a.price_child).join(' | ') || '–');
  // Neue Reise ohne Sitzplatzwahl
  const datum = new Date(Date.now() + 40 * 864e5).toISOString().slice(0, 10);
  const neu = { id: 0, title: 'Testreise 3.0 Kurtaxe', category_id: alt.category_id, country: 'AT', start_date: datum, end_date: '', short_text: 'Ohne Sitzplatzwahl', description: '<p>x</p>', services: '', image: '',
    cats: [{ name: 'Erwachsene', note: '', price: 50 }, { name: 'Kinder', note: '6–14 Jahre', price: 25, is_child: true }, { name: 'Senioren', note: 'ab 65', price: 45 }],
    admissions: [{ name: 'Eintritt Museum', price_adult: 10, price_child: 5, mode: 'incl', unit: 'person', pay: 'online' },
      { name: 'Mittagessen', description: '3-Gänge-Menü', price_adult: 20, price_child: null, mode: 'opt', unit: 'person', pay: 'online' },
      { name: 'Kurtaxe', price_adult: 2.5, price_child: 0, mode: 'incl', unit: 'person', pay: 'vorort' },
      { name: 'Parkplatz', price_adult: 8, mode: 'opt', unit: 'buchung', pay: 'online' }],
    seat_select: false, show_min: false, show_free: false, single_supp: null, bus_id: alt.bus_id, min_pax: 20, break_even: 0, bus_cost: null, status: 'online',
    stops: alt.stops.map(s => ({ stop_id: s.stop_id, dep: s.dep, ret: s.ret })) };
  let r = await api('admin/trip/save', neu); log('Reise gespeichert:', r.status, r.js.id || r.js.error);
  const tid = r.js.id;
  r = await api('admin/trip/save', Object.assign({}, neu, { cats: [{ name: 'Kinder', price: 10, is_child: true }] })); log('nur Kinderpreis → Fehler:', r.js.error);
  // Shop
  const shop = await ctx.newPage(); shop.on('pageerror', e => { if (!/wp is not defined|moment/.test(e.message)) fehler.push('Shop JS: ' + e.message); });
  await shop.goto(B + '/?page_id=36#/'); await shop.waitForSelector('.card');
  const karte = shop.locator('.card', { hasText: 'Testreise 3.0' }).last();
  log('Karte:', (await karte.innerText()).replace(/\s+/g, ' '));
  await shop.goto(B + '/?page_id=36#/reise/' + tid); await shop.waitForSelector('[data-go]');
  const det = await shop.innerText('.detail');
  log('Detail: Mindestteilnehmer sichtbar:', /Mindestteilnehmer|Teilnehmenden/.test(det), '| freie Plätze sichtbar:', /Plätze frei|Nur noch/.test(det), '| zahlbar vor Ort:', det.includes('zahlbar vor Ort'), '| Button:', await shop.innerText('[data-go]'));
  log('Preistabelle:', (await shop.locator('.prose table').first().innerText()).replace(/\s+/g, ' '));
  // 1 Erwachsener (statt 2), +1 Kind, +1 Senior
  await shop.click('[data-p][data-d="-1"] >> nth=0'); await shop.click('[data-p][data-d="1"] >> nth=1'); await shop.click('[data-p][data-d="1"] >> nth=2');
  log('Box Gesamt:', await shop.innerText('aside.box .sum'));
  await shop.click('[data-go]'); await shop.waitForSelector('#lmr-f');
  log('Schritte:', (await shop.innerText('.steps')).replace(/\s+/g, ' '), '| Reisende:', (await shop.$$eval('.tr .sn', e => e.map(x => x.textContent))).join(','));
  for (const [i, n] of ['Anna Test', 'Ben Test', 'Clara Test'].entries()) await shop.fill('#lmr-tn' + i, n);
  await shop.check('[data-all]'); await shop.uncheck('[data-i="1"][data-opt]'); await shop.check('[data-ext]');
  log('Zusammenfassung:', (await shop.innerText('#lmr-lines')).replace(/\s+/g, ' '));
  await shop.fill('#lmr-fn', 'Anna Test'); await shop.fill('#lmr-fs', 'Weg 1'); await shop.fill('#lmr-fz', '6200'); await shop.fill('#lmr-fc', 'Jenbach'); await shop.fill('#lmr-fe', 'anna@example.com'); await shop.fill('#lmr-fp', '0664 1');
  await shop.check('#lmr-agb');
  await shop.click('#lmr-f button[type=submit]'); await shop.waitForSelector('.okbox', { timeout: 15000 });
  log('Danke:', (await shop.innerText('.narrow')).replace(/\s+/g, ' ').slice(0, 900));
  await shop.screenshot({ path: '/home/claude/tests/rb30-danke.png', fullPage: true });
  // Admin-Sicht
  const bk = (await api('admin/bookings')).js.bookings.find(b => b.title === 'Testreise 3.0 Kurtaxe' && b.trip_id === tid);
  log('Admin Buchung:', bk.number, 'Plätze', bk.seats.join(','), '| Summe', bk.subtotal, bk.total, '| vor Ort', bk.onsite, '| Extras', (bk.extras || []).map(e => e.name + ' ' + e.menge + '×=' + e.betrag + ' ' + e.pay).join('; '), '| Reisende', bk.travelers.map(x => x.name + '/' + x.cat).join(', '));
  const seats = await page.evaluate(async id => (await (await fetch(LMR.api + 'r=admin/trip/seats&id=' + id, { credentials: 'same-origin' })).json()), tid);
  log('Bestellliste:', seats.admissions.map(a => a.name + ': ' + (a.unit === 'buchung' ? a.buchungen + ' Buchungen' : a.adult + ' Erw/' + a.child + ' Ki')).join(' | '));
  // Mail
  const m = fs.readdirSync('/tmp/mails').sort().map(f => JSON.parse(fs.readFileSync('/tmp/mails/' + f))).filter(x => (x.to + '').includes('anna@example.com')).pop();
  const txt = (m.message || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
  const i = txt.indexOf('Anna Test'); log('Mail:', m.subject, '|', txt.slice(Math.max(0, i - 50), i + 600));
  // Admin-Editor rendert
  await page.goto(B + '/wp-admin/admin.php?page=lmr-reisen#/admin/trip/' + tid); await page.waitForSelector('#lmr-pc .pcrow');
  log('Editor: Preisgruppen', await page.locator('#lmr-pc .pcrow:not(.head)').count(), '| Zusatzleistungen', await page.locator('#lmr-adm .zlrow-e').count(), '| Sitzplatzwahl an:', await page.isChecked('#lmr-oss'));
  await page.screenshot({ path: '/home/claude/tests/rb30-editor.png', fullPage: true });
  await page.click('#lmr-te button[type=submit]'); await page.waitForTimeout(1500);
  const nach = await page.evaluate(async id => (await (await fetch(LMR.api + 'r=admin/trip&id=' + id, { credentials: 'same-origin' })).json()), tid);
  log('Nach Speichern im Editor: Kategorien', nach.trip.cats.length, 'ZL', nach.trip.admissions.map(a => a.name + ':' + a.mode + '/' + a.unit + '/' + a.pay + '/K' + a.price_child).join(', '), '| flags', nach.trip.seat_select, nach.trip.show_min, nach.trip.show_free);
  log('Fehler:', fehler.length ? fehler : 'keine');
  await browser.close();
})();
