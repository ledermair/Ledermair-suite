/* ---------- Backend ---------- */
// Ein Backend für Ausflugsziele und Firmen-Incentives (Tirol erFAHREN ist ab 4.0 ein eigenes Plugin)
const BTABS = [["ausflugsziele", "partners.manage", "Angebote"], ["anfragen", "inquiries.manage", "Anfragen"], ["tarife", "tariffs.manage", "Bus & Preise"],
  ["rabatte", "discounts.manage", "Rabattcodes"], ["benutzer", "users.manage", "Benutzer"], ["rollen", "roles.manage", "Rollen & Rechte"], ["einstellungen", "settings.manage", "Einstellungen"]];
function renderBackend(tab) {
  if (CFG.admin && !can("backend")) { app.innerHTML = note("warn", "Ihr WordPress-Konto hat keinen Zugriff auf das Backend. Zugriff haben Administratoren und Redakteure."); return; }
  if (!S.user) { S.afterLogin = location.hash; location.hash = "#login"; return; }
  if (!can("backend")) { app.innerHTML = `<h1>Backend</h1>${note("warn", "Für das Backend fehlt Ihnen die Berechtigung.")}`; return; }
  const tabs = BTABS;
  const allowed = tabs.filter(t => can(t[1]));
  if (!allowed.length) { app.innerHTML = `<h1>Backend</h1>${note("warn", "Ihrer Rolle ist noch kein Bereich zugewiesen. Bitte beim Administrator melden.")}`; return; }
  if (!allowed.some(t => t[0] === tab)) tab = allowed[0][0];
  S.bTab = tab;
  // Im WordPress-Admin übernimmt das WordPress-Menü die Reiter
  app.innerHTML = CFG.admin ? `<div id="bbody"><div class="note">Wird geladen …</div></div>` : `<div class="row" style="justify-content:space-between;align-items:end"><div><span class="label eyebrow">Ledermair-Team</span><h1>Backend</h1></div></div>
    <nav class="subtabs" aria-label="Bereiche">${allowed.map(t => `<a href="#backend-${t[0]}" class="stab" aria-current="${t[0] === tab ? "page" : "false"}">${esc(t[2])}</a>`).join("")}</nav>
    <div id="bbody"><div class="note">Wird geladen …</div></div>`;
  const body = $("#bbody");
  ({ ausflugsziele: bPartners, anfragen: bInquiries, tarife: bTariffs, rabatte: bDiscounts, benutzer: bUsers, rollen: bRoles, einstellungen: bSettings })[tab](body);
}
// Art eines Eintrags: Ausflugsziel, Firmen-Incentive oder Tirol-erFAHREN-Tour
const kindOf = d => d?.kind === "incentive" || d?.kind === "tour" ? d.kind : "ziel";
const KIND_LABEL = { ziel: "Ausflugsziel", incentive: "Firmen-Incentive", tour: "Tirol erFAHREN (alt)" }; // Touren-Anfragen aus 3.x bleiben lesbar
const stChip = s => s === "approved" ? `<span class="chip ok">freigegeben</span>` : s === "rejected" ? `<span class="chip red">abgelehnt</span>` : `<span class="chip warn">wartet auf Freigabe</span>`;

