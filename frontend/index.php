<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="color-scheme" content="light dark" />
  <title>PharmaSystem - Iniciar sesión</title>
  <link rel="icon" type="image/x-icon" sizes="32x32" href="../assets/img/Icon.ico">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
  <link rel="stylesheet" href="./stylelogin.css" />
  <script>
    // Tema aplicado antes de pintar para evitar el parpadeo
    try {
      var t = localStorage.getItem('pharma_tema');
      if (t !== 'claro' && t !== 'oscuro') t = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'oscuro' : 'claro';
      document.documentElement.dataset.tema = t;
    } catch (e) {}
  </script>
</head>

<body>
  <div class="lg-wrap" id="mainContainer">

    <!-- Panel verde -->
    <section class="lg-hero">
      <svg class="lg-hero-bg lg-bg-movil" viewBox="0 0 390 385" preserveAspectRatio="none" aria-hidden="true">
        <defs>
          <linearGradient id="gradMovil" x1="0%" y1="0%" x2="100%" y2="100%">
            <stop class="g1" offset="0%"></stop><stop class="g2" offset="100%"></stop>
          </linearGradient>
        </defs>
        <path fill="url(#gradMovil)" d="M0,0 L390,0 L390,320 C275,378 115,385 0,342 L0,0 Z"></path>
      </svg>
      <svg class="lg-hero-bg lg-bg-escritorio" viewBox="0 0 720 768" preserveAspectRatio="none" aria-hidden="true">
        <defs>
          <linearGradient id="gradEscritorio" x1="0%" y1="0%" x2="100%" y2="100%">
            <stop class="g1" offset="0%"></stop><stop class="g2" offset="100%"></stop>
          </linearGradient>
        </defs>
        <path fill="url(#gradEscritorio)" d="M0,0 L710,0 C695,295 575,690 0,738 L0,0 Z"></path>
      </svg>

      <div class="lg-burbujas" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span><span></span><span></span></div>

      <div class="lg-brand">
        <h2>PharmaSystem</h2>
        <p id="frase">Optimiza hoy mismo el control de tu inventario, ventas y recetas médicas con nuestra herramienta especializada.</p>
      </div>

      <div class="lg-ilus">
