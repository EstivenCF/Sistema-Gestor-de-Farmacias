<?php
// portal_cliente/backend/listar_catalogo.php
// Catálogo en línea: medicamentos con stock real (lotes activos, no
// vencidos) en la sucursal elegida. Filtros: texto, categoría, página.
require_once __DIR__ . '/_auth.php';
portalCliente();

$suc    = portalSucursalValida($conexion, (int) ($_GET['id_sucursal'] ?? 0));
$q      = trim((string) ($_GET['q'] ?? ''));
$cat    = (int) ($_GET['categoria'] ?? 0);
$pagina = max(1, (int) ($_GET['pagina'] ?? 1));
$limite = 12;
$offset = ($pagina - 1) * $limite;

$where = "l.estado = 'ACTIVO' AND l.fecha_vencimiento >= CURRENT_DATE AND i.cantidad > 0 AND p.estado = true";
$params = [':s' => $suc];
if ($cat > 0) { $where .= " AND m.id_categoria = :cat"; $params[':cat'] = $cat; }
if ($q !== '') {
    $where .= " AND (COALESCE(m.nombre_completo, m.nombre) ILIKE :q OR c.nombre ILIKE :q OR COALESCE(m.descripcion,'') ILIKE :q)";
    $params[':q'] = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
}

$from = "FROM medicamentos m
    JOIN productos p ON p.id_producto = m.id_producto
    JOIN lotes l ON l.id_medicamento = m.id_medicamento
    JOIN inventario i ON i.id_lote = l.id_lote AND i.id_sucursal = :s
    LEFT JOIN categorias c ON c.id_categoria = m.id_categoria
    LEFT JOIN presentaciones pr ON pr.id_presentacion = m.id_presentacion
    WHERE $where";

try {
    $stT = $conexion->prepare("SELECT COUNT(DISTINCT m.id_medicamento) $from");
    $stT->execute($params);
    $total = (int) $stT->fetchColumn();

    $st = $conexion->prepare("
        SELECT m.id_medicamento, COALESCE(m.nombre_completo, m.nombre) AS nombre, m.concentracion,
               c.nombre AS categoria, m.id_categoria, pr.nombre AS presentacion,
               p.precio, COALESCE(m.exento_itbis, false) AS exento_itbis,
               COALESCE(m.requiere_receta, false) AS requiere_receta,
               p.imagen_url, SUM(i.cantidad) AS stock
        $from
        GROUP BY m.id_medicamento, m.nombre_completo, m.nombre, m.concentracion, c.nombre, m.id_categoria,
                 pr.nombre, p.precio, m.exento_itbis, m.requiere_receta, p.imagen_url
        ORDER BY nombre
        LIMIT $limite OFFSET $offset");
    $st->execute($params);
    $items = $st->fetchAll(PDO::FETCH_ASSOC);
    foreach ($items as &$it) {
        $it['id_medicamento']  = (int) $it['id_medicamento'];
        $it['precio']          = (float) $it['precio'];
        $it['stock']           = (int) $it['stock'];
        $it['exento_itbis']    = filter_var($it['exento_itbis'], FILTER_VALIDATE_BOOLEAN);
        $it['requiere_receta'] = filter_var($it['requiere_receta'], FILTER_VALIDATE_BOOLEAN);
    }
    unset($it);

    echo json_encode(['success' => true, 'items' => $items, 'total' => $total, 'pagina' => $pagina,
                      'paginas' => max(1, (int) ceil($total / $limite)), 'id_sucursal' => $suc]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'No se pudo cargar el catálogo.']);
}
