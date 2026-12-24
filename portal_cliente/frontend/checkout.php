<?php
// portal_cliente/frontend/checkout.php — carrito y confirmación del pedido
require_once __DIR__ . '/_layout.php';
$nombre = pvSesion();
pvHead('Mi pedido');
pvCabecera('', $nombre);
?>
<main class="pv-wrap">
  <div id="vistaPedido">
    <h1 class="h4 fw-bold mb-3">Finalizar pedido</h1>
    <div class="row g-3">
      <div class="col-lg-8">
        <div class="pv-card">
          <h2><span class="n">1</span> Tu carrito</h2>
          <div id="lineas"></div>
        </div>

        <div id="bloqueEntrega">
        <div class="pv-card">
          <h2><span class="n">2</span> Cómo lo recibes</h2>
          <div class="row g-2 mb-3">
            <div class="col-md-6"><button type="button" class="pv-opcion act" id="optDelivery"><span class="material-symbols-rounded text-success">local_shipping</span><span><span class="t d-block">Envío a domicilio</span><span class="s">Un repartidor lo lleva a tu dirección</span></span></button></div>
            <div class="col-md-6"><button type="button" class="pv-opcion" id="optRetiro"><span class="material-symbols-rounded text-success">storefront</span><span><span class="t d-block">Retiro en sucursal</span><span class="s" id="txtSucursal">Gratis, sin costo de envío</span></span></button></div>
          </div>

          <div id="panelDelivery">
            <label class="form-label">Dirección de entrega</label>
            <select class="form-select mb-2" id="selDireccion"></select>
            <button type="button" class="btn btn-sm btn-borde mb-3" onclick="toggleNuevaDir()"><span class="material-symbols-rounded" style="font-size:1rem;">add_location</span> Agregar otra dirección</button>
            <div id="nuevaDir" class="border rounded p-3 mb-3" style="display:none;background:var(--fondo);">
              <div class="row g-2">
                <div class="col-12"><label class="form-label">Nombre de la dirección</label><input class="form-control" id="nTit" maxlength="40" placeholder="Ej: Casa, Trabajo, Casa de mamá"></div>
                <div class="col-12"><label class="form-label">Calle y número *</label><input class="form-control" id="nDir" maxlength="200" placeholder="Ej: Calle 5 #12, Los Jardines"></div>
                <div class="col-md-6"><label class="form-label">Sector / barrio</label><input class="form-control" id="nBar" maxlength="100"></div>
                <div class="col-md-6"><label class="form-label">Ciudad</label><input class="form-control" id="nCiu" maxlength="100" value="Santiago"></div>
                <div class="col-12"><label class="form-label">Referencia para el repartidor</label><input class="form-control" id="nRef" maxlength="300" placeholder="Ej: portón negro, frente al colmado"></div>
                <div class="col-12"><button class="btn btn-verde btn-sm" onclick="guardarDireccion()">Guardar dirección</button></div>
              </div>
            </div>
            <label class="form-label">Teléfono de contacto *</label>
            <input class="form-control mb-1" id="telefono" maxlength="20" placeholder="809-555-0123" inputmode="tel">
            <small class="text-muted">Lo usa el repartidor para ubicarte.</small>
          </div>
          <div class="mt-3"><label class="form-label">Nota para la farmacia (opcional)</label>
            <input class="form-control" id="nota" maxlength="250" placeholder="Ej: tocar el timbre dos veces"></div>
        </div>

        <div class="pv-card">
          <h2><span class="n">3</span> Cómo pagas</h2>
          <div class="row g-2">
            <div class="col-md-6"><button type="button" class="pv-opcion act" id="pagoEfectivo"><span class="material-symbols-rounded text-success">payments</span><span><span class="t d-block">Efectivo</span><span class="s">Pagas al recibir o al retirar</span></span></button></div>
            <div class="col-md-6"><button type="button" class="pv-opcion" id="pagoTarjeta"><span class="material-symbols-rounded text-success">credit_card</span><span><span class="t d-block">Tarjeta</span><span class="s">Pagas con datáfono al recibir o al retirar</span></span></button></div>
          </div>
          <p class="small text-muted mt-3 mb-0">No pedimos datos de tarjeta en línea. El cobro se hace en persona.</p>
        </div>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="pv-card pv-sticky">
          <h2>Resumen</h2>
          <div class="pv-fila"><span>Subtotal</span><span id="rSub">RD$ 0.00</span></div>
          <div class="pv-fila"><span>ITBIS (18%)</span><span id="rItbis">RD$ 0.00</span></div>
          <div class="pv-fila"><span>Envío</span><span id="rEnvio">RD$ 0.00</span></div>
          <div class="pv-fila total"><span>Total</span><span id="rTotal">RD$ 0.00</span></div>
          <p class="small text-muted mt-2 mb-3" id="notaTotales">El total final lo confirma la farmacia al registrar el pedido.</p>
          <button class="btn btn-verde w-100 py-2" id="btnConfirmar" onclick="confirmar()"><span class="material-symbols-rounded" style="font-size:1.1rem;">check_circle</span> Confirmar pedido</button>
          <a href="inicio.php" class="btn btn-link w-100 mt-1">Seguir comprando</a>
        </div>
      </div>
    </div>
  </div>

  <div id="vistaOk" class="pv-ok" style="display:none;">
    <div class="check"><span class="material-symbols-rounded">check</span></div>
    <h1 class="h4 fw-bold">¡Pedido recibido!</h1>
    <p class="text-muted mb-1" id="okTexto"></p>
    <p class="fw-semibold" id="okSeguimiento"></p>
    <a href="mi_cuenta.php" class="btn btn-verde px-4">Seguir mi pedido</a>
    <a href="inicio.php" class="btn btn-borde px-4 ms-2">Volver al catálogo</a>
  </div>