/* Ausflugsziele */
async function bPartners(body) {
  if (S.bEdit !== null && S.form) return renderForm(body, { title: S.form.isNew ? (S.form.data.kind === "tour" ? "Neue Tirol-erFAHREN-Tour" : S.form.data.kind === "incentive" ? "Neues Firmen-Incentive" : "Neues Ausflugsziel") : `Bearbeiten: ${S.form.name}`, back: "← Zurück zur Liste", onBack: () => { S.bEdit = null; S.form = null; bPartners(body); } });
  let list; try { list = (await API.get("partners", { scope: "all" })).partners; } catch (e) { body.innerHTML = note("err", e.message); return; }
  if (!body.isConnected) return;
  // Filter nach Bereich; auf der Tirol-erFAHREN-Seite starten die Touren vorausgewählt
  if (S.bKind === undefined || S.bKind === "tour") S.bKind = "";
  list = list.filter(p => kindOf(p.data) !== "tour"); // Tirol-erFAHREN-Touren aus 3.x ruhen
  const all = list, kf = S.bKind, cnt = k => all.filter(p => kindOf(p.data) === k).length;
  list = all.filter(p => !kf || kindOf(p.data) === kf);
  const pend = list.filter(p => p.status === "pending").length;
  body.innerHTML = `<div class="filters" style="margin-top:0">${[["", `Alle (${all.length})`], ["ziel", `Ausflugsziele (${cnt("ziel")})`], ["incentive", `Firmen-Incentives (${cnt("incentive")})`]].map(([k, l]) => `<button type="button" data-kf="${k}" aria-pressed="${kf === k}">${l}</button>`).join("")}</div>
  <div class="row" style="justify-content:space-between;margin-bottom:12px"><p class="muted">${list.length} Einträge${pend ? ` · <b>${pend} warten auf Freigabe</b>` : ""}</p><div class="row">${!kf || kf === "ziel" ? `<button class="btn ghost" type="button" id="bp-imp">Ausflugsziele importieren</button>` : ""}${!kf || kf === "incentive" ? `<button class="btn ghost" type="button" id="bp-imp-inc">Incentives importieren</button>` : ""}<button class="btn ghost" type="button" id="bp-photos">Fotos der Erstbefüllung laden</button><button class="btn cta" type="button" id="bp-new">${kf === "tour" ? "+ Neue Tour" : kf === "incentive" ? "+ Neues Incentive" : "+ Neuer Eintrag"}</button></div></div>
    ${list.length ? `<div class="list">${list.map(x => { const p = flat(x); return `<div class="item"><div class="logoprev" style='${cssUrl(p.logo || p.photos[0])};width:52px;height:52px'></div>
      <div class="grow"><b>${esc(p.name)}</b> ${p.kind === "tour" ? `<span class="chip">Tirol erFAHREN${p.code ? " · " + esc(p.code) : ""}</span> ` : isInc(p) ? `<span class="chip">Incentive</span> ` : ""}${stChip(p.status)}<div class="small muted">${esc(p.cat || "")} · ${esc([p.zip, p.town].filter(Boolean).join(" "))} · ${p.photos.length} Fotos · aktualisiert ${esc(fmtDate(p.updatedAt))}</div>
        <div class="small muted">${esc([p.contact?.person, p.contact?.email, p.contact?.phone].filter(Boolean).join(" · "))}</div>${p.intern ? `<details class="small"><summary>Interne Notiz</summary><p class="muted">${esc(p.intern)}</p></details>` : ""}</div>
      <div class="row">${p.status !== "approved" ? `<button class="btn sm" data-st="approved" data-id="${p.id}">Freigeben</button>` : `<button class="btn ghost sm" data-st="pending" data-id="${p.id}">Ausblenden</button>`}
        ${p.status === "pending" ? `<button class="btn ghost sm" data-st="rejected" data-id="${p.id}">Ablehnen</button>` : ""}
        <button class="btn ghost sm" data-ed="${p.id}">Bearbeiten</button></div></div>`; }).join("")}</div>`
      : kf === "tour" ? `<div class="empty"><h2>Noch keine Touren</h2><p>Die Touren gibt Ledermair vor: „Touren importieren“ übernimmt die Tirol-erFAHREN-Touren der WKO, „+ Neue Tour“ legt eine eigene an.</p></div>`
      : `<div class="empty"><h2>Noch keine Einträge</h2><p>Teilen Sie den Link „Partner werden“ mit Ausflugszielen oder legen Sie selbst einen Eintrag an.</p></div>`}`;
  $("#bp-imp", body)?.addEventListener("click", async e => { const b = e.target; if (!b.dataset.armed) { b.dataset.armed = 1; b.textContent = "50 recherchierte Ziele als „wartet auf Freigabe“ anlegen?"; return; }
    b.disabled = true; try { const r = await API.post("partners/import", { set: "ziele" }); toast(`${r.added} Ausflugsziele importiert${r.skipped ? `, ${r.skipped} bereits vorhanden` : ""}.`); loadPartners(); bPartners(body); } catch (err) { toast(err.message, "err"); b.disabled = false; } });
  $("#bp-imp-inc", body)?.addEventListener("click", async e => { const b = e.target; if (!b.dataset.armed) { b.dataset.armed = 1; b.textContent = "44 recherchierte Incentives als „wartet auf Freigabe“ anlegen?"; return; }
    b.disabled = true; try { const r = await API.post("partners/import", { set: "incentives" }); toast(`${r.added} Firmen-Incentives importiert${r.skipped ? `, ${r.skipped} bereits vorhanden` : ""}.`); loadPartners(); bPartners(body); } catch (err) { toast(err.message, "err"); b.disabled = false; } });
  $$("[data-kf]", body).forEach(b => b.addEventListener("click", () => { S.bKind = b.dataset.kf; bPartners(body); }));
  $("#bp-photos", body).addEventListener("click", async e => { const b = e.target; if (!b.dataset.armed) { b.dataset.armed = 1; b.textContent = "Fotos von Wikimedia laden (dauert 2–4 Minuten)?"; return; }
    b.disabled = true; let pos = 0, n = 0, ph = 0; const errs = [];
    try { for (let k = 0; k < 200; k++) { const r = await API.post("partners/import-photos", { pos }); pos = r.pos; n += r.partners; ph += r.photos; errs.push(...r.errors);
        b.textContent = `Lädt … ${pos} von ${r.total} Zielen`; if (r.finished) break; }
      toast(`${ph} Fotos für ${n} Ausflugsziele geladen${errs.length ? `, ${errs.length} Fehler` : ""}.`, errs.length ? "warn" : "ok");
      if (errs.length) console.warn("Foto-Import:", errs);
      await loadPartners(); bPartners(body);
    } catch (err) { toast(err.message, "err"); b.disabled = false; b.textContent = "Fotos der Erstbefüllung laden"; delete b.dataset.armed; } });
  $("#bp-new", body).addEventListener("click", () => { S.bEdit = 0; startForm(null, true); if (kf === "tour" || kf === "incentive") S.form.data.kind = kf; bPartners(body); toTop(); });
  $$("[data-ed]", body).forEach(b => b.addEventListener("click", () => { const x = list.find(p => p.id === +b.dataset.ed); S.bEdit = x.id; startForm(x, true); bPartners(body); toTop(); }));
  $$("[data-st]", body).forEach(b => b.addEventListener("click", async () => { b.disabled = true;
    try { await API.post("partner/status", { id: +b.dataset.id, status: b.dataset.st }); loadPartners(); bPartners(body); } catch (e) { toast(e.message, "err"); b.disabled = false; } }));
}

