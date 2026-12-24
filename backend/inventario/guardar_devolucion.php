<?php
require_once '../conexion.php';
require_once __DIR__ . '/../caja/_caja.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }

header('Content-Type: application/json');

if (!isset($_SESSION['id_sesion'])) {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}
if (!in_array($_SESSION['rol'] ?? '', ['Administrador', 'Inventario'])) {
    echo json_encode(['success' => false, 'message' => 'Sin permisos para editar devoluciones']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$id_devolucion = $input['id_devolucion'] ?? 0;
$id_estado = $input['id_estado'] ?? 0;
$reembolso_efectivo = !empty($input['reembolso_efectivo']);

if (!$id_devolucion || !$id_estado) {
    echo json_encode(['success' => false, 'message' => 'Datos incompletos']);
    exit;
}

$id_usuario = $_SESSION['usuario_id'] ?? ($_SESSION['id_usuario'] ?? 0);
if (!$id_usuario) {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

try {
    cajaAsegurarEsquema($conexion);
    $conexion->beginTransaction();

    // Obtener estado actual
    $stmt = $conexion->prepare("
        SELECT d.id_estado, ed.nombre AS estado_nombre
        FROM devoluciones d JOIN estado_devolucion ed ON ed.id_estado = d.id_estado
        WHERE d.id_devolucion = ?
    ");
    $stmt->execute([$id_devolucion]);
    $actual = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$actual) {
        throw new Exception("Devolución no encontrada");
    }

    // El paso SOLICITADA -> APROBADA/RECHAZADA ya no se hace desde aquí:
    // ese cambio exige una nota de verificación y se hace con los botones
    // "Aprobar"/"Rechazar" (backend/inventario/validar_devolucion.php).
    // Este editor genérico sigue sirviendo para el resto del ciclo
    // (por ejemplo pasar de APROBADA a COMPLETADA, o anular).
    if ($actual['estado_nombre'] === 'SOLICITADA') {
        throw new Exception('Esta devolución todavía está pendiente de verificar — usa los botones "Aprobar" o "Rechazar", no el editor de estado');
    }

    // Actualizar estado
    $stmt = $conexion->prepare("UPDATE devoluciones SET id_estado = ?, aprobado_por = ? WHERE id_devolucion = ?");
    $stmt->execute([$id_estado, $id_usuario, $id_devolucion]);

    // Si el nuevo estado es APROBADA (id_estado = 2 según tu tabla), registrar fecha de aprobación
    if ($id_estado == 2) {
        $stmt = $conexion->prepare("UPDATE devoluciones SET fecha_aprobacion = NOW() WHERE id_devolucion = ?");
        $stmt->execute([$id_devolucion]);
    }
    // Si es COMPLETADA (id_estado = 4), registrar fecha de completada y ajustar inventario (opcional)
    if ($id_estado == 4) {
        $stmt = $conexion->prepare("UPDATE devoluciones SET fecha_completada = NOW() WHERE id_devolucion = ?");
        $stmt->execute([$id_devolucion]);

        // Reembolso en efectivo: sale de la caja abierta del usuario como EGRESO
        if ($reembolso_efectivo && $actual['estado_nombre'] !== 'COMPLETADA') {
            $stmt = $conexion->prepare("SELECT numero_documento, id_venta, id_cliente, id_proveedor FROM devoluciones WHERE id_devolucion = ? FOR UPDATE");
            $stmt->execute([$id_devolucion]);
            $dev = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$dev || empty($dev['id_cliente']) && empty($dev['id_venta']) || !empty($dev['id_proveedor'])) {
                throw new Exception('Solo se puede reembolsar en efectivo una devolución de un cliente.');
            }
            $ya = $conexion->prepare("SELECT 1 FROM movimiento_caja WHERE id_devolucion = ? LIMIT 1");
            $ya->execute([$id_devolucion]);
            if ($ya->fetchColumn()) {
                throw new Exception('Esta devolución ya fue reembolsada en efectivo.');
            }
            $monto_reembolso = cajaMontoReembolsoDevolucion($conexion, (int) $id_devolucion);
            if ($monto_reembolso <= 0) {
                throw new Exception('La devolución no tiene productos con monto para reembolsar.');
            }
            $caja = cajaAbiertaDelUsuario($conexion, (int) $id_usuario);
            if (!$caja) {
                throw new Exception('Para devolver efectivo necesitas tener una caja abierta. Ábrela en Caja > Apertura de Caja.');
            }
            // Con la caja bloqueada, se confirma que hay efectivo suficiente
            $conexion->prepare("SELECT id_caja FROM caja WHERE id_caja = ? FOR UPDATE")->execute([$caja['id_caja']]);
            $resumen = cajaResumen($conexion, (int) $caja['id_caja']);
            if ($monto_reembolso > $resumen['efectivo_esperado'] + 0.009) {
                throw new Exception('La caja solo tiene RD$ ' . number_format($resumen['efectivo_esperado'], 2) . ' en efectivo y el reembolso es de RD$ ' . number_format($monto_reembolso, 2) . '.');
            }
            $conexion->prepare("
                INSERT INTO movimiento_caja (id_caja, tipo, monto, concepto, id_venta, id_devolucion, fecha)
                VALUES (?, 'EGRESO', ?, ?, ?, ?, NOW())
            ")->execute([$caja['id_caja'], $monto_reembolso, 'Reembolso devolución ' . $dev['numero_documento'] . ' (efectivo)', $dev['id_venta'] ?: null, $id_devolucion]);
            $conexion->prepare("UPDATE devoluciones SET monto_reembolso = ? WHERE id_devolucion = ?")->execute([$monto_reembolso, $id_devolucion]);
        }
    }

    $conexion->commit();
    echo json_encode(['success' => true, 'message' => 'Estado actualizado correctamente']);
} catch (Exception $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>