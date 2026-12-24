<?php
// portal_cliente/frontend/inicio.php — inicio y catálogo en línea
require_once __DIR__ . '/_layout.php';
$nombre = pvSesion();
pvHead('Catálogo');
pvCabecera('inicio', $nombre, false, true);
?>
<main class="pv-wrap">
  <section class="pv-hero">
    <div style="position:relative;z-index:1;">
      <span class="pill"><span class="material-symbols-rounded" style="font-size:1rem;">local_shipping</span> Envío a domicilio o retiro en sucursal</span>
      <h1>Hola, <?= htmlspecialchars(explode(' ', trim($nombre))[0]) ?>. ¿Qué necesitas hoy?</h1>
      <p>Pide tus medicamentos con el stock real de la farmacia y sigue tu entrega en tiempo real.</p>
      <a href="#catalogo" class="btn btn-blanco px-4">Explorar catálogo</a>
      <a href="mi_cuenta.php" class="btn btn-outline-light ms-2">Ver mis pedidos</a>
    </div>
    <span class="material-symbols-rounded deco">medication</span>
  </section>

  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-4" id="catalogo">
    <div>
      <h2 class="h5 fw-bold mb-0">Categorías de salud</h2>
      <small class="text-muted">Selecciona una especialidad para filtrar el catálogo</small>
    </div>
    <div class="d-flex align-items-center gap-2">
      <span class="material-symbols-rounded text-muted">storefront</span>
      <select id="selSucursal" class="form-select form-select-sm" style="min-width:200px;" aria-label="Sucursal"></select>
    </div>
  </div>
  <div class="pv-cats" id="cats"></div>

  <div class="d-flex justify-content-between align-items-end mt-3 mb-2">
    <h2 class="h5 fw-bold mb-0" id="tituloLista">Productos disponibles</h2>
    <small class="text-muted" id="conteo"></small>
  </div>
  <div class="pv-grid" id="grid"><div class="text-muted p-4">Cargando catálogo...</div></div>
  <div class="pv-paginas" id="paginas"></div>
</main>
<?php pvPie(); ?>
<script>
let categoria = 0, pagina = 1, texto = '';
const $ = id => document.getElementById(id);

async function iniciar() {
  const perfil = await PV.api('../backend/mi_perfil.php');
  const sel = $('selSucursal');
  if (perfil.success && perfil.sucursales.length) {
    let actual = PV.sucursal();
    if (!perfil.sucursales.some(s => +s.id_sucursal === actual)) actual = +perfil.sucursales[0].id_sucursal;
    PV.setSucursal(actual);
    sel.innerHTML = perfil.sucursales.map(s => `<option value="${s.id_sucursal}" ${+s.id_sucursal === actual ? 'selected' : ''}>${PV.esc(s.nombre)}</option>`).join('');
  }
  sel.addEventListener('change', () => { PV.setSucursal(+sel.value); PV.vaciar(); categoria = 0; pagina = 1; cargarCategorias(); cargar(); });
  let t; $('pvBuscar').addEventListener('input', e => { clearTimeout(t); t = setTimeout(() => { texto = e.target.value.trim(); pagina = 1; cargar(); }, 300); });
  cargarCategorias(); cargar();
}

async function cargarCategorias() {
  const d = await PV.api('../backend/listar_categorias.php?id_sucursal=' + PV.sucursal());
  const cont = $('cats');
  if (!d.success) { cont.innerHTML = ''; return; }
  const total = d.categorias.reduce((a, c) => a + (+c.total), 0);
  const card = (id, nombre, n) => `<button class="pv-catcard ${categoria === id ? 'act' : ''}" data-c="${id}">
      <span class="ic"><span class="material-symbols-rounded">${id === 0 ? 'apps' : iconoCategoria(nombre)}</span></span>
      <span class="nm">${PV.esc(nombre)}</span><span class="ct">${n} ${n === 1 ? 'producto' : 'productos'}</span></button>`;
  cont.innerHTML = card(0, 'Todo el catálogo', total) + d.categorias.map(c => card(+c.id_categoria, c.nombre, +c.total)).join('');
  cont.querySelectorAll('.pv-catcard').forEach(b => b.addEventListener('click', () => { categoria = +b.dataset.c; pagina = 1; cargarCategorias(); cargar(); }));
}

