<?php
// portal_cliente/frontend/perfil.php — perfil del cliente
require_once __DIR__ . '/_layout.php';
$nombre = pvSesion();
pvHead('Mi perfil');
pvCabecera('perfil', $nombre);
?>
<main class="pv-wrap">
  <section class="pv-perfil-head">
    <div class="fila">
      <div class="av" id="pAvatar"><span id="pIniciales">?</span>
        <label class="cam" title="Cambiar foto" aria-label="Cambiar foto de perfil"><span class="material-symbols-rounded">photo_camera</span>
          <input type="file" id="pFoto" accept="image/jpeg,image/png,image/webp" hidden></label></div>
      <div class="dt">
        <h1 id="pNombre"><span id="pNombreTxt"><?= htmlspecialchars($nombre) ?></span> <span class="pv-sello" id="pNivel" style="display:none;"></span></h1>
        <div class="datos" id="pDatos">Cargando...</div>
        <a href="#" class="pv-quitar-foto" id="pQuitarFoto" style="display:none;" onclick="quitarFoto();return false;">Quitar foto</a>
      </div>
      <button class="btn btn-verde" onclick="guardarContacto()"><span class="material-symbols-rounded" style="font-size:1.1rem;">save</span> Guardar cambios</button>
    </div>
    <?php pvTabsSolo('perfil'); ?>
  </section>

  <div class="pv-perfil-grid">
    <div>
      <section class="pv-card">
        <div class="enc"><div><h2 class="mb-0">Información personal</h2>
          <small class="text-muted">Tu teléfono y correo se usan para avisarte del estado de tus pedidos.</small></div>
          <span class="material-symbols-rounded" style="color:var(--verde);font-size:1.7rem;">badge</span></div>
        <hr class="mt-2">
        <div class="row g-3">
          <div class="col-md-6"><label class="pv-lbl">Nombre completo</label><input class="form-control pv-ro" id="pNom" readonly></div>
          <div class="col-md-6"><label class="pv-lbl">Usuario del portal</label><input class="form-control pv-ro" id="pUsu" readonly></div>
          <div class="col-md-6"><label class="pv-lbl">Correo electrónico</label><input class="form-control" id="pMail" type="email" maxlength="100" placeholder="tucorreo@ejemplo.com"></div>
          <div class="col-md-6"><label class="pv-lbl">Teléfono / WhatsApp</label><input class="form-control" id="pTel" maxlength="20" inputmode="tel" placeholder="809-555-0123"></div>
        </div>
        <p class="text-muted small mt-3 mb-0">Para cambiar tu nombre, pídelo en cualquier sucursal.</p>
      </section>

      <section class="pv-card">
        <div class="enc"><div><h2 class="mb-0">Direcciones de entrega</h2>
          <small class="text-muted">Elige la principal para agilizar tus pedidos.</small></div>
          <button class="btn btn-borde btn-sm" onclick="document.getElementById('nuevaDir').classList.toggle('d-none')">
            <span class="material-symbols-rounded" style="font-size:1.05rem;">add_location_alt</span> Agregar dirección</button></div>
        <hr class="mt-2">
        <div id="nuevaDir" class="border rounded p-3 mb-3 d-none" style="background:var(--fondo);">
          <div class="row g-2">
            <div class="col-12"><label class="pv-lbl">Nombre de la dirección</label><input class="form-control" id="nTit" maxlength="40" placeholder="Ej: Casa, Trabajo, Casa de mamá"></div>
            <div class="col-12"><label class="pv-lbl">Calle y número *</label><input class="form-control" id="nDir" maxlength="200" placeholder="Ej: Calle 5 #12, Los Jardines"></div>
            <div class="col-md-6"><label class="pv-lbl">Sector / barrio</label><input class="form-control" id="nBar" maxlength="100"></div>
            <div class="col-md-6"><label class="pv-lbl">Ciudad</label><input class="form-control" id="nCiu" maxlength="100" value="Santiago"></div>
            <div class="col-12"><label class="pv-lbl">Referencia para el repartidor</label><input class="form-control" id="nRef" maxlength="300" placeholder="Ej: portón negro, frente al colmado"></div>
            <div class="col-12"><button class="btn btn-verde btn-sm" onclick="agregarDireccion()">Guardar dirección</button></div>
          </div>
        </div>
        <div class="pv-dirs" id="listaDirs"></div>
      </section>

      <section class="pv-card">
        <div class="enc"><h2 class="mb-0">Seguridad</h2><span class="material-symbols-rounded" style="color:var(--verde);font-size:1.7rem;">shield_lock</span></div>
        <hr class="mt-2">
        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
          <div><div class="fw-semibold" style="font-size:.92rem;">Contraseña</div>
            <small class="text-muted">Usa mínimo 8 caracteres. Te pedimos la actual para confirmar que eres tú.</small></div>
          <button class="btn btn-borde btn-sm" onclick="document.getElementById('cajaPass').classList.toggle('d-none')">
            <span class="material-symbols-rounded" style="font-size:1.05rem;">key</span> Cambiar contraseña</button>
        </div>
        <div id="cajaPass" class="d-none mt-3 pt-3" style="border-top:1px solid var(--verde-borde);">
          <div class="row g-3">
            <div class="col-md-4"><label class="pv-lbl">Contraseña actual</label><input class="form-control" id="cActual" type="password" autocomplete="current-password"></div>
            <div class="col-md-4"><label class="pv-lbl">Contraseña nueva</label><input class="form-control" id="cNueva" type="password" autocomplete="new-password"></div>
            <div class="col-md-4"><label class="pv-lbl">Repite la nueva</label><input class="form-control" id="cRepite" type="password" autocomplete="new-password"></div>
            <div class="col-12"><button class="btn btn-verde btn-sm" onclick="cambiarPassword()">Actualizar contraseña</button></div>
          </div>
        </div>
      </section>
    </div>

    <div>
      <section class="pv-card">
        <div class="enc"><h2 class="mb-0">Nivel de cliente</h2><span class="tag">Activo</span></div>
        <hr class="mt-2">
        <div class="pv-nivel">
          <div class="ic"><span class="material-symbols-rounded">workspace_premium</span></div>
          <div><div class="nm" id="rNivel">—</div><div class="sb" id="rDesde">&nbsp;</div></div>
        </div>
        <div class="pv-mini">
          <div><div class="lb">Puntos</div><div class="vl" id="rPuntos">0</div></div>
          <div><div class="lb">Descuento</div><div class="vl" id="rDesc" style="color:var(--verde-osc);">0%</div></div>
        </div>
      </section>

      <section class="pv-card">
        <div class="enc"><h2 class="mb-0">Tu actividad</h2><span class="material-symbols-rounded" style="color:var(--verde);font-size:1.7rem;">receipt_long</span></div>
        <hr class="mt-2">
        <div class="pv-mini">
          <div><div class="lb">Pedidos</div><div class="vl" id="aPedidos">—</div></div>
          <div><div class="lb">Entregados</div><div class="vl" id="aEntregados">—</div></div>
        </div>
        <div class="pv-fila mt-2"><span class="text-muted">Total gastado</span><strong id="aGastado">—</strong></div>
        <a class="btn btn-borde btn-sm w-100 mt-2" href="historial.php">Ver mi historial</a>
      </section>

      <div class="pv-ayuda">
        <h3>¿Algo no está bien?</h3>
        <p class="mb-0" style="color:var(--gris);">Si algún dato de tu cuenta es incorrecto o necesitas ayuda, escríbenos desde cualquier sucursal.</p>
      </div>
    </div>
  </div>
