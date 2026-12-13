<?php
/* Base de datos SQLite (un único archivo en privado/datos/, sin tener que crear MySQL). */
declare(strict_types=1);

function bd(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!is_dir(DATOS)) mkdir(DATOS, 0700, true);
    // Por si alguien sube "privado" dentro de public_html por error: bloquear acceso web
    if (!is_file(DATOS . '/.htaccess')) @file_put_contents(DATOS . '/.htaccess', "Require all denied\nDeny from all\n");
    $pdo = new PDO('sqlite:' . DATOS . '/pepepaya.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA foreign_keys = ON');
    migrar($pdo);
    return $pdo;
}

function migrar(PDO $pdo): void {
    $v = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    if ($v < 1) {
        $pdo->exec("
        CREATE TABLE IF NOT EXISTS usuarios (
            id INTEGER PRIMARY KEY,
            usuario TEXT NOT NULL UNIQUE COLLATE NOCASE,
            nombre TEXT NOT NULL DEFAULT '',
            clave_hash TEXT NOT NULL,
            totp_secreto TEXT,
            totp_ultimo INTEGER NOT NULL DEFAULT 0,
            creado TEXT NOT NULL,
            ultimo_acceso TEXT
        );
        CREATE TABLE IF NOT EXISTS reservas (
            id INTEGER PRIMARY KEY,
            fecha TEXT NOT NULL,
            hora TEXT NOT NULL,
            personas INTEGER NOT NULL,
            nombre TEXT NOT NULL,
            telefono TEXT NOT NULL,
            email TEXT NOT NULL DEFAULT '',
            comentarios TEXT NOT NULL DEFAULT '',
            estado TEXT NOT NULL DEFAULT 'pendiente',
            origen TEXT NOT NULL DEFAULT 'web',
            notas_internas TEXT NOT NULL DEFAULT '',
            motivo TEXT NOT NULL DEFAULT '',
            ficha TEXT NOT NULL UNIQUE,
            huella_ip TEXT NOT NULL DEFAULT '',
            creada TEXT NOT NULL,
            actualizada TEXT NOT NULL,
            gestionada_por TEXT NOT NULL DEFAULT ''
        );
        CREATE INDEX IF NOT EXISTS reservas_fecha ON reservas (fecha, hora);
        CREATE INDEX IF NOT EXISTS reservas_estado ON reservas (estado);
        CREATE TABLE IF NOT EXISTS ajustes (clave TEXT PRIMARY KEY, valor TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS intentos (clave TEXT NOT NULL, momento INTEGER NOT NULL);
        CREATE INDEX IF NOT EXISTS intentos_clave ON intentos (clave, momento);
        CREATE TABLE IF NOT EXISTS registro (
            id INTEGER PRIMARY KEY, momento TEXT NOT NULL, usuario TEXT NOT NULL, accion TEXT NOT NULL, detalle TEXT NOT NULL DEFAULT ''
        );
        PRAGMA user_version = 1;
        ");
        $v = 1;
    }
    if ($v < 2) {
        // Zona de la mesa (baja, alta, barra), recordatorio enviado y confirmación de asistencia del cliente
        $cols = array_column($pdo->query('PRAGMA table_info(reservas)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        if (!in_array('zona', $cols, true)) $pdo->exec("ALTER TABLE reservas ADD COLUMN zona TEXT NOT NULL DEFAULT ''");
        if (!in_array('recordatorio', $cols, true)) $pdo->exec("ALTER TABLE reservas ADD COLUMN recordatorio TEXT NOT NULL DEFAULT ''");
        if (!in_array('asistencia', $cols, true)) $pdo->exec("ALTER TABLE reservas ADD COLUMN asistencia TEXT NOT NULL DEFAULT ''");
        $pdo->exec('PRAGMA user_version = 2');
    }
    if ($v < 3) {
        // Hora a la que el cliente ha llegado al local (se marca desde el panel durante el servicio)
        $cols = array_column($pdo->query('PRAGMA table_info(reservas)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        if (!in_array('llegada', $cols, true)) $pdo->exec("ALTER TABLE reservas ADD COLUMN llegada TEXT NOT NULL DEFAULT ''");
        $pdo->exec('PRAGMA user_version = 3');
    }
}

function ajuste(string $clave, $defecto = null) {
    $q = bd()->prepare('SELECT valor FROM ajustes WHERE clave = ?');
    $q->execute([$clave]);
    $v = $q->fetchColumn();
    if ($v === false) return $defecto;
    $d = json_decode((string) $v, true);
    return $d === null ? $defecto : $d;
}
function guardar_ajuste(string $clave, $valor): void {
    bd()->prepare('INSERT INTO ajustes (clave, valor) VALUES (?, ?) ON CONFLICT(clave) DO UPDATE SET valor = excluded.valor')
        ->execute([$clave, json_encode($valor, JSON_UNESCAPED_UNICODE)]);
}

/** Registro de actividad del panel (quién hizo qué y cuándo) */
function anotar(string $usuario, string $accion, string $detalle = ''): void {
    bd()->prepare('INSERT INTO registro (momento, usuario, accion, detalle) VALUES (?, ?, ?, ?)')
        ->execute([date('Y-m-d H:i:s'), $usuario, $accion, mb_substr($detalle, 0, 500)]);
}
