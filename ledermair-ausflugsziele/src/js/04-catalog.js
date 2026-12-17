/* ---------- Katalog ---------- */
const approvedPartners = (kind = S.kind || "ziel") => S.partners.filter(p => p.status === "approved" && (p.kind === "incentive" || p.kind === "tour" ? p.kind : "ziel") === kind);
async function loadPartners() {
  try { const j = await API.get("partners"); S.partners = j.partners.map(flat); S.loaded = true; }
  catch (e) { S.loadErr = e.message; S.loaded = true; }
}
// Ab 4.0 rechnet der Server die Richtpreise (Core-Kalkulation, Luftlinien-Schätzung für die Übersicht); Preise der Busse bleiben intern
const pricesKey = () => S.q.geo && S.q.pax > 0 ? JSON.stringify([S.q.geo.lat, S.q.geo.lng, S.q.pax, S.q.date, S.kind || "ziel"]) : "";
const loadPrices = debounce(async () => {
  const key = pricesKey(); if (!key || key === S.pricesKey) return;
  S.pricesKey = key; S.prices = null; renderGrid();
  let res = {};
  try { res = (await API.post("preise", { geo: S.q.geo, pax: S.q.pax, date: S.q.date, kind: S.kind || "ziel" })).preise || {}; } catch (e) {}
  if (S.pricesKey === key) { S.prices = res; renderGrid(); }
}, 400);

