const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage(); const err = [];
  p.on('pageerror', e => { if (!/wp is not defined|moment is not defined/.test(e.message)) err.push('JS: ' + e.message); });
  await p.goto('http://localhost:8080/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  for (const tab of ['ausflugsziele', 'anfragen', 'wko', 'tarife', 'benutzer', 'einstellungen']) {
    await p.goto('http://localhost:8080/?page_id=38#backend-' + tab); await p.waitForTimeout(2500);
    const t = await p.locator('#bbody').innerText();
    console.log('Tab', tab, '→', t.replace(/\s+/g, ' ').slice(0, 160));
    if (tab === 'tarife') await p.screenshot({ path: '/tmp/te-tarife.png', fullPage: true });
  }
  // WKO speichern
  await p.goto('http://localhost:8080/?page_id=38#backend-wko'); await p.waitForTimeout(2000);
  await p.click('#wform button[type=submit]'); await p.waitForTimeout(1500);
  console.log('WKO gespeichert:', (await p.locator('#w-msg').innerText()) || '(keine Meldung)');
  // Core Übersicht
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=ldm'); await p.waitForTimeout(1000);
  if (!(await p.locator('#ldm-shortcodes').count())) { await p.goto('http://localhost:8080/wp-admin/admin.php?page=ldm'); }
  const sc = await p.locator('.ldm-shortcodes tbody tr').allInnerTexts();
  console.log('Shortcodes:\n' + sc.map(x => '  ' + x.replace(/\s+/g, ' ').slice(0, 200)).join('\n'));
  await p.screenshot({ path: '/tmp/core-uebersicht.png', fullPage: true });
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=tirol-erfahren'); 
  console.log('TE-Admin:', ['Fatal', 'Warning:', 'Notice:'].filter(x => 0).length, (await p.locator('.wrap h2').allInnerTexts()).join(' | '));
  console.log(err.length ? err.join('\n') : 'keine JS-Fehler');
  await b.close();
})();
