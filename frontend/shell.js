/* PharmaSystem - comportamiento de la barra superior y el menú lateral */
(function () {
  'use strict';

  var root = document.documentElement;
  var body = document.body;
  var sidebar = document.getElementById('psSidebar');
  var MOVIL = window.matchMedia('(max-width: 767.98px)');

  /* ---------- Modo oscuro ---------- */
  function iconoTema(t) {
    var i = document.getElementById('themeIcon');
    if (i) i.textContent = t === 'oscuro' ? 'light_mode' : 'dark_mode';
    var b = document.getElementById('themeBtn');
    if (b) b.setAttribute('aria-label', t === 'oscuro' ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro');
  }
  function aplicarTema(t, guardar) {
    root.dataset.tema = t;
    root.dataset.bsTheme = t === 'oscuro' ? 'dark' : 'light';
    iconoTema(t);
    if (guardar) { try { localStorage.setItem('pharma_tema', t); } catch (e) {} }
    document.dispatchEvent(new CustomEvent('ps-tema', { detail: t }));
  }
  iconoTema(root.dataset.tema === 'oscuro' ? 'oscuro' : 'claro');
  var themeBtn = document.getElementById('themeBtn');
  if (themeBtn) themeBtn.addEventListener('click', function () {
    aplicarTema(root.dataset.tema === 'oscuro' ? 'claro' : 'oscuro', true);
  });

  /* ---------- Menú: colapsar (escritorio) / cajón (móvil) ---------- */
  var toggleBtn = document.getElementById('toggleSidebar');
  var scrim = document.getElementById('psScrim');

  function cerrarCajon() { body.classList.remove('ps-drawer-open'); }

  if (toggleBtn) toggleBtn.addEventListener('click', function () {
    if (MOVIL.matches) {
      body.classList.toggle('ps-drawer-open');
    } else {
      var colapsado = root.classList.toggle('ps-collapsed');
      try { localStorage.setItem('sidebarStatus', colapsado ? 'collapsed' : 'expanded'); } catch (e) {}
      cerrarFlyouts();
    }
  });
  if (scrim) scrim.addEventListener('click', cerrarCajon);
  var cambioMovil = function () { cerrarCajon(); cerrarFlyouts(); };
  if (MOVIL.addEventListener) MOVIL.addEventListener('change', cambioMovil); else MOVIL.addListener(cambioMovil);

  // En el cajón móvil, al elegir una opción se cierra el menú
  if (sidebar) sidebar.addEventListener('click', function (e) {
    var a = e.target.closest('a[href]');
    if (a && MOVIL.matches && a.getAttribute('href').indexOf('menuprincipal.php') === 0) cerrarCajon();
  });

  /* ---------- Menú colapsado: paneles flotantes y tooltips ---------- */
  var tip = document.getElementById('psTip');
  var timerFly = null;

  function colapsado() { return root.classList.contains('ps-collapsed') && !MOVIL.matches; }

  function cerrarFlyouts() {
    document.querySelectorAll('.ps-has-sub.fly-open').forEach(function (li) { li.classList.remove('fly-open'); });
    if (tip) tip.classList.remove('show');
  }
  function abrirFlyout(li) {
    if (!colapsado()) return;
    clearTimeout(timerFly);
    document.querySelectorAll('.ps-has-sub.fly-open').forEach(function (o) { if (o !== li) o.classList.remove('fly-open'); });
    var sub = li.querySelector('.ps-sub');
    if (!sub) return;
    li.classList.add('fly-open');
    var r = li.getBoundingClientRect();
    var alto = sub.offsetHeight;
    var top = Math.min(r.top, window.innerHeight - alto - 12);
    sub.style.top = Math.max(74, top) + 'px';
    if (tip) tip.classList.remove('show');
  }
  function programarCierre(li) {
    clearTimeout(timerFly);
    timerFly = setTimeout(function () { li.classList.remove('fly-open'); }, 140);
  }

  document.querySelectorAll('.ps-has-sub').forEach(function (li) {
    li.addEventListener('mouseenter', function () { abrirFlyout(li); });
    li.addEventListener('mouseleave', function () { if (colapsado()) programarCierre(li); });
  });

  // Con el menú colapsado, tocar la categoría abre/cierra el panel (sirve en pantallas táctiles)
  // y no despliega el acordeón.
  document.querySelectorAll('.ps-has-sub > .ps-link').forEach(function (link) {
    link.addEventListener('click', function (e) {
      if (!colapsado()) return;
      e.preventDefault();
      e.stopPropagation();
      var li = link.parentElement;
      if (li.classList.contains('fly-open')) li.classList.remove('fly-open'); else abrirFlyout(li);
    }, true);
  });
  document.addEventListener('click', function (e) {
    if (colapsado() && !e.target.closest('.ps-has-sub')) cerrarFlyouts();
  });

  // Tooltip de las opciones sin submenú cuando el menú está colapsado
  if (tip) {
    document.querySelectorAll('.ps-sidebar .ps-link[data-tip]').forEach(function (link) {
      if (link.closest('.ps-has-sub')) return;
      link.addEventListener('mouseenter', function () {
        if (!colapsado()) return;
        var r = link.getBoundingClientRect();
        tip.textContent = link.getAttribute('data-tip');
        tip.style.left = (r.right + 10) + 'px';
        tip.style.top = (r.top + r.height / 2 - 14) + 'px';
        tip.classList.add('show');
      });
      link.addEventListener('mouseleave', function () { tip.classList.remove('show'); });
    });
  }

  /* ---------- Buscador ---------- */
  var searchToggle = document.getElementById('searchToggle');
  var searchWrapper = document.getElementById('searchWrapper');
  var searchInput = document.getElementById('searchInput');
  var searchResults = document.getElementById('searchResults');

  function cerrarDropdowns() {
    document.querySelectorAll('[data-bs-toggle="dropdown"]').forEach(function (btn) {
      var inst = window.bootstrap && bootstrap.Dropdown.getInstance(btn);
      if (inst) inst.hide();
    });
  }
  window.cerrarDropdowns = cerrarDropdowns;

  if (searchToggle && searchWrapper && searchInput) {
    var selectedIndex = -1;
    var items = [];

    var historialGuardado = function () {
      try { return JSON.parse(localStorage.getItem('historial_busqueda')) || []; } catch (e) { return []; }
    };
    var guardarHistorial = function (texto) {
      var h = historialGuardado().filter(function (x) { return x !== texto; });
      h.unshift(texto);
      if (h.length > 5) h.pop();
      try { localStorage.setItem('historial_busqueda', JSON.stringify(h)); } catch (e) {}
    };
    var cerrarBusqueda = function () {
      searchWrapper.classList.remove('active');
      if (searchResults) { searchResults.style.display = 'none'; searchResults.innerHTML = ''; }
      selectedIndex = -1; items = [];
    };
    var irBusqueda = function (valor) {
      guardarHistorial(valor);
      window.location.href = 'menuprincipal.php?mod=medicamentos&busqueda=' + encodeURIComponent(valor);
    };
    var actualizarSeleccion = function () {
      items.forEach(function (i) { i.classList.remove('active'); });
      if (items[selectedIndex]) items[selectedIndex].classList.add('active');
    };
    var mostrarHistorial = function () {
      var h = historialGuardado();
      if (!h.length) { searchResults.style.display = 'none'; return; }
      searchResults.innerHTML = '';
      var titulo = document.createElement('div');
      titulo.className = 'title';
      titulo.textContent = 'Búsquedas recientes';
      searchResults.appendChild(titulo);
      h.forEach(function (texto, index) {
        var fila = document.createElement('div');
        fila.className = 'item';
        var t = document.createElement('div');
        t.className = 'text';
        t.textContent = texto;
        var x = document.createElement('span');
        x.className = 'delete-history';
        x.innerHTML = '&times;';
        x.setAttribute('aria-label', 'Quitar de recientes');
        x.addEventListener('click', function (ev) {
          ev.stopPropagation();
          var lista = historialGuardado(); lista.splice(index, 1);
          try { localStorage.setItem('historial_busqueda', JSON.stringify(lista)); } catch (e) {}
          mostrarHistorial();
        });
        fila.addEventListener('click', function () { irBusqueda(texto); });
        fila.appendChild(t); fila.appendChild(x);
        searchResults.appendChild(fila);
      });
      items = Array.prototype.slice.call(searchResults.querySelectorAll('.item'));
      selectedIndex = -1;
      searchResults.style.display = 'block';
    };

    searchToggle.addEventListener('click', function (e) {
      e.stopPropagation();
      cerrarDropdowns();
      if (!searchWrapper.classList.contains('active')) {
        searchWrapper.classList.add('active');
        setTimeout(function () { searchInput.focus(); }, 120);
      } else {
        cerrarBusqueda();
      }
    });
    searchInput.addEventListener('focus', mostrarHistorial);
    searchInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        if (selectedIndex >= 0 && items[selectedIndex]) { irBusqueda(items[selectedIndex].innerText.trim()); return; }
        var v = searchInput.value.trim();
        if (v) irBusqueda(v);
      } else if (e.key === 'ArrowDown') {
        e.preventDefault(); selectedIndex = (selectedIndex + 1) % Math.max(items.length, 1); actualizarSeleccion();
      } else if (e.key === 'ArrowUp') {
        e.preventDefault(); selectedIndex = (selectedIndex - 1 + items.length) % Math.max(items.length, 1); actualizarSeleccion();
      }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { cerrarBusqueda(); searchInput.blur(); cerrarDropdowns(); cerrarCajon(); cerrarFlyouts(); }
      // Atajo: "/" abre la búsqueda cuando no se está escribiendo en otro campo
      if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test((document.activeElement || {}).tagName || '') && !(document.activeElement || {}).isContentEditable) {
        e.preventDefault();
        searchToggle.click();
      }
    });
    document.addEventListener('click', function (e) {
      if (!searchWrapper.contains(e.target)) {
        searchWrapper.classList.remove('active');
        if (searchResults) searchResults.style.display = 'none';
      }
    });
  }
})();
