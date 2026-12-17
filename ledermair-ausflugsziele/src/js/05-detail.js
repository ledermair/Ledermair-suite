/* ---------- Detailseite & Preisrechner ---------- */
function routeKey(g, p) { return g && p ? `${g.lat.toFixed(4)},${g.lng.toFixed(4)}>${p.id}` : ""; }
async function loadRoute(p, fromMap) {
  const g = S.calc?.geo; const k = routeKey(g, p);
  if (!k || !S.cfg.ors || S.routes[k] !== undefined) return;
  S.routes[k] = null; const st = $("#route-state"); if (st) st.textContent = "Route wird berechnet …";
  try { const j = await API.post("route", { from: g, to: { lat: p.lat, lng: p.lng } }); if (j.route) S.routes[k] = j.route; else delete S.routes[k]; }
  catch (e) { delete S.routes[k]; }
  if (S.detail === p.id && !fromMap && S.mapOk) renderDetailMap();
}
async function openDetail(id) {
  let p = S.partners.find(x => x.id === id);
  if (!p) { try { const j = await API.get("partner", { id }); p = flat(j.partner); } catch (e) { app.innerHTML = `<h1>Ausflugsziel nicht gefunden</h1><p style="margin-top:12px"><a href="#ausflugsziele">Zur Übersicht</a></p>`; return; } }
  S.detail = id; S.photoIdx = 0; S.sent = null; S.dp = p; renderNav();
  if (!S.calc || S.calc.pid !== id) {
    const u = can("backend") ? null : S.user; // Team-Konten (Backend) nicht vorausfüllen
    S.calc = { pid: id, geo: S.q.geo, place: S.q.text, street: S.q.geo?.street || "", date: S.q.date, time: "08:00", counts: defaultCounts(p, S.q.pax || 20), hours: p.stay || 3, busId: null, code: "", rabatt: null,
      name: u?.name || "", org: u?.org || "", email: u?.email || "", phone: u?.phone || "", note: "", copy: true };
  }
  renderDetail();
}
function renderDetail() {
  const p = S.dp;
  app.innerHTML = `
  <a class="btn ghost sm" href="${W(p).hash}">← Alle ${W(p).liste}</a>
  <div class="led" style="margin-top:14px"><span class="line">${esc(p.name)}</span>
    <span class="sub">${esc(isInc(p) ? (p.themes || []).map(k => INC_THEMES[k]).join(" · ") || "Firmen-Incentive" : p.cat || "")} · ${esc([p.street, [p.zip, p.town].filter(Boolean).join(" "), LAND[p.land]].filter(Boolean).join(", "))}</span></div>
  <div class="share" id="share"></div>
  <div class="detail"><div class="stack" id="info"></div><aside class="calc" id="calcbox"></aside></div>`;
  renderShare(); renderInfo(); renderCalcBox();
}
const shareUrl = p => location.origin + location.pathname + (p.kind === "tour" ? "#tour-" : "#ziel-") + p.id;
function renderShare() {
  const p = S.dp, el = $("#share"); if (!el) return;
  const url = shareUrl(p), subj = `${W(p).ding}: ${p.name}`;
  const body = `Hallo,\n\nschau dir ${p.kind === "tour" ? "diese Tirol-erFAHREN-Tour an (50 % Förderung durch die WKO)" : isInc(p) ? "dieses Firmen-Incentive an" : "dieses Ausflugsziel an"} – inkl. Busfahrt mit Ledermair Reisen:\n\n${p.name}${p.short ? "\n" + p.short : ""}\n${url}\n`;
  el.innerHTML = `${navigator.share ? `<button type="button" class="btn ghost sm" id="sh-native">Teilen …</button>` : ""}
    <button type="button" class="btn ghost sm" id="sh-copy">Link kopieren</button>
    <a class="btn ghost sm" href="mailto:?subject=${encodeURIComponent(subj)}&body=${encodeURIComponent(body)}">Per E-Mail senden</a>
    <a class="btn ghost sm" href="https://wa.me/?text=${encodeURIComponent(p.name + " – " + url)}" target="_blank" rel="noopener">WhatsApp</a>`;
  $("#sh-native")?.addEventListener("click", () => navigator.share({ title: p.name, text: subj, url }).catch(() => {}));
  $("#sh-copy").addEventListener("click", async () => {
    try { await navigator.clipboard.writeText(url); toast("Link kopiert"); }
    catch (e) { if (!$("#sh-url")) { el.insertAdjacentHTML("beforeend", `<input id="sh-url" readonly value="${esc(url)}" aria-label="Link zum Ausflugsziel">`); } const i = $("#sh-url"); i.focus(); i.select(); toast("Link markiert – mit Strg+C kopieren", "info"); }
  });
}
function renderGallery() {
  const p = S.dp, el = $("#gallery"); if (!el) return;
  const imgs = p.photos || []; if (!imgs.length) { el.innerHTML = ""; return; }
  const i = Math.min(S.photoIdx, imgs.length - 1);
  const m = p.photoInfo?.[i], cr = creditHtml(m);
  el.innerHTML = `<div class="main" role="img" aria-label="Foto ${i + 1} von ${esc(p.name)}${m?.ai ? " (KI-generiert)" : ""}" style='${cssUrl(imgs[i])}'>${aiBadge(m)}</div>${cr ? `<p class="credit-line">${cr}</p>` : ""}
    ${imgs.length > 1 ? `<div class="thumbs">${imgs.map((u, k) => `<button type="button" aria-label="Foto ${k + 1}" aria-pressed="${k === i}" data-k="${k}" style='${cssUrl(u)}'></button>`).join("")}</div>` : ""}`;
  $$(".thumbs button", el).forEach(b => b.addEventListener("click", () => { S.photoIdx = +b.dataset.k; renderGallery(); }));
}
function hoursTable(h) {
  if (!h) return `<p class="muted">Keine Angaben.</p>`;
  if (h.mode === "vereinbarung") return `<p><b>Termin nach Vereinbarung</b></p>${h.note ? `<p class="small muted" style="margin-top:6px">${esc(h.note)}</p>` : ""}`;
  const tbl = days => `<table class="t num"><tbody>${(days || []).map((d, i) => `<tr><th>${DAYS[i]}</th><td>${d.open ? `${esc(d.from || "")} – ${esc(d.to || "")} Uhr` : `<span class="muted">geschlossen</span>`}</td></tr>`).join("")}</tbody></table>`;
  const ss = (h.seasons || []).filter(s => s.from && s.to);
  const body = h.mode === "saisonal" && ss.length ? ss.map(s => `<p style="margin-top:8px"><b>${esc(s.label || "Saison")}:</b> ${fmtMD(s.from)} – ${fmtMD(s.to)}</p>${tbl(s.days?.length === 7 ? s.days : h.days)}`).join("")
    : `<p><b>${h.mode === "saisonal" ? "Saisonal geöffnet" : "Ganzjährig geöffnet"}</b></p>${tbl(h.days)}`;
  return body + (h.note ? `<p class="small muted" style="margin-top:6px">${esc(h.note)}</p>` : "");
}
const priceText = v => v == null ? "auf Anfrage" : v === 0 ? "frei" : eur2(v);
function pricesTable(p) {
  const pr = p.prices || {}, r = tarifeOf(p).map(t => [tarifLabel(t), t.preis]);
  if (pr.groupPrice != null && pr.groupMin) r.push([`Gruppe ab ${pr.groupMin} Pers.`, pr.groupPrice]);
  if (!r.length) return `<p><b>${W(p).eintritt === "Programm" ? "Preis" : "Eintritt"} auf Anfrage</b></p>${pr.priceNote ? `<p class="small muted">${esc(pr.priceNote)}</p>` : ""}`;
  return `<table class="t"><tbody>${r.map(x => `<tr><th>${esc(x[0])}</th><td class="r">${x[1] == null ? `<span class="muted">auf Anfrage</span>` : priceText(x[1])}</td></tr>`).join("")}</tbody></table>
    ${pr.freePer ? `<p class="small muted" style="margin-top:6px">1 Freiplatz je ${esc(pr.freePer)} Personen</p>` : ""}${pr.driverFree ? `<p class="small muted">Buslenker frei</p>` : ""}${pr.priceNote ? `<p class="small muted">${esc(pr.priceNote)}</p>` : ""}`;
}
const extUrl = u => /^https?:\/\//i.test(u) ? u : "https://" + u;
function renderInfo() {
  const p = S.dp, el = $("#info"); if (!el) return;
  el.innerHTML = `<div class="gallery" id="gallery"></div>
    <div class="row" style="align-items:center">${p.logo ? `<div class="logoprev" style='${cssUrl(p.logo)};width:64px;height:64px'></div>` : ""}${p.short ? `<p style="font-size:calc(1.1 * var(--lma-rem, 1rem));font-weight:600" class="grow">${esc(p.short)}</p>` : ""}</div>
    ${p.desc ? `<p style="white-space:pre-line;max-width:68ch">${esc(p.desc)}</p>` : ""}
    ${isInc(p) ? (p.busParking || p.accessible ? `<div class="row" style="gap:6px">${p.busParking ? `<span class="chip ok">Busparkplatz</span>` : ""}${p.accessible ? `<span class="chip">Barrierefrei</span>` : ""}</div>` : "") : `<div class="row" style="gap:6px">${p.busParking ? `<span class="chip ok">Busparkplatz · ${p.parkFee == null ? "Gebühr auf Anfrage" : p.parkFee > 0 ? `Gebühr ${eur2(p.parkFee)}` : "kostenlos"}</span>` : `<span class="chip warn">Kein eigener Busparkplatz</span>`}
      ${p.accessible ? `<span class="chip">Barrierefrei</span>` : ""}${p.maxGroup ? `<span class="chip">Gruppen bis ${esc(p.maxGroup)} Pers.</span>` : ""}${p.stay ? `<span class="chip">Empf. Aufenthalt ${esc(dec(p.stay))} h</span>` : ""}</div>`}
    ${p.busParking && p.parkNote ? `<p class="small muted">Parken: ${esc(p.parkNote)}</p>` : ""}
    ${isInc(p) ? `<div class="row" style="gap:6px">${(p.themes || []).map(k => `<span class="chip">${esc(INC_THEMES[k])}</span>`).join("")}${p.minGroup || p.maxGroup ? `<span class="chip">${p.minGroup && p.maxGroup ? `${esc(p.minGroup)}–${esc(p.maxGroup)}` : p.maxGroup ? `bis ${esc(p.maxGroup)}` : `ab ${esc(p.minGroup)}`} Personen</span>` : ""}${p.setting ? `<span class="chip">${esc(SETTINGS[p.setting])}</span>` : ""}${p.stay ? `<span class="chip">Dauer ca. ${esc(dec(p.stay))} h</span>` : ""}</div>
    ${p.leistungen ? `<div class="panel"><h3 style="margin-bottom:8px">Enthaltene Leistungen</h3><ul class="leist">${p.leistungen.split(/\n+/).filter(x => x.trim()).map(x => `<li>${esc(x.replace(/^[-•*]\s*/, ""))}</li>`).join("")}</ul></div>` : ""}` : ""}
    <div class="facts"><div class="panel"><h3 style="margin-bottom:8px">${isInc(p) ? "Termine" : "Öffnungszeiten"}</h3>${hoursTable(p.hours)}</div><div class="panel"><h3 style="margin-bottom:8px">${isInc(p) ? "Preise" : "Eintritt"}</h3>${pricesTable(p)}</div></div>
    <div class="panel"><h3 style="margin-bottom:8px">Ihre Strecke</h3><div id="dmap"></div></div>
    <div class="row">${p.web ? `<a class="btn ghost sm" href="${esc(extUrl(p.web))}" target="_blank" rel="noopener">Website ↗</a>` : ""}${p.video ? `<a class="btn ghost sm" href="${esc(extUrl(p.video))}" target="_blank" rel="noopener">Video ansehen ↗</a>` : ""}</div>`;
  renderGallery(); renderDetailMap();
}
function renderCalcBox() {
  const el = $("#calcbox"); if (!el) return; const c = S.calc, p = S.dp;
  if (S.sent) {
    const s = S.sent, m = s.mail || {};
    el.innerHTML = `<div class="panel stack"><span class="label">Anfrage ${esc(s.nr)}</span><h2>Danke! Ihre Anfrage ist bei uns.</h2>
      <p>Wir prüfen Verfügbarkeit von Bus und ${isInc(p) ? "Programm" : "Ausflugsziel"} und senden Ihnen ein verbindliches Angebot.
      ${s.copy ? (m.copy?.ok ? ` Eine Kopie haben wir an <b>${esc(c.email)}</b> gesendet.` : ` Die Kopie per E-Mail konnte gerade nicht versendet werden – speichern Sie die Zusammenfassung bitte unten.`) : ""}
      Fragen vorab: <b>05242 66 3 55</b> oder <b>reisen@ledermair.at</b>.</p>
      <pre class="summary" id="sum">${esc(s.summary)}</pre>
      <div class="row"><button type="button" class="btn ghost sm" id="dl">Als Datei speichern</button><button type="button" class="btn ghost sm" id="cp">Kopieren</button><span id="cp-msg" class="small muted"></span></div>
      ${S.user && can("inquiries.own") ? `<a href="#konto" class="small">Alle meine Anfragen ansehen</a>` : ""}
      <a class="btn ghost" href="${W(p).hash}">Weitere ${W(p).liste} ansehen</a></div>`;
    $("#dl").addEventListener("click", () => downloadText(`Ledermair-Anfrage-${s.nr}.txt`, s.summary));
    $("#cp").addEventListener("click", () => copyText(s.summary, $("#cp-msg"), $("#sum")));
    return;
  }
  el.innerHTML = `<div class="panel stack">
    <h2>${isInc(p) ? "Ihr Firmenevent" : "Ihr Ausflug"}</h2>
    <div class="formgrid" style="grid-template-columns:1fr 1fr">
      <span class="label" style="grid-column:1/-1">Abholadresse</span>
      <label class="fld" style="grid-column:1/-1">Ort oder Adresse suchen *<input id="c-place" required value="${esc(c.place)}" placeholder="z. B. Dorfplatz 3, Rinn"><span class="hint">Aus der Liste wählen – damit berechnen wir die Strecke.</span></label>
      <label class="fld" style="grid-column:1/-1">Straße &amp; Hausnummer *<input id="c-street" required autocomplete="address-line1" value="${esc(c.street)}" placeholder="z. B. Dorfplatz 3"></label>
      <label class="fld">Datum<input id="c-date" type="date" value="${esc(c.date)}"></label>
      <label class="fld">Abfahrt<input id="c-time" type="time" value="${esc(c.time)}"></label>
    </div>
    <div><span class="label">Teilnehmer</span><div class="pax pax-t">${(tarifeOf(p).length ? tarifeOf(p) : [{ id: "_", label: "Personen" }]).map(t => `<label class="fld">${esc(tarifLabel(t))}${t.id !== "_" ? ` <span class="hint">${esc(priceText(t.preis))}</span>` : ""}<input data-cnt="${esc(t.id)}" type="number" min="0" value="${esc(c.counts[t.id] || 0)}"></label>`).join("")}</div></div>
    <label class="fld">Aufenthalt vor Ort (Stunden)<input id="c-hours" type="number" min="0.5" max="14" step="0.5" value="${esc(c.hours)}"></label>
    <div class="fld"><label for="c-code">Rabattcode</label><div class="row" style="gap:8px;flex-wrap:nowrap"><input id="c-code" value="${esc(c.code)}" placeholder="falls vorhanden" style="text-transform:uppercase"><button type="button" class="btn ghost sm" id="c-code-ok">Einlösen</button></div><div id="c-code-msg">${c.rabatt ? `<span class="chip ok" style="margin-top:6px">Code ${esc(c.rabatt.code)}: ${esc(rabattText(c.rabatt))}</span>` : ""}</div></div>
    <div id="bill"></div>
  </div>
  <form class="panel stack" id="reqform" novalidate>
    <h3>Unverbindlich anfragen</h3>
    ${S.user ? "" : `<p class="small muted">Mit einem <a href="#registrieren">Kundenkonto</a> sehen Sie später alle Ihre Anfragen. Sie können aber auch ohne Konto anfragen.</p>`}
    <div class="formgrid" style="grid-template-columns:1fr 1fr">
      <label class="fld">Name *<input id="r-name" required autocomplete="name" value="${esc(c.name)}"></label>
      <label class="fld">Verein / Firma<input id="r-org" autocomplete="organization" value="${esc(c.org)}"></label>
      <label class="fld">E-Mail *<input id="r-email" type="email" required autocomplete="email" value="${esc(c.email)}"></label>
      <label class="fld">Telefon *<input id="r-phone" type="tel" required autocomplete="tel" value="${esc(c.phone)}"></label>
      <label class="fld" style="grid-column:1/-1">Anmerkungen<textarea id="r-note" placeholder="z. B. Mittagessen gewünscht, Rollstuhlfahrer, Rückfahrt bis 18 Uhr">${esc(c.note)}</textarea></label>
    </div>
    <label class="check"><input type="checkbox" id="r-copy" ${c.copy ? "checked" : ""}> Kopie der Anfrage an meine E-Mail-Adresse senden</label>
    <p class="small muted">* Pflichtfelder</p>
    <div id="r-msg"></div>
    <button class="btn cta" type="submit" id="r-send">Buchungsanfrage senden →</button>
  </form>`;
  geoInput($("#c-place"), { mode: "address", onPick: (g, typing) => {
    c.geo = g; c.place = $("#c-place").value;
    if (g && !typing) { if (g.street) { c.street = g.street; $("#c-street").value = g.street; } S.q.geo = g; S.q.text = g.label; saveQ(); renderDetailMap(); }
    renderBill();
  } });
  const map = { "c-street": "street", "c-date": "date", "c-time": "time" };
  Object.entries(map).forEach(([k, f]) => ["input", "change"].forEach(ev => $("#" + k).addEventListener(ev, e => {
    if (c[f] === e.target.value) return; c[f] = e.target.value; if (f === "date") { S.q.date = c.date; if (c.code) checkCode(); } e.target.removeAttribute("aria-invalid"); renderBill(); })));
  $$("[data-cnt]", el).forEach(inp => inp.addEventListener("input", () => { c.counts[inp.dataset.cnt] = Math.max(0, parseInt(inp.value) || 0); renderBill(); }));
  $("#c-hours").addEventListener("input", e => { c.hours = num(e.target.value) ?? 0; renderBill(); });
  ["name", "org", "email", "phone", "note"].forEach(f => $("#r-" + f).addEventListener("input", e => { c[f] = e.target.value; e.target.removeAttribute("aria-invalid"); }));
  $("#r-copy").addEventListener("change", e => { c.copy = e.target.checked; });
  $("#c-code-ok").addEventListener("click", checkCode);
  $("#c-code").addEventListener("keydown", e => { if (e.key === "Enter") { e.preventDefault(); checkCode(); } });
  $("#reqform").addEventListener("submit", sendRequest);
  renderBill();
}
const RTYP = { freiKm: "Erste km kostenlos", anfahrt: "Anfahrt kostenlos", prozent: "Prozent auf den Buspreis" };
function rabattText(r) { return r.typ === "freiKm" ? `erste ${dec(r.wert)} km kostenlos` : r.typ === "anfahrt" ? "Anfahrt ab Betriebshof kostenlos" : `${dec(r.wert)} % auf den Buspreis`; }
async function checkCode() {
  const c = S.calc, msg = $("#c-code-msg"); c.code = $("#c-code").value.trim().toUpperCase();
  if (!c.code) { c.rabatt = null; msg.innerHTML = ""; renderBill(); return; }
  try { const j = await API.post("discount/check", { code: c.code, date: c.date });
    if (j.ok) { c.rabatt = j.rabatt; msg.innerHTML = `<span class="chip ok" style="margin-top:6px">Code ${esc(j.rabatt.code)}: ${esc(rabattText(j.rabatt))}</span>`; } }
  catch (e) { c.rabatt = null; msg.innerHTML = `<span class="chip red" style="margin-top:6px">${esc(e.message)}</span>`; }
  renderBill();
}
// Ab 4.0: Richtpreis vom Server (Core-Kalkulation mit Routenplaner); Busauswahl und Preise an anderen Tagen kommen mit
const priceKey = c => JSON.stringify([S.dp?.id, c.geo?.lat, c.geo?.lng, c.counts, c.hours, c.date, c.time, c.busId, c.rabatt?.code || ""]);
S.pcache = S.pcache || {}; S.ppending = S.ppending || {};
const loadPrice = debounce(async () => {
  const c = S.calc, p = S.dp; if (!c || !p || !c.geo) return;
  const k = priceKey(c); if (k in S.pcache || S.ppending[k]) return; S.ppending[k] = 1;
  try { const j = await API.post("preis", { partnerId: p.id, geo: c.geo, counts: c.counts, hours: c.hours, date: c.date, time: c.time, busId: c.busId || "", code: c.rabatt ? c.rabatt.code : "" }); S.pcache[k] = j.preis; }
  catch (e) { S.pcache[k] = { fehler: e.message, tmp: true }; }
  delete S.ppending[k];
  if (S.detail === p.id) renderBill();
}, 300);
function dayStrip(p, c, r) {
  if (!c.date) return null; const d0 = new Date(c.date + "T12:00"); if (isNaN(d0)) return null;
  const today = new Date(); today.setHours(0, 0, 0, 0); const out = [];
  for (let i = -5; i <= 5; i++) { const d = new Date(d0); d.setDate(d0.getDate() + i); const ds = isoDate(d), wd = (d.getDay() + 6) % 7;
    const past = d < today, oi = openInfo(p, ds), closed = oi && !oi.open;
    const rr = i === 0 ? r : (past || closed ? null : r.tage?.[ds]);
    out.push({ ds, wd, cur: i === 0, past, closed: closed && i !== 0, label: d.toLocaleDateString("de-AT", { day: "2-digit", month: "2-digit" }), pp: rr?.perPerson, cheap: rr && i !== 0 && rr.total < r.total - 0.5 }); }
  return out;
}
function renderBill() {
  const el = $("#bill"); if (!el) return; const c = S.calc, p = S.dp, oi = openInfo(p, c.date);
  const send = $("#r-send"); S.lastCalc = null;
  const pax = Object.values(c.counts || {}).reduce((a, n) => a + (+n || 0), 0);
  if (!c.geo || pax < 1) { el.innerHTML = `<div class="note">${!c.geo ? "Abholort aus der Liste wählen, dann erscheint der Richtpreis." : "Bitte mindestens eine Person angeben."}</div>`; if (send) send.disabled = true; return; }
  const k = priceKey(c), r = S.pcache[k];
  if (send) send.disabled = false;
  if (r === undefined) { el.innerHTML = `<div class="note">Richtpreis wird berechnet …</div>`; loadPrice(); return; }
  if (!r || r.fehler) { if (r?.tmp) delete S.pcache[k]; el.innerHTML = note("warn", (r?.fehler || "Der Richtpreis konnte nicht berechnet werden.") + " Sie können trotzdem anfragen – wir rechnen gerne."); return; }
  const warn = [...(r.warnungen || [])];
  if (oi && !oi.open) warn.unshift(`An diesem Tag geschlossen (${oi.why}).`);
  if (p.maxGroup && r.pax > p.maxGroup) warn.push(`${isInc(p) ? "Das Angebot ist" : "Das Ausflugsziel nimmt Gruppen"} bis ${p.maxGroup} Personen${isInc(p) ? " ausgelegt" : ""}. Wir klären eine Aufteilung.`);
  if (isInc(p) && p.minGroup && r.pax < p.minGroup) warn.push(`Das Angebot ist ab ${p.minGroup} Personen buchbar.`);
  const z = r.zeilen || {}, foto = r.bus.fotoUrl, opts = r.optionen || [], strip = dayStrip(p, c, r);
  const LANDN = { AT: "Österreich", DE: "Deutschland", IT: "Italien", CH: "Schweiz", LI: "Liechtenstein" };
  const kl = Object.entries(r.kmLand || {}).filter(([l, v]) => v > 0);
  el.innerHTML = `${oi && oi.open ? `<div class="note ok small">Geöffnet${oi.from ? ` ${esc(oi.from)} – ${esc(oi.to)} Uhr` : ""}</div>` : ""}
   ${warn.map(w => `<div class="note warn small">${esc(w)}</div>`).join("")}
   ${opts.length > 1 ? `<div class="label" style="margin-top:10px">Bus wählen</div><div class="busopts" role="radiogroup" aria-label="Bus wählen">${opts.map(o => { const sel = o.id === r.bus.id, d = o.total - r.total;
      return `<label class="busopt${sel ? " on" : ""}"><input type="radio" name="busopt" value="${esc(o.id)}" ${sel ? "checked" : ""}>
        ${o.fotoUrl ? `<span class="busimg sm" style='${cssUrl(o.fotoUrl)}'></span>` : ""}<span class="grow"><b>${o.n > 1 ? o.n + " × " : ""}${esc(o.name)}</b><span class="small muted" style="display:block">bis ${o.seats} Plätze${o.auto ? " · passend für Ihre Gruppe" : " · mehr Platz & Komfort"}</span></span>
        <span class="num small" style="font-weight:600;white-space:nowrap">${sel ? eur(o.total) : (d >= 0 ? "+ " : "− ") + eur(Math.abs(d))}</span></label>`; }).join("")}</div>`
   : `<div class="busline">${foto ? `<div class="busimg" role="img" aria-label="${esc(r.bus.name)}" style='${cssUrl(foto)}'></div>` : ""}<div><span class="label">Ihr Bus</span><div style="font-weight:700">${esc(r.busText)}</div><div class="small muted">bis ${r.bus.seats} Plätze${r.n > 1 ? " je Bus" : ""}</div></div></div>`}
   <div class="bill" style="margin-top:8px">
    <div class="ln"><span>Strecke gesamt inkl. An- und Abfahrt ab ${esc(S.tarif.depot || "Betriebshof")}</span><span>${r.km} km</span></div>
    ${kl.length > 1 ? `<div class="ln"><span>davon ${kl.map(([l, v]) => `${LANDN[l] || l} ${v} km`).join(" · ")}</span><span></span></div>` : ""}
    <div class="ln"><span>Lenkzeit</span><span>ca. ${dec(r.drive)} h</span></div>
    <div class="ln"><span>Einsatzzeit inkl. ${dec(r.stay)} h Aufenthalt${r.pausen ? ` und Lenkpausen` : ""}</span><span>${dec(Math.round(r.einsatz * 10) / 10)} h</span></div>
    <div class="ln"><span>Busfahrt${r.zuschlagProzent ? ` (inkl. ${dec(r.zuschlagProzent)} % Zuschlag Wochentag/Feiertag/Saison)` : ""}</span><span>${eur(z.busfahrt)}</span></div>
    ${z.nacht > 0 ? `<div class="ln"><span>Nachtzuschlag</span><span>${eur(z.nacht)}</span></div>` : ""}
    ${z.zweiter_fahrer > 0 ? `<div class="ln"><span>Zweite:r Fahrer:in</span><span>${eur(z.zweiter_fahrer)}</span></div>` : ""}
    ${r.rabatt ? `<div class="ln rabatt"><span>Rabatt ${esc(r.rabatt.code)} (${esc(rabattText(r.rabatt))})</span><span>− ${eur(r.rabatt.betrag)}</span></div>` : ""}
    ${z.maut > 0 ? `<div class="ln"><span>Maut</span><span>${eur(z.maut)}</span></div>` : ""}
    ${(r.sondermaut || []).map(x => `<div class="ln"><span>${esc(x.name)}</span><span>${eur(x.betrag)}</span></div>`).join("")}
    ${r.entryLines.map(l => `<div class="ln"><span>${esc(l[0])}</span><span>${l[1] == null ? "auf Anfrage" : eur2(l[1])}</span></div>`).join("")}
    ${r.tarife ? "" : `<div class="ln"><span>${W(p).eintritt}</span><span>auf Anfrage</span></div>`}
    ${r.park ? `<div class="ln"><span>Parkgebühr Bus${r.n > 1 ? ` (${r.n} × ${eur2(p.parkFee)})` : ""}</span><span>${eur2(r.park)}</span></div>` : ""}
    <div class="tot"><span class="label">Richtpreis gesamt${r.entryOpen ? ` (zzgl. ${W(p).eintritt} auf Anfrage)` : ""}</span><b>${eur(r.total)}</b></div>
    <div class="pp"><span>pro Person (${r.pax} Pers.)</span><span>${eur2(r.perPerson)}</span></div>
   </div>
   ${strip ? `<div class="label" style="margin-top:14px">Preis pro Person an anderen Tagen</div>
     <div class="daystrip" id="daystrip">${strip.map(x => `<button type="button" class="day${x.cur ? " cur" : ""}${x.cheap ? " cheap" : ""}" data-day="${x.ds}" ${x.cur || x.past || x.closed ? "disabled" : ""} aria-current="${x.cur ? "date" : "false"}">
       <span>${DAYS_LONG[x.wd]}</span><span class="small">${esc(x.label)}</span><b class="num">${x.pp != null ? eur2(x.pp) : x.closed ? "geschlossen" : "–"}</b></button>`).join("")}</div>`
     : `<p class="small muted" style="margin-top:10px">Datum wählen: dann sehen Sie die Preise 5 Tage davor und danach.</p>`}
   <p class="small muted" style="margin-top:8px"><span id="route-state">${r.routing === "route" ? "Strecke per Routenplanung berechnet." : "Strecke grob über die Luftlinie geschätzt."}</span>
   Buspreise inkl. USt.${kl.length > 1 ? " (anteilig nach Strecke)" : ""}. Unverbindliche Schätzung${r.ohneDatum ? ", ohne Datum ohne Zuschläge für Wochentag, Feiertag und Saison gerechnet" : ""}. Verpflegung ist nicht enthalten.${!p.busParking ? (isInc(p) ? " Busparken klären wir mit dem Anbieter." : " Das Ausflugsziel hat keinen eigenen Busparkplatz, Parkkosten in der Nähe sind möglich.") : p.parkFee == null ? " Die Parkgebühr vor Ort ist nicht bekannt." : ""}</p>`;
  $$('input[name="busopt"]', el).forEach(i => i.addEventListener("change", () => { c.busId = i.value === r.autoId ? null : i.value; renderBill(); }));
  $$("button[data-day]", el).forEach(bt => bt.addEventListener("click", () => { c.date = bt.dataset.day; S.q.date = c.date; const di = $("#c-date"); if (di) di.value = c.date; if (c.code) checkCode(); else renderBill(); }));
  const ds = $("#daystrip", el), cur = ds && $(".day.cur", ds); if (cur) { const a = ds.getBoundingClientRect(), b = cur.getBoundingClientRect(); ds.scrollLeft += (b.left - a.left) - (a.width - b.width) / 2; }
  S.lastCalc = r;
}
async function sendRequest(e) {
  e.preventDefault(); const c = S.calc, msg = $("#r-msg"), btn = $("#r-send"), p = S.dp;
  const bad = [];
  if (!c.geo) bad.push(["c-place", "Abholort aus der Liste"]);
  if (!c.street.trim()) bad.push(["c-street", "Straße & Hausnummer"]);
  if (!c.name.trim()) bad.push(["r-name", "Name"]);
  if (!/^\S+@\S+\.\S+$/.test(c.email.trim())) bad.push(["r-email", "gültige E-Mail-Adresse"]);
  if (c.phone.replace(/\D/g, "").length < 6) bad.push(["r-phone", "Telefonnummer"]);
  $$("#calcbox [aria-invalid]").forEach(x => x.removeAttribute("aria-invalid"));
  if (bad.length) { bad.forEach(b => $("#" + b[0]).setAttribute("aria-invalid", "true")); $("#" + bad[0][0]).focus(); msg.innerHTML = note("err", `Bitte ergänzen: ${bad.map(b => b[1]).join(", ")}.`); return; }
  const r = S.lastCalc; // nur zur Anzeige – der Server rechnet bei Eingang neu
  const calcOut = r ? { bus: r.busText, anzahl: r.n, gesamt: r.total, proPerson: r.perPerson, rabattCode: r.rabatt ? r.rabatt.code : (c.rabatt ? c.rabatt.code : null) } : { rabattCode: c.rabatt ? c.rabatt.code : null };
  const tl = tarifeOf(p).length ? tarifeOf(p) : [{ id: "_", label: "Personen", preis: null }], pax = Object.values(c.counts || {}).reduce((a, n) => a + (+n || 0), 0);
  btn.disabled = true; btn.textContent = "Wird gesendet …";
  try {
    const j = await API.post("inquiry", { partnerId: p.id, customer: { name: c.name, org: c.org, email: c.email, phone: c.phone }, note: c.note, copy: c.copy,
      trip: { place: c.geo.label, street: c.street, zip: c.geo.zip, town: c.geo.town, lat: c.geo.lat, lng: c.geo.lng, date: c.date, time: c.time, pax,
        teilnehmer: tl.filter(t => +c.counts[t.id] > 0).map(t => ({ label: tarifLabel(t), anzahl: +c.counts[t.id], preis: t.preis })), counts: c.counts, entryOpen: r ? r.entryOpen : true, hours: c.hours, busId: c.busId }, calc: calcOut });
    S.sent = { nr: j.nr, summary: j.summary, mail: j.mail, copy: c.copy }; renderCalcBox(); toTop();
  } catch (err) { btn.disabled = false; btn.textContent = "Buchungsanfrage senden →"; msg.innerHTML = note("err", err.message); }
}
