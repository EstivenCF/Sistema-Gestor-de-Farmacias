<?php
// portal_cliente/frontend/login.php
// Login del portal de clientes. Sesión separada de la del personal.
if (session_status() === PHP_SESSION_NONE) session_start();
if (isset($_SESSION['id_cliente_portal'])) { header("Location: inicio.php"); exit(); }

// Cifras reales para la franja de abajo (si la base no responde, se omiten).
$cifras = null;
try {
    require_once __DIR__ . '/../../backend/conexion.php';
    $cifras = [
        'sucursales'   => (int) $conexion->query("SELECT COUNT(*) FROM sucursales WHERE estado = true")->fetchColumn(),
        'productos'    => (int) $conexion->query("SELECT COUNT(*) FROM medicamentos m JOIN productos p ON p.id_producto = m.id_producto WHERE p.estado = true")->fetchColumn(),
        'repartidores' => (int) $conexion->query("SELECT COUNT(*) FROM repartidores WHERE activo = true")->fetchColumn(),
    ];
} catch (Throwable $e) { $cifras = null; }
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Entrar | Farmacia Vitalis</title>
<link rel="icon" type="image/x-icon" sizes="32x32" href="../../assets/img/Icon.ico">
<link rel="icon" type="image/png" href="../../assets/img/Icon.png">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="../assets/js/tema.js"></script>
<link href="../assets/css/portal.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="lg-page">
<button class="lg-tema js-tema" onclick="alternarTema()" aria-label="Cambiar modo claro u oscuro"><span class="material-symbols-rounded">dark_mode</span></button>
<main class="lg-main">
<div class="lg-card">

  <!-- Lado izquierdo: presentación con vistas de ejemplo que van cambiando -->
  <section class="lg-hero">
    <span class="c1"></span><span class="c2"></span><span class="c3"></span>
    <div class="lg-top">
      <a class="lg-logo" href="login.php"><span class="ico"><span class="material-symbols-rounded">local_pharmacy</span></span>
        <span><b>Farmacia Vitalis</b><small>Portal de clientes</small></span></a>
      <span class="lg-pill"><i></i> Portal en línea</span>
    </div>

    <div>
      <h1>Tus medicamentos, directo a tu puerta.</h1>
      <p class="sub">Pide desde el catálogo con existencias reales, sigue tu entrega paso a paso y consulta todo lo que has comprado.</p>

      <div class="lg-feats" role="tablist" aria-label="Qué puedes hacer en el portal">
        <button type="button" class="lg-feat on" data-p="delivery" role="tab"><span class="material-symbols-rounded">local_shipping</span> Delivery</button>
        <button type="button" class="lg-feat" data-p="catalogo" role="tab"><span class="material-symbols-rounded">medication</span> Catálogo</button>
        <button type="button" class="lg-feat" data-p="historial" role="tab"><span class="material-symbols-rounded">receipt_long</span> Historial</button>
      </div>

      <div class="lg-prev" id="lgPrev">
        <div class="lg-panel" id="p-delivery">
          <div class="lg-fila">
            <div class="d-flex align-items-center gap-2"><div class="lg-chip"><span class="material-symbols-rounded">two_wheeler</span></div>
              <div><div class="lg-ttl">Tu pedido va en camino</div><div class="lg-sub">Con repartidor asignado</div></div></div>
            <span class="lg-tag">En camino</span>
          </div>
          <div class="lg-bar"><i data-w="75"></i></div>
          <div class="lg-etapas"><span class="ok">Recibido</span><span class="ok">Asignado</span><span class="ok">En camino</span><span>Entregado</span></div>
        </div>
        <div class="lg-panel" id="p-catalogo" hidden>
          <div class="lg-fila"><div class="lg-ttl">Existencias reales de tu sucursal</div><span class="lg-tag">Pide en línea</span></div>
          <div class="lg-item"><span>Paracetamol 500 mg<span class="st">Disponible</span></span><b>RD$ 85.00</b></div>
          <div class="lg-item"><span>Ibuprofeno 400 mg<span class="st">Disponible</span></span><b>RD$ 120.00</b></div>
          <div class="lg-item"><span>Amoxicilina 500 mg<span class="st poco">Pocas unidades</span></span><b>RD$ 210.00</b></div>
        </div>
        <div class="lg-panel" id="p-historial" hidden>
          <div class="lg-fila"><div class="lg-ttl">Todas tus compras en un solo lugar</div><span class="lg-tag">Historial</span></div>
          <div class="lg-item"><span>Pedido entregado<span class="st">Entregado</span></span><b>RD$ 540.00</b></div>
          <div class="lg-item"><span>Vuelve a pedir en un clic<span class="st">Reordenar</span></span><span class="material-symbols-rounded" style="font-size:1.1rem;color:var(--verde);">replay</span></div>
          <div class="lg-item"><span>Detalle con lote y vencimiento</span><span class="material-symbols-rounded" style="font-size:1.1rem;color:var(--verde);">fact_check</span></div>
        </div>
        <span class="ej">Vista de ejemplo</span>
      </div>
    </div>

    <?php if ($cifras): ?>
    <div class="lg-stats">
      <div><b data-n="<?= $cifras['sucursales'] ?>">0</b><span><?= $cifras['sucursales'] === 1 ? 'Sucursal' : 'Sucursales' ?></span></div>
      <div><b data-n="<?= $cifras['productos'] ?>">0</b><span>Medicamentos en catálogo</span></div>
      <div><b data-n="<?= $cifras['repartidores'] ?>">0</b><span><?= $cifras['repartidores'] === 1 ? 'Repartidor' : 'Repartidores' ?></span></div>
    </div>
    <?php endif; ?>
  </section>

  <!-- Lado derecho: acceso -->
  <section class="lg-form">
    <div>
      <div class="lg-modo" id="lgModo" role="tablist" aria-label="Modo de acceso">
        <span class="desliza"></span>
        <button type="button" class="on" data-m="login" role="tab">Iniciar sesión</button>
        <button type="button" data-m="reg" role="tab">Crear cuenta</button>
      </div>

      <div class="lg-vista" id="vLogin">
        <h2>Bienvenido de nuevo</h2>
        <p class="lead">Entra con tu usuario del portal para pedir y seguir tus entregas.</p>
        <div class="lg-err" id="lgErr"><span class="material-symbols-rounded">error</span><span id="lgErrTxt"></span></div>
        <div class="lg-campo"><label for="usuario">Usuario</label>
          <span class="material-symbols-rounded ic">person</span>
          <input type="text" id="usuario" placeholder="Tu usuario" autocomplete="username" autofocus></div>
        <div class="lg-campo"><label for="password">Contraseña</label>
          <span class="material-symbols-rounded ic">lock</span>
          <input type="password" id="password" placeholder="Tu contraseña" autocomplete="current-password">
          <button type="button" class="ojo" id="ver" tabindex="-1" aria-label="Mostrar contraseña"><span class="material-symbols-rounded" id="verIc">visibility</span></button>
          <div class="lg-mayus" id="lgMayus"><span class="material-symbols-rounded" style="font-size:1rem;">keyboard_capslock</span> Tienes las mayúsculas activadas</div></div>
        <div class="d-flex justify-content-end mb-3"><button type="button" class="lg-link" id="olvido">¿Olvidaste tu contraseña?</button></div>
        <button class="lg-entrar" id="btnEntrar" type="button"><span id="btnTxt">Entrar al portal</span><span class="material-symbols-rounded">arrow_forward</span></button>
      </div>

      <div class="lg-vista" id="vReg" hidden>
        <h2>¿Primera vez aquí?</h2>
        <p class="lead">Las cuentas del portal las activa la farmacia. Así de fácil:</p>
        <ul class="lg-pasos">
          <li><span class="n">1</span><div><b>Visítanos en cualquier sucursal</b><br><span class="text-muted">O llámanos. Solo necesitas decir tu nombre.</span></div></li>
          <li><span class="n">2</span><div><b>Te damos tu usuario y contraseña</b><br><span class="text-muted">El personal los registra en tu ficha de cliente.</span></div></li>
          <li><span class="n">3</span><div><b>Entra, pide y sigue tu entrega</b><br><span class="text-muted">Puedes cambiar tu contraseña desde tu perfil.</span></div></li>
        </ul>
        <button class="lg-entrar" id="irLogin" type="button"><span class="material-symbols-rounded" style="transform:none">arrow_back</span> Ya tengo mi usuario</button>
      </div>
    </div>
    <div class="lg-seguro"><span class="material-symbols-rounded">shield_lock</span> Tu sesión es privada y se cierra cuando sales del portal.</div>
  </section>
