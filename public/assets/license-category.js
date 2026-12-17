(() => {
  const type = document.querySelector('#producto_tipo, #tipo_producto');
  const wrap = document.querySelector('[data-license-category-wrap]');
  const select = document.querySelector('[data-license-category-select]');
  if (!type || !wrap || !select) return;
  const sync = () => {
    const isLicense = type.value === 'licencia_digital';
    wrap.hidden = !isLicense;
    select.required = isLicense;
    select.disabled = !isLicense;
  };
  type.addEventListener('change', sync);
  sync();
})();
