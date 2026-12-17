const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1300, height: 900 } });
  await p.goto('http://localhost:8080/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin12345'); await p.click('#wp-submit'); await p.waitForLoadState('networkidle');
  await p.goto('http://localhost:8080/wp-admin/');
  const top = await p.$$eval('#adminmenu > li > a .wp-menu-name', a => a.map(x => x.textContent.trim()));
  console.log('Hauptmenü:', top.join(' | '));
  const sub = await p.$$eval('#toplevel_page_ldm .wp-submenu a', a => a.map(x => x.textContent.trim() + ' → ' + x.getAttribute('href')));
  console.log('Ledermair:\n  ' + sub.join('\n  '));
  const seiten = ['admin.php?page=lmr-reisen', 'admin.php?page=lmr-reisen-trips', 'admin.php?page=ledermair-reisebuchung', 'admin.php?page=lmq-settings', 'edit.php?post_type=lmq_inquiry', 'admin.php?page=tirol-erfahren', 'admin.php?page=lma-angebote', 'admin.php?page=lma-anfragen', 'admin.php?page=ledermair-ausflugsziele', 'edit.php?post_type=lwb_baustein', 'edit.php?post_type=lwb_anfrage', 'admin.php?page=lwb-settings', 'admin.php?page=lwb-lehrer', 'post-new.php?post_type=lwb_baustein', 'admin.php?page=ldm-email'];
  for (const u of seiten) {
    const r = await p.goto('http://localhost:8080/wp-admin/' + u); await p.waitForTimeout(300);
    const h = await p.content();
    const fehler = ['Fatal error', 'Warning:', 'Notice:', 'nicht erlaubt', 'not allowed', 'Sorry, you are'].filter(x => h.includes(x)).join(',');
    const aktiv = await p.$$eval('#adminmenu li.current > a, #adminmenu li.wp-has-current-submenu > a .wp-menu-name', a => a.map(x => x.textContent.trim()).join('/'));
    const subAktiv = await p.$$eval('#toplevel_page_ldm .wp-submenu li.current a', a => a.map(x => x.textContent.trim()).join('/'));
    const reiter = await p.$$eval('.ldm-modul-nav a', a => a.map(x => (x.classList.contains('aktiv') ? '*' : '') + x.textContent.trim()).join(' · '));
    console.log(r.status(), u, fehler, '| Menü:', aktiv, '>', subAktiv, '| Reiter:', reiter);
  }
  await p.goto('http://localhost:8080/wp-admin/edit.php?post_type=lwb_anfrage'); await p.screenshot({ path: '/tmp/menue-ww.png' });
  await p.goto('http://localhost:8080/wp-admin/admin.php?page=lmr-reisen-trips'); await p.waitForTimeout(1500); await p.screenshot({ path: '/tmp/menue-rb.png' });
  await b.close();
})();
