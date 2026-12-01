<?php
/* Pepe Payá · el cliente anula su reserva con el enlace del correo */
declare(strict_types=1);
define('PUBLICA', dirname(__DIR__));
require PUBLICA . '/../privado/lib/inicio.php';
require PRIVADA . '/lib/plantilla.php';

$ficha = (string) ($_GET['r'] ?? $_POST['r'] ?? '');
$r = reserva_por_ficha($ficha);
$hecho = false;
$pasada = $r && ($r['fecha'] . ' ' . $r['hora']) < date('Y-m-d H:i');

if ($r && !$pasada && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && in_array($r['estado'], ['pendiente', 'confirmada'], true)) {
    if (firma_valida('cancelar|' . $r['ficha'], (string) ($_POST['f'] ?? '')) && limite_ok('cancelar|' . huella_ip(), 10, 3600)) {
        $r = cambiar_estado((int) $r['id'], 'cancelada', 'Anulada por el cliente', 'cliente');
        correo_aviso_interno($r, 'cancelada');
        $hecho = true;
    }
}
header('Referrer-Policy: no-referrer');
cabecera_publica('Anular reserva', 'Anular una reserva en Pepe Payá.', '../', 'Anular reserva', false);
?>
<main class="carta reservas" id="contenido">
<?php if (!$r): ?>
  <p class="aviso">No encontramos esta reserva. Puede que el enlace esté incompleto o que la reserva ya se haya borrado. Si tienes dudas, llámanos.</p>
<?php elseif ($hecho || $r['estado'] === 'cancelada'): ?>
  <div class="caja-ok" role="status"><h2>Reserva anulada</h2><p>Tu reserva del <?= e(fecha_larga($r['fecha'])) ?> a las <?= e($r['hora']) ?> está anulada. ¡Gracias por avisar!</p>
  <p><a class="btn btn-vino" href="./">Hacer otra reserva</a></p></div>
<?php elseif ($pasada || !in_array($r['estado'], ['pendiente', 'confirmada'], true)): ?>
  <p class="aviso">Esta reserva ya no se puede anular desde la web (estado: <?= e(mb_strtolower(ESTADOS[$r['estado']] ?? $r['estado'])) ?>).</p>
<?php else: ?>
  <p>Reserva a nombre de <strong><?= e($r['nombre']) ?></strong> para el <strong><?= e(fecha_larga($r['fecha'])) ?></strong> a las <strong><?= e($r['hora']) ?></strong>, <?= (int) $r['personas'] ?> personas.</p>
  <form method="post" action="cancelar.php">
    <input type="hidden" name="r" value="<?= e($r['ficha']) ?>">
    <input type="hidden" name="f" value="<?= e(firmar('cancelar|' . $r['ficha'])) ?>">
    <button class="btn btn-vino" type="submit">Sí, anular mi reserva</button>
  </form>
<?php endif; ?>
</main>
<?php pie_publico('../');
