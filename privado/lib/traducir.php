<?php
/* Traducción automática del contenido del panel a gallego, inglés, francés, alemán e italiano (DeepL).
   - Al guardar la carta, los vinos, las sugerencias, las promociones, las fotos o los datos del local,
     se buscan los textos que aún no tienen traducción y se traducen de una vez.
   - Todo se guarda en public/data/traducciones.json:  { "textos": { "texto en castellano": { "gl": …, "en": …, "fr": …, "manual": ["en"] } } }
     La web pública lee ese archivo; si falta una traducción, enseña el castellano.
   - Lo que el propietario corrige a mano en «Idiomas» queda marcado como manual y nunca se vuelve a traducir encima.
   - Si DeepL falla (sin clave, sin conexión, cupo agotado…) no pasa nada: lo guardado en castellano se guarda igual. */
declare(strict_types=1);

const IDIOMAS_WEB = ['gl' => 'Galego', 'en' => 'English', 'fr' => 'Français', 'de' => 'Deutsch', 'it' => 'Italiano'];
const DEEPL_DESTINO = ['gl' => 'GL', 'en' => 'EN-GB', 'fr' => 'FR', 'de' => 'DE', 'it' => 'IT'];
const APARTADOS_TRADUCIBLES = ['carta', 'vinos', 'sugerencias', 'promociones', 'galeria', 'local'];

function ruta_traducciones(): string { return PUBLICA . '/data/traducciones.json'; }

function leer_traducciones(): array {
    $f = ruta_traducciones();
    $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    return is_array($d['textos'] ?? null) ? $d['textos'] : [];
}

function guardar_traducciones(array $textos): void {
    ksort($textos, SORT_STRING | SORT_FLAG_CASE);
    $json = json_encode(['textos' => (object) $textos], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $destino = ruta_traducciones();
    $tmp = $destino . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if ($json === false || file_put_contents($tmp, $json . "\n", LOCK_EX) === false || !rename($tmp, $destino)) {
        @unlink($tmp);
        throw new RuntimeException('No se pudo guardar data/traducciones.json.');
    }
}

/** Textos que se traducen, con el apartado donde aparecen (para agruparlos en el panel). Mismos campos que lee app.js. */
function textos_traducibles(): array {
    $campos = ['titulo', 'nota', 'nota_alergenos', 'nombre', 'descripcion', 'texto', 'subtitulo', 'eslogan', 'aviso', 'sobre_nosotros', 'dias', 'horas', 'precio', 'precio_copa', 'precio_botella', 'valoracion'];
    $saltar = ['local' => ['nombre', 'texto'], 'galeria' => []];   // el nombre del local no se traduce; las opiniones se quedan como las escribió el cliente
    $res = [];
    foreach (APARTADOS_TRADUCIBLES as $ap) {
        $recorrer = function ($v, string $clave, int $nivel) use (&$recorrer, &$res, $campos, $saltar, $ap) {
            if (is_array($v)) { foreach ($v as $k => $x) $recorrer($x, is_string($k) ? $k : $clave, $nivel + 1); return; }
            if (!is_string($v) || !in_array($clave, $campos, true)) return;
            if ($nivel === 1 && in_array($clave, $saltar[$ap] ?? [], true)) return;
            if ($ap === 'local' && $clave === 'texto') return;
            $t = trim($v);
            if ($t === '' || !preg_match('/\p{L}{2}/u', $t)) return;          // sin letras (precios como "18,00 €") no hace falta
            if (in_array($clave, ['precio', 'precio_copa', 'precio_botella', 'horas'], true) && !preg_match('/\p{L}{2}/u', preg_replace('/€/u', '', $t))) return;
            $res[$t] = $res[$t] ?? $ap;
        };
        $recorrer(leer_contenido($ap), '', 0);
    }
    return $res;
}

function clave_deepl(): string { return trim((string) ajuste('deepl_clave', '')); }

/** Llama a DeepL con una lista de textos. Devuelve las traducciones en el mismo orden. */
function deepl_traducir(array $textos, string $idioma, string $clave): array {
    // Las claves gratuitas (terminan en :fx) van a api-free y las de pago a api. Si DeepL rechaza la clave en uno, se prueba el otro.
    $libre = str_ends_with($clave, ':fx');
    try { return deepl_llamar($textos, $idioma, $clave, $libre); }
    catch (DeepLClaveRechazada $ex) {
        if (cfg('deepl_url')) throw $ex;
        return deepl_llamar($textos, $idioma, $clave, !$libre);
    }
}
class DeepLClaveRechazada extends RuntimeException {}

function deepl_llamar(array $textos, string $idioma, string $clave, bool $libre): array {
    if (!function_exists('curl_init')) throw new RuntimeException('El hosting no tiene cURL activado.');
    $url = (string) (cfg('deepl_url') ?: (($libre ? 'https://api-free.deepl.com' : 'https://api.deepl.com') . '/v2/translate'));   // deepl_url: solo para pruebas
    $cuerpo = json_encode([
        'text' => array_values($textos), 'source_lang' => 'ES', 'target_lang' => DEEPL_DESTINO[$idioma],
        'context' => 'Carta de un restaurante y vinoteca de Santiago de Compostela (Galicia): nombres de platos, vinos y avisos para clientes.',
        'preserve_formatting' => true,
    ], JSON_UNESCAPED_UNICODE);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $cuerpo, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['Authorization: DeepL-Auth-Key ' . $clave, 'Content-Type: application/json', 'User-Agent: PepePaya-web/1.0'],
    ]);
    $r = curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($r === false) throw new RuntimeException('No se pudo conectar con DeepL (' . $err . ').');
    if ($codigo === 403) throw new DeepLClaveRechazada('DeepL no acepta la clave. Revísala en «Idiomas».');
    if ($codigo === 456) throw new RuntimeException('Se ha agotado el cupo gratuito de DeepL de este mes.');
    if ($codigo === 429) throw new RuntimeException('DeepL está ocupado; se reintentará al guardar la próxima vez.');
    if ($codigo !== 200) throw new RuntimeException('DeepL respondió con un error (' . $codigo . ').');
    $d = json_decode((string) $r, true);
    $out = array_map(fn($x) => (string) ($x['text'] ?? ''), $d['translations'] ?? []);
    if (count($out) !== count($textos)) throw new RuntimeException('Respuesta inesperada de DeepL.');
    return $out;
}

