<?php
// backend/guardar_permisos_rol.php
// Guarda los permisos por defecto de un ROL (tabla rol_permiso) desde la
// pantalla Permisos de Usuarios. Solo el Administrador puede usarlo.
if (session_status() === PHP_SESSION_NONE) { session_start(); }
header('Content-Type: application/json');

require_once 'conexion.php';

if (!isset($_SESSION['id_sesion']) || ($_SESSION['rol'] ?? '') !== 'Administrador') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Solo el Administrador puede cambiar los permisos de un rol']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);
$id_rol = (int) ($input['id_rol'] ?? 0);
$permisos = $input['permisos'] ?? null;
if ($id_rol <= 0 || !is_array($permisos)) {
    echo json_encode(['success' => false, 'message' => 'Datos inválidos']);
    exit();
}

try {
    $stmt = $conexion->prepare("SELECT nombre FROM roles WHERE id_rol = ?");
    $stmt->execute([$id_rol]);
    $nombre_rol = $stmt->fetchColumn();
    if (!$nombre_rol) {
        echo json_encode(['success' => false, 'message' => 'El rol no existe']);
        exit();
    }
    if ($nombre_rol === 'Administrador') {
        echo json_encode(['success' => false, 'message' => 'El rol Administrador siempre tiene acceso a todo']);
        exit();
    }

    $conexion->beginTransaction();

    $mapa = [];
    foreach ($conexion->query("SELECT id_permiso, nombre FROM permisos")->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $mapa[$p['nombre']] = (int) $p['id_permiso'];
    }
    $stmt = $conexion->prepare("SELECT id_permiso FROM rol_permiso WHERE id_rol = ?");
    $stmt->execute([$id_rol]);
    $actuales = array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));

    $ins = $conexion->prepare("INSERT INTO rol_permiso (id_rol, id_permiso) VALUES (?, ?) ON CONFLICT DO NOTHING");
    $del = $conexion->prepare("DELETE FROM rol_permiso WHERE id_rol = ? AND id_permiso = ?");
    $agregados = 0; $quitados = 0;

    foreach ($permisos as $nombre => $valor) {
        if (!isset($mapa[$nombre])) continue;
        $id_p = $mapa[$nombre];
        $quiere = filter_var($valor, FILTER_VALIDATE_BOOLEAN);
        $tiene = isset($actuales[$id_p]);
        if ($quiere && !$tiene) { $ins->execute([$id_rol, $id_p]); $agregados++; }
        elseif (!$quiere && $tiene) { $del->execute([$id_rol, $id_p]); $quitados++; }
    }

    $conexion->commit();
    $total = $agregados + $quitados;
    echo json_encode([
        'success' => true,
        'message' => $total > 0
            ? "Rol {$nombre_rol}: $agregados permisos agregados y $quitados quitados"
            : "El rol {$nombre_rol} ya tenía esos permisos",
    ]);
} catch (Exception $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(['success' => false, 'message' => 'Error al guardar el rol: ' . $e->getMessage()]);
}
