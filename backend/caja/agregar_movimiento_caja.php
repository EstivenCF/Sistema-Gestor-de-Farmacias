<?php
// Registra un ingreso o egreso MANUAL en la caja abierta del usuario (gastos menores,
// retiros, devoluciones en efectivo, etc.). Los cobros de ventas en efectivo NO se hacen
// aquí: entran solos al registrar la venta.
require_once __DIR__ . '/../conexion.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../_permisos.php';
require_once __DIR__ . '/_caja.php';
exigirPermisoBackend($conexion, 'movimientos_caja');
header('Content-Type: application/json');

if (!isset($_SESSION['id_sesion'], $_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
$id_caja = (int) ($data['id_caja'] ?? 0);
$tipo = $data['tipo'] ?? '';
$monto = round((float) ($data['monto'] ?? 0), 2);
$concepto = trim($data['concepto'] ?? '');

if (!$data || $id_caja <= 0 || $concepto === '') {
    echo json_encode(['success' => false, 'message' => 'Datos incompletos']);
    exit();
}
if (!in_array($tipo, ['INGRESO', 'EGRESO'], true)) {
    echo json_encode(['success' => false, 'message' => 'Tipo inválido']);
    exit();
}
if ($monto <= 0) {
    echo json_encode(['success' => false, 'message' => 'El monto debe ser mayor a 0']);
    exit();
}
if (mb_strlen($concepto) > 200) {
    echo json_encode(['success' => false, 'message' => 'El concepto es muy largo (máximo 200 caracteres)']);
    exit();
}

try {
    cajaAsegurarEsquema($conexion);
    $conexion->beginTransaction();

    $stmt = $conexion->prepare("SELECT id_usuario, estado FROM caja WHERE id_caja = :c FOR UPDATE");
    $stmt->execute([':c' => $id_caja]);
    $caja = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$caja || $caja['estado'] !== 'ABIERTA') {
        $conexion->rollBack();
        echo json_encode(['success' => false, 'message' => 'La caja no existe o no está abierta']);
        exit();
    }
    if ((int) $caja['id_usuario'] !== (int) $_SESSION['usuario_id'] && ($_SESSION['rol'] ?? '') !== 'Administrador') {
        $conexion->rollBack();
        echo json_encode(['success' => false, 'message' => 'Solo puedes registrar movimientos en tu propia caja']);
        exit();
    }

    // Un egreso no puede dejar el efectivo de la caja en negativo
    if ($tipo === 'EGRESO') {
        $resumen = cajaResumen($conexion, $id_caja);
        if ($monto > $resumen['efectivo_esperado'] + 0.001) {
            $conexion->rollBack();
            echo json_encode([
                'success' => false,
                'message' => 'La caja solo tiene RD$ ' . number_format($resumen['efectivo_esperado'], 2) . ' en efectivo.',
            ]);
            exit();
        }
    }

    $stmt = $conexion->prepare("
        INSERT INTO movimiento_caja (id_caja, tipo, monto, concepto, id_venta, fecha)
        VALUES (:c, :t, :m, :concepto, NULL, NOW())
    ");
    $stmt->execute([':c' => $id_caja, ':t' => $tipo, ':m' => $monto, ':concepto' => $concepto]);
    $conexion->commit();

    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(['success' => false, 'message' => 'No se pudo registrar el movimiento: ' . $e->getMessage()]);
}