/* Anfragen */
async function bInquiries(body) {
  let j; try { j = await API.get("inquiries", { scope: "all" }); } catch (e) { body.innerHTML = note("err", e.message); return; }
  if (!body.isConnected) return;
  const filt = S.inqFilter || "", PER = 10, kf = S.inqKind || "";
  const inK = j.inquiries.filter(a => !kf || a.kind === kf), kc = k => j.inquiries.filter(a => a.kind === k).length;
  const all = inK.filter(a => !filt || a.status === filt).sort((x, y) => String(y.createdAt).localeCompare(String(x.createdAt)) || y.id - x.id);
  const pages = Math.max(1, Math.ceil(all.length / PER)); S.inqPage = Math.min(Math.max(1, S.inqPage || 1), pages);
  const list = all.slice((S.inqPage - 1) * PER, S.inqPage * PER);
  const pager = pages > 1 ? `<div class="pager"><button type="button" class="btn ghost sm" data-pg="${S.inqPage - 1}" ${S.inqPage <= 1 ? "disabled" : ""}>← Neuere</button><span class="small muted">Seite ${S.inqPage} von ${pages} · ${all.length} Anfragen</span><button type="button" class="btn ghost sm" data-pg="${S.inqPage + 1}" ${S.inqPage >= pages ? "disabled" : ""}>Ältere →</button></div>` : "";
  body.innerHTML = `<div class="filters" style="margin-top:0"><button type="button" data-ik="" aria-pressed="${!kf}">Alle Bereiche (${j.inquiries.length})</button>${Object.entries(KIND_LABEL).filter(([k]) => k !== "tour" || j.inquiries.some(x => x.kind === "tour")).map(([k, l]) => `<button type="button" data-ik="${k}" aria-pressed="${kf === k}">${esc(l)} (${kc(k)})</button>`).join("")}</div>
    <div class="filters"><button type="button" data-f="" aria-pressed="${!filt}">Alle (${inK.length})</button>${Object.entries(j.statuses).map(([k, l]) => `<button type="button" data-f="${k}" aria-pressed="${filt === k}">${esc(l)} (${inK.filter(a => a.status === k).length})</button>`).join("")}</div>
    ${pager}${list.length ? `<div class="list">${list.map(a => { const k = a.data.calc || {}, t = a.data.trip || {}, pax = t.pax ?? ((+t.adults || 0) + (+t.kids || 0) + (+t.seniors || 0));
      const sc = t.schule;
      return `<div class="item"><div class="grow"><b>${esc(a.partnerName)}</b> <span class="chip">${esc(KIND_LABEL[a.kind] || "")}</span> <span class="chip ${a.status === "neu" ? "red" : a.status === "gebucht" ? "ok" : ""}">${esc(a.statusLabel)}</span>
        ${a.copyRequested ? (a.copySent ? ` <span class="chip ok">Kopie versendet</span>` : ` <span class="chip warn">Kopie nicht versendet</span>`) : ""}
        <div class="small muted num">${esc(a.nr)} · eingegangen ${esc(fmtDateTime(a.createdAt))}</div>
        <div>${esc(a.customer.org || a.customer.name)} · ${pax} Pers. · ${esc(fmtDate(a.date) || "Datum offen")} ${esc(t.time || "")} · ab ${esc(t.town || t.place || "")}</div></div>
        <div style="text-align:right"><b class="num" style="font-size:calc(1.4 * var(--lma-rem, 1rem));color:var(--red)">${a.total != null ? eur(a.total) : "–"}</b><div class="small muted">${k.proPerson ? eur2(k.proPerson) + " p. P." : ""}</div></div>
        <div class="row" style="gap:6px"><select data-st="${a.id}" aria-label="Status" style="width:auto">${Object.entries(j.statuses).map(([v, l]) => `<option value="${v}" ${a.status === v ? "selected" : ""}>${esc(l)}</option>`).join("")}</select>
          <button type="button" class="btn danger sm" data-del="${a.id}">Löschen</button></div>
        <details><summary>Details &amp; Kalkulation</summary>
          <div class="formgrid small" style="margin-top:8px">
            <div><b>Kunde</b><br>${esc(a.customer.name)}<br>${esc(a.customer.org)}<br>${esc(a.customer.email)}<br>${esc(a.customer.phone)}</div>
            <div><b>Abholung</b><br>${esc(t.street)}<br>${esc([t.zip, t.town].filter(Boolean).join(" ") || t.place)}<br>${sc ? `Klasse ${esc(sc.klasse || "–")}${sc.stufe ? ` (${esc(sc.stufe)}. Schulstufe)` : ""}<br>${esc(sc.schueler)} Schüler:innen · ${esc(sc.begleiter)} Begleitung<br>Guide ${esc(sc.guide)}<br>Förderung ${eur(sc.foerderung)} · Eigenanteil ${eur(sc.eigen)}` : t.teilnehmer ? t.teilnehmer.map(x => `${esc(x.anzahl)} × ${esc(x.label)}`).join("<br>") : `${esc(t.adults)} Erw. · ${esc(t.kids)} Kinder · ${esc(t.seniors)} Sen.`}${t.entryOpen ? "<br><b>Eintritt teils auf Anfrage</b>" : ""}<br>Aufenthalt ${esc(dec(t.hours))} h</div>
            <div><b>Kalkulation</b><br>${k.anzahl > 1 ? esc(k.anzahl) + " × " : ""}${esc(k.bus)} · ${esc(k.km)} km · ${esc(dec(k.einsatz))} h Einsatz · ${esc(dec(k.lenkzeit))} h Lenkzeit
              ${k.kmLand && (k.kmLand.DE || k.kmLand.IT) ? `<br>${["AT", "DE", "IT"].filter(l => k.kmLand[l]).map(l => `${l} ${k.kmLand[l]} km`).join(" · ")} (USt. Ø ${esc(dec(k.ustSatz))} %)` : ""}
              ${k.zweiterFahrer ? "<br><b>Zweiter Fahrer nötig</b>" : ""}<br>Bus brutto ${eur(k.busBrutto)}${k.zuschlagProzent ? ` (inkl. Wochentagszuschlag ${esc(k.zuschlagProzent)} %)` : ""}
              ${k.nachtBrutto ? `<br>Nachtzuschlag ${eur(k.nachtBrutto)}` : ""}${k.mautBrutto ? `<br>Maut ${eur(k.mautBrutto)}` : ""}${k.rabattCode ? `<br><b>Rabatt ${esc(k.rabattCode)}</b>: − ${eur(k.rabattBrutto)}` : ""}
              <br>Eintritt ${eur2(k.eintritt)}${k.park ? `<br>Parkgebühr ${eur2(k.park)}` : ""}<br>Gesamt ${eur(k.gesamt)}<br><span class="muted">Strecke: ${esc(k.routing === "route" ? "Routenplanung" : k.routing === "matrix" ? "Routenplanung (Matrix)" : "Luftlinie")}</span></div>
            ${a.data.note ? `<div><b>Anmerkung</b><br>${esc(a.data.note)}</div>` : ""}
          </div>
          <div class="inqmap" data-map="${a.id}" style="margin-top:10px"></div>
          <div class="row" style="margin-top:10px"><button type="button" class="btn ghost sm" data-rs="${a.id}" data-w="copy">Kopie an Kunden (erneut) senden</button><button type="button" class="btn ghost sm" data-rs="${a.id}" data-w="notify">Benachrichtigung erneut senden</button><a class="btn ghost sm" href="mailto:${esc(a.customer.email)}?subject=${encodeURIComponent("Ihre Anfrage " + a.nr)}">Kunden anschreiben</a></div>
        </details></div>`; }).join("")}</div>`
      : `<div class="empty"><h2>Keine Anfragen</h2><p>Buchungsanfragen aus dem Katalog erscheinen hier mit der fertigen Kalkulation.</p></div>`}${pager}`;
  $$("[data-f]", body).forEach(b => b.addEventListener("click", () => { S.inqFilter = b.dataset.f; S.inqPage = 1; bInquiries(body); }));
  $$("[data-ik]", body).forEach(b => b.addEventListener("click", () => { S.inqKind = b.dataset.ik; S.inqPage = 1; bInquiries(body); }));
  $$("[data-pg]", body).forEach(b => b.addEventListener("click", () => { S.inqPage = +b.dataset.pg; bInquiries(body).then(() => toTop()); }));
  $$("[data-del]", body).forEach(b => b.addEventListener("click", async () => { if (!b.dataset.armed) { b.dataset.armed = 1; b.textContent = "Wirklich löschen?"; return; }
    b.disabled = true; try { await API.post("inquiry/delete", { id: +b.dataset.del }); toast("Anfrage gelöscht."); bInquiries(body); } catch (e) { toast(e.message, "err"); b.disabled = false; } }));
  $$("details", body).forEach(det => det.addEventListener("toggle", () => { const m = $(".inqmap", det); if (det.open && m && !m.dataset.done) { m.dataset.done = 1; inquiryMap(m, list.find(a => String(a.id) === m.dataset.map)); } }));
  $$("select[data-st]", body).forEach(s => s.addEventListener("change", async () => { s.disabled = true;
    try { await API.post("inquiry/status", { id: +s.dataset.st, status: s.value }); toast("Status gespeichert."); } catch (e) { toast(e.message, "err"); } s.disabled = false; }));
  $$("[data-rs]", body).forEach(b => b.addEventListener("click", async () => { b.disabled = true;
    try { await API.post("inquiry/resend", { id: +b.dataset.rs, which: b.dataset.w }); toast("E-Mail gesendet."); } catch (e) { toast(e.message, "err"); } b.disabled = false; }));
}

