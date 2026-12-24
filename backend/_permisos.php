<?php
// backend/_permisos.php
// NUEVO — hasta ahora, el sistema de "Permisos de Usuario" solo se
// aplicaba para MOSTRAR U OCULTAR enlaces en el menú (menuprincipal.php),
// pero ningún endpoint del backend verificaba el permiso de verdad — el
// único filtro real era estar logueado ($_SESSION['id_sesion']), sin
// importar el rol. Eso significa que, aunque se le quite a un rol el
// acceso a una pantalla desde el menú, cualquier usuario logueado podía
// seguir llamando el endpoint directamente (por la URL, por la consola
// del navegador, etc.) y hacer el cambio de todas formas.
//
// Este helper replica el mismo criterio que ya usa
// frontend/menuprincipal.php (función tienePermisoReal()): primero el
// permiso individual del usuario si existe (tabla usuario_permiso, sea
// true o false), y si no hay uno propio, el valor por defecto de su rol
// (tabla rol_permiso). A diferencia del frontend, aquí NO hay ningún
// arreglo viejo de respaldo — si el permiso no está en el catálogo o no
// hay sesión válida, se niega. Mejor negar por seguridad que dejar pasar
// algo que no se pudo verificar.
function backendTienePermiso(PDO $conexion, string $nombrePermiso): bool
{
    if (!isset($_SESSION['usuario_id'], $_SESSION['id_rol'])) {
        return false;
    }

    // El Administrador siempre tiene acceso (igual que en el menú)
    if (($_SESSION['rol'] ?? '') === 'Administrador') {
        return true;
    }

    $stmt = $conexion->prepare("SELECT id_permiso FROM permisos WHERE nombre = :n");
    $stmt->execute([':n' => $nombrePermiso]);
    $id_permiso = $stmt->fetchColumn();
    if (!$id_permiso) {
        return false; // permiso no cataloged todavía — se niega, no se asume acceso
    }

    $stmt = $conexion->prepare("SELECT permitido FROM usuario_permiso WHERE id_usuario = :u AND id_permiso = :p");
    $stmt->execute([':u' => $_SESSION['usuario_id'], ':p' => $id_permiso]);
    $override = $stmt->fetchColumn();
    if ($override !== false) {
        return filter_var($override, FILTER_VALIDATE_BOOLEAN);
    }

    $stmt = $conexion->prepare("SELECT 1 FROM rol_permiso WHERE id_rol = :r AND id_permiso = :p");
    $stmt->execute([':r' => $_SESSION['id_rol'], ':p' => $id_permiso]);
    return (bool) $stmt->fetchColumn();
}

// Atajo para usar directo en un endpoint: si no tiene el permiso,
// responde el JSON de rechazo y termina la petición ahí mismo.
function exigirPermisoBackend(PDO $conexion, string $nombrePermiso): void
{
    if (!backendTienePermiso($conexion, $nombrePermiso)) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'No tienes permiso para hacer esto']);
        exit();
    }
}
