const { chromium } = require('playwright');
(async () => { const b = await chromium.launch(); const p = await b.newPage({viewport:{width:1300,height:1000}}); const err=[];
  p.on('pageerror', e => { if (!/wp is not defined|moment is not defined/.test(e.message)) err.push(e.message); });
  await p.goto('http://localhost:8080/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  for (const s of ['lte-touren','lte-anfragen','lte-wko','lte-tarife','lte-benutzer','lte-rollen','lte-einstellungen','tirol-erfahren']) {
    const r = await p.goto('http://localhost:8080/wp-admin/admin.php?page='+s); await p.waitForTimeout(1800);
    const t = await p.evaluate(() => (document.querySelector('#lte-app #app') || document.querySelector('#wpbody-content .wrap') || document.body).innerText.replace(/\s+/g,' ').slice(0,140));
    console.log(r.status(), s, '|', t);
  }
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=lte-touren'); await p.waitForTimeout(1500);
  const neu = p.locator('#lte-app button:has-text("Neue Tour"), #lte-app a:has-text("Neue Tour")').first();
  console.log('Knopf „Neue Tour“:', await neu.count());
  if (await neu.count()) { await neu.click(); await p.waitForTimeout(800); console.log('Formular:', (await p.locator('#lte-app #app').innerText()).replace(/\s+/g,' ').slice(0,160)); }
  console.log('Reiter:', await p.$$eval('.ldm-modul-nav a', a=>a.map(x=>x.textContent.trim()).join(' · ')));
  await p.screenshot({path:'/tmp/te-admin.png'});
  console.log(err.length ? err.join('\n') : 'keine JS-Fehler'); await b.close(); })();
