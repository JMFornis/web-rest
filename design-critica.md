## Crítica de diseño: Web Pepe Payá (versión 1)

### Impresión general
La estructura funciona y la carta del QR se lee bien, pero el aspecto es de plantilla: degradado genérico en portada, iconos emoji y todo metido en tarjetas iguales. Lo que más puede mejorar es que transmita "vinoteca con producto" con una estética editorial y cálida.

### Usabilidad
| Hallazgo | Severidad | Recomendación |
|---|---|---|
| En el móvil, la cabecera (64 px) y la barra de secciones se comen casi un cuarto de la pantalla en la carta | 🟡 Moderada | Cabecera compacta en las páginas de carta y una sola barra fija |
| No se ve si el local está abierto ahora mismo | 🟡 Moderada | Indicador "Abierto ahora / Abre a las…" calculado con el horario |
| La portada no enseña platos de la carta: hay que entrar para ver qué se come | 🟡 Moderada | Bloque "De nuestra carta" con los platos marcados como recomendados |
| Los huecos de foto a rayas parecen una obra a medias | 🟡 Moderada | Huecos elegantes con monograma mientras no haya fotos |
| Las etiquetas de alérgenos (11 px) cuestan de leer | 🟢 Menor | 12-13 px con estilo de contorno más limpio |

### Jerarquía visual
- **Lo primero que se ve:** el nombre en la portada. Es correcto, pero el fondo no aporta carácter.
- **Recorrido de lectura:** las secciones se repiten con el mismo patrón (título centrado y rejilla de tarjetas), así que todo pesa lo mismo y el ritmo es monótono.
- **Énfasis:** las especialidades y las opiniones compiten de igual a igual. Las opiniones, en columnas estrechas en cursiva, se leen mal.

### Coherencia
| Elemento | Problema | Recomendación |
|---|---|---|
| Iconos | Los emoji cambian según el móvil y abaratan el conjunto | Iconos de línea SVG propios con el mismo trazo |
| Tarjetas | Abusar de cajas con borde | Filetes finos, numeración editorial y menos cajas |
| Color | El dorado se usa a la vez como texto, fondo y botón | El dorado solo para acentos y el burdeos para las acciones |

### Accesibilidad
- **Contraste:** se aprueba después de oscurecer el dorado (revisión con axe sin errores).
- **Zonas táctiles:** los botones están bien. Los enlaces del pie y la barra de secciones rondan el mínimo de 44 px de alto.
- **Legibilidad:** el texto base de 16 px está bien. Las opiniones en cursiva y estrechas se leen peor.

### Lo que funciona
- La carta del QR: navegación por secciones, filtro de alérgenos y precios bien alineados.
- La paleta burdeos y crema encaja con una vinoteca.

### Prioridades
1. **Portada con identidad:** fondo oscuro con sello y monograma, tipografía editorial y una franja con dirección, teléfono y estado de apertura.
2. **Ritmo editorial:** especialidades numeradas, un bloque "De nuestra carta" con guiones de puntos hasta el precio y las sugerencias en formato pizarra.
3. **Carta móvil más limpia:** cabecera compacta, guiones de puntos entre plato y precio y alérgenos más legibles.
