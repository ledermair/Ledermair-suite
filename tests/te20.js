const { chromium } = require('playwright');
(async () => {
  const url = process.argv[2];
  const b = await chromium.launch(); const p = await b.newPage(); const err = [];
  p.on('pageerror', e => err.push('JS: ' + e.message));
  await p.goto(url); await p.waitForSelector('#s-start', { timeout: 40000 });
  await p.fill('#s-start', process.argv[3] || 'Schwaz'); await p.waitForTimeout(800);
  const opt = p.locator('.ac-list li').first(); await opt.click();
  await p.waitForTimeout(2500);
  const preise = await p.locator('#sgrid .card .price').allInnerTexts();
  console.log('Karten:', preise.length, '| erste:', preise[0].replace(/\s+/g, ' '));
  await p.screenshot({ path: '/tmp/te-grid.png', fullPage: false });
  await p.locator('#sgrid .card').first().click(); await p.waitForTimeout(3000);
  const bill = await p.locator('#sbill').innerText();
  console.log('Rechnung:\n' + bill);
  await p.screenshot({ path: '/tmp/te-detail.png', fullPage: true });
  console.log(err.length ? err.join('\n') : 'keine JS-Fehler');
  await b.close();
})();
