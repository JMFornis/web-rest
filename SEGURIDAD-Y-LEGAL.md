# Revisión de seguridad y normativa · Web Pepe Payá
Fecha: 30/11/2026 · actualizado 01/12/2026 con reservas online y área privada

## Seguridad
| Punto | Estado |
|---|---|
| Superficie de ataque | Web estática: sin base de datos, sin formularios, sin servidor propio ni plugins. No hay nada que "hackear" en el servidor. |
| Acceso al panel | Pages CMS entra con la cuenta de GitHub del propietario. **Activar verificación en dos pasos (2FA)** en GitHub y no compartir la cuenta. Solo quien tenga permiso en el repositorio puede editar. |
| Inyección de código (XSS) | Todo el texto que viene del panel se escapa antes de mostrarse. Los enlaces solo admiten `https://`, `http://`, `tel:` y `mailto:` (bloquea `javascript:`). Las imágenes solo pueden ser de la propia web (`/img/…`) o `https://`. |
| Política de seguridad de contenidos (CSP) | Estricta: solo scripts, estilos y fuentes de la propia web; sin código en línea; marcos solo de OpenStreetMap; formularios y plugins desactivados. Incluida en cada página y en `_headers`. Verificado: con la CSP activa no aparece ningún error. |
| Cabeceras de seguridad (`public/_headers`) | HSTS, `X-Content-Type-Options`, `X-Frame-Options: DENY` / `frame-ancestors 'none'` (anti-clickjacking), `Referrer-Policy`, `Permissions-Policy` (cámara, micro, ubicación… desactivados), `Cross-Origin-Opener-Policy`. Las aplica Cloudflare Pages o Netlify; GitHub Pages no. |
| Recursos de terceros | Ninguno al cargar la página. Tipografías alojadas en la propia web (sin Google Fonts) y librería QR local. El mapa solo se carga si el usuario pulsa «Mostrar mapa». Verificado: 0 peticiones externas al navegar. |
| HTTPS | Obligatorio (HSTS + `upgrade-insecure-requests`). Cloudflare/GitHub dan certificado gratis. |
| Enlaces externos | `rel="noopener noreferrer"` en todos los que abren pestaña nueva. |
| Páginas internas | `/admin/` y `/qr/` con `noindex` y excluidas en `robots.txt`. No contienen datos sensibles. |
| Secretos | El repositorio no contiene contraseñas, claves ni datos personales. `privado/config.php` y `privado/datos/` están en `.gitignore`. |
| Área privada `/gestion/` | Contraseñas con `password_hash` (bcrypt/argon), mínimo 12 caracteres; verificación en dos pasos (TOTP) opcional por usuario; bloqueo tras 5 fallos por usuario / 10 por IP en 15 min; sesión con cookie `__Host-`, `Secure`, `HttpOnly`, `SameSite=Strict`, caduca a las 2 h sin uso y a las 12 h; ID de sesión regenerado al entrar; registro de actividad. |
| CSRF | Todos los formularios y peticiones del panel llevan ficha CSRF y se comprueba el origen. El formulario público va firmado (HMAC) con caducidad. |
| Formulario de reservas | Validación en servidor, campo trampa y tiempo mínimo anti-robots, límite de 4 solicitudes/hora y 10/día por IP (solo se guarda una huella HMAC de la IP), sin duplicados por teléfono/correo y día. |
| Inyección SQL / XSS | Consultas preparadas (PDO). Todo se escapa al mostrarlo. Los correos limpian saltos de línea (sin inyección de cabeceras). |
| Subida de fotos | Solo JPG/PNG/WebP comprobados por contenido; se vuelven a generar con GD (se eliminan metadatos y código oculto); nombre aleatorio; en `img/subidas/` no se ejecuta PHP. |
| Base de datos | SQLite en `privado/datos/`, fuera de `public_html`, con `.htaccess` de denegación por si acaso. Las reservas se borran solas a los 6 meses. |
| Servidor | `public/.htaccess`: HTTPS obligatorio, HSTS, CSP, sin listado de carpetas, archivos ocultos/copias bloqueados. |

## Normativa española
| Norma | Qué exige | Cómo se cumple |
|---|---|---|
| LSSI-CE (Ley 34/2002), art. 10 | Identificar al titular: nombre/razón social, NIF, domicilio, email, datos registrales | Página **Aviso legal**. ⚠️ Faltan los datos del titular: rellenarlos en el panel. |
| RGPD y LOPDGDD | Informar de los tratamientos de datos | Página **Política de privacidad** (responsable, finalidades, bases jurídicas, plazos, derechos, AEPD), con el tratamiento de las reservas online. El formulario incluye la información básica (primera capa) y una casilla de aceptación no marcada, que también cubre los datos de alergias (art. 9.2.a). |
| LSSI-CE art. 22.2 y Guía de cookies AEPD | Consentimiento para cookies no exentas | La parte pública **no usa cookies** → no necesita banner. El área privada usa solo una cookie técnica de sesión (exenta). Página **Política de cookies** que lo explica. El mapa de terceros solo se carga a petición. |
| Reglamento (UE) 1169/2011 y RD 126/2015 (alérgenos) | Información de los 14 alérgenos disponible | Cada plato muestra sus alérgenos, hay filtro por alérgenos y aviso de consultar al personal y de posibles trazas. |
| Ley de consumidores (TRLGDCU) — precios | Precio final con impuestos | «Precios con IVA incluido» en carta y pie. «S/M» explicado. |
| TRLGDCU art. 20 (Directiva Ómnibus, RDL 24/2021) — reseñas | Si se muestran opiniones, informar de si se verifica que proceden de clientes reales | Aviso junto a las opiniones y en el aviso legal: extractos seleccionados de Google/Tripadvisor, no verificados por el local. |
| Normativa de consumo de Galicia | Hojas de reclamaciones a disposición | Mencionado en pie y aviso legal (el cartel físico en el local sigue siendo obligatorio). |
| Ley 17/2011 y publicidad de alcohol | Venta prohibida a menores; consumo responsable | Aviso en la carta de vinos. |
| Accesibilidad (Ley 11/2023 / RD 1112/2018) | Obligatoria para sector público y ciertos servicios; las microempresas están exentas | Se aplica igualmente buena práctica WCAG 2.1 AA: enlace «saltar al contenido», foco visible, contrastes corregidos, textos alternativos, navegación por teclado. Revisión automática axe-core: 0 errores. |
| Propiedad intelectual | No usar fotos ajenas sin permiso | No se han usado fotos de internet. Tipografías con licencia SIL OFL (incluida). |

## Pendiente del propietario
1. Datos legales del titular (NIF, razón social, domicilio, email).
2. Activar 2FA en la cuenta de GitHub.
3. Publicar en Cloudflare Pages con dominio propio para que se apliquen todas las cabeceras.
4. Fotos propias, carta de vinos real y confirmar horario.

*Esta revisión es técnica y no sustituye el asesoramiento de un abogado.*