</main>
<?php pvPie(); ?>
<script>
const $ = id => document.getElementById(id);
const aviso = (icon, title, text) => Swal.fire({icon, title, text, confirmButtonColor: '#2E8B57'});

async function cargar() {
  const d = await PV.api('../backend/mi_perfil.php');
  if (!d.success) { $('pDatos').textContent = d.message || 'No se pudo cargar tu perfil.'; return; }
  const c = d.cliente || {};
  const desde = c.fecha_registro ? new Date(String(c.fecha_registro).replace(' ', 'T')).toLocaleDateString('es-DO', {month: 'long', year: 'numeric'}) : '';
  const pts = Math.floor(parseFloat(c.puntos_acumulados || 0));
  const desc = parseFloat(c.descuento_porcentaje || 0);
  const ini = String(c.nombre || '?').trim().split(/\s+/).slice(0, 2).map(x => x[0]).join('').toUpperCase();

  const av = $('pAvatar');
  av.querySelectorAll('img').forEach(i => i.remove());
  $('pIniciales').textContent = ini;
  if (c.foto_url) {
    const img = new Image(); img.alt = '';
    img.onload = () => { $('pIniciales').textContent = ''; av.prepend(img); };
    img.src = '../assets/img/perfiles/' + encodeURIComponent(c.foto_url);
  }
  $('pQuitarFoto').style.display = c.foto_url ? '' : 'none';
  $('pNombreTxt').textContent = c.nombre || '';
  if (c.nivel) { $('pNivel').style.display = ''; $('pNivel').innerHTML = '<span class="material-symbols-rounded">workspace_premium</span> ' + PV.esc(c.nivel); }
  $('pDatos').innerHTML = [
    c.usuario_portal ? 'Usuario: ' + PV.esc(c.usuario_portal) : '', c.email ? PV.esc(c.email) : '', c.telefono ? PV.esc(c.telefono) : '',
    desde ? 'Cliente desde ' + PV.esc(desde) : ''].filter(Boolean).map(x => `<span>${x}</span>`).join('');

  $('pNom').value = c.nombre || ''; $('pUsu').value = c.usuario_portal || '';
  $('pTel').value = c.telefono || ''; $('pMail').value = c.email || '';
  $('rNivel').textContent = c.nivel || 'Cliente'; $('rDesde').textContent = desde ? 'Cliente desde ' + desde : '';
  $('rPuntos').textContent = pts.toLocaleString('es-DO'); $('rDesc').textContent = desc + '%';
  pintarDirs(d.direcciones || []);
}

