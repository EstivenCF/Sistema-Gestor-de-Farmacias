<?php
// portal_cliente/backend/crear_pedido.php
// Crea un pedido hecho desde el portal: una venta (con su detalle, inventario
// y movimientos) y, si es a domicilio, su entrega con asignación automática
// de repartidor. Sigue la misma lógica que backend/ventas/procesar_venta.php.
//
// Seguridad: el navegador solo manda QUÉ y CUÁNTO quiere. Los precios, el
// ITBIS, el stock, el lote, el envío y el total se calculan aquí, desde la
// base de datos. Los medicamentos con receta no se venden por este canal.

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/../../backend/delivery/_asignacion_automatica.php';
require_once __DIR__ . '/../../backend/notificaciones/_notificaciones.php';
$id_cliente = portalCliente();
$d = portalJson();

const MAX_LINEAS = 25;
const MAX_CANT_LINEA = 20;
const TASA_ITBIS = 0.18; // igual que procesar_venta.php

// ── 1. Validar lo que mandó el navegador ──
$suc = portalSucursalValida($conexion, (int) ($d['id_sucursal'] ?? 0));
$tipo = ($d['tipo_despacho'] ?? '') === 'RETIRO_PERSONAL' ? 'RETIRO_PERSONAL' : 'DELIVERY';
$metodo = ($d['metodo_pago'] ?? '') === 'TARJETA' ? 'TARJETA' : 'EFECTIVO';
$telefono = preg_replace('/[^0-9+\-\s()]/', '', (string) ($d['telefono'] ?? ''));
$telefono = trim(mb_substr($telefono, 0, 20));
$nota = trim(mb_substr((string) ($d['nota'] ?? ''), 0, 250));
$id_direccion = (int) ($d['id_direccion'] ?? 0);

$items = [];
foreach ((array) ($d['items'] ?? []) as $it) {
    $idm = (int) ($it['id_medicamento'] ?? 0);
    $cant = (int) ($it['cantidad'] ?? 0);
    if ($idm <= 0 || $cant <= 0) continue;
    $items[$idm] = ($items[$idm] ?? 0) + $cant;   // une líneas repetidas
}
if (!$items) { echo json_encode(['success' => false, 'message' => 'Tu carrito está vacío.']); exit(); }
if (count($items) > MAX_LINEAS) { echo json_encode(['success' => false, 'message' => 'El pedido tiene demasiados productos distintos.']); exit(); }
foreach ($items as $cant) {
    if ($cant > MAX_CANT_LINEA) { echo json_encode(['success' => false, 'message' => 'Para más de ' . MAX_CANT_LINEA . ' unidades de un producto, haz el pedido en la sucursal.']); exit(); }
}
if ($tipo === 'DELIVERY' && $telefono === '') { echo json_encode(['success' => false, 'message' => 'Escribe un teléfono de contacto para el repartidor.']); exit(); }

