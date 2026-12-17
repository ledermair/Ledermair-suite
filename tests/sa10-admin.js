const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage();
  const fehler = [];
  p.on('pageerror', e => fehler.push('JS: ' + e.message));
  await p.goto('http://localhost:8080/wp-login.php');
  await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await p.click('#wp-submit');
  await p.waitForLoadState('networkidle');
  const pruefe = async (url, name) => {
    const r = await p.goto('http://localhost:8080/wp-admin/' + url);
    const t = await p.content();
    const probleme = ['Fatal error', 'Warning:', 'Notice:', 'Deprecated:', 'Uncaught'].filter(x => t.includes(x));
    console.log((r.status() === 200 && !probleme.length ? 'OK   ' : 'FEHLER ') + name + ' ' + r.status() + ' ' + probleme.join(','));
  };
  for (const tab of ['core', 'prices', 'extras', 'availability', 'inquiry']) await pruefe('admin.php?page=lmq-settings&tab=' + tab, 'Reiter ' + tab);
  await pruefe('admin.php?page=lmq-settings', 'Einstellungen Start');
  // Busliste im Core-Reiter
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=lmq-settings&tab=core');
  console.log('Busse in Tabelle:', await p.locator('table.widefat tbody tr').count());
  await p.screenshot({ path: '/tmp/sa-core-tab.png', fullPage: true });
  // Spanne speichern
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=lmq-settings&tab=prices');
  await p.fill('input[name="lmq_pricing[range][plus]"]', '19');
  await p.click('#submit'); await p.waitForLoadState('networkidle');
  console.log('Gespeichert:', (await p.content()).includes('Einstellungen gespeichert') || (await p.content()).includes('Settings saved'), 'Wert:', await p.inputValue('input[name="lmq_pricing[range][plus]"]'));
  await p.fill('input[name="lmq_pricing[range][plus]"]', '10'); await p.click('#submit'); await p.waitForLoadState('networkidle');
  // Kartenbilder speichern
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=lmq-settings&tab=core');
  await p.locator('form[action="options.php"] #submit').click(); await p.waitForLoadState('networkidle');
  await pruefe('admin.php?page=lmq-settings&tab=core', 'Kartenbilder gespeichert');
  // Probe-Rechner mit Route
  const slug = 'lmq-test';
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=' + slug);
  const t0 = await p.content(); console.log('Probe-Rechner geladen:', t0.includes('Probe-Rechner'));
  await p.fill('input[name="lmq_test[start]"]', 'Schwaz');
  await p.fill('input[name="lmq_test[destination]"]', 'Salzburg');
  await p.fill('input[name="lmq_test[out_date]"]', '2027-03-15');
  await p.fill('input[name="lmq_test[back_date]"]', '2027-03-16');
  await p.click('#submit'); await p.waitForLoadState('networkidle');
  const t = await p.content();
  console.log('Probe mit Route:', t.includes('lmq-range') ? 'Spanne ' + (await p.locator('.lmq-range').first().innerText()) : 'KEINE SPANNE', ['Fatal error','Warning:','Notice:'].filter(x => t.includes(x)).join(','));
  await p.screenshot({ path: '/tmp/sa-probe.png', fullPage: true });
  console.log(fehler.length ? fehler.join('\n') : 'keine JS-Fehler');
  await b.close();
})();
