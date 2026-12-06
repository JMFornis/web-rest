# Guía: poner la web en pepepaya.com con reservas y correos

Tiempo estimado: 1–2 horas la primera vez. Todo lo que implica **pagar, crear cuentas o escribir contraseñas lo haces tú**.
Nunca pegues una contraseña en un chat ni la mandes por correo: guárdalas en un gestor de contraseñas (Bitwarden es gratis, o el de Google/Apple).

---

## 0. Qué hosting contratar

La web necesita un **hosting compartido con PHP 8** (cualquier plan normal lo tiene). No hace falta MySQL: las reservas se guardan en un archivo de base de datos SQLite.

| | Hostinger · plan Premium o Business | Raiola Networks | Dinahosting |
|---|---|---|---|
| Por qué | El mejor calidad/precio. Dominio .com gratis el 1.er año, SSL gratis, buzones de correo incluidos, panel muy sencillo (hPanel) | Empresa española, soporte 24/7 en español muy bueno, servidores en España | Empresa de **Santiago de Compostela**, soporte en español y gallego |
| Precio orientativo | ~3–4 €/mes contratando 2–4 años; la renovación sube (~8–12 €/mes) | ~6–12 €/mes + dominio (~12 €/año) | Similar a Raiola |
| Panel | hPanel | cPanel | Panel propio |

**Recomendación: Hostinger "Premium Web Hosting"** (o "Business" si quieres copias de seguridad diarias automáticas). Antes de pagar, mira el **precio final con IVA y el precio de renovación**, y cuántos buzones de correo incluye y durante cuánto tiempo.
Si prefieres pagar algo más por tener soporte telefónico en español y servidores en España, Raiola o Dinahosting también van perfectos: la web funciona igual en los tres.

> Esta guía usa los nombres de menú de Hostinger. En cPanel (Raiola) los apartados se llaman casi igual: *Administrador de archivos*, *Cuentas de correo*, *Zone Editor*, *SSL/TLS*, *Email Deliverability*.

---

## 1. Contratar hosting y dominio

1. Contrata el plan y, durante la compra, registra el dominio **pepepaya.com** (si está libre).
2. Crea la cuenta del hosting con **tu correo personal** (por ejemplo tu Gmail), **no** con un correo @pepepaya.com: si algún día el hosting falla, tienes que poder recibir el correo para recuperar la cuenta.
3. Activa la **verificación en dos pasos (2FA)** de la cuenta del hosting: *Perfil → Seguridad → Autenticación de dos factores*. Es lo más importante de toda la guía.
4. En el dominio, comprueba que estén activados el **bloqueo de transferencia** y la **privacidad WHOIS** (suelen venir activados), y la **renovación automática**.

## 2. Crear el sitio y el certificado SSL

1. *Sitios web → Añadir sitio web* → elige **pepepaya.com** → *Sitio vacío / Subir mi web* (no instales WordPress).
2. *Seguridad → SSL*: comprueba que el certificado gratuito está **Activo** (puede tardar hasta unas horas tras comprar el dominio). La propia web ya obliga a usar `https://`.
3. *Avanzado → Configuración de PHP*: elige **PHP 8.2 o 8.3**. Deja marcadas las extensiones que vienen por defecto (`pdo_sqlite`, `gd`, `fileinfo`, `openssl`, `mbstring`).

## 3. Crear los correos

*Correos electrónicos → pepepaya.com → Crear cuenta de correo*. Crea estos cuatro, cada uno con una contraseña distinta y larga, guardada en tu gestor:

| Buzón | Para qué |
|---|---|
| **reservas@pepepaya.com** | Recibe los avisos de reservas y **envía** los correos de confirmación a los clientes |
| **info@pepepaya.com** | Contacto general (es el que se pone en la web) |
| **facturacion@pepepaya.com** | Facturas de proveedores y clientes |
| **admin@pepepaya.com** | Cuentas técnicas: avisos del hosting, Google Business, redes sociales… |

