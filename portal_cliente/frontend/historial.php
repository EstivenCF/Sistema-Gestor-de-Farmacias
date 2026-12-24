<?php
// portal_cliente/frontend/historial.php
// Historial de compras del cliente: resumen, filtros, tabla paginada y acceso al detalle.
require_once __DIR__ . '/_layout.php';
$nombre = pvSesion();
pvHead('Historial de pedidos');
pvCabecera('cuenta', $nombre);
?>
<main class="pv-wrap">
  <?php pvTabsCuenta('historial', 'Historial de pedidos', 'Consulta tus compras anteriores, entra al detalle completo de cada pedido o vuelve a pedir lo mismo en un clic.'); ?>

  <section class="pv-stats">
    <div class="pv-stat">
      <div><div class="lb">Total de pedidos</div><div class="vl" id="stPedidos">—</div><div class="sb" id="stPedidosSub">&nbsp;</div></div>
      <div class="ic"><span class="material-symbols-rounded">shopping_bag</span></div>
    </div>
    <div class="pv-stat">
      <div><div class="lb">Total gastado</div><div class="vl" id="stGastado" style="color:var(--verde-osc);">—</div><div class="sb">Sin contar pedidos cancelados</div></div>
      <div class="ic"><span class="material-symbols-rounded">payments</span></div>
    </div>
    <div class="pv-stat">
      <div><div class="lb">Pedidos entregados</div><div class="vl" id="stEntregados">—</div><div class="sb" id="stEntregadosSub">&nbsp;</div></div>
      <div class="ic"><span class="material-symbols-rounded">task_alt</span></div>
    </div>
  </section>

  <section class="pv-hist">
    <div class="filtros">
      <div class="fila">
        <div class="pv-buscar" style="max-width:420px;width:100%;">
          <span class="material-symbols-rounded">search</span>
          <input type="search" id="fBuscar" placeholder="Buscar por # de pedido o medicamento..." autocomplete="off">
        </div>
        <div class="d-flex gap-2 flex-wrap">
          <select class="form-select form-select-sm" id="fSucursal" style="width:auto;" aria-label="Sucursal"><option value="">Todas las sucursales</option></select>
          <select class="form-select form-select-sm" id="fPeriodo" style="width:auto;" aria-label="Período">
            <option value="6m">Últimos 6 meses</option><option value="12m">Último año</option><option value="todo">Todo el historial</option>
          </select>
        </div>
      </div>
      <div class="fila">
        <div class="pv-chips" id="chips">
          <button class="pv-chip on" data-e="todos" type="button">Todos (<span id="cTodos">0</span>)</button>
          <button class="pv-chip" data-e="curso" type="button">En curso (<span id="cCurso">0</span>)</button>
          <button class="pv-chip" data-e="entregados" type="button">Entregados (<span id="cEntregados">0</span>)</button>
          <button class="pv-chip" data-e="cancelados" type="button">Cancelados (<span id="cCancelados">0</span>)</button>
        </div>
        <span class="sub" style="font-size:.78rem;color:var(--gris);">Haz clic en un pedido para ver su desglose completo</span>
      </div>
    </div>

    <div style="overflow-x:auto;">
      <table>
        <thead><tr>
          <th>Pedido / Fecha</th><th>Artículos</th><th>Sucursal y entrega</th><th>Total (RD$)</th><th>Estado</th><th style="text-align:right;">Acciones</th>
        </tr></thead>
        <tbody id="filas"><tr><td colspan="6" class="text-center py-5"><div class="spinner-border text-success"></div></td></tr></tbody>
      </table>
    </div>

    <div class="pie">
      <span id="pieTexto">&nbsp;</span>
      <div class="pv-paginas" id="paginas"></div>
    </div>
  </section>
</main>

<script>
const ESTADO_UI = {
  PENDIENTE:['neutro','schedule','Pendiente'], ASIGNADA:['curso','two_wheeler','Asignada'], EN_CAMINO:['curso','local_shipping','En ruta'],
  REPROGRAMADA:['neutro','event_repeat','Reprogramada'], ENTREGADA:['ok','check_circle','Entregado'], PARCIAL:['ok','check_circle','Entrega parcial'],
  RETIRO:['ok','storefront','Retiro en sucursal'], CANCELADA:['mal','cancel','Cancelado'], FALLIDA:['mal','error','No entregado'],
  INTERRUMPIDA:['mal','error','Interrumpida'], DEVOLUCION:['neutro','undo','En devolución']
};
let estado = 'todos', pagina = 1, temporizador = null, sucursalesCargadas = false;