function renderCatalog(kind = "ziel") {
  const q = S.q, inc = kind === "incentive";
  if (S.kind !== kind) { S.kind = kind; q.cat = ""; S.pricesKey = ""; S.prices = null; }
  app.innerHTML = `
  <section class="intro">
    ${inc ? `<div><span class="label eyebrow">Firmen-Incentives in Tirol &amp; Umgebung</span>
      <h1>Teamevent wählen.<br>Den Bus rechnen wir dazu.</h1>
      <p>Teambuilding, Kulinarik, Wein, Technik, Feiern und Tagungen – mit Busfahrt ab Ihrem Firmenstandort. Startort und Teilnehmerzahl eingeben, Richtpreis sehen, unverbindlich anfragen.</p></div>`
    : `<div><span class="label eyebrow">Gruppenausflüge in Tirol</span>
      <h1>Ausflugsziel wählen.<br>Den Bus rechnen wir dazu.</h1>
      <p>Startort und Gruppengröße eingeben: Sie sehen sofort den Richtpreis pro Person inklusive Busfahrt und Eintritt. Danach mit einem Klick unverbindlich anfragen.</p></div>`}
    <form class="qbar" id="qbar">
      <label class="fld q-start">Startort<input id="q-start" placeholder="Ort oder Adresse, z. B. Rinn" value="${esc(q.text)}"></label>
      <label class="fld">Personen<input id="q-pax" type="number" min="1" max="400" value="${esc(q.pax)}"></label>
      <label class="fld">Datum<input id="q-date" type="date" value="${esc(q.date)}"></label>
    </form>
  </section>
  ${S.loadErr ? note("err", S.loadErr) : ""}
  <div class="filters" id="filters">
    <button type="button" data-cat="" aria-pressed="${!q.cat}">Alle</button>
    ${(inc ? Object.entries(INC_THEMES) : CATS.map(c => [c, c])).map(([k, l]) => `<button type="button" data-cat="${esc(k)}" aria-pressed="${q.cat === k}">${esc(l)}</button>`).join("")}
    <input id="q-text" type="search" placeholder="Suchen …" value="${esc(q.search)}" aria-label="${inc ? "Incentives" : "Ausflugsziele"} durchsuchen">
  </div>
  <div class="sortbar">
    <div class="seg" id="q-land" role="group" aria-label="Land">${[["", "Alle Länder"], ["AT", "Österreich"], ["DE", "Deutschland"], ["IT", "Italien"]].map(([v, l]) => `<button type="button" data-land="${v}" aria-pressed="${q.land === v}">${l}</button>`).join("")}</div>
    <label class="sortsel">Sortieren <select id="q-sort">${[["", "Empfehlung"], ["preis", "Preis p. P. (günstigste zuerst)"], ["entf", "Entfernung (nächste zuerst)"], ["land", "Land (AT, DE, IT)"], ["name", "Name A–Z"]].map(([v, l]) => `<option value="${v}"${q.sort === v ? " selected" : ""}>${l}</option>`).join("")}</select></label>
  </div>
  <div id="grid"></div>`;
  $("#qbar").addEventListener("submit", e => e.preventDefault());
  geoInput($("#q-start"), { mode: "town", onPick: (g, typing) => { S.q.geo = g; S.q.text = $("#q-start").value; if (!typing || g) saveQ(); renderGrid(); } });
  $("#q-pax").addEventListener("input", e => { S.q.pax = Math.max(0, parseInt(e.target.value) || 0); saveQ(); renderGrid(); });
  ["input", "change"].forEach(ev => $("#q-date").addEventListener(ev, e => { if (S.q.date === e.target.value) return; S.q.date = e.target.value; renderGrid(); }));
  $("#q-text").addEventListener("input", e => { S.q.search = e.target.value; renderGrid(); });
  $("#filters").addEventListener("click", e => { const b = e.target.closest("button[data-cat]"); if (!b) return; S.q.cat = b.dataset.cat;
    $$("#filters button").forEach(x => x.setAttribute("aria-pressed", x.dataset.cat === S.q.cat)); renderGrid(); });
  $("#q-land").addEventListener("click", e => { const b = e.target.closest("button[data-land]"); if (!b) return; S.q.land = b.dataset.land;
    $$("#q-land button").forEach(x => x.setAttribute("aria-pressed", x.dataset.land === S.q.land)); renderGrid(); });
  $("#q-sort").addEventListener("change", e => { S.q.sort = e.target.value; renderGrid(); });
  renderGrid();
}
const LAND_ORDER = { AT: 0, DE: 1, IT: 2 };
// Straßen-km vom Startort zum Ziel: OpenRouteService-Matrix, sonst Luftlinie × Umwegfaktor
function distKm(p) {
  if (!S.q.geo || p.lat == null) return null;
  const km = S.prices?.[p.id]?.km; if (km != null) return km;
  return hav(S.q.geo, { lat: p.lat, lng: p.lng }) * 1.3;
}
function renderGrid() {
  const g = $("#grid"); if (!g) return;
  if (!S.loaded) { g.innerHTML = `<div class="note">Ausflugsziele werden geladen …</div>`; return; }
  if (pricesKey() !== S.pricesKey) { if (!pricesKey()) { S.pricesKey = ""; S.prices = null; } else loadPrices(); }
  const t = S.q.search.trim().toLowerCase();
  const inc = S.kind === "incentive";
  const list = approvedPartners().filter(p => !S.q.cat || (inc ? (p.themes || []).includes(S.q.cat) : p.cat === S.q.cat))
    .filter(p => !S.q.land || (p.land || "AT") === S.q.land)
    .filter(p => !t || [p.name, p.town, p.short, p.cat, ...(p.themes || []).map(k => INC_THEMES[k])].join(" ").toLowerCase().includes(t));
  if (!list.length) {
    const any = approvedPartners().length;
    g.innerHTML = `<div class="empty"><h2>${any ? "Keine Treffer" : inc ? "Noch keine Firmen-Incentives freigeschaltet" : "Noch keine Ausflugsziele freigeschaltet"}</h2>
      <p>${any ? "Filter oder Suchbegriff ändern." : "Sobald Anbieter sich als Partner eintragen und von Ledermair freigegeben sind, erscheinen sie hier mit Richtpreis."}</p>
      ${any ? "" : `<a class="btn cta" href="#partner">Als Ausflugsziel eintragen →</a>`}</div>`;
    return;
  }
  const rows = list.map(p => { const c = S.prices?.[p.id]; return { p, c: c && c.total != null ? c : null, km: distKm(p) }; });
  const last = v => v == null || !isFinite(v) ? Infinity : v, byName = (a, b) => a.p.name.localeCompare(b.p.name, "de");
  const srt = S.q.sort;
  if (srt === "preis") rows.sort((a, b) => last(a.c?.perPerson) - last(b.c?.perPerson) || byName(a, b));
  else if (srt === "entf") rows.sort((a, b) => last(a.km) - last(b.km) || byName(a, b));
  else if (srt === "land") rows.sort((a, b) => (LAND_ORDER[a.p.land || "AT"] ?? 9) - (LAND_ORDER[b.p.land || "AT"] ?? 9) || byName(a, b));
  else if (srt === "name") rows.sort(byName);
  const hint = (srt === "preis" || srt === "entf") && !S.q.geo ? `<div class="note" style="margin-bottom:12px">Für die Sortierung nach ${srt === "preis" ? "Preis" : "Entfernung"} bitte oben einen Startort wählen.</div>` : "";
  g.innerHTML = hint + `<div class="grid">${rows.map(({ p, c, km }) => {
    const oi = openInfo(p, S.q.date);
    return `<a class="card" href="#ziel-${p.id}">
      <div class="img" style='${cssUrl(p.photos[0])}'>${aiBadge(p.photoInfo[0])}${p.photoInfo[0] && (p.photoInfo[0].by || p.photoInfo[0].lic) ? `<span class="credit">${creditHtml(p.photoInfo[0], true)}</span>` : ""}${p.logo ? `<div class="logo" style='${cssUrl(p.logo)}'></div>` : ""}</div>
      <div class="body">
        <span class="label">${esc(inc ? (p.themes || []).map(k => INC_THEMES[k]).join(" · ") || "Firmen-Incentive" : p.cat || "Ausflugsziel")} · ${esc(p.town || "")}${p.land && p.land !== "AT" ? ` (${esc(p.land)})` : ""}</span>
        <h3>${esc(p.name)}</h3>
        ${p.short ? `<p class="muted small">${esc(p.short)}</p>` : ""}
        <div class="meta">
          ${inc ? `${p.minGroup || p.maxGroup ? `<span class="chip">${p.minGroup && p.maxGroup ? `${esc(p.minGroup)}–${esc(p.maxGroup)}` : p.maxGroup ? `bis ${esc(p.maxGroup)}` : `ab ${esc(p.minGroup)}`} Pers.</span>` : ""}${p.setting ? `<span class="chip">${esc(SETTINGS[p.setting])}</span>` : ""}`
            : `${p.busParking ? `<span class="chip">Busparkplatz</span>` : ""}<span class="chip">${p.hours?.mode === "saisonal" ? "Saisonal" : "Ganzjährig"}</span>`}
          ${p.stay ? `<span class="chip">ca. ${esc(dec(p.stay))} h</span>` : ""}
          ${km != null ? `<span class="chip">ca. ${Math.round(km)} km</span>` : ""}
          ${oi ? (oi.open ? `<span class="chip ok">am ${esc(new Date(S.q.date + "T12:00").toLocaleDateString("de-AT", { day: "2-digit", month: "2-digit" }))} geöffnet</span>` : `<span class="chip warn">geschlossen (${esc(oi.why)})</span>`) : ""}
        </div>
        <div class="price">${c ? `<span class="small muted">${c.pax} Pers. · ${c.n > 1 ? c.n + " × " : ""}${esc(c.bus)}<br>gesamt ca. ${eur(c.total)}${c.entryOpen ? `<br>zzgl. ${inc ? "Programm" : "Eintritt"} auf Anfrage` : ""}</span><span><b class="num">ca. ${eur(c.perPerson)}</b><span class="small muted"> p. P.</span></span>`
          : `<span class="small muted">${!S.q.geo ? (S.q.text ? "Startort aus der Liste wählen" : "Startort eingeben für den Richtpreis") : !(S.q.pax > 0) ? "Personenzahl angeben" : !S.prices ? "Richtpreis wird berechnet …" : "Richtpreis auf Anfrage"}</span><span class="small" style="color:var(--red);font-weight:600">Details →</span>`}</div>
      </div></a>`;
  }).join("")}</div>`;
}