/* Bus-Tarife */
function bTariffs(body) {
  // Ab 4.0: Busse, Preise, Betriebshof, Maut und Routing kommen aus dem Ledermair Suite Core (WordPress-Admin › Ledermair)
  const T = S.tarif, adm = CFG.adminUrl || "/wp-admin/admin.php";
  body.innerHTML = `<div class="stack">
    ${note(S.cfg.core ? "ok" : "err", S.cfg.core ? "Busse, Preise, Zuschläge, Maut und Routenplanung werden zentral im „Ledermair Suite Core“ gepflegt – für alle Ledermair-Plugins gleich. Gerechnet wird auf dem Server, die Preise gelangen nie in den Browser." : "Der „Ledermair Suite Core“ ist nicht aktiv – der Rechner zeigt derzeit keine Preise.")}
    <fieldset><legend>Wo pflege ich was?</legend><ul class="small" style="margin-left:18px;list-style:disc">
      <li><a href="${esc(adm)}?page=ldm-bustypen">Ledermair › Bustypen</a> – Sitzplätze, Fotos, Preise je km und Stunde, Grundpreis, Mindestpreis; Häkchen „Ausflugsziele &amp; Incentives“.</li>
      <li><a href="${esc(adm)}?page=ldm-kalkulation">Ledermair › Kalkulation</a> – Betriebshof, Umsatzsteuer, Zeiten, Zuschläge (Wochentag, Feiertag, Saison, Nacht), Lenkzeiten, Maut.</li>
      <li><a href="${esc(adm)}?page=ldm-einstellungen">Ledermair › Einstellungen</a> – OpenRouteService-Schlüssel.</li>
      <li><a href="${esc(adm)}?page=ldm-probe">Ledermair › Probe-Rechner</a> – eine Fahrt mit Rechenweg prüfen.</li>
      <li>Hier unter <b>Rabattcodes</b>: Aktionen wie „Anfahrt kostenlos“.</li></ul></fieldset>
    <fieldset><legend>Aktueller Stand</legend>
      <p><b>Betriebshof:</b> ${esc(T.depot || "noch nicht eingetragen")}</p>
      ${T.busse.length ? `<table class="t"><thead><tr><th>Bus</th><th class="num">Sitzplätze</th></tr></thead><tbody>${T.busse.map(b => `<tr><td>${esc(b.name)}</td><td class="num">${b.seats}</td></tr>`).join("")}</tbody></table>`
        : note("warn", "Noch kein Bus für Ausflugsziele freigegeben.")}</fieldset></div>`;
}
async function bDiscounts(body) {
  if (CFG.rabattZentral) { body.innerHTML = `<div class="panel stack"><h2>Rabattcodes</h2><p>Rabattcodes werden zentral unter <b>Ledermair › Rabattcodes</b> gepflegt – mit Auswahl, wo sie gelten (z. B. nur Ausflugsziele), Zeitraum und Übersicht der Einlösungen.</p><p><a class="btn cta" href="${esc(CFG.rabattZentral)}">Rabattcodes öffnen</a></p></div>`; return; }
  let list; try { list = (await API.get("discounts")).discounts; } catch (e) { body.innerHTML = note("err", e.message); return; }
  if (!body.isConnected) return;
  const row = r => `<form class="rcrow" data-id="${r.id || ""}" novalidate>
      <label class="fld">Code<input name="code" value="${esc(r.code)}" style="text-transform:uppercase" placeholder="z. B. VEREIN25"></label>
      <label class="fld">Art<select name="typ">${Object.entries(RTYP).map(([v, l]) => `<option value="${v}" ${r.typ === v ? "selected" : ""}>${l}</option>`).join("")}</select></label>
      <label class="fld">Wert <span class="hint">km bzw. %</span><input name="wert" type="number" min="0" step="0.5" value="${esc(r.wert)}"></label>
      <label class="fld">gültig von<input name="von" type="date" value="${esc(r.von || "")}"></label>
      <label class="fld">gültig bis<input name="bis" type="date" value="${esc(r.bis || "")}"></label>
      <label class="fld">max. Einlösungen<input name="max_uses" type="number" min="1" value="${esc(r.max_uses ?? "")}" placeholder="unbegrenzt"></label>
      <label class="check" style="align-self:center"><input type="checkbox" name="aktiv" ${+r.aktiv !== 0 ? "checked" : ""}> aktiv</label>
      <label class="fld rc-note">Interne Notiz<input name="notiz" value="${esc(r.notiz || "")}"></label>
      <div class="row rc-act"><span class="small muted">${r.id ? `${r.uses} × eingelöst` : "neu"}</span><button class="btn sm" type="submit">Speichern</button>${r.id ? `<button class="btn danger sm" type="button" data-del>Löschen</button>` : ""}</div></form>`;
  body.innerHTML = `<fieldset><legend>Rabattcodes</legend><p class="small muted">Kunden geben den Code im Preisrechner ein. Der Rabatt gilt auf den Buspreis (ohne Maut und Eintritt). Die Codes bleiben auf dem Server und sind für Kunden nicht einsehbar.</p>
    <div class="list" id="rc-list">${list.map(row).join("") || `<p class="muted">Noch keine Rabattcodes.</p>`}</div>
    <button type="button" class="btn ghost sm" id="rc-add" style="align-self:flex-start">+ Rabattcode</button></fieldset>`;
  const wire = form => {
    form.addEventListener("submit", async e => { e.preventDefault(); const fd = new FormData(form);
      const d = Object.fromEntries(fd.entries()); d.aktiv = fd.has("aktiv"); d.id = form.dataset.id ? +form.dataset.id : 0;
      try { await API.post("discounts/save", d); toast("Rabattcode gespeichert."); bDiscounts(body); } catch (err) { toast(err.message, "err"); } });
    $("[data-del]", form)?.addEventListener("click", async e => { const b = e.target; if (!b.dataset.armed) { b.dataset.armed = 1; b.textContent = "Wirklich löschen?"; return; }
      try { await API.post("discounts/save", { delete: +form.dataset.id }); toast("Rabattcode gelöscht."); bDiscounts(body); } catch (err) { toast(err.message, "err"); } });
  };
  $$("#rc-list form", body).forEach(wire);
  $("#rc-add", body).addEventListener("click", () => { const l = $("#rc-list", body); if (!l.querySelector("form")) l.innerHTML = ""; l.insertAdjacentHTML("beforeend", row({ code: "", typ: "prozent", wert: 10, aktiv: 1, uses: 0 })); wire(l.lastElementChild); });
}

