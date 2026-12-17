/* ---------- Anmeldung, Registrierung, Passwort, Konto ---------- */
function authShell(title, inner, sub = "") {
  return `<section class="authbox panel stack"><span class="label eyebrow">${isSchool() ? "Tirol erFAHREN · Ledermair Reisen" : "Ledermair Ausflugsziele"}</span><h1>${esc(title)}</h1>${sub ? `<p class="muted">${sub}</p>` : ""}${inner}</section>`;
}
function afterLogin(j, target) {
  S.user = j.user; S.mine = null; renderNav(); loadPartners();
  const t = target || S.afterLogin || (can("partner.own") && !isSchool() ? "#partner" : isSchool() ? "#touren" : "#ausflugsziele");
  S.afterLogin = null; if (location.hash === t) route(); else location.hash = t;
}
function renderLogin() {
  if (S.user) { location.hash = "#konto"; return; }
  app.innerHTML = authShell("Anmelden", `<form id="lf" class="stack" novalidate>
      <label class="fld">E-Mail<input id="l-email" type="email" autocomplete="username" required></label>
      <label class="fld">Passwort<input id="l-pass" type="password" autocomplete="current-password" required></label>
      <div id="l-msg"></div>
      <button class="btn" type="submit">Anmelden</button>
      <div class="row small" style="justify-content:space-between"><a href="#passwort-vergessen">Passwort vergessen?</a><a href="#registrieren">Noch kein Konto? Registrieren</a></div>
    </form>`);
  $("#lf").addEventListener("submit", async e => { e.preventDefault(); const m = $("#l-msg");
    try { afterLogin(await API.post("auth/login", { email: $("#l-email").value.trim(), password: $("#l-pass").value })); }
    catch (err) { m.innerHTML = note("err", err.message); } });
  $("#l-email").focus();
}
function renderRegister(pre) {
  if (S.user) { location.hash = "#konto"; return; }
  const roles = S.cfg.registrable || [];
  const def = pre || (roles[0]?.slug ?? "");
  app.innerHTML = authShell("Konto anlegen", `<form id="rf" class="stack" novalidate>
      <fieldset class="plain"><legend class="label">Ich bin …</legend><div class="row">${roles.map(r => `<label class="check choice"><input type="radio" name="rrole" value="${esc(r.slug)}" ${r.slug === def ? "checked" : ""}> ${esc(r.slug === "kunde" ? (isSchool() ? "Lehrperson / Schule" : "Kunde (Verein, Firma, Gruppe)") : r.slug === "ausflugsziel" ? "Ausflugsziel / Partner" : r.name)}</label>`).join("")}</div></fieldset>
      <div class="formgrid" style="grid-template-columns:1fr 1fr">
        <label class="fld">Name *<input id="g-name" autocomplete="name" required></label>
        <label class="fld">${isSchool() ? "Schule" : "Verein / Firma"}<input id="g-org" autocomplete="organization"></label>
        <label class="fld">E-Mail *<input id="g-email" type="email" autocomplete="email" required></label>
        <label class="fld">Telefon<input id="g-phone" type="tel" autocomplete="tel"></label>
        <label class="fld">Passwort * <span class="hint">mind. 8 Zeichen</span><input id="g-pass" type="password" autocomplete="new-password" required></label>
        <label class="fld">Passwort wiederholen *<input id="g-pass2" type="password" autocomplete="new-password" required></label>
      </div>
      <div id="g-msg"></div>
      <button class="btn cta" type="submit">Konto anlegen</button>
      <p class="small"><a href="#login">Ich habe schon ein Konto</a></p>
    </form>`);
  $("#rf").addEventListener("submit", async e => { e.preventDefault(); const m = $("#g-msg");
    if ($("#g-pass").value !== $("#g-pass2").value) { m.innerHTML = note("err", "Die Passwörter stimmen nicht überein."); return; }
    try { afterLogin(await API.post("auth/register", { role: $('input[name="rrole"]:checked')?.value, name: $("#g-name").value, org: $("#g-org").value, email: $("#g-email").value, phone: $("#g-phone").value, password: $("#g-pass").value })); }
    catch (err) { m.innerHTML = note("err", err.message); } });
}
function renderForgot() {
  app.innerHTML = authShell("Passwort vergessen", `<form id="ff" class="stack" novalidate>
      <label class="fld">E-Mail-Adresse Ihres Kontos<input id="f-email" type="email" autocomplete="email" required></label>
      <div id="fo-msg"></div>
      <button class="btn" type="submit">Link zum Zurücksetzen senden</button>
      <p class="small"><a href="#login">Zurück zur Anmeldung</a></p></form>`, "Wir senden Ihnen einen Link, mit dem Sie ein neues Passwort festlegen.");
  $("#ff").addEventListener("submit", async e => { e.preventDefault(); const m = $("#fo-msg");
    try { await API.post("auth/forgot", { email: $("#f-email").value.trim() }); m.innerHTML = note("ok", "Wenn es ein Konto mit dieser Adresse gibt, ist eine E-Mail unterwegs. Bitte auch den Spam-Ordner prüfen. Der Link gilt 1 Stunde."); }
    catch (err) { m.innerHTML = note("err", err.message); } });
}
function renderReset(token) {
  app.innerHTML = authShell("Neues Passwort festlegen", `<form id="pf" class="stack" novalidate>
      <label class="fld">Neues Passwort <span class="hint">mind. 8 Zeichen</span><input id="p1" type="password" autocomplete="new-password" required></label>
      <label class="fld">Passwort wiederholen<input id="p2" type="password" autocomplete="new-password" required></label>
      <div id="p-msg"></div><button class="btn" type="submit">Passwort speichern</button></form>`);
  $("#pf").addEventListener("submit", async e => { e.preventDefault(); const m = $("#p-msg");
    if ($("#p1").value !== $("#p2").value) { m.innerHTML = note("err", "Die Passwörter stimmen nicht überein."); return; }
    try { const j = await API.post("auth/reset", { token, password: $("#p1").value }); { const u = new URL(location.href); u.searchParams.delete("reset"); history.replaceState(null, "", u.pathname + u.search); } toast("Passwort gespeichert. Sie sind angemeldet."); afterLogin(j, "#konto"); }
    catch (err) { m.innerHTML = note("err", err.message); } });
}
async function renderAccount() {
  if (!S.user) { S.afterLogin = "#konto"; location.hash = "#login"; return; }
  const u = S.user;
  app.innerHTML = `<div class="row" style="justify-content:space-between;align-items:end"><div><span class="label eyebrow">Mein Konto</span><h1>${esc(u.name || u.email)}</h1><p class="muted">${esc(u.role)} · ${esc(u.email)}</p></div>
    <div class="row">${can("partner.own") ? `<a class="btn ghost" href="#partner">Meine Ausflugsziele</a>` : ""}${can("backend") ? `<a class="btn" href="${CFG.adminUrl ? esc(CFG.adminUrl) + "?page=lma-angebote" : "#backend"}">Zum Backend</a>` : ""}</div></div>
    ${can("inquiries.own") ? `<section class="stack" style="margin-top:24px"><h2>Meine Anfragen</h2><div id="my-inq"><div class="note">Wird geladen …</div></div></section>` : ""}
    <form id="acc" class="stack" style="margin-top:24px" novalidate><fieldset><legend>Profil</legend>
      <div class="formgrid"><label class="fld">Name<input id="a-name" value="${esc(u.name)}"></label><label class="fld">Verein / Firma<input id="a-org" value="${esc(u.org)}"></label><label class="fld">Telefon<input id="a-phone" value="${esc(u.phone)}"></label></div>
      <details><summary>Passwort ändern</summary><div class="formgrid" style="margin-top:10px"><label class="fld">Aktuelles Passwort<input id="a-old" type="password" autocomplete="current-password"></label><label class="fld">Neues Passwort<input id="a-new" type="password" autocomplete="new-password"></label></div></details>
      <div class="row"><button class="btn" type="submit">Speichern</button><span id="a-msg"></span></div></fieldset></form>`;
  $("#acc").addEventListener("submit", async e => { e.preventDefault(); const m = $("#a-msg");
    try { const j = await API.post("auth/profile", { name: $("#a-name").value, org: $("#a-org").value, phone: $("#a-phone").value, oldPassword: $("#a-old").value, newPassword: $("#a-new").value });
      S.user = j.user; renderNav(); m.innerHTML = `<span class="chip ok">Gespeichert</span>`; $("#a-old").value = ""; $("#a-new").value = ""; }
    catch (err) { m.innerHTML = `<span class="chip red">${esc(err.message)}</span>`; } });
  if (can("inquiries.own")) {
    try { const j = await API.get("inquiries"); const el = $("#my-inq"); if (!el) return;
      el.innerHTML = j.inquiries.length ? `<div class="list">${j.inquiries.map(a => `<div class="item"><div class="grow"><b>${esc(a.partnerName)}</b> <span class="chip ${a.status === "gebucht" ? "ok" : ""}">${esc(a.statusLabel)}</span>
        <div class="small muted num">${esc(a.nr)} · ${esc(fmtDate(a.date) || "Datum offen")} · ${a.total != null ? "ca. " + eur(a.total) : ""}</div></div>
        <details><summary>Zusammenfassung</summary><pre class="summary">${esc(a.summary)}</pre></details></div>`).join("")}</div>`
        : `<p class="muted">Noch keine Anfragen. ${isSchool() ? `<a href="#touren">Tour suchen</a>` : `<a href="#ausflugsziele">Ausflugsziel suchen</a>`}</p>`;
    } catch (e) { const el = $("#my-inq"); if (el) el.innerHTML = note("err", e.message); }
  }
}
