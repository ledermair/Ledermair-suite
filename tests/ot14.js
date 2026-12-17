const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1000, height: 1300 } });
  const fehler = []; p.on('pageerror', e => fehler.push('JS: ' + e.message));
  p.on('console', m => { if (m.type() === 'error' && !/favicon|404|422/.test(m.text())) fehler.push('Konsole: ' + m.text()); });
  const URL = 'http://localhost:8080/?page_id=57';
  const fuellen = async (tag, von, bis) => {
    await p.goto(URL);
    await p.click('.ldm-ot-fahrzeug:has-text("Steyr")');
    await p.waitForSelector('.ldm-ot-kal-tag');
    // bis Juni 2027 blättern
    for (let i = 0; i < 24 && !(await p.locator(`[data-tag="${tag}"]`).count()); i++) await p.click('.ldm-ot-kal-nav >> nth=1'), await p.waitForTimeout(250);
    await p.click(`[data-tag="${tag}"]`);
    await p.fill('[name="beginn"]', von); await p.fill('[name="ende"]', bis);
    await p.selectOption('[name="anlass"]', 'Hochzeit'); await p.fill('[name="personen"]', '20');
    const ort = async (sel, l, lat, lng) => p.evaluate(([sel, l, lat, lng]) => { const i = document.querySelector(sel); i.value = l; i.dataset.lat = lat; i.dataset.lng = lng; }, [sel, l, lat, lng]);
    await ort('[name="abholort"]', 'Standesamt Schwaz', 47.3484, 11.7086);
    await p.click('[data-station-plus]');
    await ort('[name="station"]', 'Pfarrkirche Fiecht', 47.356, 11.744);
    await ort('[name="ziel"]', 'Gasthof Post, Kramsach', 47.443, 11.876);
  };
  const tag = '2027-07-' + String(10 + Math.floor(Math.random() * 18)).padStart(2, '0');
  await fuellen(tag, '10:00', '17:00');
  console.log('Hinweis oben:', await p.innerText('.ldm-ot-anfrage-info'));
  await p.click('[data-berechnen]'); await p.waitForSelector('.ldm-ot-preis');
  console.log('Knopf:', await p.innerText('[data-senden]'), '| darunter:', await p.innerText('.ldm-ot-unverbindlich'), '| Storno:', await p.innerText('.ldm-ot-storno summary'));
  await p.click('.ldm-ot-storno summary'); console.log('  ', await p.innerText('.ldm-ot-storno p'));
  console.log('Kalender-Legende:', await p.innerText('.ldm-ot-kalender').then(t => (t.match(/belegt|reserviert/g) || []).join(',')));
  await p.fill('[name="name"]', 'Berta Test'); await p.fill('[name="email"]', 'berta@example.com'); await p.fill('[name="telefon"]', '0664 1234567');
  await p.check('[name="datenschutz"]');
  await p.click('[data-senden]'); await p.waitForSelector('.ldm-ot-danke', { timeout: 20000 });
  console.log('Danke:', await p.innerText('.ldm-ot-danke p'));
  await p.screenshot({ path: '/home/claude/tests/ot14-danke.png' });
  const fs = require('fs'); const mail = to => { const m = fs.readdirSync('/tmp/mails').sort().map(f => JSON.parse(fs.readFileSync('/tmp/mails/' + f))).filter(x => (x.to + '').includes(to)).pop(); return m.subject + ' | ' + m.message.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 1400); };
  console.log('Mail Anfrage:', mail('berta@example.com').replace(/Ihre Angaben.*?Richtpreis \(unverbindlich\)/, '[…] Richtpreis (unverbindlich)').slice(0, 700));
  // Admin: gebucht → Bestätigung, dann abgesagt mit Stornogebühr
  await p.goto('http://localhost:8080/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=ldm-oldtimer'); const link = await p.locator('tr:has-text("Berta Test") a').first().getAttribute('href'); await p.goto(link);
  await p.selectOption('#ot-status', 'gebucht'); await p.check('[name="bestaetigen"]'); await Promise.all([p.waitForNavigation(), p.click('#submit')]);
  console.log('Gebucht:', (await p.innerText('.notice')).trim()); console.log('Mail Bestätigung:', mail('berta@example.com').match(/Stornobedingungen.{0,200}/)[0]);
  console.log('Storno-Zeile:', (await p.innerText('.ldm-ot-storno-zeile')).replace(/\s+/g, ' '));
  await p.selectOption('#ot-status', 'abgesagt'); await Promise.all([p.waitForNavigation(), p.click('#submit')]);
  console.log('Abgesagt:', (await p.locator('.notice').allInnerTexts()).join(' || ')); console.log('Mail Storno:', mail('berta@example.com').replace(/^.*?Guten Tag/, 'Guten Tag').slice(0, 400));
  await b.close(); console.log('Fehler:', fehler.length ? fehler : 'keine'); process.exit(0);
  // zweite Anfrage überschneidend
  await fuellen('2027-06-12', '19:00', '23:00');
  console.log("Tag-Info:", await p.innerText("[data-tag-info]"), "| Tagesansicht reserviert:", await p.locator(".ldm-ot-slot.ist-reserviert").count());
  await p.click('[data-berechnen]'); await p.waitForSelector('.ldm-ot-preis');
  console.log('Konflikt:', await p.locator('.ldm-ot-konflikt').innerText().catch(() => 'KEINER'), '| Kontakt sichtbar:', await p.isVisible('[data-kontakt]'));
  await p.screenshot({ path: '/tmp/ot-kalender.png', clip: { x: 0, y: 300, width: 1000, height: 900 } });
  // Fehlerfall: Personen zu viel
  await p.fill('[name="personen"]', '40'); await p.fill('[name="beginn"]', '06:00'); await p.fill('[name="ende"]', '07:00');
  await p.click('[data-berechnen]'); await p.waitForTimeout(1500);
  console.log('Fehler Personen:', await p.locator('.ldm-ot-fehler:visible').allInnerTexts());
  // Handy
  await p.setViewportSize({ width: 390, height: 900 }); await p.goto(URL); await p.waitForSelector('.ldm-ot-fahrzeug');
  await p.click('.ldm-ot-fahrzeug:has-text("Chrysler")'); await p.waitForSelector('.ldm-ot-kal-tag');
  await p.screenshot({ path: '/tmp/ot-handy.png', fullPage: true });
  console.log('Fehler:', fehler.length ? fehler : 'keine');
  await b.close();
})();