Para leerlos: webmail del hosting, o añádelos al móvil/Outlook/Gmail con los datos que muestra el panel (IMAP puerto 993 SSL, SMTP puerto 465 SSL).
Truco: puedes crear `privacidad@` o `hola@` como **reenvíos** a info@ sin pagar buzones extra.

## 4. Que los correos no lleguen a spam: SPF, DKIM y DMARC

Son tres registros DNS que demuestran que los correos salen de verdad de pepepaya.com.

1. *Correos electrónicos → Configuración / Estado de DNS*: si el dominio usa los servidores DNS de Hostinger, **SPF y DKIM se crean solos**; comprueba que aparecen en verde. Si no, pulsa *Configurar automáticamente*.
   - (cPanel/Raiola: *Email Deliverability* → *Reparar* en SPF y DKIM.)
2. Añade **DMARC** a mano en *Dominios → DNS / Nameservers → Añadir registro*:
   - Tipo `TXT` · Nombre `_dmarc` · Valor: `v=DMARC1; p=none; rua=mailto:admin@pepepaya.com; adkim=s; aspf=s`
3. Pasadas 3–4 semanas sin problemas, cambia `p=none` por `p=quarantine` (los correos falsos que se hagan pasar por vosotros irán a spam).
4. Comprobación: envía un correo desde reservas@ a la dirección que te da **https://www.mail-tester.com** y busca una nota de 9/10 o más.

## 5. Subir la web

La web tiene dos carpetas en el repositorio:
- `public/` → lo que se ve en internet. Va **dentro** de `public_html`.
- `privado/` → configuración, base de datos de reservas y código interno. Va **al lado** de `public_html`, nunca dentro.

```
domains/pepepaya.com/
├── public_html/      ← aquí va el CONTENIDO de la carpeta public/ (index.html, carta/, reservas/, gestion/, .htaccess…)
└── privado/          ← aquí va la carpeta privado/ (config.ejemplo.php, lib/, datos/)
```
(En cPanel es `/home/tuusuario/public_html` y `/home/tuusuario/privado`.)

1. En GitHub: botón verde **Code → Download ZIP** del repositorio y descomprímelo en tu ordenador.
2. Hostinger: *Archivos → Administrador de archivos*. Entra en `public_html`, borra el `default.php` que trae y **sube todo el contenido de `public/`** (arrastrar y soltar, o sube un .zip y usa *Extraer*). Asegúrate de que se sube también el archivo `.htaccess` (los archivos que empiezan por punto a veces están ocultos: activa *Mostrar archivos ocultos*).
3. Sube a su lado (un nivel por encima de `public_html`) la carpeta **`privado`** completa.

## 6. Configurar (`privado/config.php`)

1. En el Administrador de archivos, dentro de `privado`, **copia** `config.ejemplo.php` y llama a la copia **`config.php`**. Ábrela con el editor del panel.
2. Abre en el navegador `https://pepepaya.com/reservas/`: como aún falta la clave secreta, la página te **muestra una generada al azar**. Cópiala dentro de `'secreto' => '…'`.
3. `'clave_instalacion'`: inventa una frase larga (solo la usarás una vez en el paso 7).
4. En `'smtp'`, pon en `'clave'` la contraseña del buzón **reservas@** (la escribes tú directamente en el archivo).
   Hostinger: `smtp.hostinger.com`, puerto `465`, `'ssl'`. Raiola/cPanel: `mail.pepepaya.com`, `465`, `'ssl'`.
5. Guarda. Si la URL final es con `www`, cambia también `'url'` (por defecto se usa sin `www` y la web redirige `www` → sin `www`).

## 7. Crear tu usuario del panel y activar 2FA