/* Benutzer */
async function bUsers(body) {
  let users, roles; try { [users, roles] = await Promise.all([API.get("users").then(j => j.users), API.get("roles").then(j => j.roles)]); } catch (e) { body.innerHTML = note("err", e.message); return; }
  if (!body.isConnected) return;
  const q = (S.uq || "").toLowerCase(), rf = S.ur || "";
  const list = users.filter(u => (!q || [u.email, u.name, u.org].join(" ").toLowerCase().includes(q)) && (!rf || String(u.role_id) === rf));
  const ed = S.uEdit;
  const form = u => `<form id="uform" class="panel stack" novalidate><h3>${u.id ? "Benutzer bearbeiten" : "Neuer Benutzer"}</h3>
      <div class="formgrid"><label class="fld">E-Mail *<input name="email" type="email" value="${esc(u.email || "")}" required></label><label class="fld">Name<input name="name" value="${esc(u.name || "")}"></label>
      <label class="fld">Verein / Firma<input name="org" value="${esc(u.org || "")}"></label><label class="fld">Telefon<input name="phone" value="${esc(u.phone || "")}"></label>
      <label class="fld">Rolle *<select name="role_id">${roles.map(r => `<option value="${r.id}" ${+u.role_id === +r.id ? "selected" : ""}>${esc(r.name)}</option>`).join("")}</select></label>
      <label class="fld">${u.id ? "Neues Passwort <span class='hint'>leer = unverändert</span>" : "Passwort * <span class='hint'>mind. 8 Zeichen</span>"}<input name="password" type="password" autocomplete="new-password"></label></div>
      <label class="check"><input type="checkbox" name="active" ${u.active === undefined || +u.active ? "checked" : ""}> Konto aktiv</label>
      <div class="row"><button class="btn" type="submit">Speichern</button><button class="btn ghost" type="button" id="u-cancel">Abbrechen</button>${u.id && u.id !== S.user.id ? `<button class="btn danger" type="button" id="u-del">Löschen</button>` : ""}<span id="u-msg"></span></div></form>`;
  body.innerHTML = `${ed ? form(ed) : ""}
    <div class="row" style="justify-content:space-between;margin:12px 0"><div class="row"><input id="u-q" type="search" placeholder="Name oder E-Mail suchen …" value="${esc(S.uq || "")}" style="max-width:260px">
      <select id="u-r" style="width:auto"><option value="">Alle Rollen</option>${roles.map(r => `<option value="${r.id}" ${rf === String(r.id) ? "selected" : ""}>${esc(r.name)}</option>`).join("")}</select></div>
      <button class="btn cta" type="button" id="u-new">+ Benutzer anlegen</button></div>
    <div class="tscroll"><table class="t"><thead><tr><th>Name</th><th>E-Mail</th><th>Rolle</th><th>Status</th><th>Letzte Anmeldung</th><th></th></tr></thead><tbody>
      ${list.map(u => `<tr><td>${esc(u.name)}${u.org ? `<div class="small muted">${esc(u.org)}</div>` : ""}</td><td>${esc(u.email)}</td><td>${esc(u.role_name)}</td><td>${+u.active ? `<span class="chip ok">aktiv</span>` : `<span class="chip">deaktiviert</span>`}</td><td class="small">${esc(fmtDateTime(u.last_login) || "–")}</td><td><button class="btn ghost sm" data-ue="${u.id}">Bearbeiten</button></td></tr>`).join("")}
    </tbody></table></div>`;
  $("#u-q", body).addEventListener("input", debounce(e => { S.uq = e.target.value; bUsers(body).then(() => { const i = $("#u-q", body); i.focus(); i.setSelectionRange(i.value.length, i.value.length); }); }, 300));
  $("#u-r", body).addEventListener("change", e => { S.ur = e.target.value; bUsers(body); });
  $("#u-new", body).addEventListener("click", () => { S.uEdit = { role_id: roles.find(r => r.slug === "kunde")?.id }; bUsers(body); });
  $$("[data-ue]", body).forEach(b => b.addEventListener("click", () => { S.uEdit = users.find(u => u.id === +b.dataset.ue); bUsers(body); toTop(); }));
  if (ed) {
    $("#u-cancel", body).addEventListener("click", () => { S.uEdit = null; bUsers(body); });
    $("#uform", body).addEventListener("submit", async e => { e.preventDefault(); const fd = new FormData(e.target); const d = Object.fromEntries(fd.entries()); d.active = fd.has("active"); d.id = ed.id || 0;
      try { await API.post("user/save", d); toast("Benutzer gespeichert."); S.uEdit = null; bUsers(body); } catch (err) { $("#u-msg", body).innerHTML = `<span class="chip red">${esc(err.message)}</span>`; } });
    $("#u-del", body)?.addEventListener("click", async e => { const b = e.target; if (!b.dataset.armed) { b.dataset.armed = 1; b.textContent = "Wirklich löschen?"; return; }
      try { await API.post("user/delete", { id: ed.id }); toast("Benutzer gelöscht."); S.uEdit = null; bUsers(body); } catch (err) { $("#u-msg", body).innerHTML = `<span class="chip red">${esc(err.message)}</span>`; } });
  }
}

