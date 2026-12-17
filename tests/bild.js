const { chromium } = require('playwright');
const fs = require('fs');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1200, height: 900 } });
  const fehler = []; p.on('pageerror', e => fehler.push(e.message));
  await p.setContent('<html><head></head><body><h1>Test</h1></body></html>');
  await p.addStyleTag({ content: fs.readFileSync('/home/claude/suite/ledermair-suite-core/assets/bildbearbeitung.css', 'utf8') });
  await p.addScriptTag({ content: 'window.LDM_BILDFORMATE=' + JSON.stringify({ bustyp: { schluessel: 'bustyp', label: 'Foto Bustyp', breite: 1600, hoehe: 900, frei: false, verhaeltnis: '16:9', ausgabe: 'jpg', min_breite: 960, hinweis: 'Empfohlen: 1600 × 900 px' }, logo: { schluessel: 'logo', label: 'Logo', breite: 600, hoehe: 300, frei: true, ausgabe: 'auto', min_breite: 0 } }) });
  await p.addScriptTag({ content: fs.readFileSync('/home/claude/suite/ledermair-suite-core/assets/bildbearbeitung.js', 'utf8') });
  // Testbild 3000×2000 erzeugen
  await p.evaluate(async () => {
    const c = document.createElement('canvas'); c.width = 3000; c.height = 2000; const x = c.getContext('2d');
    const g = x.createLinearGradient(0, 0, 3000, 2000); g.addColorStop(0, '#018184'); g.addColorStop(1, '#F28D5F'); x.fillStyle = g; x.fillRect(0, 0, 3000, 2000);
    x.fillStyle = '#fff'; x.font = 'bold 300px sans-serif'; x.fillText('Ledermair', 600, 1100);
    const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', .9)); window.testDatei = new File([blob], 'Bus Foto.JPG', { type: 'image/jpeg' });
    window.erg = LdmBild.bearbeiten(window.testDatei, 'bustyp').then(r => window.res = r ? { name: r.datei, w: r.breite, h: r.hoehe, size: r.blob.size, type: r.blob.type, a: r.ausschnitt } : null);
  });
  await p.waitForSelector('.ldm-bild-rahmen'); await p.waitForTimeout(300);
  console.log('Info start:', await p.innerText('.ldm-bild-info'));
  await p.screenshot({ path: '/tmp/bild-dialog.png' });
  // Ecke unten rechts nach innen ziehen (kleiner), dann Rahmen verschieben
  const se = await p.locator('.ldm-bild-ecke-se').boundingBox();
  await p.mouse.move(se.x + 10, se.y + 10); await p.mouse.down(); await p.mouse.move(se.x - 200, se.y - 200, { steps: 10 }); await p.mouse.up();
  console.log('nach Verkleinern:', await p.innerText('.ldm-bild-info'));
  const r = await p.locator('.ldm-bild-rahmen').boundingBox();
  await p.mouse.move(r.x + r.width / 2, r.y + r.height / 2); await p.mouse.down(); await p.mouse.move(r.x + r.width / 2 + 120, r.y + r.height / 2 + 40, { steps: 8 }); await p.mouse.up();
  await p.keyboard.press('Shift+ArrowLeft'); await p.keyboard.press('Shift+ArrowLeft');
  console.log('nach Verschieben/Tastatur:', await p.innerText('.ldm-bild-info'));
  await p.click('text=Übernehmen'); await p.waitForFunction(() => window.res !== undefined);
  console.log('Ergebnis:', JSON.stringify(await p.evaluate(() => window.res)));
  // Sehr kleiner Ausschnitt → Warnung
  await p.evaluate(() => { window.res = undefined; LdmBild.bearbeiten(window.testDatei, 'bustyp').then(r => window.res = r && { w: r.breite, h: r.hoehe }); });
  await p.waitForSelector('.ldm-bild-regler'); await p.waitForTimeout(300); await p.evaluate(() => { const r = document.querySelector('.ldm-bild-regler'); r.value = '20'; r.dispatchEvent(new Event('input')); });
  console.log('klein:', await p.innerText('.ldm-bild-info'));
  await p.keyboard.press('Escape'); await p.waitForFunction(() => window.res !== undefined);
  console.log('Escape →', await p.evaluate(() => window.res), '| Dialog weg:', !(await p.locator('.ldm-bild-hinter').count()));
  // Freies Format (Logo) + Drehen
  await p.evaluate(() => { window.res = undefined; LdmBild.bearbeiten(window.testDatei, 'logo').then(r => window.res = r && { w: r.breite, h: r.hoehe, t: r.blob.type }); });
  await p.waitForSelector('.ldm-bild-rahmen'); await p.click('text=↻ Drehen'); await p.waitForTimeout(200);
  await p.click('text=Übernehmen'); await p.waitForFunction(() => window.res !== undefined);
  console.log('Logo gedreht:', JSON.stringify(await p.evaluate(() => window.res)));
  // Handy
  await p.setViewportSize({ width: 390, height: 800 });
  await p.evaluate(() => { LdmBild.bearbeiten(window.testDatei, 'bustyp'); });
  await p.waitForSelector('.ldm-bild-rahmen'); await p.waitForTimeout(300); await p.screenshot({ path: '/tmp/bild-handy.png' });
  console.log('Fehler:', fehler.length ? fehler : 'keine');
  await b.close();
})();
