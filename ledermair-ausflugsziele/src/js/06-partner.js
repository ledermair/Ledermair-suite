/* Bildbearbeitung (Größe/Ausschnitt) aus dem Core vor dem Hochladen – Formate „az_foto“ und „az_logo“ */
const BILDFORMAT = { foto: "az_foto", logo: "az_logo" };
async function bildBearbeiten(file, art, titel) {
  const k = BILDFORMAT[art];
  if (!window.LdmBild || !LdmBild.formate[k]) return file;
  const r = await LdmBild.bearbeiten(file, k, { titel: titel || (art === "logo" ? "Logo zuschneiden" : "Foto zuschneiden") });
  return r ? r.blob : null;
}
const bildHinweis = (art, alt) => window.LdmBild && LdmBild.formate[BILDFORMAT[art]] ? LdmBild.hinweis(BILDFORMAT[art]) : alt;
/* ---------- Partnerbereich & Formular für Ausflugsziele ---------- */
function blankPartner() {
  return { kind: "ziel", themes: [], minGroup: null, setting: "", leistungen: "", name: "", cat: "", short: "", desc: "", street: "", zip: "", town: "", land: "AT", web: "", video: "", busParking: false, parkFee: null, parkNote: "", accessible: false, maxGroup: null, stay: 3,
    prices: { adult: null, child: null, childAge: "", senior: null, groupMin: null, groupPrice: null, freePer: null, driverFree: false, priceNote: "" },
    hours: { mode: "ganzjaehrig", seasons: [{ label: "Sommer", from: "", to: "" }, { label: "Winter", from: "", to: "" }], days: DAYS.map(() => ({ open: true, from: "09:00", to: "17:00" })), note: "" },
    contact: { person: "", email: "", phone: "" } };
}
function fileOf(url) { return url ? String(url).replace(CFG.uploads, "").replace(/^uploads\//, "") : null; }
function startForm(p, isMgr) {
  const b = blankPartner(), d = p ? { ...b, ...p.data } : b;
  d.prices = { ...b.prices, ...(d.prices || {}) }; d.hours = { ...b.hours, ...(d.hours || {}) }; d.contact = { ...b.contact, ...(d.contact || {}) };
  while ((d.hours.seasons || []).length < 2) d.hours.seasons.push({ label: "", from: "", to: "" });
  S.form = { seasons: (d.hours.seasons || []).filter(x => x.label || x.from || x.to).map(x => ({ label: x.label || "", from: x.from || "", to: x.to || "", days: (x.days && x.days.length === 7 ? x.days : d.hours.days).map(y => ({ ...y })) })), tarife: JSON.parse(JSON.stringify(tarifeOf({ prices: d.prices }))).map(t => ({ ...t, id: t.id || uid6() })), stops: (d.stops || []).map(x => ({ ...x })), id: p?.id || null, isMgr, isNew: !p, name: p?.name || "", status: p?.status || "pending", data: d, lat: p?.lat ?? null, lng: p?.lng ?? null,
    logo: p?.logo ? { file: fileOf(p.logo), url: p.logo } : null, photos: (p?.photoInfo || (p?.photos || []).map(url => ({ url }))).map(x => ({ ...x, file: fileOf(x.url) })), busy: false, msg: "" };
}
async function renderPartner() {
  if (!S.user) {
    app.innerHTML = `<section class="intro" style="align-items:start"><div><span class="label eyebrow">Für Ausflugsziele &amp; Incentive-Anbieter</span><h1>Partner werden</h1>
      <p>Tragen Sie Ihr Ausflugsziel oder Ihr Firmen-Incentive (Teambuilding, Kulinarik, Wein, Location, Tagung …) ein. Wir bieten es Vereinen, Firmen und Gruppen als Komplettpaket mit Bus an: Der Kunde sieht sofort einen Richtpreis inklusive Ihres Eintritts und fragt direkt bei uns an. Für Sie entstehen keine Kosten.</p>
      <div class="row" style="margin-top:18px"><a class="btn cta" href="#registrieren-ausflugsziel">Als Ausflugsziel registrieren →</a><a class="btn ghost" href="#login">Anmelden</a></div></div>
      <div class="panel stack small"><b>So funktioniert's</b><span>1. Konto anlegen und Ausflugsziel eintragen</span><span>2. Ledermair prüft und schaltet frei</span><span>3. Gruppen buchen Ihr Ziel inkl. Busfahrt, wir melden uns bei Ihnen</span></div></section>`;
    return;
  }
  if (!can("partner.own") && !can("partners.manage")) {
    app.innerHTML = `<h1>Partner werden</h1><div class="note" style="margin-top:16px">Sie sind mit einem Kundenkonto angemeldet. Um ein Ausflugsziel einzutragen, legen Sie bitte ein eigenes Konto als Ausflugsziel an oder schreiben Sie an reisen@ledermair.at.</div>`;
    return;
  }
  if (S.pedit !== null) return renderForm(app, { back: S.mine?.length ? "← Meine Ausflugsziele" : null, onBack: () => { S.pedit = null; S.form = null; renderPartner(); }, onSaved: () => { S.mine = null; } });
  if (!S.mine) { app.innerHTML = `<div class="note">Wird geladen …</div>`; try { S.mine = can("partner.own") ? (await API.get("partners", { scope: "mine" })).partners : []; } catch (e) { app.innerHTML = note("err", e.message); return; } }
  if (location.hash !== "#partner") return;
  if (!S.mine.length && can("partner.own")) { S.pedit = 0; startForm(null, false); return renderPartner(); }
  const st = s => s === "approved" ? `<span class="chip ok">freigegeben</span>` : s === "rejected" ? `<span class="chip red">abgelehnt</span>` : `<span class="chip warn">wartet auf Freigabe</span>`;
  app.innerHTML = `<section class="intro" style="align-items:start"><div><span class="label eyebrow">Partnerbereich</span><h1>Meine Ausflugsziele</h1>
      <p>Hier verwalten Sie Ihre Einträge. Sie sehen und bearbeiten nur Ihre eigenen Ausflugsziele.</p></div>
      <div class="row" style="justify-content:flex-end"><button type="button" class="btn cta" id="p-new">+ Neues Ausflugsziel eintragen</button></div></section>
    <div class="list">${S.mine.map(x => { const p = flat(x); return `<div class="item"><div class="logoprev" style='${cssUrl(p.logo || p.photos[0])};width:52px;height:52px'></div>
      <div class="grow"><b>${esc(p.name)}</b> ${st(p.status)}<div class="small muted">${esc(p.cat || "")} · ${esc([p.zip, p.town].filter(Boolean).join(" "))} · aktualisiert ${esc(fmtDate(p.updatedAt))}</div></div>
      <button type="button" class="btn ghost sm" data-pe="${p.id}">Bearbeiten</button></div>`; }).join("")}</div>`;
  $("#p-new").addEventListener("click", () => { S.pedit = 0; startForm(null, false); renderPartner(); toTop(); });
  $$("[data-pe]", app).forEach(b => b.addEventListener("click", () => { const x = S.mine.find(m => m.id === +b.dataset.pe); S.pedit = x.id; startForm(x, false); renderPartner(); toTop(); }));
}
function sel(v, opts) { return opts.map(o => `<option ${o === v ? "selected" : ""}>${esc(o)}</option>`).join(""); }
function renderForm(root, opts) {
  const F = S.form, d = F.data, pr = d.prices, h = d.hours, ct = d.contact;
  const v = x => esc(x ?? "");
  const status = F.isNew ? null : F.status;
  const inc = isInc(d), w = W(d), tour = d.kind === "tour";
  root.innerHTML = `${opts.back ? `<button type="button" class="btn ghost sm" id="f-close" style="margin-bottom:14px">${esc(opts.back)}</button>` : ""}
  ${opts.title ? `<h2 style="margin-bottom:12px">${esc(opts.title)}</h2>` : F.isNew && !F.isMgr ? `<section class="intro" style="align-items:start"><div><span class="label eyebrow">Für Ausflugsziele in Tirol</span><h1>Ausflugsziel eintragen</h1>
    <p>Wir bieten Ihr Ausflugsziel Vereinen, Firmen und Gruppen als Komplettpaket mit Bus an. Der Kunde sieht sofort einen Richtpreis inklusive Ihres Eintritts. Für Sie entstehen keine Kosten.</p></div>
    <div class="panel stack small"><b>So funktioniert's</b><span>1. Formular ausfüllen und einreichen</span><span>2. Ledermair prüft und schaltet frei</span><span>3. Gruppen buchen Ihr Ziel inkl. Busfahrt</span></div></section>` : `<h1 style="margin-bottom:12px">${esc(F.name || "Ausflugsziel")}</h1>`}
  ${status && !F.isMgr ? `<div style="margin-bottom:14px">${status === "approved" ? note("ok", "Freigegeben – Ihr Ausflugsziel ist im Katalog sichtbar. Änderungen werden sofort übernommen.") : status === "rejected" ? note("err", "Nicht freigegeben. Bitte kontaktieren Sie uns unter reisen@ledermair.at.") : note("warn", "Eingereicht – wartet auf Freigabe durch Ledermair.")}</div>` : ""}
  <form id="pform" class="stack" novalidate>
    <fieldset><legend>${w.ding}</legend>
      <div class="row" ${tour ? "hidden" : ""}><b style="margin-right:6px">Art *</b><label class="check"><input type="radio" name="kind" value="ziel" ${inc ? "" : "checked"}> Ausflugsziel</label>
        <label class="check"><input type="radio" name="kind" value="incentive" ${inc ? "checked" : ""}> Firmen-Incentive / Tagung</label></div>
      <div class="formgrid">
        <label class="fld">Name *<input id="f-name" value="${v(F.name)}" required></label>
        ${tour ? `<label class="fld">Tour-Code<input data-f="code" value="${v(d.code)}" placeholder="z. B. SZ-1" maxlength="12"></label>
          <label class="fld">Bezirk *<select data-f="bezirk"><option value="">Bitte wählen</option>${sel(d.bezirk, BEZIRKE)}</select></label>` : ""}
        ${inc || tour ? "" : `<label class="fld">Kategorie *<select data-f="cat"><option value="">Bitte wählen</option>${sel(d.cat, CATS)}</select></label>`}
        ${F.isMgr ? `<label class="fld">Status<select id="f-status">${[["pending", "Wartet auf Freigabe"], ["approved", "Freigegeben"], ["rejected", "Abgelehnt"]].map(([k, l]) => `<option value="${k}" ${F.status === k ? "selected" : ""}>${l}</option>`).join("")}</select></label>` : ""}
      </div>
      <label class="fld">Kurzbeschreibung <span class="hint">Ein Satz für die Übersicht, max. 140 Zeichen</span><input data-f="short" maxlength="140" value="${v(d.short)}"></label>
      <label class="fld">Beschreibung <span class="hint">${inc ? "Ablauf, Ziel für das Team, was die Gruppe erlebt" : "Was erwartet eine Gruppe? Führungen, Highlights, Gastronomie"}</span><textarea data-f="desc" rows="5">${v(d.desc)}</textarea></label>
      ${inc ? `<div><b>Themen *</b> <span class="small muted">– mehrere möglich</span></div>
      <div class="row" style="gap:6px 14px">${Object.entries(INC_THEMES).map(([k, l]) => `<label class="check"><input type="checkbox" data-theme="${k}" ${(d.themes || []).includes(k) ? "checked" : ""}> ${esc(l)}</label>`).join("")}</div>
      <label class="fld">Enthaltene Leistungen <span class="hint">z. B. Guide, Ausrüstung, Verkostung, Raummiete, Technik – eine Zeile je Leistung</span><textarea data-f="leistungen" rows="3">${v(d.leistungen)}</textarea></label>` : ""}
      ${tour ? `<div><b>Stationen *</b> <span class="small muted">– in Reihenfolge der Fahrt; die Route läuft Schule → Stationen → Schule</span></div>
      <div id="stops" class="stack" style="gap:6px"></div>
      <div class="formgrid">
        <label class="fld">Dauer laut WKO (h, ab Innsbruck)<input data-f="dauer" type="number" min="1" step="0.5" value="${v(d.dauer)}"></label>
        <label class="fld">Aufenthalt vor Ort (h) * <span class="hint">Zeit ohne Fahrt – für die Busstunden</span><input data-f="stay" type="number" min="0.5" step="0.25" value="${v(d.stay)}"></label>
        <label class="fld">Guide-Leistung<select data-f="guide">${Object.entries(GUIDE_LABEL).map(([k, l]) => `<option value="${k}" ${(d.guide || "halb") === k ? "selected" : ""}>${l}</option>`).join("")}</select></label>
        <label class="fld">Parkgebühr Bus € <span class="hint">wird gefördert</span><input data-f="parkFee" type="number" step="0.5" min="0" value="${v(d.parkFee)}"></label>
      </div>
      <label class="fld">Zusatzkosten (nicht gefördert)<input data-f="zusatz" value="${v(d.zusatz)}" placeholder="z. B. Eintritt Museum"></label>` : `<div class="formgrid">
        <label class="fld">${inc ? "Dauer (h)" : "Empfohlene Aufenthaltsdauer (h)"}<input data-f="stay" type="number" min="0.5" step="0.5" value="${v(d.stay)}"></label>
        ${inc ? `<label class="fld">Min. Gruppengröße<input data-f="minGroup" type="number" min="1" value="${v(d.minGroup)}"></label>` : ""}
        <label class="fld">Max. Gruppengröße<input data-f="maxGroup" type="number" min="1" value="${v(d.maxGroup)}"></label>
        ${inc ? `<label class="fld">Ort der Aktivität<select data-f="setting"><option value="">–</option>${Object.entries(SETTINGS).map(([k, l]) => `<option value="${k}" ${d.setting === k ? "selected" : ""}>${l}</option>`).join("")}</select></label>` : ""}
      </div>
      <div class="row"><label class="check"><input type="checkbox" data-f="busParking" ${d.busParking ? "checked" : ""}> Busparkplatz vorhanden</label>
        <label class="check"><input type="checkbox" data-f="accessible" ${d.accessible ? "checked" : ""}> Barrierefrei</label></div>
      <div class="formgrid" id="parkfields" ${d.busParking ? "" : "hidden"}>
        <label class="fld">Parkgebühr pro Bus €<input data-f="parkFee" type="number" step="0.5" min="0" value="${v(d.parkFee)}"><span class="hint">0 = kostenlos, leer = unbekannt</span></label>
        <label class="fld">Hinweis zum Parken<input data-f="parkNote" value="${v(d.parkNote)}" placeholder="z. B. Tagesticket, Zahlung vor Ort"></label>
      </div>`}
    </fieldset>
    ${tour ? "" : `<fieldset><legend>Adresse &amp; Lage</legend>
      <label class="fld">Adresse suchen *<input id="f-addr" placeholder="Straße, Hausnummer, Ort" value="${v([d.street, [d.zip, d.town].filter(Boolean).join(" ")].filter(Boolean).join(", "))}"><span class="hint">Vorschlag auswählen – Straße, PLZ, Ort, Land und Standort werden übernommen.</span></label>
      <div class="formgrid">
        <label class="fld">Straße &amp; Nr.<input data-f="street" value="${v(d.street)}"></label>
        <label class="fld">PLZ<input data-f="zip" maxlength="5" inputmode="numeric" value="${v(d.zip)}"></label>
        <label class="fld">Ort *<input data-f="town" value="${v(d.town)}"></label>
        <label class="fld">Land *<select data-f="land">${Object.entries(LAND).map(([k, l]) => `<option value="${k}" ${d.land === k ? "selected" : ""}>${l}</option>`).join("")}</select></label>
      </div>
      <label class="fld">Standort (Breite, Länge) * <span class="hint">Wird aus der Adresssuche übernommen. Genauer: in Google Maps Rechtsklick auf den Eingang, Zahlen kopieren.</span><input id="f-coords" value="${F.lat != null ? `${F.lat}, ${F.lng}` : ""}" placeholder="z. B. 47.2814, 11.3989"></label>
    </fieldset>`}
    <fieldset><legend>Logo, Fotos &amp; Video</legend>
      <div class="row" style="align-items:center"><div class="logoprev" id="logoprev" style='${cssUrl(F.logo?.url)}'></div>
        <div class="stack" style="gap:6px"><label class="btn ghost sm" style="cursor:pointer">Logo hochladen<input type="file" accept="image/jpeg,image/png,image/webp" id="logo-in" hidden></label>
        <span class="small muted">${esc(bildHinweis("logo", "PNG oder JPG, wird automatisch verkleinert"))}</span>${F.logo ? `<button type="button" class="btn ghost sm" id="logo-rm">Logo entfernen</button>` : ""}</div></div>
      <div><b>Fotos (bis zu 5)</b> <span class="small muted">– das erste Foto erscheint in der Übersicht. Bitte nur Fotos verwenden, an denen Sie die Rechte haben, und den Urheber angeben. ${esc(bildHinweis("foto", ""))}</span></div>
      <div class="slots" id="slots"></div>
      <label class="btn ghost sm" style="cursor:pointer;align-self:flex-start">Fotos hinzufügen<input type="file" accept="image/jpeg,image/png,image/webp" multiple id="photo-in" hidden></label>
      <label class="fld">Video-Link <span class="hint">YouTube, Vimeo oder eigene Website</span><input data-f="video" type="url" value="${v(d.video)}" placeholder="https://"></label>
      <label class="fld">Website<input data-f="web" type="url" value="${v(d.web)}" placeholder="https://"></label>
    </fieldset>
    <fieldset><legend>${tour ? "Eintritt pro Schüler:in (optional, nicht gefördert)" : `${inc ? "Preise" : "Eintrittspreise"} (pro Person, inkl. MwSt.)`}</legend>
      <p class="small muted">${inc ? "Preis pro Teilnehmer als „Eigener Tarif“ anlegen (z. B. „Kochworkshop p. P.“). Pauschalen wie Raummiete bitte im Hinweis angeben. Preis leer = „auf Anfrage“." : "Legen Sie so viele Tarife an, wie Sie anbieten. Preis leer lassen = „auf Anfrage“, 0 = frei. Ohne Tarife zeigen wir „Eintritt auf Anfrage“."}</p>
      <div id="tarife" class="stack" style="gap:10px"></div>
      <div class="row" style="gap:6px">${Object.entries(TARIF_TYPEN).map(([k, l]) => `<button type="button" class="btn ghost sm" data-addt="${k}">+ ${esc(l)}</button>`).join("")}</div>
      <div class="formgrid">
        <label class="fld">Gruppenpreis ab Personen<input data-f="prices.groupMin" type="number" min="1" value="${v(pr.groupMin)}"></label>
        <label class="fld">Gruppenpreis € <span class="hint">gilt höchstens, günstigere Tarife bleiben</span><input data-f="prices.groupPrice" type="number" step="0.1" min="0" value="${v(pr.groupPrice)}"></label>
        <label class="fld">1 Freiplatz je … Personen<input data-f="prices.freePer" type="number" min="1" value="${v(pr.freePer)}"></label>
      </div>
      <label class="check"><input type="checkbox" data-f="prices.driverFree" ${pr.driverFree ? "checked" : ""}> Buslenker hat freien Eintritt</label>
      <label class="fld">Hinweis zu Preisen<input data-f="prices.priceNote" value="${v(pr.priceNote)}" placeholder="z. B. Führung + 3 € p. P."></label>
    </fieldset>
    <fieldset><legend>${inc ? "Termine & Öffnungszeiten" : "Öffnungszeiten"}</legend>
      <div class="row"><label class="check"><input type="radio" name="hmode" value="ganzjaehrig" ${h.mode === "ganzjaehrig" || !h.mode ? "checked" : ""}> Ganzjährig</label>
        <label class="check"><input type="radio" name="hmode" value="saisonal" ${h.mode === "saisonal" ? "checked" : ""}> Saisonal</label>
        <label class="check"><input type="radio" name="hmode" value="vereinbarung" ${h.mode === "vereinbarung" ? "checked" : ""}> Termin nach Vereinbarung</label></div>
      <div id="days-all" ${h.mode === "saisonal" || h.mode === "vereinbarung" ? "hidden" : ""}>${dayGrid("all", h.days)}</div>
      <div id="seasons" class="stack" style="gap:10px" ${h.mode === "saisonal" ? "" : "hidden"}></div>
      <label class="fld">Hinweise <span class="hint">Feiertage, letzter Einlass, Gruppen nur nach Voranmeldung …</span><input data-f="hours.note" value="${v(h.note)}"></label>
    </fieldset>
    <fieldset><legend>Ansprechperson für Gruppen</legend>
      <div class="formgrid">
        <label class="fld">Name<input data-f="contact.person" value="${v(ct.person)}"></label>
        <label class="fld">E-Mail<input data-f="contact.email" type="email" value="${v(ct.email)}"></label>
        <label class="fld">Telefon<input data-f="contact.phone" type="tel" value="${v(ct.phone)}"></label>
      </div>
      <p class="small muted">Wird nicht öffentlich angezeigt, nur für Ledermair Reisen.</p>
    </fieldset>
    ${F.isMgr ? `<fieldset><legend>Interne Notiz</legend><label class="fld">Nur im Backend sichtbar (Quelle, offene Punkte, Absprachen)<textarea data-f="intern" rows="3">${v(d.intern)}</textarea></label></fieldset>` : ""}
    <div class="savebar">
      <div id="f-msg" class="grow">${F.msg}</div>
      <div class="row">${!F.isNew ? `<button type="button" class="btn danger" id="f-del">${F.delArm ? "Wirklich löschen?" : "Löschen"}</button>` : ""}
      <button class="btn cta" type="submit" id="f-save">${F.isNew && !F.isMgr ? "Eintrag einreichen" : "Speichern"}</button></div>
    </div>
  </form>`;
  renderSlots(); renderTarife();
  $$("[data-addt]", root).forEach(b => b.addEventListener("click", () => { readTarife(); const typ = b.dataset.addt; S.form.tarife.push({ id: uid6(), typ, preis: null, ...(typ === "kinder" ? { kriterium: "alter", von: null, bis: null } : {}), ...(typ === "ermaessigt" ? { gruppen: [] } : {}) }); renderTarife(); }));
  if (tour) renderStops();
  if ($("#f-addr")) geoInput($("#f-addr"), { mode: "address", onPick: (g, typing) => {
    if (!g || typing) return;
    const set = (k, val) => { const el = $(`#pform [data-f="${k}"]`); if (el && val) el.value = val; };
    set("street", g.street); set("zip", g.zip); set("town", g.town); set("land", g.land);
    F.lat = g.lat; F.lng = g.lng; $("#f-coords").value = `${g.lat.toFixed(5)}, ${g.lng.toFixed(5)}`;
  } });
  renderSeasons();
  $$('input[name="hmode"]', root).forEach(r => r.addEventListener("change", () => { if (!r.checked) return; const sa = r.value === "saisonal";
    if (sa && !S.form.seasons.length) { const g = readGrid($('[data-grid="all"]')); S.form.seasons = ["Sommer", "Winter"].map(label => ({ label, from: "", to: "", days: g.map(y => ({ ...y })) })); renderSeasons(); }
    $("#seasons").hidden = !sa; $("#days-all").hidden = r.value !== "ganzjaehrig"; }));
  $$('input[name="kind"]', root).forEach(r => r.addEventListener("change", () => { if (!r.checked) return; F.data = readForm(); F.name = $("#f-name").value.trim(); F.data.kind = r.value; renderForm(root, opts); }));
  const bp = $('#pform [data-f="busParking"]'); bp?.addEventListener("change", () => { $("#parkfields").hidden = !bp.checked; });
  $("#logo-in").addEventListener("change", async e => { let f = e.target.files[0]; e.target.value = ""; if (!f) return;
    try { f = await bildBearbeiten(f, "logo"); } catch (err) { $("#f-msg").innerHTML = note("err", err.message); return; } if (!f) return;
    $("#f-msg").innerHTML = note("", "Logo wird hochgeladen …");
    try { const j = await API.upload(f, "logo"); F.data = readForm(); F.name = $("#f-name").value; F.logo = { file: j.file, url: j.url }; F.msg = ""; renderForm(root, opts); }
    catch (err) { $("#f-msg").innerHTML = note("err", err.message); } });
  $("#logo-rm")?.addEventListener("click", () => { F.data = readForm(); F.name = $("#f-name").value; F.logo = null; renderForm(root, opts); });
  $("#photo-in").addEventListener("change", async e => {
    const files = [...e.target.files]; e.target.value = "";
    const free = 5 - F.photos.length; if (free <= 0) { $("#f-msg").innerHTML = note("warn", "Es sind bereits 5 Fotos hinterlegt. Entfernen Sie zuerst eines."); return; }
    for (let f of files.slice(0, free)) {
      try { f = await bildBearbeiten(f, "foto", files.length > 1 ? `Foto ${files.indexOf(f) + 1} von ${Math.min(files.length, free)} zuschneiden` : ""); } catch (err) { $("#f-msg").innerHTML = note("err", `„${f.name}“: ${err.message}`); continue; }
      if (!f) continue; // übersprungen
      $("#f-msg").innerHTML = note("", `„${f.name}“ wird hochgeladen …`);
      try { const j = await API.upload(f, "photo"); F.photos.push({ file: j.file, url: j.url }); renderSlots(); $("#f-msg").innerHTML = ""; }
      catch (err) { $("#f-msg").innerHTML = note("err", `„${f.name}“: ${err.message}`); }
    }
    if (files.length > free) $("#f-msg").innerHTML = note("warn", `Nur ${free} weitere Foto(s) möglich, der Rest wurde ignoriert.`);
  });
  $("#pform").addEventListener("submit", e => { e.preventDefault(); saveForm(root, opts); });
  $("#f-close")?.addEventListener("click", () => opts.onBack());
  $("#f-del")?.addEventListener("click", async () => {
    if (!F.delArm) { F.data = readForm(); F.name = $("#f-name").value; F.delArm = true; renderForm(root, opts); return; }
    try { await API.post("partner/delete", { id: F.id }); toast("Ausflugsziel gelöscht."); S.partners = S.partners.filter(p => p.id !== F.id); opts.onSaved && opts.onSaved(); opts.onBack(); }
    catch (err) { $("#f-msg").innerHTML = note("err", err.message); }
  });
}
function renderSlots() {
  const el = $("#slots"); if (!el || !S.form) return; const F = S.form;
  el.innerHTML = [0, 1, 2, 3, 4].map(i => { const ph = F.photos[i]; if (!ph) return `<div class="slotbox"><div class="slot">Foto ${i + 1}</div></div>`;
    return `<div class="slotbox" data-pi="${i}"><div class="slot" style='${cssUrl(ph.url)}'>${aiBadge(ph)}${i > 0 ? `<button type="button" class="btn sm ghost slot-l" data-mv="${i}" aria-label="Foto ${i + 1} nach vorne">←</button>` : ""}<button type="button" class="btn sm" data-rm="${i}" aria-label="Foto ${i + 1} entfernen">✕</button></div>
      <input data-pm="by" value="${esc(ph.by || "")}" placeholder="© Urheber/Fotograf" aria-label="Bildnachweis Foto ${i + 1}" maxlength="150">
      <label class="check small"><input type="checkbox" data-pm="ai" ${ph.ai ? "checked" : ""}> KI-generiert</label>
      ${ph.lic ? `<span class="small muted">Lizenz: ${ph.licUrl ? `<a href="${esc(ph.licUrl)}" target="_blank" rel="noopener">${esc(ph.lic)}</a>` : esc(ph.lic)}${ph.src ? ` · <a href="${esc(ph.src)}" target="_blank" rel="noopener">Quelle</a>` : ""}</span>` : ""}</div>`; }).join("");
  $$("[data-pi]", el).forEach(box => { const ph = F.photos[+box.dataset.pi];
    $('[data-pm="by"]', box).addEventListener("input", e => { ph.by = e.target.value; });
    $('[data-pm="ai"]', box).addEventListener("change", e => { ph.ai = e.target.checked; renderSlots(); }); });
  $$("button[data-rm]", el).forEach(b => b.addEventListener("click", () => { F.photos.splice(+b.dataset.rm, 1); renderSlots(); }));
  $$("button[data-mv]", el).forEach(b => b.addEventListener("click", () => { const i = +b.dataset.mv; [F.photos[i - 1], F.photos[i]] = [F.photos[i], F.photos[i - 1]]; renderSlots(); }));
}
/* Öffnungszeiten: Wochenraster (ganzjährig) bzw. je Saison eigenes Raster */
function dayGrid(key, days) {
  return `<div class="days" data-grid="${key}">${DAYS.map((dn, i) => { const dd = (days || [])[i] || {}; return `<span class="d">${dn}</span>
    <label class="check small"><input type="checkbox" data-day="${i}" data-k="open" ${dd.open ? "checked" : ""}> offen</label>
    <input type="time" data-day="${i}" data-k="from" value="${esc(dd.from || "")}" aria-label="${dn} von">
    <input type="time" data-day="${i}" data-k="to" value="${esc(dd.to || "")}" aria-label="${dn} bis">`; }).join("")}</div>`;
}
function readGrid(el) { const out = DAYS.map(() => ({ open: false, from: "", to: "" })); if (!el) return out;
  $$("[data-day]", el).forEach(inp => { const o = out[+inp.dataset.day]; o[inp.dataset.k] = inp.type === "checkbox" ? inp.checked : inp.value; }); return out; }