function fechaLarga(f) {
  const d = new Date(String(f).replace(' ', 'T'));
  if (isNaN(d)) return '';
  const hoy = new Date();
  const hora = d.toLocaleTimeString('es-DO', {hour: '2-digit', minute: '2-digit'});
  if (d.toDateString() === hoy.toDateString()) return 'Hoy • ' + hora;
  return d.toLocaleDateString('es-DO', {day: '2-digit', month: 'short', year: 'numeric'}) + ' • ' + hora;
}

function cargar() {
  const q = new URLSearchParams({
    q: document.getElementById('fBuscar').value.trim(), estado, periodo: document.getElementById('fPeriodo').value,
    sucursal: document.getElementById('fSucursal').value, pagina
  });
  fetch('../backend/listar_historial.php?' + q).then(r => r.json()).then(d => {
    const tb = document.getElementById('filas');
    if (!d.success) { tb.innerHTML = `<tr><td colspan="6" class="text-center text-danger py-4">${PV.esc(d.message || 'No se pudo cargar el historial.')}</td></tr>`; return; }

    // Resumen y contadores
    document.getElementById('stPedidos').textContent = d.resumen.pedidos + (d.resumen.pedidos === 1 ? ' pedido' : ' pedidos');
    document.getElementById('stPedidosSub').textContent = d.resumen.activos + ' en curso';
    document.getElementById('stGastado').textContent = PV.money(d.resumen.gastado);
    document.getElementById('stEntregados').textContent = d.resumen.entregados + (d.resumen.entregados === 1 ? ' entregado' : ' entregados');
    document.getElementById('stEntregadosSub').textContent = d.resumen.pedidos ? Math.round(d.resumen.entregados * 100 / d.resumen.pedidos) + '% de tus pedidos' : 'Aún no hay pedidos';
    document.getElementById('cTodos').textContent = d.contadores.todos; document.getElementById('cCurso').textContent = d.contadores.curso;
    document.getElementById('cEntregados').textContent = d.contadores.entregados; document.getElementById('cCancelados').textContent = d.contadores.cancelados;
    document.getElementById('pvCntActivo').textContent = d.contadores.curso; document.getElementById('pvCntHistorial').textContent = d.contadores.todos;

    if (!sucursalesCargadas && d.sucursales) {
      const sel = document.getElementById('fSucursal');
      d.sucursales.forEach(s => sel.insertAdjacentHTML('beforeend', `<option value="${s.id_sucursal}">${PV.esc(s.nombre)}</option>`));
      sucursalesCargadas = true;
    }

    if (!d.pedidos.length) {
      tb.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-5"><span class="material-symbols-rounded" style="font-size:2.6rem;">inbox</span><br>No encontramos pedidos con esos filtros.</td></tr>';
    } else {
      tb.innerHTML = d.pedidos.map(p => {
        const ui = ESTADO_UI[p.estado] || ['neutro', 'info', p.estado];
        const prods = p.productos || [];
        const lista = prods.slice(0, 2).map(x => PV.esc(x.nombre)).join(', ') || 'Sin detalle';
        const mas = prods.length > 2 ? `+${prods.length - 2} ${prods.length - 2 === 1 ? 'artículo más' : 'artículos más'}` : prods.reduce((a, x) => a + Number(x.cantidad), 0) + ' unidades';
        const entrega = p.tipo_despacho === 'DELIVERY' ? 'Delivery' + (p.repartidor ? ' • ' + PV.esc(p.repartidor) : '') : 'Retiro en sucursal';
        return `<tr onclick="verDetalle(${p.id_venta})">
          <td><span class="num">${PV.esc(p.numero_documento || ('#' + p.id_venta))}</span><div class="sub">${fechaLarga(p.fecha)}</div></td>
          <td><div class="prod">${lista}</div><div class="sub">${mas}</div></td>
          <td><div>${PV.esc(p.sucursal || '—')}</div><div class="sub">${entrega}</div></td>
          <td class="tot">${PV.money(p.total)}</td>
          <td><span class="pv-estado ${ui[0]}"><span class="material-symbols-rounded">${ui[1]}</span>${ui[2]}</span></td>
          <td><div class="pv-acciones">
            <button class="pv-btn-ic" type="button" title="Volver a pedir" onclick="event.stopPropagation();reordenar(${p.id_venta})"><span class="material-symbols-rounded">replay</span></button>
            <button class="btn btn-verde btn-sm" type="button" onclick="event.stopPropagation();verDetalle(${p.id_venta})">Ver detalle <span class="material-symbols-rounded" style="font-size:1rem;">chevron_right</span></button>
          </div></td></tr>`;
      }).join('');
    }

    const desde = d.total ? (d.pagina - 1) * 6 + 1 : 0, hasta = (d.pagina - 1) * 6 + d.pedidos.length;
    document.getElementById('pieTexto').textContent = d.total ? `Mostrando ${desde}-${hasta} de ${d.total} pedidos • Moneda: RD$` : 'Moneda: RD$';
    let pag = '';
    if (d.paginas > 1) {
      pag += `<button class="pv-pag px-2" ${d.pagina <= 1 ? 'disabled' : ''} onclick="irPagina(${d.pagina - 1})">Anterior</button>`;
      for (let i = 1; i <= d.paginas; i++) pag += `<button class="pv-pag ${i === d.pagina ? 'act' : ''}" onclick="irPagina(${i})">${i}</button>`;
      pag += `<button class="pv-pag px-2" ${d.pagina >= d.paginas ? 'disabled' : ''} onclick="irPagina(${d.pagina + 1})">Siguiente</button>`;
    }
    document.getElementById('paginas').innerHTML = pag;
  }).catch(() => {
    document.getElementById('filas').innerHTML = '<tr><td colspan="6" class="text-center text-danger py-4">No pudimos conectar con el servidor.</td></tr>';
  });
}
function irPagina(n) { pagina = n; cargar(); window.scrollTo({top: 0, behavior: 'smooth'}); }
function verDetalle(id) { window.location.href = 'detalle_pedido.php?id=' + id; }

