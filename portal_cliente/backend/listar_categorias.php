<?php
// portal_cliente/backend/listar_categorias.php
// Categorías que tienen al menos un medicamento disponible en la sucursal.
require_once __DIR__ . '/_auth.php';
portalCliente();
$suc = portalSucursalValida($conexion, (int) ($_GET['id_sucursal'] ?? 0));

try {
    $st = $conexion->prepare("
        SELECT c.id_categoria, c.nombre, COUNT(DISTINCT m.id_medicamento) AS total
        FROM categorias c
        JOIN medicamentos m ON m.id_categoria = c.id_categoria
        JOIN productos p ON p.id_producto = m.id_producto AND p.estado = true
        JOIN lotes l ON l.id_medicamento = m.id_medicamento
             AND l.estado = 'ACTIVO' AND l.fecha_vencimiento >= CURRENT_DATE
        JOIN inventario i ON i.id_lote = l.id_lote AND i.id_sucursal = :s AND i.cantidad > 0
        WHERE c.activo = true
        GROUP BY c.id_categoria, c.nombre
        ORDER BY c.nombre");
    $st->execute([':s' => $suc]);
    echo json_encode(['success' => true, 'categorias' => $st->fetchAll(PDO::FETCH_ASSOC)]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'No se pudieron cargar las categorías.']);
}