function renderSeasons() {
  const el = $("#seasons"); if (!el) return; const L = S.form.seasons;
  el.innerHTML = (L.length ? L.map((x, i) => `<div class="tarif" data-si="${i}">
      <div class="tarif-head"><b>Saison ${i + 1}</b><button type="button" class="btn danger sm" data-rms="${i}">Entfernen</button></div>
      <div class="formgrid"><label class="fld">Bezeichnung<input data-s="label" value="${esc(x.label)}" placeholder="${i ? "Winter" : "Sommer"}"></label>
        <label class="fld">von<input type="date" data-s="from" value="${x.from ? "2026-" + x.from : ""}"></label>
        <label class="fld">bis<input type="date" data-s="to" value="${x.to ? "2026-" + x.to : ""}"></label></div>
      ${dayGrid("s" + i, x.days)}</div>`).join("") : `<p class="muted">Noch keine Saison angelegt.</p>`)
    + `<button type="button" class="btn ghost sm" id="s-add" style="align-self:flex-start">+ Saison hinzufügen</button><p class="small muted">Das Jahr wird ignoriert, die Saison gilt jedes Jahr. Außerhalb aller Saisonen gilt das Ziel als geschlossen.</p>`;
  $$("[data-rms]", el).forEach(b => b.addEventListener("click", () => { readSeasons(); S.form.seasons.splice(+b.dataset.rms, 1); renderSeasons(); }));
  $("#s-add", el).addEventListener("click", () => { readSeasons(); const last = S.form.seasons[S.form.seasons.length - 1]; S.form.seasons.push({ label: "", from: "", to: "", days: (last ? last.days : readGrid($('[data-grid="all"]'))).map(y => ({ ...y })) }); renderSeasons(); });
}
function readSeasons() {
  $$("#seasons [data-si]").forEach(row => { const x = S.form.seasons[+row.dataset.si]; if (!x) return;
    $$("[data-s]", row).forEach(inp => { x[inp.dataset.s] = inp.type === "date" ? (inp.value ? inp.value.slice(5) : "") : inp.value.trim(); });
    x.days = readGrid($(".days", row)); });
  return S.form.seasons;
}
/* Tarif-Editor */
function renderTarife() {
  const el = $("#tarife"); if (!el) return; const T = S.form.tarife, v = x => esc(x ?? "");
  el.innerHTML = T.length ? T.map((t, i) => `<div class="tarif" data-i="${i}">
      <div class="tarif-head"><b>${esc(TARIF_TYPEN[t.typ] || "Tarif")}</b><button type="button" class="btn danger sm" data-rmt="${i}" aria-label="Tarif entfernen">Entfernen</button></div>
      <div class="formgrid">
        ${t.typ === "eigen" ? `<label class="fld">Bezeichnung *<input data-t="label" value="${v(t.label)}" placeholder="z. B. Familienkarte, Führung"></label>` : `<label class="fld">Bezeichnung <span class="hint">optional, sonst „${esc(tarifLabel({ ...t, label: "" }))}“</span><input data-t="label" value="${v(t.label)}"></label>`}
        ${t.typ === "senioren" ? `<label class="fld">ab Alter <span class="hint">optional</span><input data-t="ab" type="number" min="50" max="99" value="${v(t.ab)}"></label>` : ""}
        ${t.typ === "kinder" ? `<label class="fld">Nach<select data-t="kriterium"><option value="alter" ${t.kriterium !== "groesse" ? "selected" : ""}>Alter (Jahre)</option><option value="groesse" ${t.kriterium === "groesse" ? "selected" : ""}>Größe (cm)</option></select></label>
          <label class="fld">von<input data-t="von" type="number" min="0" value="${v(t.von)}"></label><label class="fld">bis<input data-t="bis" type="number" min="0" value="${v(t.bis)}"></label>` : ""}
        <label class="fld">Preis € <span class="hint">leer = auf Anfrage</span><input data-t="preis" type="number" step="0.1" min="0" value="${v(t.preis)}"></label>
      </div>
      ${t.typ === "ermaessigt" ? `<div class="row" style="gap:6px 14px">${Object.entries(ERM_GRUPPEN).map(([k, l]) => `<label class="check"><input type="checkbox" data-g="${k}" ${(t.gruppen || []).includes(k) ? "checked" : ""}> ${esc(l)}</label>`).join("")}
        <label class="fld" style="flex:1 1 200px">weitere<input data-t="weitere" value="${v(t.weitere)}" placeholder="z. B. Präsenzdiener"></label></div>` : ""}
    </div>`).join("") : `<p class="muted">Noch keine Tarife – Eintritt wird als „auf Anfrage“ angezeigt.</p>`;
  $$("[data-rmt]", el).forEach(b => b.addEventListener("click", () => { readTarife(); S.form.tarife.splice(+b.dataset.rmt, 1); renderTarife(); }));
  $$("select[data-t=kriterium]", el).forEach(s => s.addEventListener("change", () => { readTarife(); renderTarife(); }));
}
function readTarife() {
  $$("#tarife .tarif").forEach(row => { const t = S.form.tarife[+row.dataset.i]; if (!t) return;
    $$("[data-t]", row).forEach(inp => { const k = inp.dataset.t; t[k] = inp.type === "number" ? num(inp.value) : inp.value.trim(); });
    if (t.typ === "ermaessigt") t.gruppen = $$("[data-g]", row).filter(c => c.checked).map(c => c.dataset.g); });
  return S.form.tarife;
}
function readForm() {
  const d = JSON.parse(JSON.stringify(S.form.data));
  $$("#pform [data-f]").forEach(inp => {
    const path = inp.dataset.f.split("."); let o = d;
    for (let i = 0; i < path.length - 1; i++) { const k = path[i]; if (o[k] == null) o[k] = /^\d+$/.test(path[i + 1]) ? [] : {}; o = o[k]; }
    const k = path[path.length - 1];
    o[k] = inp.type === "checkbox" ? inp.checked : inp.type === "number" ? num(inp.value) : inp.type === "date" ? (inp.value ? inp.value.slice(5) : "") : inp.value.trim();
  });
  d.hours.mode = $('#pform input[name="hmode"]:checked')?.value || "ganzjaehrig";
  d.kind = $('#pform input[name="kind"]:checked')?.value || d.kind || "ziel";
  if ($("#pform [data-theme]")) d.themes = $$("#pform [data-theme]").filter(c => c.checked).map(c => c.dataset.theme);
  d.themes = d.themes || [];
  if (d.kind === "tour") { d.stops = S.form.stops.map(x => ({ ...x })); d.town = d.stops[0]?.name || d.town; d.cat = "Tirol erFAHREN"; }
  if (d.kind === "incentive") d.cat = INC_THEMES[d.themes[0]] || "Firmen-Incentive";
  d.hours.days = readGrid($('#pform [data-grid="all"]'));
  d.hours.seasons = readSeasons().map(x => ({ ...x, days: x.days.map(y => ({ ...y })) }));
  d.prices.tarife = readTarife().map(t => ({ ...t }));
  ["adult", "child", "childAge", "senior"].forEach(k => delete d.prices[k]);
  return d;
}
async function saveForm(root, opts) {
  const F = S.form; if (F.busy) return;
  const d = readForm(); F.data = d; F.name = $("#f-name").value.trim(); const msg = $("#f-msg");
  const co = $("#f-coords"), m = co?.value.match(/(-?\d+[.,]\d+)\s*[,; ]\s*(-?\d+[.,]\d+)/);
  if (m) { F.lat = num(m[1]); F.lng = num(m[2]); } else if (co && !co.value.trim()) { F.lat = null; F.lng = null; }
  if (d.kind === "tour" && d.stops.length) { F.lat = d.stops[0].lat; F.lng = d.stops[0].lng; }
  if (F.lat == null && findPlace(d.town)) { const pl = findPlace(d.town); F.lat = pl.lat; F.lng = pl.lng; }
  const errs = []; if (!F.name) errs.push("Name"); if (d.prices.tarife.some(t => t.typ === "eigen" && !t.label)) errs.push("Bezeichnung beim eigenen Tarif"); if (d.prices.tarife.some(t => t.typ === "kinder" && t.von != null && t.bis != null && t.von > t.bis)) errs.push("Kinder: „von“ muss kleiner als „bis“ sein"); if (d.kind === "tour") { if (!d.stops.length) errs.push("mindestens eine Station"); if (!d.bezirk) errs.push("Bezirk"); }
  else { if (isInc(d) ? !(d.themes || []).length : !d.cat) errs.push(isInc(d) ? "mindestens ein Thema" : "Kategorie"); if (!d.town) errs.push("Ort"); if (F.lat == null) errs.push("Standort (Adresse über die Suche wählen)"); }
  if (errs.length) { msg.innerHTML = note("err", `Bitte ergänzen: ${errs.join(", ")}.`); return; }
  F.busy = true; const btn = $("#f-save"); btn.disabled = true; btn.textContent = "Wird gespeichert …";
  try {
    const body = { id: F.id, name: F.name, data: d, lat: F.lat, lng: F.lng, logo: F.logo?.file || null, photos: F.photos.map(x => ({ file: x.file, by: (x.by || "").trim(), lic: x.lic || "", licUrl: x.licUrl || "", src: x.src || "", ai: !!x.ai })) };
    if (F.isMgr) { body.status = $("#f-status")?.value || F.status; body.asManager = F.isNew; }
    const j = await API.post("partner/save", body);
    const wasNew = F.isNew; startForm(j.partner, F.isMgr); S.form.msg = note("ok", wasNew && !F.isMgr ? "Eingereicht. Wir prüfen Ihren Eintrag und schalten ihn frei." : "Gespeichert.");
    if (opts.onSaved) opts.onSaved(j.partner);
    loadPartners().then(() => {});
    if (S.pedit === 0) S.pedit = j.partner.id;
    renderForm(root, opts);
  } catch (err) { F.busy = false; btn.disabled = false; btn.textContent = "Erneut versuchen"; msg.innerHTML = note("err", err.message); }
}

