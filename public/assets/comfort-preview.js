document.addEventListener('DOMContentLoaded', () => {
  const rows = [...document.querySelectorAll('.comfort-order-row')];
  const search = document.getElementById('comfort-search');
  const filters = [...document.querySelectorAll('[data-filter]')];
  let category = 'all';
  let readingSize = 18;
  let lastOpener = null;
  const result = document.getElementById('comfort-result-count');

  function updateOrders() {
    const term = search.value.trim().toLocaleLowerCase('id');
    let visible = 0;
    rows.forEach(row => {
      const matching = (category === 'all' || row.dataset.category === category)
        && `${row.dataset.name} ${row.dataset.orderId}`.toLocaleLowerCase('id').includes(term);
      row.hidden = !matching;
      if (matching) visible++;
    });
    document.getElementById('comfort-empty').hidden = visible !== 0;
    result.textContent = `Menampilkan ${visible} dari ${rows.length} pesanan`;
    filters.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.filter === category)));
  }
  filters.forEach(button => button.addEventListener('click', () => {
    category = button.dataset.filter;
    updateOrders();
  }));
  search.addEventListener('input', updateOrders);
  document.querySelectorAll('[data-reset-search]').forEach(button => button.addEventListener('click', () => {
    category = 'all';
    search.value = '';
    updateOrders();
  }));

  function resizeText(amount) {
    readingSize = Math.min(22, Math.max(18, readingSize + amount));
    document.documentElement.style.setProperty('--reading-size', `${readingSize}px`);
    document.getElementById('comfort-text-size').textContent = `${readingSize} px`;
    document.getElementById('comfort-text-smaller').disabled = readingSize === 18;
    document.getElementById('comfort-text-larger').disabled = readingSize === 22;
  }
  document.getElementById('comfort-text-smaller').addEventListener('click', () => resizeText(-2));
  document.getElementById('comfort-text-larger').addEventListener('click', () => resizeText(2));
  resizeText(0);

  function openDialog(dialog, opener) {
    lastOpener = opener;
    dialog.showModal();
  }
  document.querySelectorAll('[data-open-order]').forEach(button => button.addEventListener('click', () => {
    const row = rows.find(item => item.dataset.orderId === button.dataset.openOrder);
    const values = {id: row.dataset.orderId, name: row.dataset.name, quantity: `${row.dataset.kind} · ${row.dataset.quantity} pcs`,
      payment: row.dataset.payment, status: row.dataset.status};
    document.querySelectorAll('[data-detail]').forEach(field => { field.textContent = values[field.dataset.detail]; });
    document.getElementById('comfort-detail-title').textContent = row.dataset.name;
    openDialog(document.getElementById('comfort-detail'), button);
  }));
  document.querySelector('[data-open-create]').addEventListener('click', event => openDialog(document.getElementById('comfort-create'), event.currentTarget));
  document.querySelectorAll('[data-close-dialog]').forEach(button => button.addEventListener('click', () => button.closest('dialog').close()));
  document.querySelectorAll('dialog').forEach(dialog => dialog.addEventListener('close', () => lastOpener?.focus()));
  document.getElementById('comfort-example-form').addEventListener('submit', event => {
    event.preventDefault();
    const form = event.currentTarget;
    const output = document.getElementById('comfort-form-result');
    output.textContent = `${form.elements.customer.value.trim()} · ${form.elements.type.value} · ${form.elements.quantity.value} pcs. Ini ringkasan contoh; transaksi tidak disimpan.`;
    output.hidden = false;
  });
  const menuButton = document.querySelector('.comfort-mobile-menu');
  menuButton.addEventListener('click', () => {
    const opened = document.querySelector('.comfort-sidebar').classList.toggle('is-open');
    menuButton.setAttribute('aria-expanded', String(opened));
  });
});
