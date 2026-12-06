<?php
/* Pepe Payá · «Mi reserva»: el cliente confirma que viene, cambia o anula su reserva con el enlace de su correo */
declare(strict_types=1);
define('PUBLICA', dirname(__DIR__));
require PUBLICA . '/../privado/lib/inicio.php';
require PRIVADA . '/lib/plantilla.php';

$ficha = (string) ($_GET['r'] ?? $_POST['r'] ?? '');
$r = reserva_por_ficha($ficha);
$aj = ajustes_reservas();
$hecho = '';
$errores = [];
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

if ($r && $post) {
    $accion = (string) ($_POST['accion'] ?? '');
    if (!firma_valida('mi-reserva|' . $r['ficha'], (string) ($_POST['f'] ?? '')) || !limite_ok('mi-reserva|' . huella_ip(), 20, 3600)) {
        $errores['general'] = 'No hemos podido guardar el cambio. Recarga la página e inténtalo de nuevo, o llámanos.';
    } elseif ($accion === 'asisto' && $r['estado'] === 'confirmada') {
        bd()->prepare('UPDATE reservas SET asistencia = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $r['id']]);
        $r = reserva((int) $r['id']);
        $hecho = 'asisto';
    } elseif ($accion === 'cambiar' && cliente_puede_cambiar($r, $aj)) {
        $datos = ['fecha' => $_POST['fecha'] ?? '', 'hora' => $_POST['hora'] ?? '', 'personas' => $_POST['personas'] ?? 0, 'zona' => $_POST['zona'] ?? '',
                  'nombre' => $r['nombre'], 'telefono' => $r['telefono'], 'email' => $r['email'], 'comentarios' => $_POST['comentarios'] ?? $r['comentarios']];
        [$d, $errores] = validar_reserva($datos, false, (int) $r['id']);
        if (!$errores) {
            $r = modificar_por_cliente($r, $d);
            anotar('cliente', 'Cambió la reserva #' . $r['id'], $r['fecha'] . ' ' . $r['hora']);
            correo_aviso_interno($r, 'modificada');
            correo_cliente($r, 'modificada');
            $hecho = 'cambiada';
        }
    }
}

$tel = datos_local()['telefono'] ?? '';
$puede = $r && cliente_puede_cambiar($r, $aj);
$zonas_cliente = $aj['zona_cliente'] && count(zonas_local($aj)) > 1 ? zonas_local($aj) : [];
$todas = [];
foreach ($aj['horas'] as $lista) $todas = array_merge($todas, lista_horas((string) $lista));
$todas = array_values(array_unique($todas)); sort($todas);
$hoy = new DateTimeImmutable('today');
$v = $r ? array_replace($r, array_intersect_key($_POST, array_flip(['fecha', 'hora', 'personas', 'zona', 'comentarios']))) : [];
$f = $r ? firmar('mi-reserva|' . $r['ficha']) : '';

header('Referrer-Policy: no-referrer');
cabecera_publica('Mi reserva', 'Consulta, cambia o anula tu reserva en Pepe Payá.', '../', 'Mi reserva', false);
?>
<main class="carta reservas mi-reserva" id="contenido">
<?php if (!$r): ?>
  <p class="aviso">No encontramos esta reserva. Puede que el enlace esté incompleto o que la reserva ya se haya borrado. Si tienes dudas, llámanos<?php if ($tel): ?> al <a href="tel:+34<?= e(preg_replace('/\s/', '', $tel)) ?>"><?= e($tel) ?></a><?php endif; ?>.</p>
<?php else: ?>
  <?php if ($hecho === 'asisto'): ?><div class="caja-ok" role="status"><h2>¡Gracias!</h2><p>Hemos apuntado que vienes. Te esperamos.</p></div><?php endif; ?>
  <?php if ($hecho === 'cambiada'): ?><div class="caja-ok" role="status"><h2>Cambio enviado</h2><p>Lo revisamos y te confirmamos por correo enseguida.</p></div><?php endif; ?>
  <?php if (!empty($errores['general'])): ?><p class="aviso error" role="alert"><?= e($errores['general']) ?></p><?php endif; ?>

  <div class="ficha-cliente">
    <p>Reserva a nombre de <strong><?= e($r['nombre']) ?></strong></p>
    <p><strong><?= e(ucfirst(fecha_larga($r['fecha']))) ?></strong> a las <strong><?= e($r['hora']) ?></strong> · <?= (int) $r['personas'] ?> <?= $r['personas'] == 1 ? 'persona' : 'personas' ?><?= isset(ZONAS[$r['zona']]) ? ' · ' . e(ZONAS[$r['zona']]) : '' ?></p>
    <p>Estado: <strong><?= e(ESTADOS[$r['estado']] ?? $r['estado']) ?></strong><?= $r['estado'] === 'pendiente' ? ' (te confirmaremos por correo)' : '' ?><?= $r['asistencia'] !== '' ? ' · Has confirmado que vienes ✓' : '' ?></p>

    <?php if (in_array($r['estado'], ['pendiente', 'confirmada'], true)): ?>
    <div class="botones-cliente">
      <?php if ($r['estado'] === 'confirmada' && $r['asistencia'] === '' && ($r['fecha'] . ' ' . $r['hora']) > date('Y-m-d H:i')): ?>
      <form method="post" action="mi-reserva.php">
        <input type="hidden" name="r" value="<?= e($r['ficha']) ?>"><input type="hidden" name="f" value="<?= e($f) ?>">
        <button class="btn btn-vino" type="submit" name="accion" value="asisto">Sí, voy</button>
      </form>
      <?php endif; ?>
      <?php if ($puede): ?>
      <form method="get" action="cancelar.php"><input type="hidden" name="r" value="<?= e($r['ficha']) ?>"><button class="btn btn-claro" type="submit">Anular la reserva</button></form>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($puede): ?>
  <details<?= $errores && empty($errores['general']) ? ' open' : '' ?>>
    <summary>Cambiar día, hora o personas</summary>
    <?php if ($errores && empty($errores['general'])): ?><p class="aviso error" role="alert"><?= e(implode(' ', $errores)) ?></p><?php endif; ?>
    <form class="formulario" method="post" action="mi-reserva.php" novalidate>
      <input type="hidden" name="r" value="<?= e($r['ficha']) ?>"><input type="hidden" name="f" value="<?= e($f) ?>"><input type="hidden" name="accion" value="cambiar">
      <div class="fila3">
        <div class="campo"><label for="fecha">Día</label>
          <input type="date" id="fecha" name="fecha" required value="<?= e($v['fecha']) ?>" min="<?= $hoy->format('Y-m-d') ?>" max="<?= $hoy->modify('+' . (int) $aj['dias_max'] . ' days')->format('Y-m-d') ?>"></div>
        <div class="campo"><label for="personas">Personas</label>
          <select id="personas" name="personas"><?php for ($i = 1; $i <= max((int) $aj['max_personas'], (int) $r['personas']); $i++): ?><option value="<?= $i ?>"<?= (int) $v['personas'] === $i ? ' selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
        <div class="campo"><label for="hora">Hora</label>
          <select id="hora" name="hora" data-elegida="<?= e($v['hora']) ?>"><option value="">Elige hora</option>
            <?php foreach ($todas as $h): ?><option value="<?= e($h) ?>"<?= $v['hora'] === $h ? ' selected' : '' ?>><?= e($h) ?></option><?php endforeach; ?></select>
          <span class="ayuda" id="ayuda-hora" aria-live="polite"></span></div>
      </div>
      <?php if ($zonas_cliente): ?>
      <fieldset class="campo zonas"><legend>¿Dónde prefieres sentarte?</legend><div class="opciones-zona">
        <label><input type="radio" name="zona" value=""<?= ($v['zona'] ?? '') === '' ? ' checked' : '' ?>> Me da igual</label>
        <?php foreach ($zonas_cliente as $z): ?><label><input type="radio" name="zona" value="<?= $z ?>"<?= ($v['zona'] ?? '') === $z ? ' checked' : '' ?>> <?= e(ZONAS[$z]) ?></label><?php endforeach; ?>
      </div></fieldset>
      <?php endif; ?>
      <div class="campo"><label for="comentarios">Comentarios <span class="ayuda">(alergias, trona, celebración…)</span></label>
        <textarea id="comentarios" name="comentarios" rows="2" maxlength="500"><?= e($v['comentarios']) ?></textarea></div>
      <p class="ayuda">Al cambiarla, la reserva vuelve a quedar pendiente hasta que te la confirmemos.</p>
      <button class="btn btn-vino" type="submit">Enviar el cambio</button>
    </form>
  </details>
  <?php elseif (in_array($r['estado'], ['pendiente', 'confirmada'], true)): ?>
  <p class="aviso">Queda poco para tu reserva, así que ya no se puede cambiar por la web.<?php if ($tel): ?> Llámanos al <a href="tel:+34<?= e(preg_replace('/\s/', '', $tel)) ?>"><?= e($tel) ?></a> y lo arreglamos.<?php endif; ?></p>
  <?php endif; ?>
<?php endif; ?>
  <p class="rgpd">Tus datos solo se usan para gestionar esta reserva y se borran automáticamente <?= (int) cfg('meses_conservacion', 6) ?> meses después de su fecha. Más información en la <a href="../privacidad/">política de privacidad</a>.</p>
</main>
<?php pie_publico('../', ['assets/js/reservas.js?v=20261205b']);
