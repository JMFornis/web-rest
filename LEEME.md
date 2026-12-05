# Web de Pepe Payá · Vinoteca Restaurante

Web en HTML + CSS + un poco de JavaScript, con una pequeña parte en PHP para las **reservas online** y el **área privada `/gestion/`**.
La web está en la carpeta `public/`; la configuración y la base de datos de reservas, en `privado/` (fuera de la zona pública).

> **Para ponerla en pepepaya.com con reservas y correos, sigue [GUIA-HOSTING.md](GUIA-HOSTING.md).**
 Todo el contenido editable vive en `public/data/` en archivos `.json`, que el propietario
cambia desde un **panel con formularios** (Pages CMS). No hace falta saber programar.

## Por qué esta forma de hacerla
- **Coste: 0 €/mes.** Se aloja gratis (GitHub Pages, Cloudflare Pages o Netlify). Solo se paga el dominio (≈10-15 €/año).
- **Sin mantenimiento.** No hay WordPress, plugins ni actualizaciones de seguridad. No se "cae".
- **Muy rápida en el móvil**, que es donde se abre la carta desde el QR.
- **Edición fácil**: el panel muestra formularios (plato, precio, alérgenos, "agotado", "recomendado"…). Al guardar, la web se actualiza sola en 1-2 minutos.

## Páginas
| Dirección | Qué es |
|---|---|
| `/` | Inicio: portada, promociones, sugerencias del día, especialidades, galería, opiniones, horario y mapa |
| `/carta/` | Carta de comida (la del **QR de comida**). Con sugerencias, promociones y filtro de alérgenos |
| `/vinos/` | Carta de vinos (la del **QR de vinos**) |
| `/local/` | Fotos del local |
| `/contacto/` | Dirección, horario, teléfono, mapa |
| `/qr/` | Genera e imprime los dos QR (PNG/SVG y tarjetas para las mesas) |
| `/reservas/` | Formulario de reservas online (necesita el hosting con PHP) |
| `/gestion/` | Área privada: reservas, carta, vinos, sugerencias, promociones, fotos, ajustes y usuarios |
| `/admin/` | Acceso directo a la gestión |
| `/aviso-legal/`, `/privacidad/`, `/cookies/` | Textos legales (LSSI-CE, RGPD, cookies) |

Las direcciones `/carta/` y `/vinos/` **no cambian nunca**: los QR se imprimen una vez y siempre muestran la carta actualizada.

## Ver la web en tu ordenador
Doble clic en `ver-en-local.bat` (necesita Python). Se abre en http://localhost:8000.
(Abrir `index.html` directamente con doble clic no carga la carta, porque el navegador bloquea la lectura de los `.json`.)

## Publicarla
- **Vista previa (GitHub Pages):** el repositorio incluye `.github/workflows/pages.yml`, que publica `public/` automáticamente en cada cambio.
- **Versión definitiva (recomendado): Cloudflare Pages**, gratis. *Workers & Pages → Create → Pages → Connect to Git* → elegir el repositorio → *Build output directory*: `public` (sin comando de build). Cloudflare aplica las cabeceras de seguridad de `public/_headers` (GitHub Pages no las admite; allí solo actúa la política CSP incluida en cada página).
- Comprar el dominio (DonDominio, Arsys, Cloudflare…) y añadirlo en Cloudflare Pages → *Custom domains*.
- Entrar en `https://tudominio/qr/` y descargar o imprimir los dos QR.

## Editar la carta, vinos, sugerencias y promociones
**En el hosting (pepepaya.com):** entrar en `https://pepepaya.com/gestion/` → *Carta y web*. Lo que se guarda aparece al momento en la web y en los QR.

**Mientras siga solo en GitHub Pages (vista previa):**
1. Ir a **https://app.pagescms.org** (o a `tudominio/admin/`) y entrar con la cuenta de GitHub.
2. Elegir el proyecto. En el menú aparecen: ⭐ Sugerencias del día · 🎉 Promociones · 🍽️ Carta · 🍷 Vinos · 📷 Fotos · ℹ️ Datos del local.
3. Cambiar lo que se quiera y pulsar **Guardar**. En 1-2 minutos está en la web y en los QR.

Trucos:
- Plato agotado → desmarcar "Disponible" (sale tachado).
- Promoción con fecha "Hasta" → desaparece sola al pasar ese día.
- "Aviso temporal" en Datos del local → banda amarilla (vacaciones, cierre, evento).
- Si tenéis reservas online (TheFork, etc.), poner el enlace y el botón de portada pasa a "Reservar mesa".

## Pendiente de revisar por el propietario
- **Datos legales (obligatorio por la LSSI-CE):** titular, NIF, domicilio social, email y, si es sociedad, Registro Mercantil. Se rellenan en el panel → ℹ️ Datos del local (campos «LEGAL»). Mientras falten, el aviso legal y la privacidad muestran huecos en amarillo.
- **Fotos**: la galería tiene huecos "foto pendiente". Subid fotos propias desde el panel (📷). No se han usado fotos de internet porque son de clientes/terceros y tienen derechos.
- **Carta de vinos**: el PDF no incluía vinos; hay una selección de ejemplo (Albariño, Godello, Mencía…) con precio "Consultar". Hay que sustituirla por la real.
- **Sugerencias del día**: hay dos de ejemplo (chipirones y aguja, platos que citan los clientes en sus reseñas).
- **Horario**: tomado de Google/Wanderlog; confirmadlo.
- **Email, Instagram, Facebook**: no se encontraron; añadidlos en Datos del local.
- Opiniones: frases reales de Google y Tripadvisor (vía GastroRanking).

## Estructura
```
public/      ← la web (index.html, carta/, vinos/, local/, contacto/, qr/, admin/, aviso-legal/, privacidad/, cookies/, 404.html, _headers, robots.txt)
public/data/ ← contenido editable (carta.json, vinos.json, sugerencias.json, promociones.json, galeria.json, local.json)
public/img/  ← fotos (las que se suben desde el panel van aquí)
public/assets/ ← estilos y JavaScript
public/reservas/, public/gestion/, public/api/ ← reservas y área privada (PHP)
privado/     ← configuración (config.php), código PHP común y base de datos SQLite. Va FUERA de public_html
.pages.yml   ← configuración de Pages CMS (solo para la vista previa en GitHub)
```

Ver también `SEGURIDAD-Y-LEGAL.md` (revisión de seguridad y normativa).

## Idiomas (castellano, gallego, inglés y francés)

- Las páginas en `public/gl/`, `public/en/` y `public/fr/` se generan con `python3 herramientas/idiomas.py` a partir de las de castellano. Si cambias un texto fijo de una página en castellano, añade su traducción en `herramientas/idiomas.json` y vuelve a ejecutar el script.
- La carta, los vinos, las sugerencias, las promociones y los datos del local se traducen solos al guardar en el panel (DeepL, `privado/lib/traducir.php`). La clave de DeepL se pone en el panel › Idiomas y se guarda en la base de datos privada.
- Las traducciones están en `public/data/traducciones.json`. Igual que el resto de `data/*.json`, **no se sobrescribe al actualizar la web**: el del servidor tiene las correcciones del propietario.
