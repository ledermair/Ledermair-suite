const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1000, height: 1300 } });
  const fehler = []; p.on('pageerror', e => fehler.push('JS: ' + e.message));
  p.on('console', m => { if (m.type() === 'error' && !/favicon|404|422/.test(m.text())) fehler.push('Konsole: ' + m.text()); });
  const URL = 'http://localhost:8080/?page_id=57';
  const fuellen = async (tag, von, bis) => {
    await p.goto(URL);
    await p.click('.ldm-ot-fahrzeug:has-text("Steyr")');
    await p.waitForSelector('.ldm-ot-kal-tag');
    // bis Juni 2027 blättern
    for (let i = 0; i < 24 && !(await p.locator(`[data-tag="${tag}"]`).count()); i++) await p.click('.ldm-ot-kal-nav >> nth=1'), await p.waitForTimeout(250);
    await p.click(`[data-tag="${tag}"]`);
    await p.fill('[name="beginn"]', von); await p.fill('[name="ende"]', bis);
    await p.selectOption('[name="anlass"]', 'Hochzeit'); await p.fill('[name="personen"]', '20');
    const ort = async (sel, l, lat, lng) => p.evaluate(([sel, l, lat, lng]) => { const i = document.querySelector(sel); i.value = l; i.dataset.lat = lat; i.dataset.lng = lng; }, [sel, l, lat, lng]);
    await ort('[name="abholort"]', 'Standesamt Schwaz', 47.3484, 11.7086);
    await p.click('[data-station-plus]');
    await ort('[name="station"]', 'Pfarrkirche Fiecht', 47.356, 11.744);
    await ort('[name="ziel"]', 'Gasthof Post, Kramsach', 47.443, 11.876);
  };
  await fuellen('2027-06-12', '10:00', '18:30');
  await p.click('[data-berechnen]'); await p.waitForSelector('.ldm-ot-preis');
  console.log('Preis:', (await p.innerText('[data-ergebnis]')).replace(/\s+/g, ' '));
  await p.screenshot({ path: '/tmp/ot-form.png', fullPage: true });
  await p.fill('[name="name"]', 'Anna Huber'); await p.fill('[name="firma"]', 'Anna & Max');
  await p.fill('[name="email"]', 'anna@example.com'); await p.fill('[name="telefon"]', '0664 1234567');
  await p.check('[name="datenschutz"]');
  await p.click('[data-senden]'); await p.waitForSelector('.ldm-ot-danke', { timeout: 20000 });
  console.log('Danke:', await p.innerText('.ldm-ot-danke p'));
  // zweite Anfrage überschneidend
  await fuellen('2027-06-12', '19:00', '23:00');
  console.log("Tag-Info:", await p.innerText("[data-tag-info]"), "| Tagesansicht reserviert:", await p.locator(".ldm-ot-slot.ist-reserviert").count());
  await p.click('[data-berechnen]'); await p.waitForSelector('.ldm-ot-preis');
  console.log('Konflikt:', await p.locator('.ldm-ot-konflikt').innerText().catch(() => 'KEINER'), '| Kontakt sichtbar:', await p.isVisible('[data-kontakt]'));
  await p.screenshot({ path: '/tmp/ot-kalender.png', clip: { x: 0, y: 300, width: 1000, height: 900 } });
  // Fehlerfall: Personen zu viel
  await p.fill('[name="personen"]', '40'); await p.fill('[name="beginn"]', '06:00'); await p.fill('[name="ende"]', '07:00');
  await p.click('[data-berechnen]'); await p.waitForTimeout(1500);
  console.log('Fehler Personen:', await p.locator('.ldm-ot-fehler:visible').allInnerTexts());
  // Handy
  await p.setViewportSize({ width: 390, height: 900 }); await p.goto(URL); await p.waitForSelector('.ldm-ot-fahrzeug');
  await p.click('.ldm-ot-fahrzeug:has-text("Chrysler")'); await p.waitForSelector('.ldm-ot-kal-tag');
  await p.screenshot({ path: '/tmp/ot-handy.png', fullPage: true });
  console.log('Fehler:', fehler.length ? fehler : 'keine');
  await b.close();
})();