function pintarDirs(dirs) {
  const cont = $('listaDirs');
  if (!dirs.length) { cont.innerHTML = '<p class="text-muted small mb-0">Todavía no tienes direcciones guardadas.</p>'; return; }
  cont.innerHTML = dirs.map(x => {
    const id = parseInt(x.id_direccion, 10);
    return `<div class="pv-dircard ${x.predeterminada ? 'pred' : ''}">
      <div class="cab"><span class="material-symbols-rounded">${x.predeterminada ? 'home' : 'location_on'}</span>
        <strong>${PV.esc(x.titulo || x.barrio || 'Dirección')}</strong>${x.predeterminada ? '<span class="pv-sello peq">Principal</span>' : ''}</div>
      <div class="lin">${PV.esc(x.direccion)}</div>
      <div class="sub">${PV.esc([x.barrio, x.ciudad].filter(Boolean).join(', '))}${x.referencia ? ' • ' + PV.esc(x.referencia) : ''}</div>
      <div class="pie">${x.predeterminada ? '<span></span>' : `<a href="#" onclick="accionDir('predeterminada',${id});return false;">Usar como principal</a>`}
        <a href="#" class="quitar" onclick="quitarDir(${id});return false;">Quitar</a></div></div>`;
  }).join('');
}

async function actividad() {
  try {
    const d = await PV.api('../backend/listar_historial.php?periodo=todo&pagina=1');
    if (!d.success) return;
    $('aPedidos').textContent = d.resumen.pedidos; $('aEntregados').textContent = d.resumen.entregados; $('aGastado').textContent = PV.money(d.resumen.gastado);
    $('pvCntHistorial').textContent = d.contadores.todos; $('pvCntActivo').textContent = d.contadores.curso;
  } catch (e) {}
}

