<?php
// backend/caja/_caja.php
// Funciones comunes del módulo de Caja. Aquí vive la regla de negocio:
//   - Una caja pertenece a un usuario y se abre con un conteo de billetes y monedas.
//   - Cada pago en EFECTIVO de una venta entra a la caja abierta del usuario como INGRESO.
//   - El efectivo que debería haber al cierre se calcula SIEMPRE en el servidor:
//         fondo inicial + ingresos - egresos
//   - Lo que el cajero cuenta (billetes y monedas) se compara contra eso y la diferencia se guarda.

// Billetes y monedas de la República Dominicana, de mayor a menor.
const CAJA_DENOMINACIONES = [2000, 1000, 500, 200, 100, 50, 20, 25, 10, 5, 1];

// Crea las columnas y la tabla que necesita el módulo, si todavía no existen.
// Es seguro llamarla muchas veces (solo hace algo la primera vez).
function cajaAsegurarEsquema(PDO $conexion): void
{
    static $hecho = false;
    if ($hecho) return;

    $ok = $conexion->query("
        SELECT (SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = current_schema() AND table_name = 'caja'
                   AND column_name IN ('numero_caja', 'monto_esperado', 'diferencia')) = 3
           AND (SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = current_schema() AND table_name = 'pagos' AND column_name = 'id_caja') = 1
           AND (SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = current_schema() AND table_name = 'movimiento_caja' AND column_name IN ('id_pago', 'id_devolucion')) = 2
           AND (SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = current_schema() AND table_name = 'pagos'
                   AND column_name IN ('monto_recibido', 'vuelto')) = 2
           AND to_regclass('caja_desglose') IS NOT NULL
           AND to_regclass('pago_desglose') IS NOT NULL
    ")->fetchColumn();

    if (!filter_var($ok, FILTER_VALIDATE_BOOLEAN)) {
        $conexion->exec("
            ALTER TABLE caja ADD COLUMN IF NOT EXISTS numero_caja VARCHAR(30);
            ALTER TABLE caja ADD COLUMN IF NOT EXISTS monto_esperado NUMERIC(12,2);
            ALTER TABLE caja ADD COLUMN IF NOT EXISTS diferencia NUMERIC(12,2);
            ALTER TABLE pagos ADD COLUMN IF NOT EXISTS id_caja INT REFERENCES caja(id_caja);
            ALTER TABLE movimiento_caja ADD COLUMN IF NOT EXISTS id_pago INT REFERENCES pagos(id_pago);
            ALTER TABLE movimiento_caja ADD COLUMN IF NOT EXISTS id_devolucion INT REFERENCES devoluciones(id_devolucion);
            CREATE TABLE IF NOT EXISTS caja_desglose (
                id_desglose  SERIAL PRIMARY KEY,
                id_caja      INT NOT NULL REFERENCES caja(id_caja) ON DELETE CASCADE,
                momento      VARCHAR(10) NOT NULL CHECK (momento IN ('APERTURA', 'CIERRE')),
                denominacion NUMERIC(8,2) NOT NULL CHECK (denominacion > 0),
                cantidad     INT NOT NULL CHECK (cantidad >= 0),
                UNIQUE (id_caja, momento, denominacion)
            );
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
            CREATE INDEX IF NOT EXISTS idx_pagos_id_caja ON pagos (id_caja);
            CREATE INDEX IF NOT EXISTS idx_movimiento_caja_id_caja ON movimiento_caja (id_caja);
            CREATE INDEX IF NOT EXISTS idx_caja_usuario_estado ON caja (id_usuario, estado);
        ");
    }
    $hecho = true;
}

// Caja ABIERTA del usuario (o null). Un usuario solo puede tener una caja abierta.
function cajaAbiertaDelUsuario(PDO $conexion, int $id_usuario): ?array
{
    $stmt = $conexion->prepare("
        SELECT c.*, s.nombre AS sucursal_nombre
        FROM caja c
        JOIN sucursales s ON s.id_sucursal = c.id_sucursal
        WHERE c.id_usuario = :u AND c.estado = 'ABIERTA'
        ORDER BY c.fecha_apertura DESC
        LIMIT 1
    ");
    $stmt->execute([':u' => $id_usuario]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    return $fila ?: null;
}

// ¿Este método de pago es dinero en efectivo (el que entra al cajón)?
function cajaEsMetodoEfectivo(PDO $conexion, int $id_metodo): bool
{
    $stmt = $conexion->prepare("SELECT nombre FROM metodos_pago WHERE id_metodo = :m");
    $stmt->execute([':m' => $id_metodo]);
    $nombre = (string) $stmt->fetchColumn();
    return stripos($nombre, 'efectivo') === 0;
}

// Convierte el conteo que manda el navegador ([{denominacion, cantidad}, ...]) en un arreglo
// limpio {denominacion => cantidad} y su total. Solo acepta denominaciones válidas.
function cajaNormalizarDesglose($desglose): array
{
    $limpio = [];
    $total = 0.0;
    if (!is_array($desglose)) return [[], 0.0];
    foreach ($desglose as $d) {
        $den = isset($d['denominacion']) ? (float) $d['denominacion'] : 0;
        $cant = isset($d['cantidad']) ? (int) $d['cantidad'] : 0;
        if (!in_array((int) $den, CAJA_DENOMINACIONES, true) || $cant < 0 || $cant > 100000) continue;
        if ($cant === 0) continue;
        $limpio[(int) $den] = ($limpio[(int) $den] ?? 0) + $cant;
    }
    foreach ($limpio as $den => $cant) { $total += $den * $cant; }
    return [$limpio, round($total, 2)];
}

function cajaGuardarDesglose(PDO $conexion, int $id_caja, string $momento, array $desglose): void
{
    $conexion->prepare("DELETE FROM caja_desglose WHERE id_caja = ? AND momento = ?")->execute([$id_caja, $momento]);
    $ins = $conexion->prepare("INSERT INTO caja_desglose (id_caja, momento, denominacion, cantidad) VALUES (?, ?, ?, ?)");
    foreach ($desglose as $den => $cant) {
        $ins->execute([$id_caja, $momento, $den, $cant]);
    }
}

function cajaLeerDesglose(PDO $conexion, int $id_caja, string $momento): array
{
    $stmt = $conexion->prepare("SELECT denominacion, cantidad FROM caja_desglose WHERE id_caja = ? AND momento = ? ORDER BY denominacion DESC");
    $stmt->execute([$id_caja, $momento]);
    $res = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) { $res[(int) $f['denominacion']] = (int) $f['cantidad']; }
    return $res;
}

// Anota en la caja el efectivo cobrado de una venta.
function cajaRegistrarCobroEfectivo(PDO $conexion, int $id_caja, int $id_venta, int $id_pago, float $monto, string $numero_documento, string $prefijo = 'Venta'): void
{
    $stmt = $conexion->prepare("
        INSERT INTO movimiento_caja (id_caja, tipo, monto, concepto, id_venta, id_pago, fecha)
        VALUES (:c, 'INGRESO', :m, :concepto, :v, :p, NOW())
    ");
    $stmt->execute([
        ':c' => $id_caja, ':m' => round($monto, 2),
        ':concepto' => $prefijo . ' ' . $numero_documento . ' (efectivo)',
        ':v' => $id_venta, ':p' => $id_pago,
    ]);
}

// Cuadre completo de una caja. Todo se calcula aquí, nunca se confía en cifras del navegador.
function cajaResumen(PDO $conexion, int $id_caja): array
{
    $stmt = $conexion->prepare("SELECT monto_inicial FROM caja WHERE id_caja = :c");
    $stmt->execute([':c' => $id_caja]);
    $inicial = (float) $stmt->fetchColumn();

    $stmt = $conexion->prepare("
        SELECT
            COALESCE(SUM(monto) FILTER (WHERE tipo = 'INGRESO' AND id_venta IS NOT NULL), 0) AS efectivo_ventas,
            COALESCE(SUM(monto) FILTER (WHERE tipo = 'INGRESO' AND id_venta IS NULL), 0)     AS ingresos_manuales,
            COALESCE(SUM(monto) FILTER (WHERE tipo = 'EGRESO'), 0)                           AS egresos,
            COALESCE(SUM(monto) FILTER (WHERE tipo = 'EGRESO' AND id_devolucion IS NOT NULL), 0) AS reembolsos
        FROM movimiento_caja WHERE id_caja = :c
    ");
    $stmt->execute([':c' => $id_caja]);
    $m = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $conexion->prepare("
        SELECT mp.nombre AS metodo, COUNT(*) AS cantidad, COALESCE(SUM(p.monto), 0) AS total
        FROM pagos p
        JOIN metodos_pago mp ON mp.id_metodo = p.id_metodo
        WHERE p.id_caja = :c AND p.estado <> 'ANULADO'
        GROUP BY mp.nombre
        ORDER BY total DESC
    ");
    $stmt->execute([':c' => $id_caja]);
    $por_metodo = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $conexion->prepare("
        SELECT COALESCE(SUM(vuelto), 0) AS vuelto, COALESCE(SUM(monto_recibido), 0) AS recibido
        FROM pagos p JOIN metodos_pago mp ON mp.id_metodo = p.id_metodo
        WHERE p.id_caja = :c AND p.estado <> 'ANULADO' AND LOWER(mp.nombre) LIKE 'efectivo%'
    ");
    $stmt->execute([':c' => $id_caja]);
    $ef = $stmt->fetch(PDO::FETCH_ASSOC);

    $efectivo_ventas = (float) $m['efectivo_ventas'];
    $ingresos_manuales = (float) $m['ingresos_manuales'];
    $egresos = (float) $m['egresos'];

    return [
        'monto_inicial'     => $inicial,
        'efectivo_ventas'   => $efectivo_ventas,
        'ingresos_manuales' => $ingresos_manuales,
        'egresos'           => $egresos,
        'reembolsos'        => (float) $m['reembolsos'],
        'egresos_manuales'  => round($egresos - (float) $m['reembolsos'], 2),
        'efectivo_recibido' => (float) $ef['recibido'],
        'vuelto_entregado'  => (float) $ef['vuelto'],
        'efectivo_esperado' => round($inicial + $efectivo_ventas + $ingresos_manuales - $egresos, 2),
        'por_metodo'        => $por_metodo,
        'total_cobrado'     => array_sum(array_map(fn($r) => (float) $r['total'], $por_metodo)),
    ];
}

// Guarda el desglose de billetes y monedas de un cobro en efectivo (tipo: RECIBIDO o VUELTO).
function cajaGuardarDesglosePago(PDO $conexion, int $id_pago, string $tipo, array $desglose): void
{
    if (!$desglose) return;
    $ins = $conexion->prepare("INSERT INTO pago_desglose (id_pago, tipo, denominacion, cantidad) VALUES (?, ?, ?, ?)");
    foreach ($desglose as $den => $cant) {
        $ins->execute([$id_pago, $tipo, $den, $cant]);
    }
}

// Valida las líneas de pago que manda el navegador y las deja limpias.
// $total_a_cobrar = lo que paga el cliente de su bolsillo (ya sin la parte del seguro).
// Cada línea: id_metodo, monto, referencia (opcional) y, si es efectivo, recibido y desglose (opcional).
// Devuelve [['id_metodo','monto','referencia','es_efectivo','recibido','vuelto','desg_recibido','desg_vuelto'], ...]
function cajaValidarLineasPago(PDO $conexion, $lineas, float $total_a_cobrar): array
{
    if (!is_array($lineas) || count($lineas) === 0) {
        throw new Exception('Indica con qué método se paga la venta.');
    }
    if (count($lineas) > 6) {
        throw new Exception('Máximo 6 formas de pago por venta.');
    }
    $metodos = [];
    foreach ($conexion->query("SELECT id_metodo, nombre FROM metodos_pago")->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $metodos[(int) $m['id_metodo']] = (string) $m['nombre'];
    }
    $limpias = [];
    $suma = 0.0;
    foreach ($lineas as $l) {
        $id_metodo = (int) ($l['id_metodo'] ?? 0);
        $monto = round((float) ($l['monto'] ?? 0), 2);
        if (!isset($metodos[$id_metodo])) throw new Exception('Método de pago no válido.');
        if ($monto <= 0) throw new Exception('Cada forma de pago debe tener un monto mayor que cero.');
        $es_efectivo = stripos($metodos[$id_metodo], 'efectivo') === 0;
        $ref = trim((string) ($l['referencia'] ?? ''));
        $ref = $ref === '' ? null : mb_substr($ref, 0, 100);

        $recibido = $monto; $vuelto = 0.0; $dr = []; $dv = [];
        if ($es_efectivo) {
            $recibido = isset($l['recibido']) && $l['recibido'] !== '' ? round((float) $l['recibido'], 2) : $monto;
            if ($recibido + 0.001 < $monto) {
                throw new Exception('El efectivo recibido (RD$ ' . number_format($recibido, 2) . ') no alcanza para cobrar RD$ ' . number_format($monto, 2) . '.');
            }
            $vuelto = round($recibido - $monto, 2);
            if (!empty($l['desglose_recibido'])) {
                [$dr, $tot_r] = cajaNormalizarDesglose($l['desglose_recibido']);
                if (abs($tot_r - $recibido) > 0.009) {
                    throw new Exception('El desglose de billetes recibidos (RD$ ' . number_format($tot_r, 2) . ') no suma lo recibido (RD$ ' . number_format($recibido, 2) . ').');
                }
            }
            if (!empty($l['desglose_vuelto'])) {
                [$dv, $tot_v] = cajaNormalizarDesglose($l['desglose_vuelto']);
                if (abs($tot_v - $vuelto) > 0.009) {
                    throw new Exception('El desglose del vuelto (RD$ ' . number_format($tot_v, 2) . ') no suma el vuelto (RD$ ' . number_format($vuelto, 2) . ').');
                }
            }
        }
        $suma += $monto;
        $limpias[] = [
            'id_metodo' => $id_metodo, 'monto' => $monto, 'referencia' => $ref, 'es_efectivo' => $es_efectivo,
            'recibido' => $recibido, 'vuelto' => $vuelto, 'desg_recibido' => $dr, 'desg_vuelto' => $dv,
        ];
    }
    if (abs($suma - $total_a_cobrar) > 0.01) {
        throw new Exception('Los pagos suman RD$ ' . number_format($suma, 2) . ' y la venta es de RD$ ' . number_format($total_a_cobrar, 2) . '. Deben ser iguales.');
    }
    return $limpias;
}

// Cuánto hay que devolverle al cliente por una devolución: precio de lo devuelto más el ITBIS
// que se le cobró en esa línea (si la venta original pagó ITBIS por ese producto).
function cajaMontoReembolsoDevolucion(PDO $conexion, int $id_devolucion): float
{
    $tasa = 18.0;
    try {
        $t = $conexion->query("SELECT porcentaje FROM config_itbis WHERE activo = true AND CURRENT_DATE BETWEEN fecha_inicio AND COALESCE(fecha_fin, CURRENT_DATE + INTERVAL '100 years') LIMIT 1")->fetchColumn();
        if ($t !== false && $t !== null) $tasa = (float) $t;
    } catch (PDOException $e) { }

    $stmt = $conexion->prepare("
        SELECT dd.cantidad, dd.precio_unitario,
               COALESCE((SELECT MAX(dv.itbis_unitario) FROM detalle_venta dv
                         WHERE dv.id_venta = d.id_venta AND dv.id_lote = dd.id_lote), 0) AS itbis_linea
        FROM detalle_devolucion dd
        JOIN devoluciones d ON d.id_devolucion = dd.id_devolucion
        WHERE dd.id_devolucion = :d
    ");
    $stmt->execute([':d' => $id_devolucion]);
    $total = 0.0;
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $base = (float) $f['cantidad'] * (float) $f['precio_unitario'];
        $total += $base * ((float) $f['itbis_linea'] > 0.009 ? 1 + $tasa / 100 : 1);
    }
    return round($total, 2);
}
