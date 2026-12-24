<?php
// portal_cliente/frontend/detalle_pedido.php?id=<id_venta>
// Detalle de un pedido del historial: etapas, productos con lote y vencimiento,
// resumen de pago, datos de entrega y opción de volver a pedir.
require_once __DIR__ . '/_layout.php';
$nombre = pvSesion();
$id = (int) ($_GET['id'] ?? 0);
pvHead('Detalle del pedido');
pvCabecera('cuenta', $nombre);
?>
<main class="pv-wrap">
  <a class="pv-volver" href="historial.php"><span class="material-symbols-rounded" style="font-size:1.2rem;">arrow_back</span> Volver al historial de pedidos</a>
  <div id="contenido"><div class="text-center py-5"><div class="spinner-border text-success"></div></div></div>
</main>

<script>
const ID_VENTA = <?= $id ?>;
const ESTADO_PILL = {
  PENDIENTE:['neutro','schedule','Pendiente'], ASIGNADA:['curso','two_wheeler','Asignada'], EN_CAMINO:['curso','local_shipping','En ruta'],
  REPROGRAMADA:['neutro','event_repeat','Reprogramada'], ENTREGADA:['ok','check_circle','Entregado'], PARCIAL:['ok','check_circle','Entrega parcial'],
  RETIRO:['ok','storefront','Retiro en sucursal'], CANCELADA:['mal','cancel','Cancelado'], FALLIDA:['mal','error','No entregado'],
  INTERRUMPIDA:['mal','error','Interrumpida'], DEVOLUCION:['neutro','undo','En devolución']
};
let DATOS = null;

