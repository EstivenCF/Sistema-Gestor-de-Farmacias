<?php
// portal_cliente/frontend/_layout.php
// Cabecera y pie compartidos por las pantallas del portal.
require_once __DIR__ . '/../../backend/conexion.php';
require_once __DIR__ . '/../backend/_columnas.php';
if (session_status() === PHP_SESSION_NONE) session_start();

function pvHead(string $titulo): void { ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($titulo) ?> | Farmacia Vitalis</title>
<link rel="icon" type="image/x-icon" sizes="32x32" href="../../assets/img/Icon.ico">
<link rel="icon" type="image/png" href="../../assets/img/Icon.png">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="../assets/js/tema.js"></script>
<link href="../assets/css/portal.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="../assets/js/portal.js"></script>
</head>
<body>
<?php }

/** $activo: 'inicio' | 'cuenta' | 'perfil' | ''. La campana se muestra siempre ($campana se conserva por compatibilidad). */
function pvCabecera(string $activo, string $nombre, bool $campana = false, bool $buscador = false): void {
    global $conexion;
    // Foto de perfil: se consulta una vez por sesión y se guarda en ella.
    if (!empty($_SESSION['id_cliente_portal']) && !array_key_exists('foto_cliente_portal', $_SESSION)) {
        portalAsegurarColumnas($conexion);
        try {
            $q = $conexion->prepare("SELECT foto_url FROM clientes WHERE id_cliente = :c");
            $q->execute([':c' => $_SESSION['id_cliente_portal']]);
            $_SESSION['foto_cliente_portal'] = $q->fetchColumn() ?: null;
        } catch (PDOException $e) { $_SESSION['foto_cliente_portal'] = null; }
    }
    $foto = $_SESSION['foto_cliente_portal'] ?? null;
    if ($foto && !preg_match('/^cli_\d+_[a-f0-9]{10}\.(jpg|png|webp)$/', $foto)) $foto = null;
?>
<header class="pv-top"><div class="in">
  <a class="pv-logo" href="inicio.php"><span class="ico"><span class="material-symbols-rounded">local_pharmacy</span></span> Farmacia Vitalis</a>
  <?php if ($buscador): ?>
  <div class="pv-buscar"><span class="material-symbols-rounded">search</span>
    <input type="search" id="pvBuscar" placeholder="Buscar medicamento o categoría..." autocomplete="off"></div>
  <?php endif; ?>
  <nav class="pv-nav">
    <a class="lnk <?= $activo === 'inicio' ? 'act' : '' ?>" href="inicio.php">Catálogo</a>
    <a class="lnk <?= in_array($activo, ['cuenta', 'perfil'], true) ? 'act' : '' ?>" href="historial.php">Mi cuenta</a>
    <button class="pv-tema js-tema" onclick="alternarTema()" aria-label="Cambiar modo claro u oscuro"><span class="material-symbols-rounded">dark_mode</span></button>
    <span style="position:relative;">
      <button class="pv-icono js-campana" onclick="toggleNotificaciones(event)" title="Notificaciones" aria-label="Notificaciones"><span class="material-symbols-rounded">notifications</span>
        <span class="pv-badge" id="campanaBadge" style="display:none;">0</span></button>
      <div class="panel-notif" id="panelNotif">
        <div class="notif-header"><strong style="font-size:.85rem;">Notificaciones</strong>
          <a href="#" style="font-size:.75rem;" onclick="marcarTodasLeidas();return false;">Marcar todas como leídas</a></div>
        <div id="listaNotificaciones"><div class="text-center py-3"><div class="spinner-border spinner-border-sm text-success"></div></div></div>
      </div>
    </span>
    <a class="pv-icono" href="checkout.php" title="Mi carrito"><span class="material-symbols-rounded">shopping_cart</span>
      <span class="pv-badge js-carrito-badge" style="display:none;">0</span></a>
    <a class="pv-user lnk-perfil <?= $activo === 'perfil' ? 'act' : '' ?>" href="perfil.php" title="Mi perfil"><?php if ($foto): ?><img class="pv-mini-av" src="../assets/img/perfiles/<?= htmlspecialchars($foto) ?>" alt=""><?php else: ?><span class="material-symbols-rounded" style="font-size:1.25rem;">account_circle</span><?php endif; ?> <?= htmlspecialchars($nombre) ?></a>
    <a class="pv-icono" href="#" onclick="PV.salir();return false;" title="Cerrar sesión"><span class="material-symbols-rounded">logout</span></a>
  </nav>
</div></header>
<!-- Barra inferior: solo se ve en celulares -->
<nav class="pv-bottom" aria-label="Navegación principal">
  <a href="inicio.php" class="<?= $activo === 'inicio' ? 'act' : '' ?>"><span class="material-symbols-rounded">storefront</span>Catálogo</a>
  <a href="checkout.php"><span class="material-symbols-rounded">shopping_cart</span>Carrito<span class="pv-badge js-carrito-badge" style="display:none;">0</span></a>
  <a href="mi_cuenta.php" class="<?= $activo === 'cuenta' ? 'act' : '' ?>"><span class="material-symbols-rounded">receipt_long</span>Pedidos</a>
  <a href="perfil.php" class="<?= $activo === 'perfil' ? 'act' : '' ?>"><span class="material-symbols-rounded">person</span>Perfil</a>
</nav>
<?php }

