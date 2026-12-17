const { chromium } = require('playwright');
const B = 'http://localhost:8080';
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1300, height: 1000 } }); const fehler = [];
  p.on('pageerror', e => { if (!/wp is not defined|moment is not defined/.test(e.message)) fehler.push(e.message); });
  await p.goto(B + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
  await p.goto(B + '/wp-admin/admin.php?page=ldm-email&vorlage=rb_buchung'); await p.waitForTimeout(2500);
  console.log('Core: Reiter', await p.$$eval('.wp-editor-tabs button', e => e.map(x => x.textContent)).catch(() => []), '| TinyMCE', await p.evaluate(() => !!(window.tinymce && tinymce.get('ldm-text'))) );
  const ed = await p.evaluate(() => { const e = window.tinymce && tinymce.activeEditor; return e ? { css: e.settings.content_css, body: e.getBody().className, font: getComputedStyle(e.getBody()).fontFamily } : null; });
  console.log('Editor-Einstellungen:', JSON.stringify(ed));
  const ph = await p.$$eval('.ldm-platzhalter [data-p]', e => e.map(x => x.getAttribute('data-p')).filter(x => /bank|iban/.test(x)));
  console.log('Platzhalter-Knöpfe Bank:', ph.join(' '));
  if (await p.$('.wp-editor-tabs .switch-html')) { await p.click('.wp-editor-tabs .switch-html'); await p.waitForTimeout(400); console.log('HTML-Ansicht sichtbar:', await p.isVisible('textarea#ldm-text'), '| Ausschnitt:', (await p.inputValue('textarea#ldm-text')).slice(0, 120).replace(/\n/g, '⏎')); }
  await p.screenshot({ path: 'ed12-core.png' });
  // Reisebuchung-Editor
  await p.goto(B + '/wp-admin/admin.php?page=lmr-reisen#/admin/trip/neu'); await p.waitForSelector('#lmr-ed1 .ed-area');
  await p.click('#lmr-ed1 .ed-area'); await p.keyboard.type('Hallo Welt');
  await p.click('#lmr-ed1 [data-html]'); console.log('RB HTML-Code:', JSON.stringify(await p.inputValue('#lmr-ed1 .ed-code')), '| Buttons gesperrt:', await p.isDisabled('#lmr-ed1 [data-cmd=bold]'));
  await p.fill('#lmr-ed1 .ed-code', '<p style="font-size:30px">Neu <span style="font-family:Comic">Text</span></p>\n<h2>Titel</h2>');
  await p.click('#lmr-ed1 [data-html]'); console.log('RB zurück:', await p.innerHTML('#lmr-ed1 .ed-area'));
  await p.screenshot({ path: 'ed12-rb.png', clip: { x: 0, y: 500, width: 1300, height: 500 } });
  console.log('Fehler:', fehler.length ? fehler : 'keine'); await b.close();
})();
