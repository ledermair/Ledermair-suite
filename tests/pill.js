const { chromium } = require('playwright');
(async () => { const b = await chromium.launch(); const p = await b.newPage(); await p.goto('http://localhost:8080/?page_id=36#/reise/23'); await p.waitForSelector('[data-go]');
  console.log(await p.$$eval('.prose .pill', e => e.map(x => x.closest('td').textContent.trim().slice(0, 50)))); await b.close(); })();
