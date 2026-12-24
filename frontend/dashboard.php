<?php
include '../backend/conexion.php';

// Asegurar que id_usuario esté en sesión
if (!isset($_SESSION['id_usuario']) && isset($_SESSION['usuario'])) {
    $stmt = $conexion->prepare("SELECT id_usuario FROM usuarios WHERE usuario = ?");
    $stmt->execute([$_SESSION['usuario']]);
    $user = $stmt->fetch();
    if ($user) {
        $_SESSION['id_usuario'] = $user['id_usuario'];
    }
}

// ================= FUNCIONES =================
function obtener_metrica_pdo($conexion, $query, $default_value = 0)
{
    try {
        $stmt = $conexion->query($query);
        $result = $stmt->fetchColumn();
        return $result !== false ? (is_numeric($result) ? $result : $default_value) : $default_value;
    } catch (PDOException $e) {
        return $default_value;
    }
}

function tiempo_transcurrido($fecha_db)
{
    $fecha_registro = new DateTime($fecha_db);
    $fecha_actual = new DateTime();
    $diferencia = $fecha_actual->diff($fecha_registro);
    if ($diferencia->y >= 1) return 'hace ' . $diferencia->y . ' año' . ($diferencia->y > 1 ? 's' : '');
    if ($diferencia->m >= 1) return 'hace ' . $diferencia->m . ' mes' . ($diferencia->m > 1 ? 'es' : '');
    if ($diferencia->d >= 1) return 'hace ' . $diferencia->d . ' día' . ($diferencia->d > 1 ? 's' : '');
    if ($diferencia->h >= 1) return 'hace ' . $diferencia->h . ' h';
    if ($diferencia->i >= 1) return 'hace ' . $diferencia->i . ' min';
    return 'hace unos segundos';
}

