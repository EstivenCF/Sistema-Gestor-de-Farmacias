<?php
require_once __DIR__ . '/../../backend/conexion.php';
require_once __DIR__ . '/../../backend/caja/_caja.php';

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['id_sesion'])) { header("Location: ../index.php"); exit(); }

$id_usuario = (int) ($_SESSION['usuario_id'] ?? 0);
$es_admin = ($_SESSION['rol'] ?? '') === 'Administrador';
$base_url = '/sistema-gestor-de-farmacias';

$caja = null;
$resumen = null;
$desglose_apertura = [];
$error_bd = null;

try {
    cajaAsegurarEsquema($conexion);

    // Por defecto, la caja abierta del usuario. Un administrador puede cerrar otra con ?id_caja=
    $id_pedido = (int) ($_GET['id_caja'] ?? 0);
    if ($id_pedido > 0) {
        $stmt = $conexion->prepare("
            SELECT c.*, s.nombre AS sucursal_nombre, u.nombre AS cajero
            FROM caja c
            JOIN sucursales s ON s.id_sucursal = c.id_sucursal
            JOIN usuarios u ON u.id_usuario = c.id_usuario
            WHERE c.id_caja = :c AND c.estado = 'ABIERTA'
        ");
        $stmt->execute([':c' => $id_pedido]);
        $caja = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($caja && (int) $caja['id_usuario'] !== $id_usuario && !$es_admin) { $caja = null; }
    } else {
        $propia = cajaAbiertaDelUsuario($conexion, $id_usuario);
        if ($propia) {
            $stmt = $conexion->prepare("SELECT u.nombre FROM usuarios u WHERE u.id_usuario = :u");
            $stmt->execute([':u' => $id_usuario]);
            $propia['cajero'] = $stmt->fetchColumn();
            $caja = $propia;
        }
    }

    if ($caja) {
        $resumen = cajaResumen($conexion, (int) $caja['id_caja']);
        $desglose_apertura = cajaLeerDesglose($conexion, (int) $caja['id_caja'], 'APERTURA');
    }
} catch (PDOException $e) {
    $error_bd = $e->getMessage();
}

$rd = fn($n) => 'RD$ ' . number_format((float) $n, 2);
?>
<div class="dashboard-container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="text-danger mb-0"><span class="material-symbols-rounded align-middle me-2">lock</span>Cierre de Caja</h2>
            <p class="text-muted mb-0">Cuenta el efectivo y compáralo con lo que el sistema espera</p>
        </div>
        <a href="menuprincipal.php?mod=apertura_caja" class="btn btn-secondary">Volver</a>
    </div>

    <?php if ($error_bd): ?>
        <div class="alert alert-danger">No se pudo preparar el módulo de caja: <?php echo htmlspecialchars($error_bd); ?></div>
    <?php elseif (!$caja): ?>
        <div class="alert alert-info">No tienes ninguna caja abierta para cerrar.</div>
    <?php else: ?>
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="card mb-3">
                    <div class="card-header bg-danger text-white">Datos de la caja</div>
                    <div class="card-body">
                        <div class="row g-2">
                            <div class="col-6"><small class="text-muted d-block">Caja</small><strong><?php echo htmlspecialchars($caja['numero_caja'] ?? ''); ?></strong></div>
                            <div class="col-6"><small class="text-muted d-block">Sucursal</small><strong><?php echo htmlspecialchars($caja['sucursal_nombre']); ?></strong></div>
                            <div class="col-6"><small class="text-muted d-block">Cajero</small><strong><?php echo htmlspecialchars($caja['cajero'] ?? ''); ?></strong></div>
                            <div class="col-6"><small class="text-muted d-block">Apertura</small><strong><?php echo date('d/m/Y H:i', strtotime($caja['fecha_apertura'])); ?></strong></div>
                        </div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header bg-danger text-white">Efectivo que debería haber</div>
                    <div class="card-body">
                        <table class="table table-sm mb-0">
                            <tr><td>Fondo inicial</td><td class="text-end"><?php echo $rd($resumen['monto_inicial']); ?></td></tr>
                            <tr><td>+ Ventas cobradas en efectivo</td><td class="text-end"><?php echo $rd($resumen['efectivo_ventas']); ?></td></tr>
                            <tr><td>+ Otros ingresos</td><td class="text-end"><?php echo $rd($resumen['ingresos_manuales']); ?></td></tr>
                            <tr><td>− Egresos</td><td class="text-end"><?php echo $rd($resumen['egresos_manuales']); ?></td></tr>
                            <?php if ($resumen['reembolsos'] > 0): ?>
                            <tr><td>− Reembolsos de devoluciones</td><td class="text-end"><?php echo $rd($resumen['reembolsos']); ?></td></tr>
                            <?php endif; ?>
                            <tr class="table-active"><th>Efectivo esperado</th><th class="text-end"><?php echo $rd($resumen['efectivo_esperado']); ?></th></tr>
                            <?php if ($resumen['efectivo_recibido'] > 0): ?>
                            <tr class="text-muted small"><td colspan="2">En las ventas en efectivo los clientes entregaron <?php echo $rd($resumen['efectivo_recibido']); ?> y se devolvieron <?php echo $rd($resumen['vuelto_entregado']); ?> de vuelto.</td></tr>
                            <?php endif; ?>
                        </table>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header bg-secondary text-white">Cobrado en este turno, por método de pago</div>
                    <div class="card-body">
                        <?php if (empty($resumen['por_metodo'])): ?>
                            <p class="text-muted mb-0">No se ha cobrado ninguna venta en esta caja.</p>
                        <?php else: ?>
                            <table class="table table-sm mb-0">
                                <thead><tr><th>Método</th><th class="text-center">Cobros</th><th class="text-end">Total</th></tr></thead>
                                <tbody>
                                <?php foreach ($resumen['por_metodo'] as $m): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($m['metodo']); ?></td>
                                        <td class="text-center"><?php echo (int) $m['cantidad']; ?></td>
                                        <td class="text-end"><?php echo $rd($m['total']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="table-active"><th colspan="2">Total cobrado</th><th class="text-end"><?php echo $rd($resumen['total_cobrado']); ?></th></tr>
                                </tbody>
                            </table>
                            <small class="text-muted d-block mt-2">Solo el efectivo entra al cajón. Tarjeta y transferencia se cuadran con el datáfono y el banco.</small>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card mb-3">
                    <div class="card-header bg-danger text-white">Conteo del efectivo (arqueo)</div>
                    <div class="card-body">
                        <?php
                        $arqueo_id = 'cierre';
                        $arqueo_esperado = $resumen['efectivo_esperado'];
                        $arqueo_inicial = [];
                        include __DIR__ . '/_arqueo.php';
                        ?>
                    </div>
                </div>
                <div class="card">
                    <div class="card-body">
                        <input type="hidden" id="id_caja" value="<?php echo (int) $caja['id_caja']; ?>">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Observaciones de cierre <span id="obs_oblig" class="text-danger d-none">(obligatorio: hay diferencia)</span></label>
                            <textarea class="form-control" id="observaciones_cierre" rows="2" maxlength="300"></textarea>
                        </div>
                        <button type="button" class="btn btn-danger w-100" id="btnCerrarCaja">Cerrar caja</button>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
const BASE_URL = '<?php echo $base_url; ?>';
const ESPERADO = <?php echo $resumen ? json_encode((float) $resumen['efectivo_esperado']) : '0'; ?>;
const fmtRD = n => 'RD$ ' + n.toLocaleString('es-DO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

// Si hay diferencia, las observaciones son obligatorias
document.addEventListener('arqueo:cambio', e => {
    if (e.detail.id !== 'cierre') return;
    const hayDif = Math.abs(Math.round((e.detail.total - ESPERADO) * 100)) >= 1;
    document.getElementById('obs_oblig')?.classList.toggle('d-none', !hayDif);
});

document.getElementById('btnCerrarCaja')?.addEventListener('click', function () {
    const id_caja = document.getElementById('id_caja').value;
    const contado = window.totalArqueo_cierre();
    const dif = Math.round((contado - ESPERADO) * 100) / 100;
    const observaciones_cierre = document.getElementById('observaciones_cierre').value.trim();

    if (contado === 0 && ESPERADO > 0 &&
        !confirm('No contaste ningún billete ni moneda, pero el sistema espera ' + fmtRD(ESPERADO) + '. ¿Cerrar así?')) return;
    if (dif !== 0 && observaciones_cierre === '') {
        document.getElementById('observaciones_cierre').focus();
        return Swal.fire('Falta una explicación', 'Hay una diferencia de ' + fmtRD(dif) + '. Escribe en observaciones a qué se debe.', 'warning');
    }

    const msgDif = dif === 0 ? 'La caja cuadra.' : (dif > 0 ? 'Sobrante: ' : 'Faltante: ') + fmtRD(Math.abs(dif));
    Swal.fire({
        title: '¿Cerrar caja?',
        html: 'Contado: <b>' + fmtRD(contado) + '</b><br>Esperado: <b>' + fmtRD(ESPERADO) + '</b><br>' + msgDif + '<br><small>Esta acción no se puede deshacer.</small>',
        icon: dif === 0 ? 'question' : 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        confirmButtonText: 'Sí, cerrar'
    }).then((result) => {
        if (!result.isConfirmed) return;
        fetch(BASE_URL + '/backend/caja/cerrar_caja.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                id_caja: id_caja,
                desglose: window.obtenerDesglose_cierre(),
                observaciones_cierre: observaciones_cierre
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const txt = data.diferencia == 0 ? 'La caja cuadró.' :
                    (data.diferencia > 0 ? 'Sobrante de ' : 'Faltante de ') + fmtRD(Math.abs(data.diferencia));
                Swal.fire('Caja cerrada', txt, 'success').then(() => location.href = BASE_URL + '/frontend/menuprincipal.php?mod=apertura_caja');
            } else {
                Swal.fire('Error', data.message || 'No se pudo cerrar la caja', 'error');
            }
        })
        .catch(() => Swal.fire('Error', 'Error de conexión', 'error'));
    });
});
</script>
