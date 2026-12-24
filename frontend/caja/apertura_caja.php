<?php
require_once __DIR__ . '/../../backend/conexion.php';
require_once __DIR__ . '/../../backend/caja/_caja.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['id_sesion'])) {
    header("Location: ../index.php");
    exit();
}

$id_usuario = (int) ($_SESSION['usuario_id'] ?? 0);
$es_admin = ($_SESSION['rol'] ?? '') === 'Administrador';
$base_url = '/sistema-gestor-de-farmacias';

$sucursales_usuario = [];
$caja_abierta = null;
$error_bd = null;

try {
    cajaAsegurarEsquema($conexion);

    if ($es_admin) {
        $sucursales_usuario = $conexion->query("SELECT id_sucursal, nombre FROM sucursales WHERE estado = TRUE ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $conexion->prepare("SELECT s.id_sucursal, s.nombre FROM usuarios u JOIN sucursales s ON s.id_sucursal = u.id_sucursal WHERE u.id_usuario = :u");
        $stmt->execute([':u' => $id_usuario]);
        $sucursales_usuario = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $caja_abierta = cajaAbiertaDelUsuario($conexion, $id_usuario);
    if ($caja_abierta) {
        $resumen_abierta = cajaResumen($conexion, (int) $caja_abierta['id_caja']);
    }
} catch (PDOException $e) {
    $error_bd = $e->getMessage();
}
?>
<div class="dashboard-container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="mb-0 text-success">
                <span class="material-symbols-rounded align-middle me-2">lock_open</span>
                Apertura de Caja
            </h2>
            <p class="text-muted mb-0">Cuenta el efectivo con el que empiezas el turno</p>
        </div>
    </div>

    <?php if ($error_bd): ?>
        <div class="alert alert-danger">No se pudo preparar el módulo de caja: <?php echo htmlspecialchars($error_bd); ?></div>
    <?php elseif ($caja_abierta): ?>
        <div class="card mb-3">
            <div class="card-header bg-success text-white">Tu caja abierta</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3"><small class="text-muted d-block">Caja</small><strong><?php echo htmlspecialchars($caja_abierta['numero_caja'] ?? ''); ?></strong></div>
                    <div class="col-md-3"><small class="text-muted d-block">Sucursal</small><strong><?php echo htmlspecialchars($caja_abierta['sucursal_nombre']); ?></strong></div>
                    <div class="col-md-3"><small class="text-muted d-block">Abierta desde</small><strong><?php echo date('d/m/Y H:i', strtotime($caja_abierta['fecha_apertura'])); ?></strong></div>
                    <div class="col-md-3"><small class="text-muted d-block">Fondo inicial</small><strong>RD$ <?php echo number_format($caja_abierta['monto_inicial'], 2); ?></strong></div>
                    <div class="col-md-3"><small class="text-muted d-block">Cobrado en efectivo</small><strong>RD$ <?php echo number_format($resumen_abierta['efectivo_ventas'], 2); ?></strong></div>
                    <div class="col-md-3"><small class="text-muted d-block">Efectivo esperado ahora</small><strong>RD$ <?php echo number_format($resumen_abierta['efectivo_esperado'], 2); ?></strong></div>
                </div>
                <div class="mt-3 d-flex gap-2 flex-wrap">
                    <a href="menuprincipal.php?mod=cierre_caja&id_caja=<?php echo $caja_abierta['id_caja']; ?>" class="btn btn-danger">Cerrar caja</a>
                    <a href="menuprincipal.php?mod=movimientos_caja" class="btn btn-outline-secondary">Ver movimientos</a>
                </div>
                <small class="text-muted d-block mt-3">Solo puedes tener una caja abierta a la vez. Para abrir otra, primero cierra esta.</small>
            </div>
        </div>
    <?php else: ?>
        <div class="row">
            <div class="col-lg-7">
                <div class="card mb-3">
                    <div class="card-header bg-success text-white">Conteo del fondo inicial</div>
                    <div class="card-body">
                        <?php
                        $arqueo_id = 'apertura';
                        include __DIR__ . '/_arqueo.php';
                        ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card mb-3">
                    <div class="card-header bg-success text-white">Abrir nueva caja</div>
                    <div class="card-body">
                        <form id="formAperturaCaja">
                            <div class="mb-3">
                                <label class="form-label fw-bold">Sucursal *</label>
                                <select class="form-select" id="sucursal_id" required>
                                    <?php if (count($sucursales_usuario) !== 1): ?><option value="">Seleccionar</option><?php endif; ?>
                                    <?php foreach ($sucursales_usuario as $suc): ?>
                                        <option value="<?php echo $suc['id_sucursal']; ?>"><?php echo htmlspecialchars($suc['nombre']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">Nombre de la caja *</label>
                                <input type="text" class="form-control" id="numero_caja" maxlength="30" required placeholder="Ej: Caja 1, Principal">
                                <small class="text-muted">Debe ser distinto al de otras cajas abiertas en la sucursal.</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">Fondo inicial</label>
                                <div class="form-control bg-light fw-bold" id="fondo_visible">RD$ 0.00</div>
                                <small class="text-muted">Se calcula con el conteo de la izquierda.</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">Observaciones</label>
                                <textarea class="form-control" id="observaciones" rows="2" maxlength="300"></textarea>
                            </div>
                            <div class="text-end">
                                <button type="submit" class="btn btn-success">Abrir caja</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
const BASE_URL = '<?php echo $base_url; ?>';
const fmtRD = n => 'RD$ ' + n.toLocaleString('es-DO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

document.addEventListener('arqueo:cambio', e => {
    if (e.detail.id !== 'apertura') return;
    const el = document.getElementById('fondo_visible');
    if (el) el.textContent = fmtRD(e.detail.total);
});

document.getElementById('formAperturaCaja')?.addEventListener('submit', function (e) {
    e.preventDefault();
    const sucursal_id = document.getElementById('sucursal_id').value;
    const numero_caja = document.getElementById('numero_caja').value.trim();
    const observaciones = document.getElementById('observaciones').value;
    const total = window.totalArqueo_apertura();
    if (!sucursal_id || !numero_caja) return Swal.fire('Error', 'Sucursal y nombre de la caja son obligatorios', 'error');

    Swal.fire({
        title: 'Confirmar apertura',
        text: `¿Abrir la caja "${numero_caja}" con ${fmtRD(total)}?`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#28a745',
        confirmButtonText: 'Sí, abrir'
    }).then((result) => {
        if (!result.isConfirmed) return;
        fetch(BASE_URL + '/backend/caja/agregar_apertura_caja.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                id_sucursal: sucursal_id,
                numero_caja: numero_caja,
                observaciones: observaciones,
                desglose: window.obtenerDesglose_apertura()
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                Swal.fire('Caja abierta', 'Ya puedes cobrar en efectivo.', 'success').then(() => location.reload());
            } else {
                Swal.fire('Error', data.message || 'No se pudo abrir la caja', 'error');
            }
        })
        .catch(() => Swal.fire('Error', 'Error de conexión con el servidor', 'error'));
    });
});
</script>