// Volver a pedir: mete al carrito lo que sigue disponible en la sucursal del pedido original.
function reordenar(id) {
  fetch('../backend/detalle_pedido.php?id_venta=' + id).then(r => r.json()).then(d => {
    if (!d.success) { Swal.fire('No se pudo', d.message || 'Intenta otra vez.', 'warning'); return; }
    const res = PV.reordenar(d);
    avisoReorden(res, d.pedido.id_sucursal);
  });
}
function avisoReorden(res, idSucursal) {
  if (!res.agregados) { Swal.fire('Nada disponible', 'Ningún artículo de este pedido está disponible ahora para pedir en línea.', 'info'); return; }
  const faltan = res.omitidos.length ? '<br><small class="text-muted">No se agregó: ' + res.omitidos.map(PV.esc).join(', ') + '.</small>' : '';
  Swal.fire({icon: 'success', title: 'Agregado al carrito', html: `Se agregaron ${res.agregados} artículo(s).${faltan}`,
    showCancelButton: true, confirmButtonText: 'Ir al carrito', cancelButtonText: 'Seguir viendo', confirmButtonColor: '#2E8B57'})
    .then(r => { if (r.isConfirmed) window.location.href = 'checkout.php'; });
}

document.addEventListener('DOMContentLoaded', () => {
  document.getElementById('chips').addEventListener('click', ev => {
    const b = ev.target.closest('.pv-chip'); if (!b) return;
    document.querySelectorAll('.pv-chip').forEach(x => x.classList.remove('on')); b.classList.add('on');
    estado = b.dataset.e; pagina = 1; cargar();
  });
  document.getElementById('fBuscar').addEventListener('input', () => { clearTimeout(temporizador); temporizador = setTimeout(() => { pagina = 1; cargar(); }, 350); });
  ['fSucursal', 'fPeriodo'].forEach(id => document.getElementById(id).addEventListener('change', () => { pagina = 1; cargar(); }));
  cargar();
});
</script>
<?php pvPie(); ?>
