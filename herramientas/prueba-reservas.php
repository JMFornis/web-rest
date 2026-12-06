<?php
/* Prueba de la lógica de mesas y recordatorios. Ejecutar:  php herramientas/prueba-reservas.php
   Usa una base de datos temporal (no toca la real) y no envía correos. */
declare(strict_types=1);
$tmp = sys_get_temp_dir() . '/pepepaya-prueba-' . bin2hex(random_bytes(4));
mkdir($tmp . '/data', 0700, true);
define('PUBLICA', $tmp);
define('PRIVADA', $tmp);
define('DATOS', $tmp . '/datos');
$GLOBALS['CFG'] = ['secreto' => str_repeat('x', 32), 'url' => 'https://pepepaya.com'];
function cfg(string $k, $def = null) { return $GLOBALS['CFG'][$k] ?? $def; }
date_default_timezone_set('Europe/Madrid');
$enviados = []; $fallar = false;
function enviar_correo(string $para, string $asunto, string $cuerpo, string $resp = ''): bool { global $enviados, $fallar; if ($fallar) return false; $enviados[] = $para; return true; }
$lib = dirname(__DIR__) . '/privado/lib';
require "$lib/util.php"; require "$lib/bd.php"; require "$lib/reservas.php";

$fallos = 0;
function ok(bool $c, string $que): void { global $fallos; echo ($c ? '  ok  ' : '  MAL ') . "$que\n"; if (!$c) $fallos++; }

// Mesas: 1 mesa de 4 y 2 de 2 en sala baja; barra de 3 taburetes
guardar_ajuste('reservas', ['mesas' => [['zona' => 'baja', 'mesas' => 1, 'plazas' => 4], ['zona' => 'baja', 'mesas' => 2, 'plazas' => 2], ['zona' => 'barra', 'mesas' => 1, 'plazas' => 3]]]);
$aj = ajustes_reservas();
$f = date('Y-m-d', strtotime('+3 days'));
$res = fn(int $p, string $z, string $h = '21:00') => crear_reserva(['fecha' => $f, 'hora' => $h, 'personas' => $p, 'nombre' => 'P', 'telefono' => '600000000', 'email' => 'a@b.es', 'comentarios' => '', 'zona' => $z]);

ok(zona_para($f, '21:00', 4, 'baja', $aj) === 'baja', 'cabe un grupo de 4 en la mesa de 4');
ok(zona_para($f, '21:00', 8, 'baja', $aj) === 'baja', 'cabe un grupo de 8 juntando todas las mesas');
ok(zona_para($f, '21:00', 9, 'baja', $aj) === null, 'un grupo de 9 no cabe');
$res(4, 'baja');
ok(zona_para($f, '21:00', 4, 'baja', $aj) === 'baja', 'con la de 4 ocupada, otro de 4 cabe juntando las de 2');
$res(4, 'baja');
ok(zona_para($f, '21:00', 1, 'baja', $aj) === null, 'sala baja completa');
ok(zona_para($f, '21:00', 2, '', $aj) === 'barra', '«me da igual» manda a la barra si la sala está llena');
ok(zona_para($f, '23:30', 4, 'baja', $aj) === 'baja', 'a una hora que no se solapa vuelve a haber sitio');
$res(3, 'barra');
ok(zona_para($f, '21:00', 1, 'barra', $aj) === null, 'barra completa por taburetes');

// Recordatorios: se envían una sola vez, también a las confirmadas tarde, y se reintentan si falla el correo.
// Sin forzar, como el cron (desde las 0 h para poder probarlo a cualquier hora; de 22 a 24 h el envío para y se salta).
$aj['hora_recordatorio'] = 0; guardar_ajuste('reservas', $aj);
if ((int) date('G') >= 22) { echo "  (recordatorios sin probar: de 22 a 24 h no se envían)\n"; exit($fallos ? 1 : 0); }
$manana = date('Y-m-d', strtotime('+1 day'));
$r1 = crear_reserva(['fecha' => $manana, 'hora' => '14:00', 'personas' => 2, 'nombre' => 'A', 'telefono' => '600000000', 'email' => 'uno@b.es', 'comentarios' => '', 'zona' => ''], 'web', 'confirmada');
ok(enviar_recordatorios() === 1, 'primer recordatorio enviado');
ok(enviar_recordatorios() === 0, 'no se repite en la siguiente pasada');
crear_reserva(['fecha' => $manana, 'hora' => '21:00', 'personas' => 2, 'nombre' => 'B', 'telefono' => '600000001', 'email' => 'dos@b.es', 'comentarios' => '', 'zona' => ''], 'web', 'confirmada');
$fallar = true;
ok(enviar_recordatorios() === 0, 'la confirmada más tarde no sale si el correo falla…');
$fallar = false;
ok(enviar_recordatorios() === 1 && end($enviados) === 'dos@b.es', '…y sale en la pasada siguiente');
ok(count($enviados) === 2, 'en total, un correo por reserva');

array_map('unlink', glob("$tmp/datos/*") ?: []);
echo $fallos ? "\n$fallos prueba(s) fallida(s)\n" : "\nTodo bien\n";
exit($fallos ? 1 : 0);
