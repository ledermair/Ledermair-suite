const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1300, height: 1000 } });
  const fehler = []; p.on('pageerror', e => { if (!/wp is not defined|moment is not defined/.test(e.message)) fehler.push('JS: ' + e.message); });
  p.on('dialog', d => d.dismiss());
  await p.goto('http://localhost:8080/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=ledermair-reisebuchung');
  const t = await p.content();
  console.log('Einrichtung:', ['Fatal', 'Warning:', 'Notice:'].filter(x => t.includes(x)).join(',') || 'ok', '| Laden-Knopf:', t.includes('Testdaten laden'), '| Entfernen-Karte:', t.includes('Alte Testdaten'));
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=lmr-reisen-settings'); await p.waitForTimeout(2500);
  const s = await p.content();
  console.log('Einstellungen:', '| Laden-Knopf:', s.includes('data-demo>'), '| Entfernen:', s.includes('data-demox'));
  const r = await p.evaluate(async () => { const me = await (await fetch(LMR.api + 'r=auth/me', { credentials: 'same-origin' })).json(); const res = await fetch(LMR.api + 'r=admin/demo', { method: 'POST', credentials: 'same-origin', headers: { 'X-LMR-CSRF': me.csrf, 'Content-Type': 'application/json' }, body: '{}' }); return res.status + ' ' + (await res.text()).slice(0, 120); });
  console.log('API admin/demo:', r);
  console.log('Fehler:', fehler.length ? fehler : 'keine');
  await b.close();
})();
