<?php
/* Calendario de reservas confirmadas en formato iCal, para suscribirse desde Google Calendar u otro.
   Solo lectura; se entra con el enlace secreto de Ajustes > Calendario (sin sesión, porque lo pide Google). */
declare(strict_types=1);
define('PUBLICA', dirname(__DIR__));
require PUBLICA . '/../privado/lib/inicio.php';

$token = (string) ajuste('ical_token', '');
if ($token === '' || !hash_equals($token, (string) ($_GET['t'] ?? ''))) {
    http_response_code(404);
    exit('No encontrado');
}

/** Texto escapado y doblado a 75 bytes por línea, como pide el formato iCal */
function ics(string $campo, string $valor): string {
    $l = $campo . ':' . str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $valor);
    $out = '';
    while (strlen($l) > 75) { $t = mb_strcut($l, 0, 75); $out .= $t . "\r\n "; $l = substr($l, strlen($t)); }
    return $out . $l . "\r\n";
}

$aj = ajustes_reservas();
$base = rtrim((string) cfg('url'), '/');
$host = parse_url($base, PHP_URL_HOST) ?: 'localhost';
$q = bd()->prepare("SELECT * FROM reservas WHERE estado = 'confirmada' AND fecha >= ? ORDER BY fecha, hora");
$q->execute([date('Y-m-d', strtotime('-60 days'))]);

header('Content-Type: text/calendar; charset=utf-8');
header('Cache-Control: no-store');
echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Pepe Payá//Reservas//ES\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\n";
echo ics('X-WR-CALNAME', 'Reservas · Pepe Payá'), "X-WR-TIMEZONE:" . date_default_timezone_get() . "\r\nREFRESH-INTERVAL;VALUE=DURATION:PT1H\r\nX-PUBLISHED-TTL:PT1H\r\n";
foreach ($q->fetchAll() as $r) {
    $ini = strtotime($r['fecha'] . ' ' . $r['hora']);
    if ($ini === false) continue;
    $desc = 'Teléfono: ' . $r['telefono']
          . ($r['zona'] !== '' ? "\nMesa: " . (ZONAS[$r['zona']] ?? $r['zona']) : '')
          . ($r['comentarios'] !== '' ? "\nComentarios: " . $r['comentarios'] : '')
          . "\nVer en el panel: $base/gestion/?p=reserva&id=" . $r['id'];
    echo "BEGIN:VEVENT\r\n",
         ics('UID', $r['ficha'] . '@' . $host),
         'DTSTAMP:' . gmdate('Ymd\THis\Z', strtotime($r['actualizada']) ?: time()) . "\r\n",
         'DTSTART:' . gmdate('Ymd\THis\Z', $ini) . "\r\n",
         'DTEND:' . gmdate('Ymd\THis\Z', $ini + 60 * (int) $aj['duracion']) . "\r\n",
         ics('SUMMARY', $r['nombre'] . ' · ' . $r['personas'] . ' pers.'),
         ics('DESCRIPTION', $desc),
         "END:VEVENT\r\n";
}
echo "END:VCALENDAR\r\n";
