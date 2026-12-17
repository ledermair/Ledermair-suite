const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 900, height: 1300 } });
  await p.goto('http://localhost:8080/?page_id=57');
  await p.click('.ldm-ot-fahrzeug:has-text("Steyr")'); await p.waitForSelector('.ldm-ot-kal-tag');
  for (let i = 0; i < 24 && !(await p.locator('[data-tag="2027-06-12"]').count()); i++) { await p.click('.ldm-ot-kal-nav >> nth=1'); await p.waitForTimeout(250); }
  await p.click('[data-tag="2027-06-12"]');
  await p.click('.ldm-ot-slot[data-slot="420"]'); await p.click('.ldm-ot-slot[data-slot="1260"]');
  console.log('07:00 → 21:00:', await p.innerText('[data-auswahl]'));
  await p.click('.ldm-ot-slot[data-slot="1260"]'); await p.click('.ldm-ot-slot[data-slot="1410"]');
  console.log(await p.innerText('[data-auswahl]'));
  await p.locator('fieldset').nth(1).screenshot({ path: '/tmp/ot-tag.png' });
  await p.setViewportSize({ width: 390, height: 900 });
  await p.locator('fieldset').nth(1).screenshot({ path: '/tmp/ot-tag-handy.png' });
  await b.close();
})();