</main>
<?php pvPie(); ?>
<script>
const $ = id => document.getElementById(id);
let tipo = 'DELIVERY', metodo = 'EFECTIVO', costoEnvio = 0, envioCalculado = false, direcciones = [], sucursales = [];

function pintarLineas() {
  const c = PV.carrito();
  const cont = $('lineas');
  if (!c.length) {
    cont.innerHTML = '<div class="text-center py-4"><span class="material-symbols-rounded text-muted" style="font-size:2.5rem;">shopping_cart</span><p class="text-muted mt-2 mb-2">Tu carrito está vacío.</p><a href="inicio.php" class="btn btn-verde btn-sm">Ir al catálogo</a></div>';
    $('bloqueEntrega').style.display = 'none'; $('btnConfirmar').disabled = true;
  } else {
    $('bloqueEntrega').style.display = ''; $('btnConfirmar').disabled = false;
    cont.innerHTML = c.map(l => `<div class="pv-linea"><div class="nom">${PV.esc(l.nombre)}<div class="pre">${PV.money(l.precio)} c/u${l.exento ? ' · sin ITBIS' : ''}</div></div>
      <div class="pv-qty"><button onclick="mover(${l.id},-1)" aria-label="Menos">−</button><span>${l.cantidad}</span><button onclick="mover(${l.id},1)" aria-label="Más">+</button></div>
      <strong style="min-width:92px;text-align:right;">${PV.money(l.precio * l.cantidad)}</strong>
      <button class="btn btn-sm text-danger" onclick="quitar(${l.id})" aria-label="Quitar"><span class="material-symbols-rounded" style="font-size:1.2rem;">delete</span></button></div>`).join('');
  }
  pintarTotales();
}
function mover(id, d) { PV.cambiar(id, d); pintarLineas(); }
function quitar(id) { PV.quitar(id); pintarLineas(); }
function pintarTotales() {
  const t = PV.totales();
  const envio = (tipo === 'DELIVERY' && PV.carrito().length) ? costoEnvio : 0;
  $('rSub').textContent = PV.money(t.sub); $('rItbis').textContent = PV.money(t.itbis);
  $('rEnvio').textContent = tipo === 'DELIVERY' ? PV.money(envio) : 'Gratis';
  $('rTotal').textContent = PV.money(t.total + envio);
  $('notaTotales').textContent = tipo === 'DELIVERY' && !envioCalculado
    ? 'El envío usa el costo fijo de la farmacia. El total final lo confirma al registrar el pedido.'
    : 'El total final lo confirma la farmacia al registrar el pedido.';
}

function elegirTipo(t) {
  tipo = t;
  $('optDelivery').classList.toggle('act', t === 'DELIVERY'); $('optRetiro').classList.toggle('act', t === 'RETIRO_PERSONAL');
  $('panelDelivery').style.display = t === 'DELIVERY' ? '' : 'none';
  if (t === 'DELIVERY') calcularEnvio(); else pintarTotales();
}
function elegirPago(m) { metodo = m; $('pagoEfectivo').classList.toggle('act', m === 'EFECTIVO'); $('pagoTarjeta').classList.toggle('act', m === 'TARJETA'); }
function toggleNuevaDir() { const n = $('nuevaDir'); n.style.display = n.style.display === 'none' ? '' : 'none'; }

