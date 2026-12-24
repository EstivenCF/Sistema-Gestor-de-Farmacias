<?php
// backend/ventas/_cancelacion.php
// Anula una venta cuando su entrega se CANCELA (por el cliente desde el portal o por el personal).
// Todo ocurre dentro de la transacción de quien la llama: si algo falla, no se cancela nada.
//   - Devuelve al inventario lo que se descontó (con su movimiento de ENTRADA).
//   - Marca la venta como ANULADO.
//   - Pagos PENDIENTES -> ANULADO. Pagos ya cobrados: se devuelven. El efectivo sale de la caja
//     abierta de quien cancela (hace falta una); lo cobrado por tarjeta o transferencia se marca
//     anulado y se informa para que se devuelva por el mismo medio.
//   - Si era a crédito, baja el saldo pendiente del cliente.
// Devuelve un resumen: ['anulada' => bool, 'efectivo_devuelto' => float, 'otros_por_devolver' => float].

require_once __DIR__ . '/../caja/_caja.php';

function anularVentaPorCancelacion(PDO $conexion, int $id_venta, ?int $id_usuario, string $motivo): array
{
    $resumen = ['anulada' => false, 'efectivo_devuelto' => 0.0, 'otros_por_devolver' => 0.0];

    $stmt = $conexion->prepare("SELECT id_venta, numero_documento, id_sucursal, id_cliente, total, es_credito, COALESCE(abonos_acumulados, 0) AS abonos, ncf, estado_fiscal FROM ventas WHERE id_venta = :v FOR UPDATE");
    $stmt->execute([':v' => $id_venta]);
    $v = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$v) throw new Exception('La venta de esta entrega no existe.');
    if ($v['estado_fiscal'] === 'ANULADO') return $resumen;   // ya estaba anulada: no se devuelve nada dos veces
    if (!empty($v['ncf'])) {
        throw new Exception('La venta ya tiene comprobante fiscal (' . $v['ncf'] . '). Debe anularse con una nota de crédito, no cancelando la entrega.');
    }
    if ($v['es_credito'] && (float) $v['abonos'] > 0.009) {
        throw new Exception('La venta es a crédito y ya tiene abonos. Resuélvela con una devolución.');
    }

    // ---- 1. Inventario ----
    $suc = (int) $v['id_sucursal'];
    $stmt = $conexion->prepare("SELECT id_lote, id_producto, id_talla, id_color, cantidad FROM detalle_venta WHERE id_venta = :v");
    $stmt->execute([':v' => $id_venta]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $d) {
        $cant = (int) $d['cantidad'];
        if ($cant <= 0) continue;
        if (!empty($d['id_lote'])) {
            $conexion->prepare("UPDATE inventario SET cantidad = cantidad + :q WHERE id_lote = :l AND id_sucursal = :s")
                ->execute([':q' => $cant, ':l' => (int) $d['id_lote'], ':s' => $suc]);
            $conexion->prepare("INSERT INTO movimiento_inventario (id_lote, id_sucursal, tipo, cantidad, motivo, referencia, id_usuario) VALUES (:l, :s, 'ENTRADA', :q, 'Cancelación de venta', :ref, :u)")
                ->execute([':l' => (int) $d['id_lote'], ':s' => $suc, ':q' => $cant, ':ref' => $v['numero_documento'], ':u' => $id_usuario]);
        } elseif (!empty($d['id_producto'])) {
            $conexion->prepare("
                UPDATE inventario_productos SET cantidad = cantidad + :q
                WHERE id_producto = :p AND id_sucursal = :s
                  AND id_talla IS NOT DISTINCT FROM CAST(:t AS INT) AND id_color IS NOT DISTINCT FROM CAST(:c AS INT)
            ")->execute([':q' => $cant, ':p' => (int) $d['id_producto'], ':s' => $suc, ':t' => $d['id_talla'], ':c' => $d['id_color']]);
            $conexion->prepare("INSERT INTO movimiento_inventario_productos (id_producto, id_sucursal, id_talla, id_color, tipo, cantidad, motivo, referencia, id_usuario) VALUES (:p, :s, CAST(:t AS INT), CAST(:c AS INT), 'ENTRADA', :q, 'Cancelación de venta', :ref, :u)")
                ->execute([':p' => (int) $d['id_producto'], ':s' => $suc, ':t' => $d['id_talla'], ':c' => $d['id_color'], ':q' => $cant, ':ref' => $v['numero_documento'], ':u' => $id_usuario]);
        }
    }

    // ---- 2. Pagos ----
    $conexion->prepare("UPDATE pagos SET estado = 'ANULADO' WHERE id_venta = :v AND estado = 'PENDIENTE'")->execute([':v' => $id_venta]);

    $stmt = $conexion->prepare("
        SELECT p.id_pago, p.monto, mp.nombre AS metodo
        FROM pagos p JOIN metodos_pago mp ON mp.id_metodo = p.id_metodo
        WHERE p.id_venta = :v AND p.estado = 'COMPLETADO' FOR UPDATE OF p
    ");
    $stmt->execute([':v' => $id_venta]);
    $cobrados = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $efectivo = 0.0; $otros = 0.0;
    foreach ($cobrados as $p) {
        if (stripos($p['metodo'], 'efectivo') === 0) $efectivo += (float) $p['monto']; else $otros += (float) $p['monto'];
    }
    if ($efectivo > 0.009) {
        if (!$id_usuario) {
            throw new Exception('Esta venta ya se cobró en efectivo. Pide al personal de la farmacia que la cancele para devolverte el dinero.');
        }
        $caja = cajaAbiertaDelUsuario($conexion, $id_usuario);
        if (!$caja) {
            throw new Exception('Esta venta se cobró en efectivo (RD$ ' . number_format($efectivo, 2) . '). Abre tu caja para registrar la devolución del dinero y vuelve a cancelar.');
        }
        $conexion->prepare("SELECT id_caja FROM caja WHERE id_caja = :c FOR UPDATE")->execute([':c' => $caja['id_caja']]);
        $res = cajaResumen($conexion, (int) $caja['id_caja']);
        if ($efectivo > $res['efectivo_esperado'] + 0.009) {
            throw new Exception('La caja solo tiene RD$ ' . number_format($res['efectivo_esperado'], 2) . ' en efectivo y hay que devolver RD$ ' . number_format($efectivo, 2) . '.');
        }
        $conexion->prepare("INSERT INTO movimiento_caja (id_caja, tipo, monto, concepto, id_venta, fecha) VALUES (:c, 'EGRESO', :m, :con, :v, NOW())")
            ->execute([':c' => $caja['id_caja'], ':m' => round($efectivo, 2), ':con' => 'Devolución por cancelación de ' . $v['numero_documento'] . ' (efectivo)', ':v' => $id_venta]);
    }
    if ($cobrados) {
        $conexion->prepare("UPDATE pagos SET estado = 'ANULADO' WHERE id_venta = :v AND estado = 'COMPLETADO'")->execute([':v' => $id_venta]);
    }

    // ---- 3. Crédito ----
    if ($v['es_credito'] && !empty($v['id_cliente'])) {
        $conexion->prepare("UPDATE clientes SET saldo_pendiente = GREATEST(saldo_pendiente - :m, 0) WHERE id_cliente = :c")
            ->execute([':m' => (float) $v['total'], ':c' => (int) $v['id_cliente']]);
    }

    // ---- 4. La venta ----
    $conexion->prepare("UPDATE ventas SET estado_fiscal = 'ANULADO' WHERE id_venta = :v")->execute([':v' => $id_venta]);

    $resumen['anulada'] = true;
    $resumen['efectivo_devuelto'] = round($efectivo, 2);
    $resumen['otros_por_devolver'] = round($otros, 2);
    return $resumen;
}
