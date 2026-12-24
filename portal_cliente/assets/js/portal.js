// portal_cliente/assets/js/portal.js — funciones comunes del portal (carrito, formato, llamadas)
const PV = {
  CLAVE_CARRITO: 'pv_carrito',
  CLAVE_SUC: 'pv_sucursal',
  MAX_LINEA: 20,

  money(n) { return 'RD$ ' + Number(n || 0).toLocaleString('es-DO', {minimumFractionDigits: 2, maximumFractionDigits: 2}); },
  esc(t) { const d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; },

  sucursal() { return parseInt(localStorage.getItem(PV.CLAVE_SUC) || '0', 10) || 0; },
  setSucursal(id) { localStorage.setItem(PV.CLAVE_SUC, String(id)); },

  carrito() {
    try { const c = JSON.parse(localStorage.getItem(PV.CLAVE_CARRITO) || '[]'); return Array.isArray(c) ? c : []; }
    catch (e) { return []; }
  },
  guardar(c) { localStorage.setItem(PV.CLAVE_CARRITO, JSON.stringify(c)); PV.pintarBadge(); },
  vaciar() { PV.guardar([]); },
  cantidadTotal() { return PV.carrito().reduce((a, l) => a + l.cantidad, 0); },

  agregar(p) {
    const c = PV.carrito();
    const l = c.find(x => x.id === p.id);
    const tope = Math.min(p.stock, PV.MAX_LINEA);
    if (l) {
      if (l.cantidad >= tope) return false;
      l.cantidad++; l.stock = p.stock;
    } else {
      c.push({id: p.id, nombre: p.nombre, precio: p.precio, exento: p.exento, stock: p.stock, cantidad: 1});
    }
    PV.guardar(c);
    return true;
  },
  cambiar(id, delta) {
    let c = PV.carrito();
    const l = c.find(x => x.id === id);
    if (!l) return;
    l.cantidad += delta;
    if (l.cantidad > Math.min(l.stock, PV.MAX_LINEA)) l.cantidad = Math.min(l.stock, PV.MAX_LINEA);
    c = c.filter(x => x.cantidad > 0);
    PV.guardar(c);
  },

  // Volver a pedir: agrega al carrito lo que sigue disponible (con stock, sin receta) en la sucursal del pedido.
  // Recibe la respuesta de detalle_pedido.php. Devuelve {agregados, omitidos[]}.
  reordenar(d) {
    const suc = Number(d.pedido.id_sucursal);
    const omitidos = [];
    let agregados = 0;
    if (PV.carrito().length && PV.sucursal() !== suc) {
      return {agregados: 0, omitidos: ['tu carrito actual es de otra sucursal; vacíalo primero']};
    }
    PV.setSucursal(suc);
    d.items.forEach(it => {
      if (it.id_medicamento === null || it.requiere_receta) { omitidos.push(it.nombre + ' (requiere receta, solo en sucursal)'); return; }
      if (it.stock_actual < 1) { omitidos.push(it.nombre + ' (sin existencias)'); return; }
      const cant = Math.min(it.cantidad, it.stock_actual, PV.MAX_LINEA);
      const c = PV.carrito();
      const l = c.find(x => x.id === it.id_medicamento);
      if (l) { l.cantidad = Math.min(l.cantidad + cant, it.stock_actual, PV.MAX_LINEA); l.stock = it.stock_actual; }
      else c.push({id: it.id_medicamento, nombre: it.nombre, precio: it.precio_actual, exento: !!it.exento, stock: it.stock_actual, cantidad: cant});
      PV.guardar(c);
      agregados++;
      if (cant < it.cantidad) omitidos.push(it.nombre + ' (solo se pudo agregar ' + cant + ' de ' + it.cantidad + ')');
    });
    return {agregados, omitidos};
  },
  quitar(id) { PV.guardar(PV.carrito().filter(x => x.id !== id)); },

  // Los totales de pantalla son solo orientativos: el servidor recalcula todo al confirmar.
  totales() {
    let sub = 0, itbis = 0;
    PV.carrito().forEach(l => { const s = l.precio * l.cantidad; sub += s; if (!l.exento) itbis += s * 0.18; });
    return {sub, itbis, total: sub + itbis};
  },

  pintarBadge() {
    const n = PV.cantidadTotal();
    document.querySelectorAll('.js-carrito-badge').forEach(b => { b.textContent = n; b.style.display = n ? 'flex' : 'none'; });
  },

  async api(url, opciones) {
    try {
      const r = await fetch(url, opciones);
      const d = await r.json();
      if (d && d.sesion_vencida) { window.location.href = 'login.php'; return d; }
      return d;
    } catch (e) {
      return {success: false, message: 'No hay conexión con la farmacia. Intenta de nuevo.'};
    }
  },
  post(url, cuerpo) {
    return PV.api(url, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(cuerpo)});
  },
  async salir() {
    await fetch('../backend/logout.php').catch(() => {});
    PV.vaciar();
    window.location.href = 'login.php';
  }
};
document.addEventListener('DOMContentLoaded', PV.pintarBadge);

