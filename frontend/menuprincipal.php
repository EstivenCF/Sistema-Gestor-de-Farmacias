<?php
session_start();
include '../backend/conexion.php';

if (!isset($_SESSION['id_sesion'])) {
    header("Location: index.php");
    exit();
}

// Asegurar que id_usuario esté en sesión
if (!isset($_SESSION['id_usuario']) && isset($_SESSION['usuario'])) {
    $stmt = $conexion->prepare("SELECT id_usuario FROM usuarios WHERE usuario = ?");
    $stmt->execute([$_SESSION['usuario']]);
    $user = $stmt->fetch();
    if ($user) {
        $_SESSION['id_usuario'] = $user['id_usuario'];
    }
}

// 🔎 VALIDAR SESIÓN EN BD
$sql = "SELECT * FROM sesiones
        WHERE id_sesion = :id
        AND activa = TRUE
        AND fecha_expiracion > NOW()";

$stmt = $conexion->prepare($sql);
$stmt->execute([':id' => $_SESSION['id_sesion']]);

$sesion = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$sesion) {

    // 🔥 cerrar sesión en BD si está expirada
    if (isset($_SESSION['id_sesion'])) {
        $sqlClose = "UPDATE sesiones
                     SET activa = FALSE, fecha_cierre = NOW()
                     WHERE id_sesion = :id";

        $stmtClose = $conexion->prepare($sqlClose);
        $stmtClose->execute([':id' => $_SESSION['id_sesion']]);
    }

    session_destroy();

    header("Location: index.php?error=Sesión expirada");
    exit();
}

// ── Permisos: todo sale de la base de datos ──────────────────────────────
// Un permiso se decide así: si el USUARIO tiene uno propio guardado
// (usuario_permiso), ese manda; si no, vale lo que da su ROL (rol_permiso).
// Un permiso que no existe en el catálogo (tabla permisos) se niega.
// El rol Administrador siempre tiene acceso, para que nadie pueda quedarse
// sin entrar a la pantalla de permisos.
//
// Para agregar una opción nueva al sistema: crear la fila en `permisos`
// (con su módulo), usar ese mismo nombre en tieneAccesoModulo() y darle el
// permiso al rol desde Administración > Permisos de Usuarios.

// Nombres de archivo/URL que en la base se llaman distinto.
const ALIAS_PERMISOS = [
    'entrega'              => 'entregas',
    'desbloquear_usuarios' => 'desbloqueo_usuarios',
];

// Todos los permisos efectivos del usuario actual, en una sola consulta.
// Devuelve null si no se pudo consultar la base.
function permisosEfectivos($conexion)
{
    static $mapa = false;
    if ($mapa !== false) return $mapa;
    if (!isset($_SESSION['usuario_id'], $_SESSION['id_rol'])) return $mapa = [];
    try {
        $stmt = $conexion->prepare("
            SELECT p.nombre,
                   COALESCE(up.permitido, (rp.id_permiso IS NOT NULL)) AS permitido
            FROM permisos p
            LEFT JOIN usuario_permiso up ON up.id_permiso = p.id_permiso AND up.id_usuario = :u
            LEFT JOIN rol_permiso rp     ON rp.id_permiso = p.id_permiso AND rp.id_rol = :r
        ");
        $stmt->execute([':u' => $_SESSION['usuario_id'], ':r' => $_SESSION['id_rol']]);
        $mapa = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $mapa[$f['nombre']] = filter_var($f['permitido'], FILTER_VALIDATE_BOOLEAN);
        }
    } catch (PDOException $e) {
        $mapa = null;
    }
    return $mapa;
}

function tieneAccesoModulo($rol, $modulo)
{
    global $conexion;

    if ($modulo === 'notificaciones') return true;
    if ($rol === 'Administrador') return true;

    $nombre = ALIAS_PERMISOS[$modulo] ?? $modulo;
    $mapa = permisosEfectivos($conexion);

    if ($mapa === null) {
        return $modulo === 'dashboard'; // la base no respondió: solo el panel principal
    }
    return $mapa[$nombre] ?? false;
}

