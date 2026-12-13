// Menú principal: una barra que se desliza y se ilumina hacia la sección que se está viendo
// (Tienda, Ofertas o Recompensas). Funciona al hacer clic y también al desplazarse por la página.
(() => {
  const nav = document.querySelector('.main-nav');
  if (!nav) return;
  const links = [...nav.querySelectorAll('a[data-view]')];
  if (!links.length) return;

  const indicator = document.createElement('span');
  indicator.className = 'nav-indicator';
  indicator.setAttribute('aria-hidden', 'true');
  nav.appendChild(indicator);

  const catalogo = document.querySelector('#catalogo');
  const recompensas = document.querySelector('#recompensas');
  const titulo = document.querySelector('#catalogTitle');

  let actual = null;
  let bloqueado = false;      // true mientras la página se desplaza por un clic en el menú
  let temporizador = null;

  const moverBarra = () => {
    const link = links.find(l => l.dataset.view === actual);
    if (!link) return;
    indicator.style.width = link.offsetWidth + 'px';
    indicator.style.transform = 'translateX(' + link.offsetLeft + 'px)';
  };

  const activar = vista => {
    if (vista === actual) return;
    actual = vista;
    links.forEach(l => {
      const activo = l.dataset.view === vista;
      l.classList.toggle('active', activo);
      if (activo) l.setAttribute('aria-current', 'location');
      else l.removeAttribute('aria-current');
    });
    moverBarra();
  };

  // El catálogo muestra "Ofertas" cuando el filtro de ofertas está activo (app.js cambia su título).
  const modoOfertas = () => !!titulo && /ofertas/i.test(titulo.textContent);

  // Decide qué sección se está viendo según el desplazamiento de la página.
  const detectar = () => {
    const linea = 150; // píxeles desde arriba, justo debajo de la barra fija
    let seccion = 'inicio';
    if (catalogo && catalogo.getBoundingClientRect().top <= linea) seccion = 'catalogo';
    if (recompensas && recompensas.getBoundingClientRect().top <= linea) seccion = 'recompensas';
    const alFinal = window.scrollY > 0 && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4;
    if (alFinal && recompensas) seccion = 'recompensas';

    if (seccion === 'catalogo') activar(modoOfertas() ? 'ofertas' : 'inicio');
    else activar(seccion);
  };

  const soltarBloqueo = espera => {
    clearTimeout(temporizador);
    temporizador = setTimeout(() => { bloqueado = false; detectar(); }, espera);
  };

  // Al hacer clic, la barra se mueve de inmediato y no se deja que el desplazamiento la regrese.
  links.forEach(link => link.addEventListener('click', () => {
    activar(link.dataset.view);
    bloqueado = true;
    soltarBloqueo(400);
  }));

  let pendiente = false;
  window.addEventListener('scroll', () => {
    if (bloqueado) { soltarBloqueo(150); return; }
    if (pendiente) return;
    pendiente = true;
    requestAnimationFrame(() => { pendiente = false; detectar(); });
  }, { passive: true });

  window.addEventListener('resize', moverBarra);
  window.addEventListener('load', moverBarra);
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(moverBarra);

  // Si cambia el título del catálogo (por ejemplo "Ver todo"), se vuelve a evaluar.
  if (titulo) new MutationObserver(() => { if (!bloqueado) detectar(); })
    .observe(titulo, { childList: true, subtree: true, characterData: true });

  detectar();
  // La animación se activa después de la primera posición, para que no "viaje" al cargar la página.
  requestAnimationFrame(() => indicator.classList.add('ready'));
})();
