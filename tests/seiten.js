const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage();
  await p.goto('http://localhost:8080/wp-login.php'); await p.fill('#user_login','admin'); await p.fill('#user_pass','admin12345');
  await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
  for (const s of ['ldm','ldm-bustypen','ldm-fahrzeuge','ldm-kalkulation','ldm-probe','ldm-einstellungen','ldm-import','ldm-fahrzeuge&aktion=bearbeiten&fahrzeug=3','lmr-reisen-buses','ledermair-reisebuchung']) {
    const r = await p.goto('http://localhost:8080/wp-admin/admin.php?page=' + s);
    const t = await p.textContent('body');
    console.log(s, r.status(), /Fatal error|Warning:|Notice:|Deprecated:|critical error/i.test(t) ? 'PHP-MELDUNG' : 'ok');
  }
  // Sätze einmal speichern (Sondermaut-Spalten)
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=ldm-kalkulation');
  await Promise.all([p.waitForNavigation(), p.click('#submit')]);
  console.log('Sätze speichern:', (await p.textContent('.notice-success')).trim());
  await b.close();
})();