try {
    require_once __DIR__ . '/../../backend/ventas/_esquema_ventas.php';
    try { ventasAsegurarTrigger($conexion); } catch (PDOException $e) { error_log('portal: no se pudo ajustar el trigger de ventas: ' . $e->getMessage()); }
    $conexion->beginTransaction();
    // Un solo pedido a la vez para el número de factura (se libera al terminar la transacción).
    $conexion->query("SELECT pg_advisory_xact_lock(7001)");

    // ── 2. Cliente y dirección (la dirección debe ser suya) ──
    $st = $conexion->prepare("SELECT nombre FROM clientes WHERE id_cliente = :id");
    $st->execute([':id' => $id_cliente]);
    $nombre_cliente = (string) $st->fetchColumn();

    $dir = null; $km = null; $costo_envio = 0.0; $lat = null; $lon = null;
    if ($tipo === 'DELIVERY') {
        $st = $conexion->prepare("
            SELECT d.direccion, d.barrio, d.ciudad, d.referencia, d.latitud, d.longitud
            FROM direcciones d JOIN cliente_direccion cd ON cd.id_direccion = d.id_direccion
            WHERE d.id_direccion = :d AND cd.id_cliente = :c AND d.activo = true");
        $st->execute([':d' => $id_direccion, ':c' => $id_cliente]);
        $dir = $st->fetch(PDO::FETCH_ASSOC);
        if (!$dir) throw new RuntimeException('Elige una dirección de entrega válida.');

        // Mismo cálculo que usa el sistema interno (backend/delivery/_costo_envio.php)
        require_once __DIR__ . '/../../backend/delivery/_costo_envio.php';
        $km = distanciaEnvioKm($conexion, (int) $suc, $id_direccion);
        $costo_envio = costoEnvioOficial($conexion, (int) $suc, $id_direccion);
        if ($km !== null) { $lat = (float) $dir['latitud']; $lon = (float) $dir['longitud']; }
    }

    // ── 3. Productos: precio, receta y lotes (primero vence, primero sale) ──
    $lineas = [];            // filas de detalle_venta
    $subtotal = 0.0; $itbis_total = 0.0; $unidades = 0;
    foreach ($items as $idm => $cant) {
        $st = $conexion->prepare("
            SELECT COALESCE(m.nombre_completo, m.nombre) AS nombre, p.id_producto, p.precio, p.estado,
                   COALESCE(m.exento_itbis, false) AS exento, COALESCE(m.requiere_receta, false) AS receta
            FROM medicamentos m JOIN productos p ON p.id_producto = m.id_producto
            WHERE m.id_medicamento = :m");
        $st->execute([':m' => $idm]);
        $med = $st->fetch(PDO::FETCH_ASSOC);
        if (!$med || !filter_var($med['estado'], FILTER_VALIDATE_BOOLEAN)) throw new RuntimeException('Uno de los productos ya no está disponible.');
        if (filter_var($med['receta'], FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException($med['nombre'] . ' requiere receta médica y no se puede pedir en línea. Pasa por la sucursal.');
        }
        $precio = (float) $med['precio'];
        $exento = filter_var($med['exento'], FILTER_VALIDATE_BOOLEAN);

        $st = $conexion->prepare("
            SELECT l.id_lote, i.cantidad
            FROM inventario i JOIN lotes l ON l.id_lote = i.id_lote
            WHERE l.id_medicamento = :m AND i.id_sucursal = :s AND l.estado = 'ACTIVO'
              AND l.fecha_vencimiento >= CURRENT_DATE AND i.cantidad > 0
            ORDER BY l.fecha_vencimiento ASC, l.id_lote ASC
            FOR UPDATE OF i");
        $st->execute([':m' => $idm, ':s' => $suc]);
        $lotes = $st->fetchAll(PDO::FETCH_ASSOC);
        $disponible = array_sum(array_map(fn($l) => (int) $l['cantidad'], $lotes));
        if ($disponible < $cant) {
            throw new RuntimeException('No hay suficiente stock de ' . $med['nombre'] . ' (quedan ' . $disponible . ').');
        }

        $faltan = $cant;
        foreach ($lotes as $l) {
            if ($faltan <= 0) break;
            $toma = min($faltan, (int) $l['cantidad']);
            $sub = $toma * $precio;
            $itb = $exento ? 0.0 : round($sub * TASA_ITBIS, 2);
            $lineas[] = ['id_lote' => (int) $l['id_lote'], 'id_producto' => (int) $med['id_producto'],
                         'cantidad' => $toma, 'precio' => $precio, 'itbis' => $itb, 'subtotal' => $sub];
            $subtotal += $sub; $itbis_total += $itb; $unidades += $toma;
            $faltan -= $toma;
        }
    }
    $total = round($subtotal + $itbis_total + $costo_envio, 2);

    // ── 4. Número de documento y usuario que "firma" la venta en línea ──
    $ult = $conexion->query("SELECT numero_documento FROM ventas WHERE numero_documento LIKE 'FAC-%' ORDER BY id_venta DESC LIMIT 1")->fetchColumn();
    $num = $ult ? ((int) substr($ult, 4)) + 1 : 1;
    $numero_documento = 'FAC-' . str_pad((string) $num, 6, '0', STR_PAD_LEFT);

    $id_usuario = $conexion->query("SELECT id_usuario FROM usuarios WHERE usuario = 'admin' AND estado = true LIMIT 1")->fetchColumn();
    if (!$id_usuario) $id_usuario = $conexion->query("SELECT id_usuario FROM usuarios WHERE estado = true ORDER BY id_usuario LIMIT 1")->fetchColumn();
    if (!$id_usuario) throw new RuntimeException('El sistema no tiene un usuario activo para registrar el pedido.');

    // ── 5. Venta ──
    $st = $conexion->prepare("
        INSERT INTO ventas (numero_documento, id_usuario, id_cliente, id_sucursal, id_condicion, subtotal, descuento_total,
                            itbis_total, total, es_credito, usa_seguro, monto_cubre_seguro, monto_paga_paciente, tipo_despacho, con_receta)
        VALUES (:n, :u, :c, :s, 1, :sub, 0, :itb, :tot, false, false, 0, :tot, :td, false)
        RETURNING id_venta");
    $st->execute([':n' => $numero_documento, ':u' => $id_usuario, ':c' => $id_cliente, ':s' => $suc,
                  ':sub' => round($subtotal, 2), ':itb' => round($itbis_total, 2), ':tot' => $total, ':td' => $tipo]);
    $id_venta = (int) $st->fetchColumn();

    // El pedido se paga al recibir o retirar: queda un pago PENDIENTE con el método que el cliente eligió.
    // El personal lo confirma desde Ventas > Pagos (si es efectivo, entra a su caja).
    $stM = $conexion->prepare("SELECT id_metodo FROM metodos_pago WHERE nombre ILIKE :n ORDER BY id_metodo LIMIT 1");
    $stM->execute([':n' => $metodo === 'TARJETA' ? 'tarjeta%' : 'efectivo%']);
    $id_metodo_pedido = $stM->fetchColumn();
    if ($id_metodo_pedido) {
        $conexion->prepare("INSERT INTO pagos (id_venta, id_metodo, monto, estado) VALUES (:v, :m, :mo, 'PENDIENTE')")
                 ->execute([':v' => $id_venta, ':m' => (int) $id_metodo_pedido, ':mo' => $total]);
    }

    foreach ($lineas as $ln) {
        $conexion->prepare("
            INSERT INTO detalle_venta (id_venta, id_lote, id_producto, cantidad, precio_unitario, descuento_unitario, itbis_unitario, subtotal)
            VALUES (:v, :l, :p, :q, :pr, 0, :itb, :sub)")
            ->execute([':v' => $id_venta, ':l' => $ln['id_lote'], ':p' => $ln['id_producto'], ':q' => $ln['cantidad'],
                       ':pr' => $ln['precio'], ':itb' => $ln['itbis'], ':sub' => $ln['subtotal'] + $ln['itbis']]);
        $conexion->prepare("UPDATE inventario SET cantidad = cantidad - :q WHERE id_lote = :l AND id_sucursal = :s")
                 ->execute([':q' => $ln['cantidad'], ':l' => $ln['id_lote'], ':s' => $suc]);
        // El movimiento de SALIDA lo registra el trigger de detalle_venta (una sola vez, con el número de factura).
    }

    // ── 6. Entrega a domicilio con asignación automática ──
    $numero_seguimiento = null; $id_entrega = null;
    if ($tipo === 'DELIVERY') {
        $asig = seleccionarRepartidorYVehiculoAutomatico($conexion, $km, true, null, $unidades ?: null, $lat, $lon);
        $id_rep = $asig['id_repartidor'] ?? null;
        $id_veh = $asig['id_vehiculo'] ?? null;
        $estado_ini = $id_rep ? 'ASIGNADA' : 'PENDIENTE';
        $id_grupo = null; $tiempo = null;
        if (!empty($asig['agrupada'])) {
            $tiempo = $asig['tiempo_estimado_minutos_sugerido']; $id_grupo = $asig['id_grupo_entrega'];
        } elseif ($km !== null) {
            $cfgD = obtenerConfigDelivery($conexion);
            $tipoVeh = $asig['tipo_vehiculo'] ?? tiposVehiculoPorDistancia($km, $cfgD)[0];
            $tiempo = calcularTiempoEstimadoMinutos($km, $tipoVeh, $cfgD);
        }
        $st = $conexion->prepare("SELECT id_estado FROM estado_entrega WHERE nombre = :n");
        $st->execute([':n' => $estado_ini]);
        $id_estado = $st->fetchColumn();
        if (!$id_estado) throw new RuntimeException("Falta el estado '$estado_ini' en el sistema de entregas.");

        $fecha_prog = ($id_rep && $tiempo !== null) ? (new DateTime())->modify("+{$tiempo} minutes")->format('Y-m-d H:i:s') : null;
        $numero_seguimiento = 'DEL-' . date('Ymd') . '-' . str_pad((string) $id_venta, 6, '0', STR_PAD_LEFT);
        $obs = 'Pedido en línea. Pago: ' . ($metodo === 'TARJETA' ? 'tarjeta al recibir (datáfono)' : 'efectivo al recibir')
             . ($nota !== '' ? '. Nota del cliente: ' . $nota : '');

        $st = $conexion->prepare("
            INSERT INTO entregas (id_venta, id_cliente, id_sucursal, id_repartidor, id_vehiculo, numero_seguimiento, direccion_entrega,
                                  barrio_entrega, ciudad_entrega, referencia_entrega, telefono_contacto, costo_entrega, creado_por,
                                  cliente_nombre, id_estado, fecha_asignada, fecha_programada, distancia_km, tiempo_estimado_minutos,
                                  latitud_entrega, longitud_entrega, observaciones)
            VALUES (:v, :c, :s, :r, :veh, :seg, :dir, :bar, :ciu, :ref, :tel, :costo, :u, :nom, :est, NOW(), :fp, :km, :t, :lat, :lon, :obs)
            RETURNING id_entrega");
        $st->execute([':v' => $id_venta, ':c' => $id_cliente, ':s' => $suc, ':r' => $id_rep, ':veh' => $id_veh, ':seg' => $numero_seguimiento,
                      ':dir' => mb_substr($dir['direccion'], 0, 200), ':bar' => $dir['barrio'], ':ciu' => $dir['ciudad'], ':ref' => $dir['referencia'],
                      ':tel' => $telefono, ':costo' => $costo_envio, ':u' => $id_usuario, ':nom' => mb_substr($nombre_cliente, 0, 30),
                      ':est' => $id_estado, ':fp' => $fecha_prog, ':km' => $km, ':t' => $tiempo, ':lat' => $lat, ':lon' => $lon, ':obs' => $obs]);
        $id_entrega = (int) $st->fetchColumn();

        if ($id_grupo) {
            $conexion->prepare("UPDATE entregas SET id_grupo_entrega = :g WHERE id_entrega = :id")->execute([':g' => $id_grupo, ':id' => $id_entrega]);
            $conexion->prepare("UPDATE entregas SET id_grupo_entrega = :g WHERE id_entrega = :id AND id_grupo_entrega IS NULL")->execute([':g' => $id_grupo, ':id' => $id_grupo]);
        }
        if ($id_veh) $conexion->prepare("UPDATE vehiculos SET estado = 'EN_USO' WHERE id_vehiculo = :id")->execute([':id' => $id_veh]);

        if ($id_rep) {
            $eta = $fecha_prog ? (new DateTime($fecha_prog))->format('h:i a') : null;
            crearNotificacionCliente($conexion, $id_cliente, $id_entrega, 'ASIGNADA', 'Repartidor asignado a tu pedido',
                "Tu pedido {$numero_seguimiento} ya tiene repartidor asignado." . ($eta ? " Llegaría aproximadamente a las {$eta}." : ''));
        } else {
            crearNotificacionCliente($conexion, $id_cliente, $id_entrega, 'EN_COLA', 'Tu pedido está en cola',
                "Tu pedido {$numero_seguimiento} quedó en la cola de espera. Te avisamos apenas se le asigne un repartidor.");
        }
    }

    $conexion->commit();
    echo json_encode(['success' => true, 'numero_documento' => $numero_documento, 'numero_seguimiento' => $numero_seguimiento,
                      'total' => $total, 'costo_envio' => $costo_envio, 'tipo_despacho' => $tipo]);

} catch (RuntimeException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    error_log('portal crear_pedido: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No pudimos registrar tu pedido. Intenta de nuevo o llama a la farmacia.']);
}
