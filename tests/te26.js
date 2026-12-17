const { chromium } = require('playwright');
const fs = require('fs');
(async () => {
  const url = 'http://localhost:8080/?page_id=38';
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1200, height: 900 } }); const err = []; const fehler = [];
  p.on('pageerror', e => err.push('JS: ' + e.message));
  const ok = (c, t) => { console.log((c ? '✔ ' : '✘ ') + t); if (!c) fehler.push(t); };
  await p.goto(url); await p.waitForSelector('#s-start', { timeout: 40000 });
  await p.fill('#s-start', 'Schwaz'); await p.waitForTimeout(800);
  await p.locator('.ac-list li').first().click(); await p.waitForTimeout(2500);
  await p.locator('#sgrid .card').first().click(); await p.waitForTimeout(3000);
  const foot = await p.locator('footer.foot').innerText().catch(() => '');
  ok(/05242/.test(foot), 'Fußzeile mit Telefon aus Core: ' + foot.slice(0, 70));
  const info = await p.locator('.lte-unverbindlich').innerText();
  ok(/noch keine Buchung/.test(info), 'Hinweis oben: ' + info.slice(0, 60));
  ok((await p.locator('#r-send').innerText()).includes('Unverbindlich anfragen'), 'Knopf');
  ok(await p.locator('details.lte-storno').count() === 1, 'Stornobedingungen aufklappbar');
  await p.locator('details.lte-storno summary').click();
  const st = await p.locator('details.lte-storno').innerText(); ok(/Mietbus mit Kapitän/.test(st), 'Storno: ' + st.replace(/\s+/g, ' ').slice(0, 120));
  const dsl = p.locator('label:has(#r-ds) a[data-ldm-recht="datenschutz"]'); ok(await dsl.count() === 1, 'Datenschutz-Link im Häkchen');
  // Felder ausfüllen
  const c = p.locator('#c-place'); await c.click(); await c.type('Jenbach', { delay: 80 }); await p.waitForTimeout(2500);
  const li = p.locator('#c-place ~ .ac-list li, .ac-list:visible li'); console.log('Vorschläge:', await li.count());
  if (await li.count()) await li.first().click();
  await p.fill('#c-schule', 'VS Jenbach'); await p.fill('#c-street', 'Schulstraße 1'); await p.selectOption('#c-stufe', '3');
  await p.fill('#c-sch', '22'); await p.fill('#r-name', 'Lea Lehrerin'); await p.fill('#r-phone', '0664 1234567'); await p.fill('#r-email', 'lea@example.com');
  await p.waitForTimeout(2500);
  await p.click('#r-send'); await p.waitForTimeout(800);
  const m1 = await p.locator('#r-msg').innerText(); ok(/Datenschutz/.test(m1), 'ohne Häkchen abgelehnt: ' + m1);
  // Fenster aus dem Core öffnen und akzeptieren
  await dsl.click(); await p.waitForTimeout(2000);
  const fenster = await p.locator('.ldm-recht').count(); ok(fenster > 0, 'Fenster Datenschutz öffnet');
  const akz = p.locator('.ldm-recht button', { hasText: /Akzeptieren/i });
  if (await akz.count()) { await akz.first().click(); await p.waitForTimeout(500); } else await p.check('#r-ds');
  ok(await p.isChecked('#r-ds'), 'Häkchen gesetzt nach Akzeptieren');
  const vor = fs.readdirSync('/tmp/mails').length;
  await p.click('#r-send'); await p.waitForTimeout(6000);
  const box = await p.locator('#calcbox').innerText(); ok(/Danke/.test(box) && /noch keine Buchung/.test(box), 'Danke-Text: ' + box.split('\n').slice(0, 3).join(' | ').slice(0, 200));
  await p.screenshot({ path: '/tmp/te26-danke.png' });
  const neu = fs.readdirSync('/tmp/mails').sort().slice(vor - fs.readdirSync('/tmp/mails').length);
  for (const f of fs.readdirSync('/tmp/mails').sort().slice(-3)) {
    const m = JSON.parse(fs.readFileSync('/tmp/mails/' + f, 'utf8')); const to = [].concat(m.to).join(',');
    if (to.includes('lea@example.com')) { ok(/unverbindliche Anfrage/.test(m.subject), 'Mail-Betreff: ' + m.subject);
      const t = (m.message || m.body || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
      ok(/noch keine Buchung/.test(t), 'Mail: noch keine Buchung'); ok(/Mietbus mit Kapitän/.test(t), 'Mail: Stornobedingungen'); }
  }
  // Registrierung
  await p.goto(url + '#registrieren'); await p.waitForTimeout(2500);
  ok(await p.locator('#g-ds').count() === 1, 'Registrierung: Datenschutz-Häkchen');
  console.log(err.length ? err.join('\n') : 'keine JS-Fehler'); console.log('Fehler: ' + (fehler.length ? fehler.join('; ') : 'keine'));
  await b.close();
})();
