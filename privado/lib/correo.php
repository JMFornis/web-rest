<?php
/* Envío de correos por SMTP autenticado (o mail() del hosting si no hay SMTP configurado).
   Sin librerías externas. Solo texto plano en UTF-8. */
declare(strict_types=1);

/**
 * Envía un correo. Devuelve true si el servidor lo aceptó.
 * $responder_a: dirección para "Responder" (p. ej. el cliente en los avisos internos).
 */
function enviar_correo(string $para, string $asunto, string $cuerpo, string $responder_a = ''): bool {
    $para = linea($para, 254);
    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) return false;
    $responder_a = filter_var(linea($responder_a, 254), FILTER_VALIDATE_EMAIL) ? linea($responder_a, 254) : '';
    $de = (string) cfg('smtp.remitente', cfg('email_reservas'));
    $nombre = linea((string) cfg('smtp.nombre_remitente', 'Pepe Payá'), 80);
    $dominio = substr(strrchr($de, '@') ?: '@localhost', 1);

    $cab = [
        'Date: ' . date('r'),
        'From: ' . codificar_cabecera($nombre) . " <$de>",
        "To: <$para>",
        'Subject: ' . codificar_cabecera(linea($asunto, 200)),
        'Message-ID: <' . bin2hex(random_bytes(12)) . "@$dominio>",
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: quoted-printable',
        'Auto-Submitted: auto-generated',
    ];
    if ($responder_a) $cab[] = "Reply-To: <$responder_a>";
    // quoted-printable y no base64: el texto en base64 es una señal típica de spam (regla MIME_BASE64_TEXT)
    $cuerpo_cod = quoted_printable_encode(str_replace("\n", "\r\n", str_replace("\r\n", "\n", $cuerpo)));

    $host = (string) cfg('smtp.host', '');
    try {
        if ($host === '') {
            // mail() del hosting: To y Subject van aparte
            $extra = array_values(array_filter($cab, fn($l) => !preg_match('/^(To|Subject):/', $l)));
            return mail($para, codificar_cabecera(linea($asunto, 200)), $cuerpo_cod, implode("\r\n", $extra), '-f' . $de);
        }
        return smtp_enviar($host, (int) cfg('smtp.puerto', 465), (string) cfg('smtp.cifrado', 'ssl'),
            (string) cfg('smtp.usuario', ''), (string) cfg('smtp.clave', ''), $de, $para, implode("\r\n", $cab) . "\r\n\r\n" . $cuerpo_cod);
    } catch (Throwable $e) {
        error_log('[pepepaya] correo no enviado a ' . $para . ': ' . $e->getMessage());
        return false;
    }
}

function codificar_cabecera(string $t): string {
    return preg_match('/[^\x20-\x7E]/', $t) ? '=?UTF-8?B?' . base64_encode($t) . '?=' : $t;
}

function smtp_enviar(string $host, int $puerto, string $cifrado, string $usuario, string $clave, string $de, string $para, string $mensaje): bool {
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
    $dest = ($cifrado === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $puerto;
    $s = @stream_socket_client($dest, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) throw new RuntimeException("SMTP: no conecta con $dest ($errstr)");
    stream_set_timeout($s, 20);
    $leer = function () use ($s): array {
        $texto = '';
        while (($l = fgets($s, 1024)) !== false) { $texto .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; }
        return [(int) substr($texto, 0, 3), $texto];
    };
    $orden = function (string $c, array $esperado) use ($s, $leer): string {
        fwrite($s, $c . "\r\n");
        [$cod, $txt] = $leer();
        if (!in_array($cod, $esperado, true)) throw new RuntimeException('SMTP: respuesta inesperada ' . trim($txt));
        return $txt;
    };
    [$cod, $txt] = $leer();
    if ($cod !== 220) throw new RuntimeException('SMTP: saludo ' . trim($txt));
    $yo = parse_url((string) cfg('url'), PHP_URL_HOST) ?: 'localhost';
    $orden("EHLO $yo", [250]);
    if ($cifrado === 'tls') {
        $orden('STARTTLS', [220]);
        if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0)))
            throw new RuntimeException('SMTP: fallo al activar TLS');
        $orden("EHLO $yo", [250]);
    }
    if ($usuario !== '') {
        $orden('AUTH LOGIN', [334]);
        $orden(base64_encode($usuario), [334]);
        $orden(base64_encode($clave), [235]);
    }
    $orden("MAIL FROM:<$de>", [250]);
    $orden("RCPT TO:<$para>", [250, 251]);
    $orden('DATA', [354]);
    // "Dot-stuffing": las líneas que empiezan por punto se duplican
    $mensaje = preg_replace('/^\./m', '..', $mensaje);
    $orden($mensaje . "\r\n.", [250]);
    @fwrite($s, "QUIT\r\n");
    fclose($s);
    return true;
}
