<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
header('Content-Type: application/json');

require_once 'conexion.php';

// Verificar sesión
if (!isset($_SESSION['id_sesion'])) {
    echo json_encode(['success' => false, 'message' => 'Sesión no válida']);
    exit();
}

// Solo el Administrador puede cambiar permisos
if (($_SESSION['rol'] ?? '') !== 'Administrador') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Solo el Administrador puede cambiar permisos']);
    exit();
}

// Obtener datos del POST (JSON)
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    echo json_encode(['success' => false, 'message' => 'Datos inválidos']);
    exit();
}

$id_usuario = isset($input['id_usuario']) ? intval($input['id_usuario']) : 0;
$permisos = isset($input['permisos']) ? $input['permisos'] : [];
$accion = isset($input['accion']) ? $input['accion'] : '';

if ($accion !== 'guardar_permisos' || $id_usuario <= 0) {
    echo json_encode(['success' => false, 'message' => 'Datos inválidos']);
    exit();
}

try {
    $conexion->beginTransaction();
    
    // Obtener todos los permisos disponibles
    $stmt_permisos = $conexion->query("SELECT id_permiso, nombre FROM permisos");
    $todos_permisos = $stmt_permisos->fetchAll(PDO::FETCH_ASSOC);
    
    // Mapear nombres a IDs
    $mapa_permisos = [];
    foreach ($todos_permisos as $p) {
        $mapa_permisos[$p['nombre']] = $p['id_permiso'];
    }
    
    // Se guarda el estado de CADA permiso que llegó, sea true o false (así se puede negar
    // algo que el rol da por defecto). Antes se borraba todo y se reinsertaba en cada guardado,
    // y la auditoría se llenaba de cambios que en realidad no cambiaron nada. Ahora solo se
    // toca lo que de verdad cambió.
    $stmt_actuales = $conexion->prepare("SELECT id_permiso, permitido FROM usuario_permiso WHERE id_usuario = ?");
    $stmt_actuales->execute([$id_usuario]);
    $actuales = [];
    foreach ($stmt_actuales->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $actuales[(int) $fila['id_permiso']] = filter_var($fila['permitido'], FILTER_VALIDATE_BOOLEAN);
    }

    $stmt_insert = $conexion->prepare("INSERT INTO usuario_permiso (id_usuario, id_permiso, permitido) VALUES (?, ?, ?)");
    $stmt_update = $conexion->prepare("UPDATE usuario_permiso SET permitido = ? WHERE id_usuario = ? AND id_permiso = ?");
    $stmt_borrar = $conexion->prepare("DELETE FROM usuario_permiso WHERE id_usuario = ? AND id_permiso = ?");

    // Permisos que el ROL del usuario ya da por defecto: solo se guarda un permiso propio
    // cuando es DISTINTO al del rol. Así, si el rol cambia después, el usuario lo recibe.
    $stmt_rol = $conexion->prepare("SELECT rp.id_permiso FROM rol_permiso rp JOIN usuarios u ON u.id_rol = rp.id_rol WHERE u.id_usuario = ?");
    $stmt_rol->execute([$id_usuario]);
    $del_rol = array_flip(array_map('intval', $stmt_rol->fetchAll(PDO::FETCH_COLUMN)));

    $insertados = 0; $modificados = 0; $quitados = 0;
    $enviados = [];
    foreach ($permisos as $nombre_permiso => $valor) {
        if (!isset($mapa_permisos[$nombre_permiso])) continue;
        $id_permiso = (int) $mapa_permisos[$nombre_permiso];
        $enviados[$id_permiso] = true;
        $nuevo = filter_var($valor, FILTER_VALIDATE_BOOLEAN);
        if ($nuevo === isset($del_rol[$id_permiso])) {
            // Igual que el rol: no hace falta un permiso propio
            if (array_key_exists($id_permiso, $actuales)) { unset($enviados[$id_permiso]); }
            continue;
        }
        if (!array_key_exists($id_permiso, $actuales)) {
            $stmt_insert->execute([$id_usuario, $id_permiso, $nuevo ? 't' : 'f']);
            $insertados++;
        } elseif ($actuales[$id_permiso] !== $nuevo) {
            $stmt_update->execute([$nuevo ? 't' : 'f', $id_usuario, $id_permiso]);
            $modificados++;
        }
    }
    // Lo que el usuario tenía guardado y ya no viene en la lista se quita, como antes.
    foreach ($actuales as $id_permiso => $_) {
        if (!isset($enviados[$id_permiso])) { $stmt_borrar->execute([$id_usuario, $id_permiso]); $quitados++; }
    }
    $total_cambios = $insertados + $modificados + $quitados;

    $conexion->commit();
    
    echo json_encode([
        'success' => true,
        'message' => $total_cambios > 0 ? "$total_cambios permisos actualizados correctamente" : 'No había cambios que guardar',
        'total' => $total_cambios
    ]);
    
} catch (Exception $e) {
    $conexion->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'Error al guardar los permisos: ' . $e->getMessage()
    ]);
}
?>