/* Rollen & Rechte */
async function bRoles(body) {
  let j; try { j = await API.get("roles"); } catch (e) { body.innerHTML = note("err", e.message); return; }
  if (!body.isConnected) return;
  const P = j.perms, ed = S.rEdit;
  body.innerHTML = `<p class="muted" style="margin-bottom:12px">Jeder Benutzer hat genau eine Rolle. Die Rolle legt fest, was er sehen und bearbeiten darf. „Administrator“ hat immer alle Rechte. „Registrierbar“ heißt: Diese Rolle kann man bei der Registrierung selbst wählen.</p>
    <div class="tscroll"><table class="t perms"><thead><tr><th>Recht</th>${j.roles.map(r => `<th>${esc(r.name)}<div class="small muted" style="font-weight:400">${r.user_count} Benutzer</div></th>`).join("")}</tr></thead><tbody>
      ${Object.entries(P).map(([k, l]) => `<tr><td>${esc(l)}</td>${j.roles.map(r => `<td style="text-align:center"><input type="checkbox" data-role="${r.id}" data-perm="${k}" ${r.perms.includes(k) ? "checked" : ""} ${r.slug === "admin" ? "disabled" : ""} aria-label="${esc(r.name)}: ${esc(l)}"></td>`).join("")}</tr>`).join("")}
      <tr><td><b>Registrierbar</b></td>${j.roles.map(r => `<td style="text-align:center"><input type="checkbox" data-reg="${r.id}" ${r.registrable ? "checked" : ""} ${r.slug === "admin" ? "disabled" : ""}></td>`).join("")}</tr>
      <tr><td></td>${j.roles.map(r => `<td style="text-align:center">${r.slug === "admin" ? `<span class="small muted">alle Rechte</span>` : `<button class="btn sm" data-save="${r.id}">Speichern</button>`}</td>`).join("")}</tr>
    </tbody></table></div>
    <div class="list" style="margin-top:18px">${j.roles.map(r => `<div class="item"><div class="grow"><b>${esc(r.name)}</b> ${r.is_system ? `<span class="chip">Systemrolle</span>` : ""}<div class="small muted">${esc(r.description || "")}</div></div>
      <button class="btn ghost sm" data-ren="${r.id}">Name &amp; Beschreibung</button>${!r.is_system ? `<button class="btn danger sm" data-rdel="${r.id}">Löschen</button>` : ""}</div>`).join("")}</div>
    ${ed ? `<form id="roleform" class="panel stack" style="margin-top:14px" novalidate><h3>${ed.id ? "Rolle bearbeiten" : "Neue Rolle"}</h3><div class="formgrid"><label class="fld">Name *<input name="name" value="${esc(ed.name || "")}" required></label><label class="fld">Beschreibung<input name="description" value="${esc(ed.description || "")}"></label></div>
      ${ed.id ? "" : `<p class="small muted">Rechte vergeben Sie nach dem Anlegen in der Tabelle oben.</p>`}
      <div class="row"><button class="btn" type="submit">Speichern</button><button class="btn ghost" type="button" id="r-cancel">Abbrechen</button><span id="r-msg"></span></div></form>`
      : `<button class="btn cta" type="button" id="r-new" style="margin-top:14px">+ Rolle anlegen</button>`}`;
  const permsOf = id => $$(`input[data-role="${id}"]`, body).filter(c => c.checked).map(c => c.dataset.perm);
  $$("[data-save]", body).forEach(b => b.addEventListener("click", async () => { const r = j.roles.find(x => x.id === +b.dataset.save);
    try { await API.post("role/save", { id: r.id, name: r.name, description: r.description, perms: permsOf(r.id), registrable: $(`input[data-reg="${r.id}"]`, body).checked }); toast(`Rolle „${r.name}“ gespeichert.`);
      if (S.user.role === r.name) { const c = await API.get("config"); S.user = c.user; renderNav(); } bRoles(body); }
    catch (e) { toast(e.message, "err"); } }));
  $$("[data-ren]", body).forEach(b => b.addEventListener("click", () => { S.rEdit = j.roles.find(x => x.id === +b.dataset.ren); bRoles(body); }));
  $$("[data-rdel]", body).forEach(b => b.addEventListener("click", async () => { if (!b.dataset.armed) { b.dataset.armed = 1; b.textContent = "Wirklich löschen?"; return; }
    try { await API.post("role/delete", { id: +b.dataset.rdel }); toast("Rolle gelöscht."); bRoles(body); } catch (e) { toast(e.message, "err"); } }));
  $("#r-new", body)?.addEventListener("click", () => { S.rEdit = {}; bRoles(body); });
  if (ed) {
    $("#r-cancel", body).addEventListener("click", () => { S.rEdit = null; bRoles(body); });
    $("#roleform", body).addEventListener("submit", async e => { e.preventDefault(); const fd = new FormData(e.target);
      try { await API.post("role/save", { id: ed.id || 0, name: fd.get("name"), description: fd.get("description"), perms: ed.id ? ed.perms : [], registrable: ed.id ? ed.registrable : 0 }); toast("Rolle gespeichert."); S.rEdit = null; bRoles(body); }
      catch (err) { $("#r-msg", body).innerHTML = `<span class="chip red">${esc(err.message)}</span>`; } });
  }
}

