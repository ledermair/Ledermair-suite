const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1300, height: 1000 } });
  const fehler = []; p.on('pageerror', e => { if (!/wp is not defined|moment is not defined/.test(e.message)) fehler.push('JS: ' + e.message); });
  p.on('dialog', d => d.accept());
  await p.goto('http://localhost:8080/wp-login.php');
  await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  const pruefe = async (url, name) => {
    const r = await p.goto('http://localhost:8080/wp-admin/' + url); const t = await p.content();
    const probleme = ['Fatal error', 'Warning:', 'Notice:', 'Deprecated:', 'Uncaught', 'nicht erlaubt'].filter(x => t.includes(x));
    console.log((r.status() === 200 && !probleme.length ? 'OK    ' : 'FEHLER ') + name + ' ' + probleme.join(','));
  };
  await pruefe('admin.php?page=ldm-oldtimer', 'Anfragen');
  console.log('  Zeilen:', (await p.locator('table.widefat tbody tr').allInnerTexts()).map(x => x.replace(/\s+/g, ' ')).join(' || '));
  console.log('  Menü Ledermair › Oldtimer:', await p.locator('#adminmenu a[href*="ldm-oldtimer"]').count(), '| eigenes Hauptmenü sichtbar:', await p.locator('#toplevel_page_ldm-oldtimer:visible').count(), '| Reiter:', (await p.locator('.ldm-modul-reiter a, .ldm-reiter a').allInnerTexts()).join(','));
  await p.click('table.widefat tbody tr a');
  await pruefe(p.url().split('/wp-admin/')[1], 'Detail');
  await p.screenshot({ path: '/tmp/ot-detail.png', fullPage: true });
  await p.selectOption('#ot-status', 'gebucht'); await p.fill('#ot-preis', '1150'); await p.check('[name="bestaetigen"]');
  await p.click('#submit'); await p.waitForLoadState('networkidle');
  console.log('  Speichern:', (await p.locator('.notice').first().innerText()).trim());
  await pruefe('admin.php?page=ldm-oldtimer-kalender&monat=2027-06', 'Kalender');
  console.log('  Einträge:', (await p.locator('.ldm-ot-kal a.e').allInnerTexts()).map(x => x.replace(/\s+/g, ' ')).join(' | '));
  // Sperre
  await p.selectOption('select[name=bustyp]', 'oldtimer-chrysler-4'); await p.fill('input[name=datum]', '2027-06-20');
  await p.fill('input[name=grund]', 'Pickerl'); await p.click('input[value="Sperrzeit eintragen"]'); await p.waitForLoadState('networkidle');
  console.log('  Sperre:', (await p.locator('.notice').first().innerText()).trim(), '|', (await p.locator('.ldm-ot-kal a.e').allInnerTexts()).length, 'Einträge');
  await p.screenshot({ path: '/tmp/ot-kal-admin.png', fullPage: true });
  await pruefe('admin.php?page=ldm-oldtimer-einstellungen', 'Einstellungen');
  await p.click('#submit'); await p.waitForLoadState('networkidle');
  console.log('  Gespeichert:', (await p.locator('.notice').first().innerText()).trim());
  await p.screenshot({ path: '/tmp/ot-einst.png', fullPage: true });
  await pruefe('admin.php?page=ldm-email&modul=Oldtimer', 'E-Mail-Vorlagen');
  console.log('  Vorlagen:', (await p.content()).match(/ot_[a-z_]+/g)?.filter((v, i, a) => a.indexOf(v) === i).join(','));
  await pruefe('admin.php?page=ldm', 'Übersicht');
  console.log('  Modul:', (await p.locator('.ldm-tabelle').first().innerText()).includes('Oldtimer'));
  console.log('Fehler:', fehler.length ? fehler : 'keine');
  await b.close();
})();