/**
 * Tarjeta de encabezado de "Mi cuenta" con las tres pestañas.
 * $tab: 'activo' | 'historial' | 'perfil'. Los contadores se rellenan por JS (ids pvCntActivo / pvCntHistorial).
 */
/** Solo la fila de pestañas de Mi cuenta. $tab: 'activo' | 'historial' | 'perfil'. */
function pvTabsSolo(string $tab): void {
    $t = function (string $id, string $href, string $icono, string $texto, ?string $cnt) use ($tab) {
        $cls = $tab === $id ? 'on' : '';
        $badge = $cnt ? '<span class="cnt" id="' . $cnt . '">0</span>' : '';
        return '<a class="pv-tab ' . $cls . '" href="' . $href . '"><span class="material-symbols-rounded">' . $icono . '</span> ' . $texto . ' ' . $badge . '</a>';
    };
    ?>
    <div class="pv-tabs">
      <?= $t('activo', 'mi_cuenta.php', 'local_shipping', 'Pedido activo', 'pvCntActivo') ?>
      <?= $t('historial', 'historial.php', 'receipt_long', 'Historial de compras', 'pvCntHistorial') ?>
      <?= $t('perfil', 'perfil.php', 'person', 'Mi perfil', null) ?>
    </div>
<?php }

/** Tarjeta de encabezado de "Mi cuenta" con título, botón de pedido y las tres pestañas. */
function pvTabsCuenta(string $tab, string $titulo, string $subtitulo): void { ?>
  <section class="pv-cuenta-head">
    <div class="top">
      <div>
        <h1><?= htmlspecialchars($titulo) ?></h1>
        <p><?= htmlspecialchars($subtitulo) ?></p>
      </div>
      <a href="inicio.php" class="btn btn-verde"><span class="material-symbols-rounded" style="font-size:1.1rem;">add_shopping_cart</span> Hacer un pedido</a>
    </div>
    <?php pvTabsSolo($tab); ?>
  </section>
<?php }

function pvPie(): void { ?>
<footer class="pv-foot">© <?= date('Y') ?> Farmacia Vitalis, S.R.L. · Precios en RD$ · Los medicamentos con receta se despachan solo en sucursal.</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
<?php }

/** Exige sesión del portal; devuelve el nombre del cliente. */
function pvSesion(): string {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (!isset($_SESSION['id_cliente_portal'])) { header('Location: login.php'); exit(); }
    return $_SESSION['nombre_cliente_portal'] ?? 'Cliente';
}
