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
