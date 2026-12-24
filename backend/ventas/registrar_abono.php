<?php
require_once __DIR__ . '/../conexion.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../_permisos.php';
exigirPermisoBackend($conexion, 'pagos');
require_once __DIR__ . '/../caja/_caja.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    echo json_encode(['success' => false, 'message' => 'Datos inválidos']);
    exit();
}

$id_venta = intval($data['id_venta'] ?? 0);
$monto = floatval($data['monto'] ?? 0);
$id_metodo_pago = intval($data['id_metodo_pago'] ?? 0);
$referencia = $data['referencia'] ?? null;
$id_usuario = $_SESSION['id_usuario'] ?? 1;

if ($monto <= 0) {
    echo json_encode(['success' => false, 'message' => 'Monto inválido']);
    exit();
}

try {
    cajaAsegurarEsquema($conexion);
    $conexion->beginTransaction();
    
    // Verificar saldo pendiente
    $stmt = $conexion->prepare("SELECT total, COALESCE(abonos_acumulados,0) as abonos FROM ventas WHERE id_venta = ? FOR UPDATE");
    $stmt->execute([$id_venta]);
    $venta = $stmt->fetch();
    if (!$venta) throw new Exception('Venta no encontrada');
    
    $saldo_pendiente = $venta['total'] - $venta['abonos'];
    if ($monto > $saldo_pendiente) {
        throw new Exception("El monto excede el saldo pendiente (RD$ " . number_format($saldo_pendiente,2) . ")");
    }
    
    // Insertar abono (el trigger se encargará de actualizar ventas y clientes)
    $stmt = $conexion->prepare("
        INSERT INTO abonos_credito (id_venta, monto, id_metodo_pago, referencia, creado_por)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$id_venta, $monto, $id_metodo_pago, $referencia, $id_usuario]);
    
    // Insertar el pago asociado. Si el abono es en efectivo, entra a la caja abierta del usuario.
    $es_efectivo = cajaEsMetodoEfectivo($conexion, $id_metodo_pago);
    $caja_abono = cajaAbiertaDelUsuario($conexion, (int) ($_SESSION['usuario_id'] ?? 0));
    if ($es_efectivo && !$caja_abono) {
        throw new Exception('Para recibir un abono en efectivo necesitas tener una caja abierta. Ábrela en Caja > Apertura de Caja.');
    }
    $stmt = $conexion->prepare("
        INSERT INTO pagos (id_venta, id_metodo, monto, referencia, estado, id_caja)
        VALUES (?, ?, ?, ?, 'COMPLETADO', ?) RETURNING id_pago
    ");
    $stmt->execute([$id_venta, $id_metodo_pago, $monto, $referencia, $caja_abono ? (int) $caja_abono['id_caja'] : null]);
    $id_pago_abono = (int) $stmt->fetchColumn();
    if ($es_efectivo) {
        $stmtDoc = $conexion->prepare("SELECT numero_documento FROM ventas WHERE id_venta = ?");
        $stmtDoc->execute([$id_venta]);
        cajaRegistrarCobroEfectivo($conexion, (int) $caja_abono['id_caja'], $id_venta, $id_pago_abono, $monto, (string) $stmtDoc->fetchColumn(), 'Abono');
    }

    $conexion->commit();
    echo json_encode(['success' => true, 'message' => 'Abono registrado']);
    
} catch (Exception $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>