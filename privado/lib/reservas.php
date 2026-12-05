<?php
/* Lógica de reservas: horarios, disponibilidad, alta, cambios de estado y avisos por correo. */
declare(strict_types=1);

const ESTADOS = [
    'pendiente'  => 'Pendiente',
    'confirmada' => 'Confirmada',
    'rechazada'  => 'Rechazada',
    'cancelada'  => 'Cancelada',
    'no_vino'    => 'No se presentó',
];

function ajustes_reservas(): array {
    $comidas = '13:30, 14:00, 14:30, 15:00';
    $cenas = '20:30, 21:00, 21:30, 22:00';
    $def = [
        'activas' => true,
        // Clave = día de la semana ISO (1 = lunes … 7 = domingo). Vacío = no se aceptan reservas ese día.
        'horas' => ['1' => '', '2' => "$comidas, $cenas", '3' => "$comidas, $cenas", '4' => "$comidas, $cenas",
                    '5' => "$comidas, $cenas", '6' => "$comidas, $cenas", '7' => ''],
        'aforo_hora' => 0,        // personas máximas por hora de llegada (0 = sin límite; todo queda pendiente igualmente)
        'max_personas' => 8,      // más personas → "llámanos"
        'antelacion_horas' => 2,  // no se puede reservar con menos antelación
        'dias_max' => 60,         // hasta cuántos días vista
        'cerrado' => '',          // fechas sin reservas: "24/12/2026, 25/12/2026, 2027-01-01"
        'aviso' => '',            // texto que se muestra encima del formulario
    ];
    $a = ajuste('reservas', []);
    return array_replace($def, is_array($a) ? $a : []);
}

/** Convierte "13:30, 14:00 21:00" en ['13:30','14:00','21:00'] (válidas, ordenadas, sin repetir) */
function lista_horas(string $t): array {
    preg_match_all('/\b([01]?\d|2[0-3])[:.h]([0-5]\d)\b/', $t, $m, PREG_SET_ORDER);
    $h = [];
    foreach ($m as $x) $h[] = sprintf('%02d:%02d', (int) $x[1], (int) $x[2]);
    $h = array_values(array_unique($h));
    sort($h);
    return $h;
}

function fechas_cerradas(string $t): array {
    $res = [];
    foreach (preg_split('/[\s,;]+/', $t) as $f) {
        if (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/', $f, $m)) $f = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        if (fecha_valida($f)) $res[$f] = true;
    }
    return $res;
}

function ocupacion(string $fecha, string $hora): int {
    $q = bd()->prepare("SELECT COALESCE(SUM(personas),0) FROM reservas WHERE fecha = ? AND hora = ? AND estado IN ('pendiente','confirmada')");
    $q->execute([$fecha, $hora]);
    return (int) $q->fetchColumn();
}

/** Horas que se pueden pedir para una fecha y nº de personas. Devuelve [['hora'=>'13:30','libre'=>true], …] */
function horas_disponibles(string $fecha, int $personas = 1, ?array $aj = null): array {
    $aj = $aj ?? ajustes_reservas();
    if (!$aj['activas'] || !fecha_valida($fecha)) return [];
    $hoy = new DateTimeImmutable('today');
    $d = new DateTimeImmutable($fecha);
    if ($d < $hoy || $d > $hoy->modify('+' . (int) $aj['dias_max'] . ' days')) return [];
    if (isset(fechas_cerradas((string) $aj['cerrado'])[$fecha])) return [];
    $limite = new DateTimeImmutable('+' . (int) $aj['antelacion_horas'] . ' hours');
    $res = [];
    foreach (lista_horas((string) ($aj['horas'][(string) $d->format('N')] ?? '')) as $h) {
        if (new DateTimeImmutable("$fecha $h") < $limite) continue;
        $libre = true;
        if ((int) $aj['aforo_hora'] > 0) $libre = ocupacion($fecha, $h) + $personas <= (int) $aj['aforo_hora'];
        $res[] = ['hora' => $h, 'libre' => $libre];
    }
    return $res;
}

/** Valida los datos de una solicitud. Devuelve [datos_limpios, errores] */
function validar_reserva(array $p, bool $desde_panel = false): array {
    $aj = ajustes_reservas();
    $d = [
        'fecha' => linea($p['fecha'] ?? '', 10),
        'hora' => linea($p['hora'] ?? '', 5),
        'personas' => (int) ($p['personas'] ?? 0),
        'nombre' => linea($p['nombre'] ?? '', 80),
        'telefono' => linea($p['telefono'] ?? '', 25),
        'email' => mb_strtolower(linea($p['email'] ?? '', 254)),
        'comentarios' => texto($p['comentarios'] ?? '', 500),
    ];
    $err = [];
    if (!fecha_valida($d['fecha'])) $err['fecha'] = 'Elige una fecha.';
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $d['hora'])) $err['hora'] = 'Elige una hora.';
    $maxp = $desde_panel ? 200 : (int) $aj['max_personas'];
    if ($d['personas'] < 1) $err['personas'] = 'Indica cuántas personas sois.';
    elseif ($d['personas'] > $maxp) $err['personas'] = "Para más de $maxp personas, llámanos por teléfono y lo organizamos.";
    if (mb_strlen($d['nombre']) < 2) $err['nombre'] = 'Escribe tu nombre.';
    $digitos = preg_replace('/\D/', '', $d['telefono']);
    if (strlen($digitos) < 9 || strlen($digitos) > 15 || !preg_match('/^[+\d][\d\s().-]*$/', $d['telefono'])) $err['telefono'] = 'Escribe un teléfono válido: lo necesitamos para confirmar tu reserva.';
    if ($desde_panel) {
        if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $err['email'] = 'El correo no es válido.';
    } elseif (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        $err['email'] = 'Escribe un correo válido: te enviaremos ahí la confirmación.';
    }
    if (!$desde_panel && !isset($err['fecha']) && !isset($err['hora'])) {
        $ok = false;
        foreach (horas_disponibles($d['fecha'], max(1, $d['personas']), $aj) as $h) {
            if ($h['hora'] === $d['hora']) { $ok = $h['libre']; if (!$ok) $err['hora'] = 'Esa hora ya está completa. Elige otra, por favor.'; break; }
        }
        if (!$ok && !isset($err['hora'])) $err['hora'] = 'No hay reservas online para ese día u hora. Elige otra o llámanos.';
    }
    return [$d, $err];
}