/* Stationen einer Tirol-erFAHREN-Tour */
function renderStops() {
  const el = $("#stops"); if (!el || !S.form) return; const L = S.form.stops;
  el.innerHTML = (L.length ? L.map((x, i) => `<div class="row stoprow" style="gap:8px;align-items:center"><span class="chip">${i + 1}</span><b class="grow">${esc(x.name)}</b><span class="small muted">${x.lat.toFixed(4)}, ${x.lng.toFixed(4)}</span>
      ${i > 0 ? `<button type="button" class="btn ghost sm" data-smv="${i}" aria-label="Station nach vorne">↑</button>` : ""}<button type="button" class="btn danger sm" data-srm="${i}">Entfernen</button></div>`).join("") : `<p class="muted small">Noch keine Station.</p>`)
    + `<label class="fld">Station hinzufügen<input id="stop-add" placeholder="Ort suchen, z. B. Rattenberg"><span class="hint">Vorschlag auswählen – wird unten angehängt.</span></label>`;
  $$("[data-srm]", el).forEach(b => b.addEventListener("click", () => { L.splice(+b.dataset.srm, 1); renderStops(); }));
  $$("[data-smv]", el).forEach(b => b.addEventListener("click", () => { const i = +b.dataset.smv; [L[i - 1], L[i]] = [L[i], L[i - 1]]; renderStops(); }));
  geoInput($("#stop-add"), { mode: "town", onPick: (g, typing) => { if (!g || typing) return; L.push({ name: (g.town || g.label || "").replace(/ \(.*\)$/, ""), lat: +g.lat.toFixed(5), lng: +g.lng.toFixed(5) }); renderStops(); } });
}
