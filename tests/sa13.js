const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 900, height: 1200 } });
  const fehler = []; p.on('pageerror', e => fehler.push('JS: ' + e.message));
  await p.goto('http://localhost:8080/?page_id=56');
  const setPlace = async (sel, label, lat, lng) => p.evaluate(([sel, label, lat, lng]) => { const i = document.querySelector(sel); i.value = label; i.dataset.lat = lat; i.dataset.lng = lng; }, [sel, label, lat, lng]);
  await setPlace('[name="start"]', 'Kramsach', 47.443, 11.876);
  await setPlace('[name="destination"]', 'Salzburg', 47.8, 13.04);
  await p.click('[data-lmq-add-stop="out"]'); await p.click('[data-lmq-add-stop="out"]'); await p.click('[data-lmq-add-stop="back"]');
  const rows = '[data-lmq-stop]';
  await p.evaluate(() => { const r = document.querySelectorAll('[data-lmq-stop]'); const v = [['Schwaz',47.35,11.71],['Chiemsee',47.86,12.4],['Rosenheim',47.856,12.12]]; r.forEach((row,i)=>{const inp=row.querySelector('[name="stop_place"]'); inp.value=v[i][0]; inp.dataset.lat=v[i][1]; inp.dataset.lng=v[i][2];}); });
  await p.selectOption(`${rows} >> nth=1 >> [name="stop_type"]`, 'sight');
  const zustand = () => p.evaluate(() => [...document.querySelectorAll('.lmq-route-point')].map(x => x.dataset.badge + ':' + (x.querySelector('[name="stop_place"]')?.value || x.querySelector('input')?.value) + (x.querySelector('[name="stop_direction"]') ? '/' + x.querySelector('[name="stop_direction"]').value : '')).join(' | '));
  console.log('Start   ', await zustand());
  // Ziehen: Chiemsee (2. Stopp) über Schwaz
  const h = await p.locator(`${rows} >> nth=1 >> [data-lmq-drag]`).boundingBox();
  const t0 = await p.locator(`${rows} >> nth=0`).boundingBox();
  await p.mouse.move(h.x + h.width/2, h.y + h.height/2); await p.mouse.down();
  await p.mouse.move(h.x + h.width/2, t0.y + 5, { steps: 8 }); await p.mouse.up();
  console.log('Gezogen ', await zustand(), 'reste:', await p.locator('.is-dragging, .is-sorting').count());
  await p.screenshot({ path: '/tmp/sa13-route.png', fullPage: false, clip: { x: 0, y: 0, width: 900, height: 1200 } });
  // Ziehen in die Rückfahrt: Schwaz (jetzt 2.) nach unten unter Rosenheim
  const h2 = await p.locator(`${rows} >> nth=1 >> [data-lmq-drag]`).boundingBox();
  const last = await p.locator(`[data-lmq-stops-list="back"] [data-lmq-stop]`).last().boundingBox();
  await p.mouse.move(h2.x + 10, h2.y + 10); await p.mouse.down();
  await p.mouse.move(h2.x + 10, last.y + last.height - 2, { steps: 12 }); await p.mouse.up();
  console.log('In Rück ', await zustand());
  // Tastatur: Schwaz wieder hoch (zurück auf Hinfahrt)
  const sw = p.locator(rows).filter({ has: p.locator('[name="stop_place"]') }).nth(2).locator('[data-lmq-drag]');
  await sw.focus(); await p.keyboard.press('ArrowUp'); await p.keyboard.press('ArrowUp');
  console.log('Tastatur', await zustand(), '| Ansage:', await p.locator('[data-lmq-live]').textContent());
  await p.fill('[name="out_date"]', '2027-04-14'); await p.fill('[name="persons"]', '40');
  await p.click('[data-lmq-submit]');
  await p.waitForSelector('.lmq-card-timetable', { timeout: 20000 }).catch(() => {});
  console.log('Fahrplan:', await p.locator('.lmq-card-timetable').count() ? (await p.locator('.lmq-card-timetable').innerText()).replace(/\n+/g, ' / ') : 'FEHLT ' + await p.locator('[data-lmq-message]').textContent());
  await p.locator('.lmq-card-timetable').screenshot({ path: '/tmp/sa13-fahrplan.png' }).catch(()=>{});
  await p.setViewportSize({ width: 390, height: 900 });
  await p.locator('.lmq-route').screenshot({ path: '/tmp/sa13-mobil.png' });
  console.log('Fehler:', fehler.length ? fehler : 'keine');
  await b.close();
})();
