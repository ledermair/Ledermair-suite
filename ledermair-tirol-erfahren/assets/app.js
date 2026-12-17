/* Ledermair Ausflugsziele – Frontend. Erzeugt aus src/js/*.js (siehe build.sh). */
"use strict";

/* ---------- Helfer ---------- */
const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
const eur = n => new Intl.NumberFormat("de-AT", { style: "currency", currency: "EUR", maximumFractionDigits: 0 }).format(n || 0);
const eur2 = n => new Intl.NumberFormat("de-AT", { style: "currency", currency: "EUR", minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n || 0);
const num = v => { if (v === "" || v == null) return null; const n = parseFloat(String(v).replace(",", ".")); return isFinite(n) ? n : null; };
const dec = v => String(v ?? "").replace(".", ",");
const cssUrl = u => u ? `background-image:url("${String(u).replace(/"/g, "%22")}")` : "";
const uid6 = () => Math.random().toString(36).slice(2, 8);
const app = $("#app");
// Pfade: in WordPress setzt das Plugin window.LTE (admin-ajax, Plugin-Assets, Upload-Ordner); sonst Standalone-Installation
const CFG = Object.assign({ api: "api.php?", assets: "assets/", uploads: "uploads/" }, window.LTE || {});
const ROOT = document.getElementById("lte-app") || document.body;
// Nach oben – in WordPress nur bis zum Anfang der App (Kopfzeile des Themes bleibt), Standalone ganz nach oben
function toTop() { if (ROOT === document.body) return toTop(); const t = ROOT.getBoundingClientRect().top; if (t < 0) window.scrollTo(0, Math.max(0, window.scrollY + t - 16)); }
function fmtDate(s) { if (!s) return ""; const d = new Date(String(s).length <= 10 ? s + "T12:00" : String(s).replace(" ", "T")); return isNaN(d) ? s : d.toLocaleDateString("de-AT", { weekday: "short", day: "2-digit", month: "2-digit", year: "numeric" }); }
function fmtDateTime(s) { if (!s) return ""; const d = new Date(String(s).replace(" ", "T")); return isNaN(d) ? s : d.toLocaleString("de-AT", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" }); }
function fmtMD(md) { if (!md) return ""; const [m, d] = md.split("-"); return `${d}.${m}.`; }
function isoDate(d) { return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`; }
function debounce(fn, ms) { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; }
/* ab 2.6.0: Kontakt und Datenschutz-Link aus dem Ledermair Suite Core */
function KT() { return (S.cfg && S.cfg.kontakt) || { firma: "Ledermair Reisen", telefon: "05242 66 3 55", email: "reisen@ledermair.at" }; }
function dsCheck(id, checked) {
  const url = (S.cfg && S.cfg.datenschutz) || "";
  const link = url ? `<a href="${esc(url)}" data-ldm-recht="datenschutz" target="_blank" rel="noopener">Datenschutzerklärung</a>` : "Datenschutzerklärung";
  return `<label class="check"><input type="checkbox" id="${id}" ${checked ? "checked" : ""}> Ich habe die ${link} gelesen und bin einverstanden, dass meine Angaben zur Bearbeitung der Anfrage gespeichert werden. *</label>`;
}
function note(type, text) { return `<div class="note ${type} small">${esc(text)}</div>`; }
function toast(text, type = "ok") {
  let el = $("#toast"); if (!el) { el = document.createElement("div"); el.id = "toast"; el.setAttribute("role", "status"); ROOT.appendChild(el); }
  el.className = "toast " + type; el.textContent = text; el.hidden = false;
  clearTimeout(el._t); el._t = setTimeout(() => { el.hidden = true; }, 3500);
}
async function copyText(t, msgEl, selEl) {
  try { await navigator.clipboard.writeText(t); if (msgEl) msgEl.textContent = "Kopiert."; }
  catch (e) { if (selEl) { const r = document.createRange(); r.selectNodeContents(selEl); const sl = getSelection(); sl.removeAllRanges(); sl.addRange(r); } if (msgEl) msgEl.textContent = "Text markiert – mit Strg+C kopieren."; }
}
function downloadText(name, text) {
  const a = document.createElement("a"); a.href = URL.createObjectURL(new Blob([text], { type: "text/plain;charset=utf-8" }));
  a.download = name; document.body.appendChild(a); a.click(); setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 500);
}

/* ---------- Server-Schnittstelle ---------- */
const API = {
  csrf: "",
  async req(method, r, body, params) {
    const qs = new URLSearchParams({ r, ...(params || {}) });
    const opt = { method, headers: { "Accept": "application/json" }, credentials: "same-origin" };
    if (method === "POST") {
      opt.headers["X-CSRF-Token"] = API.csrf;
      if (body instanceof FormData) opt.body = body;
      else { opt.headers["Content-Type"] = "application/json"; opt.body = JSON.stringify(body || {}); }
    }
    let res, j;
    try { res = await fetch(CFG.api + qs, opt); j = await res.json(); }
    catch (e) { throw new Error("Keine Verbindung zum Server. Bitte erneut versuchen."); }
    if (j && j.csrf) API.csrf = j.csrf;
    if (!res.ok || j.ok === false) {
      if (res.status === 401 && S.user) { S.user = null; renderNav(); }
      const err = new Error(j?.error || "Unbekannter Fehler."); err.status = res.status; err.data = j; throw err;
    }
    return j;
  },
  get(r, params) { return API.req("GET", r, null, params); },
  post(r, body) { return API.req("POST", r, body); },
  async upload(file, kind) { const fd = new FormData(); fd.append("file", file); fd.append("kind", kind); return API.req("POST", "upload", fd); },
};

/* ---------- Zustand ---------- */
const S = {
  cfg: null, user: null, tarif: null, partners: [], loaded: false,
  q: { geo: null, text: "", pax: 30, date: "", cat: "", search: "", land: "", sort: "" },
  matrix: null, matrixKey: "", routes: {},
  view: "", detail: null, calc: null, sent: null, photoIdx: 0,
  pedit: null, form: null, mine: null,
  bTab: "", bEdit: null,
};
const can = p => !!S.user && S.user.perms.includes(p);
try { const sv = JSON.parse(localStorage.getItem("lm-q") || "null"); if (sv) { S.q.pax = sv.pax || 30; if (sv.geo && isFinite(sv.geo.lat)) { S.q.geo = sv.geo; S.q.text = sv.geo.label; } } } catch (e) {}
// Bildnachweis: „Foto: Urheber · Lizenz“ (verlinkt) bzw. Vermerk „KI-generiert“
function creditHtml(m, short) {
  if (!m) return "";
  const lic = m.lic && !m.ai ? (m.licUrl ? `<a href="${esc(m.licUrl)}" target="_blank" rel="noopener">${esc(m.lic)}</a>` : esc(m.lic)) : "";
  const by = m.by ? (m.src && !short ? `<a href="${esc(m.src)}" target="_blank" rel="noopener">${esc(m.by)}</a>` : esc(m.by)) : "";
  const parts = [m.ai ? "KI-generiert" : "", by ? (m.ai ? by : "Foto: " + by) : "", short ? (m.lic && !m.ai ? esc(m.lic) : "") : lic].filter(Boolean);
  return parts.join(" · ");
}
const aiBadge = m => m?.ai ? `<span class="ai-badge">KI-generiert</span>` : "";
function saveQ() { try { localStorage.setItem("lm-q", JSON.stringify({ pax: S.q.pax, geo: S.q.geo })); } catch (e) {} }

const CATS = ["Bergbahn & Aussicht", "Museum & Ausstellung", "Natur & Wandern", "Schaubetrieb & Kulinarik", "Familie & Freizeit", "Kultur & Brauchtum", "Führung & Erlebnis", "Sonstiges"];
// Firmen-Incentives: Themen (Schlüssel wie in app/bootstrap.php)
const INC_THEMES = { teambuilding: "Teambuilding", vertrieb: "Vertrieb & Belohnung", technik: "Technik & Handwerk", kulinarik: "Kulinarik", wein: "Wein", feiern: "Feiern & Events", tagung: "Kongress & Tagung" };
const SETTINGS = { indoor: "Indoor", outdoor: "Outdoor", beides: "Indoor & Outdoor" };
const isInc = p => p?.kind === "incentive";
// Wörter je Art: Ausflugsziel vs. Firmen-Incentive
const W = p => p?.kind === "tour" ? { ding: "Tour", eintritt: "Eintritt", liste: "Touren", hash: "#touren" } : isInc(p) ? { ding: "Angebot", eintritt: "Programm", liste: "Firmen-Incentives", hash: "#incentives" } : { ding: "Ausflugsziel", eintritt: "Eintritt", liste: "Ausflugsziele", hash: "#ausflugsziele" };
const DAYS = ["Mo", "Di", "Mi", "Do", "Fr", "Sa", "So"];
const DAYS_LONG = ["Montag", "Dienstag", "Mittwoch", "Donnerstag", "Freitag", "Samstag", "Sonntag"];
const LAND = { AT: "Österreich", DE: "Deutschland", IT: "Italien" };
/* ---------- Orte & Länder ---------- */
const PLACE_MAP = new Map(PLACES.map(p => [p[0].toLowerCase(), { name: p[0], lat: p[1], lng: p[2], land: p[3], kreis: p[4] }]));
const PLZ_TO_TOWN = {}; Object.entries(PLZ).forEach(([t, z]) => { (PLZ_TO_TOWN[z] = PLZ_TO_TOWN[z] || []).push(t); });
const findPlace = n => n ? PLACE_MAP.get(String(n).trim().toLowerCase()) || null : null;
function placeGeo(pl) { return pl ? { label: pl.name, lat: pl.lat, lng: pl.lng, land: pl.land, town: pl.name.replace(/ \(.*\)$/, ""), zip: PLZ[pl.name] || "", street: "", src: "liste" } : null; }
// Grobe Grenzlinien (Längengrad, Breitengrad): nördlich DE-Linie = Deutschland, südlich IT-Linie = Italien
const DE_LINE = [[9.5,47.56],[9.6,47.55],[10.0,47.48],[10.2,47.27],[10.45,47.55],[10.6,47.56],[10.9,47.48],[10.98,47.42],[11.1,47.40],[11.25,47.40],[11.4,47.47],[11.6,47.58],[11.85,47.60],[12.0,47.62],[12.12,47.60],[12.19,47.60],[12.20,47.72],[12.35,47.69],[12.5,47.68],[12.75,47.67],[12.85,47.55],[13.02,47.50],[13.035,48.10],[13.4,48.35],[13.7,48.55],[14.0,48.75],[17.5,48.75]];
const IT_LINE = [[9.0,46.85],[10.45,46.85],[10.75,46.78],[11.1,46.91],[11.35,46.98],[11.5,47.0],[11.75,46.97],[12.0,46.98],[12.1,47.07],[12.2,46.9],[12.3,46.78],[12.6,46.65],[13.0,46.6],[13.7,46.52],[17.5,46.5]];
function lineAt(L, x) { if (x <= L[0][0]) return L[0][1]; for (let i = 0; i < L.length - 1; i++) { const [a, b] = [L[i], L[i + 1]]; if (x <= b[0]) return a[1] + (b[1] - a[1]) * (x - a[0]) / ((b[0] - a[0]) || 1); } return L[L.length - 1][1]; }
function landOf(lat, lng) { return lat > lineAt(DE_LINE, lng) ? "DE" : lat < lineAt(IT_LINE, lng) ? "IT" : "AT"; }
function hav(a, b) { const R = 6371, t = x => x * Math.PI / 180, dLa = t(b.lat - a.lat), dLo = t(b.lng - a.lng); const h = Math.sin(dLa / 2) ** 2 + Math.cos(t(a.lat)) * Math.cos(t(b.lat)) * Math.sin(dLo / 2) ** 2; return 2 * R * Math.asin(Math.sqrt(h)); }
function kmShares(legs) {
  const acc = { AT: 0, DE: 0, IT: 0 }; let tot = 0;
  for (const [a, b, w] of legs) { const dist = hav(a, b); const n = Math.max(4, Math.ceil(dist / 2));
    for (let k = 0; k < n; k++) { const t = (k + .5) / n; acc[landOf(a.lat + (b.lat - a.lat) * t, a.lng + (b.lng - a.lng) * t)] += dist / n * w; } tot += dist * w; }
  if (!tot) return { AT: 1, DE: 0, IT: 0 }; Object.keys(acc).forEach(k => acc[k] /= tot); return acc;
}

/* ---------- Tarife ---------- */
const DEFAULT_TARIF = { depot: "Schwaz", depotGeo: { lat: 47.3445, lng: 11.7084, label: "Schwaz" }, mwst: 10, mwstDE: 20, mwstIT: 0, roadFactor: 1.3, speed: 60, ruest: 0.5, autobahn: 50,
  maxLenk: 10, pauseNach: 4.5, pauseDauer: 0.75, maxEinsatz: 15, minEinsatz: 5, fahrer2Std: 35, nachtVon: 0, nachtBis: 5, nachtProzent: 50,
  wochentag: [0, 0, 0, 0, 10, 15, 10],
  busse: [{ id: "b1", name: "Kleinbus", seats: 19, grund: 90, km: 1.4, std: 42, min: 290, maut: 0.2 }, { id: "b2", name: "Midibus", seats: 35, grund: 120, km: 1.7, std: 48, min: 390, maut: 0.3 },
    { id: "b3", name: "Reisebus", seats: 50, grund: 150, km: 2.0, std: 54, min: 490, maut: 0.35 }, { id: "b4", name: "Großraumbus", seats: 78, grund: 190, km: 2.5, std: 62, min: 650, maut: 0.4 }],
  sondermaut: [{ id: "s1", name: "Brennerautobahn A13", betrag: 0, orte: ["Matrei am Brenner", "Steinach am Brenner", "Gries am Brenner", "Sterzing", "Brixen", "Bozen", "Meran", "Bruneck"] },
    { id: "s2", name: "Felbertauernstraße", betrag: 0, orte: ["Matrei in Osttirol", "Virgen", "Kals am Großglockner", "St. Jakob in Defereggen", "Lienz", "Sillian"] },
    { id: "s3", name: "Arlbergtunnel", betrag: 0, orte: ["Bludenz", "Bregenz"] }] };
function normalizeTarif(t) {
  const o = { ...DEFAULT_TARIF, ...(t || {}) };
  if (!o.depotGeo || !isFinite(o.depotGeo.lat)) o.depotGeo = placeGeo(findPlace(o.depot)) || DEFAULT_TARIF.depotGeo;
  o.busse = (o.busse || []).map((b, i) => ({ maut: 0, ...b, id: b.id || ("b" + (i + 1)) }));
  const w = Array.isArray(o.wochentag) ? o.wochentag : []; o.wochentag = [0, 1, 2, 3, 4, 5, 6].map(i => num(w[i]) ?? 0);
  o.sondermaut = (Array.isArray(t?.sondermaut) ? t.sondermaut : DEFAULT_TARIF.sondermaut).map((r, i) => ({ ...r, id: r.id || ("s" + (i + 1)), orte: Array.isArray(r.orte) ? r.orte : String(r.orte || "").split(",").map(x => x.trim()).filter(Boolean) }));
  return o;
}

/* ---------- Berechnung ---------- */
// Lenk- und Einsatzzeiten: Pause nach 4,5 h je Fahrtrichtung, max. 10 h Lenkzeit, max. 15 h Einsatz (sonst zweiter Fahrer), mind. 5 h Einsatz
function lenk(T, drive, stay) {
  const pn = T.pauseNach || 4.5, pd = T.pauseDauer ?? 0.75, leg = drive / 2;
  const pausen = 2 * Math.max(0, Math.ceil(leg / pn - 1e-9) - 1), pauseH = pausen * pd;
  const raw = Math.ceil((drive + pauseH + stay + (T.ruest || 0)) * 2) / 2;
  const einsatz = Math.max(T.minEinsatz || 0, raw);
  const grund = drive > (T.maxLenk || 10) ? "lenk" : raw > (T.maxEinsatz || 15) ? "einsatz" : null;
  return { einsatz, raw, pausen, pauseH, zweiter: !!grund, grund, minApplied: einsatz > raw };
}
// Stunden im Nachtfenster (z. B. 0–5 Uhr) innerhalb des Einsatzes, Zeiten in Stunden ab Mitternacht des Reisetags
function nachtStunden(T, start, dauer) {
  const von = T.nachtVon ?? 0, bis = T.nachtBis ?? 5; if (bis <= von || dauer <= 0) return 0; let h = 0;
  for (let d = -1; d <= 2; d++) { const a = d * 24 + von, b = d * 24 + bis; h += Math.max(0, Math.min(start + dauer, b) - Math.max(start, a)); }
  return Math.round(h * 100) / 100;
}
// Buspreis je Fahrzeug (netto): Grund + km + Stunden, Wochentags- und Nachtzuschlag, Rabatt, Maut, Sondermaut, 2. Fahrer; dann USt.
function busCost(T, bus, n, km, einsatz, dateStr, placeNames, zweiter, x = {}) {
  const base = Math.max(bus.min || 0, (bus.grund || 0) + km * (bus.km || 0) + einsatz * (bus.std || 0));
  let wd = null; if (dateStr) { const d = new Date(dateStr + "T12:00"); if (!isNaN(d)) wd = (d.getDay() + 6) % 7; }
  const pct = wd != null ? (T.wochentag?.[wd] || 0) : 0, zuschlag = base * pct / 100;
  const nachtH = x.nachtH || 0, nacht = nachtH * (bus.std || 0) * (T.nachtProzent ?? 0) / 100;
  const rb = x.rabatt; let rabatt = 0;
  if (rb) { if (rb.typ === "freiKm") rabatt = Math.min(rb.wert || 0, km) * (bus.km || 0);
    else if (rb.typ === "anfahrt") rabatt = (x.anfahrtKm || 0) * (bus.km || 0) + (x.anfahrtH ?? (x.anfahrtKm || 0) / (T.speed || 60)) * (bus.std || 0);
    else if (rb.typ === "prozent") rabatt = (base + zuschlag + nacht) * Math.min(100, rb.wert || 0) / 100;
    rabatt = Math.min(rabatt, base + zuschlag + nacht); }
  const mautKmAnteil = x.tollKm != null ? Math.round(x.tollKm) : Math.round(km * (x.atShare ?? 1) * (T.autobahn ?? 0) / 100), mautKm = mautKmAnteil * (bus.maut || 0);
  const names = placeNames.filter(Boolean).map(v => String(v).toLowerCase());
  const sonder = (T.sondermaut || []).filter(r => r.betrag > 0 && (r.orte || []).some(o => names.includes(String(o).toLowerCase())));
  const sonderSum = sonder.reduce((a, r) => a + r.betrag, 0);
  const fahrer2 = zweiter ? einsatz * (T.fahrer2Std || 0) : 0;
  const net = (base + zuschlag + nacht - rabatt + mautKm + sonderSum + fahrer2) * n, f = 1 + (x.vat ?? T.mwst ?? 0) / 100;
  return { base, wd, pct, zuschlag, nachtH, nacht, rabatt, rb, mautKmAnteil, mautKm, sonder, sonderSum, fahrer2, net, gross: net * f, f };
}
/* ---------- Eintrittstarife ----------
   Jedes Ausflugsziel legt beliebig viele Tarife an: erwachsene | senioren | kinder (Alter oder Größe von–bis) | ermaessigt (Schüler:innen, Studierende, Menschen mit Behinderung, weitere) | eigen.
   preis = null bedeutet „auf Anfrage“. */
const TARIF_TYPEN = { erwachsene: "Erwachsene", senioren: "Senior:innen", kinder: "Kinder", ermaessigt: "Ermäßigt", eigen: "Eigener Tarif" };
const ERM_GRUPPEN = { schueler: "Schüler:innen", student: "Studierende", behinderung: "Menschen mit Behinderung" };
function tarifLabel(t) {
  if (t.label) return t.label;
  if (t.typ === "senioren") return "Senior:innen" + (t.ab ? ` ab ${t.ab} Jahren` : "");
  if (t.typ === "kinder") { const u = t.kriterium === "groesse" ? " cm" : " Jahre"; return "Kinder" + (t.von != null || t.bis != null ? ` ${t.von ?? 0}–${t.bis ?? "…"}${u}` : ""); }
  if (t.typ === "ermaessigt") { const g = [...(t.gruppen || []).map(x => ERM_GRUPPEN[x]).filter(Boolean), ...(t.weitere ? [t.weitere] : [])]; return "Ermäßigt" + (g.length ? ` (${g.join(", ")})` : ""); }
  return TARIF_TYPEN[t.typ] || "Tarif";
}
// Alte Felder (adult/child/senior) in die Tarifliste umwandeln
function legacyTarife(pr) {
  const out = [], age = String(pr.childAge || "");
  if (pr.adult != null) out.push({ id: "a", typ: "erwachsene", preis: pr.adult });
  if (pr.senior != null) out.push({ id: "s", typ: "senioren", preis: pr.senior });
  if (pr.child != null) {
    let von = null, bis = null; const yr = age.match(/(19|20)\d\d\D+((19|20)\d\d)/), rg = age.match(/(\d+)\s*[–-]\s*(\d+)/), up = age.match(/bis\s*(\d+)/i);
    if (yr) { const a = parseInt(yr[0]), b = parseInt(yr[2]); von = 2026 - b; bis = 2026 - a; } else if (rg) { von = +rg[1]; bis = +rg[2]; } else if (up) { von = 0; bis = +up[1]; }
    out.push({ id: "k", typ: "kinder", kriterium: "alter", von, bis, preis: pr.child });
    const fr = age.match(/(?:unter|bis)\s*(\d+)[^,]*frei/i);
    if (fr && pr.child > 0) out.push({ id: "k0", typ: "kinder", kriterium: "alter", von: 0, bis: /unter/i.test(fr[0]) ? +fr[1] - 1 : +fr[1], preis: 0 });
  }
  return out;
}
const tarifeOf = p => { const pr = p.prices || {}; return Array.isArray(pr.tarife) ? pr.tarife : legacyTarife(pr); };
// Standard-Tarif für die Übersicht: Erwachsene, sonst erster Tarif
const defaultTarif = list => list.find(t => t.typ === "erwachsene") || list[0] || null;
// Teilnehmerzahlen aus q.counts (je Tarif-ID); ohne Tarife zählt „_“
function defaultCounts(p, pax) { const t = defaultTarif(tarifeOf(p)); return { [t ? t.id : "_"]: pax }; }
function paxOf(p, q) { return Object.values(q.counts || {}).reduce((a, n) => a + (+n || 0), 0); }

/**
 * Gesamtpreis für ein Ausflugsziel.
 * route (optional, von OpenRouteService): {anfahrt_km, anfahrt_h, ziel_km, ziel_h, share?, toll_km_at?} – je eine Richtung.
 * Ohne Route: Luftlinie × Straßenfaktor.
 */
function calc(p, q, T, route) {
  const s = q.geo, dep = T.depotGeo;
  const pax = paxOf(p, q);
  const busse = [...(T.busse || [])].filter(b => b.seats > 0).sort((a, b) => a.seats - b.seats);
  if (!s || !isFinite(s.lat) || p.lat == null || pax < 1 || !busse.length || !dep) return null;
  const d = { lat: p.lat, lng: p.lng }, rf = T.roadFactor || 1.3, sp = T.speed || 60;
  let kmAnfahrt, kmZiel, hAnfahrt, hZiel, routing = "luftlinie";
  // Unplausible Routen (kürzer als die Luftlinie) ignorieren
  if (route && (route.ziel_km == null || route.anfahrt_km == null || route.ziel_km < hav(s, d) * 0.9 - 1 || route.anfahrt_km < hav(dep, s) * 0.9 - 1)) route = null;
  if (route) {
    kmAnfahrt = route.anfahrt_km; kmZiel = route.ziel_km; hAnfahrt = route.anfahrt_h ?? kmAnfahrt / sp; hZiel = route.ziel_h ?? kmZiel / sp; routing = route.share ? "route" : "matrix";
  } else { kmAnfahrt = hav(dep, s) * rf; kmZiel = hav(s, d) * rf; hAnfahrt = kmAnfahrt / sp; hZiel = kmZiel / sp; }
  const sh = route?.share || kmShares([[dep, s, 2], [s, d, 2]]);
  const vat = sh.AT * (T.mwst ?? 10) + sh.DE * (T.mwstDE ?? 0) + sh.IT * (T.mwstIT ?? 0);
  const km = Math.max(10, Math.round(2 * kmAnfahrt + 2 * kmZiel));
  const drive = 2 * (hAnfahrt + hZiel);
  const stay = q.hours ?? (p.stay || 3);
  const L = lenk(T, drive, stay), einsatz = L.einsatz;
  const maxS = busse[busse.length - 1].seats, nAuto = Math.ceil(pax / maxS), per = Math.ceil(pax / nAuto);
  const auto = busse.find(b => b.seats >= per) || busse[busse.length - 1];
  const pick = q.busId ? busse.find(b => b.id === q.busId && b.seats > auto.seats) : null;
  const bus = pick || auto, n = pick ? Math.ceil(pax / bus.seats) : nAuto;
  // Dienstbeginn = Abfahrt am Startort − Anfahrt ab Betriebshof − halbe Rüstzeit
  const tm = /^(\d{1,2}):(\d{2})/.exec(q.time || ""); const abf = tm ? (+tm[1]) + (+tm[2]) / 60 : null;
  const nachtH = abf != null ? nachtStunden(T, abf - hAnfahrt - (T.ruest || 0) / 2, einsatz) : 0;
  const tollKm = route?.toll_km_at != null ? 2 * route.toll_km_at : null;
  const bc = busCost(T, bus, n, km, einsatz, q.date, [s.town, s.label, p.town], L.zweiter,
    { nachtH, rabatt: q.rabatt || null, anfahrtKm: Math.round(2 * kmAnfahrt), anfahrtH: 2 * hAnfahrt, atShare: sh.AT, vat, tollKm });
  // Eintritt je Tarif; Gruppenpreis deckelt alle Tarife; Freiplätze werden mit dem günstigsten bezahlten Tarif verrechnet
  const pr = p.prices || {}, tarife = tarifeOf(p);
  const group = pr.groupMin && pr.groupPrice != null && pax >= pr.groupMin;
  const lines = []; let entryOpen = !tarife.length, cheapest = null;
  for (const t of tarife) {
    const cnt = +(q.counts?.[t.id]) || 0; if (!cnt) continue;
    if (t.preis == null) { entryOpen = true; lines.push([`${cnt} × ${tarifLabel(t)}`, null]); continue; }
    const pp = group ? Math.min(t.preis, pr.groupPrice) : t.preis;
    if (pp > 0) cheapest = cheapest == null ? pp : Math.min(cheapest, pp);
    lines.push([`${cnt} × ${tarifLabel(t)}${group && pp < t.preis ? " (Gruppenpreis)" : ""} à ${eur2(pp)}`, cnt * pp]);
  }
  const free = pr.freePer && cheapest ? Math.floor(pax / pr.freePer) : 0;
  if (free) lines.push([`${free} ${free > 1 ? "Freiplätze" : "Freiplatz"} (1 je ${pr.freePer})`, -free * cheapest]);
  const entry = Math.max(0, lines.reduce((a, l) => a + (l[1] || 0), 0));
  const park = p.busParking && p.parkFee > 0 ? p.parkFee * n : 0;
  const total = bc.gross + entry + park;
  return { routing, park, sh, vat, kmLand: { AT: Math.round(km * sh.AT), DE: Math.round(km * sh.DE), IT: Math.round(km * sh.IT) }, pax, km, drive, einsatz, stay, bus, n, auto, busse, bc,
    busGross: bc.gross, entryLines: lines, entry, total, perPerson: total / pax, L, entryOpen, tarife };
}
function openInfo(p, dateStr) {
  if (!dateStr || !p.hours || p.hours.mode === "vereinbarung") return null;
  const d = new Date(dateStr + "T12:00"); if (isNaN(d)) return null;
  const md = dateStr.slice(5), h = p.hours; let days = h.days, season = null;
  if (h.mode === "saisonal") {
    const ss = (h.seasons || []).filter(s => s.from && s.to);
    season = ss.find(s => s.from <= s.to ? (md >= s.from && md <= s.to) : (md >= s.from || md <= s.to));
    if (ss.length && !season) return { open: false, why: "außerhalb der Saison" };
    if (season?.days?.length === 7) days = season.days;
  }
  const day = (days || [])[(d.getDay() + 6) % 7];
  if (day && !day.open) return { open: false, why: `${DAYS[(d.getDay() + 6) % 7]} Ruhetag` };
  return { open: true, from: day?.from, to: day?.to };
}
// Ausflugsziel aus der API in ein flaches Objekt (Felder aus data oben)
function flat(p) { return { ...(p.data || {}), id: p.id, name: p.name, lat: p.lat, lng: p.lng, logo: p.logo, photos: p.photos || [], photoInfo: p.photoInfo || (p.photos || []).map(url => ({ url })), status: p.status, ownerId: p.ownerId, updatedAt: p.updatedAt }; }
/* ---------- Adresssuche mit Autovervollständigung ----------
   Lokale Ortsliste (sofort) + OpenRouteService (Straßen & Hausnummern), wenn ein API-Schlüssel hinterlegt ist. */
function localMatches(text, max = 6) {
  const t = text.trim().toLowerCase(); if (t.length < 2) return [];
  const starts = [], inc = [];
  for (const p of PLACES) { const n = p[0].toLowerCase(); if (n.startsWith(t)) starts.push(p); else if (inc.length < max && n.includes(t)) inc.push(p); if (starts.length >= max) break; }
  // PLZ-Suche
  const z = PLZ_TO_TOWN[t]; const byZip = z ? z.map(n => PLACES.find(p => p[0] === n)).filter(Boolean) : [];
  return [...byZip, ...starts, ...inc].slice(0, max).map(p => ({ ...placeGeo(findPlace(p[0])), sub: [PLZ[p[0]], p[4], LAND[p[3]]].filter(Boolean).join(" · ") }));
}
/**
 * Macht aus einem Eingabefeld eine Adresssuche.
 * opts.mode: "town" (Orte reichen) | "address" (Straßen bevorzugt); opts.onPick(geo|null)
 */
function geoInput(inp, opts = {}) {
  const wrap = document.createElement("div"); wrap.className = "ac"; inp.parentNode.insertBefore(wrap, inp); wrap.appendChild(inp);
  const list = document.createElement("ul"); list.className = "ac-list"; list.setAttribute("role", "listbox"); list.hidden = true;
  const lid = "ac-" + uid6(); list.id = lid; wrap.appendChild(list);
  inp.setAttribute("autocomplete", "off"); inp.setAttribute("role", "combobox"); inp.setAttribute("aria-autocomplete", "list"); inp.setAttribute("aria-controls", lid); inp.setAttribute("aria-expanded", "false");
  let items = [], active = -1, seq = 0;
  const show = () => {
    list.innerHTML = items.map((it, i) => `<li role="option" id="${lid}-${i}" aria-selected="${i === active}" data-i="${i}"><b>${esc(it.label)}</b>${it.sub ? `<span>${esc(it.sub)}</span>` : ""}</li>`).join("");
    list.hidden = !items.length; inp.setAttribute("aria-expanded", String(!!items.length));
    if (active >= 0) inp.setAttribute("aria-activedescendant", `${lid}-${active}`); else inp.removeAttribute("aria-activedescendant");
  };
  const pick = it => { inp.value = it.label; items = []; show(); inp.removeAttribute("aria-invalid"); opts.onPick && opts.onPick(it); };
  const remote = debounce(async (text, my) => {
    if (!S.cfg?.ors || text.trim().length < 3) return;
    try { const j = await API.get("geo/search", { q: text });
      if (my !== seq) return;
      const r = (j.items || []).map(x => ({ ...x, src: "ors", sub: [x.zip, x.town !== x.label ? x.town : "", LAND[x.land]].filter(Boolean).join(" · ") }));
      const loc = items.filter(i => i.src === "liste");
      items = (opts.mode === "address" ? [...r, ...loc] : [...loc, ...r.filter(x => x.layer !== "locality" || !loc.some(l => l.town === x.town))]).slice(0, 9); active = -1; show();
    } catch (e) {}
  }, 280);
  inp.addEventListener("input", () => {
    const v = inp.value; seq++;
    const exact = findPlace(v);
    opts.onPick && opts.onPick(exact ? placeGeo(exact) : null, true);
    items = localMatches(v); active = -1; show(); remote(v, seq);
  });
  inp.addEventListener("keydown", e => {
    if (list.hidden) return;
    if (e.key === "ArrowDown") { e.preventDefault(); active = Math.min(items.length - 1, active + 1); show(); }
    else if (e.key === "ArrowUp") { e.preventDefault(); active = Math.max(0, active - 1); show(); }
    else if (e.key === "Enter" && active >= 0) { e.preventDefault(); pick(items[active]); }
    else if (e.key === "Escape") { items = []; show(); }
  });
  list.addEventListener("mousedown", e => { const li = e.target.closest("li[data-i]"); if (li) { e.preventDefault(); pick(items[+li.dataset.i]); } });
  inp.addEventListener("blur", () => setTimeout(() => { items = []; show(); }, 150));
  return { setValue(v) { inp.value = v || ""; } };
}
/* ---------- Katalog ---------- */
const approvedPartners = (kind = S.kind || "ziel") => S.partners.filter(p => p.status === "approved" && (p.kind === "incentive" || p.kind === "tour" ? p.kind : "ziel") === kind);
async function loadPartners() {
  try { const j = await API.get("partners"); S.partners = j.partners.map(flat); S.loaded = true; }
  catch (e) { S.loadErr = e.message; S.loaded = true; }
}
// Entfernungen per OpenRouteService-Matrix (Betriebshof→Start, Start→alle Ziele)
const loadMatrix = debounce(async () => {
  const g = S.q.geo; if (!S.cfg.ors || !g) return;
  const list = approvedPartners().filter(p => p.lat != null);
  const key = `${g.lat.toFixed(4)},${g.lng.toFixed(4)}|${list.map(p => p.id).join(",")}`;
  if (key === S.matrixKey || !list.length) return;
  S.matrixKey = key;
  try { const j = await API.post("matrix", { from: g, to: list.map(p => ({ id: p.id, lat: p.lat, lng: p.lng })) }); if (S.matrixKey === key) { S.matrix = j.matrix; renderGrid(); } }
  catch (e) {}
}, 400);
function matrixRoute(p) {
  const m = S.matrix, it = m?.items?.[String(p.id)];
  if (!m || !it || m.anfahrt_km == null || !S.matrixKey.startsWith(`${S.q.geo?.lat.toFixed(4)},${S.q.geo?.lng.toFixed(4)}`)) return null;
  return { anfahrt_km: m.anfahrt_km, anfahrt_h: m.anfahrt_h, ziel_km: it.km, ziel_h: it.h };
}

function renderCatalog(kind = "ziel") {
  const q = S.q, inc = kind === "incentive";
  if (S.kind !== kind) { S.kind = kind; q.cat = ""; S.matrixKey = ""; S.matrix = null; }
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
  geoInput($("#q-start"), { mode: "town", onPick: (g, typing) => { S.q.geo = g; S.q.text = $("#q-start").value; if (!typing || g) { saveQ(); loadMatrix(); } renderGrid(); } });
  $("#q-pax").addEventListener("input", e => { S.q.pax = Math.max(0, parseInt(e.target.value) || 0); saveQ(); renderGrid(); });
  ["input", "change"].forEach(ev => $("#q-date").addEventListener(ev, e => { if (S.q.date === e.target.value) return; S.q.date = e.target.value; renderGrid(); }));
  $("#q-text").addEventListener("input", e => { S.q.search = e.target.value; renderGrid(); });
  $("#filters").addEventListener("click", e => { const b = e.target.closest("button[data-cat]"); if (!b) return; S.q.cat = b.dataset.cat;
    $$("#filters button").forEach(x => x.setAttribute("aria-pressed", x.dataset.cat === S.q.cat)); renderGrid(); });
  $("#q-land").addEventListener("click", e => { const b = e.target.closest("button[data-land]"); if (!b) return; S.q.land = b.dataset.land;
    $$("#q-land button").forEach(x => x.setAttribute("aria-pressed", x.dataset.land === S.q.land)); renderGrid(); });
  $("#q-sort").addEventListener("change", e => { S.q.sort = e.target.value; renderGrid(); });
  renderGrid(); loadMatrix();
}
const LAND_ORDER = { AT: 0, DE: 1, IT: 2 };
// Straßen-km vom Startort zum Ziel: OpenRouteService-Matrix, sonst Luftlinie × Umwegfaktor
function distKm(p) {
  if (!S.q.geo || p.lat == null) return null;
  const r = matrixRoute(p); if (r && r.ziel_km != null) return r.ziel_km;
  return hav(S.q.geo, { lat: p.lat, lng: p.lng }) * (S.tarif?.roadFactor || 1.3);
}
function renderGrid() {
  const g = $("#grid"); if (!g) return;
  if (!S.loaded) { g.innerHTML = `<div class="note">Ausflugsziele werden geladen …</div>`; return; }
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
  const T = S.tarif;
  const rows = list.map(p => ({ p, c: S.q.geo ? calc(p, { geo: S.q.geo, counts: defaultCounts(p, S.q.pax), hours: null, date: S.q.date }, T, matrixRoute(p)) : null, km: distKm(p) }));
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
        <div class="price">${c ? `<span class="small muted">${c.pax} Pers. · ${c.n > 1 ? c.n + " × " : ""}${esc(c.bus.name)}<br>gesamt ca. ${eur(c.total)}${c.entryOpen ? `<br>zzgl. ${inc ? "Programm" : "Eintritt"} auf Anfrage` : ""}</span><span><b class="num">${eur(c.perPerson)}</b><span class="small muted"> p. P.</span></span>`
          : `<span class="small muted">${S.q.text ? "Startort aus der Liste wählen" : "Startort eingeben für den Richtpreis"}</span><span class="small" style="color:var(--red);font-weight:600">Details →</span>`}</div>
      </div></a>`;
  }).join("")}</div>`;
}
/* ---------- Detailseite & Preisrechner ---------- */
function routeKey(g, p) { return g && p ? `${g.lat.toFixed(4)},${g.lng.toFixed(4)}>${p.id}` : ""; }
function currentRoute(p) { const k = routeKey(S.calc?.geo, p); return (k && S.routes[k]) || (S.calc?.geo === S.q.geo ? matrixRoute(p) : null); }
async function loadRoute(p, fromMap) {
  const g = S.calc?.geo; const k = routeKey(g, p);
  if (!k || !S.cfg.ors || S.routes[k] !== undefined) return;
  S.routes[k] = null; const st = $("#route-state"); if (st) st.textContent = "Route wird berechnet …";
  try { const j = await API.post("route", { from: g, to: { lat: p.lat, lng: p.lng } }); if (j.route) S.routes[k] = j.route; else delete S.routes[k]; }
  catch (e) { delete S.routes[k]; }
  if (S.detail === p.id) { renderBill(); if (!fromMap && S.mapOk) renderDetailMap(); }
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
  renderDetail(); loadRoute(p);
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
    <div class="row" style="align-items:center">${p.logo ? `<div class="logoprev" style='${cssUrl(p.logo)};width:64px;height:64px'></div>` : ""}${p.short ? `<p style="font-size:calc(1.1 * var(--lte-rem, 1rem));font-weight:600" class="grow">${esc(p.short)}</p>` : ""}</div>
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
      Fragen vorab: <b>${esc(KT().telefon)}</b> oder <b>${esc(KT().email)}</b>.</p>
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
    ${dsCheck("r-ds", c.ds)}
    <p class="small muted">* Pflichtfelder</p>
    <div id="r-msg"></div>
    <button class="btn cta" type="submit" id="r-send">Buchungsanfrage senden →</button>
  </form>`;
  geoInput($("#c-place"), { mode: "address", onPick: (g, typing) => {
    c.geo = g; c.place = $("#c-place").value;
    if (g && !typing) { if (g.street) { c.street = g.street; $("#c-street").value = g.street; } S.q.geo = g; S.q.text = g.label; saveQ(); loadRoute(p); renderDetailMap(); }
    renderBill();
  } });
  const map = { "c-street": "street", "c-date": "date", "c-time": "time" };
  Object.entries(map).forEach(([k, f]) => ["input", "change"].forEach(ev => $("#" + k).addEventListener(ev, e => {
    if (c[f] === e.target.value) return; c[f] = e.target.value; if (f === "date") { S.q.date = c.date; if (c.code) checkCode(); } e.target.removeAttribute("aria-invalid"); renderBill(); })));
  $$("[data-cnt]", el).forEach(inp => inp.addEventListener("input", () => { c.counts[inp.dataset.cnt] = Math.max(0, parseInt(inp.value) || 0); renderBill(); }));
  $("#c-hours").addEventListener("input", e => { c.hours = num(e.target.value) ?? 0; renderBill(); });
  ["name", "org", "email", "phone", "note"].forEach(f => $("#r-" + f).addEventListener("input", e => { c[f] = e.target.value; e.target.removeAttribute("aria-invalid"); }));
  $("#r-copy").addEventListener("change", e => { c.copy = e.target.checked; });
  $("#r-ds")?.addEventListener("change", e => { c.ds = e.target.checked; });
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
function dayStrip(p, c, r) {
  if (!c.date) return null; const d0 = new Date(c.date + "T12:00"); if (isNaN(d0)) return null;
  const today = new Date(); today.setHours(0, 0, 0, 0); const out = [], route = currentRoute(p);
  for (let i = -5; i <= 5; i++) { const d = new Date(d0); d.setDate(d0.getDate() + i); const ds = isoDate(d), wd = (d.getDay() + 6) % 7;
    const past = d < today, oi = openInfo(p, ds), closed = oi && !oi.open;
    const rr = i === 0 ? r : (past || closed ? null : calc(p, { ...c, date: ds }, S.tarif, route));
    out.push({ ds, wd, cur: i === 0, past, closed: closed && i !== 0, label: d.toLocaleDateString("de-AT", { day: "2-digit", month: "2-digit" }), pp: rr?.perPerson, cheap: rr && i !== 0 && rr.total < r.total - 0.5 }); }
  return out;
}
function renderBill() {
  const el = $("#bill"); if (!el) return; const c = S.calc, p = S.dp, T = S.tarif;
  const route = currentRoute(p), r = calc(p, c, T, route), oi = openInfo(p, c.date);
  const warn = [];
  if (oi && !oi.open) warn.push(`An diesem Tag geschlossen (${oi.why}).`);
  if (r && p.maxGroup && r.pax > p.maxGroup) warn.push(`${isInc(p) ? "Das Angebot ist" : "Das Ausflugsziel nimmt Gruppen"} bis ${p.maxGroup} Personen${isInc(p) ? " ausgelegt" : ""}. Wir klären eine Aufteilung.`);
  if (r && isInc(p) && p.minGroup && r.pax < p.minGroup) warn.push(`Das Angebot ist ab ${p.minGroup} Personen buchbar.`);
  if (r && r.L.zweiter) warn.push(`Für diese Fahrt ist ein zweiter Fahrer vorgeschrieben (${r.L.grund === "lenk" ? `Lenkzeit über ${dec(T.maxLenk)} h` : `Einsatzzeit über ${dec(T.maxEinsatz)} h`}). ${T.fahrer2Std > 0 ? "Die Kosten sind im Richtpreis enthalten." : "Die Kosten kalkulieren wir im Angebot."}`);
  const send = $("#r-send");
  if (!r) { el.innerHTML = `<div class="note">${!c.geo ? "Abholort aus der Liste wählen, dann erscheint der Richtpreis." : "Bitte mindestens eine Person angeben."}</div>`; if (send) send.disabled = true; return; }
  if (send) send.disabled = false;
  const b = r.bc, k = r.n * b.f, foto = r.bus.foto ? CFG.uploads + r.bus.foto : null;
  const opts = [r.auto, ...r.busse.filter(x => x.seats > r.auto.seats)].map(bb => ({ b: bb, r: calc(p, { ...c, busId: bb.id }, T, route) })).filter(o => o.r);
  const strip = dayStrip(p, c, r);
  el.innerHTML = `${oi && oi.open ? `<div class="note ok small">Geöffnet${oi.from ? ` ${esc(oi.from)} – ${esc(oi.to)} Uhr` : ""}</div>` : ""}
   ${warn.map(w => `<div class="note warn small">${esc(w)}</div>`).join("")}
   ${opts.length > 1 ? `<div class="label" style="margin-top:10px">Bus wählen</div><div class="busopts" role="radiogroup" aria-label="Bus wählen">${opts.map(o => { const f = o.b.foto ? CFG.uploads + o.b.foto : null, sel = o.b.id === r.bus.id, d = o.r.total - r.total;
      return `<label class="busopt${sel ? " on" : ""}"><input type="radio" name="busopt" value="${esc(o.b.id)}" ${sel ? "checked" : ""}>
        ${f ? `<span class="busimg sm" style='${cssUrl(f)}'></span>` : ""}<span class="grow"><b>${o.r.n > 1 ? o.r.n + " × " : ""}${esc(o.b.name)}</b><span class="small muted" style="display:block">bis ${o.b.seats} Plätze${o.b.id === r.auto.id ? " · passend für Ihre Gruppe" : " · mehr Platz & Komfort"}</span></span>
        <span class="num small" style="font-weight:600;white-space:nowrap">${sel ? eur(o.r.total) : (d >= 0 ? "+ " : "− ") + eur(Math.abs(d))}</span></label>`; }).join("")}</div>`
   : `<div class="busline">${foto ? `<div class="busimg" role="img" aria-label="${esc(r.bus.name)}" style='${cssUrl(foto)}'></div>` : ""}<div><span class="label">Ihr Bus</span><div style="font-weight:700">${r.n > 1 ? r.n + " × " : ""}${esc(r.bus.name)}</div><div class="small muted">bis ${r.bus.seats} Plätze${r.n > 1 ? " je Bus" : ""}</div></div></div>`}
   <div class="bill" style="margin-top:8px">
    <div class="ln"><span>Strecke gesamt inkl. An- und Abfahrt ab ${esc(T.depot)}</span><span>${r.km} km</span></div>
    ${r.kmLand.DE || r.kmLand.IT ? `<div class="ln"><span>davon ${["AT", "DE", "IT"].filter(l => r.kmLand[l]).map(l => `${LAND[l]} ${r.kmLand[l]} km`).join(" · ")}</span><span></span></div>` : ""}
    <div class="ln"><span>Lenkzeit (Hin und Rück)</span><span>ca. ${dec(Math.round(r.drive * 10) / 10)} h</span></div>
    <div class="ln"><span>Einsatzzeit inkl. ${dec(r.stay)} h Aufenthalt${r.L.pausen ? `, ${r.L.pausen} Lenkpause${r.L.pausen > 1 ? "n" : ""}` : ""}${r.L.minApplied ? ` (Mindesteinsatz ${dec(T.minEinsatz)} h)` : ""}</span><span>${dec(r.einsatz)} h</span></div>
    <div class="ln"><span>Busfahrt</span><span>${eur((b.base + b.zuschlag) * k)}</span></div>
    ${b.nacht > 0 ? `<div class="ln"><span>Nachtzuschlag +${dec(T.nachtProzent)} % (${dec(b.nachtH)} h zwischen ${T.nachtVon} und ${T.nachtBis} Uhr)</span><span>${eur(b.nacht * k)}</span></div>` : ""}
    ${b.fahrer2 > 0 ? `<div class="ln"><span>Zweiter Fahrer</span><span>${eur(b.fahrer2 * k)}</span></div>` : ""}
    ${b.rabatt > 0 ? `<div class="ln rabatt"><span>Rabatt ${esc(b.rb.code)} (${esc(rabattText(b.rb))})</span><span>− ${eur(b.rabatt * k)}</span></div>` : ""}
    ${b.mautKm > 0 ? `<div class="ln"><span>Maut, geschätzt (ca. ${b.mautKmAnteil} km mautpflichtig)</span><span>${eur(b.mautKm * k)}</span></div>` : ""}
    ${b.sonder.map(s => `<div class="ln"><span>${esc(s.name)}</span><span>${eur(s.betrag * k)}</span></div>`).join("")}
    ${r.entryLines.map(l => `<div class="ln"><span>${esc(l[0])}</span><span>${l[1] == null ? "auf Anfrage" : eur2(l[1])}</span></div>`).join("")}
    ${r.tarife.length ? "" : `<div class="ln"><span>${W(p).eintritt}</span><span>auf Anfrage</span></div>`}
    ${r.park ? `<div class="ln"><span>Parkgebühr Bus${r.n > 1 ? ` (${r.n} × ${eur2(p.parkFee)})` : ""}</span><span>${eur2(r.park)}</span></div>` : ""}
    <div class="tot"><span class="label">Richtpreis gesamt${r.entryOpen ? ` (zzgl. ${W(p).eintritt} auf Anfrage)` : ""}</span><b>${eur(r.total)}</b></div>
    <div class="pp"><span>pro Person (${r.pax} Pers.)</span><span>${eur2(r.perPerson)}</span></div>
   </div>
   ${strip ? `<div class="label" style="margin-top:14px">Preis pro Person an anderen Tagen</div>
     <div class="daystrip" id="daystrip">${strip.map(x => `<button type="button" class="day${x.cur ? " cur" : ""}${x.cheap ? " cheap" : ""}" data-day="${x.ds}" ${x.cur || x.past || x.closed ? "disabled" : ""} aria-current="${x.cur ? "date" : "false"}">
       <span>${DAYS_LONG[x.wd]}</span><span class="small">${esc(x.label)}</span><b class="num">${x.pp != null ? eur2(x.pp) : x.closed ? "geschlossen" : "–"}</b></button>`).join("")}</div>`
     : `<p class="small muted" style="margin-top:10px">Datum wählen: dann sehen Sie die Preise 5 Tage davor und danach.</p>`}
   <p class="small muted" style="margin-top:8px"><span id="route-state">${r.routing === "route" ? "Strecke per Routenplanung berechnet." : r.routing === "matrix" ? "Strecke per Routenplanung geschätzt." : "Strecke grob über die Luftlinie geschätzt."}</span>
   ${r.kmLand.DE || r.kmLand.IT ? `Buspreise inkl. USt. anteilig nach Strecke: ${["AT", "DE", "IT"].filter(l => r.kmLand[l]).map(l => `${LAND[l]} ${dec(l === "AT" ? T.mwst : l === "DE" ? T.mwstDE : T.mwstIT)} %`).join(", ")}.` : `Buspreise inkl. ${dec(T.mwst)} % USt.`}
   Unverbindliche Schätzung${c.date ? "" : ", ohne Datum ohne Wochentagszuschlag gerechnet"}. Verpflegung ist nicht enthalten.${!p.busParking ? (isInc(p) ? " Busparken klären wir mit dem Anbieter." : " Das Ausflugsziel hat keinen eigenen Busparkplatz, Parkkosten in der Nähe sind möglich.") : p.parkFee == null ? " Die Parkgebühr vor Ort ist nicht bekannt." : ""}</p>`;
  $$('input[name="busopt"]', el).forEach(i => i.addEventListener("change", () => { c.busId = i.value === r.auto.id ? null : i.value; renderBill(); }));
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
  if (!c.ds) bad.push(["r-ds", "Zustimmung zur Datenschutzerklärung"]);
  $$("#calcbox [aria-invalid]").forEach(x => x.removeAttribute("aria-invalid"));
  if (bad.length) { bad.forEach(b => $("#" + b[0]).setAttribute("aria-invalid", "true")); $("#" + bad[0][0]).focus(); msg.innerHTML = note("err", `Bitte ergänzen: ${bad.map(b => b[1]).join(", ")}.`); return; }
  const r = calc(p, c, S.tarif, currentRoute(p)); if (!r) return;
  const f = r.n * r.bc.f;
  const calcOut = { bus: r.bus.name, anzahl: r.n, km: r.km, kmLand: r.kmLand, einsatz: r.einsatz, lenkzeit: Math.round(r.drive * 10) / 10, zweiterFahrer: r.L.zweiter,
    busBrutto: Math.round(r.busGross), zuschlagProzent: r.bc.pct, nachtBrutto: Math.round(r.bc.nacht * f), mautBrutto: Math.round((r.bc.mautKm + r.bc.sonderSum) * f),
    rabattCode: r.bc.rabatt > 0 ? r.bc.rb.code : null, rabattBrutto: Math.round(r.bc.rabatt * f), eintritt: Math.round(r.entry * 100) / 100, park: r.park,
    gesamt: Math.round(r.total), proPerson: Math.round(r.perPerson * 100) / 100, ustSatz: Math.round(r.vat * 100) / 100, routing: r.routing };
  btn.disabled = true; btn.textContent = "Wird gesendet …";
  try {
    const j = await API.post("inquiry", { partnerId: p.id, customer: { name: c.name, org: c.org, email: c.email, phone: c.phone }, note: c.note, copy: c.copy, datenschutz: !!c.ds,
      trip: { place: c.geo.label, street: c.street, zip: c.geo.zip, town: c.geo.town, lat: c.geo.lat, lng: c.geo.lng, date: c.date, time: c.time, pax: r.pax,
        teilnehmer: (r.tarife.length ? r.tarife : [{ id: "_", label: "Personen", preis: null }]).filter(t => +c.counts[t.id] > 0).map(t => ({ label: tarifLabel(t), anzahl: +c.counts[t.id], preis: t.preis })), entryOpen: r.entryOpen, hours: c.hours, busId: c.busId }, calc: calcOut });
    S.sent = { nr: j.nr, summary: j.summary, mail: j.mail, copy: c.copy }; renderCalcBox(); toTop();
  } catch (err) { btn.disabled = false; btn.textContent = "Buchungsanfrage senden →"; msg.innerHTML = note("err", err.message); }
}
/* Bildbearbeitung (Größe/Ausschnitt) aus dem Core vor dem Hochladen – Formate „te_foto“ und „te_logo“ */
const BILDFORMAT = { foto: "te_foto", logo: "te_logo" };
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
function fileOf(url) { return url ? String(url).replace(/^uploads\//, "") : null; }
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
    app.innerHTML = `<h1>Partner werden</h1><div class="note" style="margin-top:16px">Sie sind mit einem Kundenkonto angemeldet. Um ein Ausflugsziel einzutragen, legen Sie bitte ein eigenes Konto als Ausflugsziel an oder schreiben Sie an ${esc(KT().email)}.</div>`;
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
      <div class="row" ${tour || isSchool() ? "hidden" : ""}><b style="margin-right:6px">Art *</b><label class="check"><input type="radio" name="kind" value="ziel" ${inc ? "" : "checked"}> Ausflugsziel</label>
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
/* ---------- Anmeldung, Registrierung, Passwort, Konto ---------- */
function authShell(title, inner, sub = "") {
  return `<section class="authbox panel stack"><span class="label eyebrow">Ledermair Ausflugsziele</span><h1>${esc(title)}</h1>${sub ? `<p class="muted">${sub}</p>` : ""}${inner}</section>`;
}
function afterLogin(j, target) {
  S.user = j.user; S.mine = null; renderNav(); loadPartners();
  const t = target || S.afterLogin || (can("backend") ? "#backend" : can("partner.own") ? "#partner" : "#ausflugsziele");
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
      ${S.cfg.wpLogin ? `<p class="small muted" style="border-top:1px solid var(--line,#ddd);padding-top:10px">Ledermair-Team? <a href="${esc(S.cfg.wpLogin)}">Mit dem WordPress-Login anmelden</a></p>` : ""}
    </form>`);
  $("#lf").addEventListener("submit", async e => { e.preventDefault(); const m = $("#l-msg");
    try { afterLogin(await API.post("auth/login", { email: $("#l-email").value.trim(), password: $("#l-pass").value })); }
    catch (err) { m.innerHTML = note("err", err.message) + (err.data?.wpLogin ? `<p class="small"><a class="btn sm" href="${esc(err.data.wpLogin)}">Zum WordPress-Login</a></p>` : ""); } });
  $("#l-email").focus();
}
function renderRegister(pre) {
  if (S.user) { location.hash = "#konto"; return; }
  const roles = S.cfg.registrable || [];
  const def = pre || (roles[0]?.slug ?? "");
  app.innerHTML = authShell("Konto anlegen", `<form id="rf" class="stack" novalidate>
      <fieldset class="plain"><legend class="label">Ich bin …</legend><div class="row">${roles.map(r => `<label class="check choice"><input type="radio" name="rrole" value="${esc(r.slug)}" ${r.slug === def ? "checked" : ""}> ${esc(r.slug === "kunde" ? "Kunde (Verein, Firma, Gruppe)" : r.slug === "ausflugsziel" ? "Ausflugsziel / Partner" : r.name)}</label>`).join("")}</div></fieldset>
      <div class="formgrid" style="grid-template-columns:1fr 1fr">
        <label class="fld">Name *<input id="g-name" autocomplete="name" required></label>
        <label class="fld">Verein / Firma<input id="g-org" autocomplete="organization"></label>
        <label class="fld">E-Mail *<input id="g-email" type="email" autocomplete="email" required></label>
        <label class="fld">Telefon<input id="g-phone" type="tel" autocomplete="tel"></label>
        <label class="fld">Passwort * <span class="hint">mind. 8 Zeichen</span><input id="g-pass" type="password" autocomplete="new-password" required></label>
        <label class="fld">Passwort wiederholen *<input id="g-pass2" type="password" autocomplete="new-password" required></label>
      </div>
      ${dsCheck("g-ds", false)}
      <div id="g-msg"></div>
      <button class="btn cta" type="submit">Konto anlegen</button>
      <p class="small"><a href="#login">Ich habe schon ein Konto</a></p>
    </form>`);
  $("#rf").addEventListener("submit", async e => { e.preventDefault(); const m = $("#g-msg");
    if ($("#g-pass").value !== $("#g-pass2").value) { m.innerHTML = note("err", "Die Passwörter stimmen nicht überein."); return; }
    if (!$("#g-ds").checked) { $("#g-ds").setAttribute("aria-invalid", "true"); m.innerHTML = note("err", "Bitte der Datenschutzerklärung zustimmen."); return; }
    try { afterLogin(await API.post("auth/register", { role: $('input[name="rrole"]:checked')?.value, name: $("#g-name").value, org: $("#g-org").value, email: $("#g-email").value, phone: $("#g-phone").value, password: $("#g-pass").value, datenschutz: true })); }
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
    <div class="row">${can("partner.own") ? `<a class="btn ghost" href="#partner">Meine Ausflugsziele</a>` : ""}${can("backend") ? `<a class="btn" href="#backend">Zum Backend</a>` : ""}</div></div>
    ${can("inquiries.own") ? `<section class="stack" style="margin-top:24px"><h2>Meine Anfragen</h2><div id="my-inq"><div class="note">Wird geladen …</div></div></section>` : ""}
    <form id="acc" class="stack" style="margin-top:24px" novalidate><fieldset><legend>Profil</legend>
      <div class="formgrid"><label class="fld">Name<input id="a-name" value="${esc(u.name)}"></label><label class="fld">Verein / Firma<input id="a-org" value="${esc(u.org)}"></label><label class="fld">Telefon<input id="a-phone" value="${esc(u.phone)}"></label></div>
      ${S.user.wp ? `<p class="small muted">Angemeldet über WordPress – das Passwort ändern Sie im WordPress-Profil.</p><input id="a-old" type="hidden"><input id="a-new" type="hidden">` : `<details><summary>Passwort ändern</summary><div class="formgrid" style="margin-top:10px"><label class="fld">Aktuelles Passwort<input id="a-old" type="password" autocomplete="current-password"></label><label class="fld">Neues Passwort<input id="a-new" type="password" autocomplete="new-password"></label></div></details>`}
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
        : `<p class="muted">Noch keine Anfragen. <a href="#ausflugsziele">Ausflugsziel suchen</a></p>`;
    } catch (e) { const el = $("#my-inq"); if (el) el.innerHTML = note("err", e.message); }
  }
}
/* ---------- Tirol erFAHREN: Schulausflüge mit WKO-Förderung (Edition „schule“) ----------
   Preise nach WKO-Preistabelle: Bus je km + je Stunde (nach Sitzplatzband und Saison, Mindestpreis je Fahrt),
   Guide (austriaguide) nach Dauer; Maut/Parken extra. Die WKO erstattet 50 % von Bus + Guide, Eintritte nicht. */
const isSchool = () => S.cfg?.mode === "schule";
const GUIDE_LABEL = { "1": "1 Stunde", "2": "2 Stunden", "3": "3 Stunden", halb: "½ Tag (max. 5 h)", tag: "1 Tag (max. 8 h)" };
const BEZIRKE = ["Innsbruck-Land", "Schwaz", "Kufstein", "Kitzbühel", "Imst", "Landeck", "Reutte", "Lienz"];
const SQ = { geo: null, text: "", schueler: 25, begleiter: 2, date: "", bezirk: "", search: "" };
try { const sv = JSON.parse(localStorage.getItem("lm-sq") || "null"); if (sv) { Object.assign(SQ, { schueler: sv.schueler || 25, begleiter: sv.begleiter ?? 2 }); if (sv.geo && isFinite(sv.geo.lat)) { SQ.geo = sv.geo; SQ.text = sv.geo.label; } } } catch (e) {}
const saveSQ = () => { try { localStorage.setItem("lm-sq", JSON.stringify({ schueler: SQ.schueler, begleiter: SQ.begleiter, geo: SQ.geo })); } catch (e) {} };
const tours = () => S.partners.filter(p => p.kind === "tour" && p.status === "approved");
const wkoSeason = (ds, W) => (W.hauptsaison || []).includes(ds ? +ds.slice(5, 7) : new Date().getMonth() + 1) ? "hs" : "ns";
// Ab 2.0 rechnet der Server (Drei-Teile-Rechnung mit Core-Daten); die Buspreise des Fuhrparks bleiben intern.
const SP = { grid: null, gridKey: "", detail: {}, pending: {} };
const gridKey = () => SQ.geo && SQ.schueler > 0 ? JSON.stringify([SQ.geo.lat, SQ.geo.lng, SQ.schueler, SQ.begleiter, SQ.date]) : "";
const loadGridPrices = debounce(async () => {
  const key = gridKey(); if (!key || SP.gridKey === key) return;
  SP.gridKey = key; SP.grid = null; renderTourGrid();
  let res = {};
  try { res = (await API.post("schule/preise", { geo: SQ.geo, schueler: SQ.schueler, begleiter: SQ.begleiter, date: SQ.date })).preise || {}; } catch (e) {}
  if (SP.gridKey === key) { SP.grid = res; renderTourGrid(); }
}, 350);
const detKey = c => JSON.stringify([S.dp?.id, c.geo?.lat, c.geo?.lng, c.schueler, c.begleiter, c.stufe, c.date, c.time]);
const loadSchoolPrice = debounce(async () => {
  const c = S.scalc, p = S.dp; if (!c || !p || !c.geo || !(c.schueler > 0)) return;
  const k = detKey(c); if (k in SP.detail || SP.pending[k]) return; SP.pending[k] = 1;
  try { const j = await API.post("schule/preis", { tourId: p.id, geo: c.geo, schueler: c.schueler, begleiter: c.begleiter, stufe: c.stufe, date: c.date, time: c.time }); SP.detail[k] = j.preis || { fehler: "Die Kosten konnten nicht berechnet werden." }; }
  catch (e) { SP.detail[k] = { fehler: e.message, tmp: true }; }
  delete SP.pending[k];
  if (S.detail === p.id) renderSchoolBill();
}, 300);
const seasonLabel = s => s === "hs" ? "Hauptsaison (Apr–Sep)" : "Nebensaison (Okt–Mär)";
const busName = r => `${r.nb > 1 ? r.nb + " × " : ""}${r.fahrzeug ? `${r.fahrzeug.name} (${r.fahrzeug.seats} Plätze${r.nb > 1 ? " je Bus" : ""})` : "Bus"}`;

function wkoStepsHtml(W) {
  return `<ol class="steps small">
    <li><b>Förderansuchen</b> spätestens 3 Wochen vor der Fahrt bei der WKO Tirol stellen – als Wunsch-Busunternehmen „Ledermair Reisen, Schwaz“ angeben. <a href="${esc(W.links.antrag)}" target="_blank" rel="noopener">Zum Förderansuchen ↗</a></li>
    <li><b>Angebote bestätigen:</b> Die WKO schickt die Angebote für Bus und Guide. Beide direkt bestätigen und der WKO per E-Mail melden.</li>
    <li><b>Nach der Fahrt:</b> Rechnungen bezahlen, mit Belegen, Kurzbericht und IBAN bis 31. Juli einreichen – ${esc(W.foerderung)} % von Bus und Guide kommen zurück.</li></ol>
    <p class="small muted">Für die 2. bis 9. Schulstufe aller Tiroler Schulen. Eintritte werden nicht gefördert. <a href="${esc(W.links.richtlinie)}" target="_blank" rel="noopener">Förderrichtlinie ${esc(W.schuljahr)} ↗</a> · <a href="${esc(W.links.info)}" target="_blank" rel="noopener">Tirol erFAHREN bei der WKO ↗</a></p>`;
}

/* Übersicht */
function renderTours() {
  const W = S.cfg.wko;
  app.innerHTML = `
  <section class="intro">
    <div><span class="label eyebrow">Tirol erFAHREN · Schuljahr ${esc(W.schuljahr)}</span>
      <h1>Schulausflug mit Bus und Guide.<br>Die Hälfte zahlt die WKO.</h1>
      <p>Tour wählen, Schule und Klassengröße eingeben: Sie sehen sofort die Kosten nach der WKO-Preistabelle, die Förderung von ${esc(W.foerderung)} % und Ihren Eigenanteil pro Kind.</p></div>
    <form class="qbar" id="sbar">
      <label class="fld q-start">Schule (Ort oder Adresse)<input id="s-start" placeholder="z. B. Schwaz oder Schulstraße 1, Jenbach" value="${esc(SQ.text)}"></label>
      <label class="fld">Schüler:innen<input id="s-sch" type="number" min="1" max="200" value="${esc(SQ.schueler)}"></label>
      <label class="fld">Begleitung<input id="s-beg" type="number" min="0" max="30" value="${esc(SQ.begleiter)}"></label>
      <label class="fld">Datum<input id="s-date" type="date" value="${esc(SQ.date)}"></label>
    </form>
  </section>
  <details class="panel" style="margin-top:14px"><summary><b>So funktioniert die Förderung</b></summary>${wkoStepsHtml(W)}</details>
  <div class="filters" id="sfilters">
    <button type="button" data-bz="" aria-pressed="${!SQ.bezirk}">Alle Bezirke</button>
    ${BEZIRKE.map(b => `<button type="button" data-bz="${esc(b)}" aria-pressed="${SQ.bezirk === b}">${esc(b)}</button>`).join("")}
    <input id="s-text" type="search" placeholder="Suchen …" value="${esc(SQ.search)}" aria-label="Touren durchsuchen">
  </div>
  <div id="sgrid"></div>`;
  $("#sbar").addEventListener("submit", e => e.preventDefault());
  geoInput($("#s-start"), { mode: "address", onPick: (g, typing) => { SQ.geo = g; SQ.text = $("#s-start").value; if (!typing || g) saveSQ(); renderTourGrid(); } });
  $("#s-sch").addEventListener("input", e => { SQ.schueler = Math.max(0, parseInt(e.target.value) || 0); saveSQ(); renderTourGrid(); });
  $("#s-beg").addEventListener("input", e => { SQ.begleiter = Math.max(0, parseInt(e.target.value) || 0); saveSQ(); renderTourGrid(); });
  ["input", "change"].forEach(ev => $("#s-date").addEventListener(ev, e => { SQ.date = e.target.value; renderTourGrid(); }));
  $("#s-text").addEventListener("input", e => { SQ.search = e.target.value; renderTourGrid(); });
  $("#sfilters").addEventListener("click", e => { const b = e.target.closest("button[data-bz]"); if (!b) return; SQ.bezirk = b.dataset.bz;
    $$("#sfilters button").forEach(x => x.setAttribute("aria-pressed", x.dataset.bz === SQ.bezirk)); renderTourGrid(); });
  renderTourGrid();
}
function renderTourGrid() {
  const g = $("#sgrid"); if (!g) return; const W = S.cfg.wko;
  if (gridKey() !== SP.gridKey) { if (!gridKey()) { SP.gridKey = ""; SP.grid = null; } else loadGridPrices(); }
  if (!S.loaded) { g.innerHTML = `<div class="note">Touren werden geladen …</div>`; return; }
  const t = SQ.search.trim().toLowerCase();
  const list = tours().filter(p => !SQ.bezirk || p.bezirk === SQ.bezirk).filter(p => !t || [p.name, p.code, p.short, p.bezirk, ...(p.stops || []).map(s => s.name)].join(" ").toLowerCase().includes(t))
    .sort((a, b) => (BEZIRKE.indexOf(a.bezirk) - BEZIRKE.indexOf(b.bezirk)) || String(a.code).localeCompare(String(b.code), "de", { numeric: true }));
  if (!list.length) { g.innerHTML = `<div class="empty"><h2>${tours().length ? "Keine Treffer" : "Noch keine Touren freigeschaltet"}</h2><p>${tours().length ? "Filter oder Suchbegriff ändern." : "Im Backend unter „Touren“ die Erstbefüllung importieren und freigeben."}</p></div>`; return; }
  g.innerHTML = `<div class="grid">${list.map(p => {
    const c = SP.grid ? SP.grid[p.id] : null;
    return `<a class="card" href="#tour-${p.id}">
      <div class="img" style='${cssUrl(p.photos[0])}'>${aiBadge(p.photoInfo[0])}${p.photoInfo[0] && (p.photoInfo[0].by || p.photoInfo[0].lic) ? `<span class="credit">${creditHtml(p.photoInfo[0], true)}</span>` : ""}<span class="code-badge">${esc(p.code || "")}</span></div>
      <div class="body">
        <span class="label">Bezirk ${esc(p.bezirk || "")}</span>
        <h3>${esc(p.name)}</h3>
        ${p.short ? `<p class="muted small">${esc(p.short)}</p>` : ""}
        <div class="meta">${p.dauer ? `<span class="chip">ca. ${esc(dec(p.dauer))} h ab Innsbruck</span>` : ""}<span class="chip">Guide ${esc(GUIDE_LABEL[p.guide] || "")}</span>${p.zusatz ? `<span class="chip warn">+ Eintritt</span>` : ""}</div>
        <div class="price">${c ? `<span class="small muted">${c.sch} Kinder · gesamt ca. ${eur(c.total)}<br>− ${esc(W.foerderung)} % Förderung ${eur(c.foerderung)}</span><span><b class="num">ca. ${eur2(c.proKind)}</b><span class="small muted"> pro Kind</span></span>`
          : `<span class="small muted">${!SQ.geo ? (SQ.text ? "Schule aus der Liste wählen" : "Schule eingeben für den Preis") : !(SQ.schueler > 0) ? "Anzahl Schüler:innen angeben" : !SP.grid ? "Preis wird berechnet …" : "Preis auf Anfrage"}</span><span class="small" style="color:var(--red);font-weight:600">Details →</span>`}</div>
      </div></a>`;
  }).join("")}</div>`;
}

/* Detailseite mit Rechner und Anfrage */
async function openTour(id) {
  let p = S.partners.find(x => x.id === id);
  if (!p) { try { p = flat((await API.get("partner", { id })).partner); } catch (e) { app.innerHTML = `<h1>Tour nicht gefunden</h1><p style="margin-top:12px"><a href="#touren">Zur Übersicht</a></p>`; return; } }
  S.detail = id; S.photoIdx = 0; S.sent = null; S.dp = p;
  if (!S.scalc || S.scalc.pid !== id) {
    const u = can("backend") ? null : S.user; // Team-Konten (Backend) nicht vorausfüllen – Anfrage ist für die Lehrperson
    S.scalc = { pid: id, geo: SQ.geo, place: SQ.text, street: SQ.geo?.street || "", schule: u?.org || "", klasse: "", stufe: "", schueler: SQ.schueler || 25, begleiter: SQ.begleiter ?? 2, date: SQ.date, time: "08:00",
      name: u?.name || "", email: u?.email || "", phone: u?.phone || "", note: "", copy: true };
  }
  const p2 = p;
  app.innerHTML = `
  <a class="btn ghost sm" href="#touren">← Alle Touren</a>
  <div class="led" style="margin-top:14px"><span class="line">${esc(p.name)}</span>
    <span class="sub">Bezirk ${esc(p.bezirk || "")} · Stationen: ${esc((p.stops || []).map(s => s.name).join(" → "))}</span></div>
  <div class="share" id="share"></div>
  <div class="detail"><div class="stack" id="info"></div><aside class="calc" id="calcbox"></aside></div>`;
  renderShare();
  const el = $("#info");
  el.innerHTML = `<div class="gallery" id="gallery"></div>
    ${p.short ? `<p style="font-size:calc(1.1 * var(--lte-rem, 1rem));font-weight:600">${esc(p.short)}</p>` : ""}
    ${p.desc ? `<p style="white-space:pre-line;max-width:68ch">${esc(p.desc)}</p>` : ""}
    <div class="row" style="gap:6px">${p.dauer ? `<span class="chip">Dauer ca. ${esc(dec(p.dauer))} h ab Innsbruck</span>` : ""}<span class="chip">Vor Ort ca. ${esc(dec(p.stay || 3))} h</span><span class="chip">Guide ${esc(GUIDE_LABEL[p.guide] || "")}</span></div>
    ${p.zusatz ? `<div class="note warn small">Zusatzkosten (nicht gefördert): ${esc(p.zusatz)}</div>` : ""}
    <div class="facts"><div class="panel"><h3 style="margin-bottom:8px">Termine</h3>${hoursTable(p.hours)}</div><div class="panel"><h3 style="margin-bottom:8px">Eintritt</h3>${pricesTable(p)}</div></div>
    <div class="panel"><h3 style="margin-bottom:8px">So kommen Sie zur Förderung</h3>${wkoStepsHtml(S.cfg.wko)}</div>`;
  renderGallery(); renderSchoolBox();
}
function renderSchoolBox() {
  const el = $("#calcbox"); if (!el) return; const c = S.scalc, p = S.dp, W = S.cfg.wko;
  if (S.sent) {
    const s = S.sent, m = s.mail || {};
    el.innerHTML = `<div class="panel stack"><span class="label">Anfrage ${esc(s.nr)}</span><h2>Danke! Ihre Anfrage ist bei uns.</h2>
      <p>Das ist eine <b>unverbindliche Anfrage – noch keine Buchung</b>. Wir melden uns mit einem Angebot nach der WKO-Preistabelle; verbindlich wird die Fahrt erst mit Ihrer Bestätigung. ${s.copy ? (m.copy?.ok ? `Eine Kopie mit allen Schritten zur Förderung ist an <b>${esc(c.email)}</b> unterwegs.` : `Die Kopie per E-Mail konnte gerade nicht versendet werden – speichern Sie die Zusammenfassung bitte unten.`) : ""}</p>
      <div class="panel" style="background:var(--sunk)"><b>Jetzt das Förderansuchen stellen</b>${wkoStepsHtml(W)}</div>
      <pre class="summary" id="sum">${esc(s.summary)}</pre>
      <div class="row"><button type="button" class="btn ghost sm" id="dl">Als Datei speichern</button><button type="button" class="btn ghost sm" id="cp">Kopieren</button><span id="cp-msg" class="small muted"></span></div>
      <a class="btn ghost" href="#touren">Weitere Touren ansehen</a></div>`;
    $("#dl").addEventListener("click", () => downloadText(`Tirol-erFAHREN-Anfrage-${s.nr}.txt`, s.summary));
    $("#cp").addEventListener("click", () => copyText(s.summary, $("#cp-msg"), $("#sum")));
    return;
  }
  const v = x => esc(x ?? "");
  el.innerHTML = `<form class="panel stack" id="sform" novalidate>
    <h2>Ihr Schulausflug</h2>
    <div class="lte-unverbindlich"><b>Unverbindliche Anfrage – noch keine Buchung.</b> Sie erhalten von uns ein Angebot nach der WKO-Preistabelle. Verbindlich wird die Fahrt erst, wenn Sie das Angebot bestätigen.</div>
    <div class="label">Schule</div>
    <label class="fld">Schule (Ort oder Adresse suchen) *<input id="c-place" value="${v(c.place)}" placeholder="z. B. Schulstraße 1, Jenbach"><span class="hint">Aus der Liste wählen – damit berechnen wir die Strecke.</span></label>
    <div class="formgrid" style="grid-template-columns:1fr 1fr">
      <label class="fld">Name der Schule *<input id="c-schule" value="${v(c.schule)}" placeholder="z. B. MS Jenbach"></label>
      <label class="fld">Straße &amp; Hausnummer *<input id="c-street" value="${v(c.street)}"></label>
      <label class="fld">Klasse<input id="c-klasse" value="${v(c.klasse)}" placeholder="z. B. 3b"></label>
      <label class="fld">Schulstufe *<select id="c-stufe"><option value="">bitte wählen</option>${[1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13].map(n => `<option value="${n}" ${+c.stufe === n ? "selected" : ""}>${n}. Schulstufe</option>`).join("")}</select></label>
      <label class="fld">Schüler:innen *<input id="c-sch" type="number" min="1" max="200" value="${v(c.schueler)}"></label>
      <label class="fld">Begleitpersonen<input id="c-beg" type="number" min="0" max="30" value="${v(c.begleiter)}"></label>
      <label class="fld">Datum<input id="c-date" type="date" value="${v(c.date)}"></label>
      <label class="fld">Abfahrt<input id="c-time" type="time" value="${v(c.time)}"></label>
    </div>
    <div id="sbill"></div>
    <div class="label" style="margin-top:6px">Kontakt (Lehrperson)</div>
    <div class="formgrid" style="grid-template-columns:1fr 1fr">
      <label class="fld">Name *<input id="r-name" value="${v(c.name)}" autocomplete="name"></label>
      <label class="fld">Telefon *<input id="r-phone" type="tel" value="${v(c.phone)}" autocomplete="tel"></label>
    </div>
    <label class="fld">E-Mail *<input id="r-email" type="email" value="${v(c.email)}" autocomplete="email"></label>
    <label class="fld">Anmerkungen<textarea id="r-note" rows="3" placeholder="z. B. Kombination mit einer zweiten Tour, Rollstuhlplatz …">${v(c.note)}</textarea></label>
    <label class="check"><input type="checkbox" id="r-copy" ${c.copy ? "checked" : ""}> Kopie der Anfrage mit den Schritten zur Förderung an mich senden</label>
    ${dsCheck("r-ds", c.ds)}
    ${S.cfg.storno ? `<details class="lte-storno"><summary>Stornobedingungen</summary><p class="small">${esc(S.cfg.storno)}</p><p class="small muted">Sie gelten erst nach der verbindlichen Buchung. Für die Anfrage selbst fallen keine Kosten an.</p></details>` : ""}
    <div id="r-msg"></div>
    <button class="btn cta" type="submit" id="r-send">Unverbindlich anfragen →</button>
    <p class="small muted">Kostenlos und unverbindlich – das ist noch keine Buchung. Die Förderung beantragen Sie selbst bei der WKO Tirol – wir helfen gern.</p>
  </form>`;
  geoInput($("#c-place"), { mode: "address", onPick: (g, typing) => { c.geo = g; c.place = $("#c-place").value;
    if (g && !typing) { if (g.street) { c.street = g.street; $("#c-street").value = g.street; } SQ.geo = g; SQ.text = g.label; saveSQ(); } renderSchoolBill(); } });
  const bind = (id, key, f = x => x) => $("#" + id).addEventListener("input", e => { c[key] = f(e.target.value); renderSchoolBill(); });
  bind("c-schule", "schule"); bind("c-street", "street"); bind("c-klasse", "klasse"); bind("c-time", "time"); bind("r-name", "name"); bind("r-phone", "phone"); bind("r-email", "email"); bind("r-note", "note");
  bind("c-sch", "schueler", x => Math.max(0, parseInt(x) || 0)); bind("c-beg", "begleiter", x => Math.max(0, parseInt(x) || 0));
  ["input", "change"].forEach(ev => $("#c-date").addEventListener(ev, e => { c.date = e.target.value; SQ.date = c.date; renderSchoolBill(); }));
  $("#c-stufe").addEventListener("change", e => { c.stufe = e.target.value; renderSchoolBill(); });
  $("#r-copy").addEventListener("change", e => { c.copy = e.target.checked; });
  $("#r-ds")?.addEventListener("change", e => { c.ds = e.target.checked; });
  $("#sform").addEventListener("submit", sendSchoolRequest);
  renderSchoolBill();
}
function renderSchoolBill() {
  const el = $("#sbill"); if (!el) return; const c = S.scalc, p = S.dp, W = S.cfg.wko;
  S.lastSchool = null;
  if (!c.geo || !(c.schueler > 0)) { el.innerHTML = `<div class="note">${!c.geo ? "Schule aus der Liste wählen, dann erscheinen die Kosten." : "Bitte die Anzahl der Schüler:innen angeben."}</div>`; return; }
  const k = detKey(c), r = SP.detail[k];
  if (r === undefined) { el.innerHTML = `<div class="note">Kosten werden berechnet …</div>`; loadSchoolPrice(); return; }
  if (r.fehler) { if (r.tmp) delete SP.detail[k]; el.innerHTML = note("warn", r.fehler + " Sie können trotzdem anfragen – wir rechnen gerne."); return; }
  const ln = (a, b, cls = "") => `<div class="ln ${cls}"><span>${a}</span><span>${b}</span></div>`;
  const fz = r.fahrzeug, foto = fz?.fotoUrl || null;
  el.innerHTML = `${(r.warnungen || []).map(w => `<div class="note warn small">${esc(w)}</div>`).join("")}
   ${fz ? `<div class="busline">${foto ? `<div class="busimg" role="img" aria-label="${esc(fz.name)}" style='${cssUrl(foto)}'></div>` : ""}<div><span class="label">Ihr Bus</span><div style="font-weight:700">${r.nb > 1 ? r.nb + " × " : ""}${esc(fz.name)}</div>
     <div class="small muted">bis ${fz.seats} Plätze${r.nb > 1 ? " je Bus" : ""} · für ${r.pax} Personen (${r.sch} Kinder, ${r.beg} Begleitung, ${r.guides} Guide${r.guides > 1 ? "s" : ""})</div></div></div>` : ""}
   <div class="bill" style="margin-top:8px">
    ${ln(`WKO-Satz ${esc(r.bandLabel)}, ${esc(seasonLabel(r.season))}`, "")}
    ${ln(`Fahrt mit der Klasse: ${dec(Math.round(r.kmK))} km × ${eur2(r.rate.km)} + ${dec(r.hKlasse)} h × ${eur2(r.rate.h)}${r.nb > 1 ? ` × ${r.nb} Busse` : ""}`, eur(r.busKRoh))}
    ${r.minApplied ? ln(`Mindestpreis je Fahrt${r.nb > 1 ? " und Bus" : ""} laut WKO`, eur(r.busK), "strong") : ""}
    ${r.leerVerrechnen && r.anfahrt > 0 ? ln(`Anfahrt ab dem Betriebshof und zurück (${dec(Math.round(r.kmL))} km) – nicht gefördert`, eur(r.anfahrt)) : ""}
    ${r.maut > 0 ? ln(`Maut (ca. ${dec(Math.round(r.mautKm))} km mautpflichtig) – nicht gefördert`, eur(r.maut)) : ""}
    ${r.park > 0 ? ln("Parkgebühr Bus", eur(r.park)) : ""}
    ${ln(`Guide ${r.guides > 1 ? r.guides + " × " : ""}${esc(GUIDE_LABEL[p.guide] || "")}${r.guides > 1 ? ` (je ${W.guideMax || 25} Kinder ein Guide)` : ""}`, eur(r.guidePrice))}
    <div class="tot"><span class="label">Kosten gesamt</span><b>${eur(r.total)}</b></div>
    ${ln(`Förderung WKO ${esc(W.foerderung)} % (Rückerstattung nach der Fahrt)`, "− " + eur(r.foerderung), "rabatt")}
    <div class="tot"><span class="label">Eigenanteil Schule</span><b>${eur(r.eigen)}</b></div>
    <div class="pp"><span>pro Kind (${r.sch} Schüler:innen)</span><span>${eur2(r.proKind)}</span></div>
    ${r.eintritt != null ? `<div class="ln"><span>zzgl. Eintritt pro Kind (nicht gefördert)</span><span>${eur2(r.eintritt)}</span></div>` : p.zusatz ? `<div class="ln"><span>zzgl. ${esc(p.zusatz)}</span><span>nicht gefördert</span></div>` : ""}
   </div>
   <p class="small muted" style="margin-top:8px"><span id="route-state">${r.routing === "route" ? "Strecke per Routenplanung berechnet." : "Strecke grob über die Luftlinie geschätzt."}</span>
   Alle Preise inkl. USt. Fahrt mit der Klasse nach WKO-Preistabelle ${esc(W.schuljahr)}, Anfahrt ab dem Betriebshof nach unseren Sätzen. Gefördert werden Bus (Fahrt mit der Klasse), Guide und Parken. Unverbindliche Schätzung – abgerechnet werden die tatsächlichen Kilometer und Stunden.</p>`;
  S.lastSchool = r;
}
async function sendSchoolRequest(e) {
  e.preventDefault(); const c = S.scalc, p = S.dp, msg = $("#r-msg"), btn = $("#r-send"), W = S.cfg.wko;
  const bad = [];
  if (!c.geo) bad.push(["c-place", "Schule aus der Liste"]);
  if (!c.schule.trim()) bad.push(["c-schule", "Name der Schule"]);
  if (!c.street.trim()) bad.push(["c-street", "Straße & Hausnummer"]);
  if (!c.stufe) bad.push(["c-stufe", "Schulstufe"]);
  if (!(c.schueler > 0)) bad.push(["c-sch", "Anzahl Schüler:innen"]);
  if (!c.name.trim()) bad.push(["r-name", "Name"]);
  if (!/^\S+@\S+\.\S+$/.test(c.email.trim())) bad.push(["r-email", "gültige E-Mail-Adresse"]);
  if (c.phone.replace(/\D/g, "").length < 6) bad.push(["r-phone", "Telefonnummer"]);
  if (!c.ds) bad.push(["r-ds", "Zustimmung zur Datenschutzerklärung"]);
  $$("#sform [aria-invalid]").forEach(x => x.removeAttribute("aria-invalid"));
  if (bad.length) { bad.forEach(b => $("#" + b[0]).setAttribute("aria-invalid", "true")); $("#" + bad[0][0]).focus(); msg.innerHTML = note("err", `Bitte ergänzen: ${bad.map(b => b[1]).join(", ")}.`); return; }
  const r = S.lastSchool && detKey(c) in SP.detail ? S.lastSchool : null; // Preis rechnet der Server bei Eingang ohnehin neu
  const busLabel = r ? `${busName(r)} · WKO-Satz ${r.bandLabel}` : "";
  btn.disabled = true; btn.textContent = "Wird gesendet …";
  try {
    const j = await API.post("inquiry", { partnerId: p.id, customer: { name: c.name, org: c.schule, email: c.email, phone: c.phone }, note: c.note, copy: c.copy, datenschutz: !!c.ds,
      trip: { place: c.geo.label, street: c.street, zip: c.geo.zip, town: c.geo.town, lat: c.geo.lat, lng: c.geo.lng, date: c.date, time: c.time, pax: r ? r.pax : c.schueler + c.begleiter, hours: r ? r.stay : (+p.stay || 3),
        schule: { klasse: c.klasse, stufe: +c.stufe, schueler: c.schueler, begleiter: c.begleiter, bus: busLabel } },
      calc: r ? { bus: busLabel, gesamt: r.total, proPerson: r.proKind } : {} });
    S.sent = { nr: j.nr, summary: j.summary, mail: j.mail, copy: c.copy }; renderSchoolBox(); toTop();
  } catch (err) { btn.disabled = false; btn.textContent = "Unverbindlich anfragen →"; msg.innerHTML = note("err", err.message); }
}

/* Backend: WKO-Preistabelle */
function bWko(body) {
  const W = JSON.parse(JSON.stringify(S.cfg.wko)), v = x => esc(x ?? "");
  const MON = ["Jän", "Feb", "Mär", "Apr", "Mai", "Jun", "Jul", "Aug", "Sep", "Okt", "Nov", "Dez"];
  body.innerHTML = `<form id="wform" class="stack" novalidate>
    <fieldset><legend>Allgemein</legend><div class="formgrid">
      <label class="fld">Schuljahr<input data-w="schuljahr" value="${v(W.schuljahr)}"></label>
      <label class="fld">Förderung %<input data-w="foerderung" type="number" min="0" max="100" value="${v(W.foerderung)}"></label>
      <label class="fld">Kinder je Guide<input data-w="guideMax" type="number" min="1" value="${v(W.guideMax)}"></label>
      <label class="fld">Max. Sitzplätze je Bus<input data-w="maxSitze" type="number" min="10" value="${v(W.maxSitze)}"><span class="hint">darüber werden mehrere Busse gerechnet</span></label>
      <label class="fld">Max. Busstunden gefördert<input data-w="maxEinsatz" type="number" min="1" value="${v(W.maxEinsatz)}"></label>
      <label class="fld">Vorlauf Förderansuchen (Tage)<input data-w="vorlaufTage" type="number" min="0" value="${v(W.vorlaufTage)}"></label></div>
      <div class="row"><label class="check"><input type="checkbox" data-w="leerVerrechnen" ${W.leerVerrechnen ? "checked" : ""}> Anfahrt ab Betriebshof verrechnen</label>
        <span class="small muted">Ausschalten z. B. für Aktionen. Die Anfahrt wird mit den Ledermair-Sätzen aus dem Core gerechnet (ohne Zuschläge) und ist – wie die Maut – nicht förderbar.</span></div>
      <div><b>Hauptsaison</b> <span class="small muted">– übrige Monate = Nebensaison</span></div>
      <div class="row" style="gap:6px 12px">${MON.map((m, i) => `<label class="check"><input type="checkbox" data-hs="${i + 1}" ${W.hauptsaison.includes(i + 1) ? "checked" : ""}> ${m}</label>`).join("")}</div></fieldset>
    <fieldset><legend>Bus (Preise inkl. USt., ohne Maut und Parken)</legend>
      <table class="t num wko"><thead><tr><th>Sitzplätze bis</th><th>NS € / h</th><th>NS € / km</th><th>HS € / h</th><th>HS € / km</th></tr></thead><tbody>
      ${W.baender.map((b, i) => `<tr data-b="${i}"><td><input data-k="bis" type="number" value="${v(b.bis)}" aria-label="bis Sitzplätze"></td><td><input data-k="ns.h" type="number" step="0.01" value="${v(b.ns.h)}"></td><td><input data-k="ns.km" type="number" step="0.01" value="${v(b.ns.km)}"></td><td><input data-k="hs.h" type="number" step="0.01" value="${v(b.hs.h)}"></td><td><input data-k="hs.km" type="number" step="0.01" value="${v(b.hs.km)}"></td></tr>`).join("")}
      </tbody></table><p class="small muted">Letzte Zeile mit 999 = „über …“.</p>
      <div class="formgrid"><label class="fld">Mindestpreis je Fahrt NS €<input data-min="ns" type="number" value="${v(W.min.ns)}"></label><label class="fld">Mindestpreis je Fahrt HS €<input data-min="hs" type="number" value="${v(W.min.hs)}"></label></div></fieldset>
    <fieldset><legend>Guide (austriaguide)</legend>
      <table class="t num wko"><thead><tr><th>Dauer</th><th>Nebensaison €</th><th>Hauptsaison €</th></tr></thead><tbody>
      ${Object.entries({ ...GUIDE_LABEL, plus: "jede weitere Stunde" }).map(([k, l]) => `<tr><th>${esc(l)}</th><td><input data-g="${k}" data-i="0" type="number" value="${v(W.guide[k]?.[0])}"></td><td><input data-g="${k}" data-i="1" type="number" value="${v(W.guide[k]?.[1])}"></td></tr>`).join("")}
      </tbody></table></fieldset>
    <fieldset><legend>Links</legend>
      <label class="fld">Förderansuchen<input data-l="antrag" value="${v(W.links.antrag)}"></label>
      <label class="fld">Förderrichtlinie<input data-l="richtlinie" value="${v(W.links.richtlinie)}"></label>
      <label class="fld">Infoseite WKO<input data-l="info" value="${v(W.links.info)}"></label></fieldset>
    <div class="savebar"><div id="w-msg" class="grow"></div><button class="btn cta" type="submit">Speichern</button></div></form>`;
  $("#wform").addEventListener("submit", async e => {
    e.preventDefault(); const f = $("#wform");
    $$("[data-w]", f).forEach(i => { W[i.dataset.w] = i.type === "checkbox" ? i.checked : i.type === "number" ? num(i.value) : i.value.trim(); });
    W.hauptsaison = $$("[data-hs]", f).filter(i => i.checked).map(i => +i.dataset.hs);
    W.baender = $$("tr[data-b]", f).map(tr => { const o = { ns: {}, hs: {} }; $$("[data-k]", tr).forEach(i => { const [a, b] = i.dataset.k.split("."); if (b) o[a][b] = num(i.value) ?? 0; else o[a] = num(i.value); }); return o; }).filter(b => b.bis > 0);
    $$("[data-min]", f).forEach(i => { W.min[i.dataset.min] = num(i.value) ?? 0; });
    $$("[data-g]", f).forEach(i => { (W.guide[i.dataset.g] ||= [0, 0])[+i.dataset.i] = num(i.value) ?? 0; });
    $$("[data-l]", f).forEach(i => { W.links[i.dataset.l] = i.value.trim(); });
    try { const j = await API.post("wko/save", { wko: W }); S.cfg.wko = j.wko; $("#w-msg").innerHTML = note("ok", "Gespeichert."); }
    catch (err) { $("#w-msg").innerHTML = note("err", err.message); }
  });
}
/* ---------- Backend ---------- */
const BTABS = [["ausflugsziele", "partners.manage", "Ausflugsziele & Incentives"], ["anfragen", "inquiries.manage", "Anfragen"], ["tarife", "tariffs.manage", "Bus-Tarife"],
  ["rabatte", "discounts.manage", "Rabattcodes"], ["benutzer", "users.manage", "Benutzer"], ["rollen", "roles.manage", "Rollen & Rechte"], ["einstellungen", "settings.manage", "Einstellungen"]];
function renderBackend(tab) {
  if (CFG.admin && !can("backend")) { app.innerHTML = note("warn", "Ihr WordPress-Konto hat keinen Zugriff auf das Backend von Tirol erFAHREN. Zugriff haben Administratoren und die Rolle „Ledermair Team“."); return; }
  if (!S.user) { S.afterLogin = location.hash; location.hash = "#login"; return; }
  if (!can("backend")) { app.innerHTML = `<h1>Backend</h1>${note("warn", "Für das Backend fehlt Ihnen die Berechtigung.")}`; return; }
  const tabs = isSchool() ? [["ausflugsziele", "partners.manage", "Touren"], ["anfragen", "inquiries.manage", "Anfragen"], ["wko", "tariffs.manage", "WKO-Preise"], ["tarife", "tariffs.manage", "Bus & Maut"],
    ["benutzer", "users.manage", "Benutzer"], ["rollen", "roles.manage", "Rollen & Rechte"], ["einstellungen", "settings.manage", "Einstellungen"]] : BTABS;
  const allowed = tabs.filter(t => can(t[1]));
  if (!allowed.length) { app.innerHTML = `<h1>Backend</h1>${note("warn", "Ihrer Rolle ist noch kein Bereich zugewiesen. Bitte beim Administrator melden.")}`; return; }
  if (!allowed.some(t => t[0] === tab)) tab = allowed[0][0];
  S.bTab = tab;
  // Im WordPress-Admin übernehmen die Reiter von Ledermair die Navigation
  app.innerHTML = CFG.admin ? `<div id="bbody"><div class="note">Wird geladen …</div></div>` : `<div class="row" style="justify-content:space-between;align-items:end"><div><span class="label eyebrow">Ledermair-Team</span><h1>Backend</h1></div></div>
    <nav class="subtabs" aria-label="Bereiche">${allowed.map(t => `<a href="#backend-${t[0]}" class="stab" aria-current="${t[0] === tab ? "page" : "false"}">${esc(t[2])}</a>`).join("")}</nav>
    <div id="bbody"><div class="note">Wird geladen …</div></div>`;
  const body = $("#bbody");
  ({ wko: bWko, ausflugsziele: bPartners, anfragen: bInquiries, tarife: bTariffs, rabatte: bDiscounts, benutzer: bUsers, rollen: bRoles, einstellungen: bSettings })[tab](body);
}
const stChip = s => s === "approved" ? `<span class="chip ok">freigegeben</span>` : s === "rejected" ? `<span class="chip red">abgelehnt</span>` : `<span class="chip warn">wartet auf Freigabe</span>`;

/* Ausflugsziele */
async function bPartners(body) {
  if (S.bEdit !== null && S.form) return renderForm(body, { title: S.form.isNew ? (isSchool() ? "Neue Tour anlegen" : "Neuer Eintrag") : `Bearbeiten: ${S.form.name}`, back: "← Zurück zur Liste", onBack: () => { S.bEdit = null; S.form = null; bPartners(body); } });
  let list; try { list = (await API.get("partners", { scope: "all" })).partners; } catch (e) { body.innerHTML = note("err", e.message); return; }
  if (!body.isConnected) return;
  if (isSchool()) list = list.filter(p => p.data?.kind === "tour");
  const all = list, kf = isSchool() ? "" : S.bKind || "", nInc = all.filter(p => p.data?.kind === "incentive").length;
  list = all.filter(p => !kf || (p.data?.kind === "incentive" ? "incentive" : "ziel") === kf);
  const pend = list.filter(p => p.status === "pending").length;
  body.innerHTML = `${isSchool() ? "" : `<div class="filters" style="margin-top:0">${[["", `Alle (${all.length})`], ["ziel", `Ausflugsziele (${all.length - nInc})`], ["incentive", `Firmen-Incentives (${nInc})`]].map(([k, l]) => `<button type="button" data-kf="${k}" aria-pressed="${kf === k}">${l}</button>`).join("")}</div>`}
  <div class="row" style="justify-content:space-between;margin-bottom:12px"><p class="muted">${list.length} Einträge${pend ? ` · <b>${pend} warten auf Freigabe</b>` : ""}</p><div class="row">${isSchool() ? `<button class="btn ghost" type="button" id="bp-imp-tour">Touren importieren</button>` : `<button class="btn ghost" type="button" id="bp-imp">Ausflugsziele importieren</button><button class="btn ghost" type="button" id="bp-imp-inc">Incentives importieren</button>`}<button class="btn ghost" type="button" id="bp-photos">Fotos der Erstbefüllung laden</button><button class="btn cta" type="button" id="bp-new">${isSchool() ? "+ Neue Tour" : "+ Neuer Eintrag"}</button></div></div>
    ${list.length ? `<div class="list">${list.map(x => { const p = flat(x); return `<div class="item"><div class="logoprev" style='${cssUrl(p.logo || p.photos[0])};width:52px;height:52px'></div>
      <div class="grow"><b>${esc(p.name)}</b> ${isInc(p) ? `<span class="chip">Incentive</span> ` : ""}${stChip(p.status)}<div class="small muted">${esc(p.cat || "")} · ${esc([p.zip, p.town].filter(Boolean).join(" "))} · ${p.photos.length} Fotos · aktualisiert ${esc(fmtDate(p.updatedAt))}</div>
        <div class="small muted">${esc([p.contact?.person, p.contact?.email, p.contact?.phone].filter(Boolean).join(" · "))}</div>${p.intern ? `<details class="small"><summary>Interne Notiz</summary><p class="muted">${esc(p.intern)}</p></details>` : ""}</div>
      <div class="row">${p.status !== "approved" ? `<button class="btn sm" data-st="approved" data-id="${p.id}">Freigeben</button>` : `<button class="btn ghost sm" data-st="pending" data-id="${p.id}">Ausblenden</button>`}
        ${p.status === "pending" ? `<button class="btn ghost sm" data-st="rejected" data-id="${p.id}">Ablehnen</button>` : ""}
        <button class="btn ghost sm" data-ed="${p.id}">Bearbeiten</button></div></div>`; }).join("")}</div>`
      : `<div class="empty"><h2>Noch keine Ausflugsziele</h2><p>Teilen Sie den Link „Partner werden“ mit Ausflugszielen oder legen Sie selbst eines an.</p></div>`}`;
  $("#bp-imp-tour", body)?.addEventListener("click", async e => { const b = e.target; if (!b.dataset.armed) { b.dataset.armed = 1; b.textContent = "Tirol-erFAHREN-Touren als „wartet auf Freigabe“ anlegen?"; return; }
    b.disabled = true; try { const r = await API.post("partners/import", { set: "touren" }); toast(`${r.added} Touren importiert${r.skipped ? `, ${r.skipped} bereits vorhanden` : ""}.`); loadPartners(); bPartners(body); } catch (err) { toast(err.message, "err"); b.disabled = false; } });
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
  $("#bp-new", body).addEventListener("click", () => { S.bEdit = 0; startForm(null, true); if (isSchool()) S.form.data.kind = "tour"; else if (S.bKind === "incentive") S.form.data.kind = "incentive"; bPartners(body); toTop(); });
  $$("[data-ed]", body).forEach(b => b.addEventListener("click", () => { const x = list.find(p => p.id === +b.dataset.ed); S.bEdit = x.id; startForm(x, true); bPartners(body); toTop(); }));
  $$("[data-st]", body).forEach(b => b.addEventListener("click", async () => { b.disabled = true;
    try { await API.post("partner/status", { id: +b.dataset.id, status: b.dataset.st }); loadPartners(); bPartners(body); } catch (e) { toast(e.message, "err"); b.disabled = false; } }));
}

/* Anfragen */
async function bInquiries(body) {
  let j; try { j = await API.get("inquiries", { scope: "all" }); } catch (e) { body.innerHTML = note("err", e.message); return; }
  if (!body.isConnected) return;
  const filt = S.inqFilter || "", PER = 10;
  const all = j.inquiries.filter(a => !filt || a.status === filt).sort((x, y) => String(y.createdAt).localeCompare(String(x.createdAt)) || y.id - x.id);
  const pages = Math.max(1, Math.ceil(all.length / PER)); S.inqPage = Math.min(Math.max(1, S.inqPage || 1), pages);
  const list = all.slice((S.inqPage - 1) * PER, S.inqPage * PER);
  const pager = pages > 1 ? `<div class="pager"><button type="button" class="btn ghost sm" data-pg="${S.inqPage - 1}" ${S.inqPage <= 1 ? "disabled" : ""}>← Neuere</button><span class="small muted">Seite ${S.inqPage} von ${pages} · ${all.length} Anfragen</span><button type="button" class="btn ghost sm" data-pg="${S.inqPage + 1}" ${S.inqPage >= pages ? "disabled" : ""}>Ältere →</button></div>` : "";
  body.innerHTML = `<div class="filters"><button type="button" data-f="" aria-pressed="${!filt}">Alle (${j.inquiries.length})</button>${Object.entries(j.statuses).map(([k, l]) => `<button type="button" data-f="${k}" aria-pressed="${filt === k}">${esc(l)} (${j.inquiries.filter(a => a.status === k).length})</button>`).join("")}</div>
    ${pager}${list.length ? `<div class="list">${list.map(a => { const k = a.data.calc || {}, t = a.data.trip || {}, pax = t.pax ?? ((+t.adults || 0) + (+t.kids || 0) + (+t.seniors || 0));
      return `<div class="item"><div class="grow"><b>${esc(a.partnerName)}</b> <span class="chip ${a.status === "neu" ? "red" : a.status === "gebucht" ? "ok" : ""}">${esc(a.statusLabel)}</span>
        ${a.copyRequested ? (a.copySent ? ` <span class="chip ok">Kopie versendet</span>` : ` <span class="chip warn">Kopie nicht versendet</span>`) : ""}
        <div class="small muted num">${esc(a.nr)} · eingegangen ${esc(fmtDateTime(a.createdAt))}</div>
        <div>${esc(a.customer.org || a.customer.name)} · ${pax} Pers. · ${esc(fmtDate(a.date) || "Datum offen")} ${esc(t.time || "")} · ab ${esc(t.town || t.place || "")}</div></div>
        <div style="text-align:right"><b class="num" style="font-size:calc(1.4 * var(--lte-rem, 1rem));color:var(--red)">${a.total != null ? eur(a.total) : "–"}</b><div class="small muted">${k.proPerson ? eur2(k.proPerson) + " p. P." : ""}</div></div>
        <div class="row" style="gap:6px"><select data-st="${a.id}" aria-label="Status" style="width:auto">${Object.entries(j.statuses).map(([v, l]) => `<option value="${v}" ${a.status === v ? "selected" : ""}>${esc(l)}</option>`).join("")}</select>
          <button type="button" class="btn danger sm" data-del="${a.id}">Löschen</button></div>
        <details><summary>Details &amp; Kalkulation</summary>
          <div class="formgrid small" style="margin-top:8px">
            <div><b>Kunde</b><br>${esc(a.customer.name)}<br>${esc(a.customer.org)}<br>${esc(a.customer.email)}<br>${esc(a.customer.phone)}</div>
            <div><b>Abholung</b><br>${esc(t.street)}<br>${esc([t.zip, t.town].filter(Boolean).join(" ") || t.place)}<br>${t.teilnehmer ? t.teilnehmer.map(x => `${esc(x.anzahl)} × ${esc(x.label)}`).join("<br>") : `${esc(t.adults)} Erw. · ${esc(t.kids)} Kinder · ${esc(t.seniors)} Sen.`}${t.entryOpen ? "<br><b>Eintritt teils auf Anfrage</b>" : ""}<br>Aufenthalt ${esc(dec(t.hours))} h</div>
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
  // Ab 2.0: Busse, Betriebshof, Maut und Routing kommen aus dem Ledermair Suite Core (WordPress-Admin › Ledermair)
  const T = S.tarif, adm = S.cfg.adminUrl || "/wp-admin/";
  body.innerHTML = `<div class="stack">
    ${note(S.cfg.core ? "ok" : "err", S.cfg.core ? "Busse, Betriebshof, Maut und Routenplanung werden zentral im „Ledermair Suite Core“ gepflegt – für alle Ledermair-Plugins gleich." : "Der „Ledermair Suite Core“ ist nicht aktiv – der Rechner zeigt derzeit keine Preise.")}
    <fieldset><legend>Wo pflege ich was?</legend><ul class="small" style="margin-left:18px;list-style:disc">
      <li><a href="${esc(adm)}admin.php?page=ldm-bustypen" target="_blank" rel="noopener">Ledermair › Bustypen</a> – Sitzplätze, Fotos, Häkchen „Tirol erFAHREN“. Die Preise je km und Stunde gelten für die Anfahrt ab dem Betriebshof.</li>
      <li><a href="${esc(adm)}admin.php?page=ldm-kalkulation" target="_blank" rel="noopener">Ledermair › Kalkulation</a> – Betriebshof, Umsatzsteuer, Maut (inkl. Sondermaut), Lenkzeiten.</li>
      <li><a href="${esc(adm)}admin.php?page=ldm-einstellungen" target="_blank" rel="noopener">Ledermair › Einstellungen</a> – OpenRouteService-Schlüssel.</li>
      <li>Hier im Backend unter <b>WKO-Preise</b>: Preistabelle, Förderung, Guide und der Schalter „Anfahrt verrechnen“.</li></ul></fieldset>
    <fieldset><legend>Aktueller Stand</legend>
      <p><b>Betriebshof:</b> ${esc(T.depot || "noch nicht eingetragen")}</p>
      ${T.busse.length ? `<table class="t"><thead><tr><th>Bus</th><th class="num">Sitzplätze</th></tr></thead><tbody>${T.busse.map(b => `<tr><td>${esc(b.name)}</td><td class="num">${b.seats}</td></tr>`).join("")}</tbody></table>`
        : note("warn", "Noch kein Bus für Tirol erFAHREN freigegeben.")}</fieldset></div>`;
}

async function bDiscounts(body) {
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
    ${s.stornoListe && Object.keys(s.stornoListe).length ? `<fieldset><legend>Stornobedingungen</legend><label class="fld">Gilt für Schulfahrten <span class="hint">Text und Staffel unter <a href="${esc(s.stornoUrl)}" target="_blank" rel="noopener">Ledermair › Stornobedingungen</a></span><select name="storno_profil">${Object.entries(s.stornoListe).map(([k, n]) => `<option value="${esc(k)}" ${s.storno_profil === k ? "selected" : ""}>${esc(n)}</option>`).join("")}</select></label></fieldset>` : ""}
    <fieldset><legend>Routenplanung</legend>
      <p class="small muted">Der OpenRouteService-Schlüssel und der Betriebshof werden im WordPress-Admin unter <a href="${esc(s.coreUrl || "#")}" target="_blank" rel="noopener">Ledermair › Einstellungen</a> gepflegt. ${s.core ? "" : "<b>Der Ledermair Suite Core ist nicht aktiv.</b>"}</p></fieldset>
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
/* ---------- Karte (erst nach Klick: Kartenbilder kommen von OpenStreetMap) ---------- */
let leafletReady = null;
function loadLeaflet() {
  if (window.L) return Promise.resolve();
  if (leafletReady) return leafletReady;
  leafletReady = new Promise((res, rej) => {
    const css = document.createElement("link"); css.rel = "stylesheet"; css.href = CFG.assets + "leaflet/leaflet.css"; document.head.appendChild(css);
    const js = document.createElement("script"); js.src = CFG.assets + "leaflet/leaflet.js"; js.onload = res; js.onerror = () => { leafletReady = null; rej(new Error("Karte konnte nicht geladen werden.")); }; document.head.appendChild(js);
  });
  return leafletReady;
}
const MAP_NOTE = "Beim Anzeigen der Karte werden Kartenbilder von OpenStreetMap geladen. Dabei wird Ihre IP-Adresse an die OpenStreetMap Foundation übertragen.";
/**
 * Kartenbereich mit Zustimmung per Klick.
 * getData: async () => ({ pts: {depot?, start, dest}, route?, full: bool }) – full = mit Anfahrt ab Betriebshof und Mautabschnitten
 */
function mapBox(el, getData, title = "Karte anzeigen") {
  el.classList.add("mapbox");
  const draw = async () => {
    // Jeder Aufruf zeichnet in einen eigenen Kartenbereich; ältere, noch laufende Aufrufe brechen ab
    const tok = (el._tok || 0) + 1; el._tok = tok;
    if (el._map) { try { el._map.remove(); } catch (e) {} el._map = null; }
    el.innerHTML = `<div class="map" role="region" aria-label="Karte mit Strecke"></div><p class="small muted map-legend"></p>`;
    const box = $(".map", el), legend = $(".map-legend", el);
    try {
      await loadLeaflet(); const d = await getData();
      if (el._tok !== tok || !box.isConnected) return;
      const m = L.map(box, { scrollWheelZoom: false });
      L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", { maxZoom: 18, attribution: '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>-Mitwirkende' }).addTo(m);
      const css = getComputedStyle(ROOT), teal = css.getPropertyValue("--red").trim() || "#018184", orange = "#F28D5F";
      const layers = [], g = d.route?.geo, leg = [];
      if (g && g.ziel?.length) {
        if (d.full && g.anfahrt?.length) { layers.push(L.polyline(g.anfahrt, { color: "#7a8a8b", weight: 4, dashArray: "6 8" })); leg.push("grau gestrichelt: Anfahrt ab Betriebshof"); }
        layers.push(L.polyline(g.ziel, { color: teal, weight: 5 })); leg.push(`Strecke ${d.route.ziel_km != null ? `${dec(Math.round(d.route.ziel_km))} km, ca. ${dec(Math.round(d.route.ziel_h * 10) / 10)} h je Richtung` : ""}`);
        if (d.full && g.toll?.length) { g.toll.forEach(t => t.length && layers.push(L.polyline(t, { color: orange, weight: 7, opacity: .55 }))); leg.push("orange: mautpflichtige Abschnitte"); }
      } else if (d.pts.start && d.pts.dest) {
        layers.push(L.polyline([[d.pts.start.lat, d.pts.start.lng], [d.pts.dest.lat, d.pts.dest.lng]], { color: teal, weight: 3, dashArray: "4 8" }));
        leg.push(S.cfg?.ors ? "Route wird noch berechnet – vorerst Luftlinie" : "Luftlinie (ohne Routenplanung)");
      }
      const mk = (p, label, color) => p && isFinite(p.lat) && layers.push(L.circleMarker([p.lat, p.lng], { radius: 8, color: "#fff", weight: 2, fillColor: color, fillOpacity: 1 }).bindTooltip(label));
      if (d.full) mk(d.pts.depot, "Betriebshof " + (S.tarif.depot || ""), "#7a8a8b");
      mk(d.pts.start, "Abholort: " + (d.pts.start?.label || ""), orange); mk(d.pts.dest, "Ziel: " + (d.pts.dest?.label || ""), teal);
      const fg = L.featureGroup(layers).addTo(m);
      if (layers.length) m.fitBounds(fg.getBounds(), { padding: [24, 24] }); else m.setView([47.27, 11.4], 8);
      legend.textContent = leg.join(" · ");
      el._map = m;
    } catch (e) { if (el._tok === tok) el.innerHTML = note("err", e.message); }
  };
  if (S.mapOk) { draw(); return; }
  el.innerHTML = `<div class="map-consent"><button type="button" class="btn ghost sm">${esc(title)}</button><p class="small muted">${esc(MAP_NOTE)}</p></div>`;
  $("button", el).addEventListener("click", () => { S.mapOk = true; draw(); });
}
// Detailseite: Strecke Abholort → Ausflugsziel
function renderDetailMap() {
  const el = $("#dmap"); if (!el) return; const p = S.dp;
  if (!S.calc?.geo) { el.innerHTML = `<p class="small muted">Abholort wählen, dann können Sie die Strecke auf der Karte ansehen.</p>`; return; }
  mapBox(el, async () => {
    if (S.cfg.ors) { const k = routeKey(S.calc.geo, p); if (!S.routes[k]?.geo && !S.routeTried?.[k]) { (S.routeTried = S.routeTried || {})[k] = 1; delete S.routes[k]; await loadRoute(p, true); } }
    const r = S.routes[routeKey(S.calc.geo, p)];
    return { pts: { start: S.calc.geo, dest: { lat: p.lat, lng: p.lng, label: p.name } }, route: r || null, full: false };
  }, "Strecke auf der Karte anzeigen");
}
// Backend: Strecke Betriebshof → Abholort → Ziel mit Mautabschnitten
function inquiryMap(el, a) {
  const t = a.data.trip || {}, dest = a.partnerGeo;
  if (!isFinite(+t.lat) || !dest || dest.lat == null) { el.innerHTML = `<p class="small muted">Für diese Anfrage sind keine Koordinaten gespeichert.</p>`; return; }
  mapBox(el, async () => {
    const start = { lat: +t.lat, lng: +t.lng, label: t.place || t.town || "" };
    let route = null;
    if (S.cfg.ors) { try { route = (await API.post("route", { from: start, to: dest })).route; } catch (e) {} }
    return { pts: { depot: S.tarif.depotGeo, start, dest: { ...dest, label: a.partnerName } }, route, full: true };
  }, "Route auf der Karte anzeigen");
}
/* ---------- Navigation & Start ---------- */
function renderNav() {
  if (!$("#nav")) return; // WordPress-Admin: Navigation über die Reiter von Ledermair
  const u = S.user, h = location.hash || "#ausflugsziele";
  if (!CFG.kopfzeile) { // ab 2.4.0 ohne Kopfzeile: kein Anmelden/Backend, nur „zurück“ und – wenn angemeldet – das eigene Konto
    const it = [];
    if (h.startsWith("#tour-") || h === "#konto" || h.startsWith("#registrieren") || ["#login", "#passwort-vergessen"].includes(h)) it.push(`<a class="back" href="#touren">← Alle Touren</a>`);
    if (u && !u.wp) it.push(`<a href="#konto" ${h === "#konto" ? 'aria-current="page"' : ""}>Mein Konto</a>`, `<button type="button" class="navbtn" id="logout">Abmelden</button>`);
    $("#nav").innerHTML = it.join("");
    $("#logout")?.addEventListener("click", async () => { try { await API.post("auth/logout"); } catch (e) {} S.user = null; toast("Sie sind abgemeldet."); renderNav(); if (location.hash === "#touren") route(); else location.hash = "#touren"; });
    return;
  }
  if (isSchool()) {
    const it = [["#touren", "Touren", h === "#touren" || h === "#ausflugsziele" || h.startsWith("#tour-")]];
    if (can("backend")) it.push([CFG.adminUrl ? CFG.adminUrl + "?page=lte-touren" : "#backend", "Backend", h.startsWith("#backend")]);
    if (u) it.push(["#konto", u.name ? u.name.split(" ")[0] : "Konto", h === "#konto"]); else it.push(["#login", "Anmelden", ["#login", "#passwort-vergessen"].includes(h) || h.startsWith("#registrieren")]);
    $("#nav").innerHTML = it.map(([href, l, cur]) => `<a href="${href}" ${cur ? 'aria-current="page"' : ""}>${esc(l)}</a>`).join("") + (u ? `<button type="button" class="navbtn" id="logout">Abmelden</button>` : "");
    $("#logout")?.addEventListener("click", async () => { if (S.user?.wp && S.cfg.wpLogout) { location.href = S.cfg.wpLogout; return; } try { await API.post("auth/logout"); } catch (e) {} S.user = null; toast("Sie sind abgemeldet."); renderNav(); if (location.hash === "#touren") route(); else location.hash = "#touren"; });
    return;
  }
  const dk = h.startsWith("#ziel-") ? (S.dp && isInc(S.dp) ? "incentive" : "ziel") : null;
  const items = [["#ausflugsziele", "Ausflugsziele", h === "#ausflugsziele" || dk === "ziel"], ["#incentives", "Firmen-Incentives", h === "#incentives" || dk === "incentive"],
    ["#partner", can("partner.own") ? "Meine Ausflugsziele" : "Partner werden", h === "#partner"]];
  if (can("backend")) items.push(["#backend", "Backend", h.startsWith("#backend")]);
  if (u) items.push(["#konto", u.name ? u.name.split(" ")[0] : "Konto", h === "#konto"]);
  else items.push(["#login", "Anmelden", ["#login", "#passwort-vergessen"].includes(h) || h.startsWith("#registrieren")]);
  $("#nav").innerHTML = items.map(([href, l, cur]) => `<a href="${href}" ${cur ? 'aria-current="page"' : ""}>${esc(l)}</a>`).join("")
    + (u ? `<button type="button" class="navbtn" id="logout">Abmelden</button>` : "");
  $("#logout")?.addEventListener("click", async () => { if (S.user?.wp && S.cfg.wpLogout) { location.href = S.cfg.wpLogout; return; } try { await API.post("auth/logout"); } catch (e) {} S.user = null; S.mine = null; S.form = null; toast("Sie sind abgemeldet."); renderNav(); if (location.hash === "#ausflugsziele") route(); else location.hash = "#ausflugsziele"; });
}
let lastView = "";
const SCHOOL_VIEWS = ["tour", "touren", "login", "registrieren", "passwort-vergessen", "konto", "backend"];
function route() {
  if (CFG.admin) { // WordPress-Admin: nur das Backend
    if (!location.hash.startsWith("#backend")) { location.replace("#backend-" + (CFG.tab || "ausflugsziele")); return; }
    const t = location.hash.slice(9) || CFG.tab;
    if (S.bTabPrev && S.bTabPrev !== location.hash) { S.bEdit = null; S.form = null; S.uEdit = null; S.rEdit = null; S.tdraft = null; }
    S.bTabPrev = location.hash; lastView = "backend"; return renderBackend(t);
  }
  let h = location.hash.slice(1) || (isSchool() ? "touren" : "ausflugsziele");
  let view = h.startsWith("tour-") ? "tour" : h.startsWith("ziel-") ? "ziel" : h.startsWith("backend") ? "backend" : h.startsWith("registrieren") ? "registrieren" : h;
  // Unbekannter Hash (z. B. Sprungmarke „#content“ des WordPress-Themes): ignorieren bzw. beim Start die Übersicht zeigen
  if (isSchool() && !SCHOOL_VIEWS.includes(view) && !new URLSearchParams(location.search).get("reset")) { if (lastView) return; h = view = "touren"; }
  if (view !== lastView) { if (view === "partner") { S.pedit = null; S.form = null; S.mine = null; } if (view === "backend") { S.bEdit = null; S.form = null; } toTop(); }
  if (lastView === "backend" && view !== "backend") { S.tdraft = null; S.uEdit = null; S.rEdit = null; }
  lastView = view; renderNav();
  const reset = new URLSearchParams(location.search).get("reset");
  if (reset) return renderReset(reset);
  switch (view) {
    case "tour": return openTour(parseInt(h.slice(5)) || 0);
    case "touren": S.detail = null; return renderTours();
    case "ziel": return openDetail(parseInt(h.slice(5)) || 0);
    case "partner": return renderPartner();
    case "login": return renderLogin();
    case "registrieren": return renderRegister(h === "registrieren-ausflugsziel" ? "ausflugsziel" : h === "registrieren-kunde" ? "kunde" : null);
    case "passwort-vergessen": return renderForgot();
    case "konto": return renderAccount();
    case "backend": { if (S.bTabPrev && S.bTabPrev !== h) { S.bEdit = null; S.form = null; S.uEdit = null; S.rEdit = null; } S.bTabPrev = h; return renderBackend(h.slice(8)); }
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
  if (isSchool()) { if (lastView === "touren") renderTourGrid(); return; }
  if (!location.hash || ["#ausflugsziele", "#incentives"].includes(location.hash)) { renderGrid(); loadMatrix(); }
})();
