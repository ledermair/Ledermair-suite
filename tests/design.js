const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1100, height: 1000 } });
  const fehler = []; p.on('pageerror', e => fehler.push('JS: ' + e.message));
  // Admin kurz besuchen (Update-Schritte, z. B. Wienwochen-Farbe)
  await p.goto('http://localhost:8080/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=ldm');
  await p.goto('http://localhost:8080/wp-login.php?action=logout'); await p.click('a[href*="action=logout"]').catch(()=>{}); await p.context().clearCookies();
  for (const [id, sel, name] of [[56, '.lmq', 'sofortangebot'], [40, '.lwb-app', 'wienwochen'], [39, '#lma-app', 'ausflugsziele'], [38, '#lte-app', 'tirol'], [57, '.ldm-ot', 'oldtimer']]) {
    await p.goto('http://localhost:8080/?page_id=' + id); await p.waitForTimeout(1800);
    const info = await p.evaluate((sel) => { const e = document.querySelector(sel); if (!e) return 'FEHLT'; const cs = getComputedStyle(e); const btn = e.querySelector('button, .btn, .lmq-button, .lwb-btn');
      return { font: cs.fontFamily.split(',')[0], raleway: document.fonts.check('16px Raleway'), marke: !!document.querySelector('link[href*="marke.css"]'), header: !!e.querySelector('header.top'), nav: (e.querySelector('#nav')||{}).className||'', btn: btn ? getComputedStyle(btn).backgroundColor + ' r=' + getComputedStyle(btn).borderRadius : '-' }; }, sel);
    console.log(name, JSON.stringify(info));
    await p.screenshot({ path: '/tmp/d-' + name + '.png', clip: { x: 0, y: 150, width: 1100, height: 850 } });
  }
  // AZ: Detailseite – Zurück-Link
  await p.goto('http://localhost:8080/?page_id=39'); await p.waitForTimeout(1500);
  const first = await p.locator('#app a[href^="#ziel-"]').first().getAttribute('href').catch(() => null);
  if (first) { await p.goto('http://localhost:8080/?page_id=39' + first); await p.waitForTimeout(1500); console.log('AZ Detail-Nav:', await p.innerText('#nav')); }
  console.log('Fehler:', fehler.length ? fehler : 'keine');
  await b.close();
})();
