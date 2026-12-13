// Apoyo de la compra de prueba:
//  - pasa el carrito guardado en el navegador al servidor,
//  - lo vacía cuando el pago fue aprobado,
//  - evita enviar el formulario de confirmación dos veces.
(() => {
  const CLAVE = 'pixelLootCart';

  const formulario = document.querySelector('[data-cargar-carrito]');
  if (formulario) {
    let carrito = {};
    try { carrito = JSON.parse(localStorage.getItem(CLAVE) || '{}') || {}; } catch (error) { carrito = {}; }
    const hayProductos = Object.values(carrito).some(cantidad => Number(cantidad) > 0);
    if (hayProductos) {
      formulario.querySelector('[name="carrito"]').value = JSON.stringify(carrito);
      formulario.submit();
    } else {
      document.querySelector('[data-cargando]').hidden = true;
      document.querySelector('[data-carrito-vacio]').hidden = false;
    }
  }

  if (document.querySelector('[data-vaciar-carrito]')) {
    try { localStorage.removeItem(CLAVE); } catch (error) { /* sin acceso al almacenamiento */ }
  }

  document.querySelectorAll('form[data-una-vez]').forEach(form => {
    form.addEventListener('submit', () => {
      const boton = form.querySelector('button[type="submit"]');
      if (boton) { boton.disabled = true; boton.textContent = 'Procesando…'; }
    });
  });
})();
