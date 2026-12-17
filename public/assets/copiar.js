// Botones "Copiar": copian al portapapeles el texto que lleva el atributo data-copiar.
// Se usa en Mis licencias y en la campana de notificaciones. Funciona con un solo listener
// en el documento, así también sirve para botones creados después (por ejemplo, avisos nuevos).
(() => {
  const TIEMPO_AVISO = 1800; // ms que se muestra "Copiado" antes de volver al texto original

  // Copia con la API moderna y, si el navegador no la permite (p. ej. página sin HTTPS), con un textarea.
  const copiar = async (texto) => {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(texto);
      return;
    }
    const area = document.createElement('textarea');
    area.value = texto;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.append(area);
    area.select();
    const copiado = document.execCommand('copy');
    area.remove();
    if (!copiado) throw new Error('No se pudo copiar');
  };

  // Si copiar falla, deja el código seleccionado para que la persona use Ctrl+C.
  const seleccionar = (nodo) => {
    if (!nodo) return;
    const rango = document.createRange();
    rango.selectNodeContents(nodo);
    const seleccion = window.getSelection();
    seleccion.removeAllRanges();
    seleccion.addRange(rango);
  };

  document.addEventListener('click', async (event) => {
    const boton = event.target instanceof Element ? event.target.closest('[data-copiar]') : null;
    if (!boton) return;
    event.preventDefault();

    const texto = boton.dataset.copiar || '';
    if (!texto) return;
    if (!boton.dataset.etiqueta) boton.dataset.etiqueta = boton.textContent.trim();
    window.clearTimeout(Number(boton.dataset.temporizador));

    try {
      await copiar(texto);
      boton.textContent = 'Copiado ✓';
      boton.classList.add('is-copied');
      boton.classList.remove('is-error');
    } catch (error) {
      boton.textContent = 'No se pudo copiar';
      boton.classList.add('is-error');
      boton.classList.remove('is-copied');
      seleccionar(boton.parentElement ? boton.parentElement.querySelector('code') : null);
    }

    boton.dataset.temporizador = String(window.setTimeout(() => {
      boton.textContent = boton.dataset.etiqueta;
      boton.classList.remove('is-copied', 'is-error');
    }, TIEMPO_AVISO));
  });
})();