</div>
</main>
<footer class="lg-pie"><span>© <?= date('Y') ?> Farmacia Vitalis, S.R.L. Precios en RD$.</span><span>Los medicamentos con receta se despachan solo en sucursal.</span></footer>

<script>
const $ = id => document.getElementById(id);

// ---- Vistas de ejemplo: cambian solas cada 5 s y también al hacer clic ----
const paneles = ['delivery', 'catalogo', 'historial'];
let actual = 0, giro = null;
function mostrar(i, manual) {
  actual = i;
  document.querySelectorAll('.lg-feat').forEach((b, k) => b.classList.toggle('on', k === i));
  paneles.forEach((p, k) => { const el = $('p-' + p); el.hidden = k !== i; });
  const barra = document.querySelector('#p-delivery .lg-bar i');
  barra.style.width = '0';
  if (i === 0) requestAnimationFrame(() => setTimeout(() => barra.style.width = barra.dataset.w + '%', 60));
  if (manual) { clearInterval(giro); giro = setInterval(() => mostrar((actual + 1) % 3), 7000); }
}
document.querySelectorAll('.lg-feat').forEach((b, k) => b.addEventListener('click', () => mostrar(k, true)));
$('lgPrev').addEventListener('mouseenter', () => clearInterval(giro));
$('lgPrev').addEventListener('mouseleave', () => { clearInterval(giro); giro = setInterval(() => mostrar((actual + 1) % 3), 5000); });
giro = setInterval(() => mostrar((actual + 1) % 3), 5000);
mostrar(0);

