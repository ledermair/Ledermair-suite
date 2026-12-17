const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1300, height: 1000 } });
  // Mediathek und REST simulieren (in der Testumgebung fehlen die Admin-Skripte von WordPress)
  await ctx.addInitScript(() => {
    window.__wp = { media: function (o) { const h = {}; return { on: (n, f) => h[n] = f, open: () => setTimeout(() => h.select && h.select(), 50),
        state: () => ({ get: () => ({ first: () => ({ toJSON: () => ({ id: 5, url: location.origin + '/wp-content/uploads/testbild.jpg', width: 3000, height: 2000, title: 'Testbild' }) }) }) }) }; },
      apiFetch: async (o) => { const f = o.body.get('file'); window.__upload = { path: o.path, name: f.name, size: f.size, type: f.type, title: o.body.get('title') }; return { id: 999, source_url: '/wp-content/uploads/neu.jpg', media_details: {} }; } };
    Object.defineProperty(window, 'wp', { configurable: true, get() { return window.__wpObj || (window.__wpObj = Object.assign({}, window.__wp)); }, set(v) { window.__wpObj = Object.assign(v || {}, window.__wp); } });
  });
  const p = await ctx.newPage();
  const fehler = []; p.on('pageerror', e => { if (!/moment is not defined/.test(e.message)) fehler.push('JS: ' + e.message); });
  await p.goto('http://localhost:8080/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  // 1. Core Bustyp
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=ldm-bustypen&aktion=bearbeiten&bustyp=oldtimer-steyr-28');
  console.log('Core-Hinweis:', await p.locator('[data-format="bustyp"] .ldm-bild-hinweis').innerText());
  await p.click('[data-format="bustyp"] [data-ldm-bild-waehlen]');
  await p.waitForSelector('.ldm-bild-rahmen'); await p.waitForTimeout(300);
  console.log('Dialog:', await p.innerText('#ldm-bild-titel'), '|', await p.innerText('.ldm-bild-info'));
  await p.click('.ldm-bild-knopf.ist-haupt'); await p.waitForTimeout(800);
  console.log('Upload:', JSON.stringify(await p.evaluate(() => window.__upload)), '| Feld:', await p.inputValue('[data-format="bustyp"] input[type=hidden]'));
  // 2. Reisebuchung: Bild der Reise
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=lmr-reisen-new'); await p.waitForSelector('#lmr-if');
  console.log('RB-Hinweis:', (await p.locator('#lmr-if + .hint').innerText()).slice(0, 90));
  await p.setInputFiles('#lmr-if', '/tmp/test.jpg'); await p.waitForSelector('.ldm-bild-rahmen'); await p.waitForTimeout(300);
  console.log('RB-Dialog:', await p.innerText('.ldm-bild-ziel'));
  const resp = p.waitForResponse(r => r.url().includes('admin%2Fupload') || r.url().includes('admin/upload'));
  await p.click('.ldm-bild-knopf.ist-haupt'); const r = await resp; const j = await r.json();
  console.log('RB-Upload:', r.status(), j.file, '| Vorschau:', await p.locator('#lmr-ip img').count());
  const dim = await p.evaluate(async (u) => { const i = new Image(); i.src = u; await i.decode(); return i.naturalWidth + '×' + i.naturalHeight; }, j.url);
  console.log('RB-Bild gespeichert:', dim);
  // Abbrechen → kein Upload
  await p.setInputFiles('#lmr-if', '/tmp/test.jpg'); await p.waitForSelector('.ldm-bild-rahmen'); await p.click('.ldm-bild-knopf:has-text("Abbrechen")');
  console.log('RB nach Abbrechen Dialog weg:', !(await p.locator('.ldm-bild-hinter').count()));
  // 3. Ausflugsziele (Backend, neues Ausflugsziel)
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=lma-angebote'); await p.waitForTimeout(1500);
  const neu = p.locator('button:has-text("Neues"), a:has-text("Neues"), button:has-text("+ Neu")').first();
  if (await neu.count()) { await neu.click(); await p.waitForTimeout(800); }
  if (await p.locator('#photo-in').count()) {
    console.log('AZ-Hinweis:', (await p.locator('#photo-in').evaluate(e => e.closest('fieldset').innerText)).replace(/\s+/g, ' ').slice(0, 260));
    await p.setInputFiles('#photo-in', ['/tmp/test.jpg', '/tmp/test.jpg']); await p.waitForSelector('.ldm-bild-rahmen'); await p.waitForTimeout(300);
    console.log('AZ-Dialog 1:', await p.innerText('#ldm-bild-titel'));
    await p.click('.ldm-bild-knopf.ist-haupt'); await p.waitForTimeout(1500);
    await p.waitForSelector('.ldm-bild-rahmen'); console.log('AZ-Dialog 2:', await p.innerText('#ldm-bild-titel')); await p.click('.ldm-bild-knopf:has-text("Abbrechen")'); await p.waitForTimeout(800);
    console.log('AZ-Fotos:', await p.locator('#slots .slot[style*="background-image"]').count());
    await p.setInputFiles('#logo-in', '/tmp/logo.png'); await p.waitForSelector('.ldm-bild-rahmen'); await p.waitForTimeout(300);
    console.log('AZ-Logo-Dialog:', await p.innerText('.ldm-bild-ziel')); await p.click('.ldm-bild-knopf.ist-haupt'); await p.waitForTimeout(1500);
    console.log('AZ-Logo:', await p.getAttribute('#logoprev', 'style'));
  } else console.log('AZ: Formular nicht gefunden');
  // 4. Wienwochen Baustein
  await p.goto('http://localhost:8080/wp-admin/post-new.php?post_type=lwb_baustein');
  console.log('WW:', (await p.locator('#postimagediv').innerText().catch(() => 'Kasten fehlt')).replace(/\s+/g, ' ').slice(0, 220));
  console.log('Fehler:', fehler.length ? fehler.slice(0, 5) : 'keine');
  await b.close();
})();
