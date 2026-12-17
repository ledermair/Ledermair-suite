const { chromium } = require('playwright'); const fs = require('fs'); const B = 'http://localhost:8080', log = (...a) => console.log(...a);
(async () => {
  const browser = await chromium.launch(); const ctx = await browser.newContext({ viewport: { width: 1300, height: 950 } }); const p = await ctx.newPage(); const fehler = [];
  p.on('pageerror', e => { if (!/wp is not defined|moment|tinymce|reading 'editor'/.test(e.message)) fehler.push(e.message); });
  await p.goto(B + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
  await p.goto(B + '/wp-admin/admin.php?page=lmr-reisen'); await p.waitForTimeout(1200);
  const api = (r, data) => p.evaluate(async ([r, data]) => { const me = await (await fetch(LMR.api + 'r=auth/me', { credentials: 'same-origin' })).json();
    const init = { credentials: 'same-origin', headers: { 'X-LMR-CSRF': me.csrf } }; if (data) { init.method = 'POST'; init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(data); }
    const res = await fetch(LMR.api + 'r=' + r, init); return { status: res.status, js: await res.json() }; }, [r, data]);
  const alle = (await api('admin/trips')).js.trips; const alt = (await p.evaluate(async id => (await (await fetch(LMR.api + 'r=admin/trip&id=' + id, { credentials: 'same-origin' })).json()), alle[alle.length - 1].id)).trip;
  const start = new Date(Date.now() + 60 * 864e5).toISOString().slice(0, 10), ende = new Date(Date.now() + 63 * 864e5).toISOString().slice(0, 10);
  const r = await api('admin/trip/save', { id: 0, title: 'Testreise 3.3.1 Kurtaxe', category_id: alt.category_id, country: 'AT', start_date: start, end_date: ende, short_text: 'x', description: '<p>x</p>', services: '', image: '',
    cats: [{ name: 'Erwachsene', price: 500 }], admissions: [{ name: 'Kurtaxe', price_adult: 22.5, mode: 'incl', unit: 'person', pay: 'vorort' }, { name: 'Mittagessen', price_adult: 20, mode: 'opt', unit: 'person', pay: 'online' }],
    room_mode: true, single_supp: 240, seat_select: false, show_min: false, show_free: false, bus_id: alt.bus_id, min_pax: 20, break_even: 0, bus_cost: null, status: 'online', stops: alt.stops.map(s => ({ stop_id: s.stop_id, dep: s.dep, ret: s.ret })) });
  const tid = r.js.id; log('Reise', tid, r.js.error || '');
  const s = await ctx.newPage(); await s.goto(B + '/?page_id=36#/reise/' + tid); await s.waitForSelector('[data-go]');
  log('Bus-Abschnitt sichtbar:', !!(await s.$('.busbox')), '| Hinweise:', (await s.$$eval('.vorort-hinweis,.ezinfo', e => e.map(x => x.textContent.trim() + ' [' + getComputedStyle(x).fontSize + ']'))).join(' || '));
  await s.screenshot({ path: 'rb331-detail.png', fullPage: true });
  await s.click('[data-go]'); await s.waitForSelector('#lmr-f');
  await s.check('[data-all]');
  log('Zusammenfassung:', (await s.innerText('#lmr-lines')).replace(/\n/g, ' | '));
  const box = await s.$('#lmr-lines .vorort-hinweis'); await box.screenshot({ path: 'rb331-vorort.png' });
  await s.fill('#lmr-tn0', 'Eva Test'); await s.fill('#lmr-tn1', 'Fritz Test'); await s.fill('#lmr-fn', 'Eva Test'); await s.fill('#lmr-fs', 'Weg 1'); await s.fill('#lmr-fz', '6200'); await s.fill('#lmr-fc', 'Jenbach'); await s.fill('#lmr-fe', 'kurtaxe@example.com'); await s.fill('#lmr-fp', '0664 1234567'); await s.check('#lmr-agb');
  await s.click('#lmr-f button[type=submit]'); await s.waitForSelector('.okbox');
  const m = fs.readdirSync('/tmp/mails').sort().map(f => JSON.parse(fs.readFileSync('/tmp/mails/' + f))).filter(x => (x.to + '').includes('kurtaxe@')).pop();
  const t = m.message.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' '); const i = t.indexOf('Zusatzleistungen'); log('Mail:', t.slice(i, i + 200));
  log('Fehler:', fehler.length ? fehler : 'keine'); await browser.close();
})();
