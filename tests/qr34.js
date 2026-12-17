const { chromium } = require('playwright'); const fs = require('fs'); const B = 'http://localhost:8080', log = (...a) => console.log(...a);
(async () => {
  const browser = await chromium.launch(); const ctx = await browser.newContext({ viewport: { width: 1300, height: 950 }, acceptDownloads: true }); const p = await ctx.newPage(); const fehler = [];
  p.on('pageerror', e => { if (!/wp is not defined|moment|tinymce|reading 'editor'/.test(e.message)) fehler.push(e.message); });
  await p.goto(B + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
  await p.goto(B + '/wp-admin/admin.php?page=lmr-reisen'); await p.waitForTimeout(1500);
  const api = (r, data) => p.evaluate(async ([r, data]) => { const me = await (await fetch(LMR.api + 'r=auth/me', { credentials: 'same-origin' })).json();
    const init = { credentials: 'same-origin', headers: { 'X-LMR-CSRF': me.csrf } }; if (data) { init.method = 'POST'; init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(data); }
    const res = await fetch(LMR.api + 'r=' + r, init); return { status: res.status, js: await res.json() }; }, [r, data]);
  const get = id => p.evaluate(async id => (await (await fetch(LMR.api + 'r=admin/trip&id=' + id, { credentials: 'same-origin' })).json()).trip, id);
  const trips = (await api('admin/trips')).js.trips; const kurz = [];
  for (const t of trips.slice(0, 40)) { const x = await get(t.id); kurz.push(x.slug); }
  log('Kurznamen (Migration):', kurz.slice(0, 8).join(', '), '| doppelt:', kurz.length - new Set(kurz).size, '| leer:', kurz.filter(k => !k).length);
  const T = await get(trips.find(t => t.status === 'online').id); log('Beispiel:', T.title, '→', T.kurz_url, '|', T.kurz_scan);
  // vergebenen Kurznamen setzen
  const other = await get(trips.find(t => t.id !== T.id).id);
  let r = await api('admin/trip/save', Object.assign({}, T, { slug: other.slug, cats: T.cats, stops: T.stops.map(s => ({ stop_id: s.stop_id, dep: s.dep, ret: s.ret })) })); log('Doppelter Kurzlink:', r.js.error);
  r = await api('admin/trip/save', Object.assign({}, T, { slug: 'Römer Reise 2027!', cats: T.cats, stops: T.stops.map(s => ({ stop_id: s.stop_id, dep: s.dep, ret: s.ret })) })); const T2 = await get(T.id); log('Kurzname normalisiert:', T2.slug);
  // Weiterleitung + Zählung
  const anon = await browser.newContext(); const a = await anon.newPage();
  const res = await a.goto(T2.kurz_url); log('Link →', a.url());
  await a.goto(T2.kurz_scan); await a.goto(T2.kurz_scan);
  const T3 = await get(T.id); log('Zähler: Klicks', T3.link_klicks, '| Scans', T3.link_scans);
  await a.waitForSelector('[data-go]'); await a.waitForSelector('#lmr-tqr svg', { timeout: 8000 }).catch(() => {});
  log('Reiseseite Teilen-Box:', (await a.innerText('.teilen')).replace(/\s+/g, ' ').slice(0, 140), '| QR:', !!(await a.$('#lmr-tqr svg')), '| Logo im QR:', !!(await a.$('#lmr-tqr svg image')));
  await (await a.$('aside.box')).screenshot({ path: 'qr34-teilen.png' });
  // Admin-Editor
  await p.goto(B + '/wp-admin/admin.php?page=lmr-reisen#/admin/trip/' + T.id); await p.waitForSelector('#lmr-eqr svg', { timeout: 10000 });
  log('Editor: Zähler', (await p.innerText('.qrbox .stack > div >> nth=0')).replace(/\s+/g, ' '));
  await (await p.$('.qrbox')).screenshot({ path: 'qr34-editor.png' });
  const [d1] = await Promise.all([p.waitForEvent('download'), p.click('[data-qsvg]')]); const f1 = await d1.path(); const svg = fs.readFileSync(f1, 'utf8');
  log('SVG:', d1.suggestedFilename(), svg.length, 'Bytes, Logo eingebettet:', svg.includes('data:image/png;base64'));
  const [d2] = await Promise.all([p.waitForEvent('download'), p.click('[data-qpng]')]); const f2 = await d2.path(); fs.copyFileSync(f2, '/home/claude/tests/qr34.png'); log('PNG:', d2.suggestedFilename(), fs.statSync(f2).size, 'Bytes');
  log('Fehler:', fehler.length ? fehler : 'keine'); await browser.close();
})();
