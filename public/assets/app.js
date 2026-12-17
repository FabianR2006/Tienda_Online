(() => {
  const products = window.PRODUCTS || [];
  const grid = document.querySelector('#productGrid');
  const guestMode = document.body.dataset.guestMode === '1';
  const cart = JSON.parse(localStorage.getItem('pixelLootCart') || '{}');
  let cartCoupon = window.PIXEL_LOOT_COUPON || null;
  let activeFilter = 'Todos';
  let activeLicenseFilter = 'Todos';
  const licenseSubfilters = document.querySelector('#licenseSubfilters');
  let offersOnly = false;
  let searchTerm = '';
  // ----- Paginación del catálogo -----
  const PAGE_SIZE = Math.max(1, Number(grid.dataset.pageSize) || 8);
  const pagination = document.querySelector('#catalogPagination');
  let currentPage = 1;
  let lastView = ''; // filtros con los que se dibujó la última vez; si cambian, se vuelve a la página 1
  const money = value => '$' + Number(value).toLocaleString('es-CO');
  const escapeHTML = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
  const categoryLabel = product => product.category === 'Licencias'
    ? ({juegos:'Licencias de juegos', aplicaciones:'Licencias de aplicaciones', ia:'Licencias de inteligencia artificial', ofimatica:'Licencias de ofimática'}[product.licenseCategory] || 'Licencias digitales')
    : product.category;
  const productVisual = product => product.image
    ? `<img class="product-photo" src="${escapeHTML(product.image)}" alt=""><span class="product-emoji" hidden>${escapeHTML(product.icon)}</span>`
    : `<span class="product-emoji">${escapeHTML(product.icon)}</span>`;
  const activateImageFallbacks = root => root.querySelectorAll('img.product-photo').forEach(image => image.addEventListener('error', () => {
    image.hidden = true;
    if (image.nextElementSibling) image.nextElementSibling.hidden = false;
  }, {once: true}));
  const normalizeText = value => String(value).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
  const save = () => localStorage.setItem('pixelLootCart', JSON.stringify(cart));
  const visibleProducts = () => {
    const normalizedSearch = normalizeText(searchTerm.trim());
    let list = products.filter(p => {
      const matchesCategory = activeFilter === 'Todos' || p.category === activeFilter;
      const matchesLicense = activeFilter !== 'Licencias' || activeLicenseFilter === 'Todos' || p.licenseCategory === activeLicenseFilter;
      const matchesOffer = !offersOnly || p.discount > 0;
      const licenseLabel = ({juegos:'Licencias de juegos',aplicaciones:'Licencias de aplicaciones',ia:'Licencias de inteligencia artificial',ofimatica:'Licencias de ofimática'})[p.licenseCategory] || '';
      const matchesSearch = !normalizedSearch || normalizeText(`${p.name} ${p.category} ${licenseLabel}`).includes(normalizedSearch);
      return matchesCategory && matchesLicense && matchesOffer && matchesSearch;
    });
    const sort = document.querySelector('#sortSelect').value;
    if (sort === 'price-low') list.sort((a,b) => a.price - b.price);
    if (sort === 'price-high') list.sort((a,b) => b.price - a.price);
    return list;
  };
  // Números de página a mostrar: siempre la primera, la última y las cercanas a la actual ('…' en los huecos).
  const pageNumbers = (current, total) => {
    const pages = [...new Set([1, total, current - 1, current, current + 1])].filter(n => n >= 1 && n <= total).sort((a, b) => a - b);
    const out = [];
    pages.forEach((n, i) => { if (i && n - pages[i - 1] > 1) out.push('…'); out.push(n); });
    return out;
  };
  const renderPagination = (totalPages, totalItems, from, shown) => {
    if (!pagination) return;
    if (totalPages <= 1) { pagination.hidden = true; pagination.replaceChildren(); return; }
    const button = (label, page, extra = {}) => `<li><button type="button" class="pagination-button" data-page="${page}"${extra.current ? ' aria-current="page"' : ''}${extra.disabled ? ' disabled' : ''}${extra.aria ? ` aria-label="${extra.aria}"` : ''}>${label}</button></li>`;
    const numbers = pageNumbers(currentPage, totalPages).map(n => n === '…'
      ? '<li class="pagination-gap" aria-hidden="true">…</li>'
      : button(n, n, { current: n === currentPage, aria: `Ir a la página ${n}` })).join('');
    pagination.innerHTML = `<p class="pagination-info" role="status">Mostrando ${from + 1}–${from + shown} de ${totalItems} productos</p><ul class="pagination-list">${button('‹ Anterior', currentPage - 1, { disabled: currentPage === 1, aria: 'Página anterior' })}${numbers}${button('Siguiente ›', currentPage + 1, { disabled: currentPage === totalPages, aria: 'Página siguiente' })}</ul>`;
    pagination.hidden = false;
  };
  const renderProducts = () => {
    if (licenseSubfilters) licenseSubfilters.hidden = activeFilter !== 'Licencias';
    const matches = visibleProducts();
    // Un filtro, búsqueda u orden distinto vuelve a la primera página.
    const view = [activeFilter, activeLicenseFilter, offersOnly, searchTerm.trim(), document.querySelector('#sortSelect').value].join('|');
    if (view !== lastView) { currentPage = 1; lastView = view; }
    if (!matches.length) {
      renderPagination(0, 0, 0, 0);
      grid.replaceChildren();
      const empty = document.createElement('p');
      empty.className = 'catalog-empty';
      empty.textContent = searchTerm.trim() ? `No encontramos productos que coincidan con “${searchTerm.trim()}”.` : 'No hay productos disponibles en esta selección.';
      grid.append(empty);
      return;
    }
    const totalPages = Math.ceil(matches.length / PAGE_SIZE);
    currentPage = Math.min(Math.max(1, currentPage), totalPages);
    const from = (currentPage - 1) * PAGE_SIZE;
    const pageItems = matches.slice(from, from + PAGE_SIZE);
    renderPagination(totalPages, matches.length, from, pageItems.length);
    grid.innerHTML = pageItems.map(p => `<article class="product-card" data-product-card="${p.id}" tabindex="0" aria-label="Ver detalle de ${escapeHTML(p.name)}"><div class="product-visual ${escapeHTML(p.tone)}"><span class="product-tag">${escapeHTML(p.tag)}</span>${p.discount ? `<span class="product-discount">-${Number(p.discount)}%</span>` : ''}${productVisual(p)}</div><div class="product-content"><div class="product-category">${escapeHTML(categoryLabel(p))} · ${escapeHTML(p.type)}</div><h3 class="product-title">${escapeHTML(p.name)}</h3><div class="product-rating">★ ${escapeHTML(p.rating)} <span>(${Number(p.ratingCount || 0)} opiniones verificadas)</span></div>${p.lowStock ? `<div class="stock-low">${Number(p.stock) === 1 ? '¡Última unidad!' : `¡Quedan solo ${Number(p.stock)}!`}</div>` : ''}<div class="product-bottom"><div class="price"><strong>${money(p.price)}</strong>${p.old ? `<del>${money(p.old)}</del>` : ''}</div>${guestMode ? '' : `<button class="add-button" data-add="${p.id}" aria-label="Agregar ${escapeHTML(p.name)} al carrito">+</button>`}</div><button class="detail-link" data-open-product="${p.id}">Ver detalle <span>→</span></button></div></article>`).join('');
    activateImageFallbacks(grid);
  };
  const countCart = () => Object.values(cart).reduce((sum, qty) => sum + qty, 0);
  const cartPrice = product => {
    if (!cartCoupon || cartCoupon.type !== 'descuento') return Number(product.price);
    const original = Number(product.old) || Number(product.price);
    const combinedDiscount = Math.min(50, Number(product.discount || 0) + Number(cartCoupon.discount || 0));
    return Math.round(original * (1 - combinedDiscount / 100) * 100) / 100;
  };
  const renderCart = () => {
    const count = countCart();
    document.querySelector('#cartCount').textContent = count;
    document.querySelector('#drawerCount').textContent = `(${count})`;
    const ids = Object.keys(cart).filter(id => cart[id] > 0);
    document.querySelector('#cartItems').innerHTML = ids.length ? ids.map(id => {
      const p = products.find(item => item.id === Number(id));
      const original = Number(p.old) || Number(p.price);
      const price = cartPrice(p);
      const discount = Math.min(50, Number(p.discount || 0) + Number(cartCoupon?.type === 'descuento' ? cartCoupon.discount || 0 : 0));
      return `<div class="cart-item"><div class="cart-thumb">${escapeHTML(p.icon)}</div><div><div class="cart-item-name">${escapeHTML(p.name)}</div><div class="cart-item-price">${price < original ? `<del>${money(original)}</del>` : ''}<strong>${money(price)}</strong>${price < original ? `<small>−${discount} % aplicado</small>` : ''}</div><div class="qty-control"><button data-qty="${id}" data-delta="-1" aria-label="Quitar uno">−</button><span>${cart[id]}</span><button data-qty="${id}" data-delta="1" aria-label="Agregar uno">+</button></div></div><button class="remove-item" data-remove="${id}" aria-label="Eliminar producto">✕</button></div>`;
    }).join('') : '<div class="empty-cart"><span>🛍️</span>Tu carrito está esperando<br>su primer upgrade.</div>';
    const subtotal = ids.reduce((sum, id) => {
      const product = products.find(p => p.id === Number(id));
      return sum + (Number(product.old) || Number(product.price)) * cart[id];
    }, 0);
    const total = ids.reduce((sum, id) => sum + cartPrice(products.find(p => p.id === Number(id))) * cart[id], 0);
    const discount = Math.max(0, subtotal - total);
    document.querySelector('#cartSubtotal').textContent = money(subtotal);
    document.querySelector('#cartTotal').textContent = money(total);
    document.querySelector('#cartDiscount').textContent = '−' + money(discount);
    document.querySelector('#cartDiscountRow').hidden = discount <= 0;
    const couponNotice = document.querySelector('#cartCouponNotice');
    couponNotice.hidden = !cartCoupon;
    if (cartCoupon) {
      document.querySelector('#cartCouponName').textContent = cartCoupon.name;
      document.querySelector('#cartCouponCode').textContent = cartCoupon.code;
      document.querySelector('#cartCouponBenefit').textContent = cartCoupon.type === 'envio_gratis'
        ? 'Envío gratis en pedidos con periféricos'
        : `${Number(cartCoupon.discount).toLocaleString('es-CO')} % adicional`;
    }
    document.querySelector('#cartShippingNote').textContent = cartCoupon?.type === 'envio_gratis'
      ? 'El cupón cubre el envío de pedidos con productos físicos.'
      : 'El envío se calcula al finalizar. Pago de demostración, sin cobros reales.';
  };
  window.addEventListener('pixelLoot:coupon-updated', event => {
    cartCoupon = event.detail || null;
    window.PIXEL_LOOT_COUPON = cartCoupon;
    renderCart();
  });
  const toast = message => { const el = document.querySelector('#toast'); el.textContent = message; el.classList.add('visible'); clearTimeout(toast.timer); toast.timer = setTimeout(() => el.classList.remove('visible'), 2200); };
  const modal = document.querySelector('#demoModal');
  const modalBackdrop = document.createElement('div'); modalBackdrop.className = 'modal-backdrop'; document.body.append(modalBackdrop);
  const productModal = document.querySelector('#productModal');
  // ----- Vistos recientemente -----
  // Guarda los IDs (el más reciente primero) en localStorage, sin repetidos y con tope.
  const RECENT_KEY = 'pixelLootRecent';
  const RECENT_MAX = 6;
  const recentSection = document.querySelector('#recientes');
  const recentList = document.querySelector('#recentList');
  const loadRecent = () => {
    try {
      const ids = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]');
      return Array.isArray(ids) ? ids.map(Number).filter(id => products.some(p => p.id === id)).slice(0, RECENT_MAX) : [];
    } catch (error) { return []; }
  };
  let recent = loadRecent();
  const saveRecent = () => localStorage.setItem(RECENT_KEY, JSON.stringify(recent));
  const renderRecent = () => {
    recentSection.hidden = recent.length === 0;
    recentList.innerHTML = recent.map(id => {
      const p = products.find(item => item.id === id);
      return `<button type="button" class="recent-card" data-open-product="${p.id}" aria-label="Ver de nuevo ${escapeHTML(p.name)}"><span class="product-visual ${escapeHTML(p.tone)}">${productVisual(p)}</span><span class="recent-info"><span class="product-category">${escapeHTML(p.category)}</span><span class="recent-name">${escapeHTML(p.name)}</span><span class="recent-price">${money(p.price)}</span></span></button>`;
    }).join('');
    activateImageFallbacks(recentList);
  };
  const addRecent = id => {
    recent = [id, ...recent.filter(item => item !== id)].slice(0, RECENT_MAX);
    saveRecent();
    renderRecent();
  };
  document.querySelector('#clearRecent').addEventListener('click', () => { recent = []; saveRecent(); renderRecent(); toast('Historial limpiado'); });
  let currentProductId = null;
  const openProduct = productId => {
    const product = products.find(item => item.id === Number(productId));
    if (!product) return;
    currentProductId = product.id;
    addRecent(product.id);
    document.querySelector('#detailVisual').className = `detail-visual ${product.tone}`;
    const detailIcon = document.querySelector('#detailIcon');
    const detailImage = document.querySelector('#detailImage');
    if (product.image) {
      detailImage.src = product.image;
      detailImage.alt = product.name;
      detailImage.hidden = false;
      detailIcon.hidden = true;
      detailImage.onerror = () => {
        detailImage.hidden = true;
        detailIcon.hidden = false;
        detailIcon.textContent = product.icon;
      };
    } else {
      detailImage.removeAttribute('src');
      detailImage.alt = '';
      detailImage.hidden = true;
      detailImage.onerror = null;
      detailIcon.hidden = false;
      detailIcon.textContent = product.icon;
    }
    document.querySelector('#detailTag').textContent = product.tag;
    document.querySelector('#detailCategory').textContent = `${categoryLabel(product)} · ${product.type}`;
    document.querySelector('#detailName').textContent = product.name;
    document.querySelector('#detailRating').textContent = product.rating;
    document.querySelector('#detailRatingCount').textContent = `(${Number(product.ratingCount || 0)} opiniones verificadas)`;
    const reviews = document.querySelector('#detailReviews');
    reviews.textContent = 'Cargando opiniones…';
    fetch(`opiniones.php?producto=${encodeURIComponent(product.id)}`).then(r => r.json()).then(data => {
      reviews.innerHTML = data.opiniones.length ? data.opiniones.map(o => `<article class="verified-review"><strong>${escapeHTML(o.nombres)} · ${'★'.repeat(Number(o.calificacion))}</strong><small>${escapeHTML(o.fecha)}</small><p>${escapeHTML(o.comentario)}</p></article>`).join('') : '<p>Aún no hay opiniones verificadas para este producto.</p>';
    }).catch(() => { reviews.textContent = 'No se pudieron cargar las opiniones.'; });
    document.querySelector('#detailDescription').textContent = product.description;
    document.querySelector('#detailAvailability').textContent = product.availability;
    document.querySelector('#detailPrice').innerHTML = `<strong>${money(product.price)}</strong>${product.old ? `<del>${money(product.old)}</del>` : ''}`;
    productModal.classList.add('open');
    modalBackdrop.classList.add('open');
  };
  // Punto de entrada compartido: las funciones de vistos recientemente pueden
  // conectarse aquí para registrar cada producto que el cliente consulta.
  window.openProduct = openProduct;
  const closeProduct = () => { productModal.classList.remove('open'); modalBackdrop.classList.remove('open'); currentProductId = null; };
  document.querySelector('#closeProduct').addEventListener('click', closeProduct);
  modalBackdrop.addEventListener('click', closeProduct);
  document.querySelector('#detailAdd')?.addEventListener('click', () => { if (!guestMode && currentProductId) { const id = String(currentProductId); cart[id] = (cart[id] || 0) + 1; save(); renderCart(); toast('Agregado a tu carrito ✦'); } });
  document.addEventListener('click', event => {
    const add = event.target.closest('[data-add]');
    if (add && !guestMode) { const id = add.dataset.add; cart[id] = (cart[id] || 0) + 1; save(); renderCart(); toast('Agregado a tu carrito ✦'); }
    const qty = event.target.closest('[data-qty]');
    if (qty) { const id = qty.dataset.qty; cart[id] = (cart[id] || 0) + Number(qty.dataset.delta); if (cart[id] <= 0) delete cart[id]; save(); renderCart(); }
    const remove = event.target.closest('[data-remove]');
    if (remove) { delete cart[remove.dataset.remove]; save(); renderCart(); }
    const licenseFilter = event.target.closest('[data-license-filter]');
    if (licenseFilter) { activeLicenseFilter = licenseFilter.dataset.licenseFilter; document.querySelectorAll('[data-license-filter]').forEach(chip => chip.classList.toggle('selected', chip === licenseFilter)); renderProducts(); }
    const filter = event.target.closest('[data-filter]');
    if (filter) { activeFilter = filter.dataset.filter; if (activeFilter !== 'Licencias') activeLicenseFilter = 'Todos'; document.querySelectorAll('[data-filter]').forEach(chip => chip.classList.toggle('selected', chip === filter)); document.querySelectorAll('[data-license-filter]').forEach(chip => chip.classList.toggle('selected', chip.dataset.licenseFilter === activeLicenseFilter)); renderProducts(); }
    const openDetail = event.target.closest('[data-open-product]');
    if (openDetail) openProduct(openDetail.dataset.openProduct);
    const productCard = event.target.closest('[data-product-card]');
    if (productCard && !event.target.closest('button')) openProduct(productCard.dataset.productCard);
  });
  grid.addEventListener('keydown', event => {
    if ((event.key === 'Enter' || event.key === ' ') && event.target.matches('[data-product-card]')) {
      event.preventDefault();
      openProduct(event.target.dataset.productCard);
    }
  });
  if (pagination) {
    pagination.addEventListener('click', event => {
      const target = event.target.closest('[data-page]');
      if (!target || target.disabled) return;
      currentPage = Number(target.dataset.page);
      renderProducts();
      document.querySelector('.catalog-toolbar').scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }
  document.querySelector('#sortSelect').addEventListener('change', renderProducts);
  document.querySelector('#productSearch').addEventListener('input', event => { searchTerm = event.target.value; renderProducts(); });
  const drawer = document.querySelector('#cartDrawer'), overlay = document.querySelector('#overlay');
  const closeDrawer = () => { drawer.classList.remove('open'); overlay.classList.remove('open'); };
  document.querySelector('#openCart')?.addEventListener('click', () => { if (guestMode) return; drawer.classList.add('open'); overlay.classList.add('open'); });
  document.querySelector('#closeCart')?.addEventListener('click', closeDrawer); overlay?.addEventListener('click', closeDrawer);
  const openModal = title => { document.querySelector('#modalTitle').textContent = title; modal.classList.add('open'); modalBackdrop.classList.add('open'); };
  const closeModal = () => { modal.classList.remove('open'); if (!productModal.classList.contains('open')) modalBackdrop.classList.remove('open'); };
  document.querySelector('#closeModal').addEventListener('click', closeModal); document.querySelector('#modalOk').addEventListener('click', closeModal); modalBackdrop.addEventListener('click', closeModal);
  document.querySelector('#checkoutButton')?.addEventListener('click', () => { if (guestMode) return; if (!countCart()) { toast('Agrega al menos un producto para continuar'); return; } window.location.href = 'checkout.php'; });
  document.querySelector('.search-toggle').addEventListener('click', () => openModal('La búsqueda de productos está pendiente'));
  document.querySelectorAll('.main-nav a').forEach(link => link.addEventListener('click', event => { const view = link.dataset.view; if (view === 'ofertas') { event.preventDefault(); offersOnly = true; activeFilter = 'Todos'; activeLicenseFilter = 'Todos'; document.querySelectorAll('[data-filter]').forEach(chip => chip.classList.toggle('selected', chip.dataset.filter === 'Todos')); document.querySelectorAll('[data-license-filter]').forEach(chip => chip.classList.toggle('selected', chip.dataset.licenseFilter === 'Todos')); document.querySelector('#catalogTitle').innerHTML = 'Ofertas <span>para tu setup</span>'; renderProducts(); document.querySelector('#catalogo').scrollIntoView({behavior:'smooth'}); } else if (view === 'inicio') { offersOnly = false; document.querySelector('#catalogTitle').innerHTML = 'Lo más <span>vendido</span>'; renderProducts(); } document.querySelector('.main-nav').classList.remove('mobile-open'); }));
  document.querySelector('#viewAll').addEventListener('click', () => { offersOnly = false; activeFilter = 'Todos'; activeLicenseFilter = 'Todos'; document.querySelector('#catalogTitle').innerHTML = 'Lo más <span>vendido</span>'; document.querySelectorAll('[data-filter]').forEach(chip => chip.classList.toggle('selected', chip.dataset.filter === 'Todos')); document.querySelectorAll('[data-license-filter]').forEach(chip => chip.classList.toggle('selected', chip.dataset.licenseFilter === 'Todos')); renderProducts(); });
  document.querySelector('#menuToggle').addEventListener('click', () => document.querySelector('.main-nav').classList.toggle('mobile-open'));
  renderProducts(); renderCart(); renderRecent();
})();
