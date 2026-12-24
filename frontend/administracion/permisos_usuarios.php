<?php
if (!isset($_SESSION['id_sesion'])) {
    header("Location: index.php");
    exit();
}

// Verificar que solo administradores puedan acceder
if ($rol_usuario !== 'Administrador') {
    echo "<div class='alert alert-danger m-4'>
            <span class='material-symbols-rounded me-2'>warning</span>
            <strong>Acceso denegado:</strong> Solo los administradores pueden gestionar permisos.
          </div>";
    exit();
}

// Obtener todos los usuarios
$stmt_usuarios = $conexion->prepare("
    SELECT u.id_usuario, u.nombre, u.usuario, u.imagen_url, r.nombre as rol_nombre, r.id_rol, u.estado
    FROM usuarios u
    JOIN roles r ON u.id_rol = r.id_rol
    WHERE u.estado = TRUE
    ORDER BY u.nombre
");
$stmt_usuarios->execute();
$usuarios = $stmt_usuarios->fetchAll(PDO::FETCH_ASSOC);

// Usuario seleccionado (por defecto el primero)
$usuario_seleccionado_id = isset($_GET['id_usuario']) ? intval($_GET['id_usuario']) : ($usuarios[0]['id_usuario'] ?? 0);

// Obtener datos del usuario seleccionado incluyendo la imagen
$stmt_usuario = $conexion->prepare("
    SELECT u.id_usuario, u.nombre, u.usuario, u.imagen_url, r.nombre as rol_nombre, r.id_rol
    FROM usuarios u
    JOIN roles r ON u.id_rol = r.id_rol
    WHERE u.id_usuario = ?
");
$stmt_usuario->execute([$usuario_seleccionado_id]);
$usuario_actual = $stmt_usuario->fetch(PDO::FETCH_ASSOC);

$imagen_perfil = '/sistema-gestor-de-farmacias/assets/img/usuarios/default.png';

if (!empty($usuario_actual['imagen_url'])) {
    $imagen_perfil = $usuario_actual['imagen_url'];
}

// Obtener permisos actuales del usuario — con respaldo: si no tiene un
// permiso propio guardado (usuario_permiso), se usa lo que su rol trae
// por defecto (rol_permiso). Antes esto solo miraba usuario_permiso, así
// que cualquier persona sin nada guardado todavía se veía con TODO
// apagado en pantalla, aunque su rol sí le diera acceso real a cosas.
$stmt_todos_permisos = $conexion->query("SELECT id_permiso, nombre FROM permisos");
$todos_permisos_catalogo = $stmt_todos_permisos->fetchAll(PDO::FETCH_ASSOC);

$stmt_overrides = $conexion->prepare("SELECT id_permiso, permitido FROM usuario_permiso WHERE id_usuario = ?");
$stmt_overrides->execute([$usuario_seleccionado_id]);
$overrides_map = [];
foreach ($stmt_overrides->fetchAll(PDO::FETCH_ASSOC) as $o) {
    $overrides_map[$o['id_permiso']] = filter_var($o['permitido'], FILTER_VALIDATE_BOOLEAN);
}

$stmt_del_rol = $conexion->prepare("SELECT id_permiso FROM rol_permiso WHERE id_rol = ?");
$stmt_del_rol->execute([$usuario_actual['id_rol']]);
$del_rol_map = array_flip($stmt_del_rol->fetchAll(PDO::FETCH_COLUMN));

$permisos_actuales_map = [];
foreach ($todos_permisos_catalogo as $p) {
    $activo = isset($overrides_map[$p['id_permiso']])
        ? $overrides_map[$p['id_permiso']]
        : isset($del_rol_map[$p['id_permiso']]);
    if ($activo) {
        $permisos_actuales_map[$p['nombre']] = true;
    }
}

// ── Catálogo de permisos agrupado por módulo (la pantalla se arma sola
//    desde la base de datos: un permiso nuevo aparece aquí sin tocar este archivo)
$SUBTITULOS_MODULO = [
    'Dashboard' => 'Panel principal', 'Ventas' => 'Módulo de ventas', 'Inventario' => 'Gestión de inventario',
    'Compras' => 'Gestión de compras', 'Clientes' => 'Gestión de clientes', 'Envíos' => 'Gestión de entregas',
    'Delivery' => 'Gestión de entregas', 'Caja' => 'Gestión de caja', 'Ropa' => 'Gestión de prendas',
    'Administración' => 'Configuración del sistema', 'Seguridad' => 'Seguridad del sistema', 'Reportes' => 'Reportes del sistema',
];
$COLORES_MODULO = ['success', 'info', 'warning', 'danger', 'primary', 'secondary', 'dark'];
try {
    $filas_catalogo = $conexion->query("
        SELECT p.nombre, p.tipo_accion, p.etiqueta, m.id_modulo, m.nombre AS modulo, m.icono, m.orden
        FROM permisos p
        JOIN modulos m ON m.id_modulo = p.id_modulo
        WHERE p.visible
        ORDER BY m.orden, m.id_modulo, (p.tipo_accion = 'MODULO') DESC, COALESCE(p.etiqueta, p.nombre)
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Aún no se corrió Parche_Permisos_2026-12.sql (faltan las columnas etiqueta y visible)
    $filas_catalogo = $conexion->query("
        SELECT p.nombre, p.tipo_accion, NULL AS etiqueta, m.id_modulo, m.nombre AS modulo, m.icono, m.orden
        FROM permisos p
        JOIN modulos m ON m.id_modulo = p.id_modulo
        ORDER BY m.orden, m.id_modulo, (p.tipo_accion = 'MODULO') DESC, p.nombre
    ")->fetchAll(PDO::FETCH_ASSOC);
}
$grupos_permisos = [];
foreach ($filas_catalogo as $f) {
    $g = &$grupos_permisos[$f['id_modulo']];
    if (!isset($g)) { $g = ['modulo' => $f['modulo'], 'icono' => $f['icono'] ?: 'apps', 'principal' => null, 'subs' => []]; }
    if ($f['tipo_accion'] === 'MODULO' && $g['principal'] === null) { $g['principal'] = $f; }
    else { $g['subs'][] = $f; }
    unset($g);
}
function etiquetaPermiso(array $p): string
{
    return $p['etiqueta'] ?: ucfirst(str_replace('_', ' ', $p['nombre']));
}
?>

<div class="container-fluid px-4 py-4">
    <!-- Título -->
    <div class="d-flex align-items-center mb-4 pb-2 border-bottom">
        <div>
            <h3 class="mb-0 text-success fw-bold">
                <span class="material-symbols-rounded align-middle me-2" style="font-size: 32px;">shield_person</span>
                Control de Acceso al Sistema
            </h3>
            <p class="text-muted mb-0">Gestione los permisos y niveles de acceso para cada usuario</p>
        </div>
    </div>

    <div class="row g-4">
        <!-- Panel Izquierdo: Selección de Usuario -->
        <div class="col-lg-3">
            <div class="card shadow-sm border-0 rounded-4 overflow-hidden">
                <div class="card-header bg-white border-0 pt-4 pb-2 px-4">
                    <h5 class="card-title mb-0">
                        <span class="material-symbols-rounded me-1 text-primary">person</span>
                        Datos Generales
                    </h5>
                </div>
                <div class="card-body px-4 pb-4">
                    <label class="form-label fw-semibold mb-2 text-muted">USUARIO A CONFIGURAR</label>
                    <select class="form-select form-select-lg mb-3 border-primary" id="selectUsuario" onchange="cambiarUsuario()" style="border-radius: 12px;">
                        <?php foreach ($usuarios as $u): ?>
                            <option value="<?php echo $u['id_usuario']; ?>" 
                                data-rol="<?php echo htmlspecialchars($u['rol_nombre']); ?>"
                                data-id-rol="<?php echo $u['id_rol']; ?>"
                                data-imagen="<?php echo htmlspecialchars($u['imagen_url'] ?? ''); ?>"
                                <?php echo $usuario_seleccionado_id == $u['id_usuario'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($u['nombre']); ?> (<?php echo htmlspecialchars($u['usuario']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <!-- Tarjeta de usuario en VERDE -->
                    <div class="text-center p-4 rounded-4 mt-3" style="background: linear-gradient(135deg, #059669 0%, #10b981 100%); box-shadow: 0 4px 15px rgba(5, 150, 105, 0.3);">
                        <div class="mb-3">
                            <div class="user-avatar-circle mx-auto mb-2" style="width: 80px; height: 80px; border-radius: 50%; background: rgba(255,255,255,0.2); display: flex; align-items: center; justify-content: center; overflow: hidden; border: 3px solid rgba(255,255,255,0.5);">
                                <img src="<?php echo $imagen_perfil; ?>" alt="Foto de perfil" class="user-avatar-img" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;" 
                                     onerror="this.src='../assets/img/usuarios/default.png'">
                            </div>
                        </div>
                        <h5 class="text-white mb-1"><?php echo htmlspecialchars($usuario_actual['nombre'] ?? ''); ?></h5>
                        <p class="text-white-50 mb-0">ID: <?php echo str_pad($usuario_actual['id_usuario'] ?? 0, 3, '0', STR_PAD_LEFT); ?></p>
                        <div class="mt-2">
                            <span class="badge bg-white text-success px-3 py-2 rounded-pill">
                                Rol Actual: <?php echo htmlspecialchars($usuario_actual['rol_nombre'] ?? ''); ?>
                            </span>
                        </div>
                    </div>
                    
                    <!-- Botón para cargar permisos por defecto según el rol -->
                    <button type="button" class="btn btn-outline-success w-100 mt-3 rounded-pill" onclick="cargarPermisosPorRol()" id="btnCargarPorRol" style="border-radius: 50px !important;">
                        <span class="material-symbols-rounded me-1">auto_awesome</span>
                        Cargar permisos por defecto del rol
                    </button>
                </div>
            </div>
        </div>

        <!-- Panel Derecho: Permisos -->
        <div class="col-lg-9">
            <form id="formPermisos" method="POST">
                <input type="hidden" name="id_usuario" id="id_usuario" value="<?php echo $usuario_seleccionado_id; ?>">
                <input type="hidden" name="accion" value="guardar_permisos">
                <input type="hidden" name="permisos_json" id="permisos_json">
                
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden">
                    <div class="card-header bg-white border-0 pt-4 pb-2 px-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h5 class="card-title mb-0">
                                <span class="material-symbols-rounded me-1 text-primary">toggle_on</span>
                                Permisos del Sistema
                            </h5>
                            <small class="text-muted">Active o desactive los permisos usando los interruptores</small>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary rounded-pill px-4" onclick="toggleAllPermissions(true)" style="border-radius: 50px !important;">
                                <span class="material-symbols-rounded me-1">select_all</span>
                                Seleccionar Todos
                            </button>
                            <button type="button" class="btn btn-outline-secondary rounded-pill px-4" onclick="toggleAllPermissions(false)" style="border-radius: 50px !important;">
                                <span class="material-symbols-rounded me-1">deselect</span>
                                Deseleccionar Todos
                            </button>
                            <button type="button" class="btn btn-outline-primary rounded-pill px-4" onclick="guardarComoDefectoRol()" id="btnGuardarRol" title="Los permisos que ves ahora pasan a ser el valor por defecto de todo el rol" style="border-radius: 50px !important;">
                                <span class="material-symbols-rounded me-1">groups</span>
                                Guardar como defecto del rol
                            </button>
                            <button type="submit" class="btn btn-success rounded-pill px-4" id="btnGuardar" style="border-radius: 50px !important; background: linear-gradient(135deg, #059669 0%, #10b981 100%); border: none;">
                                <span class="material-symbols-rounded me-1">save</span>
                                Guardar Cambios
                            </button>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        <div class="row g-4" id="permisosContainer">
                            <?php $i_color = 0; foreach ($grupos_permisos as $g):
                                $color = $COLORES_MODULO[$i_color++ % count($COLORES_MODULO)];
                                $clave = $g['principal']['nombre'] ?? ('mod_' . preg_replace('/[^a-z0-9]+/i', '_', $g['modulo']));
                                $activo_mod = $g['principal'] ? isset($permisos_actuales_map[$g['principal']['nombre']]) : true;
                            ?>
                            <div class="col-md-6 col-xl-4">
                                <div class="card modulo-card h-100 border-0 shadow-sm rounded-4">
                                    <div class="card-body p-3">
                                        <div class="d-flex justify-content-between align-items-center <?php echo $g['subs'] ? 'mb-2' : ''; ?>">
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="module-icon p-2 bg-<?php echo $color; ?> bg-opacity-10 rounded-3">
                                                    <span class="material-symbols-rounded text-<?php echo $color; ?>"><?php echo htmlspecialchars($g['icono']); ?></span>
                                                </div>
                                                <div>
                                                    <h6 class="mb-0 fw-bold"><?php echo htmlspecialchars($g['modulo']); ?></h6>
                                                    <small class="text-muted"><?php echo htmlspecialchars($SUBTITULOS_MODULO[$g['modulo']] ?? ''); ?></small>
                                                </div>
                                            </div>
                                            <?php if ($g['principal']): ?>
                                            <label class="ios-switch">
                                                <input type="checkbox" class="modulo-switch" data-modulo="<?php echo htmlspecialchars($g['principal']['nombre']); ?>" id="switch_<?php echo htmlspecialchars($clave); ?>" <?php echo $activo_mod ? 'checked' : ''; ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($g['subs']): ?>
                                        <div class="subpermisos ps-4 mt-2" id="subpermisos_<?php echo htmlspecialchars($clave); ?>" style="display: <?php echo $activo_mod ? 'block' : 'none'; ?>;">
                                            <div class="small text-muted mb-1">Submódulos:</div>
                                            <?php foreach ($g['subs'] as $sub): ?>
                                            <div class="form-check form-switch mb-1">
                                                <input class="form-check-input subpermiso-switch" type="checkbox" data-permiso="<?php echo htmlspecialchars($sub['nombre']); ?>" id="perm_<?php echo htmlspecialchars($sub['nombre']); ?>" <?php echo isset($permisos_actuales_map[$sub['nombre']]) ? 'checked' : ''; ?>>
                                                <label class="form-check-label small" for="perm_<?php echo htmlspecialchars($sub['nombre']); ?>"><?php echo htmlspecialchars(etiquetaPermiso($sub)); ?></label>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* iOS Switch Styles */
.ios-switch {
    position: relative;
    display: inline-block;
    width: 51px;
    height: 31px;
}

.ios-switch input {
    opacity: 0;
    width: 0;
    height: 0;
}

.slider {
    position: absolute;
    cursor: pointer;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: #ccc;
    transition: 0.3s;
    border-radius: 34px;
}

.slider:before {
    position: absolute;
    content: "";
    height: 27px;
    width: 27px;
    left: 2px;
    bottom: 2px;
    background-color: white;
    transition: 0.3s;
    border-radius: 50%;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

input:checked + .slider {
    background-color: #10b981;
}

input:checked + .slider:before {
    transform: translateX(20px);
}

input:focus + .slider {
    box-shadow: 0 0 1px #10b981;
}

input:disabled + .slider {
    opacity: 0.6;
    cursor: not-allowed;
}

/* Subpermisos switches */
.form-switch .form-check-input {
    width: 2em;
    height: 1em;
    cursor: pointer;
}

.form-switch .form-check-input:checked {
    background-color: #10b981;
    border-color: #10b981;
}

.modulo-card {
    transition: transform 0.2s, box-shadow 0.2s;
    border-radius: 16px !important;
    overflow: hidden;
}

.modulo-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 0.5rem 1rem rgba(0,0,0,0.1) !important;
}

.user-avatar-circle {
    transition: transform 0.3s ease;
}

.user-avatar-circle:hover {
    transform: scale(1.05);
}

.subpermisos {
    border-left: 2px solid #e5e7eb;
    margin-left: 8px;
    padding-left: 12px;
    transition: all 0.3s ease;
}

/* Tarjetas con border-radius consistente */
.card, .rounded-4 {
    border-radius: 16px !important;
}

.rounded-pill {
    border-radius: 50px !important;
}

.form-select, .form-control {
    border-radius: 12px !important;
}

/* Scroll personalizado */
#permisosContainer {
    max-height: calc(100vh - 280px);
    overflow-y: auto;
    padding-right: 5px;
}

#permisosContainer::-webkit-scrollbar {
    width: 6px;
}

#permisosContainer::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 10px;
}

#permisosContainer::-webkit-scrollbar-thumb {
    background: #c1c1c1;
    border-radius: 10px;
}

#permisosContainer::-webkit-scrollbar-thumb:hover {
    background: #10b981;
}

/* Animación de carga */
@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

.modulo-card {
    animation: fadeIn 0.3s ease-out;
}
</style>

<script>
// Estado actual de los permisos para detectar cambios
let estadoOriginal = {};

// Inicializar los event listeners
document.addEventListener('DOMContentLoaded', function() {
    // Inicializar estado original
    inicializarEstadoOriginal();
    
    // Configurar event listeners para mostrar/ocultar submódulos
    document.querySelectorAll('.modulo-switch').forEach(sw => {
        if (!sw.disabled) {
            sw.addEventListener('change', function() {
                const card = this.closest('.modulo-card');
                const subpermisosDiv = card.querySelector('.subpermisos');
                if (subpermisosDiv) {
                    subpermisosDiv.style.display = this.checked ? 'block' : 'none';
                    if (!this.checked) {
                        const subSwitches = card.querySelectorAll('.subpermiso-switch');
                        subSwitches.forEach(sub => sub.checked = false);
                    }
                }
            });
        }
    });
});

function inicializarEstadoOriginal() {
    document.querySelectorAll('.modulo-switch').forEach(sw => {
        if (!sw.disabled) {
            estadoOriginal[sw.getAttribute('data-modulo')] = sw.checked;
        }
    });
    document.querySelectorAll('.subpermiso-switch').forEach(sw => {
        estadoOriginal[sw.getAttribute('data-permiso')] = sw.checked;
    });
}

function cambiarUsuario() {
    const select = document.getElementById('selectUsuario');
    const userId = select.value;
    window.location.href = 'menuprincipal.php?mod=permisos_usuarios&id_usuario=' + userId;
}

function toggleAllPermissions(checked) {
    const moduloSwitches = document.querySelectorAll('.modulo-switch');
    moduloSwitches.forEach(sw => {
        if (!sw.disabled) {
            sw.checked = checked;
            const card = sw.closest('.modulo-card');
            const subpermisosDiv = card.querySelector('.subpermisos');
            if (subpermisosDiv) {
                subpermisosDiv.style.display = checked ? 'block' : 'none';
                if (!checked) {
                    const subSwitches = card.querySelectorAll('.subpermiso-switch');
                    subSwitches.forEach(sub => sub.checked = false);
                }
            }
        }
    });
}

function cargarPermisosPorRol() {
    const select = document.getElementById('selectUsuario');
    const selectedOption = select.options[select.selectedIndex];
    const idRol = selectedOption.getAttribute('data-id-rol');
    const nombreRol = selectedOption.getAttribute('data-rol');

    fetch(`../backend/obtener_permisos_rol.php?id_rol=${idRol}`)
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                Swal.fire('Error', data.message || 'No se pudieron cargar los permisos del rol.', 'error');
                return;
            }
            const permisos = data.permisos;

            // Módulos (incluye Dashboard, que ya no está fijo)
            document.querySelectorAll('.modulo-switch').forEach(sw => {
                const nombre = sw.getAttribute('data-modulo');
                if (!(nombre in permisos)) return;
                sw.checked = permisos[nombre];
                const card = sw.closest('.modulo-card');
                const subpermisosDiv = card?.querySelector('.subpermisos');
                if (subpermisosDiv) {
                    subpermisosDiv.style.display = permisos[nombre] ? 'block' : 'none';
                    if (!permisos[nombre]) {
                        card.querySelectorAll('.subpermiso-switch').forEach(sub => sub.checked = false);
                    }
                }
            });

            // Submódulos
            document.querySelectorAll('.subpermiso-switch').forEach(sw => {
                const nombre = sw.getAttribute('data-permiso');
                if (nombre in permisos) sw.checked = permisos[nombre];
            });

            Swal.fire({
                icon: 'success',
                title: 'Permisos cargados',
                text: `Se han cargado los permisos por defecto para el rol: ${nombreRol}`,
                confirmButtonColor: '#10b981',
                confirmButtonText: 'Aceptar'
            });
        })
        .catch(() => Swal.fire('Error', 'Error de conexión al cargar los permisos del rol.', 'error'));
}