const sinTildes = s => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
function iconoCategoria(nombre) {
  const n = sinTildes(nombre);
  const mapa = [[/analges|dolor|fiebre/, 'healing'], [/vitamin|suplement/, 'nutrition'], [/antibiot|infecc/, 'biotech'],
    [/cronic|presion|hiperten|diabet|cardio/, 'monitor_heart'], [/dermat|piel/, 'dry'], [/infantil|pediat|bebe/, 'child_care'],
    [/primeros|botiquin|curacion/, 'medical_services'], [/gastro|estomag|digest/, 'water_drop'], [/alergi|respir|gripe|tos/, 'air']];
  const m = mapa.find(([re]) => re.test(n));
  return m ? m[1] : 'medication';
}
function iconoPresentacion(pres) {
  const n = sinTildes(pres);
  if (/jarabe|suspension|solucion|liquid/.test(n)) return 'medication_liquid';
  if (/crema|pomada|gel|unguento/.test(n)) return 'sanitizer';
  if (/inyect|ampolla|vial/.test(n)) return 'vaccines';
  if (/gota|colirio|spray|nasal/.test(n)) return 'water_drop';
  if (/tableta|capsula|comprimido|pastilla/.test(n)) return 'pill';
  return 'medication';
}

async function cargar() {
  const p = new URLSearchParams({id_sucursal: PV.sucursal(), categoria, pagina, q: texto});
  const d = await PV.api('../backend/listar_catalogo.php?' + p);
  const grid = $('grid');
  if (!d.success) { grid.innerHTML = `<div class="pv-aviso">${PV.esc(d.message || 'No se pudo cargar el catálogo.')}</div>`; $('paginas').innerHTML = ''; return; }
  $('conteo').textContent = d.total + (d.total === 1 ? ' producto' : ' productos');
  if (!d.items.length) { grid.innerHTML = '<div class="text-muted p-4">No encontramos productos con ese filtro en esta sucursal.</div>'; $('paginas').innerHTML = ''; return; }
  grid.innerHTML = d.items.map(tarjeta).join('');
  grid.querySelectorAll('[data-add]').forEach(b => b.addEventListener('click', () => agregar(JSON.parse(b.dataset.p))));
  $('paginas').innerHTML = d.paginas > 1 ? Array.from({length: d.paginas}, (_, i) => `<button class="pv-pag ${i + 1 === d.pagina ? 'act' : ''}" data-pg="${i + 1}">${i + 1}</button>`).join('') : '';
  $('paginas').querySelectorAll('[data-pg]').forEach(b => b.addEventListener('click', () => { pagina = +b.dataset.pg; cargar(); window.scrollTo({top: 360, behavior: 'smooth'}); }));
}

function tarjeta(p) {
  const urlImg = !p.imagen_url ? '' : (/^(https?:)?\//.test(p.imagen_url) ? p.imagen_url : '../../' + p.imagen_url);
  const img = urlImg ? `<img src="${PV.esc(urlImg)}" alt="${PV.esc(p.nombre)}" loading="lazy" onerror="this.remove()">` : '';
  const sub = [p.concentracion, p.presentacion, p.categoria].filter(Boolean).join(' · ');
  const etq = p.requiere_receta ? '<span class="pv-etq etq-receta">Requiere receta</span>'
            : (p.stock <= 5 ? `<span class="pv-etq etq-poco">Quedan ${p.stock}</span>` : '<span class="pv-etq etq-libre">Venta libre</span>');
  const datos = JSON.stringify({id: p.id_medicamento, nombre: p.nombre, precio: p.precio, exento: p.exento_itbis, stock: p.stock});
  const boton = p.requiere_receta
    ? '<button class="btn btn-sm btn-borde" disabled title="Se despacha en sucursal con receta">En sucursal</button>'
    : `<button class="btn btn-sm btn-verde" data-add data-p='${PV.esc(datos).replace(/'/g, '&#39;')}'><span class="material-symbols-rounded" style="font-size:1rem;">add_shopping_cart</span> Agregar</button>`;
  return `<article class="pv-prod"><div class="pv-img"><span class="material-symbols-rounded">${iconoPresentacion(p.presentacion)}</span>${img}</div>
    ${etq}<h3>${PV.esc(p.nombre)}</h3><div class="sub">${PV.esc(sub)}</div>
    <div class="pie"><span class="pv-precio">${PV.money(p.precio)}</span>${boton}</div></article>`;
}

function agregar(p) {
  if (PV.agregar(p)) {
    Swal.fire({toast: true, position: 'bottom-end', icon: 'success', title: 'Agregado al carrito', showConfirmButton: true,
               confirmButtonText: 'Ver carrito', confirmButtonColor: '#2E8B57', timer: 2500, timerProgressBar: true})
        .then(r => { if (r.isConfirmed) window.location.href = 'checkout.php'; });
  } else {
    Swal.fire({toast: true, position: 'bottom-end', icon: 'info', title: 'Ya tienes la cantidad máxima de este producto', showConfirmButton: false, timer: 2500});
  }
}
iniciar();
</script>
