<?php
/*
 * CONFIGURACIÓN DE LA WEB DE PEPE PAYÁ
 * ------------------------------------
 * 1. Copia este archivo como  config.php  (en esta misma carpeta "privado").
 * 2. Rellena los valores marcados con  <<< CAMBIAR.
 * 3. Nunca subas config.php a GitHub ni lo envíes por correo o chat: contiene contraseñas.
 *
 * La carpeta "privado" debe quedar FUERA de public_html (al lado), para que nadie pueda abrirla desde internet.
 */
return [
    // Dirección pública de la web, sin barra final
    'url' => 'https://pepepaya.com',

    // Clave secreta larga y aleatoria (mínimo 32 caracteres). Sirve para firmar formularios y enlaces.
    // Puedes generarla en el propio panel la primera vez (pantalla de instalación te propone una).
    'secreto' => '',   // <<< CAMBIAR

    // Clave de instalación: solo se usa UNA vez para crear el primer usuario del panel /gestion/.
    // Pon una palabra larga que solo sepas tú; después de crear el usuario puedes dejarla vacía.
    'clave_instalacion' => '',   // <<< CAMBIAR

    // Correo que recibe los avisos de reservas nuevas
    'email_reservas' => 'reservas@pepepaya.com',

    // Envío de correos. Recomendado: SMTP con el buzón reservas@ (mejor entrega, firma DKIM).
    // Hostinger: smtp.hostinger.com, puerto 465, 'ssl'.  Raiola/cPanel: mail.pepepaya.com, 465, 'ssl'.
    // Si dejas 'host' vacío se usa la función mail() del hosting (funciona, pero llega peor).
    'smtp' => [
        'host'     => 'smtp.hostinger.com',
        'puerto'   => 465,
        'cifrado'  => 'ssl',            // 'ssl' (puerto 465) o 'tls' (STARTTLS, puerto 587)
        'usuario'  => 'reservas@pepepaya.com',
        'clave'    => '',               // <<< CAMBIAR: contraseña del buzón reservas@
        'remitente'        => 'reservas@pepepaya.com',
        'nombre_remitente' => 'Pepe Payá',
    ],

    // Zona horaria del restaurante
    'zona_horaria' => 'Europe/Madrid',

    // Meses que se guardan las reservas pasadas con los datos del cliente antes de borrarse solas (RGPD: no guardar más de lo necesario).
    // Para los informes se queda solo la cifra (día, hora, personas, estado), sin nombre, teléfono ni correo.
    'meses_conservacion' => 6,

    // Solo para pruebas en tu ordenador: true permite usar http://localhost sin HTTPS. En el hosting, false.
    'modo_local' => false,
];