function hayCambios() {
    const estadoActual = obtenerEstadoActual();
    return JSON.stringify(estadoOriginal) !== JSON.stringify(estadoActual);
}

function obtenerEstadoActual() {
    const estado = {};
    
    document.querySelectorAll('.modulo-switch').forEach(sw => {
        if (!sw.disabled) {
            estado[sw.getAttribute('data-modulo')] = sw.checked;
        }
    });
    
    document.querySelectorAll('.subpermiso-switch').forEach(sw => {
        estado[sw.getAttribute('data-permiso')] = sw.checked;
    });
    
    return estado;
}


// Guarda lo que se ve en pantalla como permisos por defecto del ROL del usuario elegido.
// Sirve para dar permisos a un rol nuevo sin tocar la base de datos.
function guardarComoDefectoRol() {
    const select = document.getElementById('selectUsuario');
    const opt = select.options[select.selectedIndex];
    const idRol = opt.getAttribute('data-id-rol');
    const nombreRol = opt.getAttribute('data-rol');

    if (nombreRol === 'Administrador') {
        Swal.fire('No se puede', 'El rol Administrador siempre tiene acceso a todo.', 'info');
        return;
    }

    Swal.fire({
        title: 'Cambiar el rol "' + nombreRol + '"',
        text: 'Los permisos que ves ahora serán el valor por defecto para TODOS los usuarios con este rol, salvo los que tengan un permiso propio distinto.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#10b981',
        confirmButtonText: 'Sí, guardar para el rol',
        cancelButtonText: 'Cancelar'
    }).then(async (r) => {
        if (!r.isConfirmed) return;
        try {
            const resp = await fetch('../backend/guardar_permisos_rol.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id_rol: parseInt(idRol), permisos: obtenerEstadoActual() })
            });
            const data = await resp.json();
            Swal.fire({
                icon: data.success ? 'success' : 'error',
                title: data.success ? 'Rol actualizado' : 'Error',
                text: data.message,
                confirmButtonColor: '#10b981'
            });
        } catch (e) {
            Swal.fire('Error', 'Error de conexión al guardar el rol.', 'error');
        }
    });
}

