// Ruleta de recompensas integrada en index.php. El navegador solo anima: el costo, el sorteo y el
// descuento de puntos los hace el servidor en girar.php.
(() => {
  const raiz = document.querySelector('[data-ruleta]');
  if (!raiz) return;

  const disco = raiz.querySelector('#rouletteRotor');
  const boton = raiz.querySelector('#spinButton');
  const saldoEl = raiz.querySelector('#pointsBalance');
  const resultado = raiz.querySelector('#spinResult');
  const tablaPremios = document.querySelector('#prizesBody');
  const sinPremios = document.querySelector('#prizesEmpty');
  const tablaHistorial = document.querySelector('#historyBody');
  const envoltorioHistorial = document.querySelector('#historyWrap');
  const sinHistorial = document.querySelector('#historyEmpty');
  const resetButton = document.querySelector('#rouletteResetPoints');
  const couponForm = document.querySelector('#rouletteCouponForm');
  const couponInput = document.querySelector('#rouletteCouponCode');
  const couponMessage = document.querySelector('#rouletteCouponMessage');
  const codesToggle = document.querySelector('#rouletteCodesToggle');
  const codesList = document.querySelector('#rouletteCodesList');
  const codesCount = document.querySelector('#rouletteCodesCount');
  const accountDetails = document.querySelector('#rouletteAccountDetails');
  const csrf = raiz.dataset.csrf;
  const costo = Number(raiz.dataset.costo);
  const total = Number(raiz.dataset.total);
  let premios = [];
  try {
    premios = JSON.parse(raiz.dataset.premios || '[]');
  } catch {
    premios = [];
  }
  let probabilidades = [];
  try {
    probabilidades = JSON.parse(raiz.dataset.probabilidades || '[]').map(Number);
  } catch {
    probabilidades = [];
  }
  if (probabilidades.length !== total || probabilidades.some((p) => !Number.isFinite(p) || p < 0)) {
    probabilidades = Array(total).fill(1);
  }
  let probabilidadTotal = probabilidades.reduce((suma, p) => suma + p, 0);
  if (probabilidadTotal <= 0 && total > 0) {
    probabilidades = Array(total).fill(1);
    probabilidadTotal = total;
  }
  const DURACION = 4000; // debe coincidir con la transición de #rouletteRotor en auth.css

  let saldo = Number(raiz.dataset.saldo);
  let rotacion = 0;
  let girando = false;

  const formato = (n) => n.toLocaleString('es-CO');
  const svgNS = 'http://www.w3.org/2000/svg';

  function dibujarRuleta() {
    if (!disco || !premios.length) return;
    disco.replaceChildren();
    const cx = 180;
    const cy = 180;
    const radio = 166;
    let angulo = -90;
    const punto = (grados, distancia) => {
      const radianes = grados * Math.PI / 180;
      return [cx + Math.cos(radianes) * distancia, cy + Math.sin(radianes) * distancia];
    };
    premios.forEach((premio, indice) => {
      const barrido = probabilidades[indice] / probabilidadTotal * 360;
      const fin = angulo + barrido;
      const inicioXY = punto(angulo, radio);
      const finXY = punto(fin, radio);
      const color = /^#[0-9a-f]{6}$/i.test(String(premio.color_ruleta)) ? premio.color_ruleta : '#7661A8';
      const sector = document.createElementNS(svgNS, 'path');
      sector.setAttribute('d', `M ${cx} ${cy} L ${inicioXY[0]} ${inicioXY[1]} A ${radio} ${radio} 0 ${barrido > 180 ? 1 : 0} 1 ${finXY[0]} ${finXY[1]} Z`);
      sector.setAttribute('fill', color);
      sector.setAttribute('class', 'roulette-sector');
      disco.append(sector);

      const medio = angulo + barrido / 2;
      const [x, y] = punto(medio, 105);
      let giroTexto = medio;
      const normalizado = ((giroTexto % 360) + 360) % 360;
      if (normalizado > 90 && normalizado < 270) giroTexto += 180;
      const etiqueta = document.createElementNS(svgNS, 'text');
      etiqueta.setAttribute('x', x);
      etiqueta.setAttribute('y', y);
      etiqueta.setAttribute('transform', `rotate(${giroTexto} ${x} ${y})`);
      etiqueta.setAttribute('class', 'roulette-sector-label');
      etiqueta.setAttribute('font-size', String(String(premio.nombre).length > 23 ? 6 : (String(premio.nombre).length > 16 ? 7 : 8)));
      etiqueta.setAttribute('text-anchor', 'middle');
      etiqueta.setAttribute('dominant-baseline', 'middle');
      etiqueta.textContent = premio.nombre;
      disco.append(etiqueta);
      angulo = fin;
    });
  }

  dibujarRuleta();

  // Visitantes y vendedores ven la rueda dibujada, pero solo clientes tienen controles para girar.
  if (!boton || !saldoEl || !resultado) return;

  function mostrar(texto, clase) {
    resultado.textContent = texto;
    resultado.className = 'roulette-result' + (clase ? ' ' + clase : '');
  }

  function actualizar() {
    saldoEl.textContent = formato(saldo);
    boton.disabled = girando || saldo < costo;
  }

  function actualizarContadorCodigos() {
    if (codesCount && codesList) codesCount.textContent = String(codesList.querySelectorAll('[data-claim-code]').length);
  }

  function agregarCodigoDisponible(datos) {
    const { premio, canje } = datos;
    if (!codesList || !canje.codigo || [...codesList.querySelectorAll('[data-claim-code]')].some((card) => card.dataset.claimCode === canje.codigo)) return;
    document.querySelector('#rouletteCodesEmpty')?.remove();
    const card = document.createElement('article');
    card.className = 'roulette-code-card';
    card.dataset.claimCode = canje.codigo;
    const title = document.createElement('strong');
    title.textContent = premio.nombre;
    const description = document.createElement('small');
    description.textContent = premio.descripcion + (canje.vence ? ' · Vence ' + canje.vence : '');
    const details = document.createElement('div');
    details.append(title, description);
    const codeRow = document.createElement('div');
    codeRow.className = 'roulette-code-value';
    const code = document.createElement('code');
    code.textContent = canje.codigo;
    const copy = document.createElement('button');
    copy.type = 'button';
    copy.className = 'roulette-code-copy';
    copy.dataset.copyCode = canje.codigo;
    copy.textContent = 'Copiar';
    codeRow.append(code, copy);
    card.append(details, codeRow);
    if (premio.tipo === 'descuento') {
      const use = document.createElement('button');
      use.type = 'button';
      use.className = 'roulette-code-use';
      use.dataset.useCode = canje.codigo;
      use.textContent = 'Usar en próxima compra';
      card.append(use);
    }
    codesList.prepend(card);
    actualizarContadorCodigos();
  }

  codesToggle?.addEventListener('click', () => {
    const opening = accountDetails?.hidden ?? true;
    if (accountDetails) accountDetails.hidden = !opening;
    codesToggle.setAttribute('aria-expanded', String(opening));
  });

  codesList?.addEventListener('click', async (event) => {
    const target = event.target;
    if (!(target instanceof HTMLButtonElement)) return;
    if (target.dataset.copyCode) {
      try {
        await navigator.clipboard.writeText(target.dataset.copyCode);
        target.textContent = 'Copiado';
        setTimeout(() => { target.textContent = 'Copiar'; }, 1400);
      } catch {
        mostrar('No se pudo copiar automáticamente. Selecciona y copia el código.', 'is-error');
      }
    } else if (target.dataset.useCode && couponInput && couponForm) {
      couponInput.value = target.dataset.useCode;
      couponForm.requestSubmit();
      couponForm.scrollIntoView({behavior: 'smooth', block: 'center'});
    }
  });

  if (resetButton) {
    resetButton.addEventListener('click', async () => {
      resetButton.disabled = true;
      try {
        const response = await fetch('ruleta_restablecer_demo.php', {
          method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json'},
          body: new URLSearchParams({csrf}),
        });
        const datos = await response.json();
        if (!response.ok || !datos.ok) throw new Error(datos.error || 'No se pudo restablecer el saldo.');
        saldo = Number(datos.balance);
        actualizar();
        mostrar(datos.message, 'is-win');
      } catch (error) {
        mostrar(error.message || 'No se pudo restablecer el saldo.', 'is-error');
      } finally {
        resetButton.disabled = false;
      }
    });
  }

  if (couponForm) {
    couponForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const codigo = couponInput?.value.trim() || '';
      if (!codigo) {
        if (couponMessage) couponMessage.textContent = 'Escribe el código que ganaste en la ruleta.';
        return;
      }
      const submit = couponForm.querySelector('button[type="submit"]');
      if (submit) submit.disabled = true;
      if (couponMessage) couponMessage.textContent = 'Validando código…';
      try {
        const response = await fetch('ruleta_canjear.php', {
          method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json'},
          body: new URLSearchParams({csrf, codigo_canje: codigo}),
        });
        const datos = await response.json();
        if (!response.ok || !datos.ok) throw new Error(datos.error || 'No se pudo validar el código.');
        if (couponMessage) couponMessage.textContent = `${datos.message} Premio: ${datos.name} (${datos.discount} %).`;
        if (couponInput) couponInput.value = '';
      } catch (error) {
        if (couponMessage) couponMessage.textContent = error.message || 'No se pudo validar el código.';
      } finally {
        if (submit) submit.disabled = false;
      }
    });
  }

  const ESTADOS = { disponible: 'Disponible', canjeado: 'Canjeado', vencido: 'Vencido' };

  // Texto del resultado según el tipo de premio.
  function textoPremio(datos) {
    const { premio, canje } = datos;
    if (premio.tipo === 'puntos' && canje.puntos > 0) {
      return '¡Ganaste ' + premio.nombre + '! Se sumaron ' + formato(canje.puntos) + ' puntos a tu saldo.';
    }
    if (canje.codigo) {
      return '¡Te salió: ' + premio.nombre + '! Tu código es ' + canje.codigo + (canje.vence ? ' (vence el ' + canje.vence + ').' : '.');
    }
    return '¡Te salió: ' + premio.nombre + '!';
  }

  // Agrega el premio recién ganado a la tabla "Mis premios" sin recargar la página.
  function agregarFila(datos) {
    if (!tablaPremios) return;
    const { premio, canje } = datos;
    const fila = document.createElement('tr');
    [premio.nombre, canje.fecha, canje.codigo || '—', ESTADOS[canje.estado] || canje.estado, canje.vence || '—']
      .forEach((texto, i) => {
        const celda = document.createElement('td');
        if (i === 2) celda.className = 'prize-code';
        celda.textContent = texto;
        fila.appendChild(celda);
      });
    tablaPremios.insertBefore(fila, tablaPremios.firstChild);
    if (sinPremios) sinPremios.hidden = true;
  }

  // Agrega los movimientos de puntos del giro (el costo y, si hubo, el premio) al historial.
  function agregarMovimientos(datos) {
    if (!tablaHistorial || !Array.isArray(datos.movimientos)) return;
    // La lista llega con el más reciente primero; se inserta en orden inverso para respetarlo.
    [...datos.movimientos].reverse().forEach((mov) => {
      const fila = document.createElement('tr');
      const tipo = mov.cambio < 0 ? 'Giro de ruleta' : 'Premio';
      const signo = mov.cambio > 0 ? '+' : '−';
      [datos.canje.fecha, tipo, mov.detalle, signo + formato(Math.abs(mov.cambio))].forEach((texto, i) => {
        const celda = document.createElement('td');
        if (i === 3) celda.className = 'points-change ' + (mov.cambio > 0 ? 'is-plus' : 'is-minus');
        celda.textContent = texto;
        fila.appendChild(celda);
      });
      tablaHistorial.insertBefore(fila, tablaHistorial.firstChild);
    });
    if (envoltorioHistorial) envoltorioHistorial.hidden = false;
    if (sinHistorial) sinHistorial.hidden = true;
  }

  // Calcula cuánto debe quedar girada la rueda para que el premio `indice` quede bajo la flecha
  // (arriba). Las porciones se numeran en sentido horario desde arriba, igual que conic-gradient.
  function angulosPara(indice, rotacionActual) {
    const inicio = probabilidades.slice(0, indice).reduce((suma, p) => suma + p, 0) / probabilidadTotal * 360;
    const paso = probabilidades[indice] / probabilidadTotal * 360;
    const desvio = (Math.random() - 0.5) * paso * 0.7; // cae dentro de la porción, sin pisar los bordes
    const centro = inicio + paso / 2 + desvio;
    const base = Math.ceil(rotacionActual / 360) * 360;
    return base + 360 * 5 + ((((360 - centro) % 360) + 360) % 360); // 5 vueltas completas + ajuste
  }

  async function girar() {
    if (girando) return;
    girando = true;
    actualizar();
    mostrar('Girando…');

    let datos;
    try {
      const respuesta = await fetch('girar.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
        body: new URLSearchParams({ csrf }),
      });
      datos = await respuesta.json();
    } catch (error) {
      girando = false;
      actualizar();
      mostrar('No pudimos conectar con la tienda. Inténtalo de nuevo.', 'is-error');
      return;
    }

    if (!datos.ok) {
      girando = false;
      actualizar();
      mostrar(datos.error || 'No pudimos girar la ruleta.', 'is-error');
      return;
    }

    rotacion = angulosPara(datos.indice, rotacion);
    disco.style.transform = 'rotate(' + rotacion + 'deg)';

    // El saldo y el premio se muestran cuando la rueda se detiene, no antes.
    setTimeout(() => {
      saldo = datos.saldo;
      girando = false;
      actualizar();
      mostrar(textoPremio(datos), 'is-win');
      agregarFila(datos);
      agregarCodigoDisponible(datos);
      agregarMovimientos(datos);
    }, DURACION + 100);
  }

  boton.addEventListener('click', girar);
  actualizar();
  if (saldo < costo) {
    mostrar('Necesitas al menos ' + costo + ' puntos para girar. Los ganas con tus compras.');
  }
})();