1. Abre **https://pepepaya.com/gestion/**. Como es la primera vez, sale *Crear el primer usuario*: escribe la clave de instalación, tu usuario y una contraseña de 12 caracteres o más (mejor una frase).
2. Te lleva a **Mi cuenta**: activa la **verificación en dos pasos** escaneando el QR con Google Authenticator, Microsoft Authenticator o 2FAS.
3. Vuelve a `config.php` y deja `'clave_instalacion' => ''` vacía.
4. Si alguien más gestiona reservas, créale **su propio usuario** en *Usuarios* (pie del panel). Así queda registrado quién confirma cada reserva.

## 8. Probar

1. *Ajustes → Enviar un correo de prueba* → debe llegar a reservas@.
2. Revisa en *Ajustes* las **horas reservables** de cada día, el máximo de personas, el aforo y los días cerrados.
3. Haz una reserva de prueba desde el móvil en `https://pepepaya.com/reservas/` con tu correo personal → te llega "solicitud recibida" y a reservas@ el aviso → en el panel pulsa **Confirmar** → te llega "reserva confirmada". Bórrala después.
4. *Carta y web → Datos del local*: rellena los **datos LEGAL** (titular, NIF, domicilio, correo) y cambia el email a info@pepepaya.com.
5. *Carta y web → Diseño*: logo propio, tipo de letra y colores de toda la web. Si un color dejaría textos sin leerse, el panel avisa y no lo guarda; *Versiones anteriores* deshace cualquier cambio.
6. Entra en `https://pepepaya.com/qr/`, descarga los QR nuevos de la carta y los vinos e imprímelos.

## 9. Copias de seguridad

- **Automáticas del hosting**: Hostinger Premium hace copia semanal; Business, diaria. Compruébalo en *Archivos → Copias de seguridad*.
- **Tuyas, una vez al mes** (o antes de tocar algo): descarga con el Administrador de archivos
  - `privado/datos/pepepaya.sqlite` (las reservas y usuarios)
  - `public_html/data/` (carta, vinos, sugerencias, diseño…) y `public_html/img/subidas/` (fotos subidas)
- Además, cada vez que guardas un apartado de la carta, el panel guarda la versión anterior: *Carta y web → (apartado) → Versiones anteriores*.

## 10. Lista de seguridad

- [ ] 2FA en la cuenta del hosting, en el registrador del dominio, en GitHub y en el panel `/gestion/`.
- [ ] Contraseñas distintas y largas en un gestor de contraseñas. Nada de contraseñas compartidas ni apuntadas en papel en la barra.
- [ ] `privado/` está **fuera** de `public_html` (comprueba que `https://pepepaya.com/privado/config.php` da error 404).
- [ ] `clave_instalacion` vacía después de crear el usuario.
- [ ] PHP en una versión con soporte (8.2 o superior). Revísalo una vez al año.
- [ ] Sin cuentas FTP que no uséis. Si hace falta FTP, usa SFTP.
- [ ] De vez en cuando mira *Actividad* en el pie del panel (entradas, intentos fallidos, cambios).
- [ ] Al dar de baja a un empleado, borra su usuario del panel y cambia las contraseñas de los buzones que usaba.

## 11. Actualizar la web en el futuro

Desde que la web está en el hosting, **el contenido se edita en `/gestion/`**, no en Pages CMS.
Si en el futuro se cambia el diseño o el código y hay que volver a subir archivos, **no sobrescribas** en el servidor:
`public_html/data/`, `public_html/img/subidas/`, `privado/config.php` ni `privado/datos/` (ahí está lo que el restaurante ha ido cambiando y las reservas).

---

### Qué hace cada parte

| Dirección | Qué es |
|---|---|
| `/reservas/` | Formulario público de reservas (día, hora libre, personas, datos y consentimiento RGPD) |
| `/reservas/cancelar.php` | Enlace que recibe el cliente para anular su reserva |
| `/gestion/` | Área privada: reservas (confirmar, rechazar, anular, apuntar las del teléfono), carta y web, ajustes, usuarios, actividad |
| `/api/horas.php` | Lo usa el formulario para mostrar solo las horas libres |
