<?php
/* Pepe Payá · formulario público de reservas (funciona también sin JavaScript) */
declare(strict_types=1);
define('PUBLICA', dirname(__DIR__));
require PUBLICA . '/../privado/lib/inicio.php';
require PRIVADA . '/lib/plantilla.php';

$aj = ajustes_reservas();
$errores = [];
$d = ['fecha' => '', 'hora' => '', 'personas' => 2, 'nombre' => '', 'telefono' => '', 'email' => '', 'comentarios' => '', 'zona' => ''];
$zonas_cliente = $aj['zona_cliente'] && count(zonas_local($aj)) > 1 ? zonas_local($aj) : [];
$hecha = null;

function origen_valido(): bool {
    $o = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
    if ($o === '' || $o === 'null') return true; // algunos navegadores no lo envían
    $esperado = parse_url((string) cfg('url'), PHP_URL_HOST);
    $host = parse_url($o, PHP_URL_HOST);
    return $host === $esperado || $host === 'www.' . $esperado || ($esperado === 'www.' . $host) || (cfg('modo_local') && in_array($host, ['localhost', '127.0.0.1'], true));
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $t = (int) ($_POST['t'] ?? 0);
    $edad = time() - $t;
    $bot = trim((string) ($_POST['web'] ?? '')) !== '';
    if (!origen_valido() || !firma_valida('reserva|' . $t, (string) ($_POST['f'] ?? '')) || $edad > 7200) {
        $errores['general'] = 'El formulario ha caducado. Revisa los datos y vuelve a enviarlo.';
    } elseif ($bot || $edad < 3) {
        // Robot: se finge éxito sin guardar nada
        redirigir('./?ok=1');
    } elseif (!$aj['activas']) {
        $errores['general'] = 'Ahora mismo no aceptamos reservas por la web. Llámanos por teléfono, por favor.';
    }
    [$d, $errVal] = validar_reserva($_POST);
    if (!$errores) $errores = $errVal;
    if (!$errores && empty($_POST['acepto'])) $errores['acepto'] = 'Para enviar la reserva tienes que aceptar el tratamiento de tus datos.';
    if (!$errores) {
        $huella = huella_ip();
        if (!limite_ok('reserva-hora|' . $huella, 4, 3600, false) || !limite_ok('reserva-dia|' . $huella, 10, 86400, false)) {
            $errores['general'] = 'Has enviado varias solicitudes seguidas. Si necesitas cambiar algo, llámanos por teléfono.';
        } else {
            $q = bd()->prepare("SELECT COUNT(*) FROM reservas WHERE fecha = ? AND estado IN ('pendiente','confirmada') AND (telefono = ? OR (email <> '' AND email = ?))");
            $q->execute([$d['fecha'], $d['telefono'], $d['email']]);
            if ((int) $q->fetchColumn() > 0) {
                $errores['general'] = 'Ya tenemos una reserva a tu nombre para ese día. Si quieres cambiarla, llámanos o anúlala desde el enlace del correo.';
            }
        }
    }
    if (!$errores) {
        limite_ok('reserva-hora|' . huella_ip(), 4, 3600);
        limite_ok('reserva-dia|' . huella_ip(), 10, 86400);
        $r = crear_reserva($d, 'web');
        correo_aviso_interno($r, 'nueva');
        correo_cliente($r, 'recibida');
        redirigir('./?ok=' . rawurlencode($r['ficha']));
    }
}

if (isset($_GET['ok'])) $hecha = reserva_por_ficha((string) $_GET['ok']);

// Horas posibles (sin JavaScript se muestran todas; con JavaScript solo las libres del día elegido)
$todas = [];
foreach ($aj['horas'] as $lista) $todas = array_merge($todas, lista_horas((string) $lista));
$todas = array_values(array_unique($todas)); sort($todas);
$hoy = new DateTimeImmutable('today');
$t = time();
$tel = datos_local()['telefono'] ?? '';

