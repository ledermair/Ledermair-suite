const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 900, height: 1200 } });
  await p.goto('http://localhost:8080/?page_id=57');
  await p.click('.ldm-ot-fahrzeug:has-text("Steyr")'); await p.waitForSelector('.ldm-ot-kal-tag'); await p.waitForTimeout(500);
  await p.locator('fieldset').nth(1).screenshot({ path: '/tmp/ot-saison.png' });
  await b.close();
})();
