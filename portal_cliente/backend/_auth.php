<?php
// portal_cliente/backend/_auth.php
// Helpers comunes de los endpoints del portal. Se incluye al inicio de
// cada endpoint nuevo: abre la conexión, la sesión del portal (separada
// de la del personal) y deja listas dos funciones.

require_once __DIR__ . '/../../backend/conexion.php';
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/_columnas.php';
portalAsegurarColumnas($conexion);
header('Content-Type: application/json; charset=utf-8');

/** Devuelve el id del cliente con sesión en el portal, o corta con un JSON de error. */
function portalCliente(): int {
    if (empty($_SESSION['id_cliente_portal'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Tu sesión venció. Inicia sesión de nuevo.', 'sesion_vencida' => true]);
        exit();
    }
    return (int) $_SESSION['id_cliente_portal'];
}

/** Sucursal activa que se usa si el navegador no manda una válida. */
function portalSucursalValida(PDO $conexion, int $id_sucursal): int {
    if ($id_sucursal > 0) {
        $st = $conexion->prepare("SELECT id_sucursal FROM sucursales WHERE id_sucursal = :id AND estado = true");
        $st->execute([':id' => $id_sucursal]);
        $ok = $st->fetchColumn();
        if ($ok) return (int) $ok;
    }
    return (int) $conexion->query("SELECT id_sucursal FROM sucursales WHERE estado = true ORDER BY id_sucursal LIMIT 1")->fetchColumn();
}

/** Lee el cuerpo JSON de la petición (array vacío si viene mal). */
function portalJson(): array {
    // Solo se aceptan peticiones JSON reales: un formulario de otro sitio
    // no puede mandar este tipo de contenido sin permiso (evita CSRF).
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === false) {
        echo json_encode(['success' => false, 'message' => 'Petición no válida.']);
        exit();
    }
    $d = json_decode(file_get_contents('php://input'), true);
    return is_array($d) ? $d : [];
}
