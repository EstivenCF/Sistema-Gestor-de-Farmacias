-- =============================================================================
-- MÓDULO DE CAJA FUNCIONAL (diciembre 2026)
-- Las ventas cobradas en efectivo entran solas a la caja abierta del usuario, la
-- caja se abre y se cierra contando billetes y monedas, y el cierre guarda la
-- diferencia (faltante o sobrante). Seguro de re-ejecutar.
-- (El sistema también crea estas columnas por sí solo la primera vez que se usa Caja.)
-- =============================================================================

ALTER TABLE caja ADD COLUMN IF NOT EXISTS numero_caja VARCHAR(30);
ALTER TABLE caja ADD COLUMN IF NOT EXISTS monto_esperado NUMERIC(12,2);
ALTER TABLE caja ADD COLUMN IF NOT EXISTS diferencia NUMERIC(12,2);
ALTER TABLE pagos ADD COLUMN IF NOT EXISTS id_caja INT REFERENCES caja(id_caja);
ALTER TABLE movimiento_caja ADD COLUMN IF NOT EXISTS id_pago INT REFERENCES pagos(id_pago);
ALTER TABLE movimiento_caja ADD COLUMN IF NOT EXISTS id_devolucion INT REFERENCES devoluciones(id_devolucion);
-- Cobros en efectivo: cuánto entregó el cliente, el vuelto y el desglose de billetes (pago dividido)
ALTER TABLE pagos ADD COLUMN IF NOT EXISTS monto_recibido NUMERIC(12,2);
ALTER TABLE pagos ADD COLUMN IF NOT EXISTS vuelto NUMERIC(12,2) DEFAULT 0;
CREATE TABLE IF NOT EXISTS pago_desglose (
    id_desglose  SERIAL PRIMARY KEY,
    id_pago      INT NOT NULL REFERENCES pagos(id_pago) ON DELETE CASCADE,
    tipo         VARCHAR(10) NOT NULL CHECK (tipo IN ('RECIBIDO', 'VUELTO')),
    denominacion NUMERIC(8,2) NOT NULL CHECK (denominacion > 0),
    cantidad     INT NOT NULL CHECK (cantidad >= 0),
    UNIQUE (id_pago, tipo, denominacion)
);
CREATE INDEX IF NOT EXISTS idx_pago_desglose_pago ON pago_desglose (id_pago);

-- Conteo de billetes y monedas de la apertura y del cierre
CREATE TABLE IF NOT EXISTS caja_desglose (
    id_desglose  SERIAL PRIMARY KEY,
    id_caja      INT NOT NULL REFERENCES caja(id_caja) ON DELETE CASCADE,
    momento      VARCHAR(10) NOT NULL CHECK (momento IN ('APERTURA', 'CIERRE')),
    denominacion NUMERIC(8,2) NOT NULL CHECK (denominacion > 0),
    cantidad     INT NOT NULL CHECK (cantidad >= 0),
    UNIQUE (id_caja, momento, denominacion)
);

CREATE INDEX IF NOT EXISTS idx_pagos_id_caja ON pagos (id_caja);
CREATE INDEX IF NOT EXISTS idx_movimiento_caja_id_caja ON movimiento_caja (id_caja);
CREATE INDEX IF NOT EXISTS idx_caja_usuario_estado ON caja (id_usuario, estado);

-- Reglas que la base misma hace cumplir: una caja abierta por usuario y un
-- nombre de caja no repetido entre las abiertas de una sucursal. Si ya hay datos
-- que las incumplen, solo avisa (cierra las cajas repetidas y vuelve a correr esto).
DO $fix$
BEGIN
    CREATE UNIQUE INDEX IF NOT EXISTS uq_caja_abierta_por_usuario ON caja (id_usuario) WHERE estado = 'ABIERTA';
EXCEPTION WHEN OTHERS THEN
    RAISE NOTICE 'No se pudo crear uq_caja_abierta_por_usuario: %', SQLERRM;
END
$fix$;

DO $fix$
BEGIN
    CREATE UNIQUE INDEX IF NOT EXISTS uq_caja_abierta_nombre ON caja (id_sucursal, lower(numero_caja)) WHERE estado = 'ABIERTA';
EXCEPTION WHEN OTHERS THEN
    RAISE NOTICE 'No se pudo crear uq_caja_abierta_nombre: %', SQLERRM;
END
$fix$;
