const { chromium } = require('playwright');
(async () => { const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1300, height: 900 } });
  await p.goto('http://localhost:8080/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=ldm-einstellungen');
  console.log(await p.$$eval('h2', hs => hs.map(h => h.textContent).join(' | ')));
  const t = await p.$$eval('h2', hs => { const h = hs.find(x => x.textContent === 'Zahlungsprotokoll'); let e = h; while (e && e.tagName !== 'TABLE') e = e.nextElementSibling; return e ? [...e.querySelectorAll('tbody tr')].map(r => r.innerText.replace(/\s+/g, ' ')).join(' || ') : 'keine Tabelle'; });
  console.log(t);
  const z = await p.$('h2:has-text("Zahlungen")'); await z.scrollIntoViewIfNeeded(); await p.screenshot({ path: 'zahl13-core.png' }); await b.close(); })();
