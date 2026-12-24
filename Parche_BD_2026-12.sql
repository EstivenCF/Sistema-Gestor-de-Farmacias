-- =============================================================================
-- CORRECCIONES DE AUDITORÍA (diciembre 2026)
-- Seguro de re-ejecutar: todo usa IF NOT EXISTS o revisa antes de actuar, y lo
-- que no se puede aplicar (por datos existentes) solo avisa con un NOTICE.
-- =============================================================================

CREATE TABLE IF NOT EXISTS migraciones_aplicadas (
    clave VARCHAR(100) PRIMARY KEY,
    aplicada_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 1. Contraseñas con hash (usuarios del sistema y clientes del portal).
--    Convierte solo las que todavía están en texto plano. El login usa
--    password_verify(), que acepta estos hashes.
DO $fix$
BEGIN
    BEGIN
        CREATE EXTENSION IF NOT EXISTS pgcrypto;
    EXCEPTION WHEN OTHERS THEN
        RAISE NOTICE 'No se pudo activar pgcrypto (%). Las contraseñas en texto plano no se tocaron.', SQLERRM;
        RETURN;
    END;
    UPDATE usuarios
       SET contrasena = crypt(contrasena, gen_salt('bf', 10))
     WHERE contrasena IS NOT NULL AND contrasena !~ '^\$2[abxy]\$';
    UPDATE clientes
       SET contrasena_portal = crypt(contrasena_portal, gen_salt('bf', 10))
     WHERE contrasena_portal IS NOT NULL AND contrasena_portal !~ '^\$2[abxy]\$';
END
$fix$;

-- 2. Índices en llaves foráneas que no tenían uno
DO $fix$
DECLARE r RECORD;
BEGIN
    FOR r IN SELECT * FROM (VALUES
        ('abonos_credito','creado_por'),
        ('abonos_credito','id_metodo_pago'),
        ('accion_recuperacion','creado_por'),
        ('accion_recuperacion','id_accion_previa'),
        ('accion_recuperacion','id_descuento'),
        ('accion_recuperacion','id_movimiento'),
        ('accion_recuperacion','id_sucursal_destino'),
        ('accion_recuperacion','id_sucursal_origen'),
        ('accion_recuperacion','responsable'),
        ('acumulacion_puntos','id_cliente'),
        ('acumulacion_puntos','id_venta'),
        ('agenda_delivery','creado_por'),
        ('agenda_delivery','id_vehiculo'),
        ('alertas_sanitarias','creado_por'),
        ('aprobacion_descuento','id_aprobador'),
        ('aprobacion_descuento','id_descuento'),
        ('aprobacion_descuento','id_solicitante'),
        ('aprobacion_descuento','id_venta'),
        ('aseguradoras','creado_por'),
        ('aseguradoras','modificado_por'),
        ('auditoria_cambios','id_usuario'),
        ('autorizaciones_seguro','autorizado_por'),
        ('autorizaciones_seguro','id_aseguradora'),
        ('autorizaciones_seguro','id_medicamento'),
        ('autorizaciones_seguro','id_poliza'),
        ('autorizaciones_seguro','solicitado_por'),
        ('bitacora_repartidor','creado_por'),
        ('bitacora_repartidor','id_repartidor'),
        ('caja','id_sucursal'),
        ('caja','id_usuario'),
        ('calificaciones_entrega','id_entrega'),
        ('calificaciones_entrega','respondido_por'),
        ('calificaciones_entrega','verificada_por'),
        ('casos_atencion_cliente','asignado_a'),
        ('categoria_presentacion','id_presentacion'),
        ('cliente_correo','id_correo'),
        ('cliente_direccion','id_direccion'),
        ('cliente_telefono','id_telefono'),
        ('clientes','id_nivel'),
        ('comisiones','id_usuario'),
        ('comisiones','id_venta'),
        ('compras','id_estado'),
        ('compras','id_proveedor'),
        ('compras','id_sucursal'),
        ('compras','id_usuario'),
        ('conciliacion_entrega','validado_por'),
        ('config_comisiones','id_rol'),
        ('config_itbis','modificado_por'),
        ('configuracion_credito','modificado_por'),
        ('cupones','id_cliente_especifico'),
        ('cupones','id_descuento'),
        ('descuento_categoria','id_categoria'),
        ('descuento_cliente','id_cliente'),
        ('descuento_medicamento','id_medicamento'),
        ('descuento_uso','id_descuento'),
        ('descuento_uso','id_venta'),
        ('descuentos','creado_por'),
        ('descuentos','id_tipo_descuento'),
        ('descuentos','modificado_por'),
        ('detalle_compra','id_color'),
        ('detalle_compra','id_compra'),
        ('detalle_compra','id_lote'),
        ('detalle_compra','id_medicamento'),
        ('detalle_compra','id_producto'),
        ('detalle_compra','id_talla'),
        ('detalle_conciliacion','id_lote'),
        ('detalle_conciliacion','id_producto'),
        ('detalle_despacho','id_lote'),
        ('detalle_despacho','id_producto'),
        ('detalle_devolucion','id_devolucion'),
        ('detalle_devolucion','id_lote'),
        ('detalle_factura_seguro','id_cliente'),
        ('detalle_factura_seguro','id_pago'),
        ('detalle_factura_seguro','id_venta'),
        ('detalle_orden_compra','id_medicamento'),
        ('detalle_venta','id_color'),
        ('detalle_venta','id_lote'),
        ('detalle_venta','id_producto'),
        ('detalle_venta','id_talla'),
        ('devoluciones','aprobado_por'),
        ('devoluciones','id_alerta'),
        ('devoluciones','id_cliente'),
        ('devoluciones','id_estado'),
        ('devoluciones','id_motivo'),
        ('devoluciones','id_motivo_devolucion_delivery'),
        ('devoluciones','id_proveedor'),
        ('devoluciones','id_sucursal'),
        ('devoluciones','id_tipo'),
        ('devoluciones','id_usuario'),
        ('devoluciones','id_venta'),
        ('empresa_correo','id_correo'),
        ('empresa_direccion','id_direccion'),
        ('empresa_telefono','id_telefono'),
        ('entregas','creado_por'),
        ('entregas','id_cliente'),
        ('entregas','id_motivo_cancelacion'),
        ('entregas','id_sucursal'),
        ('entregas','id_vehiculo'),
        ('entregas','modificado_por'),
        ('facturas_seguro','creado_por'),
        ('facturas_seguro','id_aseguradora'),
        ('facturas_seguro','modificado_por'),
        ('gastos_repartidor','id_repartidor'),
        ('gastos_repartidor','reembolsado_por'),
        ('historial_accesos','id_usuario'),
        ('historial_backup','realizado_por'),
        ('historial_credito_cliente','creado_por'),
        ('historial_credito_cliente','id_venta'),
        ('historial_entrega','id_entrega'),
        ('historial_entrega','id_estado'),
        ('historial_entrega','id_usuario'),
        ('historial_estado_lote','id_usuario'),
        ('historial_limites_descuento','id_limite'),
        ('historial_limites_descuento','id_rol'),
        ('historial_limites_descuento','modificado_por'),
        ('historial_reportes','id_reporte'),
        ('incidencias_entrega','id_tipo_incidencia'),
        ('incidencias_entrega','reportado_por'),
        ('incidencias_entrega','resuelto_por'),
        ('inventario','id_sucursal'),
        ('inventario_productos','id_color'),
        ('inventario_productos','id_sucursal'),
        ('inventario_productos','id_talla'),
        ('limite_descuento_rol','aprobador_requerido'),
        ('limite_descuento_rol','creado_por'),
        ('limite_descuento_rol','id_rol'),
        ('limite_descuento_rol','modificado_por'),
        ('limites_credito_cliente','actualizado_por'),
        ('lotes','id_medicamento'),
        ('lotes','registro_por'),
        ('medicamento_principio','id_principio'),
        ('medicamentos','id_laboratorio'),
        ('medicamentos','id_unidad'),
        ('medicamentos','proveedor_preferido'),
        ('modulos','padre_id'),
        ('movimiento_caja','id_caja'),
        ('movimiento_caja','id_venta'),
        ('movimiento_inventario','id_sucursal'),
        ('movimiento_inventario','id_usuario'),
        ('movimiento_inventario_productos','id_color'),
        ('movimiento_inventario_productos','id_producto'),
        ('movimiento_inventario_productos','id_sucursal'),
        ('movimiento_inventario_productos','id_talla'),
        ('movimiento_inventario_productos','id_usuario'),
        ('notificaciones_cliente','id_entrega'),
        ('notificaciones_cliente_entrega','id_cliente'),
        ('notificaciones_cliente_entrega','id_entrega'),
        ('ordenes_compra','id_sucursal'),
        ('ordenes_compra','id_usuario'),
        ('pagos','id_metodo'),
        ('permisos','id_modulo'),
        ('polizas','creado_por'),
        ('polizas','modificado_por'),
        ('preguntas_calificacion','id_categoria'),
        ('presentaciones','id_unidad'),
        ('proveedor_correo','id_correo'),
        ('proveedor_direccion','id_direccion'),
        ('proveedor_motivo_devolucion','id_motivo'),
        ('proveedor_telefono','id_telefono'),
        ('reembolsos','id_devolucion'),
        ('reembolsos','id_metodo_pago'),
        ('reembolsos','id_usuario'),
        ('reembolsos','id_venta'),
        ('repartidor_correo','id_correo'),
        ('repartidor_direccion','id_direccion'),
        ('repartidor_telefono','id_telefono'),
        ('reportes_accidentes','id_incidencia'),
        ('reportes_accidentes','id_repartidor'),
        ('reportes_accidentes','reportado_por'),
        ('respuestas_calificacion','id_pregunta'),
        ('rol_permiso','id_permiso'),
        ('ropa_detalle','id_color'),
        ('ropa_detalle','id_fabricante'),
        ('ropa_detalle','id_marca'),
        ('ropa_detalle','id_talla'),
        ('ropa_detalle','id_tipo'),
        ('sesiones','id_usuario'),
        ('sucursal_aseguradora','id_aseguradora'),
        ('sucursal_direccion','id_direccion'),
        ('sucursales','id_empresa'),
        ('tarjetas_fidelidad','id_cliente'),
        ('tracking_repartidor','id_entrega'),
        ('transacciones_pago','id_venta'),
        ('usuario_correo','id_correo'),
        ('usuario_direccion','id_direccion'),
        ('usuario_permiso','id_permiso'),
        ('usuario_telefono','id_telefono'),
        ('usuarios','id_rol'),
        ('usuarios','id_sucursal'),
        ('vehiculos','id_repartidor'),
        ('venta_descuento','aprobado_por'),
        ('venta_descuento','id_descuento'),
        ('venta_descuento','id_medicamento_gratis'),
        ('venta_descuento','id_usuario'),
        ('ventas','id_condicion'),
        ('ventas','id_sucursal'),
        ('ventas','id_usuario')
    ) AS v(tabla, columna)
    LOOP
        IF EXISTS (SELECT 1 FROM information_schema.columns
                   WHERE table_schema = current_schema() AND table_name = r.tabla AND column_name = r.columna) THEN
            EXECUTE format('CREATE INDEX IF NOT EXISTS %I ON %I (%I)',
                           left('idx_fk_' || r.tabla || '_' || r.columna, 63), r.tabla, r.columna);
        END IF;
    END LOOP;
END
$fix$;

-- 3. Montos y cantidades que no pueden ser negativos.
--    NOT VALID: se exige solo a los registros nuevos; los que ya existen no
--    bloquean la instalación. Para revisarlos después:
--    ALTER TABLE <tabla> VALIDATE CONSTRAINT <chk_...>;
DO $fix$
DECLARE r RECORD; v_nombre TEXT;
BEGIN
    FOR r IN SELECT * FROM (VALUES
        ('productos','precio','>= 0'),
        ('compras','subtotal','>= 0'),
        ('compras','descuento','>= 0'),
        ('compras','itbis','>= 0'),
        ('compras','total','>= 0'),
        ('lotes','cantidad_inicial','>= 0'),
        ('lotes','costo_unitario','>= 0'),
        ('detalle_compra','cantidad','>= 0'),
        ('detalle_compra','precio_unitario','>= 0'),
        ('ventas','subtotal','>= 0'),
        ('ventas','descuento_total','>= 0'),
        ('ventas','itbis_total','>= 0'),
        ('ventas','total','>= 0'),
        ('detalle_venta','cantidad','> 0'),
        ('detalle_venta','precio_unitario','>= 0'),
        ('detalle_venta','descuento_unitario','>= 0'),
        ('detalle_venta','itbis_unitario','>= 0'),
        ('pagos','monto','>= 0'),
        ('entregas','costo_entrega','>= 0'),
        ('tarifas_envio','costo','>= 0'),
        ('abonos_credito','monto','> 0'),
        ('devoluciones','monto_reembolso','>= 0'),
        ('detalle_devolucion','cantidad','> 0'),
        ('reembolsos','monto','>= 0'),
        ('ordenes_compra','total','>= 0'),
        ('detalle_orden_compra','cantidad','> 0'),
        ('gastos_repartidor','monto','>= 0'),
        ('caja','monto_inicial','>= 0')
    ) AS v(tabla, columna, condicion)
    LOOP
        v_nombre := left('chk_' || r.tabla || '_' || r.columna, 63);
        IF EXISTS (SELECT 1 FROM information_schema.columns
                   WHERE table_schema = current_schema() AND table_name = r.tabla AND column_name = r.columna)
           AND NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = v_nombre) THEN
            BEGIN
                EXECUTE format('ALTER TABLE %I ADD CONSTRAINT %I CHECK (%I %s) NOT VALID',
                               r.tabla, v_nombre, r.columna, r.condicion);
            EXCEPTION WHEN OTHERS THEN
                RAISE NOTICE 'No se pudo crear % (%)', v_nombre, SQLERRM;
            END;
        END IF;
    END LOOP;
END
$fix$;

-- 4. entregas.cliente_nombre era VARCHAR(30) y truncaba nombres largos
DO $fix$
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = current_schema() AND table_name = 'entregas'
                 AND column_name = 'cliente_nombre' AND character_maximum_length < 100) THEN
        ALTER TABLE entregas ALTER COLUMN cliente_nombre TYPE VARCHAR(100);
    END IF;
EXCEPTION WHEN OTHERS THEN
    RAISE NOTICE 'No se pudo ampliar entregas.cliente_nombre (%)', SQLERRM;
END
$fix$;

-- =============================================================================
-- CORRECCIONES DE ESQUEMA DETECTADAS EN LA REVISIÓN (diciembre 2026)
-- =============================================================================
-- frontend/administracion/empresa.php inserta empresa.fecha_registro y la columna no existía.
ALTER TABLE empresa ADD COLUMN IF NOT EXISTS fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP;