cabecera_publica('Reservar mesa', 'Reserva tu mesa en Pepe Payá, vinoteca y restaurante en Santiago de Compostela.', '../', 'Reservar mesa');
?>
<main class="carta reservas" id="contenido">
<?php if (isset($_GET['ok'])): ?>
  <div class="caja-ok" role="status">
    <h2>¡Solicitud enviada!</h2>
    <?php if ($hecha): ?>
      <p>Hemos recibido tu solicitud para el <strong><?= e(fecha_larga($hecha['fecha'])) ?></strong> a las <strong><?= e($hecha['hora']) ?></strong>, <?= (int) $hecha['personas'] ?> <?= $hecha['personas'] == 1 ? 'persona' : 'personas' ?><?= isset(ZONAS[$hecha['zona']]) ? ' (' . e(mb_strtolower(ZONAS[$hecha['zona']])) . ')' : '' ?>.</p>
      <p><strong>Aún no está confirmada.</strong> La revisamos enseguida y te escribimos a <strong><?= e($hecha['email']) ?></strong>. Mira también en la carpeta de spam.</p>
    <?php else: ?>
      <p>Te escribiremos por correo en cuanto la revisemos.</p>
    <?php endif; ?>
    <?php if ($tel): ?><p>Si es para hoy o tienes prisa, llámanos al <a href="tel:+34<?= e(preg_replace('/\s/', '', $tel)) ?>"><?= e($tel) ?></a>.</p><?php endif; ?>
    <p><a class="btn btn-vino" href="../">Volver al inicio</a></p>
  </div>
<?php elseif (!$aj['activas']): ?>
  <p class="aviso">Ahora mismo no aceptamos reservas por la web.<?php if ($tel): ?> Llámanos al <a href="tel:+34<?= e(preg_replace('/\s/', '', $tel)) ?>"><?= e($tel) ?></a> y te buscamos mesa.<?php endif; ?></p>
