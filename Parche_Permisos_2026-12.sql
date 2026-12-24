-- =============================================================================
-- PERMISOS 100% DESDE LA BASE DE DATOS (diciembre 2026)
-- Antes, el menú combinaba la base de datos con una tabla fija escrita en
-- frontend/menuprincipal.php; los roles que no estaban en esa tabla (Inventario,
-- Supervisor, Soporte o cualquier rol nuevo) perdían opciones. Ahora todo sale
-- de las tablas permisos / rol_permiso / usuario_permiso.
-- Seguro de re-ejecutar.
-- =============================================================================

CREATE TABLE IF NOT EXISTS migraciones_aplicadas (
    clave VARCHAR(100) PRIMARY KEY,
    aplicada_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 1. Columnas para que la pantalla de permisos se arme sola desde la base
ALTER TABLE permisos ADD COLUMN IF NOT EXISTS etiqueta VARCHAR(100);
ALTER TABLE permisos ADD COLUMN IF NOT EXISTS visible BOOLEAN NOT NULL DEFAULT TRUE;

-- 2. Permisos que el menú pedía y no existían en el catálogo
INSERT INTO permisos (id_modulo, nombre, accion, tipo_accion)
SELECT m.id_modulo, x.nombre, 'ACCESO', 'SUBMODULO'
FROM (VALUES
    ('alertas_stock','Inventario'),
    ('detalle_riesgo_lote','Inventario'),
    ('devoluciones','Inventario'),
    ('diagnostico_causa_raiz','Inventario'),
    ('generar_accion_recuperacion','Inventario'),
    ('laboratorios','Inventario'),
    ('movimientos_inventario','Inventario'),
    ('presentaciones','Inventario'),
    ('principios_activos','Inventario'),
    ('recall','Inventario'),
    ('redistribuir_stock_riesgo','Inventario'),
    ('recepcion','Compras'),
    ('devoluciones_delivery','Envíos'),
    ('movimientos_caja','Caja'),
    ('consulta_usuarios','Administración'),
    ('ofertas','Administración'),
    ('seguros_medicos','Administración'),
    ('rentabilidad_medicamentos','Reportes'),
    ('rotacion_productos','Reportes')
) AS x(nombre, modulo)
JOIN modulos m ON m.nombre = x.modulo OR (x.modulo = 'Envíos' AND m.nombre = 'Delivery')
ON CONFLICT (nombre) DO NOTHING;

-- 3. Nombres que se muestran en la pantalla de permisos
UPDATE permisos p SET etiqueta = e.etiqueta
FROM (VALUES
    ('registrar_venta','Registrar Venta'),
    ('historial_ventas','Historial de Ventas'),
    ('pagos','Pagos'),
    ('facturacion','Facturación'),
    ('medicamentos','Medicamentos'),
    ('categorias','Categorías'),
    ('lotes','Lotes'),
    ('stock','Control de Stock'),
    ('vencimientos','Vencimientos'),
    ('registrar_compra','Registrar Compra'),
    ('historial_compras','Historial de Compras'),
    ('proveedores','Proveedores'),
    ('clientes_lista','Lista de Clientes'),
    ('historial_cliente','Historial'),
    ('agenda','Mi Agenda (repartidor)'),
    ('agendas_repartidores','Agendas de Repartidores (admin)'),
    ('calificaciones_clientes','Calificaciones de Clientes (admin)'),
    ('repartidores','Repartidores'),
    ('entregas','Entregas'),
    ('vehiculos','Vehículos'),
    ('apertura_caja','Apertura de Caja'),
    ('cierre_caja','Cierre de Caja'),
    ('gestion_ropa','Productos'),
    ('tipo_ropa','Tipos'),
    ('marcas','Marcas'),
    ('fabricantes','Fabricantes'),
    ('colores','Colores'),
    ('tallas','Tallas'),
    ('sucursales','Sucursales'),
    ('empresa','Empresa'),
    ('usuarios','Usuarios'),
    ('roles','Roles'),
    ('permisos_usuarios','Permisos de Usuarios'),
    ('desbloqueo_usuarios','Desbloqueo de Usuarios'),
    ('configuracion','Configuración'),
    ('usuarios_clientes','Accesos de Clientes'),
    ('sesiones','Sesiones Activas'),
    ('auditoria','Auditoría'),
    ('logs','Logs'),
    ('reporte_ventas','Reporte de Ventas'),
    ('reporte_inventario','Reporte de Inventario'),
    ('reporte_vencimientos','Reporte de Vencimientos'),
    ('alertas_stock','Alertas de Stock'),
    ('detalle_riesgo_lote','Detalle de Riesgo de Lote'),
    ('devoluciones','Devoluciones (Ventas y Compras)'),
    ('diagnostico_causa_raiz','Diagnóstico de Causa Raíz'),
    ('generar_accion_recuperacion','Generar Acción de Recuperación'),
    ('laboratorios','Laboratorios'),
    ('movimientos_inventario','Movimientos de Inventario'),
    ('presentaciones','Presentaciones'),
    ('principios_activos','Principios Activos'),
    ('recall','Recall de Lotes'),
    ('redistribuir_stock_riesgo','Redistribuir Stock en Riesgo'),
    ('recepcion','Recepción de Compras'),
    ('devoluciones_delivery','Devoluciones de Entrega'),
    ('movimientos_caja','Movimientos de Caja'),
    ('consulta_usuarios','Consulta de Usuarios'),
    ('ofertas','Ofertas'),
    ('seguros_medicos','Seguros Médicos'),
    ('rentabilidad_medicamentos','Rentabilidad de Medicamentos'),
    ('rotacion_productos','Rotación de Productos'),
    ('dashboard','Dashboard')
) AS e(nombre, etiqueta)
WHERE p.nombre = e.nombre AND p.etiqueta IS NULL;

-- 4. Interruptores que no controlan ninguna pantalla se ocultan
UPDATE permisos SET visible = FALSE
WHERE nombre IN ('clientes_lista', 'historial_cliente', 'tracking', 'incidencias_delivery', 'logs');

-- 5. Permisos por defecto de cada rol (solo agrega; no quita nada)
INSERT INTO rol_permiso (id_rol, id_permiso)
SELECT r.id_rol, p.id_permiso FROM roles r, permisos p WHERE r.nombre = 'Administrador'
ON CONFLICT DO NOTHING;

INSERT INTO rol_permiso (id_rol, id_permiso)
SELECT r.id_rol, p.id_permiso FROM roles r, permisos p
WHERE r.nombre = 'Cajero' AND p.nombre IN ('movimientos_caja', 'devoluciones_delivery')
ON CONFLICT DO NOTHING;

INSERT INTO rol_permiso (id_rol, id_permiso)
SELECT r.id_rol, p.id_permiso FROM roles r, permisos p
WHERE r.nombre = 'Inventario' AND p.nombre IN ('presentaciones', 'laboratorios', 'principios_activos', 'movimientos_inventario', 'alertas_stock', 'devoluciones', 'detalle_riesgo_lote', 'generar_accion_recuperacion', 'redistribuir_stock_riesgo', 'diagnostico_causa_raiz', 'recall', 'administracion', 'ofertas')
ON CONFLICT DO NOTHING;

INSERT INTO rol_permiso (id_rol, id_permiso)
SELECT r.id_rol, p.id_permiso FROM roles r, permisos p
WHERE r.nombre = 'Supervisor' AND p.nombre IN ('rentabilidad_medicamentos', 'rotacion_productos')
ON CONFLICT DO NOTHING;

INSERT INTO rol_permiso (id_rol, id_permiso)
SELECT r.id_rol, p.id_permiso FROM roles r, permisos p
WHERE r.nombre = 'Soporte' AND p.nombre = 'consulta_usuarios'
ON CONFLICT DO NOTHING;

-- 6. Todo rol que tenga una opción también tiene su módulo (si no, el módulo
--    entero queda oculto en el menú)
INSERT INTO rol_permiso (id_rol, id_permiso)
SELECT DISTINCT rp.id_rol, m.id_permiso
FROM rol_permiso rp
JOIN permisos p ON p.id_permiso = rp.id_permiso AND p.tipo_accion = 'SUBMODULO'
JOIN permisos m ON m.id_modulo = p.id_modulo AND m.tipo_accion = 'MODULO'
ON CONFLICT DO NOTHING;

-- 7. Permisos personales que solo repetían lo que ya da el rol. Se quitan para
--    que un cambio futuro en el rol sí le llegue al usuario. El acceso real de
--    cada persona no cambia. Se ejecuta una sola vez.
DO $mig$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM migraciones_aplicadas WHERE clave = 'limpiar_overrides_redundantes') THEN
        DELETE FROM usuario_permiso up
        USING usuarios u
        WHERE u.id_usuario = up.id_usuario
          AND up.permitido = EXISTS (SELECT 1 FROM rol_permiso rp
                                     WHERE rp.id_rol = u.id_rol AND rp.id_permiso = up.id_permiso);
        INSERT INTO migraciones_aplicadas (clave) VALUES ('limpiar_overrides_redundantes');
    END IF;
END
$mig$;

-- 8. "Desbloqueo de Usuarios" pasa de Administración a Seguridad (donde aparece
--    ahora en el menú). Se repite la regla 6 para que quien tenga la opción
--    también tenga el módulo Seguridad.
UPDATE permisos
   SET id_modulo = (SELECT id_modulo FROM modulos WHERE nombre = 'Seguridad')
 WHERE nombre = 'desbloqueo_usuarios'
   AND EXISTS (SELECT 1 FROM modulos WHERE nombre = 'Seguridad');

INSERT INTO rol_permiso (id_rol, id_permiso)
SELECT DISTINCT rp.id_rol, m.id_permiso
FROM rol_permiso rp
JOIN permisos p ON p.id_permiso = rp.id_permiso AND p.tipo_accion = 'SUBMODULO'
JOIN permisos m ON m.id_modulo = p.id_modulo AND m.tipo_accion = 'MODULO'
ON CONFLICT DO NOTHING;
