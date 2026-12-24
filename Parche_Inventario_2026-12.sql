-- =============================================================================
-- PARCHE: movimientos de inventario de venta duplicados (diciembre 2026)
-- Seguro de re-ejecutar. (El sistema también arregla el trigger solo la primera vez que se vende.)
-- Haz un respaldo antes de correrlo: el último bloque borra movimientos duplicados.
-- =============================================================================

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

DROP TRIGGER IF EXISTS tg_detalle_venta_ai ON detalle_venta;
CREATE TRIGGER tg_detalle_venta_ai AFTER INSERT ON detalle_venta
FOR EACH ROW EXECUTE FUNCTION trg_venta_actualiza_inventario();


-- =============================================================================
-- MOVIMIENTOS DE VENTA DUPLICADOS (diciembre 2026)
-- Cada venta guardaba dos movimientos de SALIDA por producto: el del trigger (referencia = id de la
-- venta) y el del PHP (referencia = número de factura). Desde ahora solo lo anota el trigger, con el
-- número de factura. Esto borra los duplicados viejos: se quita el del trigger SOLO cuando existe su
-- gemelo con el número de factura (mismo lote, sucursal y cantidad, a menos de 5 segundos).
-- =============================================================================
DO $dedupe$
DECLARE
    v_borrados INT;
BEGIN
    DELETE FROM movimiento_inventario m
    USING ventas v
    WHERE m.motivo = 'Venta' AND m.tipo = 'SALIDA'
      AND m.referencia = v.id_venta::VARCHAR
      AND EXISTS (
          SELECT 1 FROM movimiento_inventario d
          WHERE d.motivo = 'Venta' AND d.tipo = 'SALIDA'
            AND d.referencia = v.numero_documento
            AND d.id_lote = m.id_lote AND d.id_sucursal = m.id_sucursal AND d.cantidad = m.cantidad
            AND d.id_movimiento <> m.id_movimiento
            AND ABS(EXTRACT(EPOCH FROM (d.fecha - m.fecha))) < 5
      );
    GET DIAGNOSTICS v_borrados = ROW_COUNT;
    RAISE NOTICE 'Movimientos de venta duplicados eliminados: %', v_borrados;
END
$dedupe$;
