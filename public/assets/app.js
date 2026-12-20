document.addEventListener('DOMContentLoaded', () => {
  const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
  const sidebar = document.getElementById('workspace-sidebar');
  function setSidebarOpen(open) {
    document.body.classList.toggle('sidebar-open', open);
    sidebarToggle?.setAttribute('aria-expanded', String(open));
    if (open) {
      const link = sidebar?.querySelector('.nav-link.active') ?? sidebar?.querySelector('.nav-link');
      link?.focus({ preventScroll: true });
    } else {
      sidebarToggle?.focus({ preventScroll: true });
    }
  }
  sidebarToggle?.addEventListener('click', () => setSidebarOpen(!document.body.classList.contains('sidebar-open')));
  document.querySelectorAll('[data-sidebar-close]').forEach(el => el.addEventListener('click', () => setSidebarOpen(false)));
  document.querySelectorAll('[data-dismiss]').forEach(el => el.addEventListener('click', () => el.closest('.alert')?.remove()));
  document.addEventListener('keydown', e => {
    if (e.key === '/' && !e.ctrlKey && !e.metaKey && !e.altKey && !document.activeElement?.closest('input, select, textarea, [contenteditable]')) {
      const search = document.querySelector('[data-workspace-search]');
      const shortcut = search?.getClientRects().length ? search : document.querySelector('[data-mobile-search]');
      if (shortcut?.getClientRects().length) {
        e.preventDefault();
        shortcut.focus();
      }
    }
    if (e.key === 'Escape' && document.body.classList.contains('sidebar-open')) setSidebarOpen(false);
  });
  document.getElementById('demo-role')?.addEventListener('change', e => {
    if (!e.target.value) return;
    document.querySelector('[name=email]').value = e.target.value + '@paperbag.test';
    document.querySelector('[name=password]').value = 'PaperbagDemo!2026';
  });
  document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', e => {
    if (!window.confirm(form.dataset.confirm)) e.preventDefault();
  }));
  document.querySelectorAll('form[method=post]').forEach(form => form.addEventListener('submit', e => {
    if (e.defaultPrevented) return;
    const btn = e.submitter;
    if (btn) {
      if (btn.name) { const input = document.createElement('input'); input.type='hidden'; input.name=btn.name; input.value=btn.value; form.append(input); }
      btn.disabled = true; btn.setAttribute('aria-busy','true');
      setTimeout(() => { btn.disabled=false; btn.removeAttribute('aria-busy'); }, 12000);
    }
  }));
  const reindex = el => {
    el.querySelectorAll('[data-line]').forEach((row,i) => row.querySelectorAll('[name]').forEach(input => {
      input.name = input.name.replace(/\[\d+\]/,'['+i+']');
      if (input.id) input.id=input.name;
      const label=input.closest('.field')?.querySelector('label'); if(label) label.htmlFor=input.name;
    }));
  };
  document.querySelectorAll('[data-repeater]').forEach(el => {
    el.addEventListener('click', e => {
      const remove=e.target.closest('[data-remove-line]');
      if (remove && el.querySelectorAll('[data-line]').length>1) { remove.closest('[data-line]').remove(); reindex(el); calculate(); }
      if (e.target.closest('[data-add-line]')) {
        const template=el.querySelector('template');
        const node=template.content.cloneNode(true); el.querySelector('[data-lines]').append(node); reindex(el); calculate();
      }
    });
  });
  const catalogExport = document.querySelector('[data-catalog-export]');
  document.querySelector('a[href="#katalog-pdf"]')?.addEventListener('click', () => {
    if (catalogExport) catalogExport.open = true;
  });
  const workPlan = document.querySelector('[data-work-plan]');
  const workTarget = workPlan?.querySelector('[name="quantity"]');
  workPlan?.addEventListener('input', event => {
    if (event.target === workTarget && workTarget.checkValidity()) {
      workPlan.querySelectorAll('[data-bom-rate]').forEach(row => {
        const scaled = Number(row.dataset.bomRate) * Number(workTarget.value) * 1000;
        row.querySelector('input[type="number"]').value = Math.ceil(Math.round(scaled * 1000000) / 1000000) / 1000;
      });
    } else {
      event.target.closest('[data-bom-rate]')?.removeAttribute('data-bom-rate');
    }
  });
  document.querySelector('[data-open-addition]')?.addEventListener('click', () => {
    const details = document.querySelector('[data-addition-form]');
    if (details) details.open = true;
  });
  const extraMaterial = document.querySelector('[data-extra-material]');
  function showMaterialEstimate() {
    const item = extraMaterial.querySelector('[name="item_id"]').selectedOptions[0];
    const estimate = Number(item?.dataset.estimate || 0);
    const hint = extraMaterial.querySelector('[data-replacement-estimate]');
    hint.hidden = extraMaterial.querySelector('[name="reason"]').value !== 'scrap' || estimate <= 0;
    if (!hint.hidden) hint.textContent = 'Acuan untuk pengganti yang belum direncanakan: '+new Intl.NumberFormat('id-ID').format(estimate)+' dalam satuan bahan yang dipilih. Sesuaikan menurut tahap dan komponen yang masih layak.';
  }
  extraMaterial?.addEventListener('change', showMaterialEstimate);
  if (extraMaterial) showMaterialEstimate();
  document.querySelectorAll('[data-receipt-form]').forEach(form => {
    const rejected = form.querySelector('[name="rejected"]');
    const reason = form.querySelector('[name="rejection_reason"]');
    const requireReason = () => { reason.required = Number(rejected.value) > 0; };
    rejected.addEventListener('input', requireReason);
    requireReason();
  });
  const currency = n => new Intl.NumberFormat('id-ID',{style:'currency',currency:'IDR',maximumFractionDigits:0}).format(n);
  const orderForm=document.querySelector('[data-order-form]');
  function calculate() {
    if(!orderForm) return;
    const type=orderForm.querySelector('[name=type]:checked')?.value || 'ready';
    orderForm.querySelectorAll('[data-order-type]').forEach(section => {
      const active=section.dataset.orderType===type; section.hidden=!active;
      section.querySelectorAll('input,select,textarea').forEach(input => input.disabled=!active);
    });
    let total=0,qty=0;
    if(type==='custom') {
      qty=Number(orderForm.querySelector('[name=quantity]')?.value || 0);
      total=qty*Number(orderForm.querySelector('[name=unit_price]')?.value || 0);
    } else {
      orderForm.querySelectorAll('[data-line]').forEach(row => {
        const selected=row.querySelector('select')?.selectedOptions[0]; const count=Number(row.querySelector('[data-quantity]')?.value || 0);
        qty+=count; total+=Number(selected?.dataset.price || 0)*count;
        const hint=row.querySelector('[data-stock-hint]');
        if(hint && selected) hint.textContent='Tersedia '+(selected.dataset.stock || 0)+' pcs · '+currency(Number(selected.dataset.price || 0))+'/pcs';
      });
    }
    const deposit=type==='custom' ? Number(orderForm.dataset.depositPercent) : 100;
    document.querySelector('[data-total]')?.replaceChildren(document.createTextNode(currency(total)));
    document.querySelector('[data-total-qty]')?.replaceChildren(document.createTextNode(qty+' pcs'));
    document.querySelector('[data-deposit]')?.replaceChildren(document.createTextNode(currency(Math.ceil(total*deposit/100))));
    document.querySelector('[data-deposit-label]')?.replaceChildren(document.createTextNode(type==='custom' ? 'DP minimum ('+deposit+'%)' : 'Pembayaran penuh'));
  }
  orderForm?.addEventListener('input',calculate); orderForm?.addEventListener('change',calculate); calculate();
  document.querySelector('[data-customer-select]')?.addEventListener('change', e => {
    const field=document.querySelector('[name=address]'); if(field) field.value=e.target.selectedOptions[0]?.dataset.address || '';
  });
  document.querySelectorAll('[data-print]').forEach(el=>el.addEventListener('click',()=>window.print()));
});
