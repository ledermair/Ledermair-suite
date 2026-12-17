const { chromium } = require('playwright');
const B = 'http://localhost:8080';
(async () => {
  const browser = await chromium.launch(); const page = await browser.newPage({ viewport: { width: 1300, height: 1000 } });
  const fehler = []; page.on('pageerror', e => { if (!/wp is not defined|moment|jQuery/.test(e.message)) fehler.push(e.message); }); page.on('dialog', d => d.accept());
  await page.goto(B + '/wp-login.php'); await page.fill('#user_login', 'admin'); await page.fill('#user_pass', 'admin12345');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  // Ohne Schlüssel: Schätzung
  await page.goto(B + '/wp-admin/admin.php?page=ldm-probe');
  await page.fill('#ldm-ziel', 'Salzburg'); await page.fill('#ldm-personen', '45');
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  console.log('Ohne Schlüssel:', (await page.textContent('.notice-warning')).trim().slice(0, 120));
  console.log('  Summe:', (await page.textContent('.ldm-summe')).replace(/\s+/g, ' ').trim());
  // Schlüssel eintragen + testen
  await page.goto(B + '/wp-admin/admin.php?page=ldm-einstellungen');
  await page.fill('#ldm-ors-key', 'TESTKEY'); await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  console.log('Schlüssel-Feld danach leer:', await page.inputValue('#ldm-ors-key') === '', '| Platzhalter:', await page.getAttribute('#ldm-ors-key', 'placeholder'));
  await Promise.all([page.waitForNavigation(), page.click('form:has(input[value=ldm_ors_testen]) button')]);
  console.log('Verbindungstest:', (await page.textContent('.notice-success, .notice-error')).trim());
  // Probe-Rechner mit Adresssuche
  await page.goto(B + '/wp-admin/admin.php?page=ldm-probe');
  const such = await page.$$('[data-ldm-adresse]');
  await (await such[1].$('input')).fill('Salzburg'); await (await such[1].$('button')).click();
  await page.waitForSelector('.ldm-treffer button'); await page.click('.ldm-treffer button');
  console.log('Ziel gewählt:', await page.inputValue('#ldm-ziel'), await page.inputValue('#ldm-ziel-lat'));
  await page.fill('#ldm-zu-datum', await page.inputValue('#ldm-ab-datum').then(d => { const x = new Date(d); x.setDate(x.getDate() + 2); return x.toISOString().slice(0, 10); }));
  await page.fill('#ldm-personen', '60');
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  console.log('Mit Route:', (await page.textContent('p.ldm-klein')).trim());
  console.log('  Einsatz:', (await page.textContent('h2:has-text("Einsatzplanung")')).trim());
  console.log('  Rechenweg:', (await page.$$eval('.ldm-schmal tbody tr', r => r.slice(-9).map(x => x.textContent.replace(/\s+/g, ' ').trim()))).join(' | '));
  console.log('  Summe:', (await page.textContent('.ldm-summe')).replace(/\s+/g, ' ').trim());
  await page.screenshot({ path: '/home/claude/tests/probe.png', fullPage: true });
  // Betriebshof-Suche auf der Kalkulationsseite
  await page.goto(B + '/wp-admin/admin.php?page=ldm-kalkulation');
  const s2 = await page.$('[data-ldm-adresse]'); await (await s2.$('input')).fill('Schwaz'); await (await s2.$('button')).click();
  await page.waitForSelector('.ldm-treffer button'); await page.click('.ldm-treffer button');
  console.log('Betriebshof:', await page.inputValue('#ldm-betriebshof-adresse'), await page.inputValue('#ldm-betriebshof-lat'), await page.inputValue('#ldm-betriebshof-lng'));
  console.log('Fehler:', fehler.length ? fehler : 'keine');
  await browser.close();
})();
