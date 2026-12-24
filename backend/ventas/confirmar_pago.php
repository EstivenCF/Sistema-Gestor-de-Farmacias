<?php
// backend/ventas/confirmar_pago.php
// Confirma un pago PENDIENTE (por ejemplo, el de un pedido del portal que el cliente paga al recibir).
// Si el pago es en EFECTIVO, el dinero entra a la caja abierta de quien lo confirma, como cualquier
// otro cobro en efectivo. Si es tarjeta o transferencia, solo se marca como cobrado (y se liga a la
// caja abierta, si hay una, para que salga en el resumen del cierre).

require_once __DIR__ . '/../conexion.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../_permisos.php';
exigirPermisoBackend($conexion, 'pagos');
require_once __DIR__ . '/../caja/_caja.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
$id_pago = (int) ($data['id_pago'] ?? 0);
$referencia = trim((string) ($data['referencia'] ?? ''));
$referencia = $referencia === '' ? null : mb_substr($referencia, 0, 100);

if (!$id_pago) {
    echo json_encode(['success' => false, 'message' => 'ID de pago requerido']);
    exit();
}

try {
    cajaAsegurarEsquema($conexion);
    $conexion->beginTransaction();

    $stmt = $conexion->prepare("
        SELECT p.id_pago, p.id_venta, p.id_metodo, p.monto, p.estado, v.numero_documento
        FROM pagos p JOIN ventas v ON v.id_venta = p.id_venta
        WHERE p.id_pago = :id FOR UPDATE OF p
    ");
    $stmt->execute([':id' => $id_pago]);
    $pago = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$pago) throw new Exception('Pago no encontrado');
    if ($pago['estado'] !== 'PENDIENTE') throw new Exception('Este pago ya no está pendiente (' . $pago['estado'] . ')');

    $es_efectivo = cajaEsMetodoEfectivo($conexion, (int) $pago['id_metodo']);
    $caja = cajaAbiertaDelUsuario($conexion, (int) ($_SESSION['usuario_id'] ?? 0));
    if ($es_efectivo && !$caja) {
        throw new Exception('Para recibir un pago en efectivo necesitas tener una caja abierta. Ábrela en Caja > Apertura de Caja.');
    }

    $conexion->prepare("
        UPDATE pagos
        SET estado = 'COMPLETADO', id_caja = :caja, referencia = COALESCE(:ref, referencia),
            monto_recibido = CASE WHEN :ef THEN monto ELSE monto_recibido END,
            vuelto = CASE WHEN :ef THEN 0 ELSE vuelto END,
            fecha_transaccion = NOW()
        WHERE id_pago = :id
    ")->execute([
        ':caja' => $caja ? (int) $caja['id_caja'] : null,
        ':ref'  => $referencia,
        ':ef'   => $es_efectivo ? 't' : 'f',
        ':id'   => $id_pago,
    ]);

    if ($es_efectivo) {
        cajaRegistrarCobroEfectivo($conexion, (int) $caja['id_caja'], (int) $pago['id_venta'], $id_pago, (float) $pago['monto'], (string) $pago['numero_documento'], 'Cobro');
    }

    $conexion->commit();
    echo json_encode(['success' => true, 'efectivo_en_caja' => $es_efectivo]);
} catch (Exception $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
