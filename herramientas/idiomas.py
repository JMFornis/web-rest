"""Genera las versiones en gallego, inglés, francés, alemán e italiano de las páginas públicas a partir de las de castellano.
Uso (desde la carpeta del proyecto):  python3 herramientas/idiomas.py
Vuelve a ejecutarlo cada vez que cambies el texto fijo de una página en castellano. Los textos fijos traducidos
están en herramientas/idiomas.json; la carta, los vinos y el resto del contenido del panel se traducen solos
(data/traducciones.json, ver privado/lib/traducir.php)."""
import json, os, posixpath, re

RAIZ = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'public')
PAGINAS = ['index.html', 'carta/index.html', 'vinos/index.html', 'local/index.html', 'contacto/index.html']
TRADUCIDAS = {'carta', 'vinos', 'local', 'contacto'}
IDIOMAS = [('es', 'ES', 'Castellano', 'es_ES'), ('gl', 'GL', 'Galego', 'gl_ES'), ('en', 'EN', 'English', 'en_GB'), ('fr', 'FR', 'Français', 'fr_FR'), ('de', 'DE', 'Deutsch', 'de_DE'), ('it', 'IT', 'Italiano', 'it_IT')]
DOMINIO = 'https://pepepaya.com/'
DIC = json.load(open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'idiomas.json'), encoding='utf-8'))

def tr(t, l):
    return DIC.get(t, {}).get(l, t)

def carpeta(p):  # 'carta/index.html' -> 'carta/'
    return p[:-len('index.html')]

def enlace(desde_lang, desde_pag, a_lang, a_pag):
    profundidad = (0 if desde_lang == 'es' else 1) + carpeta(desde_pag).count('/')
    destino = ('' if a_lang == 'es' else a_lang + '/') + carpeta(a_pag)
    return ('../' * profundidad + destino) or './'

def bloque_cabeza(lang, pag):
    lineas = ['<link rel="alternate" hreflang="%s" href="%s%s">' % (c, DOMINIO, ('' if c == 'es' else c + '/') + carpeta(pag)) for c, *_ in IDIOMAS]
    lineas.append('<link rel="alternate" hreflang="x-default" href="%s%s">' % (DOMINIO, carpeta(pag)))
    return '<!--idiomas-->' + '\n'.join(lineas) + '<!--/idiomas-->\n'

def selector(lang, pag):
    items = []
    for c, corto, nombre, _ in IDIOMAS:
        actual = ' aria-current="true"' if c == lang else ''
        items.append('<a href="%s" hreflang="%s" lang="%s" data-idioma="%s"%s title="%s">%s</a>' % (enlace(lang, pag, c, pag), c, c, c, actual, nombre, corto))
    etiqueta = {'es': 'Idioma', 'gl': 'Idioma', 'en': 'Language', 'fr': 'Langue', 'de': 'Sprache', 'it': 'Lingua'}[lang]
    return '<!--idiomas--><div class="idiomas" role="group" aria-label="%s">%s</div><!--/idiomas-->' % (etiqueta, ''.join(items))

def limpiar(s):
    return re.sub(r'<!--idiomas-->.*?<!--/idiomas-->\n?[ \t]*', '', s, flags=re.S)

def poner_bloques(s, lang, pag):
    s = limpiar(s)
    s = s.replace('</head>', bloque_cabeza(lang, pag) + '</head>', 1)
    s = s.replace('<button class="btn-menu"', selector(lang, pag) + '\n    <button class="btn-menu"', 1)
    return s

ATR = re.compile(r'\b(aria-label|content|alt|title|placeholder)="([^"]*)"')
RUTA = re.compile(r'\b(href|src)="([^"]*)"')

def traducir_html(s, lang, pag):
    d = carpeta(pag)
    def ruta(m):
        v = m.group(2)
        if not v or re.match(r'^(https?:|#|/|mailto:|tel:|data:)', v):
            return m.group(0)
        destino = posixpath.normpath(d + v)
        seg = destino.split('/')[0]
        es_pagina = destino == '.' or (seg in TRADUCIDAS and ('.' not in destino.split('/')[-1]))
        return '%s="%s"' % (m.group(1), v if es_pagina else '../' + v)
    partes, dentro_script = [], False
    for tok in re.split(r'(<[^>]+>)', s):
        if tok.startswith('<'):
            low = tok.lower()
            if low.startswith('<script'): dentro_script = True
            if low.startswith('</script'): dentro_script = False
            if 'data-idioma=' not in tok:
                tok = RUTA.sub(ruta, tok)
                tok = ATR.sub(lambda m: '%s="%s"' % (m.group(1), tr(m.group(2), lang)), tok)
            if low.startswith('<meta property="og:image"'):
                tok = re.sub(r'content="(?!https?:)([^"]*)"', r'content="../\1"', tok)
        elif not dentro_script and tok.strip():
            t = tok.strip()
            tok = tok.replace(t, tr(t, lang))
        partes.append(tok)
    s = ''.join(partes)
    s = re.sub(r'<html lang="es"', '<html lang="%s"' % lang, s, count=1)
    s = re.sub(r'data-raiz="([^"]*)"', lambda m: 'data-raiz="../%s"' % m.group(1), s, count=1)
    loc = dict((c, l) for c, _, _, l in IDIOMAS)[lang]
    s = s.replace('content="es_ES"', 'content="%s"' % loc)
    return s

for pag in PAGINAS:
    origen = os.path.join(RAIZ, pag)
    es = limpiar(open(origen, encoding='utf-8').read())
    open(origen, 'w', encoding='utf-8').write(poner_bloques(es, 'es', pag))
    for lang, *_ in IDIOMAS[1:]:
        destino = os.path.join(RAIZ, lang, pag)
        os.makedirs(os.path.dirname(destino), exist_ok=True)
        html = poner_bloques(traducir_html(es, lang, pag), lang, pag)
        open(destino, 'w', encoding='utf-8').write(html)
print('Páginas generadas:', ', '.join(l + '/' for l, *_ in IDIOMAS[1:]))
