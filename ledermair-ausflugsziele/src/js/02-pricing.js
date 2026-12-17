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
