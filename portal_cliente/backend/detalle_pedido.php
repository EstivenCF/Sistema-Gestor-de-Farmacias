<?php
// portal_cliente/backend/detalle_pedido.php
// Detalle completo de un pedido del cliente: etapas, resumen de pago,
// productos (con lote y vencimiento), datos de entrega y qué se puede reordenar.
// GET: id_venta
require_once __DIR__ . '/_auth.php';
$id_cliente = portalCliente();
$id_venta = (int) ($_GET['id_venta'] ?? 0);
// PostgreSQL puede entregar los booleanos como true/false o como 't'/'f'.
$esVerdad = fn($v) => $v === true || $v === 1 || $v === '1' || $v === 't' || $v === 'true';

try {
    // El pedido tiene que ser de este cliente.
    $st = $conexion->prepare("
        SELECT v.id_venta, v.numero_documento, v.fecha, v.subtotal, v.itbis_total, v.total, v.tipo_despacho, v.id_sucursal, v.ncf,
               s.nombre AS sucursal, s.direccion AS sucursal_direccion, s.telefono AS sucursal_telefono,
               e.id_entrega, e.numero_seguimiento, e.fecha_pedido, e.fecha_asignada, e.fecha_inicio, e.fecha_entrega_real,
               e.direccion_entrega, e.barrio_entrega, e.ciudad_entrega, e.referencia_entrega, e.costo_entrega, e.observaciones,
               se.nombre AS estado_nombre, r.nombre AS repartidor, veh.tipo AS vehiculo_tipo, veh.placa AS vehiculo_placa
        FROM ventas v
        LEFT JOIN sucursales s ON s.id_sucursal = v.id_sucursal
        LEFT JOIN entregas e ON e.id_venta = v.id_venta
        LEFT JOIN estado_entrega se ON se.id_estado = e.id_estado
        LEFT JOIN repartidores r ON r.id_repartidor = e.id_repartidor
        LEFT JOIN vehiculos veh ON veh.id_vehiculo = e.id_vehiculo
        WHERE v.id_venta = :v AND v.id_cliente = :c");
    $st->execute([':v' => $id_venta, ':c' => $id_cliente]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p) { echo json_encode(['success' => false, 'message' => 'No encontramos ese pedido en tu cuenta.']); exit(); }

    // Productos, agrupados por medicamento (un pedido puede partirse en varios lotes).
    $st = $conexion->prepare("
        SELECT dv.cantidad, dv.precio_unitario, dv.itbis_unitario, dv.subtotal,
               p.id_producto, p.nombre AS nombre_producto, p.imagen_url,
               m.id_medicamento, COALESCE(m.nombre_completo, m.nombre, p.nombre) AS nombre,
               COALESCE(m.requiere_receta, false) AS receta, pr.nombre AS presentacion,
               l.numero_lote, l.fecha_vencimiento
        FROM detalle_venta dv
        JOIN productos p ON p.id_producto = dv.id_producto
        LEFT JOIN medicamentos m ON m.id_producto = p.id_producto
        LEFT JOIN presentaciones pr ON pr.id_presentacion = m.id_presentacion
        LEFT JOIN lotes l ON l.id_lote = dv.id_lote
        WHERE dv.id_venta = :v ORDER BY nombre, l.fecha_vencimiento");
    $st->execute([':v' => $id_venta]);
    $items = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $k = $f['id_producto'];
        if (!isset($items[$k])) {
            $items[$k] = ['id_medicamento' => $f['id_medicamento'] !== null ? (int) $f['id_medicamento'] : null, 'nombre' => $f['nombre'],
                'presentacion' => $f['presentacion'], 'imagen_url' => $f['imagen_url'], 'requiere_receta' => $esVerdad($f['receta']),
                'cantidad' => 0, 'precio_unitario' => (float) $f['precio_unitario'], 'itbis' => 0.0, 'subtotal' => 0.0, 'lotes' => []];
        }
        $items[$k]['cantidad'] += (int) $f['cantidad'];
        $items[$k]['itbis'] += (float) $f['itbis_unitario'];
        $items[$k]['subtotal'] += (float) $f['subtotal'];
        if ($f['numero_lote']) $items[$k]['lotes'][] = ['lote' => $f['numero_lote'], 'vence' => $f['fecha_vencimiento'], 'cantidad' => (int) $f['cantidad']];
    }
    $items = array_values($items);

    // Existencias actuales en la sucursal del pedido, para saber qué se puede reordenar.
    foreach ($items as &$it) {
        $it['stock_actual'] = 0;
        if ($it['id_medicamento'] !== null) {
            $st = $conexion->prepare("
                SELECT COALESCE(SUM(i.cantidad), 0) FROM inventario i JOIN lotes l ON l.id_lote = i.id_lote
                WHERE l.id_medicamento = :m AND i.id_sucursal = :s AND l.estado = 'ACTIVO' AND l.fecha_vencimiento >= CURRENT_DATE");
            $st->execute([':m' => $it['id_medicamento'], ':s' => $p['id_sucursal']]);
            $it['stock_actual'] = (int) $st->fetchColumn();
            $st = $conexion->prepare("SELECT p.precio, COALESCE(m.exento_itbis,false) FROM medicamentos m JOIN productos p ON p.id_producto = m.id_producto WHERE m.id_medicamento = :m");
            $st->execute([':m' => $it['id_medicamento']]);
            $act = $st->fetch(PDO::FETCH_NUM);
            $it['precio_actual'] = $act ? (float) $act[0] : $it['precio_unitario'];
            $it['exento'] = $act ? $esVerdad($act[1]) : false;
        }
    }
    unset($it);

    // Forma de pago: la registrada, o la que el cliente eligió al pedir.
    $pago = null; $pago_pendiente = false;
    $st = $conexion->prepare("SELECT string_agg(mp.nombre, ' + ' ORDER BY pg.id_pago), COALESCE(bool_or(pg.estado = 'PENDIENTE'), false)
                              FROM pagos pg JOIN metodos_pago mp ON mp.id_metodo = pg.id_metodo
                              WHERE pg.id_venta = :v AND pg.estado <> 'ANULADO'");
    try {
        $st->execute([':v' => $id_venta]);
        $fila = $st->fetch(PDO::FETCH_NUM);
        $pago = $fila && $fila[0] ? $fila[0] : null;
        $pago_pendiente = $fila ? filter_var($fila[1], FILTER_VALIDATE_BOOLEAN) : false;
    } catch (PDOException $e) { $pago = null; }
    if (!$pago && preg_match('/Pago: ([^.]+)/', (string) $p['observaciones'], $m)) { $pago = ucfirst(trim($m[1])); $pago_pendiente = true; }

    $p['subtotal'] = (float) $p['subtotal']; $p['itbis_total'] = (float) $p['itbis_total']; $p['total'] = (float) $p['total'];
    $p['costo_entrega'] = (float) $p['costo_entrega'];
    unset($p['observaciones']);

    echo json_encode(['success' => true, 'pedido' => $p, 'items' => $items, 'pago' => $pago, 'pago_pendiente' => $pago_pendiente]);
} catch (PDOException $e) {
    error_log('portal detalle_pedido: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No se pudo cargar el pedido.']);
}
