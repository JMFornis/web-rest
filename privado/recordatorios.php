<?php
/*
 * Pepe Payá · envía los correos de recordatorio de las reservas de mañana.
 * Lo ejecuta una tarea programada (cron) de Hostinger cada hora (0 * * * *), por ejemplo:
 *   /usr/bin/php /home/USUARIO/domains/pepepaya.com/privado/recordatorios.php
 * De paso borra las reservas antiguas (RGPD), aunque nadie entre al panel.
 * Si el cron fallara, el panel lo lanza igualmente a partir de la hora fijada.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('PUBLICA', dirname(__DIR__) . '/public_html');
require __DIR__ . '/lib/inicio.php';
purgar_antiguas();
$n = enviar_recordatorios(in_array('--forzar', $argv ?? [], true));
echo date('Y-m-d H:i') . " · recordatorios enviados: $n\n";