/* Einstellungen */
async function bSettings(body) {
  let j; try { j = await API.get("settings"); } catch (e) { body.innerHTML = note("err", e.message); return; }
  if (!body.isConnected) return;
  const s = j.settings, v = k => esc(s[k] || "");
  body.innerHTML = `<form id="sform" class="stack" novalidate>
    <fieldset><legend>Allgemein</legend><div class="formgrid">
      <label class="fld">Name der Seite<input name="site_name" value="${v("site_name")}"></label>
      ${S.cfg.wp ? "" : `<label class="fld">Adresse der Seite <span class="hint">für Links in E-Mails</span><input name="site_url" value="${v("site_url")}" placeholder="https://ledermair.webscrew.de"></label>`}
      ${s.mailZentral ? "" : `<label class="fld">Benachrichtigungen an <span class="hint">neue Anfragen &amp; Partner</span><input name="notify_email" type="email" value="${v("notify_email")}" placeholder="reisen@ledermair.at"></label>`}</div></fieldset>
    <fieldset><legend>E-Mail-Versand</legend>
      ${s.mailZentral ? `<p class="small muted">Die E-Mails (Texte, Empfänger, Ein/Aus, Versandprotokoll) werden zentral im WordPress-Admin unter <a href="${esc(s.mailZentral)}" target="_blank" rel="noopener">Ledermair › E-Mail</a> verwaltet, Absender und Signatur unter Ledermair › Einstellungen.</p>` : `<p class="small muted">E-Mails gehen über WordPress hinaus (wie die übrigen Mails der Website). Für den Versand über das Ledermair-Postfach in WordPress ein SMTP-Plugin (z. B. „WP Mail SMTP“) einrichten.</p>
      <div class="formgrid">
        <label class="fld">Absender-Adresse<input name="mail_from" type="email" value="${v("mail_from")}" placeholder="reisen@ledermair.at"></label>
        <label class="fld">Absender-Name<input name="mail_from_name" value="${v("mail_from_name")}" placeholder="Ledermair Reisen"></label>
      </div>`}
      <div class="row"><input id="tm-to" type="email" placeholder="Test an (leer = Ihre Adresse)" style="max-width:300px"><button type="button" class="btn ghost sm" id="tm">Testmail senden</button><span id="tm-msg" class="small"></span></div></fieldset>
    <fieldset><legend>Routenplanung</legend>
      <p class="small muted">Der OpenRouteService-Schlüssel und der Betriebshof werden im WordPress-Admin unter <a href="${esc(s.coreUrl || "#")}">Ledermair › Einstellungen</a> gepflegt. ${s.core ? "" : "<b>Der Ledermair Suite Core ist nicht aktiv.</b>"}</p></fieldset>
    <p class="small muted">PHP ${esc(j.php)} · Bildbearbeitung (GD): ${j.gd ? "verfügbar" : "nicht verfügbar – Bilder werden unverändert gespeichert"}</p>
    <div class="savebar"><div class="grow" id="s-msg"></div><button class="btn cta" type="submit">Einstellungen speichern</button></div></form>`;
  const collect = () => Object.fromEntries(new FormData($("#sform", body)).entries());
  $("#sform", body).addEventListener("submit", async e => { e.preventDefault();
    try { await API.post("settings/save", collect()); const c = await API.get("config"); S.cfg = c; toast("Einstellungen gespeichert."); bSettings(body); }
    catch (err) { $("#s-msg", body).innerHTML = note("err", err.message); } });
  $("#tm", body).addEventListener("click", async () => { const m = $("#tm-msg", body); m.textContent = "Speichern & senden …";
    try { await API.post("settings/save", collect()); const r = await API.post("settings/test-mail", { to: $("#tm-to", body).value.trim() }); m.innerHTML = `<span class="chip ok">Gesendet (${esc(r.via)})</span>`; }
    catch (err) { m.innerHTML = `<span class="chip red">${esc(err.message)}</span>`; } });

}
