(() => {
  const selectors = Array.from(document.querySelectorAll('[data-portal-select]'));
  const cards = Array.from(document.querySelectorAll('[data-portal-card]'));
  if (!selectors.length || !cards.length) return;

  const selectPortal = (role) => {
    selectors.forEach((button) => {
      const selected = button.dataset.portalSelect === role;
      button.classList.toggle('is-selected', selected);
      button.setAttribute('aria-pressed', String(selected));
    });

    cards.forEach((card) => {
      card.classList.toggle('is-selected', card.dataset.portalCard === role);
    });
  };

  selectors.forEach((button) => {
    button.addEventListener('click', () => selectPortal(button.dataset.portalSelect));
  });
})();