async function guardarContacto() {
  const d = await PV.post('../backend/guardar_perfil.php', {telefono: $('pTel').value, email: $('pMail').value});
  if (d.success) { aviso('success', 'Datos guardados', 'Actualizamos tu información de contacto.'); cargar(); } else aviso('warning', 'Revisa tus datos', d.message);
}
async function cambiarPassword() {
  const d = await PV.post('../backend/cambiar_password.php', {actual: $('cActual').value, nueva: $('cNueva').value, repite: $('cRepite').value});
  if (d.success) { ['cActual', 'cNueva', 'cRepite'].forEach(i => $(i).value = ''); $('cajaPass').classList.add('d-none'); aviso('success', 'Contraseña actualizada', 'La próxima vez entra con tu contraseña nueva.'); }
  else aviso('warning', 'No se cambió la contraseña', d.message);
}
async function agregarDireccion() {
  const d = await PV.post('../backend/guardar_direccion.php', {titulo: $('nTit').value, direccion: $('nDir').value, barrio: $('nBar').value, ciudad: $('nCiu').value, referencia: $('nRef').value});
  if (!d.success) { aviso('warning', 'Revisa la dirección', d.message); return; }
  ['nTit', 'nDir', 'nBar', 'nRef'].forEach(i => $(i).value = ''); $('nuevaDir').classList.add('d-none'); cargar();
}
async function accionDir(accion, id) {
  const d = await PV.post('../backend/gestionar_direccion.php', {accion, id_direccion: id});
  if (!d.success) aviso('error', 'No se pudo completar', d.message); else cargar();
}
async function quitarDir(id) {
  const r = await Swal.fire({icon: 'question', title: '¿Quitar esta dirección?', text: 'Tus pedidos anteriores no se afectan.', showCancelButton: true,
    confirmButtonText: 'Sí, quitar', cancelButtonText: 'Cancelar', confirmButtonColor: '#C0392B'});
  if (r.isConfirmed) accionDir('eliminar', id);
}

// Foto de perfil: se sube apenas el cliente elige el archivo.
async function enviarFoto(fd) {
  try {
    const r = await fetch('../backend/subir_foto_perfil.php', {method: 'POST', body: fd, headers: {'X-Requested-With': 'fetch'}});
    return await r.json();
  } catch (e) { return {success: false, message: 'No pudimos conectar con el servidor.'}; }
}
$('pFoto').addEventListener('change', async ev => {
  const f = ev.target.files[0]; ev.target.value = '';
  if (!f) return;
  if (f.size > 2 * 1024 * 1024) { aviso('warning', 'Foto muy pesada', 'Elige una foto de menos de 2 MB.'); return; }
  const fd = new FormData(); fd.append('foto', f);
  const d = await enviarFoto(fd);
  if (d.success) { await cargar(); aviso('success', 'Foto actualizada', 'Se verá en tu perfil y en la barra de arriba la próxima vez que cambies de página.'); }
  else aviso('warning', 'No se pudo subir la foto', d.message);
});
async function quitarFoto() {
  const r = await Swal.fire({icon: 'question', title: '¿Quitar tu foto de perfil?', showCancelButton: true, confirmButtonText: 'Sí, quitar', cancelButtonText: 'Cancelar', confirmButtonColor: '#C0392B'});
  if (!r.isConfirmed) return;
  const fd = new FormData(); fd.append('accion', 'quitar');
  const d = await enviarFoto(fd);
  if (d.success) cargar(); else aviso('error', 'No se pudo quitar', d.message);
}
cargar(); actividad();
</script>
