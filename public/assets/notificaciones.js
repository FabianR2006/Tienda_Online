// Campana de avisos de licencias digitales.
(() => {
  const menu = document.querySelector('[data-license-notifications]');
  if (!menu) return;

  const button = menu.querySelector('#licenseNotificationBell');
  const panel = menu.querySelector('#licenseNotificationPanel');
  const link = panel?.querySelector('.notification-all');
  if (!button || !panel) return;

  const actualizarLista = notificaciones => {
    // Si los avisos no cambiaron, no se redibuja la lista: así el botón conserva su mensaje "Copiado".
    const firma = notificaciones.map(n => n.id + ':' + n.codigo).join('|');
    if (panel.dataset.firma === firma) return;
    panel.dataset.firma = firma;

    let lista = panel.querySelector('.notification-list');
    let vacio = panel.querySelector('.notification-empty');

    if (notificaciones.length) {
      if (vacio) vacio.remove();
      if (!lista) {
        lista = document.createElement('ul');
        lista.className = 'notification-list';
        panel.insertBefore(lista, link || null);
      }
      lista.replaceChildren();

      notificaciones.forEach(notificacion => {
        const item = document.createElement('li');
        item.className = 'notification-item';
        const titulo = document.createElement('strong');
        titulo.textContent = 'Nueva licencia disponible';
        const detalle = document.createElement('span');
        detalle.textContent = `${notificacion.producto} · Pedido #${notificacion.pedido}`;
        const fila = document.createElement('div');
        fila.className = 'notification-code-row';
        const codigo = document.createElement('code');
        codigo.textContent = notificacion.codigo;
        const copiar = document.createElement('button');
        copiar.type = 'button';
        copiar.className = 'copy-button';
        copiar.dataset.copiar = notificacion.codigo;
        copiar.title = 'Copiar el código de ' + notificacion.producto;
        copiar.textContent = 'Copiar';
        fila.append(codigo, copiar);
        item.append(titulo, detalle, fila);
        lista.append(item);
      });
    } else {
      if (lista) lista.remove();
      if (!vacio) {
        vacio = document.createElement('p');
        vacio.className = 'notification-empty';
        vacio.textContent = 'No tienes mensajes nuevos.';
        panel.insertBefore(vacio, link || null);
      }
    }
  };

  const actualizarContador = total => {
    let count = menu.querySelector('#licenseNotificationCount');
    if (total > 0) {
      if (!count) {
        count = document.createElement('span');
        count.className = 'notification-count';
        count.id = 'licenseNotificationCount';
        button.append(count);
      }
      count.textContent = String(total);
      button.setAttribute('aria-label', `Notificaciones, ${total} nuevas`);
    } else {
      if (count) count.remove();
      button.setAttribute('aria-label', 'Notificaciones');
    }
  };

  const actualizarNotificaciones = async () => {
    if (menu.dataset.marked === 'true') return;
    try {
      const response = await fetch(menu.dataset.endpoint, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json' },
      });
      if (!response.ok) return;
      const result = await response.json();
      if (!result.ok || !Array.isArray(result.notificaciones)) return;
      actualizarLista(result.notificaciones);
      actualizarContador(result.notificaciones.length);
    } catch (error) {
      // La campana conserva los avisos que ya llegaron si no hay conexión temporalmente.
    }
  };

  const cerrar = () => {
    panel.hidden = true;
    button.setAttribute('aria-expanded', 'false');
  };

  button.addEventListener('click', async () => {
    const abrir = panel.hidden;
    panel.hidden = !abrir;
    button.setAttribute('aria-expanded', String(abrir));

    const count = menu.querySelector('#licenseNotificationCount');
    if (!abrir || !count || menu.dataset.marked === 'true') return;

    try {
      const body = new URLSearchParams({ csrf: menu.dataset.csrf || '' });
      const response = await fetch(menu.dataset.readEndpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
        body: body.toString(),
      });
      const result = await response.json();
      if (response.ok && result.ok) {
        count.remove();
        button.setAttribute('aria-label', 'Notificaciones');
        menu.dataset.marked = 'true';
      }
    } catch (error) {
      // Si falla la conexión, el indicador sigue visible para volver a intentarlo.
    }
  });

  document.addEventListener('click', event => {
    if (!menu.contains(event.target)) cerrar();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape') cerrar();
  });

  actualizarNotificaciones();
  window.setInterval(() => {
    if (!document.hidden) actualizarNotificaciones();
  }, 2000);
})();
