/* Ledermair Reisebuchung – Oberfläche (Shop + Backend). Kein Framework, keine externen Dienste. */
(function () {
"use strict";
const CFG = Object.assign({ api: "api.php?", uploads: "uploads/", assets: "assets/", mode: "standalone" }, window.LMR || {});
const ROOT = document.getElementById("lmr-app");
if (!ROOT) return;
const VIEW = ROOT.querySelector("[data-lmr-view]") || ROOT.appendChild(document.createElement("div"));
const OVL = ROOT.appendChild(document.createElement("div"));
if (ROOT.dataset.width === "full") { const sb = () => ROOT.style.setProperty("--lmr-sb", (window.innerWidth - document.documentElement.clientWidth) + "px"); sb(); window.addEventListener("resize", sb); }
const S = { cfg: null, trips: null, user: null, csrf: null };
const V = { cat: "all", country: "all", sort: "date", trip: null, step: 1, cnt: {}, extras: [], stop: null, sel: [], trav: [], form: {}, code: null, codeMsg: "", done: null, err: "", pay: "invoice", pp: null,
  tab: "bookings", bf: { trip: "", status: "", q: "" }, seatsTrip: null, moved: {} };

/* ---------- Helfer ---------- */
const $ = (s, el) => (el || ROOT).querySelector(s);
const $$ = (s, el) => Array.from((el || ROOT).querySelectorAll(s));
const h = s => String(s == null ? "" : s).replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
const eur = n => new Intl.NumberFormat("de-AT", { style: "currency", currency: "EUR", minimumFractionDigits: Math.round(n * 100) % 100 ? 2 : 0, maximumFractionDigits: 2 }).format(n || 0);
const dd = iso => new Date(iso + "T12:00:00");
const fmtD = iso => iso ? dd(iso).toLocaleDateString("de-AT", { weekday: "short", day: "2-digit", month: "2-digit", year: "numeric" }) : "";
const fmtS = iso => iso ? dd(iso).toLocaleDateString("de-AT", { day: "2-digit", month: "2-digit", year: "numeric" }) : "";
const fmtDT = s => s ? new Date(s.replace(" ", "T")).toLocaleString("de-AT", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" }) : "";
const tripDate = t => t.end_date ? fmtS(t.start_date) + " – " + fmtS(t.end_date) : fmtD(t.start_date);
const days = t => t.end_date ? Math.round((dd(t.end_date) - dd(t.start_date)) / 864e5) + 1 : 1;
const addDays = (iso, n) => { const x = dd(iso); x.setDate(x.getDate() + n); return x.toISOString().slice(0, 10); };
const todayISO = () => { const x = new Date(); return new Date(x.getTime() - x.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
function toTop() { const y = ROOT.getBoundingClientRect().top + window.scrollY - 10; if (window.scrollY > y) window.scrollTo({ top: Math.max(0, y) }); }
function keepScroll(fn) { const y = window.scrollY; fn(); window.scrollTo({ top: y }); }
function toast(msg, bad) {
  $$(".lmr-toast").forEach(x => x.remove());
  const el = document.createElement("div"); el.className = "lmr-toast" + (bad ? " bad" : ""); el.setAttribute("role", "status"); el.textContent = msg;
  ROOT.appendChild(el); setTimeout(() => el.remove(), bad ? 6000 : 3200);
}

async function api(r, data, opt) {
  opt = opt || {};
  let url = CFG.api + "r=" + encodeURIComponent(r);
  if (opt.query) Object.entries(opt.query).forEach(([k, v]) => { if (v !== "" && v != null) url += "&" + encodeURIComponent(k) + "=" + encodeURIComponent(v); });
  const init = { credentials: "same-origin", headers: {} };
  if (data !== undefined && data !== null) {
    init.method = "POST";
    if (data instanceof FormData) init.body = data; else { init.headers["Content-Type"] = "application/json"; init.body = JSON.stringify(data); }
    if (S.csrf) init.headers["X-LMR-CSRF"] = S.csrf;
  }
  let res, js;
  try { res = await fetch(url, init); } catch (e) { throw new Error("Keine Verbindung zum Server. Bitte Internetverbindung prüfen."); }
  try { js = await res.json(); } catch (e) { throw new Error("Unerwartete Antwort vom Server (" + res.status + ")."); }
  if (!res.ok || js.error) { const err = new Error(js.error || "Fehler " + res.status); err.status = res.status; if (res.status === 401 && r.startsWith("admin/")) { S.user = null; } throw err; }
  return js;
}
function busy(btn, on) { if (!btn) return; btn.disabled = on; btn.classList.toggle("busy", on); }

/* ---------- Dialoge ---------- */
function dlg(html, wide) {
  OVL.innerHTML = `<div class="lmr-ov"><div class="lmr-dlg${wide ? " wide" : ""}" role="dialog" aria-modal="true">${html}</div></div>`;
  OVL.firstChild.addEventListener("mousedown", e => { if (e.target.classList.contains("lmr-ov")) close(); });
  const f = OVL.querySelector("input:not([type=hidden]),textarea,select,.ed-area,button"); if (f) setTimeout(() => f.focus(), 30);
  return OVL.firstChild;
}
function close() { OVL.innerHTML = ""; }
document.addEventListener("keydown", e => { if (e.key === "Escape" && OVL.innerHTML) close(); });
function confirmDlg(title, text, label, fn, danger) {
  const o = dlg(`<h3>${h(title)}</h3><p>${h(text)}</p><div class="row"><button class="btn ghost" data-x>Abbrechen</button><button class="btn ${danger === false ? "" : "danger"}" data-ok>${h(label)}</button></div>`);
  $("[data-x]", o).onclick = close; $("[data-ok]", o).onclick = async e => { busy(e.target, true); try { await fn(); close(); } catch (err) { busy(e.target, false); toast(err.message, true); } };
}

/* ---------- Symbole und Platzhalter-Grafiken ---------- */
const EQUIP = [["wc", "Bordtoilette"], ["koffer", "Kofferraum"], ["lift", "Rollstuhllift"], ["klima", "Klimaanlage"], ["kuehl", "Kühlschrank"], ["wlan", "WLAN"], ["usb", "USB-Ladebuchsen"],
  ["kaffee", "Bordküche / Kaffee"], ["monitor", "Monitore"], ["gurt", "Sicherheitsgurte"], ["lampe", "Leselampen"], ["panorama", "Panoramafenster"], ["oldtimer", "Oldtimer-Flair"]];
const ICON = {
  wc: '<rect x="2.5" y="4.5" width="19" height="15" rx="3"/><path d="M6 9l1.2 6 1.3-4 1.3 4L11 9M17.5 10a2.5 2.5 0 1 0 0 4"/>',
  koffer: '<rect x="4" y="8" width="16" height="11" rx="2"/><path d="M9 8V5h6v3M4 13h16"/>',
  lift: '<circle cx="10" cy="4.5" r="1.8"/><path d="M10 7.5v6h5l2 5M10 10.5h5"/><path d="M8 11.5a5 5 0 1 0 6 6.5"/>',
  klima: '<path d="M12 3v18M4.2 7.5l15.6 9M4.2 16.5l15.6-9"/>',
  kuehl: '<rect x="6" y="3" width="12" height="18" rx="2"/><path d="M6 10h12M9 6v2M9 13v3"/>',
  wlan: '<path d="M3 9a13 13 0 0 1 18 0M6 12.5a8.5 8.5 0 0 1 12 0M9 16a4 4 0 0 1 6 0"/><circle cx="12" cy="19" r="1"/>',
  usb: '<path d="M12 3v13M8 7l4-4 4 4M7 10v2l5 3 5-3v-2"/><circle cx="12" cy="19" r="2"/>',
  kaffee: '<path d="M5 9h11v5a5 5 0 0 1-5 5h-1a5 5 0 0 1-5-5zM16 10h2a2 2 0 0 1 0 4h-2M8 3v3M11 3v3"/>',
  monitor: '<rect x="3" y="5" width="18" height="12" rx="1.5"/><path d="M9 21h6M12 17v4"/>',
  gurt: '<path d="M6 3l12 18"/><rect x="9" y="10" width="6" height="4" rx="1"/>',
  lampe: '<path d="M8 4h8l-2 6h-4zM12 10v4M7 19c2-3 8-3 10 0"/>',
  panorama: '<rect x="2" y="7" width="20" height="10" rx="2"/><path d="M8 7v10M16 7v10"/>',
  oldtimer: '<path d="M12 3l2.6 5.6 6 .7-4.5 4.1 1.2 6L12 16.5 6.7 19.4l1.2-6L3.4 9.3l6-.7z"/>' };
const ico = k => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICON[k] || ""}</svg>`;
const eqChips = list => `<div class="eq">${EQUIP.filter(([k]) => (list || []).includes(k)).map(([k, l]) => `<span>${ico(k)}${h(l)}</span>`).join("")}</div>`;

function rng(seed) { let s = seed >>> 0; return () => { s = (s * 1664525 + 1013904223) >>> 0; return s / 4294967296; }; }
function scene(t) {
  if (t.image_url) return `<img src="${h(t.image_url)}" alt="" loading="lazy">`;
  const r = rng((t.id || 7) * 7919), H = Math.floor(r() * 360), g = "lmrg" + (t.id || 0) + Math.floor(r() * 1e6);
  const night = /advent|weihnacht|silvester|nacht/i.test((t.cat || "") + " " + (t.title || "")), lake = /see|lago|meer|insel/i.test(t.title || "");
  const ridge = (base, amp, step) => { let p = "M0 220 L0 " + base; for (let x = 0; x <= 400; x += step) p += " L" + x + " " + (base - r() * amp).toFixed(1); return p + " L400 220 Z"; };
  if (night) {
    let st = ""; for (let i = 0; i < 24; i++) st += `<circle cx="${(r() * 400) | 0}" cy="${(r() * 90) | 0}" r="${(r() * 1.3 + .3).toFixed(1)}" fill="#fff" opacity="${(.4 + r() * .6).toFixed(2)}"/>`;
    let hs = ""; for (let x = 10; x < 400; x += 34 + r() * 14) { const w = 26 + r() * 12, hh = 40 + r() * 40, y = 220 - hh;
      hs += `<rect x="${x | 0}" y="${y | 0}" width="${w | 0}" height="${hh | 0}" fill="hsl(${H},30%,10%)"/><path d="M${(x - 3) | 0} ${y | 0} L${(x + w / 2) | 0} ${(y - 16) | 0} L${(x + w + 3) | 0} ${y | 0}Z" fill="hsl(${H},30%,10%)"/>`;
      for (let k = 0; k < 3; k++) hs += `<rect x="${(x + 4 + r() * (w - 10)) | 0}" y="${(y + 6 + r() * (hh - 16)) | 0}" width="5" height="7" fill="#F2C46B"/>`; }
    return `<svg viewBox="0 0 400 220" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><defs><linearGradient id="${g}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="hsl(${H},45%,14%)"/><stop offset="1" stop-color="hsl(${H},40%,32%)"/></linearGradient></defs><rect width="400" height="220" fill="url(#${g})"/>${st}<path d="${ridge(120, 40, 40)}" fill="hsl(${H},30%,22%)"/>${hs}<path d="M0 214 Q200 200 400 214 L400 220 L0 220Z" fill="#fff" opacity=".85"/></svg>`;
  }
  return `<svg viewBox="0 0 400 220" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><defs><linearGradient id="${g}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="hsl(${H},70%,78%)"/><stop offset="1" stop-color="hsl(${(H + 30) % 360},70%,92%)"/></linearGradient></defs><rect width="400" height="220" fill="url(#${g})"/>
    <circle cx="${(260 + r() * 100) | 0}" cy="52" r="20" fill="#F7D488" opacity=".9"/><path d="${ridge(110, 70, 50)}" fill="hsl(${H},25%,62%)"/><path d="${ridge(105, 60, 50)}" fill="#fff" opacity=".3"/>
    <path d="${ridge(150, 50, 36)}" fill="hsl(${(H + 150) % 360},28%,38%)"/>${lake ? `<rect y="168" width="400" height="52" fill="hsl(${H},55%,52%)"/>` : `<path d="${ridge(190, 30, 30)}" fill="hsl(${(H + 140) % 360},32%,26%)"/>`}</svg>`;
}
function busPic(bus) {
  if (bus.image_url) return `<img src="${h(bus.image_url)}" alt="Foto ${h(bus.name)}" loading="lazy">`;
  const old = bus.style === "old", small = bus.style === "klein", body = old ? "#efe2c2" : "#ffffff", stripe = old ? "#a8322d" : "#018184", acc = old ? "#3b2a1a" : "#F28D5F";
  const L = small ? 70 : 40, R = small ? 330 : 360, n = small ? 5 : 8, w = (R - L - 60) / n; let win = "";
  for (let i = 0; i < n; i++) win += `<rect x="${(L + 50 + i * w) | 0}" y="64" width="${(w - 6) | 0}" height="40" rx="${old ? 10 : 3}" fill="#2b3f46" opacity=".85"/>`;
  const front = old ? `<path d="M${L} 150 V80 Q${L} 52 ${L + 40} 52 H${R - 10} Q${R} 52 ${R} 64 V150Z" fill="${body}"/>` : `<path d="M${L} 150 V62 Q${L} 48 ${L + 14} 48 H${R} Q${R + 8} 48 ${R + 8} 60 V150Z" fill="${body}"/>`;
  return `<svg viewBox="0 0 400 200" aria-hidden="true"><rect width="400" height="200" fill="#dbeeee"/><rect y="168" width="400" height="32" fill="#9fb3b3"/><ellipse cx="200" cy="170" rx="${(R - L) / 2 + 10}" ry="6" fill="#000" opacity=".15"/>${front}
   <rect x="${L}" y="112" width="${R - L + (old ? 0 : 8)}" height="12" fill="${stripe}"/><rect x="${L}" y="126" width="${R - L + (old ? 0 : 8)}" height="4" fill="${acc}"/>${win}<rect x="${L + 8}" y="62" width="34" height="${old ? 44 : 76}" rx="4" fill="#2b3f46" opacity=".9"/>
   <circle cx="${L + 60}" cy="152" r="17" fill="#222"/><circle cx="${L + 60}" cy="152" r="7" fill="#bbb"/><circle cx="${R - 50}" cy="152" r="17" fill="#222"/><circle cx="${R - 50}" cy="152" r="7" fill="#bbb"/></svg>`;
}

/* ---------- Bestuhlung ----------
   Sitzplan = Reihen zu je 5 Feldern (links 2 | Mitte | rechts 2): S Sitz, R Reiseleitung, D Tür, W WC, . leer/Gang.
   Nummern laufen Reihe für Reihe von links nach rechts. */
function layoutNumbers(layout) { let n = 0; return layout.map(r => r.split("").map(c => (c === "S" || c === "R") ? ++n : null)); }
/** Sitzplan; mode: "shop" (wählbar), "admin" (Belegung), "preview" */
function busHTML(bus, mode, data) {
  data = data || {};
  const layout = bus.layout || [], nums = layoutNumbers(layout);
  const taken = new Set(data.taken || []), occ = data.occ || {}, sel = data.sel || [], moved = data.moved || {}; let hasR = false;
  const seat = (n, c) => {
    if (c === "R") { hasR = true; return `<button type="button" class="seat block" disabled aria-label="Platz ${n}, Reiseleitung" title="Reiseleitung">${n}</button>`; }
    if (mode === "preview") return `<button type="button" class="seat" disabled>${n}</button>`;
    if (mode === "admin") { const o = occ[n]; if (!o) return `<button type="button" class="seat adm" disabled aria-label="Platz ${n}, frei">${n}</button>`;
      return `<button type="button" class="seat adm taken ${o.status !== "paid" ? "unpaid" : ""} ${moved[n] ? "moved" : ""}" data-bk="${o.booking_id}" title="${h(o.name)} · ${h(o.number)}" aria-label="Platz ${n}: ${h(o.name)}">${n}</button>`; }
    if (taken.has(n)) return `<button type="button" class="seat taken" disabled aria-label="Platz ${n}, belegt">${n}</button>`;
    const s = sel.includes(n);
    return `<button type="button" class="seat ${s ? "sel" : ""}" data-seat="${n}" aria-pressed="${s}" aria-label="Platz ${n}${s ? ", ausgewählt" : ", frei"}">${n}</button>`;
  };
  let html = `<div class="busw"><div class="bus" role="group" aria-label="Sitzplan ${h(bus.name || "")}"><div class="front"><div class="drv">Fahrer</div><div class="door">Tür</div></div>`;
  layout.forEach((row, i) => {
    let cells = "", k = 0;
    while (k < 5) {
      const c = row[k];
      if (c === "D" || c === "W") { let w = 1; while (k + w < 5 && row[k + w] === c) w++; cells += `<span class="${c === "D" ? "door" : "wc"}" style="width:calc(var(--s)*${w} + ${(w - 1) * 6}px)">${c === "D" ? "Tür" : "WC"}</span>`; k += w; continue; }
      cells += (c === "S" || c === "R") ? seat(nums[i][k], c) : `<span class="cell"></span>`; k++;
    }
    const num = nums[i].some(x => x) ? `<span class="rn">${i + 1}</span>` : "";
    html += `<div class="brow">${num}${cells}</div>`;
  });
  html += `</div></div><div class="legend">${mode === "shop" ? `<span><i></i>frei</span><span><i class="s"></i>Ihre Auswahl</span><span><i class="t"></i>belegt</span>` : mode === "preview" ? `<span><i></i>Sitzplatz</span>` : `<span><i></i>frei</span><span><i class="p"></i>bezahlt</span><span><i class="u"></i>offen</span>`}${hasR ? `<span><i class="b"></i>Reiseleitung</span>` : ""}</div>`;
  return html;
}
/* ---------- WYSIWYG-Editor (contenteditable, Ausgabe wird im Browser und am Server gefiltert) ---------- */
const ED_ALLOWED = { P: [], BR: [], STRONG: [], B: [], EM: [], I: [], U: [], H2: [], H3: [], H4: [], UL: [], OL: [], LI: [], A: ["href"], BLOCKQUOTE: [], HR: [] };
function cleanHTML(html) {
  const doc = new DOMParser().parseFromString("<div>" + html + "</div>", "text/html"), root = doc.body.firstChild;
  const walk = node => {
    Array.from(node.childNodes).forEach(c => {
      if (c.nodeType === 8) { c.remove(); return; }
      if (c.nodeType !== 1) return;
      const tag = c.tagName;
      if (/^(SCRIPT|STYLE|IFRAME|OBJECT|EMBED|META|LINK|IMG|SVG|VIDEO|AUDIO|FORM|INPUT|BUTTON|SELECT|TEXTAREA|TITLE)$/.test(tag)) { c.remove(); return; }
      walk(c);
      if (!ED_ALLOWED[tag]) {
        if (/^(DIV|SECTION|ARTICLE|HEADER|FOOTER)$/.test(tag)) { const p = doc.createElement("p"); while (c.firstChild) p.appendChild(c.firstChild); c.replaceWith(p); }
        else if (tag === "H1") { const p = doc.createElement("h2"); while (c.firstChild) p.appendChild(c.firstChild); c.replaceWith(p); }
        else { while (c.firstChild) node.insertBefore(c.firstChild, c); c.remove(); }
        return;
      }
      Array.from(c.attributes).forEach(a => { if (!ED_ALLOWED[tag].includes(a.name.toLowerCase())) c.removeAttribute(a.name); });
      if (tag === "A" && !/^(https?:\/\/|mailto:|tel:)/i.test(c.getAttribute("href") || "")) c.removeAttribute("href");
    });
  };
  walk(root);
  return root.innerHTML.replace(/<p>(\s|&nbsp;|<br>)*<\/p>/g, "").trim();
}
/** host: Element; opts.placeholders: {key: Beschreibung}; liefert {get(), set(html), focus()} */
function Editor(host, html, opts) {
  opts = opts || {};
  const B = (cmd, label, title, arg) => `<button type="button" data-cmd="${cmd}"${arg ? ` data-arg="${arg}"` : ""} title="${title}" aria-label="${title}">${label}</button>`;
  host.innerHTML = `<div class="ed"><div class="ed-bar" role="toolbar" aria-label="Textformat">
     ${B("formatBlock", "Absatz", "Normaler Absatz", "P")}${B("formatBlock", "H2", "Große Überschrift", "H2")}${B("formatBlock", "H3", "Kleine Überschrift", "H3")}<span class="sep"></span>
     ${B("bold", "<b>F</b>", "Fett (Strg+B)")}${B("italic", "<i>K</i>", "Kursiv (Strg+I)")}${B("underline", "<u>U</u>", "Unterstrichen (Strg+U)")}<span class="sep"></span>
     ${B("insertUnorderedList", "• Liste", "Aufzählung")}${B("insertOrderedList", "1. Liste", "Nummerierte Liste")}${B("formatBlock", "❝", "Zitat / Hinweis", "BLOCKQUOTE")}<span class="sep"></span>
     ${B("link", "Link", "Link einfügen")}${B("unlink", "Link entfernen", "Link entfernen")}${B("removeFormat", "Format löschen", "Formatierung entfernen")}${B("undo", "↶", "Rückgängig")}${B("redo", "↷", "Wiederholen")}<span class="sep"></span><button type="button" class="ed-html" data-html aria-pressed="false" title="HTML-Code ansehen und bearbeiten (z. B. überflüssige Zeichen oder Formatierungen löschen)">HTML</button>
   </div><div class="ed-link" hidden><input type="text" placeholder="https://… oder mailto:…" aria-label="Link-Adresse"><button type="button" class="btn sm" data-lok>Übernehmen</button><button type="button" class="btn ghost sm" data-lx>Abbrechen</button></div>
   <div class="ed-area" contenteditable="true" role="textbox" aria-multiline="true"${opts.label ? ` aria-label="${h(opts.label)}"` : ""} style="min-height:${opts.height || 180}px"></div>
   <textarea class="ed-code" hidden spellcheck="false" aria-label="${h((opts.label || "Text") + " – HTML-Code")}" style="min-height:${opts.height || 180}px"></textarea>
   ${opts.placeholders ? `<div class="ed-ph"><span class="label">Platzhalter einfügen</span>${Object.entries(opts.placeholders).map(([k, d]) => `<button type="button" data-ph="${k}" title="${h(d)}">{${k}}</button>`).join("")}</div>` : ""}</div>`;
  const area = $(".ed-area", host), bar = $(".ed-bar", host), lk = $(".ed-link", host), code = $(".ed-code", host), hb = $("[data-html]", host);
  let htmlModus = false;
  // ab 3.1.1: HTML-Ansicht – Code lesbar umbrechen, beim Zurückschalten bereinigen
  const huebsch = html => cleanHTML(html).replace(/\s*(<\/?(p|h2|h3|h4|ul|ol|blockquote|hr)\b[^>]*>)\s*/gi, (m, t) => /^<\//.test(t) ? t + "\n" : "\n" + t).replace(/(<li\b)/gi, "\n  $1").replace(/\n{2,}/g, "\n").trim();
  const umschalten = an => {
    if (an === htmlModus) return; htmlModus = an;
    if (an) { code.value = huebsch(area.innerHTML); code.style.height = Math.max(area.offsetHeight, opts.height || 180) + "px"; }
    else area.innerHTML = cleanHTML(code.value) || "<p><br></p>";
    area.hidden = an; code.hidden = !an; hb.setAttribute("aria-pressed", an ? "true" : "false"); hb.classList.toggle("on", an);
    $$("button:not([data-html])", bar).forEach(b => b.disabled = an);
    (an ? code : area).focus();
  };
  hb.addEventListener("click", e => { e.stopPropagation(); umschalten(!htmlModus); });
  area.innerHTML = html || "<p><br></p>";
  let range = null;
  const save = () => { const s = window.getSelection(); if (s.rangeCount && area.contains(s.anchorNode)) range = s.getRangeAt(0).cloneRange(); };
  const restore = () => { area.focus(); if (range) { const s = window.getSelection(); s.removeAllRanges(); s.addRange(range); } };
  ["keyup", "mouseup", "input", "blur"].forEach(ev => area.addEventListener(ev, save));
  try { document.execCommand("defaultParagraphSeparator", false, "p"); } catch (e) {}
  bar.addEventListener("mousedown", e => { if (e.target.closest("button")) e.preventDefault(); });
  bar.addEventListener("click", e => {
    const b = e.target.closest("button"); if (!b || b.dataset.html !== undefined) return; restore();
    const cmd = b.dataset.cmd;
    if (cmd === "link") { lk.hidden = false; const i = $("input", lk); i.value = "https://"; i.focus(); i.select(); return; }
    document.execCommand(cmd, false, b.dataset.arg ? "<" + b.dataset.arg + ">" : null); save();
  });
  const doLink = () => { const v = $("input", lk).value.trim(); lk.hidden = true; restore(); if (/^(https?:\/\/.+|mailto:.+|tel:.+)/i.test(v)) document.execCommand("createLink", false, v); save(); };
  $("[data-lok]", lk).onclick = doLink; $("[data-lx]", lk).onclick = () => { lk.hidden = true; restore(); };
  $("input", lk).addEventListener("keydown", e => { if (e.key === "Enter") { e.preventDefault(); doLink(); } if (e.key === "Escape") { e.stopPropagation(); lk.hidden = true; restore(); } });
  area.addEventListener("paste", e => {
    e.preventDefault(); const d = e.clipboardData; const html = d.getData("text/html");
    if (html) document.execCommand("insertHTML", false, cleanHTML(html));
    else document.execCommand("insertText", false, d.getData("text/plain"));
  });
  area.addEventListener("drop", e => e.preventDefault());
  $$("[data-ph]", host).forEach(b => { b.addEventListener("mousedown", e => e.preventDefault()); b.onclick = () => {
    const ph = "{" + b.dataset.ph + "}";
    if (htmlModus) { const a = code.selectionStart, z = code.selectionEnd; code.value = code.value.slice(0, a) + ph + code.value.slice(z); code.focus(); code.setSelectionRange(a + ph.length, a + ph.length); return; }
    restore(); document.execCommand("insertText", false, ph); save(); }; });
  return { get: () => cleanHTML(htmlModus ? code.value : area.innerHTML), set: v => { if (htmlModus) umschalten(false); area.innerHTML = v || "<p><br></p>"; }, focus: () => (htmlModus ? code : area).focus(), el: area };
}
/* ---------- QR-Codes (ab 3.4.0): Bibliothek wird erst bei Bedarf geladen ---------- */
let qrLaden = null, logoDaten = null;
function qrBereit() {
  if (window.qrcode) return Promise.resolve();
  if (!qrLaden) qrLaden = new Promise((ok, nein) => { const sc = document.createElement("script"); sc.src = LMR.qr_js; sc.onload = ok; sc.onerror = () => { qrLaden = null; nein(new Error("QR-Code konnte nicht geladen werden.")); }; document.head.appendChild(sc); });
  return qrLaden;
}
/* Logo als data:-Adresse, damit es in SVG/PNG-Dateien eingebettet ist */
async function qrLogo() {
  if (logoDaten !== null) return logoDaten;
  logoDaten = "";
  if (!LMR.logo) return logoDaten;
  try { const b = await (await fetch(LMR.logo, { credentials: "same-origin" })).blob();
    logoDaten = await new Promise(ok => { const r = new FileReader(); r.onload = () => ok(String(r.result)); r.onerror = () => ok(""); r.readAsDataURL(b); }); } catch (e) {}
  return logoDaten;
}
/* SVG eines QR-Codes: Markenfarbe, ruhige Zone, optional Logo in der Mitte (Fehlerkorrektur H) */
function qrSVG(text, o) {
  o = o || {}; const q = window.qrcode(0, o.logo ? "H" : "M"); q.addData(text); q.make();
  const n = q.getModuleCount(), m = 4, g = n + 2 * m;
  let fl = o.logo ? Math.round(n * 0.22) : 0; if (fl && (n - fl) % 2) fl++; const l0 = (n - fl) / 2; // Logo-Fläche ca. 22 % der Breite, mittig
  let d = "";
  for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) {
    if (fl && x >= l0 - 1 && x < l0 + fl + 1 && y >= l0 - 1 && y < l0 + fl + 1) continue; // Platz fürs Logo
    if (q.isDark(y, x)) d += `M${x + m} ${y + m}h1v1h-1z`;
  }
  const farbe = o.farbe || "#016a6d";
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${g} ${g}" shape-rendering="crispEdges" role="img" aria-label="QR-Code"><rect width="${g}" height="${g}" fill="#fff"/><path d="${d}" fill="${farbe}"/>`
    + (fl ? `<rect x="${l0 + m - 0.5}" y="${l0 + m - 0.5}" width="${fl + 1}" height="${fl + 1}" rx="1.2" fill="#fff"/><image href="${o.logo}" x="${l0 + m}" y="${l0 + m}" width="${fl}" height="${fl}" preserveAspectRatio="xMidYMid meet"/>` : "") + `</svg>`;
}
function herunterladen(blob, name) { const a = document.createElement("a"); a.href = URL.createObjectURL(blob); a.download = name; document.body.appendChild(a); a.click(); setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 500); }
function qrPNG(svg, px) {
  return new Promise((ok, nein) => { const img = new Image(); img.onload = () => { const c = document.createElement("canvas"); c.width = c.height = px; const x = c.getContext("2d"); x.imageSmoothingEnabled = false; x.drawImage(img, 0, 0, px, px); c.toBlob(b => b ? ok(b) : nein(new Error("PNG"))); };
    img.onerror = () => nein(new Error("PNG konnte nicht erzeugt werden.")); img.src = "data:image/svg+xml;charset=utf-8," + encodeURIComponent(svg); });
}
async function kopieren(text) { try { await navigator.clipboard.writeText(text); toast("Link kopiert"); } catch (e) { window.prompt("Link kopieren:", text); } }
/* ---------- Fotos groß (ab 3.5.0): Bild, Bildtext, Pfeile, Wischen, unten Seitenanzeige „3 / 12“ mit Vorschaubildern ---------- */
function lightbox(bilder, start) {
  if (!bilder.length) return;
  let i = Math.max(0, Math.min(start || 0, bilder.length - 1)); const zurueck = document.activeElement;
  OVL.innerHTML = `<div class="lmr-lb" role="dialog" aria-modal="true" aria-label="Fotos">
    <button type="button" class="lb-zu" data-lbx aria-label="Schließen">×</button>
    ${bilder.length > 1 ? `<button type="button" class="lb-pfeil l" data-lbp aria-label="Vorheriges Foto">‹</button><button type="button" class="lb-pfeil r" data-lbn aria-label="Nächstes Foto">›</button>` : ""}
    <figure class="lb-bild"><img alt=""><figcaption></figcaption></figure>
    <div class="lb-unten"><span class="lb-zahl" aria-live="polite"></span>${bilder.length > 1 ? `<div class="lb-thumbs">${bilder.map((b, k) => `<button type="button" data-lbi="${k}" aria-label="Foto ${k + 1}"><img src="${h(b.thumb || b.url)}" alt="" loading="lazy"></button>`).join("")}</div>` : ""}</div></div>`;
  const lb = OVL.firstChild, img = $(".lb-bild img", lb), cap = $(".lb-bild figcaption", lb);
  const zeigen = k => {
    i = (k + bilder.length) % bilder.length; const b = bilder[i];
    img.src = b.url; img.alt = b.text || ""; cap.textContent = b.text || ""; cap.hidden = !b.text;
    $(".lb-zahl", lb).textContent = `${i + 1} / ${bilder.length}`;
    $$("[data-lbi]", lb).forEach(x => { const an = +x.dataset.lbi === i; x.classList.toggle("an", an); if (an) { x.setAttribute("aria-current", "true"); x.scrollIntoView({ block: "nearest", inline: "center" }); } else x.removeAttribute("aria-current"); });
    [i - 1, i + 1].forEach(n => { const v = bilder[(n + bilder.length) % bilder.length]; if (v) { const p = new Image(); p.src = v.url; } }); // Nachbarn vorladen
  };
  const zu = () => { document.removeEventListener("keydown", taste, true); close(); if (zurueck && zurueck.focus) zurueck.focus(); };
  const taste = e => { if (!document.body.contains(lb)) { document.removeEventListener("keydown", taste, true); return; }
    if (e.key === "Escape") { e.preventDefault(); zu(); } else if (e.key === "ArrowRight") { e.preventDefault(); zeigen(i + 1); } else if (e.key === "ArrowLeft") { e.preventDefault(); zeigen(i - 1); } };
  document.addEventListener("keydown", taste, true);
  $("[data-lbx]", lb).onclick = zu;
  const p = $("[data-lbp]", lb), n = $("[data-lbn]", lb); if (p) p.onclick = () => zeigen(i - 1); if (n) n.onclick = () => zeigen(i + 1);
  $$("[data-lbi]", lb).forEach(x => x.onclick = () => zeigen(+x.dataset.lbi));
  lb.addEventListener("click", e => { if (e.target === lb || e.target.classList.contains("lb-bild")) zu(); });
  let x0 = null; const fig = $(".lb-bild", lb);
  fig.addEventListener("pointerdown", e => { x0 = e.clientX; });
  fig.addEventListener("pointerup", e => { if (x0 !== null && Math.abs(e.clientX - x0) > 50 && bilder.length > 1) zeigen(i + (e.clientX < x0 ? 1 : -1)); x0 = null; });
  zeigen(i); $("[data-lbx]", lb).focus();
}
/* ---------- Shop: Übersicht, Detail, Buchung ---------- */
// ab 3.0.0: Preiskategorien (t.prices.cats) und Zusatzleistungen (pro Person/Buchung, wählbar/inklusive, online/vor Ort)
const catsOf = t => (t.prices && t.prices.cats) || [{ id: 0, name: "Erwachsene", note: "", price: t.price, is_child: false, total: t.price }];
const catOf = (t, id) => catsOf(t).find(c => c.id === id) || catsOf(t)[0];
const admP = (a, cat) => cat && cat.is_child && a.price_child !== null && a.price_child !== undefined ? a.price_child : a.price_adult;
const catPrice = (t, cat, opts) => Math.round(t.admissions.reduce((p, a) => p + (a.unit === "person" && a.pay === "online" && (a.mode === "incl" || (opts || []).includes(a.id)) ? admP(a, cat) : 0), cat.price) * 100) / 100;
const ezZ = t => t.room_mode ? (t.single_supp || 0) : 0; // ab 3.1.0: Einzelzimmerzuschlag
const travPrice = (t, x) => catPrice(t, catOf(t, x.cat), x.opts) + (t.room_mode && x.room === "ez" ? ezZ(t) : 0);
const ppLabel = (t, incl) => t.room_mode ? (incl ? "p. P. im DZ inkl. Leistungen" : "p. P. im Doppelzimmer") : (incl ? "p. P. inkl. Leistungen" : "pro Person");
const roomName = r => r === "ez" ? "Einzelzimmer" : r === "dz" ? "Doppelzimmer" : "";
const catLabel = c => c.name + (c.note ? " (" + c.note + ")" : "");
function discountFor(c, t, trav, sub) {
  if (!c) return 0; let v = 0;
  if (c.type === "prozent") v = sub * c.value / 100;
  else if (c.type === "betrag") v = c.value;
  else if (c.type === "frei") v = trav.map(x => catPrice(t, catOf(t, x.cat), [])).sort((a, b) => b - a).slice(0, Math.max(1, c.value | 0)).reduce((a, b) => a + b, 0);
  else if (c.type === "gutschein") v = c.balance;
  return Math.round(Math.min(v, sub) * 100) / 100;
}
const freeOf = t => t.bus.bookable - t.taken.length;
function availBadge(free, zeigen) { if (free <= 0) return `<span class="avail none">Ausgebucht</span>`; if (zeigen === false) return ""; if (free <= 8) return `<span class="avail low">Nur noch ${free} Plätze</span>`; return `<span class="avail ok">${free} Plätze frei</span>`; }
const legal = () => { const c = S.cfg; const a = c.agb_url ? `<a href="${h(c.agb_url)}" target="_blank" rel="noopener">Reisebedingungen</a>` : "Reisebedingungen";
  const p = c.privacy_url ? `<a href="${h(c.privacy_url)}" target="_blank" rel="noopener">Datenschutzerklärung</a>` : "Datenschutzerklärung"; return `Ich akzeptiere die ${a} und habe die ${p} gelesen.`; };

async function viewList() {
  VIEW.innerHTML = `<div class="loading">Reisen werden geladen …</div>`;
  try { if (!S.trips) S.trips = (await api("public/trips")).trips; } catch (e) { VIEW.innerHTML = `<div class="empty">${h(e.message)}</div>`; return; }
  const all = S.trips, cats = S.cfg.categories, lands = Object.keys(S.cfg.countries).filter(k => all.some(t => t.country === k));
  const list = all.filter(t => (V.cat === "all" || t.category_id === +V.cat) && (V.country === "all" || t.country === V.country));
  const sorters = { date: (a, b) => a.start_date.localeCompare(b.start_date), pa: (a, b) => a.prices.adult - b.prices.adult || a.start_date.localeCompare(b.start_date),
    pd: (a, b) => b.prices.adult - a.prices.adult || a.start_date.localeCompare(b.start_date), land: (a, b) => lands.indexOf(a.country) - lands.indexOf(b.country) || a.start_date.localeCompare(b.start_date) };
  list.sort(sorters[V.sort]);
  const cnt = c => all.filter(t => (c === "all" || t.category_id === +c) && (V.country === "all" || t.country === V.country)).length;
  const ccnt = c => all.filter(t => (c === "all" || t.country === c) && (V.cat === "all" || t.category_id === +V.cat)).length;
  VIEW.innerHTML = `<div class="filters">
    <div class="frow" role="group" aria-label="Kategorie"><button type="button" class="chip" data-cat="all" aria-pressed="${V.cat === "all"}">Alle Reisen <span class="c">${cnt("all")}</span></button>
      ${cats.filter(c => cnt(c.id) || V.cat === String(c.id)).map(c => `<button type="button" class="chip" data-cat="${c.id}" aria-pressed="${V.cat === String(c.id)}">${h(c.name)} <span class="c">${cnt(c.id)}</span></button>`).join("")}</div>
    <div class="frow"><span class="label">Land</span><button type="button" class="chip" data-land="all" aria-pressed="${V.country === "all"}">Alle <span class="c">${ccnt("all")}</span></button>
      ${lands.map(c => `<button type="button" class="chip" data-land="${c}" aria-pressed="${V.country === c}">${c} · ${h(S.cfg.countries[c])} <span class="c">${ccnt(c)}</span></button>`).join("")}
      <div class="sortsel"><label class="label" for="lmr-sort">Sortieren</label><select id="lmr-sort"><option value="date">Reisedatum</option><option value="pa">Preis aufsteigend</option><option value="pd">Preis absteigend</option><option value="land">Land</option></select></div></div></div>
    ${list.length ? `<div class="grid">${list.map(card).join("")}</div>` : `<div class="empty">${all.length ? `Für diese Auswahl gibt es derzeit keine Reisen. <button type="button" class="btn ghost sm" data-clr>Filter zurücksetzen</button>` : "Derzeit sind keine Reisen online. Schauen Sie bald wieder vorbei!"}</div>`}`;
  $("#lmr-sort").value = V.sort; $("#lmr-sort").onchange = e => { V.sort = e.target.value; viewList(); };
  $$("[data-cat]").forEach(b => b.onclick = () => { V.cat = b.dataset.cat; viewList(); });
  $$("[data-land]").forEach(b => b.onclick = () => { V.country = b.dataset.land; viewList(); });
  const c = $("[data-clr]"); if (c) c.onclick = () => { V.cat = "all"; V.country = "all"; viewList(); };
}
function card(t) {
  const andere = catsOf(t).filter(c => c.total !== t.prices.adult).slice(0, 2);
  return `<article class="card"><a class="pic" href="#/reise/${t.id}" tabindex="-1" aria-hidden="true">${scene(t)}<span class="flag">${t.country}</span>${t.cat ? `<span class="catb">${h(t.cat)}</span>` : ""}</a>
   <div class="cbody"><span class="date">${tripDate(t)}${t.end_date ? ` · ${days(t)} Tage` : ""}</span><h3>${h(t.title)}</h3><p class="t">${h(t.short_text)}</p>
   <div class="cfoot"><div><div class="price">${eur(t.prices.adult)} <small>${ppLabel(t, t.incl)}</small></div>${andere.length ? `<span class="small muted">${andere.map(c => h(c.name) + " " + eur(c.total)).join(" · ")}</span>` : ""}${availBadge(t.free, t.show_free !== false)}</div>
   <a class="btn" href="#/reise/${t.id}" aria-label="Details zu ${h(t.title)}">Details</a></div></div></article>`;
}

async function loadTrip(id) {
  if (V.trip && V.trip.id === id && V.tripLoaded && Date.now() - V.tripLoaded < 20000) return V.trip;
  const t = (await api("public/trip", null, { query: { id } })).trip;
  if (!V.trip || V.trip.id !== id) { const erw = catsOf(t).find(c => !c.is_child) || catsOf(t)[0]; Object.assign(V, { cnt: { [erw.id]: 2 }, extras: [], stop: null, sel: [], trav: [], form: {}, code: null, codeMsg: "", err: "", step: 1 }); }
  V.trip = t; V.tripLoaded = Date.now(); return t;
}
const personen = () => Object.values(V.cnt || {}).reduce((a, b) => a + b, 0);
function minInfo(t) {
  if (!t.min_pax || t.show_min === false) return "";
  return t.booked >= t.min_pax ? `<div class="minbar ok">Durchführung gesichert – Mindestteilnehmerzahl erreicht</div>`
    : `<div class="minbar">Die Reise findet ab <b>${t.min_pax} Teilnehmenden</b> statt. Noch <b>${t.min_pax - t.booked}</b> Anmeldungen bis zur gesicherten Durchführung.</div>`;
}
// ab 3.3.2: „zahlbar vor Ort“ allein – nicht zusätzlich „inklusive“ (sonst klingt es, als wäre es im Preis enthalten)
const pillZL = a => a.pay === "vorort" ? `<span class="pill vorort">zahlbar vor Ort</span>` : a.mode === "incl" ? `<span class="pill durch">inklusive</span>` : `<span class="pill entwurf">wählbar</span>`;
async function viewDetail(id) {
  VIEW.innerHTML = `<div class="loading">Reise wird geladen …</div>`;
  let t; try { t = await loadTrip(id); } catch (e) { VIEW.innerHTML = `<div class="empty">${h(e.message)} <a class="btn ghost sm" href="#/">Alle Reisen</a></div>`; return; }
  if (!V.stop || !t.stops.some(s => s.id === V.stop)) V.stop = t.stops[0] ? t.stops[0].id : null;
  const cats = catsOf(t), persons = personen(), free = freeOf(t), sub = cats.reduce((s, c) => s + (V.cnt[c.id] || 0) * c.total, 0) + (persons === 1 ? ezZ(t) : 0);
  const can = t.bookable && persons > 0 && free >= persons && V.stop;
  const zl = t.admissions, vorOrt = zl.filter(a => a.pay === "vorort"), kidCol = zl.some(a => a.price_child !== null && a.price_child !== a.price_adult);
  VIEW.innerHTML = `<a class="back" href="#/">← Alle Reisen</a>
  <div class="detail"><div>
    <div class="hero-wrap"><div class="pic hero${t.image_url || (t.gallery || []).length ? " zoom" : ""}" ${t.image_url || (t.gallery || []).length ? `role="button" tabindex="0" aria-label="Foto groß anzeigen" data-hero` : ""}>${scene(t)}<span class="flag">${t.country}</span></div>
    ${(t.gallery || []).length ? (() => { // ab 3.5.2: Klick auf ein Vorschaubild zeigt es im Titelbild, Klick ins Titelbild öffnet die große Ansicht
      const alle = (t.image_url ? [{ thumb: t.image_url, text: t.title }] : []).concat(t.gallery), zeig = alle.slice(0, 5), rest = alle.length - zeig.length;
      return `<div class="hero-thumbs" aria-label="Fotos zur Reise">${zeig.map((g, i) => `<button type="button" class="gal-th${i === 0 && t.image_url ? " an" : ""}" data-th="${i}" aria-label="Foto ${i + 1} von ${alle.length} im Titelbild zeigen"><img src="${h(g.thumb)}" alt="" loading="lazy">${i === zeig.length - 1 && rest > 0 ? `<span class="gal-mehr">+${rest}</span>` : ""}</button>`).join("")}</div>`; })() : ""}</div>
    <div class="dhead"><span class="label">${h(t.cat || "")}${t.cat ? " · " : ""}${h(S.cfg.countries[t.country] || t.country)}</span><h1>${h(t.title)}</h1></div>
    <div class="meta"><span>Termin <b>${tripDate(t)}</b></span><span>Dauer <b>${t.end_date ? days(t) + " Tage" : "Tagesfahrt"}</b></span>${t.min_pax && t.show_min !== false ? `<span>Mindestteilnehmer <b>${t.min_pax}</b></span>` : ""}</div>
    ${t.status === "cancelled" ? `<div class="minbar bad">Diese Reise wurde abgesagt.</div>` : ""}
    <div class="prose"><p class="lead">${h(t.short_text)}</p><div class="rich">${t.description || ""}</div>
      ${t.services ? `<h3>Leistungen</h3><div class="rich">${t.services}</div>` : ""}
      <h3>${t.room_mode ? "Preise pro Person im Doppelzimmer" : "Preise pro Person"}</h3>
      <div class="tscroll"><table><thead><tr><th></th><th class="r">Fahrpreis</th>${zl.some(a => a.mode === "incl" && a.unit === "person" && a.pay === "online") ? `<th class="r">Reisepreis inkl. Leistungen</th>` : ""}</tr></thead><tbody>
       ${cats.map(c => `<tr><td>${h(c.name)}${c.note ? ` <span class="muted">${h(c.note)}</span>` : ""}</td><td class="r">${eur(c.price)}</td>${zl.some(a => a.mode === "incl" && a.unit === "person" && a.pay === "online") ? `<td class="r"><b>${eur(c.total)}</b></td>` : ""}</tr>`).join("")}
      </tbody></table></div>
      ${zl.length ? `<h3>Zusatzleistungen</h3>
      <div class="tscroll"><table><thead><tr><th>Leistung</th><th class="r">Preis</th>${kidCol ? `<th class="r">Kinder</th>` : ""}</tr></thead><tbody>
       ${zl.map(a => `<tr><td>${h(a.name)} ${pillZL(a)}${a.description ? `<br><span class="small muted">${h(a.description)}</span>` : ""}</td><td class="r">${eur(a.price_adult)} <span class="small muted">${a.unit === "buchung" ? "pro Buchung" : "p. P."}</span></td>${kidCol ? `<td class="r">${a.unit === "person" ? (a.price_child === null ? eur(a.price_adult) : a.price_child ? eur(a.price_child) : "frei") : "–"}</td>` : ""}</tr>`).join("")}
      </tbody></table></div>
      ${zl.some(a => a.mode === "opt") ? `<p class="small muted">Wählbare Leistungen buchen Sie im Buchungsschritt dazu.</p>` : ""}
      ${vorOrt.length ? `<p class="vorort-hinweis">${vorOrt.map(a => h(a.name)).join(", ")} ${vorOrt.length > 1 ? "werden" : "wird"} vor Ort bezahlt und ${vorOrt.length > 1 ? "sind" : "ist"} nicht im Reisepreis enthalten.</p>` : ""}` : ""}
      ${t.room_mode ? `<p class="ezinfo">Einzelzimmerzuschlag <b>${eur(ezZ(t))}</b> pro Person – wählbar bei der Buchung. Wer allein bucht, reist immer im Einzelzimmer.</p>` : ""}
      ${t.storno ? `<details class="storno-info"><summary>Stornobedingungen</summary><p class="small">${h(t.storno)}</p></details>` : ""}
      <h3>Abfahrtsorte und Rückkunft</h3>
      <div class="tscroll"><table><thead><tr><th>Zustieg</th><th>Abfahrt</th><th>Rückkunft ca.</th></tr></thead><tbody>
      ${t.stops.map(s => `<tr><td>${h(s.name)}</td><td>${s.dep} Uhr</td><td>${s.ret ? s.ret + " Uhr" : "–"}</td></tr>`).join("")}</tbody></table></div>
      ${t.show_free !== false ? `<h3>Ihr Bus</h3>
      <div class="busbox"><div class="pic">${busPic(t.bus)}</div><div class="bb"><b>${h(t.bus.name)}</b>${eqChips(t.bus.equipment)}</div></div>` : ""}
    </div></div>
    <aside class="box" aria-label="Buchung">
      <div><div class="price">${eur(t.prices.adult)} <small>${ppLabel(t, t.admissions.some(a => a.mode === "incl" && a.unit === "person" && a.pay === "online"))}</small></div>${availBadge(free, t.show_free !== false)}</div>
      ${cats.map(c => `<div class="steprow"><span><b>${h(cats.length > 1 ? c.name : "Personen")}</b>${c.note ? ` <span class="hint">${h(c.note)}</span>` : ""}${cats.length > 1 ? `<br><span class="hint">${eur(c.total)}</span>` : ""}</span><div class="stepper"><button type="button" data-p="${c.id}" data-d="-1" aria-label="Weniger ${h(c.name)}">−</button><span aria-live="polite">${V.cnt[c.id] || 0}</span><button type="button" data-p="${c.id}" data-d="1" aria-label="Mehr ${h(c.name)}">+</button></div></div>`).join("")}
      <div class="field"><label for="lmr-st">Abfahrtsort</label><select id="lmr-st">${t.stops.map(s => `<option value="${s.id}">${h(s.name)} – ${s.dep} Uhr</option>`).join("")}</select></div>
      ${t.room_mode && persons === 1 && ezZ(t) ? `<p class="hint">inkl. Einzelzimmerzuschlag ${eur(ezZ(t))}</p>` : ""}
      <div class="sum"><span>Gesamt</span><span class="price">${eur(sub)}</span></div>
      ${t.admissions.some(a => a.mode === "opt") ? `<p class="hint">Zusatzleistungen wählen Sie im nächsten Schritt.</p>` : ""}
      <button type="button" class="btn cta" data-go ${can ? "" : "disabled"}>${t.seat_select === false ? "Weiter zu den Reisenden" : "Sitzplätze wählen"}</button>
      ${t.bookable && free < persons ? `<p class="err">${free <= 0 ? "Diese Reise ist ausgebucht." : "Es sind nur noch " + free + " Plätze frei."}</p>` : ""}
      ${t.status === "online" ? minInfo(t) : ""}
      <p class="small muted">Zahlung auf Rechnung${t.pay_until && t.pay_until >= todayISO() ? `, zahlbar bis ${fmtS(t.pay_until)}` : ""}.${S.cfg.phone ? ` Fragen? Telefon <b>${h(S.cfg.phone)}</b>` : ""}</p>
      ${t.kurz_url ? `<div class="teilen"><span class="label">Reise teilen</span><div class="teilen-zeile"><div class="teilen-qr" id="lmr-tqr" aria-hidden="true"></div><div class="stack"><span class="small muted">Mit dem Handy scannen oder Link weitergeben:</span><a class="small teilen-link" href="${h(t.kurz_url)}">${h(t.kurz_url.replace(/^https?:\/\//, ""))}</a><div class="row"><button type="button" class="btn ghost sm" data-tk>Link kopieren</button>${navigator.share ? `<button type="button" class="btn ghost sm" data-ts>Teilen …</button>` : ""}</div></div></div></div>` : ""}
    </aside></div>`;
  if (t.kurz_url) {
    $("[data-tk]").onclick = () => kopieren(t.kurz_url);
    const ts = $("[data-ts]"); if (ts) ts.onclick = () => navigator.share({ title: t.title, text: t.short_text, url: t.kurz_url }).catch(() => {});
    qrBereit().then(qrLogo).then(lg => { const el = $("#lmr-tqr"); if (el) el.innerHTML = qrSVG(t.kurz_url, { logo: lg }); }).catch(() => {});
  }
  if (V.stop) $("#lmr-st").value = V.stop; $("#lmr-st").onchange = e => V.stop = +e.target.value;
  // ab 3.5.0: Fotos groß anzeigen (Titelbild + Galerie)
  const bilder = (t.image_url ? [{ url: t.image_url, thumb: t.image_url, text: t.title }] : []).concat(t.gallery || []);
  let heroI = 0; const hero = $("[data-hero]");
  if (hero) { hero.onclick = () => lightbox(bilder, heroI); hero.onkeydown = e => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); lightbox(bilder, heroI); } }; }
  $$("[data-th]").forEach(b => b.onclick = () => {
    const k = +b.dataset.th; if (k === heroI && $("img", hero)) return lightbox(bilder, k); // zweiter Klick: groß
    heroI = k; const g = bilder[k];
    hero.innerHTML = `<img src="${h(g.url)}" alt="${h(g.text || "")}"${k === 0 && t.image_url ? "" : ` class="gal-voll"`}>` + (g.text && !(k === 0 && t.image_url) ? `<span class="hero-text">${h(g.text)}</span>` : "") + `<span class="flag">${t.country}</span>`;
    $$("[data-th]").forEach(x => x.classList.toggle("an", x === b));
  });
  const max = S.cfg.max_persons || 20;
  $$("[data-p]").forEach(b => b.onclick = () => {
    const c = +b.dataset.p, neu = Object.assign({}, V.cnt); neu[c] = (neu[c] || 0) + +b.dataset.d;
    const summe = Object.values(neu).reduce((a, x) => a + x, 0);
    if (neu[c] < 0 || summe < 1) return; if (summe > max) return toast(`Online sind bis zu ${max} Personen möglich – für Gruppen rufen Sie uns bitte an.`);
    if (!cats.some(k => !k.is_child && (neu[k.id] || 0) > 0)) return toast("Kinder reisen nur in Begleitung eines Erwachsenen.");
    V.cnt = neu; keepScroll(() => viewDetail(id));
  });
  const g = $("[data-go]"); if (g) g.onclick = () => {
    if (t.seat_select === false) { buildTrav(t); V.step = 2; location.hash = "#/buchen/" + t.id; return; }
    V.sel = V.sel.filter(s => !t.taken.includes(s)).slice(0, persons); V.step = 1; location.hash = "#/buchen/" + t.id; };
}

function stepsBar(t) { const L = t && t.seat_select === false ? ["Reisende & Daten", "Bestätigung"] : ["Sitzplätze", "Reisende & Daten", "Bestätigung"], off = L.length === 2 ? 1 : 0;
  return `<div class="steps">${L.map((l, i) => `<span class="${i + 1 + off === V.step ? "on" : (i + 1 + off < V.step ? "done" : "")}">${i + 1}. ${l}</span>`).join("")}</div>`; }
/* Reisende aus der Personenzahl je Kategorie (und – mit Sitzplatzwahl – den gewählten Plätzen) */
function buildTrav(t) {
  const liste = []; catsOf(t).forEach(c => { for (let i = 0; i < (V.cnt[c.id] || 0); i++) liste.push(c.id); });
  const seats = V.sel.slice().sort((a, b) => a - b), old = V.trav;
  const gleich = liste.length === old.length;
  V.trav = liste.map((cat, i) => { const o = old[i] || {}; return { seat: t.seat_select === false ? 0 : seats[i], name: o.name || "", cat: o.cat !== undefined && gleich ? o.cat : cat, opts: o.opts || [],
    room: !t.room_mode ? null : liste.length === 1 ? "ez" : gleich && o.room ? o.room : (liste.length % 2 && i === liste.length - 1 ? "ez" : "dz") }; });
}
function calc(t) {
  let trav = V.trav.length ? V.trav : catsOf(t).flatMap(c => Array.from({ length: V.cnt[c.id] || 0 }, () => ({ cat: c.id, opts: [], room: "dz" })));
  if (t.room_mode && trav.length === 1) trav = [Object.assign({}, trav[0], { room: "ez" })];
  let sub = trav.reduce((a, x) => a + travPrice(t, x), 0), onsite = 0;
  t.admissions.forEach(a => {
    if (a.unit === "buchung") { if (a.mode === "incl" || (V.extras || []).includes(a.id)) { if (a.pay === "vorort") onsite += a.price_adult; else sub += a.price_adult; } }
    else if (a.pay === "vorort") trav.forEach(x => { if (a.mode === "incl" || x.opts.includes(a.id)) onsite += admP(a, catOf(t, x.cat)); });
  });
  sub = Math.round(sub * 100) / 100;
  const disc = discountFor(V.code, t, trav, sub);
  return { trav, sub, disc, onsite: Math.round(onsite * 100) / 100, total: Math.round((sub - disc) * 100) / 100 };
}
function linesHTML(t) {
  const { trav, disc, total, onsite } = calc(t); let L = "";
  catsOf(t).forEach(c => { const n = trav.filter(x => catOf(t, x.cat).id === c.id).length; if (n) L += `<div><span>${n} × ${h(c.name)}${t.room_mode ? " im DZ" : ""} à ${eur(c.total)}</span><span>${eur(n * c.total)}</span></div>`; });
  const nEz = t.room_mode ? trav.filter(x => x.room === "ez").length : 0;
  if (nEz && ezZ(t)) L += `<div><span>${nEz} × Einzelzimmerzuschlag à ${eur(ezZ(t))}</span><span>${eur(nEz * ezZ(t))}</span></div>`;
  const vor = [];
  t.admissions.forEach(a => {
    if (a.unit === "buchung") {
      if (!(a.mode === "incl" || (V.extras || []).includes(a.id))) return;
      if (a.pay === "vorort") vor.push([`${h(a.name)} (pro Buchung)`, a.price_adult]);
      else L += `<div><span>${h(a.name)}${a.mode === "incl" ? " (inkl.)" : ""}</span><span>${eur(a.price_adult)}</span></div>`;
      return; }
    const wer = trav.filter(x => a.mode === "incl" || x.opts.includes(a.id)); if (!wer.length) return;
    const preise = wer.map(x => admP(a, catOf(t, x.cat))), betrag = preise.reduce((s, p) => s + p, 0);
    const menge = preise.every(p => p === preise[0]) ? `${wer.length} × ${eur(preise[0])}` : `${wer.length} Personen`;
    if (a.pay === "vorort") vor.push([`${h(a.name)} ${menge}`, betrag]);
    else if (a.mode === "opt") L += `<div><span>${h(a.name)} ${menge}</span><span>${eur(betrag)}</span></div>`;
  });
  if (disc) L += `<div class="disc"><span>Code ${h(V.code.code)}</span><span>−${eur(disc)}</span></div>`;
  return `<div class="lines">${L}</div><div class="sum"><span>Gesamt</span><span class="price">${eur(total)}</span></div>
    ${onsite ? `<div class="vorort-hinweis lines"><div class="vo-kopf"><span>Zahlbar vor Ort</span><span class="muted">nicht im Gesamtpreis</span></div>${vor.map(([txt, b]) => `<div><span>${txt}</span><span>${eur(b)}</span></div>`).join("")}${vor.length > 1 ? `<div class="vo-sum"><span>zusammen</span><span>${eur(onsite)}</span></div>` : ""}</div>` : ""}`;
}
function summaryBox(t, extra, withCode) {
  const st = t.stops.find(s => s.id === V.stop) || {};
  return `<aside class="box" id="lmr-sbox"><span class="label">Ihre Reise</span><h3>${h(t.title)}</h3>
   <div class="small">${tripDate(t)}<br>Zustieg: ${h(st.name || "")}, ${st.dep || ""} Uhr${st.ret ? `<br>Rückkunft ca. ${st.ret} Uhr` : ""}${V.sel.length ? `<br>Plätze: <b>${V.sel.slice().sort((a, b) => a - b).join(", ")}</b>` : ""}</div>
   <div id="lmr-lines">${linesHTML(t)}</div>
   ${withCode ? `<div class="field"><label for="lmr-cd">Rabatt- oder Gutscheincode</label><div class="codeform"><input type="text" id="lmr-cd" value="${h(V.code ? V.code.code : "")}" ${V.code ? "disabled" : ""} autocomplete="off" autocapitalize="characters"><button type="button" class="btn ghost sm" data-cd>${V.code ? "Entfernen" : "Einlösen"}</button></div>
     <div>${V.codeMsg ? `<span class="${V.code ? "okt" : "err"}">${h(V.codeMsg)}</span>` : ""}</div></div>` : ""}${extra || ""}</aside>`;
}
function bindCode(t) {
  const b = $("[data-cd]"); if (!b) return;
  const rerender = () => { $("#lmr-sbox").outerHTML = summaryBox(t, "", true); bindCode(t); };
  b.onclick = async () => {
    if (V.pp) ppCancel(); // Betrag ändert sich → laufende PayPal-Reservierung verwerfen
    if (V.code) { V.code = null; V.codeMsg = ""; return rerender(); }
    const code = $("#lmr-cd").value.trim(); if (!code) return;
    busy(b, true);
    try { const r = await api("public/code", { trip_id: t.id, code, travelers: V.trav }); V.code = r; V.codeMsg = r.label + " wird abgezogen."; }
    catch (e) { V.code = null; V.codeMsg = e.message; }
    rerender();
  };
  $("#lmr-cd").onkeydown = e => { if (e.key === "Enter") { e.preventDefault(); b.click(); } };
}
async function viewBook(id) {
  let t; try { t = await loadTrip(id); } catch (e) { VIEW.innerHTML = `<div class="empty">${h(e.message)}</div>`; return; }
  if (!t.bookable) { location.hash = "#/reise/" + id; return; }
  if (!V.stop) V.stop = t.stops[0] && t.stops[0].id;
  const persons = personen(), ohneSitz = t.seat_select === false;
  if (ohneSitz) { if (V.trav.length !== persons) buildTrav(t); V.step = 2; }
  else if (V.step !== 2 || V.trav.length !== persons) V.step = V.step === 2 && V.trav.length === persons ? 2 : 1;
  if (V.step === 1) {
    V.sel = V.sel.filter(s => !t.taken.includes(s));
    const left = persons - V.sel.length;
    VIEW.innerHTML = `<a class="back" href="#/reise/${t.id}">← Zurück zur Reise</a>${stepsBar(t)}
    <div class="book"><div><h2>Sitzplätze wählen</h2>
      <p class="muted intro">Bitte wählen Sie <b>${persons}</b> ${persons === 1 ? "Platz" : "Plätze"}. Grau markierte Plätze sind vergeben. Vorne ist die Fahrtrichtung, die Nummern laufen je Reihe von links nach rechts.</p>
      <p class="small muted">${h(t.bus.name)}</p>${busHTML(t.bus, "shop", { taken: t.taken, sel: V.sel })}</div>
    ${summaryBox(t, `<p class="counter ${left === 0 ? "done" : ""}" aria-live="polite">${left === 0 ? "Alle Plätze gewählt" : `Noch ${left} ${left === 1 ? "Platz" : "Plätze"} wählen`}</p><button type="button" class="btn cta" data-nx ${left !== 0 ? "disabled" : ""}>Weiter zu den Reisenden</button>`)}</div>`;
    $$("[data-seat]").forEach(b => b.onclick = () => { const n = +b.dataset.seat;
      if (V.sel.includes(n)) V.sel = V.sel.filter(x => x !== n); else if (V.sel.length < persons) V.sel.push(n); else { V.sel.shift(); V.sel.push(n); }
      keepScroll(() => viewBook(id)); });
    $("[data-nx]").onclick = () => { buildTrav(t); V.step = 2; viewBook(id); toTop(); };
    return;
  }
  const F = V.form, cats = catsOf(t), optP = t.admissions.filter(a => a.mode === "opt" && a.unit === "person"), optB = t.admissions.filter(a => a.mode === "opt" && a.unit === "buchung");
  const inkl = t.admissions.filter(a => a.mode === "incl");
  const preisTxt = (a, x) => { const p = x ? admP(a, catOf(t, x.cat)) : a.price_adult; return (p ? "+" + eur(p) : "frei") + (a.pay === "vorort" ? " · zahlbar vor Ort" : ""); };
  VIEW.innerHTML = `${ohneSitz ? `<a class="back" href="#/reise/${t.id}">← Zurück zur Reise</a>` : `<button type="button" class="back" data-bk>← Sitzplätze ändern</button>`}${stepsBar(t)}
  <div class="book"><form id="lmr-f" novalidate><h2>Reisende</h2>
    <p class="muted small intro">Bitte den Namen jeder mitreisenden Person eintragen.${ohneSitz ? " Die Sitzplätze teilen wir Ihnen zu." : ""}</p>
    <div class="trav">${V.trav.map((x, i) => `<div class="tr"><span class="sn">${ohneSitz ? "Person " + (i + 1) : "Platz " + x.seat}</span>
      <div class="field"><label for="lmr-tn${i}">Vor- und Nachname <span class="pflicht" aria-hidden="true">*</span></label><input type="text" id="lmr-tn${i}" data-i="${i}" data-k="name" value="${h(x.name)}" autocomplete="off"></div>
      <div class="field"><label for="lmr-tt${i}">Preis</label><select id="lmr-tt${i}" data-i="${i}" data-k="cat" ${cats.length > 1 ? "" : "disabled"}>${cats.map(c => `<option value="${c.id}">${h(catLabel(c))} – ${eur(c.total)}</option>`).join("")}</select></div>
      ${t.room_mode ? `<div class="field"><label for="lmr-tz${i}">Zimmer</label><select id="lmr-tz${i}" data-i="${i}" data-k="room" ${V.trav.length === 1 ? "disabled" : ""}><option value="dz">Doppelzimmer</option><option value="ez">Einzelzimmer (+${eur(ezZ(t))})</option></select></div>` : ""}
    </div>`).join("")}</div>
    ${t.room_mode ? `<p class="small muted">${V.trav.length === 1 ? "Bei einer Person wird immer das Einzelzimmer berechnet." : "Doppelzimmer werden zu zweit belegt – wer allein im Zimmer schläft, wählt „Einzelzimmer“."}</p>` : ""}
    ${optP.length || optB.length || inkl.length ? `<h2 class="mt">Zusatzleistungen</h2>
    <p class="muted small intro">Wählbare Leistungen kommen zum Reisepreis dazu.${t.admissions.some(a => a.pay === "vorort") ? " Leistungen mit „zahlbar vor Ort“ sind nicht im Rechnungsbetrag enthalten und werden vor Ort bezahlt." : ""}</p>
    <div class="zl">
      ${inkl.map(a => `<div class="zlrow"><div><b>${h(a.name)}</b> ${pillZL(a)}${a.description ? `<br><span class="small muted">${h(a.description)}</span>` : ""}</div><span class="small muted">${a.pay === "vorort" ? `${eur(a.price_adult)} ${a.unit === "buchung" ? "pro Buchung" : "p. P."}` : "im Preis enthalten"}</span></div>`).join("")}
      ${optP.map(a => `<div class="zlrow"><div><b>${h(a.name)}</b> ${pillZL(a)}${a.description ? `<br><span class="small muted">${h(a.description)}</span>` : ""}
          <div class="opts">${V.trav.length > 1 ? `<label class="alle"><input type="checkbox" data-all="${a.id}" ${V.trav.every(x => x.opts.includes(a.id)) ? "checked" : ""}> für alle</label>` : ""}
          ${V.trav.map((x, i) => `<label><input type="checkbox" data-i="${i}" data-opt="${a.id}" ${x.opts.includes(a.id) ? "checked" : ""}> ${h(x.name || (ohneSitz ? "Person " + (i + 1) : "Platz " + x.seat))} <span class="muted">(${preisTxt(a, x)})</span></label>`).join("")}</div></div></div>`).join("")}
      ${optB.map(a => `<div class="zlrow"><label class="chk"><input type="checkbox" data-ext="${a.id}" ${(V.extras || []).includes(a.id) ? "checked" : ""}> <span><b>${h(a.name)}</b> ${pillZL(a)}${a.description ? `<br><span class="small muted">${h(a.description)}</span>` : ""}</span></label><span class="small">${preisTxt(a)} <span class="muted">pro Buchung</span></span></div>`).join("")}
    </div>` : ""}
    <h2 class="mt">Rechnungsadresse</h2><p class="small muted pflicht-hinweis"><span class="pflicht">*</span> Pflichtfeld</p>
    <div class="form2">
      <div class="field full"><label for="lmr-fn">Vor- und Nachname <span class="pflicht" aria-hidden="true">*</span></label><input type="text" id="lmr-fn" autocomplete="name" value="${h(F.name || "")}"></div>
      <div class="field full"><label for="lmr-fs">Straße und Hausnummer <span class="pflicht" aria-hidden="true">*</span></label><input type="text" id="lmr-fs" autocomplete="street-address" value="${h(F.street || "")}"></div>
      <div class="field"><label for="lmr-fz">PLZ <span class="pflicht" aria-hidden="true">*</span></label><input type="text" id="lmr-fz" inputmode="numeric" autocomplete="postal-code" value="${h(F.zip || "")}"></div>
      <div class="field"><label for="lmr-fc">Ort <span class="pflicht" aria-hidden="true">*</span></label><input type="text" id="lmr-fc" autocomplete="address-level2" value="${h(F.city || "")}"></div>
      <div class="field"><label for="lmr-fe">E-Mail <span class="pflicht" aria-hidden="true">*</span></label><input type="email" id="lmr-fe" autocomplete="email" value="${h(F.email || "")}"></div>
      <div class="field"><label for="lmr-fp">Telefon <span class="pflicht" aria-hidden="true">*</span></label><input type="tel" id="lmr-fp" autocomplete="tel" value="${h(F.phone || "")}"></div>
      <div class="hp" aria-hidden="true"><label>Website<input type="text" id="lmr-web" tabindex="-1" autocomplete="off"></label></div></div>
    <h2 class="mt">Zahlung</h2>
    <div class="pay"><label><input type="radio" name="lmr-pay" value="invoice" ${V.pay !== "paypal" ? "checked" : ""}> <span><b>Rechnung</b><br><span class="small muted">Sie erhalten die Zahlungsinformationen per E-Mail. ${t.pay_until && t.pay_until >= todayISO() ? `Zahlbar bis <b>${fmtS(t.pay_until) /* ab 3.6.0: Zahlungsziel der Reise */}</b>.` : `Zahlbar innerhalb von ${S.cfg.pay_days} Tagen, spätestens ${S.cfg.pay_before} Tage vor Abreise.`}</span></span></label>
      ${S.cfg.paypal ? `<label><input type="radio" name="lmr-pay" value="paypal" ${V.pay === "paypal" ? "checked" : ""}> <span><b>PayPal</b><br><span class="small muted">Sofort bezahlen mit PayPal${S.cfg.paypal.sandbox ? "" : ", Lastschrift oder Karte"} – Ihre Buchung ist damit gleich fix.</span></span></label>`
        : ""}
      ${(S.cfg.zahlungsarten || []).map(z => `<label><input type="radio" name="lmr-pay" value="${h(z.key)}" ${V.pay === z.key ? "checked" : ""}> <span><b>${h(z.name)}</b><br><span class="small muted">${h(z.text || "Sie werden zur sicheren Bezahlseite weitergeleitet.")} Ihre Plätze sind währenddessen ${z.hold} Minuten reserviert.</span></span></label>`).join("")}</div>
    <div class="field mt"><label for="lmr-fm">Anmerkung (optional)</label><textarea id="lmr-fm" placeholder="z. B. Rollator, Rollstuhl, Einzelzimmer, Sitzwunsch">${h(F.note || "")}</textarea></div>
    <label class="chk mt"><input type="checkbox" id="lmr-agb" ${F.agb ? "checked" : ""}> <span>${legal()}</span></label>
    ${V.err ? `<p class="err mt" role="alert">${h(V.err)}</p>` : ""}
    <button type="submit" class="btn cta mt" ${V.pay === "paypal" ? "hidden" : ""}>Kostenpflichtig buchen</button>
    <div class="ppbox mt" id="lmr-ppw" ${V.pay === "paypal" ? "" : "hidden"}><p class="small">Mit Klick auf den PayPal-Button buchen Sie kostenpflichtig. Ihre Plätze sind während der Zahlung ${S.cfg.paypal ? S.cfg.paypal.hold : 15} Minuten für Sie reserviert.</p>
      <div id="lmr-ppbtn"><span class="small muted">PayPal wird geladen …</span></div>${S.cfg.paypal && S.cfg.paypal.sandbox ? `<p class="hint">Testmodus: Es wird kein echtes Geld abgebucht. Zum Testen ein PayPal-Sandbox-Käuferkonto verwenden.</p>` : ""}</div>
  </form>${summaryBox(t, "", true)}</div>`;
  $$("[data-k=cat]").forEach((s, i) => s.value = V.trav[i].cat);
  $$("[data-k=room]").forEach((s, i) => s.value = V.trav[i].room);
  const refresh = () => { const l = $("#lmr-lines"); if (l) l.innerHTML = linesHTML(t); };
  function keep() { F.name = $("#lmr-fn").value.trim(); F.street = $("#lmr-fs").value.trim(); F.zip = $("#lmr-fz").value.trim(); F.city = $("#lmr-fc").value.trim();
    F.email = $("#lmr-fe").value.trim(); F.phone = $("#lmr-fp").value.trim(); F.note = $("#lmr-fm").value.trim(); F.agb = $("#lmr-agb").checked; }
  $$("[data-k]").forEach(el => el.addEventListener(el.tagName === "SELECT" ? "change" : "input", () => {
    V.trav[+el.dataset.i][el.dataset.k] = el.dataset.k === "cat" ? +el.value : el.value;
    if (el.dataset.k === "cat" || el.dataset.k === "room") { keep(); keepScroll(() => viewBook(id)); } else refresh(); }));
  $$("[data-opt]").forEach(el => el.onchange = () => { const x = V.trav[+el.dataset.i], o = +el.dataset.opt; x.opts = el.checked ? [...x.opts, o] : x.opts.filter(v => v !== o);
    const all = $(`[data-all="${o}"]`); if (all) all.checked = V.trav.every(y => y.opts.includes(o)); refresh(); });
  $$("[data-all]").forEach(el => el.onchange = () => { const o = +el.dataset.all;
    V.trav.forEach((x, i) => { x.opts = x.opts.filter(v => v !== o); if (el.checked) x.opts.push(o); const c = $(`[data-i="${i}"][data-opt="${o}"]`); if (c) c.checked = el.checked; }); refresh(); });
  $$("[data-ext]").forEach(el => el.onchange = () => { const o = +el.dataset.ext; V.extras = (V.extras || []).filter(v => v !== o); if (el.checked) V.extras.push(o); refresh(); });
  bindCode(t);
  $("#lmr-fn").addEventListener("input", () => { const f = $("#lmr-tn0"); if (f && (!f.value || f.dataset.auto)) { f.value = $("#lmr-fn").value; f.dataset.auto = "1"; V.trav[0].name = f.value; } });
  const bk = $("[data-bk]"); if (bk) bk.onclick = () => { keep(); V.step = 1; V.err = ""; viewBook(id); toTop(); };
  // ab 3.3.0: jedes Pflichtfeld einzeln prüfen – fehlt etwas oder ist es falsch geschrieben (z. B. E-Mail)?
  const validate = () => {
    keep(); V.trav.forEach(x => x.name = x.name.trim());
    const fe = {}, kurz = [];
    const add = (id, msg, k) => { fe[id] = msg; kurz.push(k || msg); };
    V.trav.forEach((x, i) => { if (!x.name) add("lmr-tn" + i, "Bitte den Namen eintragen.", `Name ${ohneSitz ? "Person " + (i + 1) : "Platz " + x.seat} fehlt`); });
    if (!F.name) add("lmr-fn", "Bitte Vor- und Nachnamen eintragen.", "Name fehlt");
    if (!F.street) add("lmr-fs", "Bitte Straße und Hausnummer eintragen.", "Straße fehlt");
    if (!F.zip) add("lmr-fz", "Bitte die Postleitzahl eintragen.", "PLZ fehlt"); else if (!/[0-9]/.test(F.zip)) add("lmr-fz", "Die Postleitzahl sieht nicht richtig aus.", "PLZ prüfen");
    if (!F.city) add("lmr-fc", "Bitte den Ort eintragen.", "Ort fehlt");
    if (!F.email) add("lmr-fe", "Bitte die E-Mail-Adresse eintragen.", "E-Mail fehlt");
    else if (!/^[^\s@,;]+@[^\s@,;]+\.[a-z]{2,}$/i.test(F.email)) add("lmr-fe", /\s/.test(F.email) ? "Die E-Mail-Adresse enthält ein Leerzeichen." : !F.email.includes("@") ? "In der E-Mail-Adresse fehlt das @-Zeichen." : /,/.test(F.email) ? "In der E-Mail-Adresse steht ein Komma statt eines Punktes." : "Die E-Mail-Adresse ist unvollständig – Format name@beispiel.at.", "E-Mail falsch geschrieben");
    if (!F.phone) add("lmr-fp", "Bitte eine Telefonnummer eintragen – für Rückfragen am Reisetag.", "Telefonnummer fehlt");
    else if ((F.phone.match(/[0-9]/g) || []).length < 6 || /[a-z]/i.test(F.phone)) add("lmr-fp", "Die Telefonnummer sieht nicht vollständig aus.", "Telefonnummer prüfen");
    if (!F.agb) add("lmr-agb", "Bitte die Reisebedingungen akzeptieren.", "Reisebedingungen nicht akzeptiert");
    V.fe = fe;
    if (kurz.length) return "Bitte prüfen: " + kurz.join(" · ") + ".";
    if (!V.trav.some(x => !catOf(t, x.cat).is_child)) return "Mindestens eine erwachsene Person muss mitreisen.";
    if (t.room_mode && V.trav.filter(x => x.room === "dz").length % 2) return "Doppelzimmer werden zu zweit belegt. Bitte bei ungerader Personenzahl eine Person im Einzelzimmer buchen.";
    return "";
  };
  const fail = m => { V.err = m; viewBook(id); setTimeout(() => { const f = Object.keys(V.fe || {})[0], el = f && $("#" + f); if (el) { el.scrollIntoView({ block: "center" }); el.focus({ preventScroll: true }); } else { const er = $(".err[role=alert]"); if (er) er.scrollIntoView({ block: "center" }); } }, 10); };
  // Fehler am Feld anzeigen; beim Tippen verschwindet die Meldung des Felds
  Object.entries(V.fe || {}).forEach(([fid, msg]) => { const el = $("#" + fid); if (!el) return;
    el.classList.add("invalid"); el.setAttribute("aria-invalid", "true"); el.setAttribute("aria-describedby", "err-" + fid);
    const sp = document.createElement("span"); sp.className = "ferr"; sp.id = "err-" + fid; sp.textContent = msg;
    (el.type === "checkbox" ? el.closest("label") : el).insertAdjacentElement("afterend", sp);
    const weg = () => { el.classList.remove("invalid"); el.removeAttribute("aria-invalid"); sp.remove(); if (V.fe) delete V.fe[fid]; };
    el.addEventListener(el.type === "checkbox" ? "change" : "input", weg, { once: true }); });
  const payload = method => ({ trip_id: t.id, stop_id: V.stop, travelers: V.trav.map(x => ({ seat: x.seat, name: x.name, cat: x.cat, opts: x.opts, room: x.room })), extras: V.extras || [], contact: { name: F.name, email: F.email, phone: F.phone, street: F.street, zip: F.zip, city: F.city },
    note: F.note, code: V.code ? V.code.code : "", agb: true, website: $("#lmr-web").value, pay_method: method });
  const finish = r => {
    const st = t.stops.find(s => s.id === V.stop) || {};
    V.done = Object.assign(r, { trip: t, trav: V.trav.map(x => Object.assign({}, x)), extras: (V.extras || []).slice(), stop: st, sub: calc(t).sub, disc: calc(t).disc });
    V.form = {}; V.fe = {}; V.extras = []; V.code = null; V.codeMsg = ""; V.err = ""; V.sel = []; V.trav = []; V.tripLoaded = 0; V.pp = null; V.pay = "invoice"; S.trips = null;
    location.hash = "#/danke";
  };
  const seatLost = async msg => { V.pp = null; V.tripLoaded = 0; V.sel = []; V.step = 1; V.err = ""; toast(msg, true);
    if (ohneSitz) { location.hash = "#/reise/" + id; return; } await viewBook(id); };
  $("#lmr-f").onsubmit = async e => {
    e.preventDefault(); if (V.pay === "paypal") return;
    const err = validate(); if (err) return fail(err);
    const btn = $("#lmr-f button[type=submit]"); busy(btn, true);
    try { const r = await api("public/book", payload(V.pay === "invoice" ? "invoice" : V.pay));
      if (r.weiterleitung) { location.href = r.weiterleitung; return; } // Bezahlseite des Anbieters
      finish(r); }
    catch (err) { busy(btn, false); if (err.status === 409) return seatLost(err.message); fail(err.message); }
  };
  // Zahlungsart wechseln
  $$("input[name=lmr-pay]").forEach(r => r.onchange = () => { V.pay = r.value; $("#lmr-f button[type=submit]").hidden = V.pay === "paypal"; $("#lmr-ppw").hidden = V.pay !== "paypal"; if (V.pay === "paypal") renderPayPal(); });
  // Angaben geändert, während eine PayPal-Reservierung läuft → Reservierung verwerfen, beim nächsten Klick neu anlegen
  $("#lmr-f").addEventListener("input", () => { if (V.pp) { ppCancel(); } });
  async function renderPayPal() {
    const box = $("#lmr-ppbtn"); if (!box || box.dataset.done) return;
    try { await loadPayPal(); } catch (e) { box.innerHTML = `<p class="err">PayPal konnte nicht geladen werden. Bitte wählen Sie „Rechnung“ oder versuchen Sie es später.</p>`; return; }
    box.innerHTML = ""; box.dataset.done = "1";
    window.paypal.Buttons({
      style: { layout: "vertical", color: "gold", shape: "pill", label: "pay", height: 45 },
      onClick: (data, actions) => { const err = validate(); if (err) { fail(err); return actions.reject(); } V.err = ""; const e = $(".err[role=alert]"); if (e) e.remove(); return actions.resolve(); },
      createOrder: async () => {
        if (V.pp && V.pp.order_id) return V.pp.order_id;
        try { V.pp = await api("public/book", payload("paypal")); return V.pp.order_id; }
        catch (err) { V.ppErr = err; throw err; }
      },
      onApprove: async (data, actions) => {
        try { const r = await api("public/paypal/capture", { booking_id: V.pp.booking_id, token: V.pp.token });
          if (r.retry) { toast(r.error, true); return actions.restart(); } finish(r); }
        catch (err) { V.pp = null; fail(err.message); }
      },
      onCancel: () => ppCancelDlg(),
      onError: () => { const err = V.ppErr; V.ppErr = null; if (err && err.status === 409) return seatLost(err.message); fail(err ? err.message : "Bei PayPal ist ein Fehler aufgetreten. Es wurde nichts abgebucht – bitte erneut versuchen oder „Rechnung“ wählen."); }
    }).render(box).catch(() => { box.innerHTML = `<p class="err">PayPal ist gerade nicht verfügbar. Bitte wählen Sie „Rechnung“.</p>`; });
  }
  function ppCancelDlg() {
    const o = dlg(`<h3>PayPal-Zahlung abgebrochen</h3><p>Es wurde nichts abgebucht. Ihre Plätze ${ohneSitz ? "" : V.sel.slice().sort((a, b) => a - b).join(", ") + " "}sind noch kurz für Sie reserviert.</p>
      <div class="row"><button type="button" class="btn ghost" data-x>Plätze freigeben</button><button type="button" class="btn ghost" data-again>Erneut mit PayPal zahlen</button><button type="button" class="btn cta" data-inv>Stattdessen auf Rechnung buchen</button></div>`);
    $("[data-x]", o).onclick = () => { close(); ppCancel(); };
    $("[data-again]", o).onclick = close;
    $("[data-inv]", o).onclick = async e => { busy(e.target, true);
      try { const r = await api("public/paypal/invoice", { booking_id: V.pp.booking_id, token: V.pp.token }); close(); finish(r); }
      catch (err) { busy(e.target, false); close(); V.pp = null; fail(err.message); } };
  }
  if (V.pay === "paypal") renderPayPal();
}
let ppLoading = null;
function loadPayPal() {
  if (window.paypal && window.paypal.Buttons) return Promise.resolve();
  if (ppLoading) return ppLoading;
  ppLoading = new Promise((res, rej) => { const sc = document.createElement("script");
    sc.src = "https://www.paypal.com/sdk/js?client-id=" + encodeURIComponent(S.cfg.paypal.client_id) + "&currency=EUR&intent=capture&locale=de_AT&components=buttons";
    sc.onload = () => window.paypal ? res() : rej(new Error("PayPal")); sc.onerror = () => { ppLoading = null; rej(new Error("PayPal")); }; document.head.appendChild(sc); });
  return ppLoading;
}
function ppCancel() { const p = V.pp; V.pp = null; if (p && p.booking_id) api("public/paypal/cancel", { booking_id: p.booking_id, token: p.token }).catch(() => {}); }
/* Rückkehr von der Bezahlseite eines Zahlungsanbieters (…?lmr_zahlung=art&lmr_b=id&lmr_t=token#/zahlung) */
async function viewZahlung() {
  const q = new URLSearchParams(location.search), bid = +q.get("lmr_b"), token = q.get("lmr_t") || "";
  if (!bid) { location.hash = "#/"; return; }
  VIEW.innerHTML = `<div class="narrow"><div class="loading">Zahlung wird geprüft …</div></div>`;
  try {
    const r = await api("public/zahlung/rueckkehr", { booking_id: bid, token });
    if (r.offen) { VIEW.innerHTML = `<div class="narrow"><div class="okbox"><h2>Fast geschafft</h2><p>${h(r.message)}</p></div><div class="bar mt"><button type="button" class="btn" data-re>Erneut prüfen</button></div></div>`; $("[data-re]").onclick = viewZahlung; return; }
    const t = await loadTrip(r.trip_id);
    V.done = Object.assign(r, { trip: t, trav: r.travelers, extras: r.extras || [], stop: t.stops.find(s => s.id === r.stop_id) || {}, sub: r.subtotal, disc: r.discount });
    try { const u = new URL(location.href); ["lmr_zahlung", "lmr_b", "lmr_t"].forEach(k => u.searchParams.delete(k)); u.hash = "#/danke"; history.replaceState(null, "", u.toString()); } catch (e) { location.hash = "#/danke"; }
    viewDone();
  } catch (err) { VIEW.innerHTML = `<div class="narrow"><div class="empty">${h(err.message)}</div><div class="bar mt"><a class="btn" href="#/">Zu den Reisen</a></div></div>`; }
}
function viewDone() {
  const r = V.done; if (!r) { location.hash = "#/"; return; } const t = r.trip; V.step = 3;
  const ohne = t.seat_select === false, zl = id => (t.admissions.find(a => a.id === id) || {});
  const ext = t.admissions.filter(a => a.unit === "buchung" && (a.mode === "incl" || (r.extras || []).includes(a.id)));
  VIEW.innerHTML = `<div class="narrow">${stepsBar(t)}
   <div class="okbox"><span class="label">Buchungsnummer ${h(r.number)}</span><h2>Danke, Ihre Reise ist gebucht</h2>
   <p>Wir haben Ihnen eine E-Mail an <b>${h(r.email)}</b> gesendet${r.mail_ok ? "" : " – falls sie nicht ankommt, melden Sie sich bitte bei uns"}.</p>
   ${r.paypal || r.online ? `<p>Ihre Zahlung über ${h(r.art || "PayPal")} (<b>${eur(r.total)}</b>) ist eingegangen – die Buchung ist damit fix.</p>` : r.paid ? `<p>Der Reisepreis ist vollständig durch Ihren Code abgedeckt.</p>` : `<p>Bitte überweisen Sie <b>${eur(r.total)}</b> bis <b>${fmtS(r.due_date)}</b> unter Angabe der Buchungsnummer. Die Bankverbindung steht in der E-Mail.</p>`}</div>
   <div class="tscroll mt"><table><tbody>
    <tr><th>Reise</th><td>${h(t.title)}<br><span class="small muted">${tripDate(t)} · ${h(t.bus.name)}</span></td></tr>
    <tr><th>Zustieg</th><td>${h(r.stop.name || "")}, Abfahrt ${r.stop.dep || ""} Uhr${r.stop.ret ? ` · Rückkunft ca. ${r.stop.ret} Uhr` : ""}</td></tr>
    <tr><th>Reisende</th><td>${r.trav.map(x => `${ohne ? "" : "Platz " + x.seat + ": "}${h(x.name)} <span class="small muted">(${h((catOf(t, x.cat) || {}).name || "")}${x.room ? ", " + roomName(x.room) : ""})</span>${x.opts.length ? ` <span class="small muted">+ ${x.opts.map(o => h(zl(o).name || "")).join(", ")}</span>` : ""}`).join("<br>")}${ohne ? `<br><span class="small muted">Die Sitzplätze teilen wir Ihnen zu.</span>` : ""}</td></tr>
    ${ext.length ? `<tr><th>Zusatzleistungen</th><td>${ext.map(a => h(a.name) + (a.pay === "vorort" ? " <span class=\"pill vorort\">zahlbar vor Ort</span>" : "")).join("<br>")}</td></tr>` : ""}
    ${r.disc ? `<tr><th>Rabatt</th><td>−${eur(r.disc)}</td></tr>` : ""}
    <tr><th>Gesamt</th><td><b>${eur(r.total)}</b></td></tr>
    ${r.onsite ? `<tr><th>Zahlbar vor Ort</th><td><b>${eur(r.onsite)}</b> <span class="small muted">– nicht im Gesamtbetrag enthalten, bitte vor Ort bezahlen</span></td></tr>` : ""}</tbody></table></div>
   <div class="bar mt"><a class="btn" href="#/">Weitere Reisen ansehen</a></div></div>`;
}
/* ---------- Backend ---------- */
const TABS = [["bookings", "Buchungen"], ["trips", "Reisen"], ["seats", "Sitzbelegung"], ["buses", "Busse"], ["master", "Kategorien & Orte"], ["codes", "Codes & Gutscheine"], ["mails", "E-Mail-Texte"], ["settings", "Einstellungen"]];
const STATUS = { open: "offen", paid: "bezahlt", cancelled: "storniert", pending: "Zahlung läuft" };
const CTYPES = { prozent: "Ermäßigung %", betrag: "Ermäßigung €", frei: "Freikarte", gutschein: "Wertgutschein" };
const stPill = b => b.overdue ? `<span class="pill ueber">überfällig</span>` : `<span class="pill ${b.status}">${STATUS[b.status]}</span>`;
let ADM = { trips: null, master: null, buses: null };

async function ensureUser() {
  if (S.user) return true;
  try { const r = await api("auth/me"); S.user = r.user; S.csrf = r.csrf; } catch (e) {}
  return !!S.user;
}
const WP = CFG.mode === "wordpress";
const siteLink = hash => CFG.wpadmin ? (CFG.page_url ? CFG.page_url + hash : "") : hash;
function viewLogin() {
  if (WP) {
    VIEW.innerHTML = `<div class="login"><h2>Verwaltung im WordPress-Admin</h2><p>Reisen, Buchungen und Einstellungen pflegen Sie im WordPress-Admin im Menü <b>Reisebuchung</b>. Dazu braucht es einen WordPress-Benutzer mit Rolle Administrator oder Redakteur.</p>
      <a class="btn" href="${h(CFG.login_url || CFG.admin_url || "/wp-admin/")}">Zum WordPress-Admin</a>${CFG.wpadmin ? "" : `<a class="back mt" href="#/">← Zur Reiseübersicht</a>`}</div>`;
    return;
  }
  VIEW.innerHTML = `<div class="login"><h2>Anmeldung Backend</h2><p class="muted small">Zugang für das Ledermair-Team.</p>
   <form id="lmr-lg" class="stack"><div class="field"><label for="lmr-le">E-Mail</label><input type="email" id="lmr-le" autocomplete="username" required></div>
   <div class="field"><label for="lmr-lp">Passwort</label><input type="password" id="lmr-lp" autocomplete="current-password" required></div>
   <p class="err" id="lmr-lerr" role="alert"></p><button class="btn" type="submit">Anmelden</button></form><a class="back mt" href="#/">← Zur Reiseübersicht</a></div>`;
  $("#lmr-lg").onsubmit = async e => { e.preventDefault(); const b = $("#lmr-lg button"); busy(b, true);
    try { const r = await api("auth/login", { email: $("#lmr-le").value, password: $("#lmr-lp").value }); S.user = r.user; S.csrf = r.csrf; route(); }
    catch (err) { busy(b, false); $("#lmr-lerr").textContent = err.message; } };
}
async function viewAdmin(tab, sub) {
  if (!(await ensureUser())) return viewLogin();
  V.tab = tab || "bookings";
  VIEW.innerHTML = `<div class="ahead"><div><span class="label">Backend · ${h(S.cfg.company || "Reisebuchung")}</span><h1>Reiseverwaltung</h1></div>
    ${WP ? "" : `<div class="acts"><a class="btn ghost sm" href="#/">Zur Website</a><span class="small muted">${h(S.user.name || S.user.email)}</span><button type="button" class="btn ghost sm" data-out>Abmelden</button></div>`}</div>
   <nav class="tabs" aria-label="Bereiche">${TABS.filter(([k]) => !(CFG.wpadmin && CFG.pages) || CFG.pages[k]).map(([k, l]) => `<a href="${CFG.wpadmin && CFG.pages && CFG.pages[k] ? h(CFG.pages[k]) : "#/admin/" + k}" aria-current="${({ trip: "trips", bus: "buses" }[V.tab] || V.tab) === k ? "page" : "false"}">${l}</a>`).join("")}</nav><div id="lmr-pane"><div class="loading">Laden …</div></div>`;
  if (!WP) $("[data-out]").onclick = async () => { try { await api("auth/logout", {}); } catch (e) {} S.user = null; S.csrf = null; location.hash = "#/admin"; route(); };
  const P = $("#lmr-pane");
  try {
    if (V.tab === "trip") await tripEditor(P, sub);
    else if (V.tab === "bus") await busEditor(P, sub);
    else await ({ bookings: admBookings, trips: admTrips, seats: admSeats, buses: admBuses, master: admMaster, codes: admCodes, mails: admMails, settings: admSettings }[V.tab] || admBookings)(P);
  } catch (e) { if (e.status === 401) return viewLogin(); P.innerHTML = `<div class="empty">${h(e.message)}</div>`; }
}
async function tripsList(force) { if (!ADM.trips || force) ADM.trips = (await api("admin/trips")).trips; return ADM.trips; }
const tripOptions = (sel, all) => (ADM.trips || []).slice().sort((a, b) => a.start_date.localeCompare(b.start_date)).map(t => `<option value="${t.id}" ${+sel === t.id ? "selected" : ""}>${fmtS(t.start_date)} · ${h(t.title)}${t.status === "cancelled" ? " (abgesagt)" : ""}</option>`).join("");

/* Buchungen */
async function admBookings(P) {
  await tripsList();
  const r = await api("admin/bookings", null, { query: V.bf }); const k = r.kpi;
  P.innerHTML = `<div class="kpis"><div class="kpi"><span class="label">Aktive Buchungen</span><b>${k.active || 0}</b></div>
   <div class="kpi"><span class="label">Offene Rechnungen</span><b>${k.open || 0}</b><span class="small muted">${eur(k.open_sum || 0)}</span></div>
   <div class="kpi"><span class="label">Zahlung überfällig</span><b class="red">${k.overdue || 0}</b></div><div class="kpi"><span class="label">Storniert</span><b>${k.cancelled || 0}</b></div><div class="kpi"><span class="label">Über PayPal bezahlt</span><b>${k.paypal || 0}</b></div></div>
  <div class="bar"><select id="lmr-bt" aria-label="Reise"><option value="">Alle Reisen</option>${tripOptions(V.bf.trip)}</select>
   <select id="lmr-bs" aria-label="Status"><option value="">Alle Status</option><option value="open">Offen</option><option value="overdue">Überfällig</option><option value="paid">Bezahlt</option><option value="cancelled">Storniert</option><option value="pending">PayPal läuft</option></select>
   <input type="search" id="lmr-bq" placeholder="Name, E-Mail, Buchungsnr." value="${h(V.bf.q)}" aria-label="Suchen"><span class="small muted">${r.bookings.length} Buchungen</span></div>
  <div class="tw"><table><thead><tr><th>Nr. / gebucht</th><th>Kunde</th><th>Reise</th><th>Plätze</th><th class="r">Betrag</th><th>Zahlung bis</th><th>Status</th><th>Aktionen</th></tr></thead><tbody>
  ${r.bookings.sort((a, b) => (b.overdue - a.overdue)).map(b => `<tr class="${b.overdue ? "over" : ""}"><td><button type="button" class="lnk" data-det="${b.id}"><b>${h(b.number)}</b></button><br><span class="small muted">${fmtDT(b.created_at)}</span></td>
    <td>${h(b.name)}<br><span class="small muted">${h(b.email)}</span></td><td>${h(b.title)}<br><span class="small muted">${fmtS(b.start_date)} · ${h((b.stop || "").split(",")[0])}</span></td>
    <td>${b.seats.join(", ")}${b.kids ? `<br><span class="small muted">davon ${b.kids} Kind${b.kids > 1 ? "er" : ""}</span>` : ""}</td>
    <td class="r">${eur(b.total)}${b.discount ? `<br><span class="small okc">−${eur(b.discount)} ${h(b.code)}</span>` : ""}${b.pay_method === "paypal" ? `<br><span class="pill pp">PayPal</span>` : ""}${b.refunded ? `<br><span class="small muted">${eur(b.refunded)} erstattet</span>` : ""}</td>
    <td>${b.status === "open" ? fmtS(b.due_date) : "–"}${b.reminders ? `<br><span class="small muted">${b.reminders}× erinnert</span>` : ""}</td><td>${stPill(b)}${b.storno && (b.storno.offen || b.storno.erstattung_offen) ? `<br><span class="pill ${b.storno.offen ? "offen" : "ueber"}">${b.storno.offen ? "Storno " + eur(b.storno.offen) + " offen" : "Erstattung " + eur(b.storno.erstattung_offen) + " offen"}</span>` : ""}</td>
    <td><div class="acts">${b.status === "open" ? `<button type="button" class="btn sm" data-paid="${b.id}">Bezahlt</button><button type="button" class="btn ghost sm" data-rem="${b.id}">Erinnerung</button>` : ""}
      ${b.status !== "cancelled" ? `<button type="button" class="btn danger sm" data-cx="${b.id}">Stornieren</button>` : b.trip_cancelled ? "" : `<button type="button" class="btn ghost sm" data-rsx="${b.id}">Wiederherstellen</button>`}</div></td></tr>`).join("") || `<tr><td colspan="8" class="muted">Keine Buchungen für diese Auswahl.</td></tr>`}
  </tbody></table></div>`;
  $("#lmr-bs").value = V.bf.status;
  $("#lmr-bt").onchange = e => { V.bf.trip = e.target.value; admBookings(P); };
  $("#lmr-bs").onchange = e => { V.bf.status = e.target.value; admBookings(P); };
  let tm; $("#lmr-bq").oninput = e => { clearTimeout(tm); tm = setTimeout(() => { V.bf.q = e.target.value; admBookings(P).then(() => { const q = $("#lmr-bq"); q.focus(); q.setSelectionRange(q.value.length, q.value.length); }); }, 350); };
  const find = id => r.bookings.find(b => b.id === +id), reload = () => admBookings(P);
  $$("[data-det]", P).forEach(x => x.onclick = () => bookingDlg(+x.dataset.det, reload));
  $$("[data-paid]", P).forEach(x => x.onclick = () => paidDlg(find(x.dataset.paid), reload));
  $$("[data-rem]", P).forEach(x => x.onclick = () => mailDlg(find(x.dataset.rem), "erinnerung", reload));
  $$("[data-cx]", P).forEach(x => x.onclick = () => cancelDlg(find(x.dataset.cx), reload));
  $$("[data-rsx]", P).forEach(x => x.onclick = () => restoreDlg(find(x.dataset.rsx), reload));
}
function paidDlg(b, done) {
  const o = dlg(`<h3>Zahlung von ${h(b.number)} erhalten</h3><p>${h(b.name)} · ${eur(b.total)}</p>
    <label class="chk"><input type="checkbox" id="lmr-pn" checked> <span>Buchungsbestätigung per E-Mail senden</span></label>
    <div class="row"><button type="button" class="btn ghost" data-x>Abbrechen</button><button type="button" class="btn" data-ok>Als bezahlt markieren</button></div>`);
  $("[data-x]", o).onclick = close;
  $("[data-ok]", o).onclick = async e => { busy(e.target, true);
    try { const r = await api("admin/booking/paid", { id: b.id, notify: $("#lmr-pn", o).checked }); close(); toast(b.number + " ist bezahlt" + (r.mail ? (r.mail.ok ? ", Bestätigung gesendet" : " – Mail fehlgeschlagen: " + r.mail.error) : ""), r.mail && !r.mail.ok); done(); }
    catch (err) { busy(e.target, false); toast(err.message, true); } };
}
async function mailDlg(b, tpl, done) {
  let p; try { p = await api("admin/mail/preview", { tpl, booking_id: b.id }); } catch (e) { return toast(e.message, true); }
  const o = dlg(`<h3>Zahlungserinnerung an ${h(b.name)}</h3><p class="small muted">An: ${h(b.email)}${b.reminders ? ` · bereits ${b.reminders}× erinnert (zuletzt ${fmtDT(b.last_reminder)})` : ""}. Text vor dem Senden anpassbar – die Vorlage selbst ändern Sie unter „E-Mail-Texte“.</p>
    <div class="field"><label for="lmr-ms">Betreff</label><input type="text" id="lmr-ms" value="${h((b.reminders ? (b.reminders + 1) + ". " : "") + p.subject)}"></div>
    <div class="field"><span class="lab">Nachricht</span><div id="lmr-mb"></div></div>
    <div class="row"><button type="button" class="btn ghost" data-x>Abbrechen</button><button type="button" class="btn cta" data-ok>Erinnerung senden</button></div>`, true);
  const ed = Editor($("#lmr-mb", o), p.body, { height: 240, label: "Nachricht" });
  $("[data-x]", o).onclick = close;
  $("[data-ok]", o).onclick = async e => { busy(e.target, true);
    try { await api("admin/booking/remind", { id: b.id, subject: $("#lmr-ms", o).value, body: ed.get() }); close(); toast("Erinnerung an " + b.email + " gesendet"); done(); }
    catch (err) { busy(e.target, false); toast(err.message, true); } };
}
/* ab 3.3.0: Buchung ändern (Kundendaten, Zustieg, Reisende, Zimmer, Zusatzleistungen) und geänderte Buchung senden */
async function bookingEditDlg(b, done) {
  let T; try { await loadMaster(); T = (await api("admin/trip", null, { query: { id: b.trip_id } })).trip; } catch (e) { return toast(e.message, true); }
  const cats = T.cats, optP = T.admissions.filter(a => a.mode === "opt" && a.unit === "person"), optB = T.admissions.filter(a => a.mode === "opt" && a.unit === "buchung");
  const stopName = id => (ADM.master.stops.find(s => s.id === id) || {}).name || "Ort " + id;
  const selB = (b.extras || []).filter(e => e.einheit === "buchung" && !e.incl).map(e => +e.id);
  const C = (k, l, t) => `<div class="field"><label for="lmr-be-${k}">${l} <span class="pflicht" aria-hidden="true">*</span></label><input type="${t || "text"}" id="lmr-be-${k}" data-c="${k}" value="${h(b[k] || "")}" required></div>`;
  const o = dlg(`<h3>Buchung ${h(b.number)} ändern</h3>
   <div class="form2">${C("name", "Vor- und Nachname")}${C("email", "E-Mail", "email")}${C("street", "Straße und Hausnummer")}${C("phone", "Telefon", "tel")}${C("zip", "PLZ")}${C("city", "Ort")}</div>
   <div class="field"><label for="lmr-be-st">Zustieg</label><select id="lmr-be-st">${T.stops.map(s => `<option value="${s.stop_id}">${h(stopName(s.stop_id))} – ${s.dep} Uhr</option>`).join("")}</select></div>
   <span class="label">Reisende</span>
   <div class="be-trav">${b.travelers.map(x => `<div class="be-tr" data-tr="${x.id}"><span class="sn">Platz ${x.seat}</span>
     <input type="text" data-k="name" value="${h(x.name)}" aria-label="Name Platz ${x.seat}">
     <select data-k="cat" aria-label="Preisgruppe">${cats.map(c => `<option value="${c.id}" ${(x.cat_id ?? -1) === c.id || (x.cat_id == null && x.cat === c.name) ? "selected" : ""}>${h(c.name)} – ${eur(c.price)}</option>`).join("")}</select>
     ${T.room_mode ? `<select data-k="room" aria-label="Zimmer"><option value="dz" ${x.room !== "ez" ? "selected" : ""}>Doppelzimmer</option><option value="ez" ${x.room === "ez" ? "selected" : ""}>Einzelzimmer (+${eur(T.single_supp || 0)})</option></select>` : ""}
     ${optP.length ? `<span class="be-opts">${optP.map(a => `<label><input type="checkbox" data-opt="${a.id}" ${x.opts.includes(a.id) ? "checked" : ""}> ${h(a.name)}</label>`).join("")}</span>` : ""}</div>`).join("")}</div>
   ${optB.length ? `<span class="label">Zusatzleistungen pro Buchung</span><div class="be-opts">${optB.map(a => `<label><input type="checkbox" data-ext="${a.id}" ${selB.includes(a.id) ? "checked" : ""}> ${h(a.name)} (${eur(a.price_adult)})</label>`).join("")}</div>` : ""}
   <div class="field"><label for="lmr-be-note">Anmerkung</label><textarea id="lmr-be-note">${h(b.note || "")}</textarea></div>
   <div class="be-sum" id="lmr-be-sum" aria-live="polite">Betrag bisher <b>${eur(b.total)}</b></div>
   <label class="chk"><input type="checkbox" id="lmr-be-n" checked> <span>Geänderte Buchung per E-Mail an den Kunden senden (Vorlage „Buchungsänderung“)</span></label>
   <p class="err" id="lmr-be-err" role="alert"></p>
   <div class="row"><button type="button" class="btn ghost" data-x>Abbrechen</button><button type="button" class="btn cta" data-ok>Änderungen speichern</button></div>`, true);
  $("#lmr-be-st", o).value = b.stop_id;
  const daten = () => ({ id: b.id, contact: Object.fromEntries($$("[data-c]", o).map(i => [i.dataset.c, i.value.trim()])), stop_id: +$("#lmr-be-st", o).value, note: $("#lmr-be-note", o).value,
    travelers: $$("[data-tr]", o).map(r => ({ id: +r.dataset.tr, name: $("[data-k=name]", r).value.trim(), cat: +$("[data-k=cat]", r).value, room: $("[data-k=room]", r) ? $("[data-k=room]", r).value : null, opts: $$("[data-opt]", r).filter(c => c.checked).map(c => +c.dataset.opt) })),
    extras: $$("[data-ext]", o).filter(c => c.checked).map(c => +c.dataset.ext) });
  let t = null;
  const vorschau = () => { clearTimeout(t); t = setTimeout(async () => {
    try { const r = await api("admin/booking/update", Object.assign(daten(), { vorschau: true })); $("#lmr-be-err", o).textContent = "";
      $("#lmr-be-sum", o).innerHTML = Math.abs(r.differenz) < 0.005 ? `Betrag unverändert <b>${eur(r.total)}</b>` : `Neuer Betrag <b>${eur(r.total)}</b> (bisher ${eur(r.alt)}, ${r.differenz > 0 ? "+" : "−"}${eur(Math.abs(r.differenz))})${r.bezahlt ? `<br><span class="small">${r.differenz > 0 ? "Bereits bezahlt – die Differenz wird in der E-Mail nachgefordert." : "Bereits bezahlt – die Differenz bitte zurückzahlen" + (b.refundable ? " (Knopf „zurückzahlen“ in der Buchung)." : ".")}</span>` : ""}`;
    } catch (e) { $("#lmr-be-err", o).textContent = e.message; } }, 250); };
  o.addEventListener("input", vorschau); o.addEventListener("change", vorschau);
  $("[data-x]", o).onclick = close;
  $("[data-ok]", o).onclick = async e => { busy(e.target, true); $("#lmr-be-err", o).textContent = "";
    try { const r = await api("admin/booking/update", Object.assign(daten(), { notify: $("#lmr-be-n", o).checked })); close();
      toast("Buchung geändert" + (r.mail ? (r.mail.ok ? " – E-Mail an den Kunden gesendet" : " – E-Mail fehlgeschlagen: " + (r.mail.error || "")) : ""), r.mail && !r.mail.ok); done(); }
    catch (err) { busy(e.target, false); $("#lmr-be-err", o).textContent = err.message; } };
}
/* ab 3.3.0: Stornierung rückgängig machen */
function restoreDlg(b, done, flags) {
  flags = flags || {};
  const o = dlg(`<h3>Stornierung rückgängig machen</h3><p>${h(b.number)} · ${h(b.name)} · ${h(b.title)} am ${fmtS(b.start_date)} · ${b.seats.length} ${b.seats.length === 1 ? "Person" : "Personen"} (Platz ${b.seats.join(", ")})</p>
    <p class="small">Die Plätze werden wieder belegt. ${b.paid_at && !b.refunded ? "Die Buchung war bezahlt und wird wieder „bezahlt“." : "Die Buchung wird wieder „offen“ mit neuer Zahlungsfrist."}${b.code && b.code_restored ? ` Der Code ${h(b.code)} wird erneut eingelöst.` : ""}</p>
    ${flags.meldung ? `<p class="err">${h(flags.meldung)}</p>` : ""}
    <label class="chk"><input type="checkbox" id="lmr-rs-n" checked> <span>Kunden per E-Mail informieren (Vorlage „Stornierung rückgängig“)</span></label>
    <div class="row"><button type="button" class="btn ghost" data-x>Abbrechen</button><button type="button" class="btn cta" data-ok>${flags.knopf || "Buchung wiederherstellen"}</button></div>`);
  $("[data-x]", o).onclick = close;
  $("[data-ok]", o).onclick = async e => { busy(e.target, true);
    try { const r = await api("admin/booking/restore", Object.assign({ id: b.id, notify: $("#lmr-rs-n", o).checked }, flags.param || {}));
      if (r.ok === false) { close(); const p = Object.assign({}, flags.param || {}, r.konflikt === "plaetze" ? { andere_plaetze: true } : { ohne_code: true });
        return restoreDlg(b, done, { meldung: r.error, param: p, knopf: r.konflikt === "plaetze" ? "Mit anderen freien Plätzen wiederherstellen" : "Ohne Rabatt wiederherstellen" }); }
      close(); toast("Buchung wiederhergestellt" + (r.plaetze && r.plaetze.length ? " – neue Plätze " + r.plaetze.join(", ") : "") + (r.mail ? (r.mail.ok ? ", Kunde informiert" : " – E-Mail fehlgeschlagen") : ""), r.mail && !r.mail.ok); done(); }
    catch (err) { busy(e.target, false); toast(err.message, true); } };
}
/* ab 3.7.0: Stornierung mit Grund; bei „Absage durch den Kunden“ Stornogebühr laut Stornobedingungen (Core), Erstattung bzw. offener Betrag */
function cancelDlg(b, done) {
  const G = [["zahlung", "Kein Zahlungseingang"], ["widerruf", "Widerspruch / Widerruf"], ["veranstalter", "Absage durch den Veranstalter"], ["kunde", "Absage durch den Kunden"]];
  const o = dlg(`<h3>Buchung ${h(b.number)} stornieren</h3><p>${h(b.name)} · ${h(b.title)} am ${fmtS(b.start_date)} · ${b.seats.length} ${b.seats.length === 1 ? "Person" : "Personen"} · ${eur(b.total)} (${b.status === "paid" ? "bezahlt" : "nicht bezahlt"}). Die Plätze werden sofort wieder freigegeben.</p>
    <fieldset class="st-gruende"><legend class="label">Grund</legend>${G.map(([k, l]) => `<label class="chk"><input type="radio" name="lmr-sg" value="${k}"> <span>${l}</span></label>`).join("")}</fieldset>
    <div class="st-rechnung" id="lmr-sr" aria-live="polite"><p class="hint">Bitte einen Grund wählen.</p></div>
    <div class="field"><label for="lmr-sn">Anmerkung (optional, steht in der E-Mail nach dem Grund)</label><input type="text" id="lmr-sn" maxlength="300"></div>
    ${b.code ? `<label class="chk"><input type="checkbox" id="lmr-cc"> <span>Code ${h(b.code)} zurückbuchen (Einlösung bzw. Guthaben wieder frei)</span></label>` : ""}
    <label class="chk"><input type="checkbox" id="lmr-cm" checked> <span>Kunden per E-Mail informieren (Vorlage „Stornierung“ mit Abrechnung)</span></label>
    <div class="row"><button type="button" class="btn ghost" data-x>Abbrechen</button><button type="button" class="btn danger" data-ok disabled>Stornieren und Plätze freigeben</button></div>`, true);
  let grund = "", calc = null, geb = null, t = null;
  const wert = () => ({ id: b.id, grund, kulanz: $("#lmr-sk", o) ? $("#lmr-sk", o).checked : false, gebuehr: geb });
  const zeigen = c => {
    calc = c; const kunde = grund === "kunde", ganz = $("#lmr-sk", o) && $("#lmr-sk", o).checked;
    $("#lmr-sr", o).innerHTML = `<div class="lines">
      ${kunde ? `<div><span>Stornobedingung</span><span class="small muted">${h(c.profil || "")}</span></div><p class="small">${h(c.berechnet ? c.berechnet.text : c.text || "")}</p>
        <div><span>Stornogebühr</span><span><input type="number" id="lmr-sgb" min="0" max="${b.total}" step="0.01" value="${c.gebuehr.toFixed(2)}" class="w100" aria-label="Stornogebühr" ${ganz ? "disabled" : ""}> €</span></div>` : `<div><span>Stornogebühr</span><span>keine</span></div>`}
      <div><span>Bereits bezahlt</span><span>${eur(c.bezahlt)}</span></div>
      ${c.erstattung > 0 ? `<div class="disc"><span>Erstattung an den Kunden</span><span>${eur(c.erstattung)}</span></div>` : ""}
      ${c.offen > 0 ? `<div><span><b>Vom Kunden noch zu zahlen</b></span><span><b>${eur(c.offen)}</b></span></div>` : ""}</div>
      ${kunde ? `<label class="chk"><input type="checkbox" id="lmr-sk" ${ganz ? "checked" : ""}> <span>Kulanz: keine Stornogebühr – alles zurückerstatten</span></label>` : ""}
      ${c.erstattung > 0 ? (c.online ? `<label class="chk"><input type="checkbox" id="lmr-srf" checked> <span>${eur(c.erstattung)} jetzt über ${h(c.art)} zurückzahlen</span></label>` : `<p class="small">Die Erstattung von ${eur(c.erstattung)} wird vermerkt – bitte per Überweisung zurückzahlen und danach in der Buchung „Erstattung überwiesen“ klicken.</p>`) : ""}
      ${c.offen > 0 ? `<p class="small">Der offene Betrag steht mit Bankverbindung und Frist in der E-Mail; nach Zahlungseingang in der Buchung „Stornogebühr eingegangen“ klicken.</p>` : ""}`;
    const k = $("#lmr-sk", o); if (k) k.onchange = () => { geb = null; laden(); };
    const g = $("#lmr-sgb", o); if (g) g.oninput = () => { geb = g.value; clearTimeout(t); t = setTimeout(laden, 400); };
    $("[data-ok]", o).disabled = false;
  };
  const laden = async () => { try { zeigen(await api("admin/booking/storno_vorschau", wert())); } catch (e) { $("#lmr-sr", o).innerHTML = `<p class="err">${h(e.message)}</p>`; } };
  $$("input[name=lmr-sg]", o).forEach(r => r.onchange = () => { grund = r.value; geb = null; const cc = $("#lmr-cc", o); if (cc) cc.checked = grund !== "kunde"; laden(); });
  $("[data-x]", o).onclick = close;
  $("[data-ok]", o).onclick = async e => {
    if (!grund) return toast("Bitte einen Grund wählen.", true);
    busy(e.target, true);
    try { const r = await api("admin/booking/cancel", Object.assign(wert(), { notiz: $("#lmr-sn", o).value.trim(), notify: $("#lmr-cm", o).checked, restore_code: b.code ? $("#lmr-cc", o).checked : false, refund: $("#lmr-srf", o) ? $("#lmr-srf", o).checked : false }));
      const rf = r.refund, c = r.storno; close();
      toast(`Storniert, ${b.seats.length} Plätze frei` + (c.gebuehr ? `, Stornogebühr ${eur(c.gebuehr)}` : "") + (rf ? (rf.ok ? `, ${eur(rf.amount)} über ${h(c.art)} zurückgezahlt` : ` – Rückzahlung fehlgeschlagen: ${rf.error}`) : c.erstattung ? `, Erstattung ${eur(c.erstattung)} vermerkt` : "") + (c.offen ? `, ${eur(c.offen)} offen` : "") + (r.mail ? (r.mail.ok ? ", Kunde informiert" : " – Mail fehlgeschlagen") : ""), (r.mail && !r.mail.ok) || (rf && !rf.ok)); done(); }
    catch (err) { busy(e.target, false); toast(err.message, true); } };
}
async function bookingDlg(id, done) {
  let b; try { b = (await api("admin/booking", null, { query: { id } })).booking; } catch (e) { return toast(e.message, true); }
  const o = dlg(`<h3>Buchung ${h(b.number)} ${stPill(b)}</h3>
   <div class="cols2"><div><span class="label">Kunde</span><p>${h(b.name)}<br>${h(b.street)}<br>${h(b.zip)} ${h(b.city)}<br>${h(b.email)}<br>${h(b.phone)}</p></div>
   <div><span class="label">Reise</span><p>${h(b.title)}<br>${fmtS(b.start_date)}<br>Zustieg: ${h(b.stop || "")}</p></div></div>
   <span class="label">Reisende</span><p>${b.travelers.map(x => `Platz ${x.seat}: ${h(x.name)}${x.cat ? ` <span class="muted">(${h(x.cat)}${x.room ? ", " + roomName(x.room) : ""})</span>` : (x.type === "child" ? " (Kind)" : "")}`).join("<br>")}</p>
   ${(b.extras || []).length ? `<span class="label">Zusatzleistungen</span><p>${b.extras.map(e => `${h(e.name)}${e.menge > 1 ? " " + e.menge + " ×" + (e.einzel ? " " + eur(e.einzel) : "") : ""} – ${eur(e.betrag)}${e.pay === "vorort" ? ` <span class="pill vorort">zahlbar vor Ort</span>` : ""}`).join("<br>")}</p>` : ""}
   ${b.onsite ? `<p class="small"><b>Zahlbar vor Ort: ${eur(b.onsite)}</b> (nicht im Rechnungsbetrag)</p>` : ""}
   ${b.note ? `<span class="label">Anmerkung</span><p>${h(b.note)}</p>` : ""}
   <p>Summe ${eur(b.subtotal)}${b.discount ? ` − ${eur(b.discount)} (${h(b.code)})` : ""} = <b>${eur(b.total)}</b>${b.status === "open" ? ` · zahlbar bis ${fmtS(b.due_date)}` : ""}${b.paid_at ? ` · bezahlt am ${fmtDT(b.paid_at)}` : ""}${b.cancel_reason ? `<br>Storno: ${h(b.cancel_reason)}` : ""}</p>
   ${b.storno ? `<div class="st-info"><span class="label">Stornierung</span><p class="small">${b.storno.text ? h(b.storno.text) + "<br>" : ""}Stornogebühr <b>${eur(b.storno.gebuehr)}</b>${b.storno.rueck ? ` · Erstattung ${eur(b.storno.rueck)}${b.storno.erstattung_offen ? ` <span class="pill ueber">noch zu überweisen</span>` : ` <span class="pill bezahlt">erledigt</span>`}` : ""}${b.storno.offen ? ` · vom Kunden offen <b>${eur(b.storno.offen)}</b> (bis ${fmtS(b.due_date)})` : ""}</p>
     <div class="row">${b.storno.offen ? `<button type="button" class="btn ghost sm" data-se="gebuehr">Stornogebühr eingegangen</button>` : ""}${b.storno.erstattung_offen ? `<button type="button" class="btn ghost sm" data-se="erstattung">Erstattung überwiesen</button>` : ""}</div></div>` : ""}
   <p class="small">Zahlungsart: <b>${h(b.pay_method_name || (b.pay_method === "paypal" ? "PayPal" : "Rechnung"))}</b> · Zahlungsstatus: <b>${h(b.pay_status || "")}</b>${b.pay_ref ? ` · Transaktion ${h(b.pay_ref)}` : ""}${b.refunded ? ` · <b>${eur(b.refunded)} zurückgezahlt</b>` : ""}${b.status === "pending" ? ` · Zahlung läuft, Plätze reserviert bis ${fmtDT(b.hold_until)}` : ""}</p>
   ${b.payments && b.payments.length ? `<span class="label">Zahlungsprotokoll</span><div class="tscroll"><table><tbody>${b.payments.map(z => `<tr><td class="small">${fmtDT(z.created_at)}</td><td class="small">${h(z.art)}: ${h({ start: "Zahlung gestartet", bezahlt: "bezahlt", erstattet: "zurückgezahlt", abgebrochen: "abgebrochen", auf_rechnung: "auf Rechnung umgestellt", zurueckgenommen: "Zahlung zurückgenommen" }[z.aktion] || z.aktion)}${z.info ? `<br><span class="muted">${h(z.info)}</span>` : ""}</td><td class="small r">${z.betrag != null ? eur(z.betrag) : ""}</td><td>${z.ok ? "" : `<span class="pill ueber">Fehler</span>`}</td></tr>`).join("")}</tbody></table></div>` : ""}
   <span class="label">E-Mails</span><div class="tscroll"><table><tbody>${b.mails.map(m => `<tr><td class="small">${fmtDT(m.created_at)}</td><td class="small">${h(m.subject)}<br><span class="muted">${h(m.to_addr)}</span></td><td>${+m.ok ? `<span class="pill bezahlt">gesendet</span>` : `<span class="pill ueber" title="${h(m.error || "")}">Fehler</span>`}</td></tr>`).join("") || `<tr><td class="muted">Keine E-Mails.</td></tr>`}</tbody></table></div>
   <div class="row">${b.status !== "cancelled" && b.status !== "pending" ? `<button type="button" class="btn ghost" data-ed>Bearbeiten</button>` : ""}${b.status === "cancelled" && !b.trip_cancelled ? `<button type="button" class="btn ghost" data-rs>Stornierung rückgängig machen</button>` : ""}${b.refundable ? `<button type="button" class="btn ghost" data-rf>Über ${h(b.pay_method_name)} zurückzahlen</button>` : ""}${b.status === "paid" && b.pay_method === "invoice" ? `<button type="button" class="btn ghost" data-un>Zahlung zurücknehmen</button>` : ""}<button type="button" class="btn" data-x>Schließen</button></div>`, true);
  $("[data-x]", o).onclick = close;
  const edb = $("[data-ed]", o); if (edb) edb.onclick = () => { close(); bookingEditDlg(b, done); };
  $$("[data-se]", o).forEach(x => x.onclick = async () => { busy(x, true); try { await api("admin/booking/storno_erledigt", { id: b.id, art: x.dataset.se }); toast(x.dataset.se === "gebuehr" ? "Stornogebühr als eingegangen vermerkt" : "Erstattung als überwiesen vermerkt"); close(); done(); } catch (e) { busy(x, false); toast(e.message, true); } });
  const rsb = $("[data-rs]", o); if (rsb) rsb.onclick = () => { close(); restoreDlg(b, done); };
  const rfb = $("[data-rf]", o); if (rfb) rfb.onclick = () => {
    const o2 = dlg(`<h3>Rückzahlung über ${h(b.pay_method_name)}</h3><p>${h(b.number)} · ${h(b.name)} · bezahlt ${eur(b.total)}${b.refunded ? `, bereits ${eur(b.refunded)} zurückgezahlt` : ""}.</p>
      <div class="field"><label for="lmr-rfa">Betrag (€)</label><input type="number" id="lmr-rfa" min="0.01" step="0.01" value="${(b.total - b.refunded).toFixed(2)}"><span class="hint">Teilbeträge sind möglich, z. B. abzüglich Stornogebühr. Die Buchung bleibt bestehen – zum Freigeben der Plätze zusätzlich stornieren.</span></div>
      <div class="row"><button type="button" class="btn ghost" data-x>Abbrechen</button><button type="button" class="btn danger" data-ok>Zurückzahlen</button></div>`);
    $("[data-x]", o2).onclick = close; $("[data-ok]", o2).onclick = async e => { busy(e.target, true);
      try { const r = await api("admin/booking/refund", { id: b.id, amount: +$("#lmr-rfa", o2).value }); close(); toast(eur(r.amount) + " über " + (r.art || "PayPal") + " zurückgezahlt"); done(); }
      catch (err) { busy(e.target, false); toast(err.message, true); } }; };
  const un = $("[data-un]", o); if (un) un.onclick = async () => { try { await api("admin/booking/unpaid", { id: b.id }); close(); toast("Buchung wieder offen"); done(); } catch (e) { toast(e.message, true); } };
}

/* Reisen */
async function admTrips(P) {
  const list = await tripsList(true);
  const up = list.filter(t => t.start_date >= todayISO()).sort((a, b) => a.start_date.localeCompare(b.start_date)), past = list.filter(t => t.start_date < todayISO());
  const occ = t => { const pc = v => Math.min(100, Math.round(v / Math.max(1, t.cap) * 100));
    return `<div class="occ"><span class="b" title="Mindestteilnehmer ${t.min_pax} · rentabel ab ${t.break_even}"><i style="width:${pc(t.booked)}%"></i>${t.min_pax ? `<u style="left:${pc(t.min_pax)}%"></u>` : ""}${t.break_even ? `<s style="left:${pc(t.break_even)}%"></s>` : ""}</span><span>${t.booked}/${t.cap}</span></div>`; };
  const stCls = { "unter Mindestzahl": "unter", "durchführbar": "durch", "rentabel": "bezahlt", "ausgebucht": "voll", "abgesagt": "storniert" };
  const rows = l => l.map(t => `<tr><td>${fmtS(t.start_date)}</td><td><a href="#/admin/trip/${t.id}"><b>${h(t.title)}</b></a><br><span class="small muted">${t.country} · ${h(t.cat || "ohne Kategorie")}</span></td>
    <td>${h(t.bus_name || "–")}${t.bigger_bus ? `<br><span class="small vio">Fast voll – größeren Bus?</span>` : ""}</td><td class="r">${eur(t.price_adult)}</td>
    <td>${occ(t)}<span class="small muted">min. ${t.min_pax} · rentabel ab ${t.break_even || "–"}</span></td><td><span class="pill ${stCls[t.state]}">${t.state}</span>${t.open ? `<br><span class="small muted">${t.open} offen</span>` : ""}</td>
    <td><span class="pill ${t.status === "online" ? "bezahlt" : t.status === "cancelled" ? "ueber" : "entwurf"}">${{ online: "online", draft: "Entwurf", cancelled: "abgesagt" }[t.status]}</span></td>
    <td><div class="acts"><a class="btn ghost sm" href="#/admin/trip/${t.id}">Bearbeiten</a><button type="button" class="btn ghost sm" data-map="${t.id}">Sitzplan</button></div></td></tr>`).join("");
  P.innerHTML = `<div class="bar"><a class="btn cta" href="#/admin/trip/neu">Neue Reise anlegen</a><span class="small muted">Balken: <b class="warnc">|</b> Mindestteilnehmer · <b class="okc">|</b> rentabel ab</span></div>
   <div class="tw"><table><thead><tr><th>Datum</th><th>Reise</th><th>Bus</th><th class="r">Preis Erw.</th><th>Belegung</th><th>Stand</th><th>Status</th><th></th></tr></thead><tbody>
   ${rows(up) || `<tr><td colspan="8" class="muted">Keine kommenden Reisen. Legen Sie eine neue Reise an.</td></tr>`}</tbody></table></div>
   ${past.length ? `<details class="mt"><summary>Vergangene Reisen (${past.length})</summary><div class="tw mt"><table><tbody>${rows(past)}</tbody></table></div></details>` : ""}`;
  $$("[data-map]", P).forEach(b => b.onclick = () => { V.seatsTrip = +b.dataset.map; V.moved = {}; location.hash = "#/admin/seats"; });
}
async function loadMaster(force) { if (!ADM.master || force) ADM.master = await api("admin/master"); if (!ADM.buses || force) ADM.buses = (await api("admin/buses")).buses; }
async function upload(file, w) { const fd = new FormData(); fd.append("file", file, file.name || "bild.jpg"); return api("admin/upload", fd, { query: { w: w || 1600 } }); }
/* ab 2.6.0: Bildbearbeitung des Core (Größe/Ausschnitt) vor dem Hochladen – Format „rb_reise“ bzw. „rb_bus“ */
async function bildWaehlen(file, format) {
  if (!window.LdmBild || !LdmBild.formate[format]) return file;
  return (await LdmBild.bearbeiten(file, format)) ?.blob || null;
}
const bildHinweis = (format, alt) => window.LdmBild && LdmBild.formate[format] ? LdmBild.hinweis(format) : alt;

async function tripEditor(P, sub) {
  await loadMaster(true); await tripsList();
  const isNew = sub === "neu" || !sub;
  const T = isNew ? { id: 0, title: "", category_id: (ADM.master.categories[0] || {}).id, country: "AT", start_date: addDays(todayISO(), 60), end_date: "", price: 49, single_supp: null, child_age: "6–14 Jahre",
    bus_id: (ADM.buses.find(b => b.total >= 40) || ADM.buses[0] || {}).id, min_pax: 25, break_even: 0, bus_cost: null, short_text: "", description: "", services: "<ul><li>Fahrt im modernen Reisebus</li><li>Reisebegleitung</li></ul>",
    image: "", image_url: "", status: "draft", stops: [], admissions: [], booked: 0, seat_select: true, show_min: true, show_free: true, room_mode: false,
    cats: [{ id: 0, name: "Erwachsene", note: "", price: 49, is_child: false }, { id: 0, name: "Kinder", note: "6–14 Jahre", price: 29, is_child: true }] } : (await api("admin/trip", null, { query: { id: +sub } })).trip;
  const cats = ADM.master.categories.filter(c => c.active || c.id === T.category_id), stops = ADM.master.stops.filter(s => s.active || T.stops.some(x => x.stop_id === s.id));
  const cancelled = T.status === "cancelled";
  P.innerHTML = `<a class="back" href="#/admin/trips">← Alle Reisen</a>
  <form class="edit" id="lmr-te" novalidate>
   <div class="full ehead"><h2>${isNew ? "Neue Reise" : h(T.title)}</h2>${!isNew ? `<div class="acts">${siteLink("#/reise/" + T.id) ? `<a class="btn ghost sm" href="${h(siteLink("#/reise/" + T.id))}" target="_blank" rel="noopener">Vorschau</a>` : ""}<button type="button" class="btn ghost sm" data-dup>Duplizieren</button>${!cancelled ? `<button type="button" class="btn danger sm" data-abs>Reise absagen</button>` : ""}${!T.booked ? `<button type="button" class="btn danger sm" data-del>Löschen</button>` : ""}</div>` : ""}</div>
   ${cancelled ? `<div class="full minbar bad">Diese Reise ist abgesagt${T.cancel_reason ? ": " + h(T.cancel_reason) : ""}.</div>` : ""}
   <div class="field full"><label for="lmr-et">Titel</label><input type="text" id="lmr-et" value="${h(T.title)}" maxlength="190"></div>
   <div class="field"><label for="lmr-ec">Kategorie</label><select id="lmr-ec"><option value="">– ohne –</option>${cats.map(c => `<option value="${c.id}">${h(c.name)}</option>`).join("")}</select><a class="hint" href="#/admin/master">Kategorien verwalten</a></div>
   <div class="field"><label for="lmr-el">Land</label><select id="lmr-el">${Object.entries(S.cfg.countries).map(([k, v]) => `<option value="${k}">${k} · ${h(v)}</option>`).join("")}</select></div>
   <div class="field"><label for="lmr-es">Reisedatum</label><input type="date" id="lmr-es" value="${h(T.start_date)}"></div>
   <div class="field"><label for="lmr-ee">Rückreise (nur Mehrtagesreise)</label><input type="date" id="lmr-ee" value="${h(T.end_date || "")}"></div>
   <div class="field full"><label for="lmr-ek">Kurztext für die Übersicht</label><input type="text" id="lmr-ek" maxlength="300" value="${h(T.short_text)}"></div>
   <div class="field full"><span class="lab">Beschreibung</span><div id="lmr-ed1"></div></div>
   <div class="field full"><span class="lab">Leistungen</span><div id="lmr-ed2"></div></div>
   <div class="field full"><span class="lab">Bild der Reise</span><div class="upl"><div class="pic" id="lmr-ip">${scene({ id: T.id, title: T.title, image_url: T.image_url })}</div><div class="stack">
     <input type="file" id="lmr-if" accept="image/*"><span class="hint">${h(bildHinweis("rb_reise", "JPG/PNG/WebP, wird auf 1600 px verkleinert."))} Ohne Foto wird eine Illustration gezeigt.</span><button type="button" class="btn ghost sm" id="lmr-ix" ${T.image ? "" : "hidden"}>Foto entfernen</button></div></div></div>
   <div class="field full"><span class="lab">Fotogalerie</span><div class="galed" id="lmr-gal"></div>
     <div class="galed-neu"><label class="btn ghost sm galed-knopf">Fotos hinzufügen<input type="file" id="lmr-gf" accept="image/*" multiple hidden></label><span class="hint" id="lmr-gh">Mehrere Fotos auf einmal möglich (Hoch- und Querformat), werden auf höchstens 1920 px verkleinert. Reihenfolge mit den Pfeilen ändern; Bildtext optional. Auf der Reiseseite erscheinen sie als kleine Bilder, beim Antippen groß.</span></div></div>

   <h3 class="full">Buchung & Anzeige</h3>
   <div class="full stack">
    <label class="chk"><input type="checkbox" id="lmr-oss" ${T.seat_select !== false ? "checked" : ""}> <span><b>Sitzplatzwahl</b> – Gäste wählen ihre Plätze im Sitzplan. Ausgeschaltet: Der Schritt entfällt, der Button heißt „Weiter zu den Reisenden“ und die Plätze werden automatisch vergeben (im Reiter Sitzbelegung änderbar).</span></label>
    <label class="chk"><input type="checkbox" id="lmr-osm" ${T.show_min !== false ? "checked" : ""}> <span><b>Mindestteilnehmerzahl anzeigen</b> – auf der Reiseseite (die Zahl selbst wird unten bei „Bus & Wirtschaftlichkeit“ eingetragen).</span></label>
    ${Object.keys(T.storno_profile || {}).length ? `<div class="field"><label for="lmr-esp">Stornobedingungen</label><select id="lmr-esp"><option value="">automatisch (${T.end_date ? "Pauschalreise" : "Tagesfahrt"})</option>${Object.entries(T.storno_profile).map(([k, x]) => `<option value="${h(k)}" title="${h(x.text)}">${h(x.name)}</option>`).join("")}</select><span class="hint">Gilt bei „Absage durch den Kunden“; gepflegt unter Ledermair › Stornobedingungen.</span></div>` : ""}
    <div class="field"><label for="lmr-epu">Zahlungsziel (zahlbar bis)</label><input type="date" id="lmr-epu" value="${h(T.pay_until || "")}"><span class="hint">Steht in der Buchungs-E-Mail und auf der Reiseseite. Leer = ${S.cfg.pay_days || 14} Tage nach der Buchung (spätestens ${S.cfg.pay_before || 7} Tage vor Abreise, Ledermair › Einstellungen › Zahlungen). Wer nach diesem Datum bucht, bekommt die Standardfrist.</span></div>
    <label class="chk"><input type="checkbox" id="lmr-osf" ${T.show_free !== false ? "checked" : ""}> <span><b>Freie Plätze anzeigen</b> – „Nur noch 5 Plätze“ usw. „Ausgebucht“ wird immer angezeigt.</span></label>
   </div>

   <h3 class="full">Fahrpreise pro Person</h3>
   <p class="full hint">Eine Zeile je Preisgruppe, z. B. Erwachsene, Kinder, Senioren, Mitglieder. Gäste wählen bei der Buchung pro Person die passende Gruppe. „Kind“ ankreuzen, damit bei Zusatzleistungen der Kinderpreis gilt und mindestens ein Erwachsener mitreisen muss.</p>
   <div class="field"><label for="lmr-erm">Preis gilt</label><select id="lmr-erm"><option value="0">pro Person (z. B. Tagesfahrt)</option><option value="1">pro Person im Doppelzimmer – Einzelzimmer mit Zuschlag</option></select></div>
   <div class="field" id="lmr-ezw"><label for="lmr-ez">Einzelzimmerzuschlag pro Person (€)</label><input type="number" id="lmr-ez" min="0" step="1" value="${T.single_supp ?? ""}"><span class="hint">Gäste wählen pro Person Doppel- oder Einzelzimmer. Bucht nur eine Person, wird der Zuschlag immer dazugerechnet.</span></div>
   <div class="full stack" id="lmr-pc"></div>

   <h3 class="full">Zusatzleistungen</h3>
   <p class="full hint">Z. B. Eintritte, Mittagessen, Führung, Kurtaxe. <b>Wählbar</b>: Gäste kreuzen sie bei der Buchung an, der Betrag kommt zum Reisepreis. <b>Immer dabei</b>: im Reisepreis enthalten. <b>Zahlbar vor Ort</b> (z. B. Kurtaxe): ist immer dabei und wird deutlich angezeigt, ist aber nicht wählbar und kommt nicht in die Rechnung.</p>
   <div class="full stack" id="lmr-adm"></div>

   <h3 class="full">Bus & Wirtschaftlichkeit</h3>
   <div class="field"><label for="lmr-eb">Bus</label><select id="lmr-eb">${ADM.buses.map(b => `<option value="${b.id}">${h(b.name)} (${b.bookable} buchbar)${b.aktiv === false ? " – inaktiv" : ""}</option>`).join("")}</select>${T.booked ? `<span class="hint">${T.booked} Personen gebucht – beim Wechsel bleiben die Platznummern erhalten, wo es geht.</span>` : ""}</div>
   <div class="field"><label for="lmr-emn">Mindestteilnehmerzahl</label><input type="number" id="lmr-emn" min="0" value="${T.min_pax}"><span class="hint">Anzeige auf der Reiseseite oben bei „Buchung & Anzeige“ ein-/ausschaltbar.</span></div>
   <div class="field"><label for="lmr-ebe">Rentabel ab (Personen)</label><input type="number" id="lmr-ebe" min="0" value="${T.break_even}"><span class="hint">Nur intern sichtbar.</span></div>
   <div class="field"><label for="lmr-ebc">Kosten Bus & Fahrer gesamt (€, optional)</label><div class="calc"><input type="number" id="lmr-ebc" min="0" value="${T.bus_cost ?? ""}"><button type="button" class="btn ghost sm" id="lmr-bcalc">„Rentabel ab“ berechnen</button></div><span class="hint" id="lmr-bh">Kosten ÷ niedrigster Erwachsenen-Fahrpreis, aufgerundet. Zusatzleistungen sind Durchlaufposten.</span></div>

   <h3 class="full">Abfahrtsorte, Abfahrt und Rückkunft</h3>
   <div class="full tscroll"><table class="stops"><thead><tr><th></th><th>Abfahrtsort</th><th>Abfahrt</th><th>Rückkunft ca.</th></tr></thead><tbody>
    ${stops.map(s => { const on = T.stops.find(x => x.stop_id === s.id); return `<tr><td><input type="checkbox" data-st="${s.id}" ${on ? "checked" : ""} aria-label="${h(s.name)} anfahren"></td><td>${h(s.name)}${s.active ? "" : ` <span class="pill entwurf">inaktiv</span>`}</td>
      <td><input type="time" data-dep="${s.id}" value="${on ? on.dep : ""}" aria-label="Abfahrt ${h(s.name)}"></td><td><input type="time" data-ret="${s.id}" value="${on ? on.ret : ""}" aria-label="Rückkunft ${h(s.name)}"></td></tr>`; }).join("")}
   </tbody></table><a class="hint" href="#/admin/master">Abfahrtsorte verwalten</a></div>

   <h3 class="full">Kurzlink & QR-Code</h3>
   <div class="field full"><label for="lmr-eslug">Kurzlink</label><div class="kurz"><span class="muted kurz-basis">${h((LMR.kurz_basis || "").replace(/^https?:\/\//, ""))}</span><input type="text" id="lmr-eslug" value="${h(T.slug || "")}" placeholder="${isNew ? "wird aus dem Titel erzeugt" : ""}" maxlength="60" autocomplete="off" spellcheck="false"></div>
     <span class="hint">Nur Kleinbuchstaben, Ziffern und Bindestrich. Achtung: Wird der Kurzlink geändert, funktionieren bereits gedruckte QR-Codes nicht mehr.</span></div>
   ${isNew ? `<p class="full hint">QR-Code und Kurzlink gibt es nach dem ersten Speichern.</p>` : `<div class="full qrbox"><div class="qrbild" id="lmr-eqr"></div><div class="stack">
     <div><b>${(T.link_klicks || 0).toLocaleString("de-AT")}</b> Aufrufe über den Link · <b>${(T.link_scans || 0).toLocaleString("de-AT")}</b> Scans des QR-Codes</div>
     <div class="row"><a class="btn ghost sm" href="${h(T.kurz_url)}" target="_blank" rel="noopener">Öffnen</a><button type="button" class="btn ghost sm" data-qk>Link kopieren</button></div>
     ${LMR.logo ? `<label class="chk"><input type="checkbox" id="lmr-eqrl" checked> <span>Logo in der Mitte</span></label>` : `<span class="hint">Für ein Logo im QR-Code unter Ledermair › Einstellungen ein Logo hinterlegen.</span>`}
     <div class="row"><button type="button" class="btn sm" data-qsvg>QR-Code als SVG (Druck)</button><button type="button" class="btn ghost sm" data-qpng>als PNG</button></div>
     <span class="hint">Der QR-Code führt über den Kurzlink (Scans werden gezählt). Im Druck mindestens 2 × 2 cm, mit weißem Rand.</span></div></div>`}
   <div class="field"><label for="lmr-estat">Status</label>${cancelled ? `<input type="text" value="abgesagt" disabled>` : `<select id="lmr-estat"><option value="draft">Entwurf (nicht sichtbar)</option><option value="online">Online (buchbar)</option></select>`}</div>
   <div class="full"><p class="err" id="lmr-terr" role="alert"></p></div>
   <div class="full bar"><button type="submit" class="btn cta">Speichern</button><a class="btn ghost" href="#/admin/trips">Abbrechen</a></div>
  </form>`;
  $("#lmr-ec").value = T.category_id || ""; $("#lmr-el").value = T.country; $("#lmr-eb").value = T.bus_id || ""; if (!cancelled) $("#lmr-estat").value = T.status;
  const ed1 = Editor($("#lmr-ed1"), T.description, { height: 220, label: "Beschreibung" }), ed2 = Editor($("#lmr-ed2"), T.services, { height: 120, label: "Leistungen" });
  let image = T.image || "";
  const adm = T.admissions.map(a => Object.assign({}, a));
  const pcs = (T.cats || []).map(c => Object.assign({}, c));
  const drawPc = () => {
    $("#lmr-pc").innerHTML = `<div class="pcrow head small muted"><span>Bezeichnung</span><span>Hinweis (z. B. Alter)</span><span>Preis €</span><span>Kind</span><span></span></div>
     ${pcs.map((c, i) => `<div class="pcrow"><input type="text" data-c="${i}" data-f="name" value="${h(c.name)}" aria-label="Bezeichnung" placeholder="z. B. Senioren"><input type="text" data-c="${i}" data-f="note" value="${h(c.note || "")}" aria-label="Hinweis" placeholder="z. B. ab 65 Jahre">
       <input type="number" min="0" step="0.5" data-c="${i}" data-f="price" value="${c.price}" aria-label="Preis"><label class="chk"><input type="checkbox" data-c="${i}" data-f="is_child" ${c.is_child ? "checked" : ""}> <span>Kind</span></label>
       <button type="button" class="xbtn" data-cx="${i}" aria-label="Entfernen" ${pcs.length < 2 ? "disabled" : ""}>×</button></div>`).join("")}
     <button type="button" class="btn ghost sm" data-cadd>+ Preisgruppe hinzufügen</button>`;
    $$("#lmr-pc [data-f]").forEach(el => el.oninput = el.onchange = () => { const c = pcs[+el.dataset.c], f = el.dataset.f; c[f] = f === "is_child" ? el.checked : f === "price" ? +el.value : el.value; });
    $$("#lmr-pc [data-cx]").forEach(b => b.onclick = () => { pcs.splice(+b.dataset.cx, 1); drawPc(); });
    $("[data-cadd]").onclick = () => { pcs.push({ id: 0, name: "", note: "", price: pcs[0] ? pcs[0].price : 0, is_child: false }); drawPc(); $$("#lmr-pc [data-f=name]").pop().focus(); };
  };
  drawPc();
  const drawAdm = () => {
    $("#lmr-adm").innerHTML = adm.map((a, i) => `<div class="zlrow-e">
       <div class="zle1"><input type="text" data-a="${i}" data-f="name" value="${h(a.name)}" aria-label="Bezeichnung" placeholder="z. B. Eintritt Schloss, Kurtaxe">
         <input type="text" data-a="${i}" data-f="description" value="${h(a.description || "")}" aria-label="Beschreibung" placeholder="Kurze Beschreibung (optional)"><button type="button" class="xbtn" data-ax="${i}" aria-label="Entfernen">×</button></div>
       <div class="zle2"><label>Preis €<input type="number" min="0" step="0.5" data-a="${i}" data-f="price_adult" value="${a.price_adult}"></label>
         <label>Kinderpreis €<input type="number" min="0" step="0.5" data-a="${i}" data-f="price_child" value="${a.price_child ?? ""}" placeholder="wie Erw."></label>
         <label>Berechnung<select data-a="${i}" data-f="unit"><option value="person">pro Person</option><option value="buchung">pro Buchung</option></select></label>
         <label>Art<select data-a="${i}" data-f="mode"><option value="opt">wählbar</option><option value="incl">immer dabei</option></select></label>
         <label>Bezahlung<select data-a="${i}" data-f="pay"><option value="online">mit dem Reisepreis</option><option value="vorort">zahlbar vor Ort (nur Hinweis)</option></select></label></div></div>`).join("")
     + (adm.length ? "" : `<p class="hint">Keine Zusatzleistungen – der Reisepreis ist der Fahrpreis.</p>`)
     + `<button type="button" class="btn ghost sm" data-aadd>+ Zusatzleistung hinzufügen</button>`;
    $$("#lmr-adm select").forEach(s => s.value = adm[+s.dataset.a][s.dataset.f] || s.options[0].value);
    // zahlbar vor Ort ist nie wählbar – wird nur angezeigt (ab 3.1.0)
    $$("#lmr-adm select[data-f=mode]").forEach(s => { const a = adm[+s.dataset.a]; if (a.pay === "vorort") { a.mode = "incl"; s.value = "incl"; s.disabled = true; s.title = "„Zahlbar vor Ort“ ist immer dabei (nur Hinweis, nicht wählbar)"; } });
    $$("#lmr-adm [data-f]").forEach(el => el.oninput = el.onchange = () => { const a = adm[+el.dataset.a], f = el.dataset.f;
      a[f] = ["name", "description", "mode", "unit", "pay"].includes(f) ? el.value : f === "price_child" && el.value === "" ? null : +el.value;
      if (f === "pay") { if (el.value === "vorort") a.mode = "incl"; drawAdm(); } });
    $$("#lmr-adm [data-ax]").forEach(b => b.onclick = () => { adm.splice(+b.dataset.ax, 1); drawAdm(); });
    $("[data-aadd]").onclick = () => { adm.push({ id: 0, name: "", description: "", price_adult: 0, price_child: null, mode: "opt", unit: "person", pay: "online" }); drawAdm(); $$("#lmr-adm [data-f=name]").pop().focus(); };
  };
  drawAdm();
  $("#lmr-erm").value = T.room_mode ? "1" : "0";
  const ezv = () => { $("#lmr-ezw").hidden = $("#lmr-erm").value !== "1"; }; ezv(); $("#lmr-erm").onchange = ezv;
  $("#lmr-ee").addEventListener("change", () => { if ($("#lmr-ee").value && $("#lmr-erm").value === "0" && !T.id) { $("#lmr-erm").value = "1"; ezv(); } });
  $("#lmr-if").onchange = async e => { let f = e.target.files[0]; if (!f) return; e.target.value = "";
    try { f = await bildWaehlen(f, "rb_reise"); } catch (err) { toast(err.message, true); return; } if (!f) return;
    $("#lmr-ip").classList.add("busy");
    try { const r = await upload(f, 1920); image = r.file; $("#lmr-ip").innerHTML = `<img src="${h(r.url)}" alt="">`; $("#lmr-ix").hidden = false; } catch (err) { toast(err.message, true); }
    $("#lmr-ip").classList.remove("busy"); e.target.value = ""; };
  // ab 3.5.0: Fotogalerie
  const gal = (T.gallery || []).map(g => ({ file: g.file, text: g.text || "", thumb: g.thumb }));
  const galZeichnen = () => {
    $("#lmr-gal").innerHTML = gal.length ? gal.map((g, i) => `<figure class="galed-bild"><img src="${h(g.thumb)}" alt="" loading="lazy">
      <div class="galed-leiste"><button type="button" class="xbtn" data-gl="${i}" ${i ? "" : "disabled"} aria-label="Nach vorne">‹</button><span class="small">${i + 1}</span><button type="button" class="xbtn" data-gr="${i}" ${i < gal.length - 1 ? "" : "disabled"} aria-label="Nach hinten">›</button><button type="button" class="xbtn" data-gx="${i}" aria-label="Foto entfernen">×</button></div>
      <input type="text" data-gt="${i}" value="${h(g.text)}" placeholder="Bildtext (optional)" maxlength="200" aria-label="Bildtext Foto ${i + 1}"></figure>`).join("") : `<p class="hint">Noch keine Fotos.</p>`;
    $$("[data-gl]").forEach(b => b.onclick = () => { const i = +b.dataset.gl; [gal[i - 1], gal[i]] = [gal[i], gal[i - 1]]; galZeichnen(); });
    $$("[data-gr]").forEach(b => b.onclick = () => { const i = +b.dataset.gr; [gal[i + 1], gal[i]] = [gal[i], gal[i + 1]]; galZeichnen(); });
    $$("[data-gx]").forEach(b => b.onclick = () => { gal.splice(+b.dataset.gx, 1); galZeichnen(); });
    $$("[data-gt]").forEach(el => el.oninput = () => gal[+el.dataset.gt].text = el.value);
  };
  galZeichnen();
  $("#lmr-gf").onchange = async e => {
    const files = Array.from(e.target.files || []); e.target.value = ""; if (!files.length) return;
    const hint = $("#lmr-gh"), alt = hint.textContent; let ok = 0;
    for (const [i, f] of files.entries()) {
      hint.textContent = `Foto ${i + 1} von ${files.length} wird hochgeladen …`;
      try { const fd = new FormData(); fd.append("file", f, f.name || "foto.jpg"); const r = await api("admin/upload", fd, { query: { w: 1920, thumb: 1 } }); gal.push({ file: r.file, text: "", thumb: r.thumb }); ok++; galZeichnen(); }
      catch (err) { toast(`${f.name}: ${err.message}`, true); }
    }
    hint.textContent = alt; if (ok) toast(`${ok} ${ok === 1 ? "Foto" : "Fotos"} hinzugefügt – bitte die Reise speichern`);
  };
  $("#lmr-ix").onclick = () => { image = ""; $("#lmr-ip").innerHTML = scene({ id: T.id, title: T.title }); $("#lmr-ix").hidden = true; };
  $("#lmr-bcalc").onclick = () => { const c = +$("#lmr-ebc").value, ew = pcs.filter(x => !x.is_child), p = ew.length ? Math.min(...ew.map(x => +x.price)) : 0; if (!(c > 0 && p > 0)) { $("#lmr-bh").textContent = "Bitte Kosten und Fahrpreis eingeben."; return; }
    $("#lmr-ebe").value = Math.ceil(c / p); $("#lmr-bh").textContent = `${eur(c)} ÷ ${eur(p)} = ${(c / p).toFixed(1).replace(".", ",")} → rentabel ab ${Math.ceil(c / p)} Personen.`; };
  $$("[data-st]").forEach(c => c.onchange = () => { const d = $(`[data-dep="${c.dataset.st}"]`); if (c.checked && !d.value) { const f = $$("[data-dep]").find(x => x.value); d.value = f ? f.value : "07:00"; const r = $(`[data-ret="${c.dataset.st}"]`), fr = $$("[data-ret]").find(x => x.value); if (!r.value && fr) r.value = fr.value; } });
  $$("[data-dep],[data-ret]").forEach(i => i.addEventListener("input", () => { if (i.value) $(`[data-st="${i.dataset.dep || i.dataset.ret}"]`).checked = true; }));
  // ab 3.4.0: Kurzlink und QR-Code
  $("#lmr-eslug").addEventListener("input", e => { const v = e.target.value.toLowerCase().replace(/ä/g, "ae").replace(/ö/g, "oe").replace(/ü/g, "ue").replace(/ß/g, "ss").replace(/[^a-z0-9-]+/g, "-"); if (v !== e.target.value) e.target.value = v; });
  if (!isNew && T.kurz_scan) {
    const zeichnen = async () => { const lg = $("#lmr-eqrl") && $("#lmr-eqrl").checked ? await qrLogo() : ""; return qrSVG(T.kurz_scan, { logo: lg }); };
    qrBereit().then(zeichnen).then(svg => { $("#lmr-eqr").innerHTML = svg; }).catch(e => { $("#lmr-eqr").textContent = e.message; });
    if ($("#lmr-eqrl")) $("#lmr-eqrl").onchange = async () => { $("#lmr-eqr").innerHTML = await zeichnen(); };
    $("[data-qk]").onclick = () => kopieren(T.kurz_url);
    $("[data-qsvg]").onclick = async () => { await qrBereit(); herunterladen(new Blob([await zeichnen()], { type: "image/svg+xml" }), "qr-" + T.slug + ".svg"); };
    $("[data-qpng]").onclick = async e => { busy(e.target, true); try { await qrBereit(); herunterladen(await qrPNG(await zeichnen(), 2000), "qr-" + T.slug + ".png"); } catch (err) { toast(err.message, true); } busy(e.target, false); };
  }
  if ($("#lmr-esp")) $("#lmr-esp").value = T.storno_profil || "";
  const payload = () => ({ id: T.id, storno_profil: $("#lmr-esp") ? $("#lmr-esp").value : (T.storno_profil || ""), pay_until: $("#lmr-epu").value, gallery: gal.map(g => ({ file: g.file, text: g.text })), slug: $("#lmr-eslug").value.replace(/^-+|-+$/g, ""), title: $("#lmr-et").value, category_id: +$("#lmr-ec").value || null, country: $("#lmr-el").value, start_date: $("#lmr-es").value, end_date: $("#lmr-ee").value,
    short_text: $("#lmr-ek").value, description: ed1.get(), services: ed2.get(), image, cats: pcs, admissions: adm, seat_select: $("#lmr-oss").checked, show_min: $("#lmr-osm").checked, show_free: $("#lmr-osf").checked,
    room_mode: $("#lmr-erm").value === "1", single_supp: $("#lmr-erm").value === "1" && $("#lmr-ez").value !== "" ? +$("#lmr-ez").value : null, bus_id: +$("#lmr-eb").value, min_pax: +$("#lmr-emn").value, break_even: +$("#lmr-ebe").value,
    bus_cost: $("#lmr-ebc").value === "" ? null : +$("#lmr-ebc").value, status: cancelled ? "cancelled" : $("#lmr-estat").value,
    stops: $$("[data-st]").filter(c => c.checked).map(c => ({ stop_id: +c.dataset.st, dep: $(`[data-dep="${c.dataset.st}"]`).value, ret: $(`[data-ret="${c.dataset.st}"]`).value })) });
  const save = async (extra, btn) => {
    $("#lmr-terr").textContent = ""; busy(btn, true);
    try {
      const r = await api("admin/trip/save", Object.assign(payload(), extra || {}));
      busy(btn, false);
      if (r.needs_moves) return movesDlg(r, (notify, b2) => save({ apply_moves: true, notify_moves: notify }, b2));
      close(); ADM.trips = null; S.trips = null;
      if (r.moved) { V.moved = {}; V.seatsTrip = r.id; toast(`Gespeichert – ${r.moved} Plätze umgesetzt${r.sent ? `, ${r.sent} Gäste informiert` : ""}`); location.hash = "#/admin/seats"; return; }
      toast("Reise gespeichert" + (r.faellig_angepasst ? ` – Zahlungsziel bei ${r.faellig_angepasst} offenen Buchungen angepasst` : "")); if (isNew) location.hash = "#/admin/trip/" + r.id; else viewAdmin("trip", r.id);
    } catch (err) { busy(btn, false); close(); $("#lmr-terr").textContent = err.message; $("#lmr-terr").scrollIntoView({ block: "center" }); }
  };
  $("#lmr-te").onsubmit = e => { e.preventDefault(); save({}, $("#lmr-te button[type=submit]")); };
  if (!isNew) {
    $("[data-dup]").onclick = () => { const o = dlg(`<h3>Reise duplizieren</h3><p>Legt eine Kopie als Entwurf an – mit Abfahrtsorten, Preisen, Zusatzleistungen und Bus, ohne Buchungen.</p>
        <div class="field"><label for="lmr-dd">Neues Reisedatum</label><input type="date" id="lmr-dd" value="${addDays(T.start_date, 7)}"></div>
        <div class="row"><button type="button" class="btn ghost" data-x>Abbrechen</button><button type="button" class="btn" data-ok>Kopie anlegen</button></div>`);
      $("[data-x]", o).onclick = close; $("[data-ok]", o).onclick = async e => { busy(e.target, true);
        try { const r = await api("admin/trip/duplicate", { id: T.id, start_date: $("#lmr-dd", o).value }); close(); ADM.trips = null; toast("Kopie angelegt (Entwurf)"); location.hash = "#/admin/trip/" + r.id; } catch (err) { busy(e.target, false); toast(err.message, true); } }; };
    const del = $("[data-del]"); if (del) del.onclick = () => confirmDlg("Reise löschen?", `„${T.title}“ wird endgültig gelöscht.`, "Löschen", async () => { await api("admin/trip/delete", { id: T.id }); ADM.trips = null; S.trips = null; toast("Reise gelöscht"); location.hash = "#/admin/trips"; });
    const abs = $("[data-abs]"); if (abs) abs.onclick = () => { const o = dlg(`<h3>Reise absagen</h3><p>„${h(T.title)}“ am ${fmtS(T.start_date)}: Alle ${T.booked ? "<b>" + T.booked + " gebuchten Personen</b>" : "Buchungen"} werden storniert, die Reise verschwindet von der Website. Codes und Gutscheine werden zurückgebucht.</p>
        <div class="field"><label for="lmr-ar">Grund (steht in der Absage-Mail)</label><select id="lmr-ar"><option>Die Mindestteilnehmerzahl wurde nicht erreicht.</option><option value="">Anderer Grund …</option></select><input type="text" id="lmr-ar2" hidden placeholder="Grund eingeben"></div>
        <label class="chk"><input type="checkbox" id="lmr-an" checked> <span>Alle Gebuchten per E-Mail informieren (Vorlage „Reiseabsage“)</span></label>
        <label class="chk"><input type="checkbox" id="lmr-arf" checked> <span>PayPal-Zahlungen automatisch vollständig zurückzahlen</span></label>
        <div class="row"><button type="button" class="btn ghost" data-x>Abbrechen</button><button type="button" class="btn danger" data-ok>Reise endgültig absagen</button></div>`);
      $("#lmr-ar", o).onchange = e => { $("#lmr-ar2", o).hidden = e.target.value !== ""; };
      $("[data-x]", o).onclick = close; $("[data-ok]", o).onclick = async e => { const reason = $("#lmr-ar", o).value || $("#lmr-ar2", o).value.trim(); if (!reason) return toast("Bitte einen Grund angeben.", true); busy(e.target, true);
        try { const r = await api("admin/trip/cancel", { id: T.id, reason, notify: $("#lmr-an", o).checked, refund: $("#lmr-arf", o).checked }); close(); ADM.trips = null; S.trips = null;
          toast(`Reise abgesagt – ${r.bookings} Buchungen storniert${r.sent ? `, ${r.sent} E-Mails gesendet` : ""}${r.refunds ? `, ${r.refunds} PayPal-Zahlungen zurückgezahlt` : ""}${r.errors.length ? `, ${r.errors.length} Fehler: ${r.errors.join("; ")}` : ""}`, r.errors.length > 0); viewAdmin("trip", T.id); }
        catch (err) { busy(e.target, false); toast(err.message, true); } }; };
  }
}
function movesDlg(r, onOk) {
  const o = dlg(`<h3>Bus wechseln auf ${h(r.bus)}</h3><p>${r.moves.length} Plätze gibt es im neuen Bus nicht oder sie sind für die Reiseleitung gesperrt. Vorschlag zur Umsetzung (Gruppen bleiben möglichst zusammen):</p>
    <div class="tscroll"><table><thead><tr><th>Buchung</th><th>Gast</th><th class="r">alt</th><th class="r">neu</th></tr></thead><tbody>${r.moves.map(m => `<tr><td>${h(m.number)}</td><td>${h(m.name)}</td><td class="r">${m.from}</td><td class="r"><b>${m.to}</b></td></tr>`).join("")}</tbody></table></div>
    <label class="chk"><input type="checkbox" id="lmr-mn" checked> <span>Betroffene Gäste informieren (Vorlage „Sitzplatzänderung“)</span></label>
    <div class="row"><button type="button" class="btn ghost" data-x>Abbrechen</button><button type="button" class="btn cta" data-ok>Bus wechseln & umsetzen</button></div>`, true);
  $("[data-x]", o).onclick = close; $("[data-ok]", o).onclick = e => onOk($("#lmr-mn", o).checked, e.target);
}

/* Sitzpläne */
async function admSeats(P) {
  const list = (await tripsList(true)).filter(t => t.status !== "cancelled").sort((a, b) => a.start_date.localeCompare(b.start_date));
  if (!list.length) { P.innerHTML = `<div class="empty">Noch keine Reisen angelegt.</div>`; return; }
  if (!V.seatsTrip || !list.some(t => t.id === V.seatsTrip)) V.seatsTrip = (list.find(t => t.start_date >= todayISO()) || list[0]).id;
  const r = await api("admin/trip/seats", null, { query: { id: V.seatsTrip } });
  const occ = {}; r.occupants.forEach(o => occ[o.seat] = o);
  P.innerHTML = `<div class="bar"><select id="lmr-mt" aria-label="Reise">${list.map(t => `<option value="${t.id}">${fmtS(t.start_date)} · ${h(t.title)}</option>`).join("")}</select>
    <span class="small muted">${h(r.bus ? r.bus.name : "kein Bus")} · ${r.occupants.length} von ${r.bus ? r.bus.bookable : 0} Plätzen vergeben</span>
    <a class="btn ghost sm" href="${h(CFG.api)}r=admin/trip/export&id=${r.trip.id}">Passagierliste (CSV)</a><a class="btn ghost sm" href="#/admin/trip/${r.trip.id}">Reise bearbeiten</a></div>
   <div class="book"><div>${r.bus ? busHTML(r.bus, "admin", { occ, moved: V.moved }) : ""}<p class="small muted center">Platz antippen, um die Buchung zu öffnen.${Object.keys(V.moved).length ? " Violett umrandet: beim Buswechsel umgesetzt." : ""}</p></div>
    <aside class="box"><span class="label">Passagierliste</span>
     <div class="scrollbox"><table><thead><tr><th>Platz</th><th>Name</th><th>Zustieg</th></tr></thead><tbody>
     ${r.occupants.map(o => `<tr><td>${o.seat}</td><td>${h(o.name)}${o.cat ? ` <span class="pill durch">${h(o.cat)}</span>` : o.type === "child" ? ` <span class="pill durch">Kind</span>` : ""}${o.room ? ` <span class="pill ${o.room === "ez" ? "vorort" : "entwurf"}">${o.room.toUpperCase()}</span>` : ""}${o.status === "open" ? ` <span class="pill ${o.overdue ? "ueber" : "offen"}">offen</span>` : ""}</td><td class="small">${h((o.stop || "").split(",")[0])}</td></tr>`).join("") || `<tr><td colspan="3" class="muted">Noch keine Buchungen.</td></tr>`}
     </tbody></table></div>
     <span class="label">Zustiege</span><div class="lines">${r.stops.map(s => `<div><span>${s.dep} ${h(s.name.split(",")[0])}${s.ret ? ` <span class="muted">(zurück ${s.ret})</span>` : ""}</span><span>${s.pax} P.</span></div>`).join("")}</div>
     ${r.admissions.length ? `<span class="label">Zusatzleistungen bestellen</span><div class="lines">${r.admissions.map(a => `<div><span>${h(a.name)}${a.pay === "vorort" ? ` <span class="pill vorort">vor Ort</span>` : ""}</span><span>${a.unit === "buchung" ? `${a.buchungen} Buchungen` : `${a.adult} Erw. · ${a.child} Ki.`}</span></div>`).join("")}</div>` : ""}
    </aside></div>`;
  $("#lmr-mt").value = V.seatsTrip; $("#lmr-mt").onchange = e => { V.seatsTrip = +e.target.value; V.moved = {}; admSeats(P); };
  $$("[data-bk]", P).forEach(x => x.onclick = () => bookingDlg(+x.dataset.bk, () => admSeats(P)));
}

/* Busse */
async function admBuses(P) {
  const r = await api("admin/buses"), buses = r.buses; ADM.buses = buses;
  if (r.core) {
    P.innerHTML = `<div class="ppinfo"><p><b>Die Busse werden zentral gepflegt</b> – unter <a href="${h(r.core_url)}">Ledermair › Fahrzeuge</a> (Sitzplan, Ausstattung, Foto). Änderungen dort gelten sofort auch für die Reisebuchung. Gebuchte Plätze schützt das System: Ein Sitzplan, bei dem gebuchte Plätze wegfallen würden, lässt sich nicht speichern.</p></div>
     <div class="busgrid mt">${buses.map(b => `<article class="card"><div class="pic wide">${busPic(b)}</div><div class="cbody"><h3>${h(b.name)}${b.aktiv ? "" : ` <span class="pill entwurf">inaktiv</span>`}</h3>
       <span class="small muted">${b.total} Sitzplätze · ${b.bookable} buchbar · ${b.trips} Reisen</span>${eqChips(b.equipment)}
       <div class="cfoot"><span></span><a class="btn ghost sm" href="${h(r.core_url)}&aktion=bearbeiten&fahrzeug=${b.id}">Im Core bearbeiten</a></div></div></article>`).join("")}</div>`;
    return;
  }
  P.innerHTML = `${WP ? `<div class="ppinfo"><p><b>Noch nicht auf die zentralen Fahrzeuge umgestellt.</b> Die Reisebuchung arbeitet noch mit diesen eigenen Bussen. Unter <a href="admin.php?page=ledermair-reisebuchung">Einrichtung › Auf Core-Fahrzeuge umstellen</a> schalten Sie um – danach kommen Busse und Sitzpläne aus Ledermair › Fahrzeuge und dieser Bereich verschwindet.</p></div>` : ""}<div class="bar"><a class="btn cta" href="#/admin/bus/neu">Neuen Bus anlegen</a><span class="small muted">Sitzpläne frei gestaltbar: Sitze, Türen, WC und Reiseleiter-Plätze im Editor anklicken.</span></div>
   <div class="busgrid">${buses.map(b => `<article class="card"><div class="pic wide">${busPic(b)}</div><div class="cbody"><h3>${h(b.name)}</h3>
     <span class="small muted">${b.total} Sitzplätze · ${b.bookable} buchbar · ${b.layout.some(r => r.includes("D")) ? "Tür vorne + hinten" : "nur Tür vorne"} · ${b.trips} Reisen</span>${eqChips(b.equipment)}
     <div class="cfoot"><span></span><a class="btn ghost sm" href="#/admin/bus/${b.id}">Bearbeiten</a></div></div></article>`).join("")}</div>`;
}
const LAYOUT_PRESETS = {
  "Reisebus 2+2, letzte Reihe 5": n => [...Array(n).fill("SS.SS"), "SSSSS"],
  "Reisebus 2+2 mit Hintertür rechts": n => { const r = Array(n).fill("SS.SS"); r.splice(Math.ceil(n / 2), 0, "SS.DD"); return [...r, "SSSSS"]; },
  "Kleinbus 2+1, letzte Reihe 4": n => [...Array(n).fill("SS.S."), "SS.SS"],
  "Leerer Plan": n => Array(n).fill("....."),
};
const TOOLS = [["S", "Sitz"], ["R", "Reiseleitung"], ["D", "Tür"], ["W", "WC"], [".", "Leer / Gang"]];
async function busEditor(P, sub) {
  const isNew = sub === "neu" || !sub; if (!ADM.buses) ADM.buses = (await api("admin/buses")).buses;
  if (ADM.buses.length && ADM.buses[0].core) { location.hash = "#/admin/buses"; return; }
  const B = isNew ? { id: 0, name: "", layout: LAYOUT_PRESETS["Reisebus 2+2 mit Hintertür rechts"](11), equipment: ["koffer", "klima", "gurt"], style: "modern", image: "", image_url: "", trips: 0 }
    : JSON.parse(JSON.stringify(ADM.buses.find(b => b.id === +sub) || {}));
  if (!B.name && !isNew) { P.innerHTML = `<div class="empty">Bus nicht gefunden.</div>`; return; }
  let L = B.layout.slice(), tool = "S";
  P.innerHTML = `<a class="back" href="#/admin/buses">← Alle Busse</a><form class="edit" id="lmr-be" novalidate>
   <h2 class="full">${isNew ? "Neuer Bus" : h(B.name)}</h2>
   <div class="field"><label for="lmr-bn">Bezeichnung</label><input type="text" id="lmr-bn" value="${h(B.name)}" placeholder="z. B. Reisebus 53"></div>
   <div class="field"><label for="lmr-bs">Platzhalter-Grafik (ohne Foto)</label><select id="lmr-bs"><option value="modern">Reisebus</option><option value="klein">Kleinbus</option><option value="old">Oldtimer</option></select></div>
   <h3 class="full">Sitzplan</h3>
   <div class="full seated">
    <div class="sp-side">
     <p class="hint">Werkzeug wählen, dann die Felder im Plan anklicken. Erneutes Klicken mit demselben Werkzeug macht das Feld leer. Jede Reihe hat 5 Felder: 2 links, Gang, 2 rechts. Die Nummern vergibt das System automatisch – Reihe für Reihe von links nach rechts.</p>
     <div class="sp-tools" role="radiogroup" aria-label="Werkzeug">${TOOLS.map(([k, l]) => `<button type="button" role="radio" data-tool="${k}" aria-checked="${k === tool}"><i class="sp-c c${k === "." ? "E" : k}"></i>${l}</button>`).join("")}</div>
     <p class="small" id="lmr-bcap"></p>
     <details class="sp-pre"><summary>Plan neu aus Vorlage erzeugen</summary><div class="calc mt"><select id="lmr-pre">${Object.keys(LAYOUT_PRESETS).map(k => `<option>${h(k)}</option>`).join("")}</select>
       <label class="small">Reihen <input type="number" id="lmr-pren" min="1" max="25" value="11" class="w70"></label><button type="button" class="btn ghost sm" id="lmr-prego">Erzeugen</button></div><p class="hint">Ersetzt den aktuellen Plan – danach im Plan anpassen.</p></details>
    </div>
    <div class="sp-wrap"><div class="sp-grid" id="lmr-grid"></div><button type="button" class="btn ghost sm" id="lmr-radd">+ Reihe hinten anfügen</button></div>
    <div class="sp-prev"><span class="label">So sehen es die Kunden</span><div id="lmr-bpv"></div></div>
   </div>
   <div class="field full"><span class="lab">Ausstattung</span><div class="eqgrid">${EQUIP.map(([k, l]) => `<label><input type="checkbox" data-eq="${k}" ${B.equipment.includes(k) ? "checked" : ""}>${ico(k)}<span>${h(l)}</span></label>`).join("")}</div></div>
   <div class="field full"><span class="lab">Foto des Busses</span><div class="upl"><div class="pic wide" id="lmr-bp">${busPic(B)}</div><div class="stack"><input type="file" id="lmr-bf" accept="image/*"><span class="hint">Wird auf der Reiseseite gezeigt. ${h(bildHinweis("rb_bus", ""))}</span><button type="button" class="btn ghost sm" id="lmr-bx" ${B.image ? "" : "hidden"}>Foto entfernen</button></div></div></div>
   <div class="full"><p class="err" id="lmr-berr" role="alert"></p></div>
   <div class="full bar"><button type="submit" class="btn cta">Speichern</button><a class="btn ghost" href="#/admin/buses">Abbrechen</a>${!isNew && !B.trips ? `<button type="button" class="btn danger" data-del>Bus löschen</button>` : ""}</div>
   ${B.trips ? `<p class="full hint">Eingesetzt bei ${B.trips} Reise(n). Gebuchte Plätze müssen erhalten bleiben – sonst lehnt das System das Speichern ab. Für größere Umbauten besser einen neuen Bus anlegen und bei der Reise wechseln.</p>` : ""}
  </form>`;
  $("#lmr-bs").value = B.style;
  const draw = () => {
    const nums = layoutNumbers(L); let tot = 0, r = 0;
    $("#lmr-grid").innerHTML = `<div class="sp-head"><span></span><span class="s2">links</span><span>Gang</span><span class="s2">rechts</span><span></span></div>` + L.map((row, i) =>
      `<div class="sp-row"><span class="sp-rn">${i + 1}</span>${row.split("").map((c, k) => { if (c === "S" || c === "R") { tot++; if (c === "R") r++; }
        return `<button type="button" class="sp-c c${c === "." ? "E" : c}" data-r="${i}" data-k="${k}" aria-label="Reihe ${i + 1}, Feld ${k + 1}: ${(TOOLS.find(t => t[0] === c) || ["", "leer"])[1]}">${nums[i][k] || (c === "D" ? "Tür" : c === "W" ? "WC" : "")}</button>`; }).join("")}
       <span class="sp-ra"><button type="button" data-ins="${i}" title="Reihe davor einfügen" aria-label="Reihe vor Reihe ${i + 1} einfügen">+</button><button type="button" data-delr="${i}" title="Reihe löschen" aria-label="Reihe ${i + 1} löschen">×</button></span></div>`).join("");
    $("#lmr-bcap").innerHTML = `<b>${tot}</b> Sitzplätze, davon <b>${tot - r}</b> buchbar${r ? ` und ${r} für die Reiseleitung` : ""} · ${L.length} Reihen`;
    $("#lmr-bpv").innerHTML = busHTML({ name: "Vorschau", layout: L, equipment: [] }, "preview");
    $$("#lmr-grid [data-r]").forEach(b => b.onclick = () => { const i = +b.dataset.r, k = +b.dataset.k, row = L[i].split(""); row[k] = row[k] === tool ? "." : tool; L[i] = row.join(""); draw(); });
    $$("#lmr-grid [data-ins]").forEach(b => b.onclick = () => { L.splice(+b.dataset.ins, 0, "SS.SS"); draw(); });
    $$("#lmr-grid [data-delr]").forEach(b => b.onclick = () => { if (L.length > 1) { L.splice(+b.dataset.delr, 1); draw(); } });
  };
  draw();
  $$("[data-tool]").forEach(b => b.onclick = () => { tool = b.dataset.tool; $$("[data-tool]").forEach(x => x.setAttribute("aria-checked", x === b)); });
  $("#lmr-radd").onclick = () => { L.push(L.length ? L[L.length - 1].replace(/[DWR]/g, "S").replace(/^SSSSS$/, "SS.SS") : "SS.SS"); draw(); };
  $("#lmr-prego").onclick = () => { const n = Math.max(1, Math.min(25, +$("#lmr-pren").value || 1)); L = LAYOUT_PRESETS[$("#lmr-pre").value](n); draw(); };
  let image = B.image || "";
  $("#lmr-bf").onchange = async e => { let f = e.target.files[0]; e.target.value = ""; if (!f) return; try { f = await bildWaehlen(f, "rb_bus"); if (!f) return; const r = await upload(f, 1200); image = r.file; $("#lmr-bp").innerHTML = `<img src="${h(r.url)}" alt="">`; $("#lmr-bx").hidden = false; } catch (err) { toast(err.message, true); } e.target.value = ""; };
  $("#lmr-bx").onclick = () => { image = ""; $("#lmr-bp").innerHTML = busPic({ style: $("#lmr-bs").value }); $("#lmr-bx").hidden = true; };
  $("#lmr-be").onsubmit = async e => { e.preventDefault(); const btn = $("#lmr-be button[type=submit]"); busy(btn, true); $("#lmr-berr").textContent = "";
    try { await api("admin/bus/save", { id: B.id, name: $("#lmr-bn").value, layout: L, style: $("#lmr-bs").value, image,
      equipment: EQUIP.map(([k]) => k).filter(k => $(`[data-eq="${k}"]`).checked) }); ADM.buses = null; toast("Bus gespeichert"); location.hash = "#/admin/buses"; }
    catch (err) { busy(btn, false); $("#lmr-berr").textContent = err.message; $("#lmr-berr").scrollIntoView({ block: "center" }); } };
  const d = $("[data-del]"); if (d) d.onclick = () => confirmDlg("Bus löschen?", B.name + " wird entfernt.", "Löschen", async () => { await api("admin/bus/delete", { id: B.id }); ADM.buses = null; toast("Bus gelöscht"); location.hash = "#/admin/buses"; });
}

/* Kategorien und Abfahrtsorte */
async function admMaster(P) {
  await loadMaster(true); const M = ADM.master;
  const row = (kind, r) => `<div class="mrow${r.id ? "" : " newrow"}" data-row="${kind}:${r.id}">
      <label class="mname"><span class="sr">Name</span><input type="text" value="${h(r.name)}" data-f="name" placeholder="${r.id ? "" : kind === "stop" ? "Neuer Abfahrtsort, z. B. Fügen, Dorfplatz" : "Neue Kategorie, z. B. Wanderreisen"}" aria-label="Name"></label>
      <label class="msort"><span class="small muted">Reihenfolge</span><input type="number" value="${r.id ? r.sort : ""}" data-f="sort" placeholder="auto" aria-label="Reihenfolge"></label>
      <label class="chk"><input type="checkbox" data-f="active" ${r.active ? "checked" : ""}> <span>aktiv</span></label>
      <span class="small muted mused">${r.id ? `${r.used} Reise${r.used === 1 ? "" : "n"}` : ""}</span>
      <div class="acts">${r.id ? `<button type="button" class="btn sm" data-save>Speichern</button>${r.used ? "" : `<button type="button" class="btn danger sm" data-del>Löschen</button>`}` : `<button type="button" class="btn cta sm" data-save>Hinzufügen</button>`}</div></div>`;
  const panel = (kind, title, rows, hint) => `<section class="panel"><h2>${title}</h2><p class="hint">${hint}</p>
    <div class="mlistx">${rows.map(r => row(kind, r)).join("")}${row(kind, { id: 0, name: "", sort: "", active: 1, used: 0 })}</div></section>`;
  P.innerHTML = `<div class="stack">${panel("category", "Kategorien", M.categories, "Erscheinen als Filter auf der Übersichtsseite – nur Kategorien mit Reisen werden angezeigt. Inaktive Kategorien sind beim Anlegen von Reisen nicht wählbar.")}
    ${panel("stop", "Abfahrtsorte", M.stops, "Stammliste der Zustiege. Pro Reise wählen Sie die Orte aus und tragen Abfahrt und Rückkunft ein.")}</div>`;
  $$("[data-row]", P).forEach(tr => {
    const [kind, id] = tr.dataset.row.split(":"); const get = f => $(`[data-f=${f}]`, tr);
    $("[data-save]", tr).onclick = async e => { busy(e.target, true);
      try { await api("admin/master/save", { kind, id: +id, name: get("name").value, sort: get("sort").value === "" ? 0 : +get("sort").value, active: get("active").checked }); toast("Gespeichert"); ADM.master = null; S.cfg = null; await loadCfg(); admMaster(P); }
      catch (err) { busy(e.target, false); toast(err.message, true); } };
    const d = $("[data-del]", tr); if (d) d.onclick = () => confirmDlg("Löschen?", `„${get("name").value}“ wird gelöscht.`, "Löschen", async () => { await api("admin/master/delete", { kind, id: +id }); toast("Gelöscht"); S.cfg = null; await loadCfg(); admMaster(P); });
  });
}

/* Codes */
const genCode = p => { const A = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789"; let s = ""; const r = new Uint32Array(6); crypto.getRandomValues(r); r.forEach(x => s += A[x % A.length]); return p + s; };
async function admCodes(P) {
  if (CFG.rabattZentral) { P.innerHTML = `<section class="panel"><h2>Codes & Gutscheine</h2><p>Rabattcodes und Gutscheine werden zentral unter <b>Ledermair › Rabattcodes</b> gepflegt – mit Auswahl, wo sie gelten (z. B. nur Reisebuchung oder nur eine bestimmte Reise), Guthaben und Übersicht der Einlösungen.</p><p><a class="btn cta" href="${h(CFG.rabattZentral)}">Rabattcodes öffnen</a></p></section>`; return; }
  await tripsList(); const codes = (await api("admin/codes")).codes;
  const st = c => !c.active ? ["entwurf", "inaktiv"] : (c.valid_until && c.valid_until < todayISO()) ? ["entwurf", "abgelaufen"] : ((c.max_uses && c.used >= c.max_uses) || (c.type === "gutschein" && !(c.balance > 0))) ? ["entwurf", "verbraucht"] : ["bezahlt", "aktiv"];
  P.innerHTML = `<div class="bar"><button type="button" class="btn cta" data-new>Neuen Code anlegen</button><span class="small muted">Kunden geben den Code im Schritt „Reisende & Daten“ ein. Bei Storno wird er zurückgebucht.</span></div>
   <div id="lmr-cform"></div>
   <div class="tw"><table><thead><tr><th>Code</th><th>Art</th><th>Wert</th><th>Eingelöst</th><th>Gültig bis</th><th>Reise</th><th>Notiz</th><th>Status</th><th></th></tr></thead><tbody>
   ${codes.map(c => { const [k, l] = st(c); return `<tr><td><b>${h(c.code)}</b></td><td>${CTYPES[c.type]}</td><td>${c.type === "gutschein" ? `${eur(c.balance)} von ${eur(c.value)}` : h(c.label)}</td>
     <td>${c.used}${c.max_uses ? " / " + c.max_uses : ""}</td><td>${c.valid_until ? fmtS(c.valid_until) : "–"}</td><td class="small">${c.trip ? h(c.trip) : "alle"}</td><td class="small">${h(c.note)}</td><td><span class="pill ${k}">${l}</span></td>
     <td><div class="acts">${c.type === "gutschein" ? `<button type="button" class="btn ghost sm" data-gv="${c.id}">Gutschein</button>` : ""}<button type="button" class="btn ghost sm" data-ce="${c.id}">Bearbeiten</button></div></td></tr>`; }).join("") || `<tr><td colspan="9" class="muted">Noch keine Codes.</td></tr>`}
   </tbody></table></div>`;
  const find = id => codes.find(c => c.id === +id);
  $("[data-new]").onclick = () => codeForm(P);
  $$("[data-gv]", P).forEach(b => b.onclick = () => voucherDlg(find(b.dataset.gv)));
  $$("[data-ce]", P).forEach(b => b.onclick = () => { const c = find(b.dataset.ce);
    const o = dlg(`<h3>Code ${h(c.code)} bearbeiten</h3><p class="small muted">${CTYPES[c.type]} · ${h(c.label)}. Art und Wert sind nach dem Anlegen fix.</p>
      <div class="form2"><div class="field"><label for="lmr-cu">Gültig bis</label><input type="date" id="lmr-cu" value="${c.valid_until || ""}"></div><div class="field"><label for="lmr-cmx">Max. Einlösungen (0 = unbegrenzt)</label><input type="number" id="lmr-cmx" min="0" value="${c.max_uses}"></div>
      <div class="field full"><label for="lmr-ctr">Nur für Reise</label><select id="lmr-ctr"><option value="">alle Reisen</option>${tripOptions(c.trip_id)}</select></div>
      <div class="field full"><label for="lmr-cno">Notiz / Empfänger</label><input type="text" id="lmr-cno" value="${h(c.note)}"></div></div>
      <label class="chk"><input type="checkbox" id="lmr-cac" ${c.active ? "checked" : ""}> <span>Aktiv</span></label>
      <div class="row"><button type="button" class="btn ghost" data-x>Abbrechen</button><button type="button" class="btn" data-ok>Speichern</button></div>`);
    $("[data-x]", o).onclick = close; $("[data-ok]", o).onclick = async e => { busy(e.target, true);
      try { await api("admin/code/save", { id: c.id, valid_until: $("#lmr-cu", o).value, max_uses: +$("#lmr-cmx", o).value, trip_id: +$("#lmr-ctr", o).value || null, note: $("#lmr-cno", o).value, active: $("#lmr-cac", o).checked }); close(); toast("Gespeichert"); admCodes(P); }
      catch (err) { busy(e.target, false); toast(err.message, true); } }; });
}
function codeForm(P) {
  const H = { prozent: ["Prozent (%)", "z. B. 10 % auf den gesamten Reisepreis."], betrag: ["Betrag (€)", "Fixer Abzug pro Buchung."], frei: ["Freikarten pro Buchung", "So viele Personen reisen gratis (Fahrpreis + inkludierte Zusatzleistungen)."], gutschein: ["Gutscheinwert (€)", "Wertgutschein zum Verschenken – Restguthaben bleibt erhalten."] };
  const box = $("#lmr-cform", P);
  box.innerHTML = `<form class="edit mb" id="lmr-cf" novalidate><h3 class="full">Neuer Code</h3>
    <div class="field"><label for="lmr-ct">Art</label><select id="lmr-ct">${Object.entries(CTYPES).map(([k, v]) => `<option value="${k}">${v}</option>`).join("")}</select><span class="hint" id="lmr-cth"></span></div>
    <div class="field"><label for="lmr-cc">Code</label><div class="calc"><input type="text" id="lmr-cc" class="upper"><button type="button" class="btn ghost sm" id="lmr-cg">Neu erzeugen</button></div></div>
    <div class="field"><label for="lmr-cv" id="lmr-cvl">Wert</label><input type="number" id="lmr-cv" min="0" step="1" value="10"></div>
    <div class="field"><label for="lmr-cm">Max. Einlösungen (0 = unbegrenzt)</label><input type="number" id="lmr-cm" min="0" value="0"></div>
    <div class="field"><label for="lmr-cu2">Gültig bis</label><input type="date" id="lmr-cu2" value="${addDays(todayISO(), 365)}"></div>
    <div class="field"><label for="lmr-crt">Nur für Reise</label><select id="lmr-crt"><option value="">alle Reisen</option>${tripOptions(0)}</select></div>
    <div class="field full"><label for="lmr-cn2">Notiz / Empfänger</label><input type="text" id="lmr-cn2" placeholder="z. B. Geschenk für Fam. Egger, Gewinnspiel Facebook"></div>
    <div class="full"><p class="err" id="lmr-cerr" role="alert"></p></div>
    <div class="full bar"><button type="submit" class="btn cta">Code anlegen</button><button type="button" class="btn ghost" data-cx>Abbrechen</button></div></form>`;
  const pre = () => $("#lmr-ct").value === "gutschein" ? "GS-" : "LM-";
  const upd = () => { const t = $("#lmr-ct").value; $("#lmr-cvl").textContent = H[t][0]; $("#lmr-cth").textContent = H[t][1];
    if (t === "frei") { $("#lmr-cv").value = 1; } if (t === "gutschein") { $("#lmr-cm").value = 0; if (+$("#lmr-cv").value < 20) $("#lmr-cv").value = 50; $("#lmr-cu2").value = addDays(todayISO(), 365 * 3); } };
  $("#lmr-cc").value = genCode(pre()); upd();
  $("#lmr-ct").onchange = () => { upd(); if (/^(GS-|LM-)/.test($("#lmr-cc").value)) $("#lmr-cc").value = genCode(pre()); };
  $("#lmr-cg").onclick = () => $("#lmr-cc").value = genCode(pre());
  $("[data-cx]", box).onclick = () => box.innerHTML = "";
  $("#lmr-cf").onsubmit = async e => { e.preventDefault(); const btn = $("#lmr-cf button[type=submit]"); busy(btn, true);
    const d = { code: $("#lmr-cc").value.trim().toUpperCase(), type: $("#lmr-ct").value, value: +$("#lmr-cv").value, max_uses: +$("#lmr-cm").value, valid_until: $("#lmr-cu2").value, trip_id: +$("#lmr-crt").value || null, note: $("#lmr-cn2").value };
    try { await api("admin/code/save", d); toast("Code " + d.code + " angelegt"); await admCodes(P); if (d.type === "gutschein") voucherDlg(Object.assign(d, { balance: d.value })); }
    catch (err) { busy(btn, false); $("#lmr-cerr").textContent = err.message; } };
  $("#lmr-cc").focus();
}
function voucherDlg(c) {
  const o = dlg(`<div class="voucher"><span class="label">${h(S.cfg.company || "Ledermair Reisen")} · Reisegutschein</span><h2>Eine Busreise schenken</h2>
    <div class="val">${eur(c.value)}</div>${c.note ? `<p>${h(c.note)}</p>` : ""}<div class="code">${h(c.code)}</div>
    <p class="small">Einlösbar bei der Online-Buchung unter „Rabatt- oder Gutscheincode“${c.valid_until ? `, gültig bis ${fmtS(c.valid_until)}` : ""}. Restguthaben bleibt erhalten.</p></div>
    <p class="small muted">Restguthaben: <b>${eur(c.balance)}</b>. Tipp: Bildschirmfoto machen oder Code und Wert in eine eigene Gutschein-Vorlage übernehmen.</p>
    <div class="row"><button type="button" class="btn ghost" data-cp>Code kopieren</button><button type="button" class="btn" data-x>Schließen</button></div>`);
  $("[data-x]", o).onclick = close; $("[data-cp]", o).onclick = () => navigator.clipboard.writeText(c.code).then(() => toast("Code kopiert"), () => toast("Kopieren nicht möglich – bitte markieren", true));
}

/* E-Mail-Texte */
async function admMails(P) {
  const r = await api("admin/templates"); if (!V.tpl) V.tpl = r.templates[0].k;
  if (r.zentral) { P.innerHTML = `<section class="panel"><h2>E-Mail-Texte</h2><p>Die E-Mails der Reisebuchung werden zentral unter <b>Ledermair › E-Mail</b> verwaltet – mit Editor, Vorschau, Test, Empfängern und Versandprotokoll.</p>
    <ul>${r.templates.map(t => `<li><b>${h(t.label)}</b> – ${h(t.desc)}</li>`).join("")}</ul><p><a class="btn cta" href="${h(r.zentral)}">E-Mail-Texte bearbeiten</a></p></section>`; return; }
  const T = r.templates.find(t => t.k === V.tpl);
  P.innerHTML = `<div class="mails"><nav class="mlist" aria-label="Vorlagen">${r.templates.map(t => `<button type="button" data-k="${t.k}" aria-current="${t.k === V.tpl}"><b>${h(t.label)}</b><span>${h(t.desc)}</span></button>`).join("")}</nav>
   <div class="edit one"><h2>${h(T.label)}</h2><p class="hint">${h(T.desc)}${T.updated_at ? ` Zuletzt geändert ${fmtDT(T.updated_at)}.` : ""}</p>
    <div class="field"><label for="lmr-tsub">Betreff</label><input type="text" id="lmr-tsub" value="${h(T.subject)}"></div>
    <div class="field"><span class="lab">Text</span><div id="lmr-tbody"></div><span class="hint">Platzhalter in geschweiften Klammern werden beim Versand ersetzt, z. B. {name} → Name des Kunden. Bewegen Sie die Maus über einen Platzhalter für eine Erklärung.</span></div>
    <div class="bar"><button type="button" class="btn cta" data-save>Speichern</button><button type="button" class="btn ghost" data-pv ${r.has_booking ? "" : "disabled title='Vorschau braucht mindestens eine Buchung'"}>Vorschau</button>
     <button type="button" class="btn ghost" data-test ${r.has_booking ? "" : "disabled"}>Test an mich senden</button><button type="button" class="btn ghost" data-reset>Standardtext wiederherstellen</button></div>
    ${r.has_booking ? `<p class="hint">Vorschau und Test verwenden die Daten der neuesten Buchung.</p>` : `<p class="hint">Vorschau und Test sind möglich, sobald es eine Buchung gibt (z. B. eine Testbuchung).</p>`}</div></div>`;
  const ed = Editor($("#lmr-tbody"), T.body, { height: 300, placeholders: r.placeholders, label: "E-Mail-Text" });
  let dirty = false; ed.el.addEventListener("input", () => dirty = true); $("#lmr-tsub").addEventListener("input", () => dirty = true);
  $$("[data-k]", P).forEach(b => b.onclick = () => { if (b.dataset.k === V.tpl) return; if (dirty && !window.confirm("Ungespeicherte Änderungen verwerfen?")) return; V.tpl = b.dataset.k; admMails(P); });
  const data = () => ({ k: V.tpl, subject: $("#lmr-tsub").value, body: ed.get() });
  $("[data-save]", P).onclick = async e => { busy(e.target, true); try { const s = await api("admin/template/save", data()); ed.set(s.body); dirty = false; toast("Vorlage gespeichert"); } catch (err) { toast(err.message, true); } busy(e.target, false); };
  $("[data-pv]", P).onclick = async () => { try { const p = await api("admin/template/preview", data());
      const o = dlg(`<h3>Vorschau</h3><p class="small muted">Mit den Daten von Buchung ${h(p.number)}. Betreff: <b>${h(p.subject)}</b></p><iframe class="mailpv" title="Vorschau der E-Mail" sandbox></iframe><div class="row"><button type="button" class="btn" data-x>Schließen</button></div>`, true);
      $("iframe", o).srcdoc = p.html; $("[data-x]", o).onclick = close; } catch (err) { toast(err.message, true); } };
  $("[data-test]", P).onclick = async e => { busy(e.target, true); try { const t = await api("admin/template/test", data()); toast("Test-Mail an " + t.to + " gesendet"); } catch (err) { toast(err.message, true); } busy(e.target, false); };
  $("[data-reset]", P).onclick = () => confirmDlg("Standardtext wiederherstellen?", "Ihre Änderungen an dieser Vorlage gehen verloren.", "Wiederherstellen", async () => { const d = await api("admin/template/reset", { k: V.tpl }); $("#lmr-tsub").value = d.subject; ed.set(d.body); dirty = false; toast("Standardtext wiederhergestellt"); });
}

/* Einstellungen */
async function admSettings(P) {
  const r = await api("admin/settings"), s = r.settings, u = WP ? [] : (await api("admin/users")).users;
  const CF = r.core_felder || [];
  const F = (k, label, type, hint, attrs) => CF.includes(k)
    ? `<div class="field"><label for="lmr-s-${k}">${label}</label><input type="${type || "text"}" id="lmr-s-${k}" value="${h(s[k] ?? "")}" readonly><span class="hint">Wird unter <a href="${h(r.core_url)}">Ledermair › Einstellungen</a> gepflegt.</span></div>`
    : `<div class="field"><label for="lmr-s-${k}">${label}</label><input type="${type || "text"}" id="lmr-s-${k}" data-s="${k}" value="${h(s[k] ?? "")}" ${attrs || ""}>${hint ? `<span class="hint">${hint}</span>` : ""}</div>`;
  P.innerHTML = `<form class="edit" id="lmr-sf" novalidate>
    <h3 class="full">Firma & Kontakt</h3>${F("company", "Firmenname")}${F("phone", "Telefon / Hotline")}
    <h3 class="full">Bank & Zahlung</h3>${r.zahlung_zentral ? `<p class="full hint">Diese Werte kommen aus <a href="${h(r.zahlung_zentral)}">Ledermair › Einstellungen</a> und gelten für alle Module.</p>` : ""}${F("bank_owner", "Kontoinhaber")}${F("bank_name", "Bank")}${F("bank_iban", "IBAN")}${F("bank_bic", "BIC")}
    ${F("pay_days", "Zahlungsziel (Tage nach Buchung)", "number", "", 'min="0" max="90"')}${F("pay_before", "Spätestens … Tage vor Abreise", "number", "Die frühere der beiden Fristen gilt.", 'min="0" max="60"')}
    <h3 class="full">Buchung</h3>${F("max_persons", "Max. Personen pro Online-Buchung", "number", "", 'min="1" max="99"')}${F("number_prefix", "Präfix Buchungsnummer", "text", "z. B. LR → LR-26-0042", 'maxlength="6"')}
    ${F("agb_url", "Link Reisebedingungen (AGB)", "url")}${F("privacy_url", "Link Datenschutzerklärung", "url")}
    <h3 class="full">E-Mail</h3>${r.mail_zentral ? `<div class="full ppinfo small"><p><b>Zentral verwaltet:</b> Absender, Signatur und Fußzeile stehen unter Ledermair › Einstellungen, die E-Mail-Texte und die Adresse für „Neue Buchung (an das Team)“ unter <a href="${h(r.mail_zentral)}">Ledermair › E-Mail</a>.</p></div>` : `${F("mail_from", "Absender-Adresse", "email", "Am besten eine Adresse Ihrer Domain, z. B. reisen@ledermair.at")}${F("mail_from_name", "Absender-Name")}
    ${F("notify_email", "Benachrichtigung bei neuer Buchung an", "email")}`}
    ${r.mail_zentral ? "" : WP ? `<div class="full ppinfo small"><p><b>Versand über WordPress:</b> Alle E-Mails der Reisebuchung gehen über den Mailversand von WordPress raus – mit dessen Einstellungen bzw. einem SMTP-Plugin (z. B. „WP Mail SMTP“). Absender-Adresse leer lassen, wenn das SMTP-Plugin die Adresse vorgibt.</p></div>` : `<p class="full hint">Ohne SMTP-Daten wird über PHP mail() des Servers versendet. Für zuverlässige Zustellung SMTP eintragen (IONOS: smtp.ionos.de, Port 587, TLS).</p>
    ${F("smtp_host", "SMTP-Server")}${F("smtp_port", "Port", "number")}
    <div class="field"><label for="lmr-s-smtp_secure">Verschlüsselung</label><select id="lmr-s-smtp_secure" data-s="smtp_secure"><option value="tls">STARTTLS (587)</option><option value="ssl">SSL (465)</option><option value="none">keine</option></select></div>
    ${F("smtp_user", "SMTP-Benutzer")}<div class="field"><label for="lmr-s-pass">SMTP-Passwort</label><input type="password" id="lmr-s-pass" autocomplete="new-password" placeholder="${s.smtp_pass_set ? "gespeichert – leer lassen zum Behalten" : ""}"></div>`}
    <div class="full"><p class="err" id="lmr-serr" role="alert"></p></div>
    <h3 class="full">PayPal</h3>
    ${r.zahlung_zentral ? `<div class="full ppinfo small"><p><b>Zentral verwaltet:</b> Bankverbindung, Zahlungsfristen und PayPal (Zugangsdaten, Testmodus, Reservierungszeit) stehen unter <a href="${h(r.zahlung_zentral)}">Ledermair › Einstellungen › Zahlungen</a> und gelten für alle Module. PayPal ist derzeit <b>${s.paypal_enabled === "1" ? "eingeschaltet" + (s.paypal_mode === "live" ? " (Live)" : " (Testmodus)") : "ausgeschaltet"}</b>.</p></div>` : `    <div class="full ppinfo small"><p><b>So kommen Sie zu den Zugangsdaten:</b> Mit dem PayPal-<b>Geschäftskonto</b> auf <a href="https://developer.paypal.com/dashboard/applications" target="_blank" rel="noopener">developer.paypal.com</a> anmelden › „Apps & Credentials“ › oben <b>Sandbox</b> (Test) oder <b>Live</b> wählen › „Create App“ › Client-ID und Secret hier eintragen. Zum Testen legt PayPal unter „Sandbox › Accounts“ automatisch ein Test-Käuferkonto an – damit „bezahlen“ Sie mit Spielgeld.</p>${s.curl ? "" : `<p class="err">Auf diesem Server fehlt die PHP-Erweiterung cURL – sie wird für PayPal benötigt.</p>`}</div>
    <div class="field"><label for="lmr-s-ppm">Modus</label><select id="lmr-s-ppm"><option value="sandbox">Testmodus (Sandbox, Spielgeld)</option><option value="live">Live (echte Zahlungen)</option></select></div>
    <div class="field"><label for="lmr-s-pph">Plätze während der Zahlung reservieren (Minuten)</label><input type="number" id="lmr-s-pph" min="5" max="60" value="${h(s.paypal_hold || 15)}"></div>
    <div class="field full"><label for="lmr-s-ppc">Client-ID</label><input type="text" id="lmr-s-ppc" value="${h(s.paypal_client_id || "")}" autocomplete="off"></div>
    <div class="field full"><label for="lmr-s-pps">Secret</label><input type="password" id="lmr-s-pps" autocomplete="new-password" placeholder="${s.paypal_secret_set ? "gespeichert – leer lassen zum Behalten" : ""}"></div>
    <label class="chk full"><input type="checkbox" id="lmr-s-ppe" ${s.paypal_enabled === "1" ? "checked" : ""}> <span><b>PayPal als Zahlungsart anbieten</b> – Kunden sehen beim Buchen den PayPal-Button. Bezahlte Buchungen werden automatisch bestätigt.</span></label>
`}
    <div class="full bar"><button type="submit" class="btn cta">Einstellungen speichern</button><button type="button" class="btn ghost" data-mt>Test-Mail an mich senden</button><button type="button" class="btn ghost" data-ppt>PayPal-Verbindung testen</button></div></form>
   ${WP ? `<section class="panel mt"><h2>Zugänge</h2><p>Berechtigt sind die WordPress-Benutzer mit Rolle Administrator (und, falls in der Einrichtung erlaubt, Redakteur). Benutzer verwalten Sie in WordPress unter <b>Benutzer</b>.</p></section>` : `<section class="panel mt"><h2>Zugänge zum Backend</h2><div class="tscroll"><table><thead><tr><th>Name</th><th>E-Mail</th><th>Letzte Anmeldung</th><th>Status</th><th></th></tr></thead><tbody>
    ${u.map(x => `<tr><td>${h(x.name)}${x.me ? " <span class='pill durch'>Sie</span>" : ""}</td><td>${h(x.email)}</td><td class="small">${fmtDT(x.last_login) || "–"}</td><td><span class="pill ${x.active ? "bezahlt" : "entwurf"}">${x.active ? "aktiv" : "gesperrt"}</span></td><td><button type="button" class="btn ghost sm" data-u="${x.id}">Bearbeiten</button></td></tr>`).join("")}
    </tbody></table></div><button type="button" class="btn ghost sm mt" data-u="0">Zugang hinzufügen</button></section>`}
   ${r.demo ? `<section class="panel mt"><h2>Alte Testdaten</h2><p>Hier sind noch Testdaten aus einer früheren Version geladen (Beispielreisen, Testbuchungen, Beispiel-Codes). Vor dem Start mit echten Kunden bitte entfernen – Ihre eigenen Reisen, Busse, Kategorien und Texte bleiben dabei erhalten.</p><button type="button" class="btn danger" data-demox>Testdaten entfernen</button></section>` : ""}
   <p class="hint mt">Version ${h(r.version)} · ${r.mode === "wordpress" ? "WordPress-Plugin" : "eigenständige Website"}</p>`;
  if ($("#lmr-s-smtp_secure")) $("#lmr-s-smtp_secure").value = s.smtp_secure || "tls"; if ($("#lmr-s-ppm")) $("#lmr-s-ppm").value = s.paypal_mode || "sandbox";
  $("#lmr-sf").onsubmit = async e => { e.preventDefault(); const btn = $("#lmr-sf button[type=submit]"); busy(btn, true); $("#lmr-serr").textContent = "";
    const d = {}; $$("[data-s]", P).forEach(i => d[i.dataset.s] = i.value); const sp = $("#lmr-s-pass"); if (sp && sp.value) d.smtp_pass = sp.value;
    if ($("#lmr-s-ppm")) { Object.assign(d, { paypal_mode: $("#lmr-s-ppm").value, paypal_hold: $("#lmr-s-pph").value, paypal_client_id: $("#lmr-s-ppc").value.trim(), paypal_enabled: $("#lmr-s-ppe").checked ? "1" : "0" });
      if ($("#lmr-s-pps").value) d.paypal_secret = $("#lmr-s-pps").value; }
    try { await api("admin/settings/save", d); S.cfg = null; await loadCfg(); toast("Einstellungen gespeichert"); if (sp) sp.value = ""; } catch (err) { $("#lmr-serr").textContent = err.message; } busy(btn, false); };
  $("[data-ppt]", P).onclick = async e => { busy(e.target, true); try { const t = await api("admin/paypal/test", {}); toast("PayPal-Verbindung funktioniert – " + t.mode); } catch (err) { toast(err.message, true); } busy(e.target, false); };
  $("[data-mt]", P).onclick = async e => { busy(e.target, true); try { const t = await api("admin/mail/test", {}); toast("Test-Mail an " + t.to + " gesendet (" + t.via + ")"); } catch (err) { toast(err.message, true); } busy(e.target, false); };
  $$("[data-u]", P).forEach(b => b.onclick = () => { const x = u.find(y => y.id === +b.dataset.u) || { id: 0, name: "", email: "", active: 1 };
    const o = dlg(`<h3>${x.id ? "Zugang bearbeiten" : "Neuer Zugang"}</h3><div class="stack"><div class="field"><label for="lmr-un">Name</label><input type="text" id="lmr-un" value="${h(x.name)}"></div>
      <div class="field"><label for="lmr-ue">E-Mail (Anmeldename)</label><input type="email" id="lmr-ue" value="${h(x.email)}"></div>
      <div class="field"><label for="lmr-up">${x.id ? "Neues Passwort (leer = unverändert)" : "Passwort"}</label><input type="password" id="lmr-up" autocomplete="new-password" minlength="10"><span class="hint">mindestens 10 Zeichen</span></div>
      <label class="chk"><input type="checkbox" id="lmr-ua" ${x.active ? "checked" : ""}> <span>Aktiv</span></label></div>
      <div class="row"><button type="button" class="btn ghost" data-x>Abbrechen</button><button type="button" class="btn" data-ok>Speichern</button></div>`);
    $("[data-x]", o).onclick = close; $("[data-ok]", o).onclick = async e => { busy(e.target, true);
      try { await api("admin/user/save", { id: x.id, name: $("#lmr-un", o).value, email: $("#lmr-ue", o).value, password: $("#lmr-up", o).value, active: $("#lmr-ua", o).checked }); close(); toast("Zugang gespeichert"); admSettings(P); }
      catch (err) { busy(e.target, false); toast(err.message, true); } }; });
  const dx = $("[data-demox]", P); if (dx) dx.onclick = () => confirmDlg("Testdaten entfernen?", "Alle Beispielreisen mit ihren Buchungen und die Beispiel-Codes werden gelöscht. Eigene Reisen, Busse, Kategorien, Orte und E-Mail-Texte bleiben erhalten.", "Testdaten entfernen", async () => {
    const x = await api("admin/demo/remove", {}); ADM.trips = null; S.trips = null; toast(`Entfernt: ${x.trips} Reisen, ${x.bookings} Buchungen, ${x.codes} Codes`); admSettings(P); });
}
/* ---------- Start und Navigation ---------- */
async function loadCfg() { if (!S.cfg) S.cfg = await api("public/config"); return S.cfg; }
let lastHash = null;
async function route() {
  const hash = location.hash || "";
  if (hash && !hash.startsWith("#/")) { if (lastHash !== null) return; } // fremde Sprungmarken des Themes ignorieren
  const parts = (hash.startsWith("#/") ? hash.slice(2) : "").split("/").filter(Boolean);
  const prev = lastHash; lastHash = hash;
  try { await loadCfg(); } catch (e) { VIEW.innerHTML = `<div class="empty">${h(e.message)}</div>`; return; }
  ROOT.classList.toggle("is-admin", parts[0] === "admin");
  if (V.pp && parts[0] !== "buchen") ppCancel(); // Seite verlassen → PayPal-Reservierung freigeben
  close();
  if (CFG.wpadmin && parts[0] !== "admin") { const st = String(CFG.start || "bookings").split("/"); await viewAdmin(st[0], st[1]); return; }
  if (parts[0] === "reise" && parts[1]) await viewDetail(+parts[1]);
  else if (parts[0] === "buchen" && parts[1]) await viewBook(+parts[1]);
  else if (parts[0] === "danke") viewDone();
  else if (parts[0] === "zahlung") await viewZahlung();
  else if (parts[0] === "admin") await viewAdmin(parts[1], parts[2]);
  else await viewList();
  if (prev !== null && prev !== hash) toTop();
}
window.addEventListener("hashchange", route);
route();
})();