/** Guarda la reserva. Devuelve la fila creada. */
function crear_reserva(array $d, string $origen = 'web', string $estado = 'pendiente', string $usuario = ''): array {
    $bd = bd();
    $ahora = date('Y-m-d H:i:s');
    $ficha = ficha_aleatoria();
    $bd->prepare('INSERT INTO reservas (fecha, hora, personas, nombre, telefono, email, comentarios, estado, origen, ficha, huella_ip, creada, actualizada, gestionada_por)
                  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
       ->execute([$d['fecha'], $d['hora'], $d['personas'], $d['nombre'], $d['telefono'], $d['email'], $d['comentarios'], $estado, $origen,
                  $ficha, $origen === 'web' ? huella_ip() : '', $ahora, $ahora, $usuario]);
    return reserva((int) $bd->lastInsertId());
}

function reserva(int $id): ?array {
    $q = bd()->prepare('SELECT * FROM reservas WHERE id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}
function reserva_por_ficha(string $ficha): ?array {
    if (!preg_match('/^[A-Za-z0-9_-]{20,64}$/', $ficha)) return null;
    $q = bd()->prepare('SELECT * FROM reservas WHERE ficha = ?');
    $q->execute([$ficha]);
    return $q->fetch() ?: null;
}

function cambiar_estado(int $id, string $estado, string $motivo, string $usuario): ?array {
    if (!isset(ESTADOS[$estado])) return null;
    bd()->prepare('UPDATE reservas SET estado = ?, motivo = ?, actualizada = ?, gestionada_por = ? WHERE id = ?')
        ->execute([$estado, texto($motivo, 500), date('Y-m-d H:i:s'), $usuario, $id]);
    return reserva($id);
}

/** Borra reservas antiguas (RGPD: no guardar datos más tiempo del necesario) */
function purgar_antiguas(): void {
    $meses = max(1, (int) cfg('meses_conservacion', 6));
    $limite = (new DateTimeImmutable('today'))->modify("-$meses months")->format('Y-m-d');
    bd()->prepare('DELETE FROM reservas WHERE fecha < ?')->execute([$limite]);
    bd()->prepare('DELETE FROM registro WHERE momento < ?')->execute([(new DateTimeImmutable('-12 months'))->format('Y-m-d H:i:s')]);
}

// ---------------- Correos ----------------

function datos_local(): array {
    $f = PUBLICA . '/data/local.json';
    $l = is_file($f) ? json_decode((string) file_get_contents($f), true) : [];
    return is_array($l) ? $l : [];
}

function resumen_reserva(array $r): string {
    return "  Día:      " . fecha_larga($r['fecha']) . "\n"
         . "  Hora:     {$r['hora']}\n"
         . "  Personas: {$r['personas']}\n"
         . "  Nombre:   {$r['nombre']}\n"
         . "  Teléfono: {$r['telefono']}\n"
         . ($r['comentarios'] !== '' ? "  Comentarios: {$r['comentarios']}\n" : '');
}

function pie_correo(): string {
    $l = datos_local();
    return "\n--\n" . ($l['nombre'] ?? 'Pepe Payá') . ' · ' . ($l['subtitulo'] ?? 'Vinoteca Restaurante') . "\n"
         . trim(($l['direccion'] ?? '') . ', ' . ($l['cp_ciudad'] ?? ''), ', ') . "\n"
         . (!empty($l['telefono']) ? 'Tel. ' . $l['telefono'] . "\n" : '')
         . rtrim((string) cfg('url'), '/') . "\n";
}

function enlace_cancelar(array $r): string { return rtrim((string) cfg('url'), '/') . '/reservas/cancelar.php?r=' . rawurlencode($r['ficha']); }

function correo_cliente(array $r, string $tipo): bool {
    if ($r['email'] === '') return false;
    $tel = datos_local()['telefono'] ?? '';
    $hola = "Hola, {$r['nombre']}:\n\n";
    switch ($tipo) {
        case 'recibida':
            $asunto = 'Hemos recibido tu solicitud de reserva';
            $txt = $hola . "Gracias por reservar en Pepe Payá. Hemos recibido tu solicitud:\n\n" . resumen_reserva($r)
                 . "\nOjo: todavía no está confirmada. Te escribiremos en cuanto la revisemos" . ($tel ? " (si es para hoy, puedes llamarnos al $tel)" : '') . ".\n\n"
                 . "Si necesitas anularla: " . enlace_cancelar($r) . "\n";
            break;
        case 'confirmada':
            $asunto = 'Reserva confirmada · ' . fecha_larga($r['fecha']) . ' a las ' . $r['hora'];
            $txt = $hola . "¡Tu reserva está confirmada! Te esperamos:\n\n" . resumen_reserva($r)
                 . ($r['motivo'] !== '' ? "\nNota del restaurante: {$r['motivo']}\n" : '')
                 . "\nSi no puedes venir, anúlala aquí, por favor, para que otra persona pueda ocupar la mesa:\n" . enlace_cancelar($r) . "\n";
            break;
        case 'rechazada':
            $asunto = 'No podemos confirmar tu reserva';
            $txt = $hola . "Lo sentimos mucho, pero no podemos atender tu solicitud de reserva para el " . fecha_larga($r['fecha']) . " a las {$r['hora']}.\n"
                 . ($r['motivo'] !== '' ? "\nMotivo: {$r['motivo']}\n" : '')
                 . "\nSi quieres, llámanos" . ($tel ? " al $tel" : '') . " y buscamos otra hora.\n";
            break;
        case 'cancelada':
            $asunto = 'Reserva anulada';
            $txt = $hola . "Tu reserva para el " . fecha_larga($r['fecha']) . " a las {$r['hora']} ha quedado anulada.\n"
                 . ($r['motivo'] !== '' ? "\nMotivo: {$r['motivo']}\n" : '')
                 . "\nEsperamos verte pronto.\n";
            break;
        default:
            return false;
    }
    $txt .= "\nEste correo se ha enviado porque se hizo una reserva con esta dirección en nuestra web. Tus datos solo se usan para gestionar la reserva "
          . "y se borran automáticamente unos meses después. Más información: " . rtrim((string) cfg('url'), '/') . "/privacidad/\n";
    return enviar_correo($r['email'], $asunto, $txt . pie_correo());
}

function correo_aviso_interno(array $r, string $tipo): bool {
    $panel = rtrim((string) cfg('url'), '/') . '/gestion/?p=reserva&id=' . $r['id'];
    if ($tipo === 'nueva') {
        $asunto = "Nueva reserva: {$r['personas']} pers. · " . date('d/m', strtotime($r['fecha'])) . " {$r['hora']} · {$r['nombre']}";
        $txt = "Ha entrado una solicitud de reserva por la web. Está PENDIENTE de confirmar.\n\n" . resumen_reserva($r)
             . ($r['email'] ? "  Correo:   {$r['email']}\n" : '') . "\nConfírmala o recházala en el panel:\n$panel\n";
    } else {
        $asunto = "Reserva anulada por el cliente: " . date('d/m', strtotime($r['fecha'])) . " {$r['hora']} · {$r['nombre']}";
        $txt = "El cliente ha anulado su reserva desde el enlace del correo.\n\n" . resumen_reserva($r) . "\nVer en el panel:\n$panel\n";
    }
    return enviar_correo((string) cfg('email_reservas'), $asunto, $txt, $r['email']);
}
