const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1300, height: 1000 } });
  const fehler = []; p.on('pageerror', e => { if (!/wp is not defined/.test(e.message)) fehler.push('JS: ' + e.message); });
  p.on('dialog', d => d.accept());
  await p.goto('http://localhost:8080/wp-login.php');
  await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  for (const pg of ['lmr-reisen-buses', 'lmr-reisen-trips', 'ldm-import']) {
    await p.goto('http://localhost:8080/wp-admin/admin.php?page=' + pg);
    const n = p.locator('.notice-warning', { hasText: 'eigenen Busse' });
    console.log(pg, 'Hinweis:', await n.count(), (await n.count()) ? (await n.innerText()).replace(/\s+/g, ' ').slice(0, 260) : '');
  }
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=lmr-reisen-buses');
  await p.locator('.notice-warning', { hasText: 'eigenen Busse' }).first().screenshot({ path: '/tmp/rb24-hinweis.png' });
  await p.click('text=Jetzt auf Core-Fahrzeuge umstellen'); await p.waitForLoadState('networkidle');
  console.log('Nach Klick:', (await p.locator('.notice').first().innerText()).replace(/\s+/g, ' ').slice(0, 200));
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=lmr-reisen-trips'); await p.waitForTimeout(1500);
  console.log('Hinweis danach:', await p.locator('.notice-warning', { hasText: 'eigenen Busse' }).count(), '| Reiter Busse:', await p.locator('.ldm-modul-reiter a, nav a', { hasText: /^Busse$/ }).count());
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=lmr-reisen-seats'); await p.waitForTimeout(1500);
  console.log('Sitzbelegung:', (await p.locator('#wpbody-content').innerText()).replace(/\s+/g, ' ').slice(0, 200));
  console.log('Fehler:', fehler.length ? fehler : 'keine');
  await b.close();
})();
