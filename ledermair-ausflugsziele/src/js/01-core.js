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
// Ab 4.0 ohne Tirol erFAHREN (eigenes Plugin) – diese Werte braucht nur noch das Formular alter Touren-Einträge
const isSchool = () => false;
const GUIDE_LABEL = { "1": "1 Stunde", "2": "2 Stunden", "3": "3 Stunden", halb: "½ Tag (max. 5 h)", tag: "1 Tag (max. 8 h)" };
const BEZIRKE = ["Innsbruck-Land", "Schwaz", "Kufstein", "Kitzbühel", "Imst", "Landeck", "Reutte", "Lienz"];
// Pfade: in WordPress setzt das Plugin window.LMA (admin-ajax, Plugin-Assets, Upload-Ordner); sonst Standalone-Installation
const CFG = Object.assign({ api: "api.php?", assets: "assets/", uploads: "uploads/" }, window.LMA || {});
const ROOT = document.getElementById("lma-app") || document.body;
// Nach oben – in WordPress nur bis zum Anfang der App (Kopfzeile des Themes bleibt), Standalone ganz nach oben
function toTop() { if (ROOT === document.body) return window.scrollTo(0, 0); const t = ROOT.getBoundingClientRect().top; if (t < 0) window.scrollTo(0, Math.max(0, window.scrollY + t - 16)); }
function fmtDate(s) { if (!s) return ""; const d = new Date(String(s).length <= 10 ? s + "T12:00" : String(s).replace(" ", "T")); return isNaN(d) ? s : d.toLocaleDateString("de-AT", { weekday: "short", day: "2-digit", month: "2-digit", year: "numeric" }); }
function fmtDateTime(s) { if (!s) return ""; const d = new Date(String(s).replace(" ", "T")); return isNaN(d) ? s : d.toLocaleString("de-AT", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" }); }
function fmtMD(md) { if (!md) return ""; const [m, d] = md.split("-"); return `${d}.${m}.`; }
function isoDate(d) { return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`; }
function debounce(fn, ms) { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; }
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
  async req(method, r, body, params, retried) {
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
    if (res.status === 419 && method === "POST") {
      // Sicherheits-Token war veraltet (z. B. nach Ab-/Anmeldung in einem anderen Tab): einmal mit neuem Token wiederholen
      if (!retried) return API.req(method, r, body, params, true);
      j.error = "Ihr Browser hat das Sitzungs-Cookie nicht gespeichert. Bitte Cookies für diese Seite erlauben und die Seite neu laden.";
    }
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
