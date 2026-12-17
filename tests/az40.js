const { chromium } = require('playwright');
(async () => {
  const url = process.argv[2];
  const b = await chromium.launch(); const p = await b.newPage(); const err = [];
  p.on('pageerror', e => { if (!/wp is not defined|moment is not defined/.test(e.message)) err.push('JS: ' + e.message); });
  await p.goto(url); await p.waitForSelector('#q-start', { timeout: 40000 });
  await p.fill('#q-start', 'Innsbruck'); await p.waitForTimeout(900);
  await p.locator('.ac-list li').first().click();
  await p.fill('#q-pax', '40'); await p.fill('#q-date', '2027-05-14'); await p.waitForTimeout(3000);
  const preise = await p.locator('#grid .card .price').allInnerTexts();
  console.log('Karten:', preise.length, '| erste:', preise[0].replace(/\s+/g, ' '));
  await p.selectOption('#q-sort', 'preis'); await p.waitForTimeout(500);
  console.log('günstigste:', (await p.locator('#grid .card h3').first().innerText()));
  await p.locator('#grid .card').first().click(); await p.waitForTimeout(3500);
  console.log('Rechnung:\n' + (await p.locator('#bill').innerText()).split('\n').slice(0, 26).join('\n'));
  const opts = await p.locator('input[name="busopt"]').count();
  if (opts > 1) { await p.locator('input[name="busopt"]').nth(1).check(); await p.waitForTimeout(2500); console.log('Bus gewechselt →', (await p.locator('.busopt.on b').innerText())); }
  await p.fill('#c-code', 'MINUS10'); await p.click('#c-code-ok'); await p.waitForTimeout(2500);
  console.log('Rabattzeile:', (await p.locator('#bill .ln.rabatt').count()) ? await p.locator('#bill .ln.rabatt').innerText() : '(keine)');
  await p.fill('#c-street', 'Hauptplatz 1'); await p.fill('#r-name', 'UI Test'); await p.fill('#r-email', 'ui@example.com'); await p.fill('#r-phone', '0664 7654321');
  await p.click('#r-send'); await p.waitForTimeout(3000);
  console.log('Nach Senden:', (await p.locator('#calcbox h2').first().innerText()));
  await p.screenshot({ path: '/tmp/az-detail.png', fullPage: true });
  console.log(err.length ? err.join('\n') : 'keine JS-Fehler');
  await b.close();
})();
