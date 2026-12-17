/* ---------- Navigation & Start ---------- */
// Kleine Kontoleiste statt Reitern: Welcher Bereich (Ausflugsziele, Incentives, Tirol erFAHREN) gezeigt wird, steuert die
// WordPress-Seite über ihren Shortcode; das Backend liegt im WordPress-Admin.
function renderNav() {
  const nav = $("#nav"); if (!nav) return;
  const u = S.user, h = location.hash || "#" + START_VIEW(), home = "#" + START_VIEW();
  const onHome = h === home || (isSchool() ? h === "#touren" : ["#ausflugsziele", "#incentives"].includes(h));
  const items = [];
  if (!CFG.kopfzeile) { // ab 4.4.0 ohne Kopfzeile: kein Anmelden/Backend, nur „zurück“ und – wenn angemeldet – das eigene Konto
    if (!onHome) items.push(`<a class="back" href="${home}">← ${CFG.start === "incentives" ? "Alle Firmen-Incentives" : "Alle Ausflugsziele"}</a>`);
    if (u && !u.wp) items.push(`<a href="#konto" ${h === "#konto" ? 'aria-current="page"' : ""}>Mein Konto</a>`, `<button type="button" class="navbtn" id="logout">Abmelden</button>`);
    nav.innerHTML = items.join("");
    $("#logout")?.addEventListener("click", async () => { try { await API.post("auth/logout"); } catch (e) {} S.user = null; S.mine = null; S.form = null; toast("Sie sind abgemeldet.");
      try { const c = await API.get("config"); S.user = c.user; } catch (e) {} renderNav(); if (location.hash === home) route(); else location.hash = home; });
    return;
  }
  if (!onHome) items.push(`<a class="back" href="${home}">← ${isSchool() ? "Alle Touren" : CFG.start === "incentives" ? "Alle Firmen-Incentives" : "Alle Ausflugsziele"}</a>`);
  if (!isSchool() && !u?.wp) items.push(`<a href="#partner" ${h === "#partner" ? 'aria-current="page"' : ""}>${can("partner.own") ? "Meine Ausflugsziele" : "Partner werden"}</a>`);
  if (can("backend") && CFG.adminUrl) items.push(`<a href="${esc(CFG.adminUrl)}?page=lma-angebote">Backend</a>`);
  if (u && !u.wp) items.push(`<a href="#konto" ${h === "#konto" ? 'aria-current="page"' : ""}>${esc(u.name ? u.name.split(" ")[0] : "Mein Konto")}</a>`, `<button type="button" class="navbtn" id="logout">Abmelden</button>`);
  else if (!u) items.push(`<a href="#login" ${["#login", "#passwort-vergessen"].includes(h) || h.startsWith("#registrieren") ? 'aria-current="page"' : ""}>Anmelden</a>`);
  nav.innerHTML = items.join("");
  $("#logout")?.addEventListener("click", async () => { try { await API.post("auth/logout"); } catch (e) {} S.user = null; S.mine = null; S.form = null; toast("Sie sind abgemeldet.");
    try { const c = await API.get("config"); S.user = c.user; } catch (e) {} renderNav(); if (location.hash === home) route(); else location.hash = home; });
}
const START_VIEW = () => isSchool() ? "touren" : CFG.start === "incentives" ? "incentives" : "ausflugsziele";
let lastView = "";
const APP_VIEWS = ["ziel", "ausflugsziele", "incentives", "partner", "login", "registrieren", "passwort-vergessen", "konto", "backend"];
function route() {
  if (CFG.admin) { // WordPress-Admin: nur das Backend
    if (!location.hash.startsWith("#backend")) { location.replace("#backend-" + (CFG.tab || "ausflugsziele")); return; }
    const t = location.hash.slice(9) || CFG.tab;
    if (S.bTabPrev && S.bTabPrev !== location.hash) { S.bEdit = null; S.form = null; S.uEdit = null; S.rEdit = null; S.tdraft = null; }
    S.bTabPrev = location.hash; lastView = "backend"; return renderBackend(t);
  }
  const START = CFG.start === "incentives" ? "incentives" : "ausflugsziele";
  let h = location.hash.slice(1) || (isSchool() ? "touren" : START);
  let view = h.startsWith("tour-") ? "tour" : h.startsWith("ziel-") ? "ziel" : h.startsWith("backend") ? "backend" : h.startsWith("registrieren") ? "registrieren" : h;
  // Unbekannter Hash (z. B. Sprungmarke „#content“ des WordPress-Themes): ignorieren bzw. beim Start die Übersicht zeigen
  if (!isSchool() && !APP_VIEWS.includes(view) && !new URLSearchParams(location.search).get("reset")) { if (lastView) return; h = view = START; }
  if (view !== lastView) { if (view === "partner") { S.pedit = null; S.form = null; S.mine = null; } if (view === "backend") { S.bEdit = null; S.form = null; } toTop(); }
  if (lastView === "backend" && view !== "backend") { S.tdraft = null; S.uEdit = null; S.rEdit = null; }
  lastView = view; renderNav();
  const reset = new URLSearchParams(location.search).get("reset");
  if (reset) return renderReset(reset);
  if (isSchool() && !["tour", "touren", "login", "registrieren", "passwort-vergessen", "konto", "backend"].includes(view)) { location.replace("#touren"); return; }
  switch (view) {
    case "tour": case "touren": location.replace("#ausflugsziele"); return; // Tirol erFAHREN: eigenes Plugin
    case "ziel": return openDetail(parseInt(h.slice(5)) || 0);
    case "partner": return renderPartner();
    case "login": return renderLogin();
    case "registrieren": return renderRegister(h === "registrieren-ausflugsziel" ? "ausflugsziel" : h === "registrieren-kunde" ? "kunde" : null);
    case "passwort-vergessen": return renderForgot();
    case "konto": return renderAccount();
    case "backend": if (CFG.adminUrl) { app.innerHTML = `<section class="authbox panel stack"><h1>Backend</h1><p>Das Backend finden Sie jetzt im WordPress-Admin unter „Ledermair Ausflüge“ – Anmeldung mit Ihrem WordPress-Konto.</p><a class="btn cta" href="${esc(CFG.adminUrl)}?page=lma-angebote">Zum WordPress-Admin</a></section>`; return; }
    { /* eigenständige Installation */ if (S.bTabPrev && S.bTabPrev !== h) { S.bEdit = null; S.form = null; S.uEdit = null; S.rEdit = null; } S.bTabPrev = h; return renderBackend(h.slice(8)); }
    case "incentives": S.detail = null; return renderCatalog("incentive");
    default: S.detail = null; return renderCatalog("ziel");
  }
}
window.addEventListener("hashchange", route);

(async function init() {
  try {
    const c = await API.get("config");
    S.cfg = c; S.user = c.user; S.tarif = normalizeTarif(c.tarif);
  } catch (e) {
    app.innerHTML = `<h1>Die Seite ist gerade nicht erreichbar</h1>${note("err", e.message)}`; return;
  }
  renderNav(); route();
  await loadPartners();
  if (["ausflugsziele", "incentives"].includes(lastView)) { renderGrid(); }
})();