// ══════════════ Notificaciones (campana) — compartidas por todas las pantallas ══════════════
let notifCache = [];
const ICONO_NOTIF = {
  ASIGNADA: 'two_wheeler', EN_COLA: 'hourglass_top', EN_CAMINO: 'local_shipping',
  ENTREGADA: 'check_circle', PARCIAL: 'inventory_2', ATRASADA: 'schedule',
  REPROGRAMADA: 'event_repeat', FALLIDA: 'error', CANCELADA: 'cancel', INTERRUMPIDA: 'pause_circle',
};

function toggleNotificaciones(ev) {
  if (ev) ev.stopPropagation();
  const panel = document.getElementById('panelNotif');
  if (!panel) return;
  panel.classList.toggle('abierto');
  if (panel.classList.contains('abierto')) cargarNotificaciones();
}

function tiempoRelativo(fechaStr) {
  const diffMs = new Date() - new Date(String(fechaStr).replace(' ', 'T'));
  const mins = Math.floor(diffMs / 60000);
  if (mins < 1) return 'ahora mismo';
  if (mins < 60) return `hace ${mins} min`;
  const horas = Math.floor(mins / 60);
  if (horas < 24) return `hace ${horas} h`;
  return `hace ${Math.floor(horas / 24)} d`;
}

function renderNotificaciones() {
  const cont = document.getElementById('listaNotificaciones');
  if (!cont) return;
  if (!notifCache.length) { cont.innerHTML = '<p class="text-muted text-center small py-4 mb-0">No tienes notificaciones todavía.</p>'; return; }
  cont.innerHTML = notifCache.map(n => `
    <div class="notif-item ${!n.leida ? 'no-leida' : ''}" onclick="marcarLeida(${parseInt(n.id_notificacion, 10)})">
      <div class="titulo"><span class="material-symbols-rounded" style="font-size:1rem;">${ICONO_NOTIF[n.tipo] || 'notifications'}</span> ${PV.esc(n.titulo)}</div>
      <div>${PV.esc(n.mensaje)}</div>
      <div class="fecha">${tiempoRelativo(n.fecha_creacion)}</div>
    </div>`).join('');
}

function cargarNotificaciones() {
  if (!document.getElementById('campanaBadge')) return;
  fetch('../backend/listar_notificaciones.php').then(r => r.json()).then(data => {
    if (!data.success) return;
    notifCache = data.notificaciones;
    const badge = document.getElementById('campanaBadge');
    if (data.no_leidas > 0) { badge.style.display = 'flex'; badge.textContent = data.no_leidas > 9 ? '9+' : data.no_leidas; }
    else badge.style.display = 'none';
    renderNotificaciones();
  }).catch(() => {});
}

function marcarLeida(id) {
  fetch('../backend/marcar_notificacion_leida.php', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({id_notificacion: id})})
    .then(() => cargarNotificaciones());
}
function marcarTodasLeidas() {
  fetch('../backend/marcar_notificacion_leida.php', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({todas: true})})
    .then(() => cargarNotificaciones());
}

