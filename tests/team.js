const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage();
  await p.goto('http://localhost:8080/wp-login.php'); await p.fill('#user_login','team'); await p.fill('#user_pass','team12345');
  await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
  for (const s of ['ldm','ldm-fahrzeuge','ldm-bustypen','ldm-kalkulation','ldm-einstellungen','ldm-import']) {
    const r = await p.goto('http://localhost:8080/wp-admin/admin.php?page=' + s);
    const t = (await p.textContent('body')).replace(/\s+/g,' ');
    const m = t.match(/.{60}(nicht erlaubt|not allowed|Keine Berechtigung|Sorry).{40}/i); console.log(s, r.status(), m ? m[0] : 'offen'); if(0)console.log(/nicht erlaubt|not allowed|Keine Berechtigung|Sorry/i.test(t) ? 'GESPERRT' : 'offen');
  }
  // direkter POST ohne Recht
  const r = await p.request.post('http://localhost:8080/wp-admin/admin-post.php', { form: { action: 'ldm_saetze_speichern', _wpnonce: 'x' } });
  console.log('POST saetze ohne Recht:', r.status());
  await b.close();
})();