function fechaHora(f) {
  const d = new Date(String(f).replace(' ', 'T'));
  return isNaN(d) ? '' : d.toLocaleDateString('es-DO', {day: '2-digit', month: 'long', year: 'numeric'}) + ' a las ' + d.toLocaleTimeString('es-DO', {hour: '2-digit', minute: '2-digit'});
}
function vence(f) {
  if (!f) return '';
  const d = new Date(String(f).replace(' ', 'T'));
  return isNaN(d) ? '' : d.toLocaleDateString('es-DO', {month: '2-digit', year: 'numeric'});
}
function iconoItem(it) {
  const p = (it.presentacion || '').toLowerCase();
  if (/jarabe|suspens|gota|solu/.test(p)) return 'water_drop';
  if (/crema|ung|gel|pomada/.test(p)) return 'sanitizer';
  if (/inyec|amp/.test(p)) return 'vaccines';
  return 'medication';
}
function urlImagen(u) { return /^(https?:)?\/\//.test(u) || u.startsWith('/') ? u : '../../' + u; }

function pintar(d) {
  const p = d.pedido, entrega = !!p.id_entrega;
  const est = entrega ? p.estado_nombre : 'RETIRO';
  const ui = ESTADO_PILL[est] || ['neutro', 'info', est];
  const unid = d.items.reduce((a, x) => a + x.cantidad, 0);

  let tiempo = '';
  if (est === 'ENTREGADA' && p.fecha_pedido && p.fecha_entrega_real) {
    const min = Math.round((new Date(p.fecha_entrega_real.replace(' ', 'T')) - new Date(p.fecha_pedido.replace(' ', 'T'))) / 60000);
    if (min > 0) tiempo = min < 60 ? `Completado en ${min} min` : `Completado en ${Math.floor(min / 60)} h ${min % 60} min`;
  }
  const linea = entrega
    ? lineaSeguimiento(p).replace('class="pv-steps"', 'class="pv-steps grande"')
    : '<div class="pv-aviso-paso">Este pedido se retiró en sucursal, así que no tiene seguimiento de delivery.</div>';

  const subtitulo = est === 'ENTREGADA' && p.fecha_entrega_real
    ? `Realizado el ${fechaHora(p.fecha)} • Entregado el ${fechaHora(p.fecha_entrega_real)}`
    : `Realizado el ${fechaHora(p.fecha)}`;

  const items = d.items.map(it => {
    const img = it.imagen_url ? `<img src="${PV.esc(urlImagen(it.imagen_url))}" alt="" onerror="this.remove()">` : '';
    const lotes = it.lotes.map(l => `Lote ${PV.esc(l.lote)}${l.vence ? ' • Vence ' + vence(l.vence) : ''}`).join(' | ');
    return `<div class="pv-item">
      <div class="im">${img}<span class="material-symbols-rounded" style="font-size:1.7rem;${img ? 'display:none' : ''}">${iconoItem(it)}</span></div>
      <div class="in"><div class="nm">${PV.esc(it.nombre)}</div>
        <div class="mt">${it.presentacion ? PV.esc(it.presentacion) + ' • ' : ''}Cantidad: ${it.cantidad}${it.requiere_receta ? ' • <span style="color:var(--rojo);">Con receta</span>' : ''}</div>
        ${lotes ? `<div class="mt">${lotes}</div>` : ''}</div>
      <div class="pr">${PV.money(it.subtotal)}<small>${PV.money(it.precio_unitario)} c/u</small></div></div>`;
  }).join('');

  const dir = entrega
    ? [p.direccion_entrega, p.barrio_entrega, p.ciudad_entrega].filter(Boolean).map(PV.esc).join(', ') + (p.referencia_entrega ? `<div class="mt" style="font-size:.76rem;color:var(--gris);">Ref.: ${PV.esc(p.referencia_entrega)}</div>` : '')
    : 'Retiro en sucursal';
  const vehiculo = [p.vehiculo_tipo, p.vehiculo_placa].filter(Boolean).map(PV.esc).join(' • ');

  document.getElementById('contenido').innerHTML = `
    <div class="pv-det-head">
      <div>
        <h1>Pedido ${PV.esc(p.numero_documento || '#' + p.id_venta)} <span class="pv-estado ${ui[0]}"><span class="material-symbols-rounded">${ui[1]}</span>${ui[2]}</span></h1>
        <p>${subtitulo}${p.sucursal ? ' • ' + PV.esc(p.sucursal) : ''}</p>
      </div>
      <div class="d-flex gap-2 flex-wrap">
        ${p.numero_seguimiento && ['PENDIENTE','ASIGNADA','EN_CAMINO','REPROGRAMADA'].includes(est) ? '<a class="btn btn-borde" href="mi_cuenta.php"><span class="material-symbols-rounded" style="font-size:1.1rem;">local_shipping</span> Seguir pedido</a>' : ''}
        <button class="btn btn-verde" onclick="reordenarTodo()"><span class="material-symbols-rounded" style="font-size:1.1rem;">replay</span> Reordenar pedido completo</button>
      </div>
    </div>

    <div class="pv-det-grid">
      <div>
        <section class="pv-card">
          <div class="enc"><h2>Línea de tiempo de la entrega</h2>${tiempo ? `<span class="tag">${tiempo}</span>` : ''}</div>
          ${linea}
        </section>
        <section class="pv-card">
          <div class="enc"><h2>Medicamentos y productos</h2><span class="tag">${unid} ${unid === 1 ? 'artículo' : 'artículos'}</span></div>
          ${items || '<div class="text-muted small">Este pedido no tiene detalle.</div>'}
        </section>
      </div>

      <div>
        <section class="pv-card">
          <h2>Resumen financiero</h2>
          <div class="pv-fila"><span>Subtotal</span><span>${PV.money(p.subtotal)}</span></div>
          <div class="pv-fila"><span>ITBIS (incluido)</span><span>${PV.money(p.itbis_total)}</span></div>
          <div class="pv-fila"><span>Costo de envío</span><span>${p.costo_entrega > 0 ? PV.money(p.costo_entrega) : 'Gratis'}</span></div>
          <div class="pv-fila total"><span>Total</span><span>${PV.money(p.total)}</span></div>
          <hr>
          <div class="pv-dato"><span class="material-symbols-rounded">credit_card</span><div><div class="lb">Método de pago</div>${d.pago ? PV.esc(d.pago) + (d.pago_pendiente ? ' <span style="color:var(--gris);">(al recibir)</span>' : '') : 'No registrado'}</div></div>
          ${p.ncf ? `<div class="pv-dato mb-0"><span class="material-symbols-rounded">receipt</span><div><div class="lb">Comprobante fiscal</div>${PV.esc(p.ncf)}</div></div>` : ''}
        </section>

        <section class="pv-card">
          <h2>Datos de entrega</h2>
          <div class="pv-dato"><span class="material-symbols-rounded">location_on</span><div><div class="lb">${entrega ? 'Dirección' : 'Modalidad'}</div>${dir}</div></div>
          <div class="pv-dato"><span class="material-symbols-rounded">storefront</span><div><div class="lb">Sucursal de despacho</div>${PV.esc(p.sucursal || '—')}${p.sucursal_direccion ? '<div style="font-size:.76rem;color:var(--gris);">' + PV.esc(p.sucursal_direccion) + '</div>' : ''}</div></div>
          ${p.repartidor ? `<div class="pv-dato mb-0"><span class="material-symbols-rounded">two_wheeler</span><div><div class="lb">Repartidor</div>${PV.esc(p.repartidor)}${vehiculo ? '<div style="font-size:.76rem;color:var(--gris);">' + vehiculo + '</div>' : ''}</div></div>` : ''}
        </section>

        <div class="pv-ayuda">
          <h3>¿Necesitas ayuda con este pedido?</h3>
          <p class="mb-2" style="color:var(--gris);">Si algo llegó mal o no lo recibiste, puedes reportarlo desde tus pedidos.${p.sucursal_telefono ? ' También puedes llamar a la sucursal al ' + PV.esc(p.sucursal_telefono) + '.' : ''}</p>
          <a class="btn btn-borde btn-sm w-100" href="mi_cuenta.php"><span class="material-symbols-rounded" style="font-size:1.05rem;">support_agent</span> Ir a mis pedidos</a>
        </div>
      </div>
    </div>`;
}

function reordenarTodo() {
  if (!DATOS) return;
  const res = PV.reordenar(DATOS);
  if (!res.agregados) {
    Swal.fire('Nada disponible', 'No se pudo agregar nada: ' + (res.omitidos.map(PV.esc).join('; ') || 'ningún artículo está disponible.'), 'info');
    return;
  }
  const faltan = res.omitidos.length ? '<br><small class="text-muted">Ojo: ' + res.omitidos.map(PV.esc).join('; ') + '.</small>' : '';
  Swal.fire({icon: 'success', title: 'Agregado al carrito', html: `Se agregaron ${res.agregados} artículo(s).${faltan}`,
    showCancelButton: true, confirmButtonText: 'Ir al carrito', cancelButtonText: 'Seguir viendo', confirmButtonColor: '#2E8B57'})
    .then(r => { if (r.isConfirmed) window.location.href = 'checkout.php'; });
}

document.addEventListener('DOMContentLoaded', () => {
  if (!ID_VENTA) { document.getElementById('contenido').innerHTML = '<div class="alert alert-warning">Pedido no válido.</div>'; return; }
  fetch('../backend/detalle_pedido.php?id_venta=' + ID_VENTA).then(r => r.json()).then(d => {
    if (!d.success) { document.getElementById('contenido').innerHTML = `<div class="alert alert-warning">${PV.esc(d.message || 'No se pudo cargar el pedido.')}</div>`; return; }
    DATOS = d; pintar(d);
  }).catch(() => { document.getElementById('contenido').innerHTML = '<div class="alert alert-danger">No pudimos conectar con el servidor.</div>'; });
});
</script>
<?php pvPie(); ?>