<?php else: ?>
  <p class="intro">Elige día, hora y número de personas. Te confirmaremos la reserva por correo o por teléfono<?php if ($tel): ?>; si es para hoy o sois más de <?= (int) $aj['max_personas'] ?>, mejor llámanos al <a href="tel:+34<?= e(preg_replace('/\s/', '', $tel)) ?>"><?= e($tel) ?></a><?php endif; ?>.</p>
  <?php if (trim((string) $aj['aviso']) !== ''): ?><p class="aviso"><?= nl2br(e($aj['aviso'])) ?></p><?php endif; ?>
  <?php if (!empty($errores['general'])): ?><p class="aviso error" role="alert"><?= e($errores['general']) ?></p><?php endif; ?>
  <?php if ($errores && empty($errores['general'])): ?><p class="aviso error" role="alert">Revisa los campos marcados, por favor.</p><?php endif; ?>

  <form class="formulario" method="post" action="./" id="form-reserva" novalidate>
    <input type="hidden" name="t" value="<?= $t ?>">
    <input type="hidden" name="f" value="<?= e(firmar('reserva|' . $t)) ?>">
    <div class="campo-trampa" aria-hidden="true"><label>No rellenes este campo <input type="text" name="web" tabindex="-1" autocomplete="off"></label></div>

    <div class="fila3">
      <div class="campo<?= isset($errores['fecha']) ? ' con-error' : '' ?>">
        <label for="fecha">Día</label>
        <input type="date" id="fecha" name="fecha" required value="<?= e($d['fecha']) ?>"
               min="<?= $hoy->format('Y-m-d') ?>" max="<?= $hoy->modify('+' . (int) $aj['dias_max'] . ' days')->format('Y-m-d') ?>">
        <?php if (isset($errores['fecha'])): ?><span class="error-campo"><?= e($errores['fecha']) ?></span><?php endif; ?>
      </div>
      <div class="campo<?= isset($errores['personas']) ? ' con-error' : '' ?>">
        <label for="personas">Personas</label>
        <select id="personas" name="personas" required>
          <?php for ($i = 1; $i <= (int) $aj['max_personas']; $i++): ?>
            <option value="<?= $i ?>"<?= (int) $d['personas'] === $i ? ' selected' : '' ?>><?= $i ?></option>
          <?php endfor; ?>
        </select>
        <?php if (isset($errores['personas'])): ?><span class="error-campo"><?= e($errores['personas']) ?></span><?php endif; ?>
      </div>
      <div class="campo<?= isset($errores['hora']) ? ' con-error' : '' ?>">
        <label for="hora">Hora</label>
        <select id="hora" name="hora" required data-elegida="<?= e($d['hora']) ?>">
          <option value="">Elige hora</option>
          <?php foreach ($todas as $h): ?><option value="<?= e($h) ?>"<?= $d['hora'] === $h ? ' selected' : '' ?>><?= e($h) ?></option><?php endforeach; ?>
        </select>
        <span class="ayuda" id="ayuda-hora" aria-live="polite"></span>
        <?php if (isset($errores['hora'])): ?><span class="error-campo"><?= e($errores['hora']) ?></span><?php endif; ?>
      </div>
    </div>
    <?php if ($zonas_cliente): ?>
    <fieldset class="campo zonas">
      <legend>¿Dónde prefieres sentarte?</legend>
      <div class="opciones-zona">
        <label><input type="radio" name="zona" value=""<?= $d['zona'] === '' ? ' checked' : '' ?>> Me da igual</label>
        <?php foreach ($zonas_cliente as $z): ?><label><input type="radio" name="zona" value="<?= $z ?>"<?= $d['zona'] === $z ? ' checked' : '' ?>> <?= e(ZONAS[$z]) ?></label><?php endforeach; ?>
      </div>
    </fieldset>
    <?php endif; ?>

    <div class="fila2">
      <div class="campo<?= isset($errores['nombre']) ? ' con-error' : '' ?>">
        <label for="nombre">Nombre</label>
        <input type="text" id="nombre" name="nombre" required maxlength="80" autocomplete="name" value="<?= e($d['nombre']) ?>">
        <?php if (isset($errores['nombre'])): ?><span class="error-campo"><?= e($errores['nombre']) ?></span><?php endif; ?>
      </div>
      <div class="campo<?= isset($errores['telefono']) ? ' con-error' : '' ?>">
        <label for="telefono">Teléfono <span class="ayuda">(obligatorio: te llamaremos o escribiremos para confirmar)</span></label>
        <input type="tel" id="telefono" name="telefono" required aria-required="true" minlength="9" maxlength="25" inputmode="tel" autocomplete="tel" placeholder="600 123 456" value="<?= e($d['telefono']) ?>">
        <?php if (isset($errores['telefono'])): ?><span class="error-campo"><?= e($errores['telefono']) ?></span><?php endif; ?>
      </div>
    </div>
    <div class="campo<?= isset($errores['email']) ? ' con-error' : '' ?>">
      <label for="email">Correo electrónico <span class="ayuda">(te enviaremos la confirmación)</span></label>
      <input type="email" id="email" name="email" required maxlength="254" autocomplete="email" value="<?= e($d['email']) ?>">
      <?php if (isset($errores['email'])): ?><span class="error-campo"><?= e($errores['email']) ?></span><?php endif; ?>
    </div>
    <div class="campo">
      <label for="comentarios">Comentarios <span class="ayuda">(opcional: alergias, trona, celebración…)</span></label>
      <textarea id="comentarios" name="comentarios" rows="3" maxlength="500"><?= e($d['comentarios']) ?></textarea>
    </div>

    <div class="campo casilla<?= isset($errores['acepto']) ? ' con-error' : '' ?>">
      <label><input type="checkbox" name="acepto" value="1" required<?= !empty($_POST['acepto']) ? ' checked' : '' ?>>
        He leído la información sobre protección de datos y acepto que se usen mis datos para gestionar esta reserva (y, si indico alergias o intolerancias, solo para atenderme con seguridad).</label>
      <?php if (isset($errores['acepto'])): ?><span class="error-campo"><?= e($errores['acepto']) ?></span><?php endif; ?>
    </div>
    <p class="rgpd">
      <strong>Protección de datos.</strong> Responsable: <?= e(datos_local()['titular'] ?? '') ?: 'el titular de Pepe Payá' ?> (ver <a href="../aviso-legal/">aviso legal</a>).
      Finalidad: gestionar tu reserva y avisarte por correo, teléfono o WhatsApp (incluido un recordatorio el día antes). Base jurídica: tu solicitud (art. 6.1.b RGPD).
      No se ceden a terceros; Hostinger, nuestro proveedor de alojamiento y correo, actúa como encargado del tratamiento.
      Se borran automáticamente <?= (int) cfg('meses_conservacion', 6) ?> meses después de la fecha de la reserva.
      Puedes ejercer tus derechos de acceso, rectificación, supresión y demás escribiendo a <?= e(datos_local()['email_legal'] ?? '') ?: 'nuestro correo' ?>, como se explica en la <a href="../privacidad/">política de privacidad</a>.
    </p>
    <button class="btn btn-vino" type="submit">Solicitar reserva</button>
  </form>
<?php endif; ?>
</main>
<?php pie_publico('../', ['assets/js/reservas.js?v=20261205b']);
