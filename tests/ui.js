const { chromium } = require('playwright');
const B = 'http://localhost:8080';
(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1400, height: 1000 } });
  const fehler = [];
  page.on('pageerror', e => fehler.push('JS: ' + e.message));
  page.on('dialog', d => d.accept());
  const pruefe = async (was) => {
    const t = await page.textContent('body');
    if (/Fatal error|Warning:|Notice:|Deprecated:|kritischer Fehler|critical error/i.test(t)) fehler.push(was + ': PHP-Meldung auf der Seite');
    const n = await page.$$eval('.notice-error', a => a.map(x => x.textContent.trim()));
    if (n.length) console.log(was, 'Fehlerhinweis:', n.join(' | '));
  };
  await page.goto(B + '/wp-login.php');
  await page.fill('#user_login', 'admin'); await page.fill('#user_pass', 'admin12345');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);

  for (const s of ['ldm', 'ldm-bustypen', 'ldm-fahrzeuge', 'ldm-kalkulation', 'ldm-einstellungen', 'ldm-import']) {
    await page.goto(B + '/wp-admin/admin.php?page=' + s); await pruefe(s);
  }
  // Import Schritt 1: TE-Reisebus (b3) dem Sofortangebot-Reisebus zuordnen geht erst nach Anlage -> erst SA anlegen, TE überspringen
  await page.goto(B + '/wp-admin/admin.php?page=ldm-import');
  const sel = await page.$$('select[name^="aktion[tirol_erfahren"]');
  for (const s of sel) await s.selectOption('skip');
  const ww = await page.$$('select[name^="aktion[wienwochen"]');
  for (const s of ww) await s.selectOption('skip');
  await Promise.all([page.waitForNavigation(), page.click('form:has(input[value=ldm_import_bustypen]) [type=submit]')]);
  console.log('Import 1:', (await page.textContent('.notice-success')).trim());
  // zweiter Durchgang: TE b3 -> reisebus-50 zuordnen, Rest TE neu
  await page.selectOption('select[name="aktion[tirol_erfahren|b3]"]', 'zu:reisebus-50');
  for (const id of ['b1','b2','b4']) await page.selectOption(`select[name="aktion[tirol_erfahren|${id}]"]`, 'neu');
  await Promise.all([page.waitForNavigation(), page.click('form:has(input[value=ldm_import_bustypen]) [type=submit]')]);
  console.log('Import 2:', (await page.textContent('.notice-success')).trim());
  // Fahrzeuge
  await Promise.all([page.waitForNavigation(), page.click('form:has(input[value=ldm_import_fahrzeuge]) [type=submit]')]);
  console.log('Import FZ:', (await page.textContent('.notice-success')).trim());
  // Sätze
  await page.check('input[name="quelle[]"][value=sofortangebot]'); await page.check('input[name="quelle[]"][value=tirol_erfahren]');
  await Promise.all([page.waitForNavigation(), page.click('form:has(input[value=ldm_import_saetze]) [type=submit]')]);
  console.log('Import Sätze:', (await page.textContent('.notice-success')).trim());
  await pruefe('import');

  // Neuer Bustyp mit Komma-Zahlen
  await page.goto(B + '/wp-admin/admin.php?page=ldm-bustypen&aktion=neu');
  await page.fill('#ldm-name', 'Oldtimer Steyr'); await page.fill('#ldm-sitze', '28');
  await page.fill('#ldm-preis-km', '2,35'); await page.fill('#ldm-preis-stunde', '65'); await page.fill('#ldm-mindestpreis', '1.200,00');
  await page.check('input[name="ausstattung[]"][value=oldtimer]');
  await page.check('input[name="module[]"][value=rb]');
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  await pruefe('bustyp neu');
  console.log('Bustyp neu URL:', page.url().split('?')[1], '| km:', await page.inputValue('#ldm-preis-km'), '| min:', await page.inputValue('#ldm-mindestpreis'), '| maut leer:', JSON.stringify(await page.inputValue('#ldm-maut-km-at')));

  // Fahrzeug bearbeiten: Sitzplan-Editor
  await page.goto(B + '/wp-admin/admin.php?page=ldm-fahrzeuge');
  await page.click('text=Oldtimer Steyr 28');
  await page.selectOption('#ldm-bustyp', 'oldtimer-steyr-28');
  const vorher = await page.textContent('.ldm-sp-info');
  await page.click('.ldm-sp-wz[data-wz=W]');
  await page.click('.ldm-sp-feld[data-r="6"][data-k="0"]');
  await page.click('.ldm-sp-wz[data-wz=R]');
  await page.click('.ldm-sp-feld[data-r="0"][data-k="0"]');
  const nachher = await page.textContent('.ldm-sp-info');
  await page.screenshot({ path: '/home/claude/tests/sitzplan.png', clip: await (await page.$('.ldm-sitzplan')).boundingBox() });
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  await pruefe('fahrzeug speichern');
  console.log('Sitzplan:', vorher, '->', nachher, '| Hinweise:', (await page.$$eval('.notice', a => a.map(x => x.textContent.trim()))).join(' || '));

  // Sätze: Saison hinzufügen, Sondermaut löschen, geprüft
  await page.goto(B + '/wp-admin/admin.php?page=ldm-kalkulation');
  const t = (await page.$$('[data-ldm-zeile-neu]'))[0]; await t.click();
  const zeilen = await page.$$('table[data-ldm-wiederholen] >> nth=0 >> tbody tr');
  const letzte = zeilen[zeilen.length - 1];
  const ins = await letzte.$$('input');
  await ins[0].fill('Weihnachten'); await ins[1].fill('20.12.'); await ins[2].fill('6.1.'); await ins[3].fill('12,5');
  const weg = await page.$$('table[data-ldm-wiederholen] >> nth=1 >> [data-ldm-zeile-weg]'); await weg[0].click();
  await page.fill('textarea[name="zuschlaege[zusatz_feiertage]"]', '24.12.\n31.12.\nquatsch');
  await page.check('input[name=geprueft]');
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  await pruefe('saetze');
  console.log('Sätze gespeichert; Warnung „nicht geprüft“ noch da?', await page.$('text=Kalkulationssätze noch nicht geprüft') ? 'ja' : 'nein');

  await page.goto(B + '/wp-admin/admin.php?page=ldm-einstellungen');
  await page.fill('#ldm-iban', 'at61 1904 3002 3457 3201'); await page.fill('#ldm-agb-url', 'https://www.ledermair-reisen.at/agb');
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  console.log('IBAN:', await page.inputValue('#ldm-iban'));
  await page.goto(B + '/wp-admin/admin.php?page=ldm'); await pruefe('übersicht');
  await page.screenshot({ path: '/home/claude/tests/uebersicht.png', fullPage: true });
  console.log('JS/PHP-Fehler:', fehler.length ? fehler : 'keine');
  await browser.close();
})();
