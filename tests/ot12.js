const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1000, height: 1300 } });
  const fehler = []; p.on('pageerror', e => { if (!/wp is not defined|moment is not defined/.test(e.message)) fehler.push('JS: ' + e.message); });
  await p.goto('http://localhost:8080/wp-login.php');
  await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  const bt = 'http://localhost:8080/wp-admin/admin.php?page=ldm-bustypen&aktion=bearbeiten&bustyp=oldtimer-steyr-28';
  await p.goto(bt); await p.fill('[name=saison_von]', '15.04.'); await p.fill('[name=saison_bis]', '31.10.'); await p.click('#submit'); await p.waitForLoadState('networkidle');
  console.log('Core gespeichert:', await p.inputValue('[name=saison_von]'), await p.inputValue('[name=saison_bis]'), '|', (await p.locator('.notice').allInnerTexts()).join(' / ').replace(/\s+/g, ' ').slice(0, 120));
  await p.fill('[name=saison_von]', '31.02.'); await p.click('#submit'); await p.waitForLoadState('networkidle');
  console.log('Falsches Datum:', (await p.locator('.notice-error').allInnerTexts()).join(' ').replace(/\s+/g, ' '));
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=ldm-bustypen');
  console.log('Liste:', (await p.locator('tr:has-text("oldtimer-steyr-28")').innerText()).replace(/\s+/g, ' '));
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=ldm-oldtimer-einstellungen');
  console.log('OT-Übersicht:', (await p.locator('table.widefat tbody').innerText()).replace(/\s+/g, ' '));
  // Website
  await p.goto('http://localhost:8080/?page_id=57');
  await p.click('.ldm-ot-fahrzeug:has-text("Steyr")'); await p.waitForSelector('.ldm-ot-kal-tag');
  console.log('Karte:', (await p.locator('.ldm-ot-fahrzeug').first().innerText()).replace(/\s+/g, ' '));
  console.log('Hinweis:', await p.innerText('[data-saison-hinweis]'));
  console.log('Startmonat:', await p.innerText('.ldm-ot-kal-kopf b'), '| wählbar:', await p.locator('.ldm-ot-kal-tag:not([disabled])').count(), '| außer Saison:', await p.locator('.ist-ausser-saison').count());
  await p.screenshot({ path: '/tmp/ot-saison.png', clip: { x: 0, y: 250, width: 1000, height: 800 } });
  // Oktober/November-Grenze
  for (let i = 0; i < 12 && (await p.innerText('.ldm-ot-kal-kopf b')) !== 'Oktober 2027'; i++) { await p.click('.ldm-ot-kal-nav >> nth=1'); await p.waitForTimeout(300); }
  console.log('31.10.:', await p.isEnabled('[data-tag="2027-10-31"]'), '| Okt wählbar:', await p.locator('.ldm-ot-kal-tag:not([disabled])').count());
  await p.click('.ldm-ot-kal-nav >> nth=1'); await p.waitForTimeout(400);
  console.log('November:', await p.locator('.ldm-ot-kal-tag:not([disabled])').count(), 'wählbar, Label 1.11.:', await p.getAttribute('[data-tag="2027-11-01"]', 'aria-label'));
  // Chrysler ganzjährig
  await p.click('.ldm-ot-fahrzeug:has-text("Chrysler")'); await p.waitForTimeout(600);
  console.log('Chrysler November wählbar:', await p.locator('.ldm-ot-kal-tag:not([disabled])').count(), '| Hinweis versteckt:', await p.isHidden('[data-saison-hinweis]'));
  // Server lehnt Termin außerhalb ab
  const r = await p.evaluate(async () => { const c = JSON.parse(document.querySelector('[data-ldm-ot]').dataset.ldmOt); const u = c.api + (c.api.includes('?') ? '' : '') + 'preis';
    const res = await fetch(u, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ bustyp: 'oldtimer-steyr-28', datum: '2027-11-20', beginn: '10:00', ende: '16:00', personen: 10, abholort: { label: 'Schwaz', lat: 47.35, lng: 11.71 }, ziel: { label: 'Kramsach', lat: 47.443, lng: 11.876 } }) });
    return res.status + ' ' + JSON.stringify((await res.json()).fehler); });
  console.log('Server Steyr 20.11.:', r);
  console.log('Fehler:', fehler.length ? fehler : 'keine');
  await b.close();
})();
