const { chromium } = require('playwright'); const B = 'http://localhost:8080';
(async () => {
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1300, height: 950 } }); const p = await ctx.newPage(); const fehler = [];
  p.on('pageerror', e => fehler.push(e.message));
  await p.goto(B + '/?page_id=36#/'); await p.waitForSelector('.card');
  const pub = (await p.evaluate(async () => (await (await fetch(LMR.api + 'r=public/trips')).json()))).trips; const t = pub.find(x => /Testreise 3.0/.test(x.title)) || pub[0];
  await p.goto(B + '/?page_id=36#/reise/' + t.id); await p.waitForSelector('[data-go]'); await p.click('[data-go]');
  if (await p.$('[data-seat]')) { const s = await p.$$eval('[data-seat]:not([disabled])', e => e.slice(0, 2).map(x => x.dataset.seat)); for (const x of s) await p.click(`[data-seat="${x}"]`); await p.click('[data-nx]'); }
  await p.waitForSelector('#lmr-agb');
  console.log('Script geladen:', await p.evaluate(() => !!window.LdmRecht), '| Häkchen vorher:', await p.isChecked('#lmr-agb'));
  await p.click('label:has(#lmr-agb) a >> nth=0'); await p.waitForSelector('.ldm-recht-fenster');
  await p.waitForFunction(() => !document.querySelector('.ldm-recht-laedt'));
  console.log('Fenster 1:', await p.innerText('#ldm-recht-t'), '| Knopf:', await p.innerText('[data-ok]'), '| Text:', (await p.innerText('.ldm-recht-text')).slice(0, 80).replace(/\n/g, ' '), '| URL unverändert:', p.url().includes('page_id=36'));
  await p.screenshot({ path: 'recht14-agb.png' });
  await p.click('[data-ok]'); await p.waitForFunction(() => document.querySelector('#ldm-recht-t') && /Datenschutz/.test(document.querySelector('#ldm-recht-t').textContent));
  console.log('Fenster 2:', await p.innerText('#ldm-recht-t'), '| Knopf:', await p.innerText('[data-ok]'), '| Häkchen schon?', await p.isChecked('#lmr-agb'));
  await p.click('[data-ok]'); await p.waitForSelector('.ldm-recht', { state: 'detached' });
  console.log('Häkchen nach Akzeptieren:', await p.isChecked('#lmr-agb'));
  // Escape schließt, ohne Häkchen
  await p.uncheck('#lmr-agb'); await p.click('label:has(#lmr-agb) a >> nth=1'); await p.waitForSelector('.ldm-recht-fenster'); await p.keyboard.press('Escape'); await p.waitForTimeout(200);
  console.log('Escape: Fenster weg', !(await p.$('.ldm-recht')), '| Häkchen', await p.isChecked('#lmr-agb'), '| DS zuerst → Knopf hätte gelautet: (siehe oben)');
  await p.setViewportSize({ width: 390, height: 800 }); await p.click('label:has(#lmr-agb) a >> nth=0'); await p.waitForSelector('.ldm-recht-fenster'); await p.waitForTimeout(300); await p.screenshot({ path: 'recht14-mobil.png' }); await p.keyboard.press('Escape');
  // Oldtimer-Formular
  const ot = await p.evaluate(() => [...document.querySelectorAll('a')].find(a => /Oldtimer/.test(a.textContent))?.href); 
  if (ot) { await p.setViewportSize({ width: 1300, height: 950 }); await p.goto(ot); const l = await p.$('.ldm-ot-check a'); if (l) { await p.evaluate(() => document.querySelector('.ldm-ot-check a').click()); await p.waitForSelector('.ldm-recht-fenster'); console.log('Oldtimer: Fenster', await p.innerText('#ldm-recht-t'), '| Knopf', await p.innerText('[data-ok]')); await p.click('[data-ok]'); console.log('Oldtimer Häkchen:', await p.evaluate(() => document.querySelector('.ldm-ot-check input').checked)); } else console.log('Oldtimer: kein Link'); }
  console.log('Fehler:', fehler.length ? fehler : 'keine'); await b.close();
})();
