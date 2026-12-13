<?php
/* Informes de reservas para el panel: totales por día, semana, mes o año, comparación con el periodo anterior y avisos. */
declare(strict_types=1);

const PERIODOS = ['dia' => 'Día', 'semana' => 'Semana', 'mes' => 'Mes', 'anio' => 'Año'];
const FIN_COMIDA = 17 * 60;   // antes de las 17:00 es comida; después, cena (igual que en la portada Hoy)

/** Fechas del periodo que contiene $fecha y del periodo con el que se compara */
function rango_informe(string $periodo, string $fecha): array {
    $d = new DateTimeImmutable($fecha);
    $f = fn(DateTimeImmutable $x) => $x->format('Y-m-d');
    switch ($periodo) {
        case 'semana':
            $a = $d->modify('-' . ((int) $d->format('N') - 1) . ' days');
            $b = $a->modify('+6 days');
            return [$f($a), $f($b), $f($a->modify('-7 days')), $f($b->modify('-7 days')),
                'Semana del ' . texto_dia_mes($f($a)) . ' al ' . texto_dia_mes($f($b)), 'la semana anterior',
                $f($a->modify('-7 days')), $f($a->modify('+7 days'))];
        case 'mes':
            $a = $d->modify('first day of this month');
            $p = $a->modify('-1 month');
            return [$f($a), $f($a->modify('last day of this month')), $f($p), $f($p->modify('last day of this month')),
                ucfirst(MESES[(int) $a->format('n') - 1]) . ' de ' . $a->format('Y'), MESES[(int) $p->format('n') - 1],
                $f($p), $f($a->modify('+1 month'))];
        case 'anio':
            $y = (int) $d->format('Y');
            return ["$y-01-01", "$y-12-31", ($y - 1) . '-01-01', ($y - 1) . '-12-31', "Año $y", 'el año ' . ($y - 1),
                ($y - 1) . '-01-01', ($y + 1) . '-01-01'];
        default:   // un día se compara con el mismo día de la semana anterior (un lunes con otro lunes)
            $p = $d->modify('-7 days');
            return [$f($d), $f($d), $f($p), $f($p), ucfirst(fecha_larga($f($d))), 'el ' . DIAS_SEMANA[(int) $d->format('N') - 1] . ' anterior',
                $f($d->modify('-1 day')), $f($d->modify('+1 day'))];
    }
}

