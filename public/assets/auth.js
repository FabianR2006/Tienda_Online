// Menú desplegable de la cuenta (cabecera de la tienda).
(() => {
  const button = document.querySelector('#accountButton');
  const menu = document.querySelector('#userDropdown');
  if (button && menu) {
    const close = () => { menu.hidden = true; button.setAttribute('aria-expanded', 'false'); };
    button.addEventListener('click', event => {
      event.stopPropagation();
      const opening = menu.hidden;
      menu.hidden = !opening;
      button.setAttribute('aria-expanded', String(opening));
    });
    document.addEventListener('click', event => { if (!menu.contains(event.target)) close(); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });

    // "Carrito" del menú: abre el carrito de la tienda en lugar de cambiar de página.
    menu.querySelectorAll('[data-abrir-carrito]').forEach(link => link.addEventListener('click', event => {
      const abrir = document.querySelector('#openCart');
      if (!abrir) return;
      event.preventDefault();
      abrir.click();
    }));
    // Al elegir cualquier enlace del menú, el menú se cierra.
    menu.querySelectorAll('a').forEach(link => link.addEventListener('click', close));
  }

  // Mostrar u ocultar contraseñas en los formularios de acceso y registro.
  document.querySelectorAll('[data-password-toggle]').forEach(toggle => {
    const input = document.getElementById(toggle.getAttribute('aria-controls'));
    if (!input) return;
    toggle.addEventListener('click', () => {
      const visible = input.type === 'password';
      input.type = visible ? 'text' : 'password';
      toggle.textContent = visible ? 'Ocultar' : 'Mostrar';
      toggle.setAttribute('aria-pressed', String(visible));
      toggle.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
    });
  });

  // Confirmación adicional antes de ocultar una publicación del catálogo.
  document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', event => {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });
})();
