<?php
/* Pepe Payá · horas libres para un día (lo usa el formulario de reservas) */
declare(strict_types=1);
define('PUBLICA', dirname(__DIR__));
require PUBLICA . '/../privado/lib/inicio.php';
cabeceras_seguridad(false);

if (!limite_ok('horas|' . huella_ip(), 120, 60)) json_salida(['error' => 'Demasiadas consultas'], 429);
$fecha = linea($_GET['fecha'] ?? '', 10);
$personas = max(1, min(200, (int) ($_GET['personas'] ?? 1)));
if (!fecha_valida($fecha)) json_salida(['horas' => [], 'mensaje' => 'Elige un día.']);
$aj = ajustes_reservas();
$zona = isset(ZONAS[(string) ($_GET['zona'] ?? '')]) ? (string) $_GET['zona'] : '';
// Al cambiar una reserva desde «Mi reserva», su propio sitio no cuenta como ocupado
$excluir = 0;
if (!empty($_GET['r']) && ($yo = reserva_por_ficha((string) $_GET['r']))) $excluir = (int) $yo['id'];
$horas = horas_disponibles($fecha, $personas, $aj, $zona, $excluir);
$mensaje = '';
if (!$horas) $mensaje = 'Ese día no hay reservas online. Prueba otro día o llámanos.';
elseif (!array_filter($horas, fn($h) => $h['libre']) && array_filter($horas, fn($h) => !empty($h['cerrado']))) $mensaje = 'Completo: ese día ya no quedan mesas libres. Prueba otro día o llámanos.';
elseif (!array_filter($horas, fn($h) => $h['libre'])) $mensaje = 'Ese día está completo para ' . $personas . ' personas' . ($zona !== '' ? ' en ' . mb_strtolower(ZONAS[$zona]) . '. Prueba otra zona, otro día' : '. Prueba otro día') . ' o llámanos.';
json_salida(['horas' => $horas, 'mensaje' => $mensaje]);
