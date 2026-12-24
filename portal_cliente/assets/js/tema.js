// portal_cliente/assets/js/tema.js — modo claro / oscuro del portal.
// El tema se guarda en este navegador. Si nunca se eligió, se usa el del sistema.
(function () {
  const CLAVE = 'pv_tema';
  function guardado() { try { return localStorage.getItem(CLAVE); } catch (e) { return null; } }
  function actual() { return document.documentElement.getAttribute('data-tema') === 'oscuro' ? 'oscuro' : 'claro'; }
  function aplicar(t) {
    document.documentElement.setAttribute('data-tema', t);
    document.documentElement.setAttribute('data-bs-theme', t === 'oscuro' ? 'dark' : 'light');
    document.querySelectorAll('.js-tema .material-symbols-rounded').forEach(i => i.textContent = t === 'oscuro' ? 'light_mode' : 'dark_mode');
    document.querySelectorAll('.js-tema').forEach(b => { b.title = t === 'oscuro' ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'; });
  }
  window.alternarTema = function () {
    const t = actual() === 'oscuro' ? 'claro' : 'oscuro';
    try { localStorage.setItem(CLAVE, t); } catch (e) {}
    aplicar(t);
  };
  aplicar(guardado() || (window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'oscuro' : 'claro'));
  document.addEventListener('DOMContentLoaded', () => aplicar(actual()));
})();
