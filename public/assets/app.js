(() => {
  const products = window.PRODUCTS || [];
  const grid = document.querySelector('#productGrid');
  const cart = JSON.parse(localStorage.getItem('pixelLootCart') || '{}');
  let cartCoupon = window.PIXEL_LOOT_COUPON || null;
  let activeFilter = 'Todos';
  let offersOnly = false;
  let searchTerm = '';
  const money = value => '$' + Number(value).toLocaleString('es-CO');
  const escapeHTML = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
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
      const matchesOffer = !offersOnly || p.discount > 0;
      const matchesSearch = !normalizedSearch || normalizeText(`${p.name} ${p.category}`).includes(normalizedSearch);
      return matchesCategory && matchesOffer && matchesSearch;
    });
    const sort = document.querySelector('#sortSelect').value;
    if (sort === 'price-low') list.sort((a,b) => a.price - b.price);
    if (sort === 'price-high') list.sort((a,b) => b.price - a.price);
    return list;
  };
  const renderProducts = () => {
    const matches = visibleProducts();
    if (!matches.length) {
      grid.replaceChildren();
      const empty = document.createElement('p');
      empty.className = 'catalog-empty';
      empty.textContent = searchTerm.trim() ? `No encontramos productos que coincidan con “${searchTerm.trim()}”.` : 'No hay productos disponibles en esta selección.';
      grid.append(empty);
      return;
    }
    grid.innerHTML = matches.map(p => `<article class="product-card" data-product-card="${p.id}" tabindex="0" aria-label="Ver detalle de ${escapeHTML(p.name)}"><div class="product-visual ${escapeHTML(p.tone)}"><span class="product-tag">${escapeHTML(p.tag)}</span>${p.discount ? `<span class="product-discount">-${Number(p.discount)}%</span>` : ''}${productVisual(p)}</div><div class="product-content"><div class="product-category">${escapeHTML(p.category)} · ${escapeHTML(p.type)}</div><h3 class="product-title">${escapeHTML(p.name)}</h3><div class="product-rating">★ ${escapeHTML(p.rating)} <span>(128 opiniones)</span></div><div class="product-bottom"><div class="price"><strong>${money(p.price)}</strong>${p.old ? `<del>${money(p.old)}</del>` : ''}</div><button class="add-button" data-add="${p.id}" aria-label="Agregar ${escapeHTML(p.name)} al carrito">+</button></div><button class="detail-link" data-open-product="${p.id}">Ver detalle <span>→</span></button></div></article>`).join('');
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
    document.querySelector('#detailCategory').textContent = `${product.category} · ${product.type}`;
    document.querySelector('#detailName').textContent = product.name;
    document.querySelector('#detailRating').textContent = product.rating;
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
  document.querySelector('#detailAdd').addEventListener('click', () => { if (currentProductId) { const id = String(currentProductId); cart[id] = (cart[id] || 0) + 1; save(); renderCart(); toast('Agregado a tu carrito ✦'); } });
  document.addEventListener('click', event => {
    const add = event.target.closest('[data-add]');
    if (add) { const id = add.dataset.add; cart[id] = (cart[id] || 0) + 1; save(); renderCart(); toast('Agregado a tu carrito ✦'); }
    const qty = event.target.closest('[data-qty]');
    if (qty) { const id = qty.dataset.qty; cart[id] = (cart[id] || 0) + Number(qty.dataset.delta); if (cart[id] <= 0) delete cart[id]; save(); renderCart(); }
    const remove = event.target.closest('[data-remove]');
    if (remove) { delete cart[remove.dataset.remove]; save(); renderCart(); }
    const filter = event.target.closest('[data-filter]');
    if (filter) { activeFilter = filter.dataset.filter; document.querySelectorAll('.filter-chip').forEach(chip => chip.classList.toggle('selected', chip === filter)); renderProducts(); }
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
  document.querySelector('#sortSelect').addEventListener('change', renderProducts);
  document.querySelector('#productSearch').addEventListener('input', event => { searchTerm = event.target.value; renderProducts(); });
  const drawer = document.querySelector('#cartDrawer'), overlay = document.querySelector('#overlay');
  const closeDrawer = () => { drawer.classList.remove('open'); overlay.classList.remove('open'); };
  document.querySelector('#openCart').addEventListener('click', () => { drawer.classList.add('open'); overlay.classList.add('open'); });
  document.querySelector('#closeCart').addEventListener('click', closeDrawer); overlay.addEventListener('click', closeDrawer);
  const openModal = title => { document.querySelector('#modalTitle').textContent = title; modal.classList.add('open'); modalBackdrop.classList.add('open'); };
  const closeModal = () => { modal.classList.remove('open'); if (!productModal.classList.contains('open')) modalBackdrop.classList.remove('open'); };
  document.querySelector('#closeModal').addEventListener('click', closeModal); document.querySelector('#modalOk').addEventListener('click', closeModal); modalBackdrop.addEventListener('click', closeModal);
  document.querySelector('#checkoutButton').addEventListener('click', () => { if (!countCart()) { toast('Agrega al menos un producto para continuar'); return; } window.location.href = 'checkout.php'; });
  document.querySelector('.search-toggle').addEventListener('click', () => openModal('La búsqueda de productos está pendiente'));
  document.querySelectorAll('.main-nav a').forEach(link => link.addEventListener('click', event => { const view = link.dataset.view; if (view === 'ofertas') { event.preventDefault(); offersOnly = true; activeFilter = 'Todos'; document.querySelectorAll('.filter-chip').forEach(chip => chip.classList.toggle('selected', chip.dataset.filter === 'Todos')); document.querySelector('#catalogTitle').innerHTML = 'Ofertas <span>para tu setup</span>'; renderProducts(); document.querySelector('#catalogo').scrollIntoView({behavior:'smooth'}); } else if (view === 'inicio') { offersOnly = false; document.querySelector('#catalogTitle').innerHTML = 'Lo más <span>vendido</span>'; renderProducts(); } document.querySelector('.main-nav').classList.remove('mobile-open'); }));
  document.querySelector('#viewAll').addEventListener('click', () => { offersOnly = false; activeFilter = 'Todos'; document.querySelector('#catalogTitle').innerHTML = 'Lo más <span>vendido</span>'; document.querySelectorAll('.filter-chip').forEach(chip => chip.classList.toggle('selected', chip.dataset.filter === 'Todos')); renderProducts(); });
  document.querySelector('#menuToggle').addEventListener('click', () => document.querySelector('.main-nav').classList.toggle('mobile-open'));
  renderProducts(); renderCart(); renderRecent();
})();
