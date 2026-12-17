// Actualiza inventario y elimina publicaciones sin recargar el panel completo.
(() => {
  const notice = document.querySelector('#sellerActionNotice');
  let noticeTimer;

  const mostrarAviso = (mensaje, tipo = 'ok') => {
    if (!notice) return;
    window.clearTimeout(noticeTimer);
    notice.textContent = mensaje;
    notice.className = `seller-action-notice auth-alert auth-alert--${tipo}`;
    notice.hidden = false;
    noticeTimer = window.setTimeout(() => { notice.hidden = true; }, 5000);
  };

  const cambiarContador = (selector, cambio) => {
    const contador = document.querySelector(selector);
    if (contador && Number.isFinite(Number(contador.textContent))) {
      contador.textContent = String(Math.max(0, Number(contador.textContent) + cambio));
    }
  };

  const actualizarAvisoExistencias = (productoId, nombre, cantidad, pocas) => {
    const alerta = document.querySelector('[data-stock-alert]');
    const lista = alerta?.querySelector('.stock-alert-list');
    const texto = alerta?.querySelector('[data-stock-alert-copy]');
    if (!alerta || !lista || !texto) return;

    let elemento = lista.querySelector(`[data-stock-alert-product="${productoId}"]`);
    if (pocas && !elemento) {
      elemento = document.createElement('li');
      elemento.dataset.stockAlertProduct = productoId;
      const nombreProducto = document.createElement('span');
      nombreProducto.textContent = nombre;
      const cantidadProducto = document.createElement('b');
      cantidadProducto.dataset.stockAlertQuantity = '';
      const unidad = document.createElement('span');
      unidad.dataset.stockAlertUnit = '';
      elemento.append(nombreProducto, document.createTextNode(' — '), cantidadProducto, document.createTextNode(' '), unidad);
      lista.append(elemento);
    }

    if (!pocas) elemento?.remove();
    if (pocas && elemento) {
      const cantidadProducto = elemento.querySelector('[data-stock-alert-quantity]');
      const unidad = elemento.querySelector('[data-stock-alert-unit]');
      if (cantidadProducto) cantidadProducto.textContent = String(cantidad);
      if (unidad) unidad.textContent = Number(cantidad) === 1 ? 'unidad' : 'unidades';
    }

    const total = lista.querySelectorAll('[data-stock-alert-product]').length;
    alerta.hidden = total === 0;
    texto.textContent = `${total === 1 ? 'a 1 producto publicado le quedan' : `a ${total} productos publicados les quedan`} 5 unidades o menos. Repón el inventario para no quedarte agotado.`;
  };

  const actualizarContadoresEstado = (estadoAnterior, estadoNuevo) => {
    if (estadoAnterior === estadoNuevo) return;
    if (estadoAnterior === 'activo') cambiarContador('[data-summary-active]', -1);
    if (estadoAnterior === 'agotado') cambiarContador('[data-summary-out-of-stock]', -1);
    if (estadoNuevo === 'activo') cambiarContador('[data-summary-active]', 1);
    if (estadoNuevo === 'agotado') cambiarContador('[data-summary-out-of-stock]', 1);
  };

  document.addEventListener('submit', async event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;

    const actualizarInventario = form.matches('[data-smooth-inventory]');
    const eliminarProducto = form.matches('[data-smooth-delete]');
    if (!actualizarInventario && !eliminarProducto) return;

    // auth.js ya marca como cancelado el formulario si el usuario rechaza la confirmación.
    if (event.defaultPrevented) return;
    event.preventDefault();

    const boton = form.querySelector('button[type="submit"], button:not([type])');
    const textoOriginal = boton?.textContent ?? '';
    const fila = form.closest('[data-product-row]');
    form.classList.add('seller-action-pending');
    if (boton) {
      boton.disabled = true;
      boton.textContent = eliminarProducto ? 'Eliminando…' : 'Guardando…';
    }

    try {
      const respuesta = await fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        credentials: 'same-origin',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json',
        },
      });
      const resultado = await respuesta.json();
      if (!respuesta.ok || !resultado.ok) {
        throw new Error(resultado.mensaje || 'No se pudo completar el cambio.');
      }

      if (eliminarProducto && fila) {
        cambiarContador('[data-summary-products]', -1);
        if (fila.dataset.productStatus === 'activo') cambiarContador('[data-summary-active]', -1);
        if (fila.dataset.productStatus === 'agotado') cambiarContador('[data-summary-out-of-stock]', -1);
        actualizarAvisoExistencias(fila.dataset.productRow, fila.dataset.productName, 0, false);
        fila.classList.add('seller-product-row-removing');
        window.setTimeout(() => {
          const cuerpo = fila.parentElement;
          fila.remove();
          if (cuerpo && !cuerpo.querySelector('[data-product-row]')) {
            const tabla = cuerpo.closest('.account-table-wrap');
            if (tabla) {
              const vacio = document.createElement('div');
              vacio.className = 'empty-state';
              vacio.textContent = 'No tienes productos que coincidan con estos filtros.';
              tabla.replaceWith(vacio);
            }
          }
        }, 250);
      } else if (actualizarInventario && fila) {
        const estadoAnterior = fila.dataset.productStatus;
        actualizarContadoresEstado(estadoAnterior, resultado.estado);
        fila.dataset.productStatus = resultado.estado;
        const campo = form.querySelector('[name="cantidad_disponible"]');
        if (campo) campo.value = resultado.cantidad;

        const estado = fila.querySelector('.seller-product-status');
        if (estado) {
          estado.className = `seller-product-status seller-product-status--${resultado.estado}`;
          estado.textContent = resultado.estado_etiqueta;
        }

        const celdaExistencias = form.closest('td');
        let avisoStock = celdaExistencias?.querySelector('.stock-warning');
        if (resultado.pocas_existencias && celdaExistencias && !avisoStock) {
          avisoStock = document.createElement('span');
          avisoStock.className = 'stock-warning';
          celdaExistencias.append(avisoStock);
        }
        if (avisoStock) {
          if (resultado.pocas_existencias) avisoStock.textContent = '⚠ Pocas existencias';
          else avisoStock.remove();
        }
        fila.classList.toggle('is-low-stock', Boolean(resultado.pocas_existencias));
        actualizarAvisoExistencias(fila.dataset.productRow, fila.dataset.productName, resultado.cantidad, Boolean(resultado.pocas_existencias));
        if (boton) {
          boton.textContent = 'Actualizado';
          window.setTimeout(() => { if (boton.isConnected) boton.textContent = textoOriginal; }, 1600);
        }
      }

      mostrarAviso(resultado.mensaje, resultado.tipo || 'ok');
    } catch (error) {
      mostrarAviso(error.message || 'No se pudo completar el cambio. Inténtalo de nuevo.', 'aviso');
      if (boton) boton.textContent = textoOriginal;
    } finally {
      form.classList.remove('seller-action-pending');
      if (boton) boton.disabled = false;
    }
  });
})();
