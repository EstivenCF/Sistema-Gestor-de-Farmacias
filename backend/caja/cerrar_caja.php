<?php
// Cierra una caja con arqueo: el cajero cuenta billetes y monedas, el servidor calcula
// cuánto efectivo debería haber, y guarda el faltante o sobrante.
require_once __DIR__ . '/../conexion.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../_permisos.php';
require_once __DIR__ . '/_caja.php';
exigirPermisoBackend($conexion, 'cierre_caja');
header('Content-Type: application/json');

if (!isset($_SESSION['id_sesion'], $_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
$id_caja = (int) ($data['id_caja'] ?? 0);
$observaciones_cierre = trim($data['observaciones_cierre'] ?? '');
if (!$data || $id_caja <= 0) {
    echo json_encode(['success' => false, 'message' => 'Datos incompletos']);
    exit();
}

[$desglose, $contado] = cajaNormalizarDesglose($data['desglose'] ?? []);

try {
    cajaAsegurarEsquema($conexion);
    $conexion->beginTransaction();

    // FOR UPDATE: nadie puede registrar un cobro en esta caja mientras se cierra
    $stmt = $conexion->prepare("SELECT id_caja, id_usuario, estado FROM caja WHERE id_caja = :c FOR UPDATE");
    $stmt->execute([':c' => $id_caja]);
    $caja = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$caja || $caja['estado'] !== 'ABIERTA') {
        $conexion->rollBack();
        echo json_encode(['success' => false, 'message' => 'La caja no existe o ya está cerrada']);
        exit();
    }
    if ((int) $caja['id_usuario'] !== (int) $_SESSION['usuario_id'] && ($_SESSION['rol'] ?? '') !== 'Administrador') {
        $conexion->rollBack();
        echo json_encode(['success' => false, 'message' => 'Solo quien abrió la caja (o un administrador) puede cerrarla']);
        exit();
    }

    $resumen = cajaResumen($conexion, $id_caja);
    $esperado = $resumen['efectivo_esperado'];
    $diferencia = round($contado - $esperado, 2);

    if (abs($diferencia) >= 0.01 && $observaciones_cierre === '') {
        $conexion->rollBack();
        echo json_encode([
            'success' => false,
            'requiere_observacion' => true,
            'message' => 'Hay una diferencia de RD$ ' . number_format($diferencia, 2) . '. Escribe en observaciones a qué se debe.',
        ]);
        exit();
    }

    $stmt = $conexion->prepare("
        UPDATE caja
           SET fecha_cierre = NOW(), monto_final = :contado, monto_esperado = :esperado,
               diferencia = :dif, estado = 'CERRADA', observaciones_cierre = :obs
         WHERE id_caja = :c
    ");
    $stmt->execute([
        ':contado' => $contado, ':esperado' => $esperado, ':dif' => $diferencia,
        ':obs' => $observaciones_cierre !== '' ? $observaciones_cierre : null, ':c' => $id_caja,
    ]);
    cajaGuardarDesglose($conexion, $id_caja, 'CIERRE', $desglose);
    $conexion->commit();

    echo json_encode([
        'success' => true,
        'esperado' => $esperado,
        'contado' => $contado,
        'diferencia' => $diferencia,
    ]);
} catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(['success' => false, 'message' => 'No se pudo cerrar la caja: ' . $e->getMessage()]);
}
