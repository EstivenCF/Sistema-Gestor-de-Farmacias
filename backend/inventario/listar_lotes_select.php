<?php
// backend/inventario/listar_lotes_select.php
// Lista corta de lotes para los selectores de Control de Stock (transferir / ajustar)
// y de Retiros (Recall, "agregar lote afectado").
// Devuelve: { success, lotes: [{ id_lote, numero_lote, medicamento_nombre, fecha_vencimiento, cantidad_actual }] }
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

if (!isset($_SESSION['usuario'])) {
    echo json_encode(['success' => false, 'message' => 'Sesión no iniciada']);
    exit();
}

require_once __DIR__ . '/../conexion.php';

try {
    // Todos los lotes que no fueron retirados, del que vence primero al que vence después.
    $sql = "SELECT l.id_lote, l.numero_lote, l.fecha_vencimiento, l.cantidad_actual,
                   COALESCE(m.nombre_completo, m.nombre) AS medicamento_nombre
            FROM lotes l
            JOIN medicamentos m ON m.id_medicamento = l.id_medicamento
            WHERE l.fecha_retiro IS NULL
            ORDER BY medicamento_nombre, l.fecha_vencimiento, l.numero_lote";
    $lotes = $conexion->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'lotes' => $lotes]);
} catch (PDOException $e) {
    error_log('listar_lotes_select: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No se pudieron cargar los lotes.']);
}
