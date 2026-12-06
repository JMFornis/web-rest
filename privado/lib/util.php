<?php
/* Utilidades comunes: escapado, cabeceras de seguridad, firmas, límites de intentos. */
declare(strict_types=1);

/** Escapa texto para HTML */
function e($t): string { return htmlspecialchars((string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function es_https(): bool {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if (($_SERVER['SERVER_PORT'] ?? '') === '443') return true;
    // Detrás del proxy del hosting (Hostinger, Cloudflare…)
    if (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') return true;
    return false;
}

/** Cabeceras de seguridad. $extraImg permite blob: para vistas previas en el panel. */
function cabeceras_seguridad(bool $privada = false): void {
    $csp = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:" . ($privada ? ' blob:' : ' https:')
         . "; font-src 'self'; connect-src 'self'; frame-src 'none'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";
    if (!cfg('modo_local')) $csp .= '; upgrade-insecure-requests';
    header('Content-Security-Policy: ' . $csp);
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: ' . ($privada ? 'no-referrer' : 'strict-origin-when-cross-origin'));
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    if (!cfg('modo_local')) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    if ($privada) {
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store, max-age=0');
    }
    header_remove('X-Powered-By');
}

function ip_cliente(): string { return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'); }
/** La IP no se guarda tal cual: solo una huella irreversible (RGPD: minimización) */
function huella_ip(): string { return substr(hash_hmac('sha256', ip_cliente(), (string) cfg('secreto')), 0, 24); }

function firmar(string $dato): string { return hash_hmac('sha256', $dato, (string) cfg('secreto')); }
function firma_valida(string $dato, string $firma): bool { return hash_equals(firmar($dato), $firma); }

function ficha_aleatoria(int $bytes = 24): string { return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '='); }

/**
 * Limitador de intentos. Devuelve false si $clave ya ha superado $max intentos en $segundos.
 * Si $sumar es true, apunta este intento.
 */
function limite_ok(string $clave, int $max, int $segundos, bool $sumar = true): bool {
    $bd = bd();
    $desde = time() - $segundos;
    $bd->prepare('DELETE FROM intentos WHERE momento < ?')->execute([time() - 86400 * 2]);
    $q = $bd->prepare('SELECT COUNT(*) FROM intentos WHERE clave = ? AND momento >= ?');
    $q->execute([$clave, $desde]);
    $n = (int) $q->fetchColumn();
    if ($n >= $max) return false;
    if ($sumar) $bd->prepare('INSERT INTO intentos (clave, momento) VALUES (?, ?)')->execute([$clave, time()]);
    return true;
}
function limite_borrar(string $clave): void { bd()->prepare('DELETE FROM intentos WHERE clave = ?')->execute([$clave]); }

function redirigir(string $url): void { header('Location: ' . $url, true, 303); exit; }

function json_salida($datos, int $codigo = 200): void {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Texto de una línea: sin saltos ni caracteres de control (evita inyección en cabeceras de correo) */
function linea($t, int $max = 200): string {
    $t = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $t) ?? '';
    return mb_substr(trim($t), 0, $max);
}
/** Texto multilínea limpio */
function texto($t, int $max = 2000): string {
    $t = str_replace(["\r\n", "\r"], "\n", (string) $t);
    $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $t) ?? '';
    return mb_substr(trim($t), 0, $max);
}

const DIAS_SEMANA = ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

/** "viernes 12 de diciembre de 2026" */
function fecha_larga(string $ymd): string {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
    if (!$d) return $ymd;
    return DIAS_SEMANA[(int) $d->format('N') - 1] . ' ' . (int) $d->format('j') . ' de ' . MESES[(int) $d->format('n') - 1] . ' de ' . $d->format('Y');
}
function fecha_valida(string $ymd): bool {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
    return $d !== false && $d->format('Y-m-d') === $ymd;
}
