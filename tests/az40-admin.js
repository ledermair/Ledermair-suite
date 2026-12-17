const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage(); const err = [];
  p.on('pageerror', e => { if (!/wp is not defined|moment is not defined/.test(e.message)) err.push('JS: ' + e.message); });
  await p.goto('http://localhost:8080/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  for (const pg of ['lma-angebote', 'lma-anfragen', 'lma-tarife', 'lma-rabatte', 'lma-benutzer', 'lma-einstellungen', 'ledermair-ausflugsziele']) {
    const r = await p.goto('http://localhost:8080/wp-admin/admin.php?page=' + pg); await p.waitForTimeout(2500);
    const html = await p.content(); const bad = ['Fatal error', 'Warning:', 'Notice:', 'Deprecated:'].filter(x => html.includes(x));
    const t = (await p.locator('#app, .wrap').first().innerText()).replace(/\s+/g, ' ').slice(0, 150);
    console.log(r.status(), pg, bad.join(','), '→', t);
  }
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=ldm'); 
  console.log('Shortcodes:', (await p.locator('.ldm-shortcodes tbody tr td:first-child code.ldm-sc').allInnerTexts()).join(' '));
  console.log('Module:', (await p.locator('.ldm-tabelle').first().innerText()).replace(/\s+/g, ' '));
  console.log(err.length ? err.join('\n') : 'keine JS-Fehler');
  await b.close();
})();