// Consulta para obtener imagen_url, nombre real y el nombre del ROL
$queryUser = $conexion->prepare("
    SELECT u.imagen_url, u.nombre, r.nombre AS nombre_rol
    FROM usuarios u
    JOIN roles r ON u.id_rol = r.id_rol
    WHERE u.usuario = ?
");
$queryUser->execute([$_SESSION['usuario']]);
$user_data = $queryUser->fetch(PDO::FETCH_ASSOC);

$foto_perfil = !empty($user_data['imagen_url']) ? "../" . $user_data['imagen_url'] : "../assets/img/usuarios/default.png";
$usuario_nombre_real = $user_data['nombre'] ?? $_SESSION['usuario'];
$rol_usuario = $user_data['nombre_rol'] ?? 'Sin Rol';

$usuario_nombre = $_SESSION['usuario'] ?? 'Usuario';

// "Mi Agenda" es la agenda personal de un repartidor: solo tiene sentido si este usuario
// es un repartidor activo (o tiene el rol Repartidor). Para el resto saldría siempre en 0.
$es_repartidor = ($rol_usuario === 'Repartidor');
if (!$es_repartidor && !empty($_SESSION['id_usuario'])) {
    try {
        $qRep = $conexion->prepare("SELECT 1 FROM repartidores WHERE id_usuario = :u AND activo = true LIMIT 1");
        $qRep->execute([':u' => $_SESSION['id_usuario']]);
        $es_repartidor = (bool) $qRep->fetchColumn();
    } catch (PDOException $e) { /* si falla la consulta, el enlace simplemente no se muestra */ }
}

// --- NUEVA CONSULTA PARA LA IMAGEN ---
$queryUser = $conexion->prepare("SELECT imagen_url FROM usuarios WHERE usuario = ?");
$queryUser->execute([$usuario_nombre]);
$userData = $queryUser->fetch(PDO::FETCH_ASSOC);

$foto_default = '/sistema-gestor-de-farmacias/assets/img/usuarios/default.png';
$foto_perfil = ($userData && !empty($userData['imagen_url'])) ? $userData['imagen_url'] : $foto_default;
// Si la foto guardada ya no está en disco, se usa la de por defecto (evita el 404 en toda la barra superior).
$ruta_foto = __DIR__ . '/../' . preg_replace('#^/?sistema-gestor-de-farmacias/#i', '', ltrim($foto_perfil, '/'));
if (!is_file($ruta_foto)) { $foto_perfil = $foto_default; }
// Avatar: foto propia si existe; si no, las iniciales del nombre
$tiene_foto = ($foto_perfil !== $foto_default);
$partes_nombre = preg_split('/\s+/', trim($usuario_nombre_real));
$iniciales = '';
foreach (array_slice($partes_nombre, 0, 2) as $pn) { $iniciales .= mb_strtoupper(mb_substr($pn, 0, 1)); }
if ($iniciales === '') { $iniciales = 'U'; }
$avatar_html = $tiene_foto
    ? '<span class="ps-avatar"><img src="' . htmlspecialchars($foto_perfil) . '" alt="' . htmlspecialchars($usuario_nombre_real) . '" onerror="this.remove()"></span>'
    : '<span class="ps-avatar">' . htmlspecialchars($iniciales) . '</span>';
?>


<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PharmaSystem</title>
    <link rel="icon" type="image/x-icon" sizes="32x32" href="../assets/img/Icon.ico">
    <script>
        // Tema y estado del menú, aplicados antes de pintar para evitar parpadeos
        try {
            var t = localStorage.getItem('pharma_tema');
            if (t !== 'claro' && t !== 'oscuro') t = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'oscuro' : 'claro';
            document.documentElement.dataset.tema = t;
            document.documentElement.dataset.bsTheme = t === 'oscuro' ? 'dark' : 'light';
            var estadoMenu = localStorage.getItem('sidebarStatus');
            if (estadoMenu === 'collapsed' || (estadoMenu === null && window.innerWidth >= 768 && window.innerWidth < 1200)) {
                document.documentElement.classList.add('ps-collapsed');
            }
        } catch (e) {}
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0,0" />
    <link rel="stylesheet" href="stylemenuprincipal.css">
    <link rel="stylesheet" href="shell.css?v=3">
    <link rel="stylesheet" href="shell-dark.css?v=1">

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>

<body class="ps-body">

    <?php
    $notificaciones = [];

    try {
        $stmt = $conexion->query("SELECT * FROM generar_alertas_inventario()");
        $notificaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $notificaciones = [];
    }

    $total_notificaciones = count($notificaciones);

    $notificaciones_vencimiento = array_filter($notificaciones, function ($n) {
        return $n['tipo_alerta'] === 'VENCIMIENTO';
    });
    $notificaciones_stock_critico = array_filter($notificaciones, function ($n) {
        return $n['tipo_alerta'] === 'STOCK_CRITICO';
    });
    $notificaciones_stock_agotado = array_filter($notificaciones, function ($n) {
        return $n['tipo_alerta'] === 'STOCK_AGOTADO';
    });
    $notificaciones_recall = array_filter($notificaciones, function ($n) {
        return $n['tipo_alerta'] === 'RECALL';
    });
    ?>

    <header class="ps-topbar">
        <div class="ps-top-left">
            <button id="toggleSidebar" class="ps-iconbtn" type="button" aria-label="Alternar menú">
                <span class="material-symbols-rounded">menu</span>
            </button>
            <a href="menuprincipal.php?mod=dashboard" class="ps-brand" aria-label="PharmaSystem">
                <span class="ps-brand-logo"><img src="../assets/img/Icon.png" alt=""></span>
                <span class="ps-brand-text">PharmaSystem</span>
            </a>
        </div>

        <div class="ps-top-right">
            <div class="ps-search search-wrapper" id="searchWrapper">
                <input type="text" id="searchInput" class="search-input-dynamic" placeholder="Buscar medicamento o módulo..." autocomplete="off" aria-label="Buscar">
                <div id="searchResults" class="search-results"></div>
                <button type="button" class="ps-iconbtn search-toggle-btn" id="searchToggle" aria-label="Buscar">
                    <span class="material-symbols-rounded">search</span>
                </button>
            </div>

            <button type="button" class="ps-iconbtn" id="themeBtn" aria-label="Cambiar tema">
                <span class="material-symbols-rounded" id="themeIcon">dark_mode</span>
            </button>

            <div class="notifications-dropdown ps-notif">
                <button class="ps-iconbtn ps-bell-ring" id="notifBell" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notificaciones">
                    <span class="material-symbols-rounded">notifications</span>
                    <?php if ($total_notificaciones > 0): ?>
                        <span class="badge-noti"><?php echo $total_notificaciones; ?></span>
                    <?php endif; ?>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow notif-dropdown">
                    <li class="dropdown-header fw-bold d-flex justify-content-between align-items-center">
                        Notificaciones
                        <?php if ($total_notificaciones > 0): ?>
                            <span class="badge bg-danger rounded-pill"><?php echo $total_notificaciones; ?></span>
                        <?php endif; ?>
                    </li>

                    <?php if ($total_notificaciones === 0): ?>
                        <li>
                            <div class="notif-empty text-center">
                                <i class="fas fa-bell-slash"></i>
                                <p>No hay notificaciones</p>
                            </div>
                        </li>
                    <?php else: ?>

                        <?php foreach ($notificaciones_vencimiento as $n): ?>
                            <li>
                                <a class="dropdown-item notif-item" href="menuprincipal.php?mod=<?php echo $n['url_destino']; ?>">
                                    <div class="notif-icon bg-danger">
                                        <i class="fas fa-calendar-times"></i>
                                    </div>
                                    <div class="notif-content">
                                        <p class="notif-title">
                                            <?php echo htmlspecialchars($n['medicamento_nombre']); ?>
                                        </p>
                                        <span class="notif-sub">
                                            Lote: <?php echo htmlspecialchars($n['numero_lote']); ?> |
                                            Vence en <?php echo $n['dias_restantes']; ?> días
                                        </span>
                                    </div>
                                </a>
                            </li>
                        <?php endforeach; ?>

                        <?php foreach ($notificaciones_stock_critico as $n): ?>
                            <li>
                                <a class="dropdown-item notif-item" href="menuprincipal.php?mod=<?php echo $n['url_destino']; ?>">
                                    <div class="notif-icon bg-warning">
                                        <i class="fas fa-exclamation-triangle"></i>
                                    </div>
                                    <div class="notif-content">
                                        <p class="notif-title">
                                            <?php echo htmlspecialchars($n['medicamento_nombre']); ?>
                                        </p>
                                        <span class="notif-sub">
                                            Lote: <?php echo htmlspecialchars($n['numero_lote']); ?> |
                                            Stock: <?php echo $n['cantidad']; ?> / <?php echo $n['stock_minimo']; ?> und
                                        </span>
                                    </div>
                                </a>
                            </li>
                        <?php endforeach; ?>

                        <?php foreach ($notificaciones_stock_agotado as $n): ?>
                            <li>
                                <a class="dropdown-item notif-item" href="menuprincipal.php?mod=<?php echo $n['url_destino']; ?>">
                                    <div class="notif-icon bg-dark">
                                        <i class="fas fa-box-open"></i>
                                    </div>
                                    <div class="notif-content">
                                        <p class="notif-title">
                                            <?php echo htmlspecialchars($n['medicamento_nombre']); ?>
                                        </p>
                                        <span class="notif-sub">
                                            Lote: <?php echo htmlspecialchars($n['numero_lote']); ?> |
                                            Stock AGOTADO
                                        </span>
                                    </div>
                                </a>
                            </li>
                        <?php endforeach; ?>

                        <?php foreach ($notificaciones_recall as $n): ?>
                            <li>
                                <a class="dropdown-item notif-item" href="menuprincipal.php?mod=<?php echo $n['url_destino']; ?>">
                                    <div class="notif-icon bg-danger">
                                        <i class="fas fa-skull-crossbones"></i>
                                    </div>
                                    <div class="notif-content">
                                        <p class="notif-title">
                                            <?php echo htmlspecialchars(substr($n['medicamento_nombre'], 0, 50)); ?>...
                                        </p>
                                        <span class="notif-sub">
                                            Alerta: <?php echo htmlspecialchars($n['numero_alerta']); ?> |
                                            Riesgo: <?php echo $n['nivel_riesgo']; ?> |
                                            Entidad: <?php echo htmlspecialchars($n['entidad_emisora']); ?>
                                        </span>
                                    </div>
                                </a>
                            </li>
                        <?php endforeach; ?>

                    <?php endif; ?>

                    <li class="dropdown-footer">
                        <a href="menuprincipal.php?mod=notificaciones" class="btn-ver-todas line">
                            Ver todas
                        </a>
                    </li>
                </ul>
            </div>

            <div class="dropdown">
                <div class="ps-avatar-wrap" role="button" id="userDropdown" data-bs-toggle="dropdown" aria-expanded="false" tabindex="0" aria-label="Menú de usuario">
                    <?php echo $avatar_html; ?>
                    <span class="ps-dot"></span>
                </div>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-2 py-2" aria-labelledby="userDropdown" style="border-radius: 15px; min-width: 220px;">
                    <li class="px-3 py-2 border-bottom mb-2">
                        <div class="d-flex align-items-center">
                            <div class="me-2">
                                <?php echo $avatar_html; ?>
                            </div>
                            <div>
                                <p class="mb-0 fw-bold" style="font-size: 0.9rem;"><?php echo htmlspecialchars($usuario_nombre_real); ?></p>
                                <small class="text-muted"><?php echo htmlspecialchars($rol_usuario); ?></small>
                            </div>
                        </div>
                    </li>

                    <!-- ⚠️ SOLO ADMINISTRADORES PUEDEN VER ESTAS OPCIONES -->
                    <?php if ($rol_usuario === 'Administrador'): ?>
                        <li>
                            <a class="dropdown-item d-flex align-items-center py-2" href="menuprincipal.php?mod=usuarios">
                                <span class="material-symbols-rounded me-2" style="font-size: 1.3rem;">manage_accounts</span>
                                Mi Usuario
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center py-2" href="menuprincipal.php?mod=permisos_usuarios">
                                <span class="material-symbols-rounded me-2" style="font-size: 1.3rem;">key</span>
                                Permisos
                            </a>
                        </li>
                        <li>
                            <hr class="dropdown-divider">
                        </li>
                    <?php endif; ?>
                    <li>
                        <a class="dropdown-item d-flex align-items-center py-2 text-danger" href="javascript:void(0);" onclick="confirmLogout()">
                            <span class="material-symbols-rounded me-2" style="font-size: 1.3rem;">logout</span>
                            Cerrar Sesión
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </header>

    <div class="ps-scrim" id="psScrim"></div>
    <div class="ps-tip" id="psTip"></div>

    <aside class="ps-sidebar" id="psSidebar">
        <nav class="ps-nav">
            <ul id="sidebarAccordion">

                    <?php
                    // ── Estructura del menú ─────────────────────────────────────────
                    // Para mover u ordenar opciones, basta editar este arreglo.
                    // Cada opción: [permiso, ?mod=, ícono, texto]. Un grupo con título
                    // muestra un subtítulo dentro del submenú. Si una categoría queda
                    // con una sola opción visible, se muestra como enlace directo.
                    $MENU_SIDEBAR = [
                        ['id' => 'Ventas', 'icono' => 'point_of_sale', 'texto' => 'Ventas', 'permiso' => 'ventas', 'grupos' => [
                            [null, [
                                ['registrar_venta', 'registrar_venta', 'add_shopping_cart', 'Registrar Venta'],
                                ['historial_ventas', 'historial_ventas', 'history', 'Historial de Ventas'],
                                ['pagos', 'pagos', 'payments', 'Pagos'],
                            ]],
                        ]],
                        ['id' => 'Clientes', 'icono' => 'groups', 'texto' => 'Clientes', 'permiso' => 'clientes', 'grupos' => [
                            [null, [['clientes', 'clientes', 'groups', 'Clientes']]],
                        ]],
                        ['id' => 'Inventario', 'icono' => 'inventory_2', 'texto' => 'Inventario', 'permiso' => 'inventario', 'grupos' => [
                            ['Productos y stock', [
                                ['medicamentos', 'medicamentos', 'medication', 'Medicamentos'],
                                ['lotes', 'lotes', 'inventory', 'Lotes'],
                                ['stock', 'stock', 'warehouse', 'Control de Stock'],
                                ['movimientos_inventario', 'movimientos_inventario', 'swap_horiz', 'Movimientos de Inventario'],
                                ['devoluciones', 'devoluciones', 'assignment_return', 'Devoluciones de Compra y Venta'],
                            ]],
                            ['Control de riesgo', [
                                ['vencimientos', 'vencimientos', 'event_busy', 'Vencimientos'],
                                ['alertas_stock', 'alertas_stock', 'warning', 'Alertas de Stock'],
                                ['recall', 'recall', 'report', 'Retiros de Lotes (Recall)'],
                            ]],
                            ['Catálogos', [
                                ['categorias', 'categorias', 'category', 'Categorías'],
                                ['presentaciones', 'presentaciones', 'view_in_ar', 'Presentaciones'],
                                ['laboratorios', 'laboratorios', 'science', 'Laboratorios'],
                            ]],
                        ]],
                        ['id' => 'Compras', 'icono' => 'shopping_cart_checkout', 'texto' => 'Compras', 'permiso' => 'compras', 'grupos' => [
                            [null, [
                                ['registrar_compra', 'registrar_compra', 'shopping_bag', 'Registrar Compra'],
                                ['historial_compras', 'historial_compras', 'receipt_long', 'Historial de Compras'],
                                ['recepcion', 'recepcion', 'inbox', 'Recepción de Compras'],
                                ['proveedores', 'proveedores', 'badge', 'Proveedores'],
                            ]],
                        ]],
                        ['id' => 'Delivery', 'icono' => 'local_shipping', 'texto' => 'Envíos', 'permiso' => 'delivery', 'grupos' => [
                            [null, [['agenda', 'agenda', 'assignment', 'Mi Agenda', 'repartidor']]],
                            ['Operación', [
                                ['entregas', 'entrega', 'inventory_2', 'Entregas'],
                                ['repartidores', 'repartidores', 'person', 'Repartidores'],
                                ['vehiculos', 'vehiculos', 'directions_car', 'Vehículos'],
                                ['devoluciones_delivery', 'devoluciones_delivery', 'assignment_return', 'Devoluciones de Entrega'],
                            ]],
                            ['Seguimiento', [
                                ['agendas_repartidores', 'agendas_repartidores', 'group', 'Agendas de Repartidores'],
                                ['calificaciones_clientes', 'calificaciones_clientes', 'reviews', 'Calificaciones de Clientes'],
                            ]],
                        ]],
                        ['id' => 'Caja', 'icono' => 'payments', 'texto' => 'Caja', 'permiso' => 'caja', 'grupos' => [
                            [null, [
                                ['apertura_caja', 'apertura_caja', 'lock_open', 'Apertura de Caja'],
                                ['cierre_caja', 'cierre_caja', 'lock', 'Cierre de Caja'],
                                ['movimientos_caja', 'movimientos_caja', 'sync_alt', 'Movimientos de Caja'],
                            ]],
                        ]],
                        ['id' => 'Ropa', 'icono' => 'checkroom', 'texto' => 'Ropa', 'permiso' => 'ropa', 'grupos' => [
                            [null, [['gestion_ropa', 'gestion_ropa', 'apparel', 'Productos']]],
                            ['Catálogos', [
                                ['tipo_ropa', 'tipo_ropa', 'style', 'Tipos de Ropa'],
                                ['marcas', 'marcas', 'sell', 'Marcas'],
                                ['fabricantes', 'fabricantes', 'factory', 'Fabricantes'],
                                ['colores', 'colores', 'palette', 'Colores'],
                                ['tallas', 'tallas', 'straighten', 'Tallas'],
                            ]],
                        ]],
                        ['id' => 'Admin', 'icono' => 'manage_accounts', 'texto' => 'Administración', 'permiso' => 'administracion', 'grupos' => [
                            ['Empresa', [
                                ['sucursales', 'sucursales', 'store', 'Sucursales'],
                                ['empresa', 'empresa', 'business', 'Datos de la Empresa'],
                                ['configuracion', 'configuracion', 'settings', 'Configuración'],
                            ]],
                            ['Usuarios y accesos', [
                                ['usuarios', 'usuarios', 'group', 'Usuarios'],
                                ['roles', 'roles', 'admin_panel_settings', 'Roles'],
                                ['permisos_usuarios', 'permisos_usuarios', 'shield_person', 'Permisos de Usuarios'],
                                ['usuarios_clientes', 'usuarios_clientes', 'badge', 'Accesos de Clientes'],
                            ]],
                            ['Comercial', [
                                ['ofertas', 'ofertas', 'local_offer', 'Ofertas'],
                                ['seguros_medicos', 'seguros_medicos', 'health_and_safety', 'Seguros Médicos'],
                            ]],
                        ]],
                        ['id' => 'Seguridad', 'icono' => 'security', 'texto' => 'Seguridad', 'permiso' => 'seguridad', 'grupos' => [
                            [null, [
                                ['sesiones', 'sesiones', 'vpn_key', 'Sesiones Activas'],
                                ['auditoria', 'auditoria', 'policy', 'Auditoría'],
                                ['desbloqueo_usuarios', 'desbloquear_usuarios', 'lock_open', 'Desbloqueo de Usuarios'],
                            ]],
                        ]],
                        ['id' => 'Reportes', 'icono' => 'analytics', 'texto' => 'Reportes', 'permiso' => 'reportes', 'grupos' => [
                            [null, [
                                ['reporte_ventas', 'reporte_ventas', 'bar_chart', 'Reporte de Ventas'],
                                ['reporte_inventario', 'reporte_inventario', 'inventory', 'Reporte de Inventario'],
                                ['reporte_vencimientos', 'reporte_vencimientos', 'notification_important', 'Reporte de Vencimientos'],
                                ['rentabilidad_medicamentos', 'rentabilidad_medicamentos', 'monetization_on', 'Rentabilidad'],
                                ['rotacion_productos', 'rotacion_productos', 'published_with_changes', 'Rotación de Productos'],
                            ]],
                        ]],
                    ];
                    $mod_actual = $_GET['mod'] ?? 'dashboard';
                    ?>

                    <!-- Dashboard -->
                    <?php if (tieneAccesoModulo($rol_usuario, 'dashboard')): ?>
                    <li>
                        <a href="menuprincipal.php?mod=dashboard" class="ps-link <?php echo $mod_actual === 'dashboard' ? 'active' : ''; ?>" data-tip="Dashboard">
                            <span class="material-symbols-rounded">dashboard</span>
                            <span class="ps-label">Dashboard</span>
                        </a>
                    </li>
                    <?php endif; ?>

                    <?php foreach ($MENU_SIDEBAR as $cat):
                        if (!tieneAccesoModulo($rol_usuario, $cat['permiso'])) continue;

                        // Opciones visibles para este usuario, ya agrupadas
                        $grupos_visibles = [];
                        $total_visibles = 0;
                        foreach ($cat['grupos'] as [$titulo, $opciones]) {
                            $visibles = [];
                            foreach ($opciones as $op) {
                                if (!tieneAccesoModulo($rol_usuario, $op[0])) continue;
                                if (($op[4] ?? '') === 'repartidor' && !$es_repartidor) continue;
                                $visibles[] = $op;
                            }
                            if ($visibles) { $grupos_visibles[] = [$titulo, $visibles]; $total_visibles += count($visibles); }
                        }
                        if ($total_visibles === 0) continue;

                        // Una sola opción: enlace directo, sin submenú
                        if ($total_visibles === 1):
                            $op = $grupos_visibles[0][1][0]; ?>
                            <li>
                                <a href="menuprincipal.php?mod=<?php echo $op[1]; ?>" class="ps-link <?php echo $mod_actual === $op[1] ? 'active' : ''; ?>" data-tip="<?php echo htmlspecialchars($cat['texto']); ?>">
                                    <span class="material-symbols-rounded"><?php echo $cat['icono']; ?></span>
                                    <span class="ps-label"><?php echo htmlspecialchars($cat['texto']); ?></span>
                                </a>
                            </li>
                        <?php continue; endif;

                        // ¿La página actual está dentro de esta categoría?
                        $abierta = false;
                        foreach ($grupos_visibles as [$t, $ops]) { foreach ($ops as $o) { if ($o[1] === $mod_actual) $abierta = true; } }
                        $idSub = 'submenu' . $cat['id'];
                    ?>
                        <!-- <?php echo htmlspecialchars($cat['texto']); ?> -->
                        <li class="ps-has-sub">
                            <a href="#<?php echo $idSub; ?>" class="ps-link <?php echo $abierta ? '' : 'collapsed'; ?>" data-bs-toggle="collapse" data-bs-target="#<?php echo $idSub; ?>" aria-expanded="<?php echo $abierta ? 'true' : 'false'; ?>" role="button">
                                <span class="material-symbols-rounded"><?php echo $cat['icono']; ?></span>
                                <span class="ps-label"><?php echo htmlspecialchars($cat['texto']); ?></span>
                                <span class="material-symbols-rounded ps-chev">chevron_right</span>
                            </a>
                            <ul class="ps-sub collapse <?php echo $abierta ? 'show' : ''; ?>" id="<?php echo $idSub; ?>" data-bs-parent="#sidebarAccordion">
                                <li class="ps-fly-title"><?php echo htmlspecialchars($cat['texto']); ?></li>
                                <?php foreach ($grupos_visibles as [$titulo, $ops]): ?>
                                    <?php if ($titulo): ?>
                                        <li class="ps-sub-title"><?php echo htmlspecialchars($titulo); ?></li>
                                    <?php endif; ?>
                                    <?php foreach ($ops as $op): ?>
                                        <li><a href="menuprincipal.php?mod=<?php echo $op[1]; ?>" class="<?php echo $mod_actual === $op[1] ? 'active' : ''; ?>"><?php echo htmlspecialchars($op[3]); ?></a></li>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </ul>
                        </li>
                    <?php endforeach; ?>

            </ul>
        </nav>

        <div class="ps-logout">
            <a href="javascript:void(0)" class="ps-link" onclick="confirmLogout()" data-tip="Cerrar Sesión">
                <span class="material-symbols-rounded">logout</span>
                <span class="ps-label">Cerrar Sesión</span>
            </a>
        </div>
    </aside>

    <main class="ps-main">
        <div class="content-area p-3">
                <?php
                // Aviso solo para el Administrador: si falta correr el parche de permisos,
                // los demás roles no verán algunas opciones del menú.
                if ($rol_usuario === 'Administrador') {
                    try {
                        $faltan = (int) $conexion->query("SELECT 19 - COUNT(*) FROM permisos WHERE nombre IN ('alertas_stock','consulta_usuarios','detalle_riesgo_lote','devoluciones','devoluciones_delivery','diagnostico_causa_raiz','generar_accion_recuperacion','laboratorios','movimientos_caja','movimientos_inventario','ofertas','presentaciones','principios_activos','recall','recepcion','redistribuir_stock_riesgo','rentabilidad_medicamentos','rotacion_productos','seguros_medicos')")->fetchColumn();
                        if ($faltan > 0) {
                            echo "<div class='alert alert-warning'><strong>Falta actualizar los permisos.</strong> Ejecuta <code>Parche_Permisos_2026-12.sql</code> en pgAdmin; mientras tanto, los usuarios que no son Administrador no verán $faltan opciones del menú.</div>";
                        }
                    } catch (PDOException $e) { /* sin aviso si la consulta falla */ }
                }
                ?>
                <?php
                // Sistema de carga de módulos unificado
                if (isset($_GET['mod'])) {
                    $mod = $_GET['mod'];
                    $found = false;
                    $folders = ['ventas', 'inventario', 'compras', 'clientes', 'delivery', 'caja', 'ropa', 'administracion', 'seguridad', 'reportes'];

                    if ($mod == 'dashboard') {
                        if (tieneAccesoModulo($rol_usuario, 'dashboard')) {
                            include 'dashboard.php';
                        } else {
                            include 'delivery/agenda.php';
                        }
                        $found = true;
                    } elseif ($mod == 'notificaciones') {
                        if (file_exists("notificaciones.php")) {
                            include 'notificaciones.php';
                            $found = true;
                        }
                    } else {
                        // 🔐 VALIDACIÓN DE ACCESO ANTES DE INCLUIR EL MÓDULO
                        if (!tieneAccesoModulo($rol_usuario, $mod)) {
                            echo "<div class='alert alert-danger m-4'>
                                    <span class='material-symbols-rounded me-2'>warning</span>
                                    <strong>Acceso denegado:</strong> No tienes permisos para acceder a este módulo.
                                </div>";
                            $found = true;
                        } else {
                            foreach ($folders as $folder) {
                                if (file_exists("$folder/$mod.php")) {
                                    include "$folder/$mod.php";
                                    $found = true;
                                    break;
                                }
                            }
                        }
                    }

                    if (!$found) {
                        echo "<h2 class='alert alert-danger'>Módulo '$mod' no encontrado</h2>";
                    }
                } else {
                    // Página de entrada por defecto (sin ?mod= en la URL) — si no
                    // tiene acceso al Dashboard (ej. un Repartidor), lo mandamos
                    // directo a su Agenda en vez de mostrarle un Dashboard vacío
                    // o un mensaje de error justo al entrar.
                    if (tieneAccesoModulo($rol_usuario, 'dashboard')) {
                        include 'dashboard.php';
                    } elseif (tieneAccesoModulo($rol_usuario, 'agenda')) {
                        include 'delivery/agenda.php';
                    } else {
                        echo "<div class='alert alert-info m-4'>
                                <span class='material-symbols-rounded me-2'>info</span>
                                Todavía no tienes ningún módulo asignado — pídele a un administrador que revise tus permisos.
                            </div>";
                    }
                }
                ?>
            </div>
    </main>

    <script>
        function confirmLogout() {
            Swal.fire({
                title: "¿Estás seguro?",
                text: "¿Realmente deseas cerrar tu sesión?",
                icon: "warning",
                showCancelButton: true,
                reverseButtons: true,
                confirmButtonColor: "#dc3545",
                cancelButtonColor: "#6c757d",
                confirmButtonText: "Confirmar",
                cancelButtonText: "Cancelar"
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = "../backend/cerrar_sesion.php";
                }
            });
        }

        function marcarNotificacionLeida(idNotificacion) {
            fetch('../backend/marcar_notificacion_leida.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    id_notificacion: idNotificacion
                })
            });
        }

        function limpiarNotificaciones() {
            Swal.fire({
                title: "¿Limpiar todas las notificaciones?",
                text: "Esta acción marcará todas las notificaciones como leídas",
                icon: "question",
                showCancelButton: true,
                confirmButtonColor: "#28a745",
                cancelButtonColor: "#6c757d",
                confirmButtonText: "Sí, limpiar",
                cancelButtonText: "Cancelar"
            }).then((result) => {
                if (result.isConfirmed) {
                    fetch('../backend/limpiar_notificaciones.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            }
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Notificaciones limpiadas',
                                    text: 'Todas las notificaciones han sido marcadas como leídas',
                                    timer: 1500,
                                    showConfirmButton: false
                                }).then(() => {
                                    location.reload();
                                });
                            } else {
                                Swal.fire('Error', 'No se pudieron limpiar las notificaciones', 'error');
                            }
                        })
                        .catch(error => {
                            Swal.fire('Error', 'Error de conexión', 'error');
                        });
                }
            });
        }

        // 🚀 ATAJO DE TECLADO: Ctrl + Shift + S para cerrar sesión
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && (e.key === 'S' || e.key === 's')) {
                e.preventDefault();
                confirmLogout();
            }
        });
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="shell.js?v=3"></script>
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
</body>

</html>