/** Reservas del rango, incluidas las antiguas ya sin datos personales (reservas_historico) */
function filas_informe(string $desde, string $hasta): array {
    asegurar_historico();
    $q = bd()->prepare("SELECT fecha, hora, personas, estado, origen, zona, llegada <> '' AS llego FROM reservas WHERE fecha BETWEEN ? AND ?
        UNION ALL SELECT fecha, hora, personas, estado, origen, zona, llego FROM reservas_historico WHERE fecha BETWEEN ? AND ?");
    $q->execute([$desde, $hasta, $desde, $hasta]);
    return $q->fetchAll();
}

/** Cuántas comidas y cenas abre el local en el rango, según el horario y los días cerrados de los ajustes */
function servicios_abiertos(string $desde, string $hasta, array $aj): array {
    // shortcut: usa el horario actual también para fechas pasadas; si el horario cambia mucho, la ocupación antigua será aproximada
    $cerradas = fechas_cerradas((string) $aj['cerrado']);
    $s = ['comida' => 0, 'cena' => 0];
    for ($d = new DateTimeImmutable($desde); $d->format('Y-m-d') <= $hasta; $d = $d->modify('+1 day')) {
        if (isset($cerradas[$d->format('Y-m-d')])) continue;
        $t = [];
        foreach (lista_horas((string) ($aj['horas'][$d->format('N')] ?? '')) as $h) $t[minutos($h) < FIN_COMIDA ? 'comida' : 'cena'] = 1;
        foreach ($t as $k => $_) $s[$k]++;
    }
    return $s;
}

function plazas_local(array $aj): int {
    return array_sum(array_map(fn($m) => $m['mesas'] * $m['plazas'], mesas_local($aj)));
}

/** Totales de un conjunto de reservas. Reservas y comensales cuentan las confirmadas y las pendientes. */
function totales_informe(array $filas, string $desde, string $hasta, array $aj): array {
    $t = ['reservas' => 0, 'personas' => 0, 'confirmadas' => 0, 'pendientes' => 0, 'canceladas' => 0, 'rechazadas' => 0,
          'no_vino' => 0, 'llegaron' => 0, 'web' => 0, 'panel' => 0,
          'turnos' => ['comida' => ['reservas' => 0, 'personas' => 0], 'cena' => ['reservas' => 0, 'personas' => 0]], 'zonas' => []];
    foreach ($filas as $r) {
        $e = $r['estado'];
        if ($e === 'cancelada') $t['canceladas']++;
        elseif ($e === 'rechazada') $t['rechazadas']++;
        elseif ($e === 'no_vino') $t['no_vino']++;
        if ($e !== 'pendiente' && $e !== 'confirmada') continue;
        $p = (int) $r['personas'];
        $t['reservas']++;
        $t['personas'] += $p;
        $t[$e === 'confirmada' ? 'confirmadas' : 'pendientes']++;
        if ((int) $r['llego']) $t['llegaron']++;
        $t[$r['origen'] === 'panel' ? 'panel' : 'web']++;
        $turno = minutos($r['hora']) < FIN_COMIDA ? 'comida' : 'cena';
        $t['turnos'][$turno]['reservas']++;
        $t['turnos'][$turno]['personas'] += $p;
        if (isset(ZONAS[$r['zona']])) {
            $t['zonas'][$r['zona']] ??= ['reservas' => 0, 'personas' => 0];
            $t['zonas'][$r['zona']]['reservas']++;
            $t['zonas'][$r['zona']]['personas'] += $p;
        }
    }
    $t['media'] = $t['reservas'] ? round($t['personas'] / $t['reservas'], 1) : 0;
    // Ocupación = comensales / (plazas del local × servicios abiertos). Solo si hay mesas configuradas.
    $plazas = plazas_local($aj);
    $t['servicios'] = servicios_abiertos($desde, $hasta, $aj);
    $t['ocupacion'] = null;
    foreach (['comida', 'cena'] as $k) $t['turnos'][$k]['ocupacion'] = $plazas && $t['servicios'][$k] ? (int) round($t['turnos'][$k]['personas'] * 100 / ($plazas * $t['servicios'][$k])) : null;
    $serv = array_sum($t['servicios']);
    if ($plazas && $serv) $t['ocupacion'] = (int) round($t['personas'] * 100 / ($plazas * $serv));
    return $t;
}

/** % de cambio de $a respecto a $b (null si no hay con qué comparar) */
function variacion(float $a, float $b): ?int { return $b > 0 ? (int) round(($a - $b) * 100 / $b) : null; }

/** Barras del gráfico: por hora (día), por día (semana y mes) o por mes (año) */
function desglose_informe(array $filas, string $periodo, string $desde, string $hasta, array $aj): array {
    $g = [];
    if ($periodo === 'dia') {
        foreach (lista_horas((string) ($aj['horas'][date('N', strtotime($desde))] ?? '')) as $h) $g[$h] = ['etq' => $h, 'tit' => $h];
        foreach ($filas as $r) $g[$r['hora']] ??= ['etq' => $r['hora'], 'tit' => $r['hora']];
        ksort($g);
    } elseif ($periodo === 'anio') {
        $y = substr($desde, 0, 4);
        foreach (MESES as $i => $m) $g[sprintf('%s-%02d', $y, $i + 1)] = ['etq' => mb_substr($m, 0, 3), 'tit' => ucfirst($m), 'enlace' => './?p=informes&periodo=mes&fecha=' . sprintf('%s-%02d-01', $y, $i + 1)];
    } else {
        for ($d = new DateTimeImmutable($desde); $d->format('Y-m-d') <= $hasta; $d = $d->modify('+1 day')) {
            $f = $d->format('Y-m-d');
            $g[$f] = ['etq' => ($periodo === 'semana' ? mb_substr(DIAS_SEMANA[(int) $d->format('N') - 1], 0, 3) . ' ' : '') . $d->format('j'),
                      'tit' => ucfirst(fecha_larga($f)), 'enlace' => './?p=informes&periodo=dia&fecha=' . $f, 'marca' => $periodo === 'mes' && (int) $d->format('j') % 5 && (int) $d->format('j') !== 1];
        }
    }
    foreach ($g as &$x) $x += ['reservas' => 0, 'personas' => 0, 'canceladas' => 0, 'no_vino' => 0];
    unset($x);
    foreach ($filas as $r) {
        $k = $periodo === 'dia' ? $r['hora'] : ($periodo === 'anio' ? substr($r['fecha'], 0, 7) : $r['fecha']);
        if (!isset($g[$k])) continue;
        if (in_array($r['estado'], ['pendiente', 'confirmada'], true)) { $g[$k]['reservas']++; $g[$k]['personas'] += (int) $r['personas']; }
        elseif ($r['estado'] === 'cancelada') $g[$k]['canceladas']++;
        elseif ($r['estado'] === 'no_vino') $g[$k]['no_vino']++;
    }
    return $g;
}

/** Suma de comensales (pendientes + confirmadas) de un rango de fechas en la tabla de reservas */
function comensales_entre(string $desde, string $hasta, string $estados = "'pendiente','confirmada'", string $creadas_antes = ''): int {
    $q = bd()->prepare("SELECT COALESCE(SUM(personas),0) FROM reservas WHERE fecha BETWEEN ? AND ? AND estado IN ($estados)" . ($creadas_antes ? ' AND creada <= ?' : ''));
    $q->execute($creadas_antes ? [$desde, $hasta, $creadas_antes] : [$desde, $hasta]);
    return (int) $q->fetchColumn();
}

/** Avisos para llevar el control del negocio: [['mal'|'ok', 'texto'], …]. Solo usa la tabla de reservas (últimos 2 meses). */
function avisos_negocio(?array $aj = null): array {
    $aj = $aj ?? ajustes_reservas();
    $av = [];
    $dia = fn(int $n) => date('Y-m-d', strtotime("$n days"));

    // 1) Próximos 7 días frente a lo que había reservado hace una semana para los 7 días equivalentes
    $ahora = comensales_entre($dia(0), $dia(6));
    // Las canceladas cuentan: hace una semana todavía estaban reservadas
    $antes = comensales_entre($dia(-7), $dia(-1), "'pendiente','confirmada','no_vino','cancelada'", date('Y-m-d H:i:s', strtotime('-7 days')));
    $v = variacion($ahora, $antes);
    if ($antes >= 10 && $v !== null && $v <= -20) $av[] = ['mal', "Para los próximos 7 días lleváis $ahora comensales. Hace una semana, a estas alturas, llevabais $antes para la semana siguiente (" . $v . ' %).'];
    elseif ($antes >= 10 && $v !== null && $v >= 20) $av[] = ['ok', "Buen ritmo: para los próximos 7 días lleváis $ahora comensales, un $v % más que hace una semana a estas alturas."];

    // 2) Hoy, mañana y pasado: ¿va flojo comparado con ese mismo día de la semana normalmente?
    $q = bd()->prepare("SELECT fecha, SUM(personas) p FROM reservas WHERE fecha BETWEEN ? AND ? AND estado IN ('confirmada','no_vino') GROUP BY fecha");
    $q->execute([$dia(-56), $dia(-1)]);
    $por_dia_sem = [];
    foreach ($q->fetchAll() as $r) $por_dia_sem[date('N', strtotime($r['fecha']))][] = (int) $r['p'];
    $cerradas = fechas_cerradas((string) $aj['cerrado']);
    foreach ([0 => 'Hoy', 1 => 'Mañana', 2 => 'Pasado mañana'] as $n => $nombre) {
        $f = $dia($n);
        $ds = date('N', strtotime($f));
        if (isset($cerradas[$f]) || !lista_horas((string) ($aj['horas'][$ds] ?? '')) || count($por_dia_sem[$ds] ?? []) < 2) continue;
        $media = (int) round(array_sum($por_dia_sem[$ds]) / count($por_dia_sem[$ds]));
        $hay = comensales_entre($f, $f);
        if ($media >= 8 && $hay < $media * 0.5) $av[] = ['mal', "$nombre (" . DIAS_SEMANA[$ds - 1] . ' ' . date('j', strtotime($f)) . ") va flojo: $hay comensales reservados, cuando un " . DIAS_SEMANA[$ds - 1] . " normal tenéis unos $media."];
    }

    // 3) Tendencia: últimas 4 semanas frente a las 4 anteriores (solo días ya pasados)
    $ult = comensales_entre($dia(-28), $dia(-1), "'confirmada','no_vino'");
    $prev = comensales_entre($dia(-56), $dia(-29), "'confirmada','no_vino'");
    $v = variacion($ult, $prev);
    if ($prev >= 20 && $v !== null && $v <= -15) $av[] = ['mal', "En las últimas 4 semanas habéis tenido $ult comensales, un " . abs($v) . " % menos que en las 4 anteriores ($prev)."];
    elseif ($prev >= 20 && $v !== null && $v >= 15) $av[] = ['ok', "En las últimas 4 semanas habéis tenido $ult comensales, un $v % más que en las 4 anteriores."];

    // 4) Clientes que no se presentan
    $q = bd()->prepare("SELECT SUM(estado = 'no_vino') n, COUNT(*) t FROM reservas WHERE fecha BETWEEN ? AND ? AND estado IN ('confirmada','no_vino')");
    $q->execute([$dia(-30), $dia(-1)]);
    $x = $q->fetch();
    $n = (int) $x['n']; $t = (int) $x['t'];
    if ($n >= 3 && $n * 10 >= $t) $av[] = ['mal', "$n reservas no se presentaron en los últimos 30 días (" . (int) round($n * 100 / $t) . ' %). Ayuda confirmar el día antes por teléfono o WhatsApp.'];

    return $av;
}
