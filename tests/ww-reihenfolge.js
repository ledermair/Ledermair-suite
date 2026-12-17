const { chromium } = require('playwright');
(async () => { const b = await chromium.launch(); const p = await b.newPage({viewport:{width:1200,height:1000}}); const err=[];
  p.on('pageerror', e => err.push(e.message));
  await p.goto('http://localhost:8080/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  await p.goto('http://localhost:8080/?page_id=40'); await p.waitForTimeout(3000);
  const d = p.locator('[data-f="datum"]').first();
  if (await d.count()) { const tag = await d.evaluate(e => e.tagName); if (tag === 'SELECT') { const v = await d.evaluate(e => [...e.options].map(o=>o.value).filter(Boolean)[0]); await d.selectOption(v); } else { await d.fill('2027-04-12'); await d.dispatchEvent('change'); } await p.waitForTimeout(800); }
  for (let i = 0; i < 3; i++) {
    if (await p.locator('input[name="lwb-anreise"]').count()) break;
    const w = p.locator('button:has-text("Weiter")').first(); if (!(await w.count())) break; await w.click().catch(()=>{}); await p.waitForTimeout(800);
  }
  const html = await p.locator('body').innerText();
  console.log('Anreise-Optionen:', await p.$$eval('input[name="lwb-anreise"]', a => a.map(x => (x.checked ? '[x] ' : '[ ] ') + x.closest('label').querySelector('strong').textContent.trim()).join(' | ')));
  console.log('Unterkunft:', await p.$$eval('input[name="lwb-unterkunft"]', a => a.map(x => (x.checked ? '[x] ' : '[ ] ') + x.closest('label').querySelector('strong').textContent.trim()).join(' | ')));
  if (!(await p.locator('input[name="lwb-anreise"]').count())) console.log(html.slice(0,400));
  await p.screenshot({ path: '/tmp/ww-anreise.png', fullPage: true });
  console.log(err.length ? err.join('\n') : 'keine JS-Fehler'); await b.close(); })();
