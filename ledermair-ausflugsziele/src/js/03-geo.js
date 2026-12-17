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
