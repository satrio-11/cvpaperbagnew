document.addEventListener('DOMContentLoaded', () => {
  const catalog = document.querySelector('.catalog-export-selection');
  if (catalog) {
    const search = catalog.querySelector('#catalog-search');
    const rows = [...catalog.querySelectorAll('.catalog-choice')];
    function filterProducts() {
      const query = search.value.trim().toLowerCase();
      rows.forEach(row => row.hidden = !row.textContent.toLowerCase().includes(query));
      catalog.querySelector('#catalog-ids p').hidden = rows.some(row => !row.hidden);
    }
    function updateSelection() {
      const count = catalog.querySelectorAll('input:checked').length;
      catalog.querySelector('output').value = count + ' dipilih' + (count > 250 ? ' (maksimal 250)' : '');
      catalog.querySelector('[type="submit"]').disabled = count === 0 || count > 250;
    }
    search.addEventListener('input', filterProducts);
    catalog.addEventListener('change', updateSelection);
    catalog.addEventListener('reset', () => queueMicrotask(() => { filterProducts(); updateSelection(); }));
    filterProducts();
    updateSelection();
  }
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
        if (document.querySelector('dialog[open]') && !dialog.hasAttribute('data-allow-nested')) return;
        if (trigger.dataset.presetReason) {
          const reasonSelect = dialog.querySelector('select[name="reason"]');
          if (reasonSelect) reasonSelect.value = trigger.dataset.presetReason;
        }
        opener = trigger;
        dialog.showModal();
      });
    }
    dialog.querySelectorAll('[data-dialog-close]').forEach(button => {
      if (button.closest('dialog') !== dialog) return;
      button.addEventListener('click', () => dialog.close());
    });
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
  document.querySelectorAll('[data-signature-pad]').forEach(pad => {
    const canvas = pad.querySelector('canvas');
    const input = pad.querySelector('[data-signature-input]');
    const clearBtn = pad.querySelector('[data-signature-clear]');
    const statusEl = pad.querySelector('[data-signature-status]');
    const liveImg = pad.dataset.liveSigTarget ? document.getElementById(pad.dataset.liveSigTarget) : null;
    if (!canvas || !input) return;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const resetStyle = () => {
      ctx.lineWidth = 2.4;
      ctx.lineCap = 'round';
      ctx.lineJoin = 'round';
      ctx.strokeStyle = '#17283d';
    };
    resetStyle();

    let drawing = false;
    let hasInk = false;

    const coords = event => {
      const rect = canvas.getBoundingClientRect();
      return {
        x: (event.clientX - rect.left) * (canvas.width / Math.max(1, rect.width)),
        y: (event.clientY - rect.top) * (canvas.height / Math.max(1, rect.height)),
      };
    };

    const syncLive = () => {
      if (hasInk) {
        const dataUrl = canvas.toDataURL('image/png');
        input.value = dataUrl;
        if (statusEl) statusEl.textContent = 'Tersimpan (siap dikirim)';
        if (liveImg) {
          liveImg.src = dataUrl;
          const wrap = liveImg.closest('[data-live-sig-wrap]');
          if (wrap) wrap.hidden = false;
        }
      } else {
        input.value = '';
        if (statusEl) statusEl.textContent = 'Belum digambar';
        if (liveImg) {
          liveImg.removeAttribute('src');
          const wrap = liveImg.closest('[data-live-sig-wrap]');
          if (wrap) wrap.hidden = true;
        }
      }
    };

    canvas.addEventListener('pointerdown', event => {
      if (event.button && event.button !== 0) return;
      drawing = true;
      try { canvas.setPointerCapture?.(event.pointerId); } catch { }
      const pt = coords(event);
      ctx.beginPath();
      ctx.moveTo(pt.x, pt.y);
      ctx.lineTo(pt.x + 0.01, pt.y + 0.01);
      ctx.stroke();
      hasInk = true;
    });

    canvas.addEventListener('pointermove', event => {
      if (!drawing) return;
      const pt = coords(event);
      ctx.lineTo(pt.x, pt.y);
      ctx.stroke();
      hasInk = true;
    });

    const stopDrawing = () => {
      if (!drawing) return;
      drawing = false;
      ctx.closePath();
      syncLive();
    };
    canvas.addEventListener('pointerup', stopDrawing);
    canvas.addEventListener('pointercancel', stopDrawing);

    const clearPad = () => {
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      resetStyle();
      hasInk = false;
      syncLive();
    };
    clearBtn?.addEventListener('click', clearPad);
    pad.closest('form')?.addEventListener('reset', () => queueMicrotask(clearPad));
  });

  document.querySelectorAll('[data-live-upload-for]').forEach(box => {
    const targetId = box.dataset.liveUploadFor;
    const input = document.getElementById(targetId) || box.closest('.evidence-split')?.querySelector('[name="' + targetId + '"]');
    if (!input) return;
    const emptyEl = box.querySelector('[data-live-upload-empty]');
    const imgEl = box.querySelector('[data-live-upload-img]');
    const pdfEl = box.querySelector('[data-live-upload-pdf]');
    const nameEl = box.querySelector('[data-live-upload-name]');
    const openEl = box.querySelector('[data-live-upload-open]');
    let objectUrl = null;

    input.addEventListener('change', () => {
      if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
        objectUrl = null;
      }
      const file = input.files?.[0];
      if (!file) {
        if (emptyEl) emptyEl.hidden = false;
        if (imgEl) { imgEl.hidden = true; imgEl.removeAttribute('src'); }
        if (pdfEl) pdfEl.hidden = true;
        return;
      }
      objectUrl = URL.createObjectURL(file);
      if (emptyEl) emptyEl.hidden = true;
      if (file.type === 'application/pdf') {
        if (imgEl) { imgEl.hidden = true; imgEl.removeAttribute('src'); }
        if (pdfEl) pdfEl.hidden = false;
        if (nameEl) nameEl.textContent = file.name;
        if (openEl) openEl.href = objectUrl;
      } else if (['image/jpeg', 'image/png'].includes(file.type)) {
        if (pdfEl) pdfEl.hidden = true;
        if (imgEl) { imgEl.src = objectUrl; imgEl.hidden = false; }
      }
    });
  });

  document.querySelectorAll('[data-quick-role], #demo-role').forEach(select => {
    select.addEventListener('change', e => {
      if (!e.target.value) return;
      document.querySelector('[name=email]').value = e.target.value + '@paperbag.test';
      document.querySelector('[name=password]').value = 'PaperbagDemo!2026';
    });
  });
  document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', e => {
    if (e.submitter?.hasAttribute('data-print-preview')) return;
    if (form.hasAttribute('data-submitting') || !window.confirm(form.dataset.confirm)) e.preventDefault();
  }));
  document.querySelectorAll('form[method=post]').forEach(form => form.addEventListener('submit', e => {
    if (e.submitter?.hasAttribute('data-print-preview')) return;
    if (e.defaultPrevented) return;
    if (form.hasAttribute('data-submitting')) {
      e.preventDefault();
      return;
    }
    form.setAttribute('data-submitting', '');
    const btn = e.submitter;
    if (btn) {
      if (btn.name) { const input = document.createElement('input'); input.type = 'hidden'; input.name = btn.name; input.value = btn.value; input.dataset.savedSubmitter = ''; form.append(input); }
      btn.disabled = true; btn.setAttribute('aria-busy', 'true');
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
    el.querySelectorAll('[data-line]').forEach((row, i) => row.querySelectorAll('[name]').forEach(input => {
      input.name = input.name.replace(/\[\d+\]/, '[' + i + ']');
      if (input.id) input.id = input.name;
      const label = input.closest('.field')?.querySelector('label'); if (label) label.htmlFor = input.name;
    }));
  };
  document.querySelectorAll('[data-repeater]').forEach(el => {
    el.addEventListener('click', e => {
      const remove = e.target.closest('[data-remove-line]');
      if (remove && el.querySelectorAll('[data-line]').length > 1) { remove.closest('[data-line]').remove(); reindex(el); calculate(); }
      if (e.target.closest('[data-add-line]')) {
        const template = el.querySelector('template');
        const node = template.content.cloneNode(true);
        addSelectSearch(node);
        el.querySelector('[data-lines]').append(node);
        reindex(el);
        calculate();
        el.dispatchEvent(new Event('rows-added', { bubbles: true }));
      }
    });
  });
  const workPlan = document.querySelector('[data-work-plan]');
  if (workPlan) {
    const target = workPlan.elements.quantity;
    const amount = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 });
    const rateFormat = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 5 });
    const list = workPlan.querySelector('[data-lines]');
    const template = workPlan.querySelector('template');
    const useStandard = row => {
      const option = row.querySelector('[data-plan-item]').selectedOptions[0];
      const reserve = row.querySelector('[data-plan-reserve]');
      if (!option?.dataset.rate || !target.checkValidity() || !reserve.checkValidity()) return;
      const precision = Number(option.dataset.precision);
      const divisor = 1_000_000_000 / precision;
      const base = Math.round(Number(option.dataset.rate) * 100_000) * Number(target.value);
      const factor = 10_000 + Math.round(Number(reserve.value || option.dataset.reserve) * 100);
      const whole = Math.floor(base / divisor) * factor;
      const tail = Math.floor(((base % divisor) * factor + divisor - 1) / divisor);
      row.querySelector('[data-plan-quantity]').value = (whole + tail) / precision;
    };
    const refresh = row => {
      const option = row.querySelector('[data-plan-item]').selectedOptions[0];
      const quantity = row.querySelector('[data-plan-quantity]');
      const reserve = row.querySelector('[data-plan-reserve]');
      const { unit, rate, step, note, available } = option?.dataset ?? {};
      reserve.disabled = !rate;
      quantity.step = step || '0.001';
      quantity.min = quantity.step;
      const stock = Number(available || 0);
      const missing = Math.max(0, Math.round((Number(quantity.value) - stock) * 1000) / 1000);
      row.querySelector('[data-plan-rate]').textContent = rate ? rateFormat.format(rate) + ' ' + unit : '—';
      row.querySelector('[data-plan-note]').textContent = note || '';
      row.querySelector('[data-plan-stock]').textContent = unit ? amount.format(stock) + ' ' + unit : '—';
      row.querySelector('[data-plan-missing]').textContent = unit ? amount.format(missing) + ' ' + unit : '—';
      const tone = !unit ? 'gray' : stock <= 0 ? 'red' : missing ? 'yellow' : 'green';
      const status = row.querySelector('[data-plan-status]');
      status.className = 'badge badge-' + tone;
      status.lastChild.textContent = { gray: '—', red: 'Habis', yellow: 'Kurang', green: 'Cukup' }[tone];
    };
    const refreshAll = () => list.querySelectorAll('[data-line]').forEach(refresh);
    workPlan.addEventListener('input', event => {
      if (event.target === target) {
        list.querySelectorAll('[data-use-standard]').forEach(useStandard);
        refreshAll();
      }
      if (event.target.matches('[data-plan-quantity], [data-plan-reserve]')) {
        const row = event.target.closest('[data-line]');
        if (event.target.matches('[data-plan-reserve]')) {
          row.setAttribute('data-use-standard', '');
          useStandard(row);
        } else row.removeAttribute('data-use-standard');
        refresh(row);
      }
    });
    list.addEventListener('change', event => {
      if (!event.target.matches('[data-plan-item]')) return;
      const row = event.target.closest('[data-line]');
      row.querySelector('[data-plan-quantity]').value = '';
      const reserve = row.querySelector('[data-plan-reserve]');
      reserve.value = event.target.selectedOptions[0]?.dataset.reserve || '';
      row.toggleAttribute('data-use-standard', reserve.value !== '');
      refresh(row);
      useStandard(row);
      refresh(row);
    });
    workPlan.addEventListener('rows-added', refreshAll);
    workPlan.querySelector('[data-use-recommendation]')?.addEventListener('click', () => {
      const options = template.content.querySelectorAll('[data-plan-item] option[data-rate]');
      list.replaceChildren();
      for (const option of options) {
        const node = template.content.cloneNode(true);
        const row = node.querySelector('[data-line]');
        row.querySelector('[data-plan-item]').value = option.value;
        row.querySelector('[data-plan-reserve]').value = option.dataset.reserve;
        row.setAttribute('data-use-standard', '');
        refresh(row);
        useStandard(row);
        refresh(row);
        list.append(node);
      }
      reindex(list);
    });
    workPlan.querySelector('[data-adjust-materials]')?.addEventListener('click', () => list.querySelector('[data-plan-quantity]')?.focus());
    refreshAll();
  }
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
    if (!hint.hidden) hint.textContent = 'Acuan untuk pengganti yang belum direncanakan: ' + new Intl.NumberFormat('id-ID').format(estimate) + ' dalam satuan bahan yang dipilih. Sesuaikan menurut tahap dan komponen yang masih layak.';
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
  const currency = n => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(n);
  const orderForm = document.querySelector('[data-order-form]');
  let suggestedOrderTitle = '';
  if (orderForm) {
    const reference = orderForm.querySelector('[data-catalog-reference]');
    const copy = orderForm.querySelector('[data-copy-specification]');
    const refHint = orderForm.querySelector('[data-reference-hint]');
    const specification = () => JSON.parse(reference.selectedOptions[0]?.dataset.specification || '{}');
    const appliedValues = new Map();
    const specificationFields = [...orderForm.querySelectorAll('[name^="specification["]')];
    const updateReferenceHint = (values) => {
      const hasAny = Object.values(values).some(Boolean);
      copy.hidden = !hasAny;
      if (!refHint) return;
      const source = reference.selectedOptions[0]?.dataset.specSource || '';
      if (!hasAny || !source) {
        refHint.hidden = true;
        refHint.textContent = '';
        return;
      }
      refHint.hidden = false;
      refHint.textContent = source === 'master'
        ? 'Spesifikasi awal dimuat dari standar produk. Ubah kolom mana saja sesuai permintaan pelanggan.'
        : (source === 'partial'
          ? 'Sebagian spesifikasi berasal dari data produk dan dilengkapi template kategori. Silakan sesuaikan bila perlu.'
          : 'Spesifikasi awal diisi otomatis dari template kategori (belum ada standar BOM tersimpan). Anda bebas mengubah semua kolom.');
    };
    const applyReference = (overwrite = false) => {
      const values = specification();
      for (const field of specificationFields) {
        const key = field.name.slice('specification['.length, -1);
        const value = String(values[key] ?? '').trim();
        const wasFilled = appliedValues.has(field) && field.value === appliedValues.get(field);
        if (field.value && !wasFilled && !(overwrite && (value || !reference.value))) {
          appliedValues.delete(field);
          continue;
        }
        const option = field.tagName === 'SELECT' && value
          ? [...field.options].find(choice => choice.value.toLocaleLowerCase('id-ID') === value.toLocaleLowerCase('id-ID')) : null;
        const nextValue = field.tagName === 'SELECT' ? option?.value ?? '' : value;
        field.value = nextValue;
        appliedValues.set(field, nextValue);
      }
      updateReferenceHint(values);
    };
    reference.addEventListener('change', () => applyReference(Boolean(reference.value)));
    copy.addEventListener('click', () => applyReference(true));
    if (orderForm.dataset.restoredOrder === '1') {
      updateReferenceHint(specification());
    } else {
      applyReference(false);
    }

    const picker = document.querySelector('[data-product-picker]');
    const search = picker.querySelector('[data-picker-search]');
    const options = [...picker.querySelectorAll('[data-picker-product]')];
    const empty = picker.querySelector('[data-picker-empty]');
    let productTrigger;
    let productSelect;
    const filterProducts = () => {
      const terms = search.value.toLocaleLowerCase('id-ID').trim().split(/\s+/);
      options.forEach(option => {
        const label = option.dataset.search.toLocaleLowerCase('id-ID');
        option.hidden = !terms.every(term => label.includes(term));
      });
      empty.hidden = options.some(option => !option.hidden);
    };
    orderForm.addEventListener('click', event => {
      const trigger = event.target.closest('[data-open-product-picker]');
      if (!trigger || picker.open) return;
      productTrigger = trigger;
      productSelect = trigger.closest('[data-line]').querySelector('[data-ready-product]');
      search.value = '';
      filterProducts();
      picker.showModal();
      search.focus();
      search.scrollIntoView({ block: 'nearest' });
    });
    search.addEventListener('input', filterProducts);
    picker.addEventListener('click', event => {
      const option = event.target.closest('[data-picker-product]');
      if (!option) return;
      productSelect.value = option.dataset.pickerProduct;
      productSelect.dispatchEvent(new Event('change', { bubbles: true }));
      picker.close();
    });
    picker.addEventListener('close', () => productTrigger?.focus());
  }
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
        : method === 'delivery' ? 'Minimum antar perusahaan ' + currency(policy.minimum_antar) + '. Ongkir dibayar saat pelunasan.'
          : method === 'expedition' ? 'Gunakan ongkir yang disepakati. Dibayar saat pelunasan.' : '';
    return charged ? Number(fee.value || 0) : 0;
  }
  function calculate() {
    if (!orderForm) return;
    const type = orderForm.querySelector('[name=type]:checked')?.value || 'ready';
    const title = orderForm.elements.title;
    const customer = orderForm.elements.customer_id.selectedOptions[0];
    const product = type === 'custom'
      ? orderForm.querySelector('[data-catalog-reference]').selectedOptions[0]?.dataset.productName
      : [...orderForm.querySelectorAll('[data-ready-product]')].map(select => select.selectedOptions[0]).find(option => option?.value)?.textContent.trim();
    const suggestion = (product || (customer?.value ? 'Pesanan ' + (type === 'custom' ? 'Custom' : 'Ready Stock') + ' - ' + customer.textContent.trim() : '')).slice(0, 150);
    if (suggestion !== suggestedOrderTitle && (!title.value.trim() || title.value === suggestedOrderTitle)) title.value = suggestion;
    suggestedOrderTitle = suggestion;
    orderForm.querySelectorAll('[data-order-type]').forEach(section => {
      const active = section.dataset.orderType === type; section.hidden = !active;
      section.querySelectorAll('input,select,textarea').forEach(input => input.disabled = !active);
    });
    let total = 0, qty = 0;
    const price = orderForm.elements.unit_price;
    let displayAmounts = true;
    if (type === 'custom') {
      qty = Number(orderForm.querySelector('[name=quantity]')?.value || 0);
      const unitPrice = price.valueAsNumber;
      total = qty * unitPrice;
      if (!Number.isSafeInteger(total)) total = 0;
      displayAmounts = Number.isSafeInteger(unitPrice) && unitPrice >= Number(price.min) && qty > 0 && total > 0;
    } else {
      orderForm.querySelectorAll('[data-line]').forEach(row => {
        const selected = row.querySelector('[data-ready-product]').selectedOptions[0];
        const count = Number(row.querySelector('[data-quantity]').value || 0);
        const hint = row.querySelector('[data-stock-hint]');
        const photo = row.querySelector('[data-selected-product-photo]');
        const source = selected?.dataset.photo;
        if (source && photo.getAttribute('src') !== source) photo.setAttribute('src', source);
        photo.hidden = !source;
        if (!selected?.value) {
          hint.textContent = '';
          return;
        }
        qty += count;
        total += Number(selected.dataset.price) * count;
        const stock = new Intl.NumberFormat('id-ID').format(Number(selected.dataset.stock));
        hint.textContent = stock + ' pcs tersedia · ' + currency(Number(selected.dataset.price)) + '/pcs';
      });
    }
    const fee = updateShipping(orderForm, total);
    const bill = total + fee;
    const priceFeedback = orderForm.querySelector('[data-custom-price-error]');
    let priceError = '';
    if (type === 'custom' && price.value) {
      const unitPrice = price.valueAsNumber;
      if (!Number.isSafeInteger(unitPrice) || !Number.isSafeInteger(qty * unitPrice + fee)) {
        priceError = 'Harga, jumlah, dan ongkos kirim harus dapat dihitung tepat dalam rupiah bulat.';
      } else if (unitPrice < Number(price.min)) {
        priceError = 'Harga satuan minimal ' + currency(Number(price.min)) + ' per pcs sesuai batas diskon.';
      }
    }
    price.setCustomValidity(priceError);
    if (priceFeedback.textContent !== priceError) priceFeedback.textContent = priceError;
    priceFeedback.hidden = !priceError;
    displayAmounts &&= !priceError;
    const deposit = type === 'custom' ? Number(orderForm.dataset.depositPercent) : 100;
    const minimum = type === 'custom' ? Math.floor(total / 100) * deposit + Math.ceil(total % 100 * deposit / 100) : bill;
    const amount = value => displayAmounts ? currency(value) : '—';
    document.querySelector('[data-product-subtotal]').textContent = amount(total);
    document.querySelector('[data-shipping-fee]').textContent = amount(fee);
    document.querySelector('[data-total]')?.replaceChildren(document.createTextNode(amount(bill)));
    document.querySelector('[data-total-qty]')?.replaceChildren(document.createTextNode(qty + ' pcs'));
    document.querySelector('[data-deposit]')?.replaceChildren(document.createTextNode(amount(minimum)));
    document.querySelector('[data-deposit-label]')?.replaceChildren(document.createTextNode(type === 'custom' ? 'DP minimum (' + deposit + '%)' : 'Pembayaran penuh'));
    const balance = document.querySelector('[data-balance-row]');
    balance.hidden = type !== 'custom';
    balance.querySelector('[data-balance]').textContent = amount(bill - minimum);
  }
  orderForm?.addEventListener('input', calculate); orderForm?.addEventListener('change', calculate); calculate();
  document.querySelector('[data-customer-select]')?.addEventListener('change', e => {
    const field = document.querySelector('[name=address]'); if (field) field.value = e.target.selectedOptions[0]?.dataset.address || '';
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
  document.querySelectorAll('[data-print]').forEach(el => el.addEventListener('click', () => window.print()));
  const workTabs = document.querySelector('[data-work-tabs]');
  if (workTabs) {
    const buttons = Array.from(workTabs.querySelectorAll('[data-tab-target]'));
    const groups = Array.from(document.querySelectorAll('[data-work-group]'));
    const activateTab = target => {
      if (!target) return;
      buttons.forEach(btn => btn.classList.toggle('is-active', btn.dataset.tabTarget === target));
      groups.forEach(group => {
        group.hidden = target !== 'all' && group.dataset.workGroup !== target;
      });
    };
    buttons.forEach(btn => btn.addEventListener('click', () => activateTab(btn.dataset.tabTarget)));
    const revealHash = () => {
      if (!location.hash) return false;
      const node = document.querySelector(location.hash);
      const group = node?.closest('[data-work-group]');
      if (group) {
        activateTab(group.dataset.workGroup);
        node.scrollIntoView({ block: 'start' });
        return true;
      }
      return false;
    };
    const defaultTarget = workTabs.dataset.defaultTab || buttons[0]?.dataset.tabTarget;
    activateTab(defaultTarget);
    revealHash();
    window.addEventListener('hashchange', revealHash);
    document.querySelectorAll('a[href^="#"]').forEach(link => {
      link.addEventListener('click', () => {
        const hash = link.getAttribute('href');
        if (!hash || hash === '#') return;
        const targetEl = document.querySelector(hash);
        const group = targetEl?.closest('[data-work-group]');
        if (group) {
          activateTab(group.dataset.workGroup);
        }
      });
    });
  }
});