<svg viewBox="30 35 440 350" role="img" aria-label="Ilustración de medicamentos">

          <!-- Peeking Orange Capsule behind top-left of blob -->
          <g transform="translate(88, 128) rotate(-32)">
            <g class="med-3">
              <rect x="-18" y="-9" width="36" height="18" rx="9" fill="#e69e6c"></rect>
            </g>
          </g>

          <!-- White Organic Blob Shape -->
          <path fill="#f9fbfa" d="M115,96 C158,64 244,68 294,104 C338,136 376,120 388,162 C400,206 346,248 302,276 C248,310 156,338 98,292 C48,252 44,186 76,136 C90,114 98,108 115,96 Z"></path>

          <!-- Top-Left Orange Blister Pack (Blue Pills) -->
          <g transform="translate(132, 74) rotate(-24)">
            <g class="med-hover med-2">
              <rect x="0" y="0" width="54" height="94" rx="7" fill="#f3c59f" stroke="#e4ae82" stroke-width="1.5"></rect>
              <circle cx="16" cy="18" r="7" fill="#b4dbf9" stroke="#ffffff" stroke-width="1.2"></circle>
              <circle cx="38" cy="18" r="7" fill="#b4dbf9" stroke="#ffffff" stroke-width="1.2"></circle>
              <circle cx="16" cy="37" r="7" fill="#b4dbf9" stroke="#ffffff" stroke-width="1.2"></circle>
              <circle cx="38" cy="37" r="7" fill="#b4dbf9" stroke="#ffffff" stroke-width="1.2"></circle>
              <circle cx="16" cy="56" r="7" fill="#b4dbf9" stroke="#ffffff" stroke-width="1.2"></circle>
              <circle cx="38" cy="56" r="7" fill="#b4dbf9" stroke="#ffffff" stroke-width="1.2"></circle>
              <circle cx="16" cy="75" r="7" fill="#b4dbf9" stroke="#ffffff" stroke-width="1.2"></circle>
              <circle cx="38" cy="75" r="7" fill="#b4dbf9" stroke="#ffffff" stroke-width="1.2"></circle>
            </g>
          </g>

          <!-- Top-Right Light Blue Medicine Box -->
          <g transform="translate(248, 52)">
            <g class="med-hover med-1">
              <polygon points="0,34 38,6 112,48 74,76" fill="#d7f0fc"></polygon>
              <polygon points="0,34 74,76 74,132 0,90" fill="#b8e2f8"></polygon>
              <polygon points="74,76 112,48 112,104 74,132" fill="#8fd0f3"></polygon>
              <polygon points="8,50 56,77 56,108 8,81" fill="#ffffff"></polygon>
              <line x1="14" y1="62" x2="26" y2="69" stroke="#37474f" stroke-width="3" stroke-linecap="round"></line>
              <line x1="14" y1="74" x2="44" y2="91" stroke="#546e7a" stroke-width="2.5" stroke-linecap="round"></line>
            </g>
          </g>

          <!-- Small Light-Blue Scored Pill (left) -->
          <g transform="translate(88, 178)">
            <g class="med-hover med-3">
              <ellipse cx="0" cy="4" rx="13" ry="8" fill="#8bc5f2"></ellipse>
              <ellipse cx="0" cy="0" rx="13" ry="8" fill="#b9e0fc"></ellipse>
              <line x1="-10" y1="0" x2="10" y2="0" stroke="#7cb6e6" stroke-width="1.5"></line>
            </g>
          </g>

          <!-- Small Orange/Gray Capsule -->
          <g transform="translate(148, 188) rotate(-32)">
            <g class="med-hover med-2">
              <rect x="-18" y="-8" width="20" height="16" rx="8" fill="#f3b685"></rect>
              <rect x="0" y="-8" width="18" height="16" rx="8" fill="#e0e4e8"></rect>
            </g>
          </g>

          <!-- Splitting Blue & Gray Capsule with Micro-Granules -->
          <g transform="translate(238, 195)">
            <g class="med-hover med-1">
              <g transform="translate(-20, -4) rotate(36)">
                <rect x="-18" y="-13" width="32" height="26" rx="13" fill="#87ccfa"></rect>
                <ellipse cx="12" cy="0" rx="5" ry="12" fill="#5fb4f0"></ellipse>
              </g>
              <g transform="translate(22, -4) rotate(-36)">
                <rect x="-14" y="-13" width="32" height="26" rx="13" fill="#d9dde2"></rect>
                <ellipse cx="-12" cy="0" rx="5" ry="12" fill="#b8bec6"></ellipse>
              </g>
              <circle cx="-6" cy="14" r="2.5" fill="#9cd6fc"></circle>
              <circle cx="4" cy="16" r="2.5" fill="#f4979c"></circle>
              <circle cx="-2" cy="22" r="2.2" fill="#f4979c"></circle>
              <circle cx="8" cy="24" r="2.2" fill="#9cd6fc"></circle>
              <circle cx="1" cy="30" r="2.4" fill="#9cd6fc"></circle>
              <circle cx="-8" cy="27" r="2" fill="#f4979c"></circle>
            </g>
          </g>

          <!-- Two Stacked Pink Tablets -->
          <g transform="translate(268, 246)">
            <g class="med-hover med-3">
              <ellipse cx="0" cy="12" rx="16" ry="9" fill="#e5888d"></ellipse>
              <ellipse cx="0" cy="8" rx="16" ry="9" fill="#f4a6aa"></ellipse>
              <ellipse cx="0" cy="2" rx="16" ry="9" fill="#e5888d"></ellipse>
              <ellipse cx="0" cy="-2" rx="16" ry="9" fill="#f8b4b8"></ellipse>
              <line x1="-11" y1="-2" x2="11" y2="-2" stroke="#d87a80" stroke-width="1.5"></line>
            </g>
          </g>

          <!-- Coral-Red Medicine Bottle with Gray Cap -->
          <g transform="translate(106, 226)">
            <g class="med-hover med-1">
              <path d="M10,36 L82,36 L82,116 C82,128 10,128 10,116 Z" fill="#eb6165"></path>
              <ellipse cx="46" cy="36" rx="36" ry="15" fill="#f0787b"></ellipse>
              <path d="M14,64 C32,74 60,74 78,64 L78,104 C60,114 32,114 14,104 Z" fill="#ffffff"></path>
              <path d="M14,76 C32,86 60,86 78,76 L78,86 C60,96 32,96 14,86 Z" fill="#cbe8fa"></path>
              <rect x="26" y="20" width="40" height="16" fill="#d95357"></rect>
              <path d="M16,12 L76,12 L76,26 C76,34 16,34 16,26 Z" fill="#cfd6dc"></path>
              <ellipse cx="46" cy="12" rx="30" ry="14" fill="#e3e8ec"></ellipse>
            </g>
          </g>

          <!-- Large Peach Scored Tablet -->
          <g transform="translate(210, 314) rotate(12)">
            <g class="med-hover med-2">
              <ellipse cx="0" cy="6" rx="32" ry="26" fill="#e5b993"></ellipse>
              <ellipse cx="0" cy="0" rx="32" ry="26" fill="#f6d2b0"></ellipse>
              <line x1="-22" y1="-12" x2="22" y2="12" stroke="#d8a87e" stroke-width="2.5" stroke-linecap="round"></line>
            </g>
          </g>

          <!-- Bottom-Right Light-Blue Blister Pack (Red & White Capsules) -->
          <g transform="translate(296, 226) rotate(42)">
            <g class="med-hover med-2">
              <rect x="0" y="0" width="128" height="74" rx="10" fill="#bce3fb" stroke="#99d2f7" stroke-width="1.5"></rect>
              <g transform="translate(14, 12)"><rect x="0" y="0" width="14" height="22" rx="7" fill="#ffffff"></rect><path d="M0,11 L14,11 L14,15 A7,7 0 0 1 0,15 Z" fill="#e84a4f"></path></g>
              <g transform="translate(36, 12)"><rect x="0" y="0" width="14" height="22" rx="7" fill="#ffffff"></rect><path d="M0,11 L14,11 L14,15 A7,7 0 0 1 0,15 Z" fill="#e84a4f"></path></g>
              <g transform="translate(58, 12)"><rect x="0" y="0" width="14" height="22" rx="7" fill="#ffffff"></rect><path d="M0,11 L14,11 L14,15 A7,7 0 0 1 0,15 Z" fill="#e84a4f"></path></g>
              <g transform="translate(80, 12)"><rect x="0" y="0" width="14" height="22" rx="7" fill="#ffffff"></rect><path d="M0,11 L14,11 L14,15 A7,7 0 0 1 0,15 Z" fill="#e84a4f"></path></g>
              <g transform="translate(102, 12)"><rect x="0" y="0" width="14" height="22" rx="7" fill="#ffffff"></rect><path d="M0,11 L14,11 L14,15 A7,7 0 0 1 0,15 Z" fill="#e84a4f"></path></g>
              <g transform="translate(14, 40)"><rect x="0" y="0" width="14" height="22" rx="7" fill="#ffffff"></rect><path d="M0,11 L14,11 L14,15 A7,7 0 0 1 0,15 Z" fill="#e84a4f"></path></g>
              <g transform="translate(36, 40)"><rect x="0" y="0" width="14" height="22" rx="7" fill="#ffffff"></rect><path d="M0,11 L14,11 L14,15 A7,7 0 0 1 0,15 Z" fill="#e84a4f"></path></g>
              <g transform="translate(58, 40)"><rect x="0" y="0" width="14" height="22" rx="7" fill="#ffffff"></rect><path d="M0,11 L14,11 L14,15 A7,7 0 0 1 0,15 Z" fill="#e84a4f"></path></g>
              <g transform="translate(80, 40)"><rect x="0" y="0" width="14" height="22" rx="7" fill="#ffffff"></rect><path d="M0,11 L14,11 L14,15 A7,7 0 0 1 0,15 Z" fill="#e84a4f"></path></g>
              <g transform="translate(102, 40)"><rect x="0" y="0" width="14" height="22" rx="7" fill="#ffffff"></rect><path d="M0,11 L14,11 L14,15 A7,7 0 0 1 0,15 Z" fill="#e84a4f"></path></g>
            </g>
          </g>
        </svg>
      </div>
    </section>

    <!-- Formulario -->
    <main class="lg-main">
      <button type="button" class="lg-tema" id="temaBtn" aria-label="Cambiar a modo oscuro">
        <span class="material-symbols-outlined" id="temaIcono">dark_mode</span>
      </button>

      <div class="lg-card">
        <h1 class="lg-title">Iniciar Sesión</h1>

        <form action="../backend/login.php" method="POST" class="lg-form" id="loginForm" novalidate>
          <div class="lg-pill" id="cajaUsuario">
            <span class="material-symbols-outlined ico">badge</span>
            <input type="text" name="user" id="username" placeholder="Nombre de Usuario" autocomplete="off" aria-label="Nombre de usuario" />
          </div>

          <div>
            <div class="lg-pill" id="cajaClave">
              <span class="material-symbols-outlined ico">password</span>
              <input type="password" name="pass" id="pass" placeholder="Contraseña" autocomplete="off" aria-label="Contraseña" />
              <button type="button" class="lg-eye" id="ojoBtn" aria-label="Mostrar u ocultar contraseña">
                <span class="material-symbols-outlined" id="ojoIcono">visibility</span>
              </button>
            </div>
            <p class="lg-caps" id="avisoMayus" hidden>
              <span class="material-symbols-outlined">keyboard_capslock</span>
              <span>Bloq Mayús activado</span>
            </p>
          </div>

          <div class="lg-error" id="avisoError" role="alert" hidden>
            <span class="material-symbols-outlined">error</span>
            <span id="textoError"></span>
          </div>

          <div class="lg-btn-wrap">
            <button type="submit" class="lg-btn" id="btnIngresar"><span id="btnContenido">Ingresar</span></button>
          </div>
        </form>
      </div>
    </main>
  </div>

  <!-- Transición de éxito -->
  <div class="lg-wipe" id="wipe" aria-hidden="true"></div>

  <!-- Bloqueo de usuario -->
  <div class="lk-overlay" id="lockoutOverlay" role="dialog" aria-modal="true" aria-labelledby="lkTitulo" hidden>
    <div class="lk-card" id="lkCard">
      <div class="lk-ico"><span class="material-symbols-outlined" id="lkIcono">schedule</span></div>
      <h3 id="lkTitulo">Usuario bloqueado</h3>
      <p id="lkMensaje">Demasiados intentos fallidos. Podrá intentarlo de nuevo en:</p>
      <p class="lk-user" id="lkUsuario" hidden>Usuario: <b id="lkNombre"></b></p>
      <div class="lk-ring" id="lkAnillo">
        <svg viewBox="0 0 120 120" aria-hidden="true">
          <circle class="fondo" cx="60" cy="60" r="52" fill="none" stroke-width="8"></circle>
          <circle class="progreso" id="lkProgreso" cx="60" cy="60" r="52" fill="none" stroke-width="8" stroke-linecap="round"></circle>
        </svg>
        <span class="tiempo" id="lkTiempo">00:00</span>
      </div>
      <button type="button" class="lk-btn" id="lkBoton" disabled>Intentar de nuevo</button>
    </div>
  </div>

  <script>
    (function () {
      var $ = function (id) { return document.getElementById(id); };
      var root = document.documentElement;
      var form = $('loginForm');
      var userInput = $('username');
      var passInput = $('pass');
      var cajaUsuario = $('cajaUsuario');
      var cajaClave = $('cajaClave');
      var avisoError = $('avisoError');
      var btn = $('btnIngresar');
      var btnContenido = $('btnContenido');

      /* ---------- Modo oscuro ---------- */
      function aplicarTema(t) {
        root.dataset.tema = t;
        $('temaIcono').textContent = t === 'oscuro' ? 'light_mode' : 'dark_mode';
        $('temaBtn').setAttribute('aria-label', t === 'oscuro' ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro');
        try { localStorage.setItem('pharma_tema', t); } catch (e) {}
      }
      aplicarTema(root.dataset.tema === 'oscuro' ? 'oscuro' : 'claro');
      $('temaBtn').addEventListener('click', function () {
        aplicarTema(root.dataset.tema === 'oscuro' ? 'claro' : 'oscuro');
      });

      /* ---------- Frase rotativa del panel ---------- */
      var frases = [
        'Optimiza hoy mismo el control de tu inventario, ventas y recetas médicas con nuestra herramienta especializada.',
        'Controla tu stock y los vencimientos en un solo lugar.',
        'Registra ventas, cobra y da seguimiento a tus entregas.'
      ];
      var iFrase = 0;
      if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        setInterval(function () {
          var p = $('frase');
          p.classList.add('saliendo');
          setTimeout(function () {
            iFrase = (iFrase + 1) % frases.length;
            p.textContent = frases[iFrase];
            p.classList.remove('saliendo');
          }, 350);
        }, 5000);
      }

      /* ---------- Contraseña ---------- */
      $('ojoBtn').addEventListener('click', function () {
        var oculta = passInput.type === 'password';
        passInput.type = oculta ? 'text' : 'password';
        $('ojoIcono').textContent = oculta ? 'visibility_off' : 'visibility';
        passInput.focus();
      });
      function revisarMayus(e) {
        $('avisoMayus').hidden = !(e.getModifierState && e.getModifierState('CapsLock'));
      }
      passInput.addEventListener('keydown', revisarMayus);
      passInput.addEventListener('keyup', revisarMayus);
      passInput.addEventListener('blur', function () { $('avisoMayus').hidden = true; });

      userInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); passInput.focus(); }
      });

      /* ---------- Errores ---------- */
      function limpiarError() {
        cajaUsuario.classList.remove('is-error');
        cajaClave.classList.remove('is-error');
        avisoError.hidden = true;
      }
      function mostrarError(msg, marcarUsuario, marcarClave) {
        $('textoError').textContent = msg;
        avisoError.hidden = false;
        cajaUsuario.classList.toggle('is-error', !!marcarUsuario);
        cajaClave.classList.toggle('is-error', !!marcarClave);
        form.classList.remove('sacudir');
        void form.offsetWidth;
        form.classList.add('sacudir');
      }
      userInput.addEventListener('input', limpiarError);
      passInput.addEventListener('input', limpiarError);

      function cargando(si) {
        btn.disabled = si;
        btnContenido.innerHTML = si
          ? '<span class="lg-spin"></span>Verificando...'
          : 'Ingresar';
      }

      /* ---------- Envío del formulario (AJAX con respaldo normal) ---------- */
      form.addEventListener('submit', function (e) {
        if (form.dataset.nativo) return;
        e.preventDefault();
        var user = userInput.value.trim();
        var pass = passInput.value;
        limpiarError();
        if (!user || !pass) {
          mostrarError(!user ? 'Ingresa tu nombre de usuario.' : 'Ingresa tu contraseña.', !user, !pass);
          (!user ? userInput : passInput).focus();
          return;
        }
        cargando(true);
        fetch(form.action, {
          method: 'POST',
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ user: user, pass: pass }),
          credentials: 'same-origin'
        })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            if (data.ok) {
              btnContenido.innerHTML = '<span class="material-symbols-outlined">check_circle</span>';
              $('wipe').classList.add('activo');
              setTimeout(function () { window.location.href = data.redirect; }, 650);
              return;
            }
            cargando(false);
            mostrarError(data.error || 'No se pudo iniciar sesión.', true, true);
            passInput.value = '';
            passInput.focus();
            comprobarBloqueo();
          })
          .catch(function () {
            form.dataset.nativo = '1';
            HTMLFormElement.prototype.submit.call(form);
          });
      });

      /* ---------- Bloqueo por intentos fallidos ---------- */
      var CIRC = 2 * Math.PI * 52;
      var TOTALES = { corto: 60, medio: 300, largo: 900 };
      var timer = null, tipoActual = null, restante = 0, total = 60;
      var overlay = $('lockoutOverlay');
      var progreso = $('lkProgreso');
      progreso.style.strokeDasharray = CIRC;

      function formatear(s) {
        var m = Math.floor(s / 60), r = s % 60;
        return String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
      }
      function pintar() {
        $('lkTiempo').textContent = formatear(Math.max(0, restante));
        progreso.style.strokeDashoffset = CIRC * (1 - Math.max(0, restante) / total);
      }
      function cerrarBloqueo() {
        overlay.hidden = true;
        $('mainContainer').classList.remove('blurred');
        if (timer) { clearInterval(timer); timer = null; }
        userInput.focus();
      }
      function mostrarBloqueo(tipo, segundos, usuario) {
        tipoActual = tipo;
        var card = $('lkCard');
        $('lkNombre').textContent = usuario;
        $('lkUsuario').hidden = false;
        card.classList.toggle('permanente', tipo === 'permanente');
        overlay.hidden = false;
        $('mainContainer').classList.add('blurred');
        if (timer) { clearInterval(timer); timer = null; }

        var boton = $('lkBoton');
        if (tipo === 'permanente') {
          $('lkIcono').textContent = 'lock';
          $('lkMensaje').textContent = 'Contacte al administrador del sistema.';
          $('lkAnillo').hidden = true;
          boton.textContent = 'Entendido';
          boton.disabled = false;
          return;
        }
        $('lkIcono').textContent = 'schedule';
        $('lkMensaje').textContent = 'Demasiados intentos fallidos. Podrá intentarlo de nuevo en:';
        $('lkAnillo').hidden = false;
        boton.textContent = 'Intentar de nuevo';
        boton.disabled = true;
        restante = segundos;
        total = Math.max(TOTALES[tipo] || 900, segundos);
        pintar();
        timer = setInterval(function () {
          restante--;
          pintar();
          if (restante <= 0) {
            clearInterval(timer); timer = null;
            boton.disabled = false;
          }
        }, 1000);
      }
      $('lkBoton').addEventListener('click', cerrarBloqueo);

      function consultarBloqueo(usuario) {
        return fetch('../backend/login.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: 'check_lockout=1&user=' + encodeURIComponent(usuario)
        }).then(function (r) { return r.json(); });
      }
      function comprobarBloqueo() {
        var usuario = userInput.value.trim();
        if (!usuario) return;
        consultarBloqueo(usuario).then(function (d) {
          if (d.bloqueado === true && (d.tipo === 'permanente' || (d.tiempo_restante && d.tiempo_restante > 0))) {
            mostrarBloqueo(d.tipo, d.tiempo_restante || 0, usuario);
          }
        }).catch(function (err) { console.error('Error verificando bloqueo:', err); });
      }
      userInput.addEventListener('blur', comprobarBloqueo);
      userInput.addEventListener('input', function () { if (!overlay.hidden) cerrarBloqueo(); });

      // Sincroniza el tiempo con el servidor cada 10 segundos
      setInterval(function () {
        if (overlay.hidden || tipoActual === 'permanente') return;
        var usuario = userInput.value.trim();
        if (!usuario) return;
        consultarBloqueo(usuario).then(function (d) {
          if (d.bloqueado === true && d.tiempo_restante > 0) {
            restante = d.tiempo_restante;
            pintar();
          } else if (d.bloqueado === false) {
            restante = 0; pintar();
            if (timer) { clearInterval(timer); timer = null; }
            $('lkBoton').disabled = false;
          }
        }).catch(function () {});
      }, 10000);

      /* ---------- Mensaje que llega por la URL (envío sin JavaScript) ---------- */
      var params = new URLSearchParams(window.location.search);
      var msg = params.get('error');
      if (msg) {
        mostrarError(msg, true, true);
        window.history.replaceState({}, '', window.location.pathname);
        setTimeout(function () { userInput.focus(); userInput.select(); }, 150);
      } else {
        setTimeout(function () { userInput.focus(); }, 300);
      }
    })();
  </script>
</body>

</html>
