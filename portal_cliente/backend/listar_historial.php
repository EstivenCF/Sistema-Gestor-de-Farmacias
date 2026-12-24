<?php
// portal_cliente/backend/listar_historial.php
// Historial de compras del cliente (a domicilio y retiros), con filtros,
// contadores por estado, totales y paginación.
// GET: q, estado (todos|curso|entregados|cancelados), periodo (6m|12m|todo), sucursal, pagina
require_once __DIR__ . '/_auth.php';
$id_cliente = portalCliente();

$q       = trim((string) ($_GET['q'] ?? ''));
$estado  = (string) ($_GET['estado'] ?? 'todos');
$periodo = (string) ($_GET['periodo'] ?? '6m');
$sucursal = (int) ($_GET['sucursal'] ?? 0);
$pagina  = max(1, (int) ($_GET['pagina'] ?? 1));
$limite  = 6;

// Estado "del pedido": el de la entrega, o RETIRO si fue para recoger en sucursal.
$EST = "CASE WHEN e.id_entrega IS NULL THEN 'RETIRO' ELSE se.nombre END";
$GRUPOS = [
    'curso'      => "('PENDIENTE','ASIGNADA','EN_CAMINO','REPROGRAMADA')",
    'entregados' => "('ENTREGADA','PARCIAL','RETIRO')",
    'cancelados' => "('CANCELADA','FALLIDA')",
];

$from = "FROM ventas v
    LEFT JOIN sucursales s ON s.id_sucursal = v.id_sucursal
    LEFT JOIN entregas e ON e.id_venta = v.id_venta
    LEFT JOIN estado_entrega se ON se.id_estado = e.id_estado
    LEFT JOIN repartidores r ON r.id_repartidor = e.id_repartidor";

$where = "v.id_cliente = :c";
$params = [':c' => $id_cliente];
if ($periodo === '6m')  $where .= " AND v.fecha >= NOW() - INTERVAL '6 months'";
if ($periodo === '12m') $where .= " AND v.fecha >= NOW() - INTERVAL '12 months'";
if ($sucursal > 0) { $where .= " AND v.id_sucursal = :s"; $params[':s'] = $sucursal; }
if ($q !== '') {
    $where .= " AND (v.numero_documento ILIKE :q OR COALESCE(e.numero_seguimiento,'') ILIKE :q OR EXISTS (
        SELECT 1 FROM detalle_venta dq JOIN productos pq ON pq.id_producto = dq.id_producto
        WHERE dq.id_venta = v.id_venta AND pq.nombre ILIKE :q))";
    $params[':q'] = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
}

try {
    // Contadores por grupo (con los filtros de búsqueda, sucursal y período, pero sin el de estado).
    $cont = ['todos' => 0, 'curso' => 0, 'entregados' => 0, 'cancelados' => 0];
    $st = $conexion->prepare("SELECT $EST AS est, COUNT(*) AS n $from WHERE $where GROUP BY 1");
    $st->execute($params);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $cont['todos'] += (int) $f['n'];
        foreach (['curso', 'entregados', 'cancelados'] as $g) {
            if (in_array($f['est'], explode(',', str_replace(["(", ")", "'"], '', $GRUPOS[$g])), true)) $cont[$g] += (int) $f['n'];
        }
    }

    $whereLista = $where;
    if (isset($GRUPOS[$estado])) $whereLista .= " AND ($EST) IN " . $GRUPOS[$estado];

    $stT = $conexion->prepare("SELECT COUNT(*) $from WHERE $whereLista");
    $stT->execute($params);
    $total = (int) $stT->fetchColumn();
    $offset = ($pagina - 1) * $limite;

    $st = $conexion->prepare("
        SELECT v.id_venta, v.numero_documento, v.fecha, v.total, v.tipo_despacho,
               s.nombre AS sucursal, e.numero_seguimiento, ($EST) AS estado, r.nombre AS repartidor
        $from WHERE $whereLista ORDER BY v.fecha DESC, v.id_venta DESC LIMIT $limite OFFSET $offset");
    $st->execute($params);
    $filas = $st->fetchAll(PDO::FETCH_ASSOC);

    // Productos de cada pedido de esta página.
    if ($filas) {
        $ids = implode(',', array_map(fn($f) => (int) $f['id_venta'], $filas));
        $prod = [];
        foreach ($conexion->query("
            SELECT dv.id_venta, p.nombre, SUM(dv.cantidad) AS cant
            FROM detalle_venta dv JOIN productos p ON p.id_producto = dv.id_producto
            WHERE dv.id_venta IN ($ids) GROUP BY dv.id_venta, p.nombre ORDER BY p.nombre")->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $prod[$p['id_venta']][] = ['nombre' => $p['nombre'], 'cantidad' => (int) $p['cant']];
        }
        foreach ($filas as &$f) {
            $f['id_venta'] = (int) $f['id_venta'];
            $f['total'] = (float) $f['total'];
            $f['productos'] = $prod[$f['id_venta']] ?? [];
        }
        unset($f);
    }

    // Resumen general del cliente (sin filtros).
    $st = $conexion->prepare("
        SELECT COUNT(*) AS pedidos,
               COALESCE(SUM(CASE WHEN ($EST) <> 'CANCELADA' THEN v.total ELSE 0 END), 0) AS gastado,
               COUNT(*) FILTER (WHERE ($EST) IN ('ENTREGADA','PARCIAL','RETIRO')) AS entregados,
               COUNT(*) FILTER (WHERE ($EST) IN ('PENDIENTE','ASIGNADA','EN_CAMINO','REPROGRAMADA')) AS activos
        $from WHERE v.id_cliente = :c");
    $st->execute([':c' => $id_cliente]);
    $res = $st->fetch(PDO::FETCH_ASSOC);

    $sucs = $conexion->query("SELECT id_sucursal, nombre FROM sucursales WHERE estado = true ORDER BY id_sucursal")->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'pedidos' => $filas, 'total' => $total, 'pagina' => $pagina,
        'paginas' => max(1, (int) ceil($total / $limite)), 'contadores' => $cont, 'resumen' => [
            'pedidos' => (int) $res['pedidos'], 'gastado' => (float) $res['gastado'],
            'entregados' => (int) $res['entregados'], 'activos' => (int) $res['activos']],
        'sucursales' => $sucs]);
} catch (PDOException $e) {
    error_log('portal historial: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No se pudo cargar tu historial.']);
}
