<?php
/*
 * Pepe Payá · envía los correos de recordatorio de las reservas de mañana.
 * Lo ejecuta una tarea programada (cron) de Hostinger una vez al día, por ejemplo:
 *   /usr/bin/php /home/USUARIO/domains/pepepaya.com/privado/recordatorios.php
 * Si el cron fallara, el panel y el formulario de reservas lo lanzan igualmente a partir de la hora fijada.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('PUBLICA', dirname(__DIR__) . '/public_html');
require __DIR__ . '/lib/inicio.php';
$n = enviar_recordatorios(in_array('--forzar', $argv ?? [], true));
echo date('Y-m-d H:i') . " · recordatorios enviados: $n\n";