/**
 * Traduce lo que falte. Nunca lanza excepciones: devuelve ['nuevas' => n, 'error' => '…'|null].
 * También borra traducciones automáticas de textos que ya no están en la web (las manuales se guardan siempre).
 */
function traducir_pendientes(bool $forzar_todo = false): array {
    $estado = ['nuevas' => 0, 'error' => null];
    try {
        $mem = leer_traducciones();
        $usados = textos_traducibles();
        foreach ($mem as $t => $e) if (!isset($usados[$t]) && empty($e['manual'])) unset($mem[$t]);
        $clave = clave_deepl();
        $pend = [];
        foreach (array_keys($usados) as $t) {   // «No traducir» marcado antes de añadir un idioma: el idioma nuevo también queda igual
            $man = (array) ($mem[$t]['manual'] ?? []);
            if (count($man) >= 3 && count(array_filter($man, fn($l) => ($mem[$t][$l] ?? null) === $t)) === count($man))
                foreach (IDIOMAS_WEB as $l => $_) if (!in_array($l, $man, true) && trim((string) ($mem[$t][$l] ?? '')) === '') { $mem[$t][$l] = $t; $mem[$t]['manual'][] = $l; }
        }
        foreach (array_keys($usados) as $t) foreach (IDIOMAS_WEB as $l => $_) {
            $manual = in_array($l, (array) ($mem[$t]['manual'] ?? []), true);
            if (!$manual && ($forzar_todo || trim((string) ($mem[$t][$l] ?? '')) === '')) $pend[$l][] = (string) $t;
        }
        if ($pend && $clave === '') $estado['error'] = 'Falta la clave de DeepL: hay textos sin traducir (se ven en castellano).';
        elseif ($pend) {
            foreach ($pend as $l => $lista) foreach (array_chunk($lista, 40) as $trozo) {
                $trad = deepl_traducir($trozo, $l, $clave);
                foreach ($trozo as $i => $t) { if (trim($trad[$i]) !== '') { $mem[$t][$l] = $trad[$i]; $estado['nuevas']++; } }
            }
        }
        guardar_traducciones($mem);
    } catch (Throwable $ex) {
        $estado['error'] = $ex->getMessage();
        error_log('[pepepaya] traducción: ' . $ex->getMessage());
        try { if (isset($mem)) guardar_traducciones($mem); } catch (Throwable $ex2) {}
    }
    guardar_ajuste('traduccion_estado', ['momento' => date('Y-m-d H:i:s'), 'nuevas' => $estado['nuevas'], 'error' => $estado['error']]);
    return $estado;
}

/** Guarda las correcciones hechas a mano en el panel. $cambios = [texto_es => [idioma => traducción]] */
function guardar_correcciones(array $cambios, array $iguales = []): int {
    $mem = leer_traducciones();
    $validos = textos_traducibles();
    $n = 0;
    foreach ($cambios as $t => $por_idioma) {
        if (!is_string($t) || !isset($validos[$t]) || !is_array($por_idioma)) continue;
        foreach (IDIOMAS_WEB as $l => $_) {
            if (!array_key_exists($l, $por_idioma)) continue;
            $nuevo = linea($por_idioma[$l], 4000);
            $antes = (string) ($mem[$t][$l] ?? '');
            if ($nuevo === $antes) continue;
            $manual = (array) ($mem[$t]['manual'] ?? []);
            if ($nuevo === '') { unset($mem[$t][$l]); $manual = array_values(array_diff($manual, [$l])); }   // vacío = que lo traduzca DeepL otra vez
            else { $mem[$t][$l] = $nuevo; if (!in_array($l, $manual, true)) $manual[] = $l; }
            $mem[$t]['manual'] = $manual;
            if (!$manual) unset($mem[$t]['manual']);
            $n++;
        }
    }
    foreach ($iguales as $t) {   // «No traducir»: el mismo texto en todos los idiomas (nombres propios: «Pulpo á feira», «Croca»…)
        if (!is_string($t) || !isset($validos[$t])) continue;
        foreach (IDIOMAS_WEB as $l => $_) $mem[$t][$l] = $t;
        $mem[$t]['manual'] = array_keys(IDIOMAS_WEB);
        $n++;
    }
    guardar_traducciones($mem);
    return $n;
}
