#!/usr/bin/env python3
"""Schreibt src/app.css für WordPress um: alle Regeln gelten nur innerhalb von #lma-app.

- :root / html / body           -> #lma-app
- main                          -> #lma-app #app
- alle anderen Selektoren       -> #lma-app <Selektor>
- rem-Angaben                   -> calc(x * var(--lma-rem))  (unabhängig von der Schriftgröße des Themes)
- davor ein Reset (all: revert), damit Theme-Styles (Buttons, Überschriften, Eingabefelder …) nicht durchschlagen.
Aufruf: python3 tools/scope_css.py src/app.css assets/app.css
"""
import re
import sys

ROOT = "#lma-app"

RESET = f"""/* Ausflugsziele & Firmen-Incentives – WordPress-Plugin. Automatisch erzeugt aus src/app.css (tools/scope_css.py). */
/* Reset: Theme-Styles innerhalb der App auf Browser-Standard zurücksetzen (SVG und Leaflet-Karte ausgenommen) */
{ROOT},{ROOT} :where(*:not(svg, svg *, .leaflet-container, .leaflet-container *)){{all:revert}}
{ROOT}{{display:block;--lma-rem:16px;font-size:16px;text-align:left}}
{ROOT} [hidden]{{display:none!important}}
{ROOT} header.top.nologo{{justify-content:flex-end}}
"""


def scope_selector(sel: str) -> str:
    sel = sel.strip()
    if not sel:
        return sel
    m = re.match(r'^(:root|html|body)((?:[:\[].*)?)$', sel)
    if m:
        return ROOT + m.group(2)
    m = re.match(r'^(:root|html|body)\s+(.*)$', sel)
    if m:
        return ROOT + ' ' + m.group(2)
    if sel == 'main':
        return f'{ROOT} #app'
    if re.match(r'^main\b', sel):
        return f'{ROOT} #app' + sel[4:]
    return f'{ROOT} {sel}'


def split_top(s: str, ch: str):
    """an Kommas auf oberster Ebene trennen (nicht in Klammern/Strings)"""
    out, depth, cur, q = [], 0, '', None
    for c in s:
        if q:
            cur += c
            if c == q:
                q = None
            continue
        if c in '"\'':
            q = c
        elif c in '([':
            depth += 1
        elif c in ')]':
            depth -= 1
        if c == ch and depth == 0:
            out.append(cur)
            cur = ''
        else:
            cur += c
    out.append(cur)
    return out


def rem_to_calc(body: str) -> str:
    return re.sub(r'(?<![\w.-])(-?\d*\.?\d+)rem\b', lambda m: f'calc({m.group(1)} * var(--lma-rem))', body)


def process(css: str) -> str:
    css = re.sub(r'/\*.*?\*/', '', css, flags=re.S)

    def walk(text):
        res = []
        k, m = 0, len(text)
        while k < m:
            br = text.find('{', k)
            if br < 0:
                break
            prelude = text[k:br].strip()
            depth, j, q = 1, br + 1, None
            while j < m:
                c = text[j]
                if q:
                    if c == q:
                        q = None
                elif c in '"\'':
                    q = c
                elif c == '{':
                    depth += 1
                elif c == '}':
                    depth -= 1
                    if depth == 0:
                        break
                j += 1
            inner = text[br + 1:j]
            k = j + 1
            if prelude.startswith(('@font-face', '@keyframes', '@-webkit-keyframes')):
                res.append(f'{prelude}{{{inner}}}')
            elif prelude.startswith(('@media', '@supports', '@container')):
                res.append(f'{prelude}{{{walk(inner)}}}')
            elif prelude.startswith('@'):
                res.append(f'{prelude}{{{inner}}}')
            else:
                sels = ','.join(scope_selector(s) for s in split_top(prelude, ','))
                res.append(f'{sels}{{{rem_to_calc(inner)}}}')
        return '\n'.join(res)

    return walk(css)


if __name__ == '__main__':
    src, dst = sys.argv[1], sys.argv[2]
    css = open(src, encoding='utf-8').read()
    open(dst, 'w', encoding='utf-8').write(RESET + process(css) + '\n')
    print(f'{dst} erstellt')
