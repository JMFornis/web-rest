<?php
/* Pepe Payá · arranque común de la parte PHP (reservas y panel de gestión).
   Cada página pública define PUBLICA (ruta de public_html) antes de incluir este archivo. */
declare(strict_types=1);

if (!defined('PUBLICA')) { http_response_code(500); exit; }
define('PRIVADA', dirname(__DIR__));
define('DATOS', PRIVADA . '/datos');

// ---------- Errores: nunca se muestran al visitante, se guardan en privado/datos/errores.log ----------
ini_set('display_errors', '0');
ini_set('log_errors', '1');
if (!is_dir(DATOS)) { @mkdir(DATOS, 0700, true); }
ini_set('error_log', DATOS . '/errores.log');
error_reporting(E_ALL);
set_exception_handler(function (Throwable $e) {
    error_log('[pepepaya] ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) http_response_code(500);
    echo 'Se ha producido un error. Inténtalo de nuevo en unos minutos o llámanos por teléfono.';
    exit;
});

// ---------- Configuración ----------
$__cfg = PRIVADA . '/config.php';
if (!is_file($__cfg)) {
    http_response_code(503);
    exit('Falta el archivo privado/config.php. Copia config.ejemplo.php como config.php y rellénalo (ver GUIA-HOSTING.md).');
}
$GLOBALS['CFG'] = require $__cfg;
function cfg(string $clave, $defecto = null) {
    $v = $GLOBALS['CFG'];
    foreach (explode('.', $clave) as $k) { if (!is_array($v) || !array_key_exists($k, $v)) return $defecto; $v = $v[$k]; }
    return $v;
}
date_default_timezone_set((string) cfg('zona_horaria', 'Europe/Madrid'));
mb_internal_encoding('UTF-8');

require __DIR__ . '/util.php';
require __DIR__ . '/bd.php';
require __DIR__ . '/correo.php';
require __DIR__ . '/reservas.php';

// HTTPS obligatorio fuera del modo local
if (!cfg('modo_local') && !es_https() && PHP_SAPI !== 'cli') {
    header('Location: ' . rtrim((string) cfg('url'), '/') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}
if (strlen((string) cfg('secreto')) < 32 && PHP_SAPI !== 'cli') {
    // Sin secreto no se puede firmar nada de forma segura
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Falta la clave 'secreto' (mínimo 32 caracteres) en privado/config.php.\n\n"
       . "Aquí tienes una recién generada al azar (solo se muestra ahora, no se guarda en ningún sitio):\n\n"
       . bin2hex(random_bytes(32)) . "\n\nCópiala entre las comillas de 'secreto' => '...' y guarda el archivo.");
}