// Contadores de las pestañas de Mi cuenta (pedido activo / historial).
function cargarContadoresCuenta() {
  const a = document.getElementById('pvCntActivo'), h = document.getElementById('pvCntHistorial');
  if (!a && !h) return;
  fetch('../backend/listar_historial.php?pagina=1').then(r => r.json()).then(d => {
    if (!d.success) return;
    if (a && !window.PV_CUENTA_ACTIVO) a.textContent = d.contadores.curso;
    if (h) h.textContent = d.contadores.todos;
  }).catch(() => {});
}

document.addEventListener('DOMContentLoaded', () => {
  cargarNotificaciones();
  cargarContadoresCuenta();
  // Sin envío en vivo todavía: se refresca solo cada 30 s mientras el portal está abierto.
  setInterval(cargarNotificaciones, 30000);
  // Cerrar el panel al hacer clic fuera de él y de la campana.
  document.addEventListener('click', ev => {
    const panel = document.getElementById('panelNotif');
    if (panel && panel.classList.contains('abierto') && !ev.target.closest('#panelNotif') && !ev.target.closest('.js-campana')) {
      panel.classList.remove('abierto');
    }
  });
});

/* ---- Seguimiento compartido (Mi cuenta, historial y detalle) ---- */
const ESTADO_LABEL = { PENDIENTE:'Pendiente', ASIGNADA:'Asignada', EN_CAMINO:'En camino', ENTREGADA:'Entregada', PARCIAL:'Entrega parcial',
  INTERRUMPIDA:'Interrumpida', FALLIDA:'No se pudo entregar', REPROGRAMADA:'Reprogramada', CANCELADA:'Cancelada', DEVOLUCION:'En devolución', EN_COLA:'En cola' };

// Línea de seguimiento: 4 etapas. 'listas' = etapas ya cumplidas; 'problema' = etapa donde algo salió mal.
function fechaCorta(f) {
  if (!f) return '';
  const d = new Date(String(f).replace(' ', 'T'));
  return isNaN(d) ? '' : d.toLocaleString('es-DO', {day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit'});
}
function lineaSeguimiento(e) {
  const est = e.estado_nombre;
  const mapa = {PENDIENTE: [1, 0], EN_COLA: [1, 0], ASIGNADA: [2, 0], REPROGRAMADA: [1, 0], EN_CAMINO: [3, 0], ENTREGADA: [4, 0], PARCIAL: [4, 0],
                DEVOLUCION: [4, 0], INTERRUMPIDA: [3, 3], FALLIDA: [3, 3], CANCELADA: [1, 2]};
  const [listas, problema] = mapa[est] || [1, 0];
  const etapas = [
    {t: 'Pedido recibido', i: 'receipt_long', f: e.fecha_pedido},
    {t: 'Repartidor asignado', i: 'two_wheeler', f: listas >= 2 ? e.fecha_asignada : null},
    {t: est === 'INTERRUMPIDA' ? 'Entrega interrumpida' : (est === 'FALLIDA' ? 'No se pudo entregar' : 'En camino'), i: 'local_shipping', f: listas >= 3 ? e.fecha_inicio : null},
    {t: est === 'PARCIAL' ? 'Entrega parcial' : 'Entregado', i: 'check_circle', f: listas >= 4 ? e.fecha_entrega_real : null},
  ];
  const html = etapas.map((x, n) => {
    const num = n + 1;
    let clase = 'todo';
    if (problema === num) clase = 'bad';
    else if (num <= listas) clase = 'done';
    else if (num === listas + 1 && !problema) clase = 'now';
    const icono = clase === 'bad' ? 'error' : (clase === 'done' ? 'check' : x.i);
    return `<div class="pv-step ${clase}"><div class="dot"><span class="material-symbols-rounded">${icono}</span></div><div class="lbl">${x.t}</div><div class="fch">${fechaCorta(x.f)}</div></div>`;
  }).join('');
  const aviso = {REPROGRAMADA: 'Tu pedido se reprogramó y se volverá a asignar a un repartidor.',
                 CANCELADA: 'Este pedido fue cancelado.',
                 EN_COLA: 'Estás en la cola de espera. Te avisamos apenas haya un repartidor libre.',
                 PENDIENTE: 'Estamos buscando un repartidor para tu pedido.'}[est];
  return `<div class="pv-steps">${html}</div>${aviso ? `<div class="pv-aviso-paso">${aviso}</div>` : ''}`;
}
