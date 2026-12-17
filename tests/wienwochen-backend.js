const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage(); const err = [];
  p.on('pageerror', e => { if (!/wp is not defined|moment is not defined/.test(e.message)) err.push('JS: ' + e.message); });
  await p.goto('http://localhost:8080/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  for (const u of ['edit.php?post_type=lwb_baustein', 'admin.php?page=lwb-settings', 'edit.php?post_type=lwb_anfrage', 'admin.php?page=ldm']) {
    const r = await p.goto('http://localhost:8080/wp-admin/' + u); const h = await p.content();
    console.log(r.status(), u, ['Fatal error', 'Warning:', 'Notice:', 'Deprecated:'].filter(x => h.includes(x)).join(','));
  }
  console.log('Menü Wienwochen:', (await p.locator('#adminmenu a[href*="lwb_baustein"]').allInnerTexts()).join(' | ').replace(/\s+/g,' '));
  await p.goto('http://localhost:8080/?page_id=40'); await p.waitForTimeout(4000);
  const t = await p.locator('body').innerText();
  console.log('Baukasten:', t.includes('Reisedauer') ? 'Schritt 1 geladen' : t.slice(0, 300).replace(/\s+/g, ' '));
  await p.screenshot({ path: '/tmp/ww-1.png' });
  console.log(err.length ? err.join('\n') : 'keine JS-Fehler');
  await b.close();
})();
