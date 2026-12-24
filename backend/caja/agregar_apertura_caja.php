<?php
// Abre una caja. El fondo inicial se calcula en el servidor a partir del conteo de
// billetes y monedas; el usuario es siempre el de la sesión (no el que mande el navegador).
require_once __DIR__ . '/../conexion.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../_permisos.php';
require_once __DIR__ . '/_caja.php';
exigirPermisoBackend($conexion, 'apertura_caja');
header('Content-Type: application/json');

if (!isset($_SESSION['id_sesion'], $_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
$id_usuario = (int) $_SESSION['usuario_id'];
$id_sucursal = (int) ($data['id_sucursal'] ?? 0);
$numero_caja = trim($data['numero_caja'] ?? '');
$observaciones = trim($data['observaciones'] ?? '') ?: null;

if (!$data || $id_sucursal <= 0 || $numero_caja === '') {
    echo json_encode(['success' => false, 'message' => 'Sucursal y número de caja son obligatorios']);
    exit();
}
if (mb_strlen($numero_caja) > 30) {
    echo json_encode(['success' => false, 'message' => 'El nombre de la caja no puede pasar de 30 caracteres']);
    exit();
}

[$desglose, $monto_inicial] = cajaNormalizarDesglose($data['desglose'] ?? []);

try {
    cajaAsegurarEsquema($conexion);

    // Un usuario que no es administrador solo puede abrir caja en su propia sucursal
    if (($_SESSION['rol'] ?? '') !== 'Administrador') {
        $stmt = $conexion->prepare("SELECT id_sucursal FROM usuarios WHERE id_usuario = :u");
        $stmt->execute([':u' => $id_usuario]);
        if ((int) $stmt->fetchColumn() !== $id_sucursal) {
            echo json_encode(['success' => false, 'message' => 'Solo puedes abrir caja en tu sucursal']);
            exit();
        }
    }

    // Una sola caja abierta por usuario
    if (cajaAbiertaDelUsuario($conexion, $id_usuario)) {
        echo json_encode(['success' => false, 'message' => 'Ya tienes una caja abierta. Ciérrala antes de abrir otra.']);
        exit();
    }

    // El nombre de la caja no puede estar en uso (abierta) en esa sucursal
    $stmt = $conexion->prepare("SELECT 1 FROM caja WHERE id_sucursal = :s AND lower(numero_caja) = lower(:n) AND estado = 'ABIERTA'");
    $stmt->execute([':s' => $id_sucursal, ':n' => $numero_caja]);
    if ($stmt->fetchColumn()) {
        echo json_encode(['success' => false, 'message' => "La caja '$numero_caja' ya está abierta en esta sucursal"]);
        exit();
    }

    $conexion->beginTransaction();
    $stmt = $conexion->prepare("
        INSERT INTO caja (id_sucursal, id_usuario, fecha_apertura, monto_inicial, estado, observaciones, numero_caja)
        VALUES (:s, :u, NOW(), :m, 'ABIERTA', :o, :n)
        RETURNING id_caja
    ");
    $stmt->execute([':s' => $id_sucursal, ':u' => $id_usuario, ':m' => $monto_inicial, ':o' => $observaciones, ':n' => $numero_caja]);
    $id_caja = (int) $stmt->fetchColumn();
    cajaGuardarDesglose($conexion, $id_caja, 'APERTURA', $desglose);
    $conexion->commit();

    echo json_encode(['success' => true, 'id_caja' => $id_caja, 'monto_inicial' => $monto_inicial]);
} catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(['success' => false, 'message' => 'No se pudo abrir la caja: ' . $e->getMessage()]);
}