function pintarDirecciones(sel) {
  const s = $('selDireccion');
  if (!direcciones.length) { s.innerHTML = '<option value="">No tienes direcciones guardadas. Agrega una.</option>'; costoEnvio = 0; return; }
  s.innerHTML = direcciones.map(d => `<option value="${d.id_direccion}">${d.titulo ? PV.esc(d.titulo) + ' — ' : ''}${PV.esc(d.direccion)}${d.barrio ? ', ' + PV.esc(d.barrio) : ''} (${PV.esc(d.ciudad || '')})</option>`).join('');
  s.value = sel || direcciones.find(d => d.predeterminada)?.id_direccion || direcciones[0].id_direccion;
}
async function calcularEnvio() {
  const id = +$('selDireccion').value;
  if (!id) { costoEnvio = 0; pintarTotales(); return; }
  const d = await PV.api(`../backend/calcular_envio.php?id_sucursal=${PV.sucursal()}&id_direccion=${id}`);
  if (d.success) { costoEnvio = +d.costo_envio; envioCalculado = !!d.calculado; }
  pintarTotales();
}
async function guardarDireccion() {
  const d = await PV.post('../backend/guardar_direccion.php', {titulo: $('nTit').value, direccion: $('nDir').value, barrio: $('nBar').value, ciudad: $('nCiu').value, referencia: $('nRef').value});
  if (!d.success) { Swal.fire({icon: 'warning', title: 'Revisa la dirección', text: d.message, confirmButtonColor: '#2E8B57'}); return; }
  const p = await PV.api('../backend/mi_perfil.php'); direcciones = p.direcciones || [];
  pintarDirecciones(d.id_direccion); $('nuevaDir').style.display = 'none'; ['nTit', 'nDir', 'nBar', 'nRef'].forEach(i => $(i).value = '');
  calcularEnvio();
}

async function confirmar() {
  const c = PV.carrito();
  if (!c.length) return;
  if (tipo === 'DELIVERY') {
    if (!+$('selDireccion').value) { Swal.fire({icon: 'warning', title: 'Falta la dirección', text: 'Agrega una dirección de entrega.', confirmButtonColor: '#2E8B57'}); return; }
    if (!$('telefono').value.trim()) { Swal.fire({icon: 'warning', title: 'Falta el teléfono', text: 'El repartidor lo necesita para ubicarte.', confirmButtonColor: '#2E8B57'}); return; }
  }
  const ok = await Swal.fire({icon: 'question', title: '¿Confirmar el pedido?', text: 'Total estimado: ' + $('rTotal').textContent, showCancelButton: true,
    confirmButtonText: 'Sí, confirmar', cancelButtonText: 'Revisar', confirmButtonColor: '#2E8B57'});
  if (!ok.isConfirmed) return;
  const btn = $('btnConfirmar'); btn.disabled = true;
  const d = await PV.post('../backend/crear_pedido.php', {
    items: c.map(l => ({id_medicamento: l.id, cantidad: l.cantidad})), id_sucursal: PV.sucursal(), tipo_despacho: tipo, metodo_pago: metodo,
    id_direccion: +$('selDireccion').value || 0, telefono: $('telefono').value, nota: $('nota').value});
  btn.disabled = false;
  if (!d.success) { Swal.fire({icon: 'error', title: 'No pudimos registrar el pedido', text: d.message, confirmButtonColor: '#2E8B57'}); return; }
  PV.vaciar();
  $('vistaPedido').style.display = 'none'; $('vistaOk').style.display = '';
  $('okTexto').textContent = (d.tipo_despacho === 'DELIVERY' ? 'Lo llevamos a tu dirección. ' : 'Pasa a retirarlo a la sucursal. ') + 'Total: ' + PV.money(d.total) + '. Factura ' + d.numero_documento + '.';
  $('okSeguimiento').textContent = d.numero_seguimiento ? 'Número de seguimiento: ' + d.numero_seguimiento : '';
}

(async function () {
  $('optDelivery').onclick = () => elegirTipo('DELIVERY'); $('optRetiro').onclick = () => elegirTipo('RETIRO_PERSONAL');
  $('pagoEfectivo').onclick = () => elegirPago('EFECTIVO'); $('pagoTarjeta').onclick = () => elegirPago('TARJETA');
  $('selDireccion').addEventListener('change', calcularEnvio);
  pintarLineas();
  const p = await PV.api('../backend/mi_perfil.php');
  if (p.success) {
    direcciones = p.direcciones; sucursales = p.sucursales; pintarDirecciones();
    if (p.cliente && p.cliente.telefono && !$('telefono').value) $('telefono').value = p.cliente.telefono;
    const s = sucursales.find(x => +x.id_sucursal === PV.sucursal()) || sucursales[0];
    if (s) { if (!PV.sucursal()) PV.setSucursal(+s.id_sucursal); $('txtSucursal').textContent = 'Gratis · ' + (s.nombre || '') + (s.direccion ? ', ' + s.direccion : ''); }
    calcularEnvio();
  }
})();
</script>
