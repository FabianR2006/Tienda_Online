(() => {
  const key='pixelLootTheme';
  const apply = light => {
    document.documentElement.dataset.theme = light ? 'light' : 'dark';
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', light ? '#ECE8F0' : '#171421');
    document.querySelectorAll('[data-theme-toggle]').forEach(button => {
      button.textContent = light ? '☾ Tema oscuro' : '☼ Tema claro';
      button.setAttribute('aria-pressed', String(light));
    });
  };
  apply(localStorage.getItem(key)==='light');
  document.addEventListener('click', event => {
    const button=event.target.closest('[data-theme-toggle]'); if (!button) return;
    const light=document.documentElement.dataset.theme!=='light';
    localStorage.setItem(key, light?'light':'dark'); apply(light);
  });
})();