// Procesar formulario con AJAX
document.getElementById('formPermisos').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    if (!hayCambios()) {
        Swal.fire({
            icon: 'info',
            title: 'Sin cambios',
            text: 'No has realizado ningún cambio en los permisos. Realiza una modificación antes de guardar.',
            confirmButtonColor: '#10b981',
            confirmButtonText: 'Aceptar'
        });
        return;
    }
    
    const userId = document.getElementById('id_usuario').value;
    const estadoActual = obtenerEstadoActual();
    
    Swal.fire({
        title: 'Guardando permisos...',
        text: 'Por favor espere',
        allowOutsideClick: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });
    
    try {
        const response = await fetch('../backend/procesar_permisos.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                id_usuario: userId,
                permisos: estadoActual,
                accion: 'guardar_permisos'
            })
        });
        
        const result = await response.json();
        
        if (result.success) {
            estadoOriginal = estadoActual;
            
            Swal.fire({
                icon: 'success',
                title: '¡Éxito!',
                text: result.message,
                confirmButtonColor: '#10b981',
                confirmButtonText: 'Aceptar'
            });
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: result.message,
                confirmButtonColor: '#d33'
            });
        }
    } catch (error) {
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: 'Ocurrió un error al guardar los permisos',
            confirmButtonColor: '#d33'
        });
    }
});
</script>