// ---- Cifras que suben contando ----
document.querySelectorAll('.lg-stats b').forEach(el => {
  const meta = parseInt(el.dataset.n, 10) || 0, t0 = performance.now(), dur = 1100;
  (function paso(t) {
    const k = Math.min(1, (t - t0) / dur);
    el.textContent = Math.round(meta * (1 - Math.pow(1 - k, 3)));
    if (k < 1) requestAnimationFrame(paso);
  })(t0);
});

// ---- Iniciar sesión / Crear cuenta ----
function modo(m) {
  $('lgModo').classList.toggle('reg', m === 'reg');
  $('lgModo').querySelectorAll('button').forEach(b => b.classList.toggle('on', b.dataset.m === m));
  $('vLogin').hidden = m !== 'login'; $('vReg').hidden = m !== 'reg';
  if (m === 'login') $('usuario').focus();
}
$('lgModo').querySelectorAll('button').forEach(b => b.addEventListener('click', () => modo(b.dataset.m)));
$('irLogin').addEventListener('click', () => modo('login'));

// ---- Contraseña: ver / ocultar y aviso de mayúsculas ----
$('ver').addEventListener('click', () => {
  const p = $('password'), oculto = p.type === 'password';
  p.type = oculto ? 'text' : 'password';
  $('verIc').textContent = oculto ? 'visibility_off' : 'visibility';
});
$('password').addEventListener('keydown', e => { if (e.getModifierState) $('lgMayus').classList.toggle('on', e.getModifierState('CapsLock')); });
$('password').addEventListener('blur', () => $('lgMayus').classList.remove('on'));
$('olvido').addEventListener('click', () => Swal.fire({icon: 'info', title: '¿Olvidaste tu contraseña?',
  text: 'Por seguridad, la farmacia te la restablece. Pásate por cualquier sucursal o llámanos y te damos una nueva.', confirmButtonColor: '#2E8B57'}));

// ---- Entrar ----
function error(msg) {
  $('lgErrTxt').textContent = msg; $('lgErr').classList.add('on');
  const c = document.querySelector('.lg-form'); c.classList.remove('lg-shake'); void c.offsetWidth; c.classList.add('lg-shake');
}
async function iniciarSesion() {
  $('lgErr').classList.remove('on');
  const usuario = $('usuario').value.trim(), password = $('password').value;
  if (!usuario || !password) { error('Escribe tu usuario y tu contraseña.'); (usuario ? $('password') : $('usuario')).focus(); return; }
  const btn = $('btnEntrar'); btn.disabled = true;
  $('btnTxt').innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Entrando...';
  try {
    const r = await fetch('../backend/login.php', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({usuario, password})});
    const data = await r.json();
    if (data.success) { $('btnTxt').textContent = '¡Listo! Entrando...'; window.location.href = 'inicio.php'; return; }
    error(data.message || 'No pudimos iniciar sesión.');
  } catch (e) {
    error('No pudimos comunicarnos con la farmacia. Intenta de nuevo.');
  }
  btn.disabled = false; $('btnTxt').textContent = 'Entrar al portal';
}
$('btnEntrar').addEventListener('click', iniciarSesion);
$('password').addEventListener('keyup', e => { if (e.key === 'Enter') iniciarSesion(); });
$('usuario').addEventListener('keyup', e => { if (e.key === 'Enter') $('password').focus(); });
</script>
</body></html>