function iniciales_nombre($nombre)
{
    $out = '';
    foreach (array_slice(preg_split('/\s+/', trim((string) $nombre)), 0, 2) as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $out !== '' ? $out : 'U';
}

// ================= MÉTRICAS =================
// Las ventas anuladas (por cancelación de entrega) no cuentan.
$ventas_mes = obtener_metrica_pdo($conexion, "
    SELECT COALESCE(SUM(total),0)
    FROM ventas
    WHERE fecha >= CURRENT_DATE - INTERVAL '30 days'
      AND COALESCE(estado_fiscal,'') <> 'ANULADO'
");

$inventario_total = obtener_metrica_pdo($conexion, "SELECT COALESCE(SUM(cantidad),0) FROM inventario");

$stock_bajo = obtener_metrica_pdo($conexion, "SELECT COUNT(*) FROM inventario WHERE cantidad <= 10");

$por_vencer = obtener_metrica_pdo($conexion, "
    SELECT COUNT(*)
    FROM lotes
    WHERE fecha_vencimiento <= CURRENT_DATE + INTERVAL '30 days'
      AND estado = 'ACTIVO'
");

// ================= GRÁFICO VENTAS (últimos 6 meses, de más viejo a más nuevo) =================
$meses_es = ['', 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
$serie = [];
for ($i = 5; $i >= 0; $i--) {
    $d = new DateTime('first day of this month');
    $d->modify("-$i months");
    $serie[$d->format('Y-m')] = ['label' => $meses_es[(int) $d->format('n')], 'total' => 0.0];
}
try {
    $q = $conexion->query("
        SELECT TO_CHAR(DATE_TRUNC('month', fecha), 'YYYY-MM') AS ym, SUM(total) AS total
        FROM ventas
        WHERE fecha >= DATE_TRUNC('month', CURRENT_DATE) - INTERVAL '5 months'
          AND COALESCE(estado_fiscal,'') <> 'ANULADO'
        GROUP BY 1
    ");
    foreach ($q as $row) {
        if (isset($serie[$row['ym']])) $serie[$row['ym']]['total'] = (float) $row['total'];
    }
} catch (PDOException $e) { /* queda en ceros */ }
$labels = array_column($serie, 'label');
$data = array_column($serie, 'total');
$total_6_meses = array_sum($data);

// ================= TOP MEDICAMENTOS =================
$top_labels = [];
$top_data = [];
try {
    $query_top = "
        SELECT m.nombre, SUM(dv.cantidad) total
        FROM detalle_venta dv
        JOIN ventas v ON v.id_venta = dv.id_venta
        JOIN lotes l ON dv.id_lote = l.id_lote
        JOIN medicamentos m ON l.id_medicamento = m.id_medicamento
        WHERE COALESCE(v.estado_fiscal,'') <> 'ANULADO'
        GROUP BY m.nombre
        ORDER BY total DESC
        LIMIT 5
    ";
    foreach ($conexion->query($query_top) as $row) {
        $top_labels[] = $row['nombre'];
        $top_data[] = intval($row['total']);
    }
} catch (PDOException $e) { /* sin datos */ }

// ================= INICIOS DE SESIÓN =================
$inicios_sesion = [];
try {
    $stmt_accesos = $conexion->prepare("SELECT s.fecha_inicio AS fecha, u.nombre, u.imagen_url
                       FROM sesiones s
                       JOIN usuarios u ON s.id_usuario = u.id_usuario
                       ORDER BY s.fecha_inicio DESC
                       LIMIT 5");
    $stmt_accesos->execute();
    $inicios_sesion = $stmt_accesos->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $inicios_sesion = [];
}

// ================= ALERTAS DE INVENTARIO =================
$alertas = [];
try {
    $alertas = $conexion->query("SELECT * FROM generar_alertas_inventario()")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $alertas = [];
}

// ================= NOTIFICACIONES DE PAGOS =================
$notificaciones_pagos = [];
try {
    $stmt = $conexion->prepare("
        SELECT * FROM notificaciones_sistema
        WHERE id_usuario = ? AND leida = false
        ORDER BY fecha_creacion DESC
        LIMIT 10
    ");
    $stmt->execute([$_SESSION['id_usuario']]);
    $notificaciones_pagos = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $notificaciones_pagos = [];
}

// Combinar alertas de inventario con notificaciones de pagos para la tabla
$todas_las_alertas = [];
foreach ($alertas as $a) {
    $todas_las_alertas[] = [
        'tipo' => 'inventario',
        'tipo_alerta' => $a['tipo_alerta'],
        'medicamento_nombre' => $a['medicamento_nombre'] ?? null,
        'numero_lote' => $a['numero_lote'] ?? null,
        'cantidad' => $a['cantidad'] ?? null,
        'stock_minimo' => $a['stock_minimo'] ?? null,
        'fecha_vencimiento' => $a['fecha_vencimiento'] ?? null,
        'dias_restantes' => $a['dias_restantes'] ?? null,
        'nivel_riesgo' => $a['nivel_riesgo'] ?? null,
        'entidad_emisora' => $a['entidad_emisora'] ?? null,
        'numero_alerta' => $a['numero_alerta'] ?? null,
        'detalle' => '',
        'info_adicional' => '',
        'fecha_creacion' => null,
        'url_destino' => $a['url_destino'] ?? '#'
    ];
}
foreach ($notificaciones_pagos as $np) {
    $todas_las_alertas[] = [
        'tipo' => 'pago',
        'tipo_alerta' => 'PAGO_REGISTRADO',
        'medicamento_nombre' => null, 'numero_lote' => null, 'cantidad' => null, 'stock_minimo' => null,
        'fecha_vencimiento' => null, 'dias_restantes' => null, 'nivel_riesgo' => null,
        'entidad_emisora' => null, 'numero_alerta' => null,
        'detalle' => $np['titulo'],
        'info_adicional' => $np['mensaje'],
        'fecha_creacion' => $np['fecha_creacion'],
        'url_destino' => 'historial_ventas'
    ];
}
usort($todas_las_alertas, function ($a, $b) {
    $fa = $a['fecha_creacion'] ?? $a['fecha_vencimiento'] ?? '1970-01-01';
    $fb = $b['fecha_creacion'] ?? $b['fecha_vencimiento'] ?? '1970-01-01';
    return strtotime($fb) - strtotime($fa);
});
$todas_las_alertas = array_slice($todas_las_alertas, 0, 15);

// Cada indicador lleva a su pantalla solo si el usuario tiene permiso para verla
$rol_dash = $rol_usuario ?? ($_SESSION['rol'] ?? '');
$puede = function ($permiso) use ($rol_dash) {
    return function_exists('tieneAccesoModulo') ? tieneAccesoModulo($rol_dash, $permiso) : false;
};
$colores_avatar = ['#28a745', '#2563eb', '#0d9488', '#d97706', '#7c3aed', '#db2777'];
?>

<style>
    .dash { font-family: 'Poppins', sans-serif; padding: 8px 6px 24px; color: var(--ps-text); }
    .dash-head h1 { display: flex; align-items: center; gap: 10px; margin: 0; font-size: 24px; font-weight: 700; letter-spacing: -.01em; color: var(--ps-accent); }
    .dash-head h1 .material-symbols-rounded { font-size: 28px; }
    .dash-head p { margin: 4px 0 0; font-size: 13.5px; color: var(--ps-soft); }

    .dash-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; margin-top: 22px; }
    .dash-row { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; margin-top: 16px; }

    .dash-card {
        background: var(--ps-card);
        border-radius: 14px;
        box-shadow: var(--ps-shadow);
        transition: transform .2s ease, box-shadow .2s ease, background-color .3s ease;
        animation: dashIn .45s ease-out both;
    }
    .dash-card:hover { transform: translateY(-2px); box-shadow: var(--ps-shadow-hover); }
    .dash-kpis > :nth-child(1) { animation-delay: .04s; } .dash-kpis > :nth-child(2) { animation-delay: .1s; }
    .dash-kpis > :nth-child(3) { animation-delay: .16s; } .dash-kpis > :nth-child(4) { animation-delay: .22s; }
    .dash-row > :nth-child(1) { animation-delay: .26s; } .dash-row > :nth-child(2) { animation-delay: .32s; } .dash-row > :nth-child(3) { animation-delay: .38s; }

    .kpi {
        display: flex; align-items: center; gap: 14px;
        padding: 18px 20px;
        border-left: 5px solid var(--kc);
        text-decoration: none; color: inherit;
        position: relative; overflow: hidden;
    }
    a.kpi { cursor: pointer; }
    .kpi-ico {
        width: 46px; height: 46px; flex-shrink: 0;
        border-radius: 50%;
        background: color-mix(in srgb, var(--kc) 14%, transparent);
        color: var(--kc);
        display: flex; align-items: center; justify-content: center;
    }
    .kpi-ico .material-symbols-rounded { font-size: 24px; }
    .kpi-txt { flex: 1; min-width: 0; text-align: right; }
    .kpi-txt small { display: block; font-size: 12px; font-weight: 500; color: var(--ps-soft); }
    .kpi-txt b { display: block; font-size: clamp(20px, 1.7vw, 26px); font-weight: 600; line-height: 1.25; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .kpi-azul { --kc: #2563eb; } .kpi-verde { --kc: var(--ps-accent); } .kpi-naranja { --kc: #f59e0b; } .kpi-rojo { --kc: #ef4444; }

    .dash-panel { padding: 20px; min-height: 330px; display: flex; flex-direction: column; }
    .dash-panel-head { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; margin-bottom: 8px; }
    .dash-panel-head h2 { margin: 0; font-size: 15px; font-weight: 600; }
    .dash-panel-head span { font-size: 12px; font-weight: 600; color: var(--ps-accent); white-space: nowrap; }
    .dash-chart { position: relative; flex: 1; min-height: 240px; }
    .dash-vacio { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; color: var(--ps-soft); font-size: 13px; text-align: center; }
    .dash-vacio .material-symbols-rounded { font-size: 34px; opacity: .6; }

    .acc-list { list-style: none; margin: 4px 0 0; padding: 0; }
    .acc-list li { display: flex; align-items: center; gap: 12px; padding: 11px 0; }
    .acc-list li + li { border-top: 1px solid var(--ps-border); }
    .acc-av {
        position: relative; width: 36px; height: 36px; flex-shrink: 0;
        border-radius: 50%; color: #fff; font-size: 12px; font-weight: 600;
        display: flex; align-items: center; justify-content: center; overflow: hidden;
    }
    .acc-av img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .acc-name { flex: 1; min-width: 0; font-size: 13px; font-weight: 500; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .acc-time { display: flex; align-items: center; gap: 4px; font-size: 11.5px; color: var(--ps-soft); white-space: nowrap; }
    .acc-time .material-symbols-rounded { font-size: 14px; }

    .dash-alertas { margin-top: 16px; padding: 20px 20px 8px; animation-delay: .44s; }
    .dash-alertas h2 { margin: 0 0 6px; font-size: 15px; font-weight: 600; display: flex; align-items: center; gap: 8px; }
    .dash-alertas h2 .badge-pagos { margin-left: auto; font-size: 11px; font-weight: 600; padding: 4px 10px; border-radius: 999px; background: var(--ps-accent-soft); color: var(--ps-accent); }
    .al-table { width: 100%; border-collapse: collapse; }
    .al-table th { padding: 12px 16px; font-size: 11px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--ps-soft); text-align: left; border-bottom: 1px solid var(--ps-border); }
    .al-table th:last-child, .al-table td:last-child { text-align: right; }
    .al-table td { padding: 14px 16px; font-size: 13px; border-bottom: 1px solid var(--ps-border); vertical-align: middle; }
    .al-table tbody tr:last-child td { border-bottom: 0; }
    .al-row { cursor: pointer; transition: background-color .15s ease; }
    .al-row:hover { background: var(--ps-hover); }
    .al-row:focus-visible { outline: 2px solid var(--ps-accent); outline-offset: -2px; }
    .al-desc { font-weight: 500; }
    .al-det { color: var(--ps-soft); }
    .al-fecha { font-size: 12px; color: var(--ps-soft); white-space: nowrap; }
    .chip { display: inline-flex; align-items: center; padding: 4px 11px; border-radius: 999px; font-size: 11.5px; font-weight: 600; white-space: nowrap; border: 1px solid transparent; }
    .chip-venc { background: #fef2f2; color: #dc2626; border-color: #fecaca; }
    .chip-stock { background: #fffbeb; color: #b45309; border-color: #fde68a; }
    .chip-agot { background: #f3f4f6; color: #374151; border-color: #d1d5db; }
    .chip-recall { background: #fef2f2; color: #991b1b; border-color: #fca5a5; }
    .chip-pago { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
    html[data-tema="oscuro"] .chip-venc { background: rgba(239, 68, 68, .16); color: #ff8a8a; border-color: rgba(239, 68, 68, .3); }
    html[data-tema="oscuro"] .chip-stock { background: rgba(245, 158, 11, .16); color: #fbbf24; border-color: rgba(245, 158, 11, .3); }
    html[data-tema="oscuro"] .chip-agot { background: rgba(255, 255, 255, .08); color: #cbd5d0; border-color: rgba(255, 255, 255, .15); }
    html[data-tema="oscuro"] .chip-recall { background: rgba(239, 68, 68, .22); color: #ffa3a3; border-color: rgba(239, 68, 68, .35); }
    html[data-tema="oscuro"] .chip-pago { background: rgba(76, 211, 123, .14); color: #4cd37b; border-color: rgba(76, 211, 123, .3); }
    .al-ok { text-align: center; padding: 34px 10px 40px; color: var(--ps-soft); }
    .al-ok .circ { width: 48px; height: 48px; margin: 0 auto 12px; border-radius: 50%; background: var(--ps-accent-soft); color: var(--ps-accent); display: flex; align-items: center; justify-content: center; }
    .al-ok .circ .material-symbols-rounded { font-size: 26px; }

    @keyframes dashIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
    @media (prefers-reduced-motion: reduce) { .dash-card { animation: none; transition: none; } }

    @media (max-width: 1199.98px) {
        .dash-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .dash-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .dash-row > :nth-child(3) { grid-column: 1 / -1; }
    }
    @media (max-width: 767.98px) {
        .dash { padding: 0 0 20px; }
        .dash-head h1 { font-size: 20px; }
        .dash-kpis { gap: 10px; }
        .kpi { padding: 14px; gap: 10px; flex-direction: column; align-items: flex-start; }
        .kpi-txt { text-align: left; width: 100%; }
        .kpi-txt b { font-size: 20px; }
        .dash-row { grid-template-columns: 1fr; }
        .dash-panel { min-height: 0; padding: 16px; }
        .dash-chart { min-height: 220px; }
        .dash-alertas { padding: 16px 14px 6px; }
        .al-table thead { display: none; }
        .al-table, .al-table tbody, .al-table tr, .al-table td { display: block; width: 100%; }
        .al-table tr { padding: 12px 14px; margin-bottom: 10px; border: 1px solid var(--ps-border); border-radius: 12px; }
        .al-table td { padding: 2px 0; border: 0; text-align: left !important; }
        .al-table td[data-l]::before { content: none; }
        .al-fecha { margin-top: 4px; }
    }
</style>

<section class="dash">

    <div class="dash-head">
        <h1><span class="material-symbols-rounded">monitoring</span>Dashboard Operativo de Farmacia</h1>
        <p>Control y monitoreo en tiempo real del sistema farmacéutico</p>
    </div>

    <!-- Indicadores -->
    <div class="dash-kpis">
        <?php
        $kpis = [
            ['kpi-azul',    'Ventas del Mes',     'payments',       $ventas_mes,       'RD$ ', 'historial_ventas'],
            ['kpi-verde',   'Inventario Total',   'medication',     $inventario_total, '',     'stock'],
            ['kpi-naranja', 'Stock Bajo',         'warning',        $stock_bajo,       '',     'alertas_stock'],
            ['kpi-rojo',    'Próximos a Vencer',  'schedule',       $por_vencer,       '',     'vencimientos'],
        ];
        foreach ($kpis as [$clase, $titulo, $icono, $valor, $prefijo, $destino]):
            $tag = $puede($destino) ? 'a' : 'div';
            $href = $tag === 'a' ? ' href="menuprincipal.php?mod=' . $destino . '"' : '';
        ?>
            <<?php echo $tag; ?> class="dash-card kpi <?php echo $clase; ?>"<?php echo $href; ?>>
                <span class="kpi-ico"><span class="material-symbols-rounded"><?php echo $icono; ?></span></span>
                <span class="kpi-txt">
                    <small><?php echo $titulo; ?></small>
                    <b data-count="<?php echo round((float) $valor); ?>" data-prefix="<?php echo $prefijo; ?>"><?php echo $prefijo . number_format((float) $valor, 0, '.', ','); ?></b>
                </span>
            </<?php echo $tag; ?>>
        <?php endforeach; ?>
    </div>

    <!-- Gráficos y accesos -->
    <div class="dash-row">
        <div class="dash-card dash-panel">
            <div class="dash-panel-head">
                <h2>Ventas últimos 6 Meses</h2>
                <span>RD$ <?php echo number_format($total_6_meses, 2, '.', ','); ?></span>
            </div>
            <div class="dash-chart"><canvas id="ventasChart" aria-label="Ventas de los últimos 6 meses" role="img"></canvas></div>
        </div>

        <div class="dash-card dash-panel">
            <div class="dash-panel-head"><h2>Top Medicamentos Vendidos</h2></div>
            <?php if (empty($top_data)): ?>
                <div class="dash-vacio"><span class="material-symbols-rounded">bar_chart</span>Todavía no hay ventas registradas.</div>
            <?php else: ?>
                <div class="dash-chart"><canvas id="topChart" aria-label="Medicamentos más vendidos" role="img"></canvas></div>
            <?php endif; ?>
        </div>

        <div class="dash-card dash-panel">
            <div class="dash-panel-head"><h2>Accesos Recientes</h2></div>
            <?php if (empty($inicios_sesion)): ?>
                <div class="dash-vacio"><span class="material-symbols-rounded">history</span>Sin actividad reciente</div>
            <?php else: ?>
                <ul class="acc-list">
                    <?php foreach ($inicios_sesion as $s):
                        $color = $colores_avatar[abs(crc32((string) $s['nombre'])) % count($colores_avatar)]; ?>
                        <li>
                            <span class="acc-av" style="background: <?php echo $color; ?>;">
                                <?php echo htmlspecialchars(iniciales_nombre($s['nombre'])); ?>
                                <?php if (!empty($s['imagen_url'])): ?>
                                    <img src="<?php echo htmlspecialchars($s['imagen_url']); ?>" alt="" onerror="this.remove()">
                                <?php endif; ?>
                            </span>
                            <span class="acc-name"><?php echo htmlspecialchars($s['nombre']); ?></span>
                            <span class="acc-time"><span class="material-symbols-rounded">schedule</span><?php echo tiempo_transcurrido($s['fecha']); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <!-- Alertas del sistema (inventario + pagos) -->
    <div class="dash-card dash-alertas">
        <h2>
            <span class="material-symbols-rounded" style="color:#ef4444;font-size:22px;">notifications_active</span>
            Alertas del Sistema
            <?php if (count($notificaciones_pagos) > 0): ?>
                <span class="badge-pagos"><?php echo count($notificaciones_pagos); ?> pagos recientes</span>
            <?php endif; ?>
        </h2>

        <table class="al-table">
            <thead>
                <tr><th>Tipo</th><th>Descripción</th><th>Detalle</th><th>Fecha</th></tr>
            </thead>
            <tbody>
                <?php if (empty($todas_las_alertas)): ?>
                    <tr><td colspan="4" style="padding:0;border:0;">
                        <div class="al-ok">
                            <div class="circ"><span class="material-symbols-rounded">check_circle</span></div>
                            No hay alertas ni notificaciones en este momento.
                        </div>
                    </td></tr>
                <?php else: ?>
                    <?php foreach ($todas_las_alertas as $alerta):
                        $chip = 'chip-pago'; $tipo_texto = ''; $descripcion = ''; $detalle_texto = ''; $fecha_mostrar = ''; $url_destino = '#';

                        if ($alerta['tipo'] == 'inventario') {
                            $url_destino = "menuprincipal.php?mod={$alerta['url_destino']}";
                            if ($alerta['tipo_alerta'] == 'VENCIMIENTO') {
                                $chip = 'chip-venc'; $tipo_texto = 'Vencimiento';
                                $descripcion = $alerta['medicamento_nombre'] ?? 'Medicamento';
                                $detalle_texto = "Vence en " . ($alerta['dias_restantes'] ?? '?') . " días - Lote: " . ($alerta['numero_lote'] ?? 'N/A');
                                $fecha_mostrar = !empty($alerta['fecha_vencimiento']) ? date('d/m/Y', strtotime($alerta['fecha_vencimiento'])) : '';
                            } elseif ($alerta['tipo_alerta'] == 'STOCK_CRITICO') {
                                $chip = 'chip-stock'; $tipo_texto = 'Stock crítico';
                                $descripcion = $alerta['medicamento_nombre'] ?? 'Medicamento';
                                $detalle_texto = "Stock: " . ($alerta['cantidad'] ?? '0') . " / " . ($alerta['stock_minimo'] ?? '0') . " und - Lote: " . ($alerta['numero_lote'] ?? 'N/A');
                                $fecha_mostrar = 'Requiere atención';
                            } elseif ($alerta['tipo_alerta'] == 'STOCK_AGOTADO') {
                                $chip = 'chip-agot'; $tipo_texto = 'Stock agotado';
                                $descripcion = $alerta['medicamento_nombre'] ?? 'Medicamento';
                                $detalle_texto = "Sin existencias - Lote: " . ($alerta['numero_lote'] ?? 'N/A');
                                $fecha_mostrar = 'Sin existencias';
                            } elseif ($alerta['tipo_alerta'] == 'RECALL') {
                                $chip = 'chip-recall'; $tipo_texto = 'Recall sanitario';
                                $descripcion = $alerta['entidad_emisora'] ?? 'Entidad';
                                $detalle_texto = "Alerta: " . ($alerta['numero_alerta'] ?? 'N/A') . " - Riesgo: " . ($alerta['nivel_riesgo'] ?? 'ALTO');
                                $fecha_mostrar = 'Revisar de inmediato';
                            }
                        } else {
                            $chip = 'chip-pago'; $tipo_texto = 'Pago registrado';
                            $descripcion = $alerta['detalle'];
                            $detalle_texto = $alerta['info_adicional'];
                            $fecha_mostrar = date('d/m/Y H:i', strtotime($alerta['fecha_creacion']));
                            $url_destino = "menuprincipal.php?mod={$alerta['url_destino']}";
                        }
                    ?>
                        <tr class="al-row" tabindex="0" role="link" onclick="window.location.href='<?php echo htmlspecialchars($url_destino, ENT_QUOTES); ?>'" onkeydown="if(event.key==='Enter')this.click()">
                            <td><span class="chip <?php echo $chip; ?>"><?php echo $tipo_texto; ?></span></td>
                            <td class="al-desc"><?php echo htmlspecialchars($descripcion); ?></td>
                            <td class="al-det"><?php echo htmlspecialchars($detalle_texto); ?></td>
                            <td class="al-fecha"><?php echo htmlspecialchars($fecha_mostrar); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
(function () {
    var reducir = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Los números suben contando hasta su valor
    document.querySelectorAll('[data-count]').forEach(function (el) {
        var meta = parseInt(el.getAttribute('data-count'), 10) || 0;
        var prefijo = el.getAttribute('data-prefix') || '';
        if (reducir || meta === 0) return;
        var inicio = null, dur = 900;
        function paso(t) {
            if (inicio === null) inicio = t;
            var p = Math.min((t - inicio) / dur, 1);
            var e = 1 - Math.pow(1 - p, 3);
            el.textContent = prefijo + Math.round(meta * e).toLocaleString('en-US');
            if (p < 1) requestAnimationFrame(paso);
        }
        requestAnimationFrame(paso);
    });

    if (typeof Chart === 'undefined') return;

    var etiquetas = <?php echo json_encode($labels); ?>;
    var ventas = <?php echo json_encode($data); ?>;
    var topEtiquetas = <?php echo json_encode($top_labels, JSON_UNESCAPED_UNICODE); ?>;
    var topDatos = <?php echo json_encode($top_data); ?>;
    var charts = [];

    function css(nombre) { return getComputedStyle(document.documentElement).getPropertyValue(nombre).trim(); }
    function tema() {
        return { acento: css('--ps-accent') || '#28a745', suave: css('--ps-soft') || '#6b7280', borde: css('--ps-border') || '#e5e7eb', tarjeta: css('--ps-card') || '#fff' };
    }
    function conAlfa(hex, a) {
        var h = hex.replace('#', '');
        if (h.length === 3) h = h.split('').map(function (c) { return c + c; }).join('');
        var n = parseInt(h, 16);
        return 'rgba(' + (n >> 16 & 255) + ',' + (n >> 8 & 255) + ',' + (n & 255) + ',' + a + ')';
    }
    function miles(v) { return v >= 1000 ? (v / 1000).toLocaleString('en-US', { maximumFractionDigits: 1 }) + 'k' : v; }

    Chart.defaults.font.family = "'Poppins', sans-serif";

    function opcionesBase(t) {
        return {
            responsive: true,
            maintainAspectRatio: false,
            animation: reducir ? false : { duration: 900, easing: 'easeOutQuart' },
            plugins: {
                legend: { display: false },
                tooltip: { backgroundColor: '#1f2937', titleColor: '#fff', bodyColor: '#fff', padding: 10, cornerRadius: 10, displayColors: false }
            },
            scales: {
                x: { grid: { display: false }, border: { display: false }, ticks: { color: t.suave, font: { size: 11 } } },
                y: { beginAtZero: true, grid: { color: t.borde, drawTicks: false }, border: { display: false }, ticks: { color: t.suave, font: { size: 11 }, padding: 8, maxTicksLimit: 5, callback: miles } }
            }
        };
    }

    var cv = document.getElementById('ventasChart');
    if (cv) {
        var t1 = tema();
        var o1 = opcionesBase(t1);
        o1.plugins.tooltip.callbacks = { label: function (c) { return 'RD$ ' + Number(c.parsed.y).toLocaleString('en-US', { minimumFractionDigits: 2 }); } };
        o1.interaction = { mode: 'index', intersect: false };
        charts.push(new Chart(cv, {
            type: 'line',
            data: {
                labels: etiquetas,
                datasets: [{
                    data: ventas,
                    borderColor: t1.acento,
                    borderWidth: 2.5,
                    tension: .25,
                    fill: true,
                    pointRadius: 3,
                    pointHoverRadius: 6,
                    pointBackgroundColor: t1.acento,
                    pointBorderColor: t1.tarjeta,
                    pointBorderWidth: 2,
                    backgroundColor: function (ctx) {
                        var area = ctx.chart.chartArea;
                        if (!area) return conAlfa(t1.acento, .15);
                        var g = ctx.chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
                        var c = tema().acento;
                        g.addColorStop(0, conAlfa(c, .32));
                        g.addColorStop(1, conAlfa(c, 0));
                        return g;
                    }
                }]
            },
            options: o1
        }));
    }

    var ct = document.getElementById('topChart');
    if (ct) {
        var t2 = tema();
        var o2 = opcionesBase(t2);
        o2.scales.y.ticks.precision = 0;
        o2.plugins.tooltip.callbacks = { label: function (c) { return c.parsed.y + (c.parsed.y === 1 ? ' unidad' : ' unidades'); } };
        charts.push(new Chart(ct, {
            type: 'bar',
            data: {
                labels: topEtiquetas,
                datasets: [{
                    data: topDatos,
                    borderRadius: 8,
                    borderSkipped: 'bottom',
                    maxBarThickness: 46,
                    backgroundColor: topDatos.map(function (_, i) { return conAlfa(t2.acento, Math.max(.45, 1 - i * .16)); })
                }]
            },
            options: o2
        }));
    }

    // Al cambiar el tema se actualizan los colores de los gráficos
    document.addEventListener('ps-tema', function () {
        var t = tema();
        charts.forEach(function (ch) {
            var ds = ch.data.datasets[0];
            if (ch.config.type === 'line') {
                ds.borderColor = t.acento; ds.pointBackgroundColor = t.acento; ds.pointBorderColor = t.tarjeta;
            } else {
                ds.backgroundColor = ds.data.map(function (_, i) { return conAlfa(t.acento, Math.max(.45, 1 - i * .16)); });
            }
            ch.options.scales.x.ticks.color = t.suave;
            ch.options.scales.y.ticks.color = t.suave;
            ch.options.scales.y.grid.color = t.borde;
            ch.update('none');
        });
    });
})();
</script>
