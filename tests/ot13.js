const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 900, height: 1300 } });
  const fehler = []; p.on('pageerror', e => fehler.push('JS: ' + e.message));
  await p.goto('http://localhost:8080/?page_id=57');
  await p.click('.ldm-ot-fahrzeug:has-text("Steyr")'); await p.waitForSelector('.ldm-ot-kal-tag');
  for (let i = 0; i < 24 && !(await p.locator('[data-tag="2027-06-12"]').count()); i++) { await p.click('.ldm-ot-kal-nav >> nth=1'); await p.waitForTimeout(250); }
  await p.click('[data-tag="2027-06-12"]');
  await p.waitForSelector('.ldm-ot-slot');
  const reserviert = await p.locator('.ldm-ot-slot.ist-reserviert').allInnerTexts();
  console.log('Tagesansicht:', await p.innerText('.ldm-ot-kal-kopf b'), '| Slots:', await p.locator('.ldm-ot-slot').count(), '| reserviert:', reserviert[0], '…', reserviert[reserviert.length - 1], '(' + reserviert.length + ')');
  console.log('Fokus auf:', await p.evaluate(() => document.activeElement.textContent));
  await p.click('.ldm-ot-slot[data-slot="1260"]'); // 21:00
  console.log('Nach Beginn:', await p.innerText('[data-auswahl]'), '| Felder:', await p.inputValue('[name=beginn]'), '/', await p.inputValue('[name=ende]'));
  await p.click('.ldm-ot-slot[data-slot="1410"]'); // 23:30
  console.log('Nach Ende:', await p.innerText('[data-auswahl]'), '| Felder:', await p.inputValue('[name=beginn]'), '/', await p.inputValue('[name=ende]'));
  await p.locator('fieldset').nth(1).screenshot({ path: '/tmp/ot-tag.png' });
  // Bereich über Reservierung → Fehler
  await p.click('.ldm-ot-slot[data-slot="420"]'); await p.click('.ldm-ot-slot[data-slot="660"]').catch(() => {});
  console.log('07:00 bis 11:00 (11:00 reserviert, Knopf gesperrt):', await p.isDisabled('.ldm-ot-slot[data-slot="660"]'));
  await p.click('.ldm-ot-slot[data-slot="420"]'); await p.click('.ldm-ot-slot[data-slot="1260"]');
  console.log('07:00 → 21:00 quer durch:', await p.innerText('[data-auswahl]'));
  // Tag wechseln
  await p.click('.ldm-ot-kal-kopf.ist-tag .ldm-ot-kal-nav >> nth=1');
  console.log('Nächster Tag:', await p.innerText('.ldm-ot-kal-kopf b'), '| reserviert:', await p.locator('.ldm-ot-slot.ist-reserviert').count(), '| datum:', await p.inputValue('[name=datum]'));
  await p.click('.ldm-ot-zurueck');
  console.log('Zurück Monat:', await p.innerText('.ldm-ot-kal-kopf b'), '| gewählt:', await p.getAttribute('.ldm-ot-kal-tag.ist-gewaehlt', 'data-tag'));
  // Ende-Fall: Rechnen mit 21:00–23:30 am 13.06.
  await p.click('[data-tag="2027-06-13"]'); await p.click('.ldm-ot-slot[data-slot="600"]'); await p.click('.ldm-ot-slot[data-slot="1050"]');
  await p.selectOption('[name="anlass"]', 'Hochzeit'); await p.fill('[name="personen"]', '20');
  await p.evaluate(() => { for (const [s, l, a, o] of [['abholort', 'Schwaz', 47.35, 11.71], ['ziel', 'Kramsach', 47.443, 11.876]]) { const i = document.querySelector('[name=' + s + ']'); i.value = l; i.dataset.lat = a; i.dataset.lng = o; } });
  await p.click('[data-berechnen]'); await p.waitForSelector('.ldm-ot-preis');
  console.log('Preis 13.06. 10:00–18:00:', (await p.innerText('.ldm-ot-summe')).replace(/\s+/g, ' '), '| Konflikt:', await p.locator('.ldm-ot-konflikt').count());
  await p.setViewportSize({ width: 390, height: 900 }); await p.click('[data-tag]').catch(() => {});
  await p.locator('fieldset').nth(1).screenshot({ path: '/tmp/ot-tag-handy.png' });
  console.log('Fehler:', fehler.length ? fehler : 'keine');
  await b.close();
})();
