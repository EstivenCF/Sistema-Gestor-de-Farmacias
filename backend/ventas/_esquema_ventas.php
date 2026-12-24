<?php
// backend/ventas/_esquema_ventas.php
// Deja bien puesto el trigger que anota la SALIDA de inventario cuando se inserta una línea de venta.
//
// Antes, cada venta registraba DOS movimientos de salida por producto: uno lo creaba el trigger
// (con el id de la venta como referencia) y otro el PHP (con el número de factura). Ahora SOLO lo crea
// el trigger, y usa el número de factura como referencia; el PHP ya no inserta ese movimiento.
// Esta función corrige el trigger en la base en vivo la primera vez que se vende (es seguro llamarla
// muchas veces). El mismo código está en Farmacia.sql y en Parche_Inventario_2026-12.sql.

function ventasAsegurarTrigger(PDO $conexion): void
{
    static $hecho = false;
    if ($hecho) return;

    $ok = $conexion->query("
        SELECT EXISTS (SELECT 1 FROM pg_proc WHERE proname = 'trg_venta_actualiza_inventario' AND prosrc LIKE '%numero_documento%')
           AND EXISTS (SELECT 1 FROM pg_trigger WHERE tgname = 'tg_detalle_venta_ai' AND NOT tgisinternal)
    ")->fetchColumn();

    if (!filter_var($ok, FILTER_VALIDATE_BOOLEAN)) {
        $conexion->exec(<<<'SQL'
CREATE OR REPLACE FUNCTION trg_venta_actualiza_inventario()
RETURNS TRIGGER AS $$
DECLARE
    v_usuario INT;
    v_sucursal INT;
    v_numero_documento VARCHAR(100);
    v_estado_lote VARCHAR(20);
    v_cantidad_actual INTEGER;
BEGIN
    IF NEW.cantidad <= 0 THEN
        RAISE EXCEPTION 'Cantidad inválida en venta';
    END IF;

    SELECT id_usuario, id_sucursal, numero_documento INTO v_usuario, v_sucursal, v_numero_documento
    FROM ventas WHERE id_venta = NEW.id_venta;

    IF NEW.id_lote IS NOT NULL THEN
        -- Solo valida el stock (el PHP es quien lo descuenta) y anota el movimiento, una sola vez
        SELECT l.estado, i.cantidad INTO v_estado_lote, v_cantidad_actual
        FROM lotes l
        JOIN inventario i ON l.id_lote = i.id_lote AND i.id_sucursal = v_sucursal
        WHERE l.id_lote = NEW.id_lote;

        IF NOT FOUND THEN
            RAISE EXCEPTION 'El lote % no tiene inventario en la sucursal %', NEW.id_lote, v_sucursal;
        END IF;

        IF v_estado_lote != 'ACTIVO' THEN
            RAISE EXCEPTION 'Lote no disponible (Estado: %)', v_estado_lote;
        END IF;

        IF v_cantidad_actual < NEW.cantidad THEN
            RAISE EXCEPTION 'Stock insuficiente. Disponible: %, requerido: %', v_cantidad_actual, NEW.cantidad;
        END IF;

        INSERT INTO movimiento_inventario (id_lote, id_sucursal, tipo, cantidad, motivo, referencia, id_usuario)
        VALUES (NEW.id_lote, v_sucursal, 'SALIDA', NEW.cantidad, 'Venta', COALESCE(v_numero_documento, NEW.id_venta::VARCHAR), v_usuario);
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
        $conexion->exec("DROP TRIGGER IF EXISTS tg_detalle_venta_ai ON detalle_venta");
        $conexion->exec("CREATE TRIGGER tg_detalle_venta_ai AFTER INSERT ON detalle_venta FOR EACH ROW EXECUTE FUNCTION trg_venta_actualiza_inventario()");
    }
    $hecho = true;
}
