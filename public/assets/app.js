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
  document.querySelectorAll('[data-dismiss]').forEach(el => el.addEventListener('click', () => el.closest('[data-toast], .alert')?.remove()));
  document.querySelectorAll('[data-timeout]').forEach(toast => {
    let timer;
    const schedule = () => {
      clearTimeout(timer);
      timer = setTimeout(() => toast.remove(), Number(toast.dataset.timeout));
    };
    toast.addEventListener('pointerenter', () => clearTimeout(timer));
    toast.addEventListener('pointerleave', () => { if (!toast.contains(document.activeElement)) schedule(); });
    toast.addEventListener('focusin', () => clearTimeout(timer));
    toast.addEventListener('focusout', () => { if (!toast.matches(':hover')) schedule(); });
    schedule();
  });
  document.querySelectorAll('[data-app-dialog]').forEach(dialog => {
    let opener;
    for (const trigger of document.querySelectorAll('[data-dialog-open]')) {
      if (trigger.dataset.dialogOpen !== dialog.id) continue;
      trigger.addEventListener('click', event => {
        event.preventDefault();
        if (document.querySelector('dialog[open]')) return;
        opener = trigger;
        dialog.showModal();
      });
    }
    dialog.querySelectorAll('[data-dialog-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => opener?.focus());
    if (dialog.hasAttribute('data-reopen')) {
      opener = [...document.querySelectorAll('[data-dialog-open]')].find(trigger => trigger.dataset.dialogOpen === dialog.id);
      dialog.showModal();
      const invalid = dialog.querySelector('.field:has(.field-error) :is(input, select, textarea)');
      invalid?.focus();
    }
  });
  document.addEventListener('keydown', e => {
    if (e.key === '/' && !e.ctrlKey && !e.metaKey && !e.altKey && !document.querySelector('dialog[open]') && !document.activeElement?.closest('input, select, textarea, [contenteditable]')) {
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
    if (form.hasAttribute('data-submitting') || !window.confirm(form.dataset.confirm)) e.preventDefault();
  }));
  document.querySelectorAll('form[method=post]').forEach(form => form.addEventListener('submit', e => {
    if (e.defaultPrevented) return;
    if (form.hasAttribute('data-submitting')) {
      e.preventDefault();
      return;
    }
    form.setAttribute('data-submitting','');
    const btn = e.submitter;
    if (btn) {
      if (btn.name) { const input = document.createElement('input'); input.type='hidden'; input.name=btn.name; input.value=btn.value; input.dataset.savedSubmitter=''; form.append(input); }
      btn.disabled = true; btn.setAttribute('aria-busy','true');
    }
  }));
  window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitting]').forEach(form => {
      form.removeAttribute('data-submitting');
      form.querySelector('[data-saved-submitter]')?.remove();
      form.querySelectorAll('button[aria-busy]').forEach(button => {
        button.disabled = false;
        button.removeAttribute('aria-busy');
      });
    });
  });
  function addSelectSearch(root) {
    root.querySelectorAll('select[data-select-search]').forEach(select => {
      if (select.options.length <= 12 || select.previousElementSibling?.hasAttribute('data-option-search')) return;
      const search = document.createElement('input');
      search.type = 'search';
      search.dataset.optionSearch = '';
      search.autocomplete = 'off';
      search.placeholder = select.dataset.selectSearch;
      search.setAttribute('aria-label', select.dataset.selectSearch);
      const options = Array.from(select.options);
      const filter = () => {
        const term = search.value.trim().toLocaleLowerCase('id-ID');
        options.forEach(option => {
          option.hidden = !!option.value && !option.selected && !option.text.toLocaleLowerCase('id-ID').includes(term);
        });
      };
      search.addEventListener('input', filter);
      select.addEventListener('change', filter);
      select.before(search);
    });
  }
  addSelectSearch(document);
  document.querySelectorAll('[data-photo-preview]').forEach(input => {
    const preview = document.getElementById(input.dataset.photoPreview);
    if (!preview) return;
    const stored = preview.getAttribute('src');
    let selection;
    input.addEventListener('change', () => {
      if (selection) URL.revokeObjectURL(selection);
      const file = input.files[0];
      selection = ['image/jpeg', 'image/png'].includes(file?.type) ? URL.createObjectURL(file) : null;
      if (selection || stored) preview.src = selection || stored;
      else preview.removeAttribute('src');
      preview.hidden = !preview.hasAttribute('src');
    });
  });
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
        const node=template.content.cloneNode(true);
        addSelectSearch(node);
        el.querySelector('[data-lines]').append(node);
        reindex(el);
        calculate();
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
  function updateShipping(form, subtotal) {
    const shipping = form.querySelector('[data-shipping-fields]');
    const policy = JSON.parse(shipping.dataset.policy);
    const method = shipping.querySelector('[name=delivery_method]').value;
    const directChoice = shipping.querySelector('[name=bayar_ekspedisi_langsung]');
    const direct = method === 'expedition' && directChoice?.value === '1';
    const address = shipping.querySelector('[name=address]');
    const fee = shipping.querySelector('[name=ongkos_kirim]');
    const free = method !== 'pickup' && policy.gratis_ongkir && subtotal >= policy.minimum_belanja_gratis;
    const charged = method !== 'pickup' && !direct && !free;
    shipping.querySelector('[data-shipping-address]').hidden = address.disabled = method === 'pickup';
    address.required = method !== 'pickup';
    shipping.querySelector('[data-shipping-charge]').hidden = fee.disabled = !charged;
    fee.required = charged;
    fee.min = method === 'delivery' && charged ? policy.minimum_antar : 0;
    if (directChoice) {
      shipping.querySelector('[data-expedition-payment]').hidden = directChoice.disabled = method !== 'expedition';
    }
    shipping.querySelector('[data-shipping-hint]').textContent = direct ? 'Ongkir dibayar langsung ke ekspedisi.'
      : free ? 'Pesanan memenuhi kebijakan gratis ongkir.'
      : method === 'delivery' ? 'Minimum antar perusahaan '+currency(policy.minimum_antar)+'. Ongkir dibayar saat pelunasan.'
      : method === 'expedition' ? 'Gunakan ongkir yang disepakati. Dibayar saat pelunasan.' : '';
    return charged ? Number(fee.value || 0) : 0;
  }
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
    const fee = updateShipping(orderForm, total);
    const bill = total + fee;
    const deposit=type==='custom' ? Number(orderForm.dataset.depositPercent) : 100;
    const minimum = type === 'custom' ? Math.ceil(total*deposit/100) : bill;
    document.querySelector('[data-product-subtotal]').textContent = currency(total);
    document.querySelector('[data-shipping-fee]').textContent = currency(fee);
    document.querySelector('[data-total]')?.replaceChildren(document.createTextNode(currency(bill)));
    document.querySelector('[data-total-qty]')?.replaceChildren(document.createTextNode(qty+' pcs'));
    document.querySelector('[data-deposit]')?.replaceChildren(document.createTextNode(currency(minimum)));
    document.querySelector('[data-deposit-label]')?.replaceChildren(document.createTextNode(type==='custom' ? 'DP minimum ('+deposit+'%)' : 'Pembayaran penuh'));
    const balance = document.querySelector('[data-balance-row]');
    balance.hidden = type !== 'custom';
    balance.querySelector('[data-balance]').textContent = currency(bill-minimum);
  }
  orderForm?.addEventListener('input',calculate); orderForm?.addEventListener('change',calculate); calculate();
  document.querySelector('[data-customer-select]')?.addEventListener('change', e => {
    const field=document.querySelector('[name=address]'); if(field) field.value=e.target.selectedOptions[0]?.dataset.address || '';
  });
  const revision = document.querySelector('[data-shipping-revision]');
  if (revision) {
    const preview = () => {
      const subtotal = Number(revision.dataset.subtotal);
      const fee = updateShipping(revision, subtotal);
      revision.querySelector('[data-revised-total]').textContent = currency(subtotal + fee);
    };
    revision.addEventListener('input', preview);
    revision.addEventListener('change', preview);
    preview();
  }
  document.querySelectorAll('[data-print]').forEach(el=>el.addEventListener('click',()=>window.print()));
});
