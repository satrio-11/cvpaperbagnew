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

  document.querySelectorAll('[data-payment-form]').forEach(form => {
    const fileInput = form.querySelector('[data-payment-proof-input]');
    const sampleBtn = form.querySelector('[data-use-sample-proof-btn]');
    const useSampleInput = form.querySelector('[data-use-sample-proof]');
    const amountInput = form.querySelector('[data-payment-amount]');
    const methodSelect = form.querySelector('[data-payment-method]');
    const previewWrap = form.querySelector('[data-payment-proof-preview]');
    const previewImg = form.querySelector('[data-payment-proof-img]');
    const previewPdf = form.querySelector('[data-payment-proof-pdf]');
    const previewName = form.querySelector('[data-payment-proof-name]');
    const sampleBadge = form.querySelector('[data-payment-proof-sample-badge]');
    const viewLink = form.querySelector('[data-payment-proof-view]');
    const replaceBtn = form.querySelector('[data-payment-proof-replace]');
    const removeBtn = form.querySelector('[data-payment-proof-remove]');
    const proofHint = form.querySelector('[data-payment-proof-hint]');
    const sampleBaseUrl = form.dataset.sampleProofUrl || '';
    const orderNumber = (form.dataset.orderNumber || '').replace(/[^A-Za-z0-9-]/g, '');
    const isReceipt = form.dataset.paymentForm === 'receipt';
    let objectUrl = null;
    let clientErrorEl = null;

    const showProofError = msg => {
      if (!clientErrorEl) {
        clientErrorEl = document.createElement('span');
        clientErrorEl.className = 'field-error';
        clientErrorEl.setAttribute('role', 'alert');
        previewWrap?.after(clientErrorEl);
      }
      clientErrorEl.textContent = msg;
      clientErrorEl.hidden = !msg;
    };

    const clearPreview = () => {
      if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
        objectUrl = null;
      }
      if (fileInput) fileInput.value = '';
      if (useSampleInput) useSampleInput.value = '0';
      if (previewWrap) previewWrap.hidden = true;
      if (previewImg) { previewImg.hidden = true; previewImg.removeAttribute('src'); }
      if (previewPdf) previewPdf.hidden = true;
      if (sampleBadge) sampleBadge.hidden = true;
      if (viewLink) viewLink.href = '#';
      if (previewName) previewName.textContent = '';
    };

    const renderFilePreview = (url, name, isPdf, isSample) => {
      if (!previewWrap) return;
      showProofError('');
      previewWrap.hidden = false;
      if (previewName) previewName.textContent = name;
      if (sampleBadge) sampleBadge.hidden = !isSample;
      if (viewLink) viewLink.href = url;
      if (isPdf) {
        if (previewImg) { previewImg.hidden = true; previewImg.removeAttribute('src'); }
        if (previewPdf) previewPdf.hidden = false;
      } else {
        if (previewPdf) previewPdf.hidden = true;
        if (previewImg) { previewImg.src = url; previewImg.hidden = false; }
      }
    };

    const updateMethodHint = () => {
      if (!proofHint || !isReceipt) return;
      proofHint.textContent = 'Maks. 5 MB (JPG/PNG/PDF).';
    };

    const attachSampleProof = async () => {
      if (!sampleBaseUrl) return;
      const amount = Math.max(1, Number(amountInput?.value || 1));
      const method = methodSelect?.value === 'cash' ? 'cash' : 'transfer';
      const url = sampleBaseUrl + '?amount=' + encodeURIComponent(String(amount)) + '&method=' + encodeURIComponent(method) + '&t=' + Date.now();
      const filename = 'contoh-bukti-' + (method === 'cash' ? 'tunai' : 'transfer') + '-' + orderNumber + '.png';
      sampleBtn.disabled = true;
      try {
        const res = await fetch(url, { credentials: 'same-origin' });
        if (!res.ok) throw new Error('Gagal memuat contoh bukti.');
        const blob = await res.blob();
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = URL.createObjectURL(blob);
        if (fileInput && typeof DataTransfer !== 'undefined') {
          const dt = new DataTransfer();
          dt.items.add(new File([blob], filename, { type: 'image/png' }));
          fileInput.files = dt.files;
        }
        if (useSampleInput) useSampleInput.value = '1';
        renderFilePreview(objectUrl, filename, false, true);
      } catch {
        showProofError('Contoh bukti gagal dimuat. Coba ulangi atau unggah berkas.');
      } finally {
        sampleBtn.disabled = false;
      }
    };

    fileInput?.addEventListener('change', () => {
      const file = fileInput.files?.[0];
      if (!file) {
        clearPreview();
        return;
      }
      if (objectUrl) URL.revokeObjectURL(objectUrl);
      objectUrl = URL.createObjectURL(file);
      if (useSampleInput) useSampleInput.value = '0';
      const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
      renderFilePreview(objectUrl, file.name, isPdf, false);
    });

    sampleBtn?.addEventListener('click', attachSampleProof);
    replaceBtn?.addEventListener('click', () => fileInput?.click());
    removeBtn?.addEventListener('click', () => { clearPreview(); showProofError(''); });
    methodSelect?.addEventListener('change', () => {
      updateMethodHint();
      if (useSampleInput?.value === '1') attachSampleProof();
    });
    amountInput?.addEventListener('change', () => {
      if (useSampleInput?.value === '1') attachSampleProof();
    });
    form.addEventListener('submit', e => {
      if (isReceipt && !fileInput?.files?.length && useSampleInput?.value !== '1') {
        e.preventDefault();
        showProofError('Bukti pembayaran wajib dilampirkan.');
      }
    });
    updateMethodHint();
  });

  document.querySelectorAll('[data-file-picker]').forEach(picker => {
    const input = picker.querySelector('[data-picker-input]');
    const preview = picker.querySelector('[data-picker-preview]');
    const img = picker.querySelector('[data-picker-img]');
    const pdf = picker.querySelector('[data-picker-pdf]');
    const nameEl = picker.querySelector('[data-picker-name]');
    const viewLink = picker.querySelector('[data-picker-view]');
    const replaceBtn = picker.querySelector('[data-picker-replace]');
    const removeBtn = picker.querySelector('[data-picker-remove]');
    if (!input || !preview) return;
    let objectUrl = null;
    const clear = () => {
      if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
      input.value = '';
      preview.hidden = true;
      if (img) { img.hidden = true; img.removeAttribute('src'); }
      if (pdf) pdf.hidden = true;
      if (viewLink) viewLink.setAttribute('href', '#');
    };
    input.addEventListener('change', () => {
      const file = input.files?.[0];
      if (!file) { clear(); return; }
      if (objectUrl) URL.revokeObjectURL(objectUrl);
      objectUrl = URL.createObjectURL(file);
      const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
      if (nameEl) nameEl.textContent = file.name;
      if (img) { img.hidden = isPdf; if (!isPdf) img.src = objectUrl; else img.removeAttribute('src'); }
      if (pdf) pdf.hidden = !isPdf;
      if (viewLink) viewLink.href = objectUrl;
      preview.hidden = false;
    });
    replaceBtn?.addEventListener('click', () => input.click());
    removeBtn?.addEventListener('click', clear);
  });

  document.querySelectorAll('[data-proof-form]').forEach(form => {
    const fileInput = form.querySelector('[data-proof-input]');
    const sampleBtn = form.querySelector('[data-use-sample-btn]');
    const useSampleInput = form.querySelector('[data-use-sample-proof]');
    const previewWrap = form.querySelector('[data-proof-preview]');
    const previewImg = form.querySelector('[data-proof-img]');
    const previewPdf = form.querySelector('[data-proof-pdf]');
    const previewName = form.querySelector('[data-proof-name]');
    const sampleBadge = form.querySelector('[data-proof-sample-badge]');
    const viewLink = form.querySelector('[data-proof-view]');
    const replaceBtn = form.querySelector('[data-proof-replace]');
    const removeBtn = form.querySelector('[data-proof-remove]');
    const sampleBaseUrl = form.dataset.sampleUrl || '';
    const mode = form.dataset.proofForm;
    const docNo = (form.dataset.orderNumber || '').replace(/[^A-Za-z0-9-]/g, '');
    let objectUrl = null;
    let syncingLivePreview = false;

    const notifyLivePreview = () => {
      if (!fileInput) return;
      syncingLivePreview = true;
      try {
        fileInput.dispatchEvent(new Event('change', { bubbles: true }));
      } finally {
        syncingLivePreview = false;
      }
    };

    const clearPreview = (notify = true) => {
      if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
      if (fileInput) fileInput.value = '';
      if (useSampleInput) useSampleInput.value = '0';
      if (previewWrap) previewWrap.hidden = true;
      if (previewImg) { previewImg.hidden = true; previewImg.removeAttribute('src'); }
      if (previewPdf) previewPdf.hidden = true;
      if (sampleBadge) sampleBadge.hidden = true;
      if (viewLink) viewLink.href = '#';
      if (previewName) previewName.textContent = '';
      if (notify) notifyLivePreview();
    };

    const renderPreview = (url, name, isPdf, isSample) => {
      if (!previewWrap) return;
      previewWrap.hidden = false;
      if (previewName) previewName.textContent = name;
      if (sampleBadge) sampleBadge.hidden = !isSample;
      if (viewLink) viewLink.href = url;
      if (isPdf) {
        if (previewImg) { previewImg.hidden = true; previewImg.removeAttribute('src'); }
        if (previewPdf) previewPdf.hidden = false;
      } else {
        if (previewPdf) previewPdf.hidden = true;
        if (previewImg) { previewImg.src = url; previewImg.hidden = false; }
      }
    };

    const attachSample = async () => {
      if (!sampleBaseUrl) return;
      const params = new URLSearchParams({ t: String(Date.now()) });
      if (mode === 'dispatch') {
        params.set('recipient', form.querySelector('[name=recipient]')?.value || '');
        const courier = form.querySelector('[name=nama_kurir]')?.value || '';
        if (courier) params.set('courier', courier);
        form.querySelectorAll('input[name^="lines["][name$="[line_id]"]').forEach((idInput, idx) => {
          const qtyInput = form.querySelector(`[name="lines[${idx}][quantity]"]`);
          params.set(`lines[${idx}][line_id]`, idInput.value);
          params.set(`lines[${idx}][quantity]`, qtyInput?.value || '0');
        });
      } else if (mode === 'material-issue') {
        const qty = form.querySelector('[name=quantity]')?.value || '';
        if (qty) params.set('quantity', qty);
      } else if (mode === 'work-issue') {
        form.querySelectorAll('input[name^="lines["][name$="[requirement_id]"]').forEach((reqInput, idx) => {
          const addInput = form.querySelector(`[name="lines[${idx}][addition_id]"]`);
          const qtyInput = form.querySelector(`[name="lines[${idx}][quantity]"]`);
          params.set(`lines[${idx}][requirement_id]`, reqInput.value);
          if (addInput?.value) params.set(`lines[${idx}][addition_id]`, addInput.value);
          params.set(`lines[${idx}][quantity]`, qtyInput?.value || '0');
        });
      } else if (mode === 'delivery-dispatch') {
        form.querySelectorAll('input[name^="lines["][name$="[delivery_item_id]"]').forEach((idInput, idx) => {
          const qtyInput = form.querySelector(`[name="lines[${idx}][quantity]"]`);
          params.set(`lines[${idx}][delivery_item_id]`, idInput.value);
          params.set(`lines[${idx}][quantity]`, qtyInput?.value || '0');
        });
      } else if (mode === 'stb-receipt' || mode === 'delivery-receipt') {
        form.querySelectorAll('input[name^="lines["][name$="[line_id]"]').forEach((idInput, idx) => {
          const qtyInput = form.querySelector(`[name="lines[${idx}][quantity]"]`);
          params.set(`lines[${idx}][line_id]`, idInput.value);
          params.set(`lines[${idx}][quantity]`, qtyInput?.value || '0');
        });
      } else if (mode === 'sth-handover' || mode === 'sth-receipt') {
        const qty = form.querySelector('[name=quantity]')?.value || '';
        const notes = form.querySelector('[name=notes]')?.value || '';
        if (qty) params.set('quantity', qty);
        if (notes) params.set('notes', notes);
      } else if (mode !== 'stb-dispatch') {
        params.set('receiver', form.querySelector('[name=diterima_oleh]')?.value || '');
      }
      const prefix = mode === 'dispatch'
        ? 'contoh-serah-terima-'
        : (mode === 'agreement'
          ? 'contoh-kesepakatan-'
          : (mode === 'sth-handover'
            ? 'contoh-serah-hasil-'
            : (mode === 'sth-receipt'
              ? 'contoh-terima-hasil-'
              : (mode === 'material-issue' || mode === 'work-issue' || mode === 'stb-dispatch' || mode === 'delivery-dispatch'
                ? 'contoh-serah-bahan-'
                : (mode === 'stb-receipt' || mode === 'delivery-receipt' ? 'contoh-terima-bahan-' : 'contoh-penerimaan-')))));
      const filename = prefix + docNo + '.png';
      sampleBtn.disabled = true;
      try {
        const res = await fetch(sampleBaseUrl + '?' + params.toString(), { credentials: 'same-origin' });
        if (!res.ok) throw new Error('Gagal memuat contoh bukti.');
        const blob = await res.blob();
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = URL.createObjectURL(blob);
        if (fileInput && typeof DataTransfer !== 'undefined') {
          const dt = new DataTransfer();
          dt.items.add(new File([blob], filename, { type: 'image/png' }));
          fileInput.files = dt.files;
        }
        if (useSampleInput) useSampleInput.value = '1';
        renderPreview(objectUrl, filename, false, true);
        notifyLivePreview();
      } finally {
        sampleBtn.disabled = false;
      }
    };

    fileInput?.addEventListener('change', () => {
      if (syncingLivePreview) return;
      const file = fileInput.files?.[0];
      if (!file) { clearPreview(false); return; }
      if (objectUrl) URL.revokeObjectURL(objectUrl);
      objectUrl = URL.createObjectURL(file);
      if (useSampleInput) useSampleInput.value = '0';
      const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
      renderPreview(objectUrl, file.name, isPdf, false);
    });
    sampleBtn?.addEventListener('click', attachSample);
    replaceBtn?.addEventListener('click', () => fileInput?.click());
    removeBtn?.addEventListener('click', () => clearPreview(true));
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
    const status = document.getElementById('quick-role-status');
    const emailInput = document.querySelector('[name=email]');
    const passwordInput = document.querySelector('[name=password]');
    const allowedRoles = new Set(
      [...select.options]
        .filter(option => option.value && !option.disabled && !option.hidden)
        .map(option => option.value)
    );
    const getValidOption = () => {
      const option = select.selectedOptions[0];
      return option && option.value && !option.disabled && !option.hidden && allowedRoles.has(option.value)
        ? option
        : null;
    };
    const showStatus = (message, isError = false) => {
      if (!status) return;
      status.textContent = message;
      status.classList.toggle('field-error', isError);
      status.hidden = !message;
    };
    const syncState = () => {
      const option = getValidOption();
      select.dataset.empty = option ? 'false' : 'true';
      if (!option) select.selectedIndex = 0;
      return option;
    };
    syncState();
    select.addEventListener('change', () => {
      const option = syncState();
      if (!option) {
        showStatus('Pilih peran yang tersedia terlebih dahulu.', true);
        return;
      }
      if (emailInput) emailInput.value = option.value + '@paperbag.test';
      if (passwordInput) passwordInput.value = 'PaperbagDemo!2026';
      showStatus('Akun ' + option.textContent.trim() + ' siap digunakan. Klik Masuk ke aplikasi.');
    });
    select.addEventListener('keydown', e => {
      if (e.key !== 'Enter') return;
      const option = getValidOption();
      if (!option) {
        e.preventDefault();
        showStatus('Pilih peran yang tersedia terlebih dahulu.', true);
      }
    });
  });
  const getConfirmDialog = () => {
    let dialog = document.getElementById('app-confirm-dialog');
    if (dialog) return dialog;
    dialog = document.createElement('dialog');
    dialog.id = 'app-confirm-dialog';
    dialog.className = 'confirm-dialog';
    dialog.setAttribute('role', 'alertdialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-labelledby', 'app-confirm-title');
    dialog.setAttribute('aria-describedby', 'app-confirm-message');
    dialog.innerHTML = `
      <div class="confirm-dialog-card">
        <div class="confirm-dialog-head">
          <span class="confirm-dialog-icon" data-confirm-icon aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M9 12.5l2 2 4-4.5"/></svg>
          </span>
          <div class="confirm-dialog-copy">
            <h2 id="app-confirm-title" data-confirm-title>Konfirmasi tindakan</h2>
            <p id="app-confirm-message" data-confirm-message></p>
          </div>
        </div>
        <div class="confirm-dialog-actions">
          <button type="button" class="btn btn-outline" data-confirm-cancel>Batal</button>
          <button type="button" class="btn btn-primary" data-confirm-ok>Ya, lanjutkan</button>
        </div>
      </div>
    `;
    document.body.appendChild(dialog);
    return dialog;
  };

  const askConfirm = (message, { title, okLabel, danger } = {}) => new Promise(resolve => {
    const dialog = getConfirmDialog();
    const isDanger = danger ?? /\b(hapus|batalkan|batal|tolak|tutup sisa|rusak permanen)\b/i.test(message);
    const titleEl = dialog.querySelector('[data-confirm-title]');
    const msgEl = dialog.querySelector('[data-confirm-message]');
    const iconEl = dialog.querySelector('[data-confirm-icon]');
    const okBtn = dialog.querySelector('[data-confirm-ok]');
    const cancelBtn = dialog.querySelector('[data-confirm-cancel]');

    titleEl.textContent = title || (isDanger ? 'Konfirmasi perubahan' : 'Konfirmasi tindakan');
    msgEl.textContent = message;
    okBtn.textContent = okLabel || 'Ya, lanjutkan';
    okBtn.className = 'btn ' + (isDanger ? 'btn-danger' : 'btn-primary');
    iconEl.classList.toggle('is-danger', isDanger);
    iconEl.innerHTML = isDanger
      ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4m0 4h.01M10.3 3.9L1.8 18.4A2 2 0 003.5 21h17a2 2 0 001.7-2.6L13.7 3.9a2 2 0 00-3.4 0z"/></svg>'
      : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M9 12.5l2 2 4-4.5"/></svg>';

    let settled = false;
    const finish = accepted => {
      if (settled) return;
      settled = true;
      okBtn.removeEventListener('click', onOk);
      cancelBtn.removeEventListener('click', onCancel);
      dialog.removeEventListener('cancel', onDialogCancel);
      dialog.removeEventListener('click', onBackdrop);
      if (dialog.open) dialog.close();
      resolve(accepted);
    };
    const onOk = () => finish(true);
    const onCancel = () => finish(false);
    const onDialogCancel = e => { e.preventDefault(); finish(false); };
    const onBackdrop = e => { if (e.target === dialog) finish(false); };

    okBtn.addEventListener('click', onOk);
    cancelBtn.addEventListener('click', onCancel);
    dialog.addEventListener('cancel', onDialogCancel);
    dialog.addEventListener('click', onBackdrop);

    if (dialog.open) dialog.close();
    dialog.showModal();
    okBtn.focus();
  });

  document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', e => {
    if (e.submitter?.hasAttribute('data-print-preview')) return;
    if (form.dataset.confirmBypass === '1') {
      delete form.dataset.confirmBypass;
      return;
    }
    if (form.hasAttribute('data-submitting')) {
      e.preventDefault();
      return;
    }
    e.preventDefault();
    const submitter = e.submitter || null;
    const message = form.dataset.confirm;
    askConfirm(message, {
      title: form.dataset.confirmTitle || undefined,
      okLabel: form.dataset.confirmLabel || undefined,
      danger: form.dataset.confirmTone ? form.dataset.confirmTone === 'danger' : undefined,
    }).then(ok => {
      if (!ok) return;
      form.dataset.confirmBypass = '1';
      if (submitter && typeof form.requestSubmit === 'function') {
        form.requestSubmit(submitter);
      } else if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.submit();
      }
    });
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
    const syncEmpty = () => {
      const empty = el.querySelector('[data-empty-materials]');
      if (empty) empty.hidden = el.querySelectorAll('[data-line]').length > 0;
    };
    el.addEventListener('click', e => {
      const remove = e.target.closest('[data-remove-line]');
      const minLines = el.closest('[data-work-plan]') ? 0 : 1;
      if (remove && el.querySelectorAll('[data-line]').length > minLines) {
        remove.closest('[data-line]').remove();
        reindex(el);
        calculate();
        syncEmpty();
      }
      if (e.target.closest('[data-add-line]')) {
        const template = el.querySelector('template');
        const node = template.content.cloneNode(true);
        addSelectSearch(node);
        el.querySelector('[data-lines]').append(node);
        reindex(el);
        calculate();
        syncEmpty();
        el.dispatchEvent(new Event('rows-added', { bubbles: true }));
      }
    });
    syncEmpty();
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
      const rateInput = row.querySelector('[data-plan-rate-input]');
      const reserve = row.querySelector('[data-plan-reserve]');
      const perUnit = rateInput ? Number(rateInput.value || option?.dataset.rate || 0) : Number(option?.dataset.rate || 0);
      if (!perUnit || !target.checkValidity() || (reserve && !reserve.checkValidity())) return;
      const precision = Number(option?.dataset.precision || 1000);
      const divisor = 1_000_000_000 / precision;
      const base = Math.round(perUnit * 100_000) * Number(target.value);
      const reservePct = Number(reserve?.value !== '' ? reserve.value : (option?.dataset.reserve || 0));
      const factor = 10_000 + Math.round(reservePct * 100);
      const whole = Math.floor(base / divisor) * factor;
      const tail = Math.floor(((base % divisor) * factor + divisor - 1) / divisor);
      row.querySelector('[data-plan-quantity]').value = (whole + tail) / precision;
    };
    const refresh = row => {
      const option = row.querySelector('[data-plan-item]').selectedOptions[0];
      const quantity = row.querySelector('[data-plan-quantity]');
      const rateInput = row.querySelector('[data-plan-rate-input]');
      const reserve = row.querySelector('[data-plan-reserve]');
      const { unit, rate, step, note, available } = option?.dataset ?? {};
      if (reserve && !rateInput) reserve.disabled = !rate;
      quantity.step = step || '0.001';
      quantity.min = quantity.step;
      const unitEl = row.querySelector('[data-plan-unit]');
      if (unitEl) unitEl.textContent = unit || '—';
      const stockEl = row.querySelector('[data-plan-stock]');
      const missingEl = row.querySelector('[data-plan-missing]');
      const status = row.querySelector('[data-plan-status]');
      const rateDisplay = row.querySelector('[data-plan-rate]');
      if (rateDisplay) rateDisplay.textContent = rate ? rateFormat.format(rate) + ' ' + unit : '—';
      const noteEl = row.querySelector('[data-plan-note]');
      if (noteEl) noteEl.textContent = note || '';
      if (stockEl || missingEl || status) {
        const stock = Number(available || 0);
        const missing = Math.max(0, Math.round((Number(quantity.value) - stock) * 1000) / 1000);
        if (stockEl) stockEl.textContent = unit ? amount.format(stock) + ' ' + unit : '—';
        if (missingEl) missingEl.textContent = unit ? amount.format(missing) + ' ' + unit : '—';
        if (status) {
          const tone = !unit ? 'gray' : stock <= 0 ? 'red' : missing ? 'yellow' : 'green';
          status.className = 'badge badge-' + tone;
          status.lastChild.textContent = { gray: '—', red: 'Habis', yellow: 'Kurang', green: 'Cukup' }[tone];
        }
      }
    };
    const refreshAll = () => list.querySelectorAll('[data-line]').forEach(refresh);
    workPlan.addEventListener('input', event => {
      if (event.target === target) {
        list.querySelectorAll('[data-use-standard]').forEach(useStandard);
        refreshAll();
      }
      if (event.target.matches('[data-plan-quantity], [data-plan-reserve], [data-plan-rate-input]')) {
        const row = event.target.closest('[data-line]');
        if (event.target.matches('[data-plan-reserve], [data-plan-rate-input]')) {
          row.setAttribute('data-use-standard', '');
          useStandard(row);
        } else row.removeAttribute('data-use-standard');
        refresh(row);
      }
    });
    list.addEventListener('change', event => {
      if (!event.target.matches('[data-plan-item]')) return;
      const row = event.target.closest('[data-line]');
      const opt = event.target.selectedOptions[0];
      row.querySelector('[data-plan-quantity]').value = '';
      const rateInput = row.querySelector('[data-plan-rate-input]');
      if (rateInput) rateInput.value = opt?.dataset.rate || '';
      const reserve = row.querySelector('[data-plan-reserve]');
      if (reserve) reserve.value = opt?.dataset.reserve || '';
      row.toggleAttribute('data-use-standard', Boolean(opt?.dataset.rate));
      refresh(row);
      useStandard(row);
      refresh(row);
    });
    workPlan.addEventListener('rows-added', refreshAll);
    workPlan.querySelector('[data-use-recommendation]')?.addEventListener('click', () => {
      const recTemplate = workPlan.querySelector('template[data-bom-recommendation-template]');
      list.replaceChildren();
      if (recTemplate) {
        const fragment = recTemplate.content.cloneNode(true);
        addSelectSearch(fragment);
        fragment.querySelectorAll('[data-line]').forEach(row => {
          row.setAttribute('data-use-standard', '');
          refresh(row);
          useStandard(row);
          refresh(row);
        });
        list.append(fragment);
      } else {
        const options = template.content.querySelectorAll('[data-plan-item] option[data-rate]');
        for (const option of options) {
          const node = template.content.cloneNode(true);
          addSelectSearch(node);
          const row = node.querySelector('[data-line]');
          row.querySelector('[data-plan-item]').value = option.value;
          const rateInput = row.querySelector('[data-plan-rate-input]');
          if (rateInput) rateInput.value = option.dataset.rate;
          row.querySelector('[data-plan-reserve]').value = option.dataset.reserve;
          row.setAttribute('data-use-standard', '');
          refresh(row);
          useStandard(row);
          refresh(row);
          list.append(node);
        }
      }
      const empty = workPlan.querySelector('[data-empty-materials]');
      if (empty) empty.hidden = list.querySelectorAll('[data-line]').length > 0;
      reindex(list);
    });
    workPlan.addEventListener('submit', event => {
      if (list.querySelectorAll('[data-line]').length === 0) {
        event.preventDefault();
        event.stopImmediatePropagation();
        const empty = workPlan.querySelector('[data-empty-materials]');
        empty?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        (workPlan.querySelector('[data-use-recommendation]') || workPlan.querySelector('[data-add-line]'))?.focus();
      }
    }, true);
    workPlan.querySelector('[data-adjust-materials]')?.addEventListener('click', () => list.querySelector('[data-plan-rate-input], [data-plan-quantity]')?.focus());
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
  let syncHandleVisibility = () => {};
  if (orderForm) {
    const reference = orderForm.querySelector('[data-catalog-reference]');
    const specGrid = orderForm.querySelector('[data-custom-spec-grid]');
    const categorySelect = orderForm.querySelector('[data-spec-category]');
    const materialSelect = orderForm.querySelector('[data-spec-material]');
    const grammageSelect = orderForm.querySelector('[data-spec-grammage]');
    const handleWrap = orderForm.querySelector('[data-custom-handle-field]');
    const noHandleNote = orderForm.querySelector('[data-no-handle-note]');
    const handleSelect = orderForm.querySelector('#custom-handle');
    const getTypeMeta = () => {
      try { return JSON.parse(specGrid?.dataset.materialTypeMeta || '{}'); } catch { return {}; }
    };
    const syncMaterialsByCategory = () => {
      if (!categorySelect || !materialSelect || !specGrid) return;
      const cat = categorySelect.value;
      const meta = getTypeMeta();
      const map = (() => { try { return JSON.parse(specGrid.dataset.materialGrammages || '{}'); } catch { return {}; } })();
      const current = materialSelect.value;
      const entries = Object.keys(map).filter(name => !cat || (meta[name]?.category === cat));
      materialSelect.innerHTML = '';
      const placeholder = document.createElement('option');
      placeholder.value = '';
      placeholder.textContent = 'Pilih bahan';
      materialSelect.append(placeholder);
      for (const name of entries) {
        const opt = document.createElement('option');
        opt.value = name;
        opt.textContent = name;
        const mCat = meta[name]?.category || 'paper';
        opt.dataset.category = mCat;
        opt.dataset.usesHandle = mCat === 'packaging' ? '0' : '1';
        if (name === current) opt.selected = true;
        materialSelect.append(opt);
      }
      if (entries.length === 1) {
        materialSelect.value = entries[0];
      } else if (current && !entries.includes(current)) {
        materialSelect.value = '';
      }
    };
    const syncGrammageOptions = () => {
      if (!materialSelect || !grammageSelect || !specGrid) return;
      let map = {};
      try { map = JSON.parse(specGrid.dataset.materialGrammages || '{}'); } catch {}
      const mat = materialSelect.value;
      const gsms = Array.isArray(map[mat])
        ? map[mat]
        : [...new Set(Object.values(map).flat())].sort((a, b) => a - b);
      const current = grammageSelect.value;
      grammageSelect.innerHTML = '';
      const placeholder = document.createElement('option');
      placeholder.value = '';
      placeholder.textContent = mat ? 'Pilih gramatur' : 'Pilih bahan dahulu';
      grammageSelect.append(placeholder);
      for (const gsm of gsms) {
        const opt = document.createElement('option');
        opt.value = String(gsm);
        opt.textContent = gsm + ' gsm';
        if (String(gsm) === current) opt.selected = true;
        grammageSelect.append(opt);
      }
      if (mat && gsms.length === 1) {
        grammageSelect.value = String(gsms[0]);
      } else if (!mat) {
        grammageSelect.value = '';
      }
    };
    if (categorySelect && materialSelect) {
      categorySelect.addEventListener('change', () => {
        syncMaterialsByCategory();
        syncGrammageOptions();
        syncHandleVisibility();
      });
    }
    if (materialSelect && grammageSelect) {
      materialSelect.addEventListener('change', () => {
        syncGrammageOptions();
        syncHandleVisibility();
      });
      syncGrammageOptions();
    }
    syncHandleVisibility = () => {
      if (!handleWrap || !handleSelect) return;
      const catNoHandle = categorySelect?.value === 'packaging';
      const refNoHandle = reference?.selectedOptions[0]?.dataset.usesHandle === '0';
      const matNoHandle = materialSelect?.selectedOptions[0]?.dataset.usesHandle === '0';
      const usesHandle = !(catNoHandle || refNoHandle || matNoHandle);
      const customActive = (orderForm.querySelector('[name=type]:checked')?.value || 'ready') === 'custom';
      handleWrap.hidden = !usesHandle;
      if (noHandleNote) noHandleNote.hidden = usesHandle;
      if (!customActive) {
        handleSelect.disabled = true;
        handleSelect.required = false;
        return;
      }
      if (usesHandle) {
        handleSelect.disabled = false;
        handleSelect.required = true;
      } else {
        handleSelect.disabled = true;
        handleSelect.required = false;
      }
    };
    if (reference) {
      const specification = () => JSON.parse(reference.selectedOptions[0]?.dataset.specification || '{}');
      const appliedValues = new Map();
      const specificationFields = [...orderForm.querySelectorAll('[name^="specification["]')];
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
          let nextValue = value;
          if (field.tagName === 'SELECT') {
            if (field === grammageSelect) syncGrammageOptions();
            const option = value
              ? [...field.options].find(choice => choice.value.toLocaleLowerCase('id-ID') === value.toLocaleLowerCase('id-ID'))
              : null;
            if (option) {
              nextValue = option.value;
            } else if (value) {
              const dynamic = document.createElement('option');
              dynamic.value = value;
              dynamic.textContent = field === grammageSelect ? value + ' gsm' : value;
              dynamic.dataset.fromReference = '1';
              field.append(dynamic);
              nextValue = value;
            } else {
              nextValue = '';
            }
          }
          field.value = nextValue;
          appliedValues.set(field, nextValue);
          if (field === materialSelect) syncGrammageOptions();
        }
        syncHandleVisibility();
      };
      reference.addEventListener('change', () => applyReference(Boolean(reference.value)));
      if (orderForm.dataset.restoredOrder === '1') {
        syncHandleVisibility();
      } else {
        applyReference(false);
      }
    }
    orderForm.addEventListener('change', e => {
      if (e.target.name === 'type') syncHandleVisibility();
    });

    // Unified Design Reference uploader (multi-file JPG/PNG/PDF + Expo samples)
    const refUploader = orderForm.querySelector('[data-design-ref-uploader]');
    if (refUploader) {
      const fileInput = refUploader.querySelector('[data-design-ref-input]');
      const replaceInput = refUploader.querySelector('[data-design-ref-replace-input]');
      const sampleInputsWrap = refUploader.querySelector('[data-design-ref-sample-inputs]');
      const listEl = refUploader.querySelector('[data-design-ref-list]');
      const sampleDialog = document.getElementById('dialog-design-samples');
      const MAX_FILES = 6;
      const ALLOWED_MIMES = new Set(['image/jpeg', 'image/png', 'application/pdf']);
      const uploadedFiles = []; // { file: File, url: string | null }
      const selectedSamples = []; // { key: string, label: string, url: string, filename: string }
      let replaceTarget = null; // { kind: 'upload'|'sample', index: number }

      const syncFileInput = () => {
        if (!fileInput || typeof DataTransfer === 'undefined') return;
        const dt = new DataTransfer();
        uploadedFiles.forEach(entry => dt.items.add(entry.file));
        fileInput.files = dt.files;
      };

      const syncSampleInputs = () => {
        if (!sampleInputsWrap) return;
        sampleInputsWrap.replaceChildren();
        selectedSamples.forEach(sample => {
          const hidden = document.createElement('input');
          hidden.type = 'hidden';
          hidden.name = 'sample_references[]';
          hidden.value = sample.key;
          hidden.disabled = (orderForm.querySelector('[name=type]:checked')?.value || 'ready') !== 'custom';
          sampleInputsWrap.append(hidden);
        });
      };

      const makeCard = ({ thumbUrl, isPdf, name, badge, onReplace, onRemove }) => {
        const card = document.createElement('figure');
        card.className = 'design-ref-card';
        const thumb = document.createElement(thumbUrl ? 'a' : 'div');
        thumb.className = 'design-ref-thumb' + (isPdf ? ' is-pdf' : '');
        if (thumbUrl) {
          thumb.href = thumbUrl;
          thumb.target = '_blank';
          thumb.rel = 'noopener';
        }
        if (isPdf) {
          const tag = document.createElement('span');
          tag.textContent = 'PDF';
          thumb.append(tag);
        } else if (thumbUrl) {
          const img = document.createElement('img');
          img.src = thumbUrl;
          img.alt = name;
          thumb.append(img);
        }
        const cap = document.createElement('figcaption');
        const label = document.createElement('span');
        label.className = 'design-ref-name';
        label.textContent = name;
        label.title = name;
        cap.append(label);
        if (badge) {
          const b = document.createElement('span');
          b.className = 'badge badge-yellow';
          b.textContent = badge;
          cap.append(b);
        }
        const links = document.createElement('div');
        links.className = 'design-ref-card-links';
        const btnReplace = document.createElement('button');
        btnReplace.type = 'button';
        btnReplace.className = 'btn-link';
        btnReplace.textContent = 'Ganti';
        btnReplace.addEventListener('click', onReplace);
        const btnRemove = document.createElement('button');
        btnRemove.type = 'button';
        btnRemove.className = 'btn-link text-red';
        btnRemove.textContent = 'Hapus';
        btnRemove.addEventListener('click', onRemove);
        links.append(btnReplace, btnRemove);
        cap.append(links);
        card.append(thumb, cap);
        return card;
      };

      const renderRefs = () => {
        syncFileInput();
        syncSampleInputs();
        listEl.replaceChildren();
        uploadedFiles.forEach((entry, index) => {
          listEl.append(makeCard({
            thumbUrl: entry.url,
            isPdf: entry.file.type === 'application/pdf' || /\.pdf$/i.test(entry.file.name),
            name: entry.file.name,
            badge: null,
            onReplace: () => {
              replaceTarget = { kind: 'upload', index };
              replaceInput.value = '';
              replaceInput.click();
            },
            onRemove: () => {
              if (entry.url) URL.revokeObjectURL(entry.url);
              uploadedFiles.splice(index, 1);
              renderRefs();
            },
          }));
        });
        selectedSamples.forEach((sample, index) => {
          listEl.append(makeCard({
            thumbUrl: sample.url,
            isPdf: false,
            name: sample.label,
            badge: 'Contoh referensi',
            onReplace: () => {
              replaceTarget = { kind: 'sample', index };
              sampleDialog?.showModal();
            },
            onRemove: () => {
              selectedSamples.splice(index, 1);
              renderRefs();
            },
          }));
        });
        listEl.hidden = uploadedFiles.length === 0 && selectedSamples.length === 0;
      };

      const isAllowedFile = file => ALLOWED_MIMES.has(file.type) || /\.(jpe?g|png|pdf)$/i.test(file.name);

      fileInput?.addEventListener('change', () => {
        const incoming = [...(fileInput.files || [])].filter(isAllowedFile);
        for (const file of incoming) {
          if (uploadedFiles.length + selectedSamples.length >= MAX_FILES) break;
          const url = URL.createObjectURL(file);
          uploadedFiles.push({ file, url });
        }
        renderRefs();
      });

      replaceInput?.addEventListener('change', () => {
        const file = replaceInput.files?.[0];
        if (!file || !isAllowedFile(file) || !replaceTarget) return;
        const url = URL.createObjectURL(file);
        if (replaceTarget.kind === 'upload') {
          const old = uploadedFiles[replaceTarget.index];
          if (old?.url) URL.revokeObjectURL(old.url);
          uploadedFiles[replaceTarget.index] = { file, url };
        } else {
          selectedSamples.splice(replaceTarget.index, 1);
          uploadedFiles.push({ file, url });
        }
        replaceTarget = null;
        renderRefs();
      });

      sampleDialog?.querySelectorAll('[data-pick-design-sample]').forEach(btn => {
        btn.addEventListener('click', () => {
          const item = {
            key: btn.dataset.pickDesignSample,
            label: btn.dataset.sampleLabel,
            url: btn.dataset.sampleUrl,
            filename: btn.dataset.sampleFilename,
          };
          if (replaceTarget?.kind === 'sample') {
            const exists = selectedSamples.findIndex((s, i) => s.key === item.key && i !== replaceTarget.index);
            if (exists === -1) selectedSamples[replaceTarget.index] = item;
            replaceTarget = null;
          } else if (!selectedSamples.some(s => s.key === item.key)) {
            if (uploadedFiles.length + selectedSamples.length < MAX_FILES) {
              selectedSamples.push(item);
            }
          }
          renderRefs();
          sampleDialog.close();
        });
      });

      orderForm.addEventListener('change', e => {
        if (e.target.name === 'type') syncSampleInputs();
      });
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
  const formatIdDate = iso => {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return 'Pilih estimasi tanggal selesai';
    const [y, m, d] = iso.split('-');
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return `${d} ${months[Number(m) - 1] || m} ${y}`;
  };
  function syncOrderDateField(form, fixedType = null) {
    const wrap = form.querySelector('[data-order-date-field]');
    if (!wrap) return;
    const nativeInput = wrap.querySelector('[data-order-date-native]') || wrap.querySelector('[name="due_date"]');
    const calInput = wrap.querySelector('[data-sales-cal-input]');
    const calTrigger = wrap.querySelector('[data-sales-cal-trigger]');
    const calLabel = wrap.querySelector('[data-sales-cal-label]');
    const fieldLabelEl = wrap.querySelector('[data-date-field-label]');
    const labelEl = wrap.querySelector('[data-date-label]');
    const reqEl = wrap.querySelector('[data-date-required]');
    const hintEl = wrap.querySelector('[data-date-hint]');
    if (!nativeInput) return;

    const type = fixedType || wrap.dataset.fixedType || form.querySelector('[name=type]:checked')?.value || 'ready';
    const method = form.querySelector('[name=delivery_method]')?.value || 'pickup';
    const mode = type === 'custom' ? 'custom' : (method === 'delivery' ? 'delivery' : 'pickup');
    const useCustomPicker = mode === 'custom' && Boolean(calInput && calTrigger);
    const prevMode = wrap.dataset.lastMode || '';

    if (!nativeInput.dataset.dateListenerBound) {
      nativeInput.dataset.dateListenerBound = '1';
      nativeInput.addEventListener('input', () => { wrap.dataset.userEdited = '1'; });
      nativeInput.addEventListener('change', () => { wrap.dataset.userEdited = '1'; });
    }

    const meta = {
      custom: {
        label: 'Estimasi target selesai',
        required: true,
        hint: 'Estimasi awal H+7; jadwal pasti menunggu Kepala Produksi dan diperbarui pada pesanan & nota.',
        defaultVal: wrap.dataset.defaultCustom || '',
      },
      delivery: {
        label: 'Rencana pengiriman',
        required: true,
        hint: 'Default H+1, dapat diubah.',
        defaultVal: wrap.dataset.defaultDelivery || '',
      },
      pickup: {
        label: 'Rencana pengambilan',
        required: true,
        hint: 'Wajib diisi sesuai pilihan pelanggan.',
        defaultVal: '',
      },
    }[mode];

    if (labelEl) labelEl.textContent = meta.label;
    if (reqEl) reqEl.hidden = !meta.required;
    if (hintEl) hintEl.textContent = meta.hint;

    const activeInput = useCustomPicker ? calInput : nativeInput;
    const inactiveInput = useCustomPicker ? nativeInput : calInput;

    if (inactiveInput) {
      if (!inactiveInput.value && activeInput.value) inactiveInput.value = activeInput.value;
      inactiveInput.disabled = true;
      inactiveInput.required = false;
    }
    activeInput.disabled = false;
    activeInput.required = !useCustomPicker && meta.required;
    nativeInput.hidden = useCustomPicker;
    if (calTrigger) calTrigger.hidden = !useCustomPicker;
    if (fieldLabelEl && fieldLabelEl.dataset.baseId) {
      fieldLabelEl.htmlFor = useCustomPicker ? `${fieldLabelEl.dataset.baseId}-trigger` : fieldLabelEl.dataset.baseId;
    }

    if (prevMode !== mode) {
      const userEdited = wrap.dataset.userEdited === '1';
      if (mode === 'pickup') {
        if (!userEdited) activeInput.value = '';
      } else if (!activeInput.value || !userEdited) {
        activeInput.value = meta.defaultVal;
        wrap.dataset.userEdited = '0';
      }
      wrap.dataset.lastMode = mode;
    }

    if (calLabel && calInput) {
      calLabel.textContent = formatIdDate(calInput.value);
    }
  }
  function updateShipping(form, subtotal) {
    const shipping = form.querySelector('[data-shipping-fields]');
    const policy = JSON.parse(shipping.dataset.policy);
    const method = shipping.querySelector('[name=delivery_method]').value;
    const address = shipping.querySelector('[name=address]');
    const fee = shipping.querySelector('[name=ongkos_kirim]');
    const free = method === 'delivery' && policy.gratis_ongkir && subtotal >= policy.minimum_belanja_gratis;
    const charged = method === 'delivery' && !free;
    shipping.querySelector('[data-shipping-address]').hidden = address.disabled = method === 'pickup';
    address.required = method === 'delivery';
    shipping.querySelector('[data-shipping-charge]').hidden = fee.disabled = !charged;
    fee.required = charged;
    fee.min = charged ? policy.minimum_antar : 0;
    shipping.querySelector('[data-shipping-hint]').textContent = free ? 'Pesanan memenuhi kebijakan gratis ongkir.'
      : method === 'delivery' ? 'Minimum antar perusahaan ' + currency(policy.minimum_antar) + '. Ongkir dibayar saat pelunasan.' : '';
    return charged ? Number(fee.value || 0) : 0;
  }
  function calculate() {
    if (!orderForm) return;
    const type = orderForm.querySelector('[name=type]:checked')?.value || 'ready';
    const title = orderForm.elements.title;
    const customer = orderForm.elements.customer_id.selectedOptions[0];
    const product = type === 'custom'
      ? orderForm.querySelector('[data-catalog-reference]')?.selectedOptions[0]?.dataset.productName
      : [...orderForm.querySelectorAll('[data-ready-product]')].map(select => select.selectedOptions[0]).find(option => option?.value)?.textContent.trim();
    const suggestion = (product || (customer?.value ? 'Pesanan ' + (type === 'custom' ? 'Custom' : 'Ready Stock') + ' - ' + customer.textContent.trim() : '')).slice(0, 150);
    if (suggestion !== suggestedOrderTitle && (!title.value.trim() || title.value === suggestedOrderTitle)) title.value = suggestion;
    suggestedOrderTitle = suggestion;
    orderForm.querySelectorAll('[data-order-type]').forEach(section => {
      const active = section.dataset.orderType === type; section.hidden = !active;
      section.querySelectorAll('input,select,textarea').forEach(input => input.disabled = !active);
    });
    syncHandleVisibility();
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
    syncOrderDateField(orderForm, type);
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
    const minimum = type === 'custom' ? Math.floor(bill / 100) * deposit + Math.ceil(bill % 100 * deposit / 100) : bill;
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
  const salesCapCal = document.querySelector('[data-sales-cap-calendar]');
  if (salesCapCal) {
    const months = Array.from(salesCapCal.querySelectorAll('[data-sales-cap-month]'));
    const prevBtn = salesCapCal.querySelector('[data-sales-cap-prev]');
    const nextBtn = salesCapCal.querySelector('[data-sales-cap-next]');
    const monthLabelEl = salesCapCal.querySelector('[data-sales-cap-month-label]');
    const calInput = document.querySelector('[data-sales-cal-input]');
    const calTrigger = document.querySelector('[data-sales-cal-trigger]');
    const calLabel = document.querySelector('[data-sales-cal-label]');
    const dueWrap = calInput?.closest('[data-order-date-field]');
    let monthIdx = 0;

    const showMonth = idx => {
      monthIdx = Math.max(0, Math.min(months.length - 1, idx));
      months.forEach((m, i) => { m.hidden = i !== monthIdx; });
      if (prevBtn) prevBtn.disabled = monthIdx === 0;
      if (nextBtn) nextBtn.disabled = monthIdx >= months.length - 1;
      if (monthLabelEl && months[monthIdx]) monthLabelEl.textContent = months[monthIdx].dataset.monthLabel || '';
    };
    prevBtn?.addEventListener('click', () => showMonth(monthIdx - 1));
    nextBtn?.addEventListener('click', () => showMonth(monthIdx + 1));

    const syncSelectedCapDay = () => {
      const val = calInput?.value || '';
      salesCapCal.querySelectorAll('[data-sales-cap-date]').forEach(btn => {
        btn.classList.toggle('is-selected', Boolean(val) && btn.dataset.salesCapDate === val);
      });
    };
    salesCapCal.querySelectorAll('[data-sales-cap-date]').forEach(btn => {
      btn.addEventListener('click', () => {
        if (!calInput || btn.disabled) return;
        calInput.value = btn.dataset.salesCapDate;
        if (calLabel) calLabel.textContent = formatIdDate(calInput.value);
        if (dueWrap) dueWrap.dataset.userEdited = '1';
        syncSelectedCapDay();
        salesCapCal.closest('dialog')?.close();
      });
    });
    calTrigger?.addEventListener('click', () => {
      const val = calInput?.value || '';
      const targetIdx = months.findIndex(m => Boolean(val) && m.querySelector(`[data-sales-cap-date="${val}"]:not(.is-outside)`));
      showMonth(targetIdx >= 0 ? targetIdx : 0);
      syncSelectedCapDay();
    });
    showMonth(0);
    syncSelectedCapDay();
  }
  document.querySelector('[data-customer-select]')?.addEventListener('change', e => {
    const field = document.querySelector('[name=address]'); if (field) field.value = e.target.selectedOptions[0]?.dataset.address || '';
  });
  const revision = document.querySelector('[data-shipping-revision]');
  if (revision) {
    const preview = () => {
      const subtotal = Number(revision.dataset.subtotal);
      const fee = updateShipping(revision, subtotal);
      syncOrderDateField(revision);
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

  document.querySelectorAll('[data-revise-custom-form]').forEach(form => {
    const grid = form.querySelector('[data-custom-spec-grid]');
    const matSel = form.querySelector('[data-spec-material]');
    const gsmSel = form.querySelector('[data-spec-grammage]');
    if (!grid || !matSel || !gsmSel) return;
    let map = {};
    try { map = JSON.parse(grid.dataset.materialGrammages || '{}'); } catch {}
    const syncRevGsm = () => {
      const mat = matSel.value;
      const gsms = Array.isArray(map[mat])
        ? map[mat]
        : [...new Set(Object.values(map).flat())].sort((a, b) => a - b);
      const current = gsmSel.value;
      gsmSel.innerHTML = '';
      const placeholder = document.createElement('option');
      placeholder.value = '';
      placeholder.textContent = mat ? 'Pilih gramatur' : 'Pilih bahan dahulu';
      gsmSel.append(placeholder);
      for (const gsm of gsms) {
        const opt = document.createElement('option');
        opt.value = String(gsm);
        opt.textContent = gsm + ' gsm';
        if (String(gsm) === current) opt.selected = true;
        gsmSel.append(opt);
      }
      if (mat && gsms.length === 1) gsmSel.value = String(gsms[0]);
    };
    matSel.addEventListener('change', syncRevGsm);
  });

  const matForm = document.querySelector('[data-material-master-form]');
  if (matForm) {
    let types = {};
    try { types = JSON.parse(matForm.dataset.materialTypes || '{}'); } catch {}
    const isNew = matForm.dataset.isNew === '1';
    const typeSel = matForm.querySelector('[data-mat-type]');
    const gsmWrap = matForm.querySelector('[data-mat-grammage-wrap]');
    const gsmInput = matForm.querySelector('[data-mat-grammage]');
    const unitDisplay = matForm.querySelector('[data-mat-unit-display]');
    const unitInput = matForm.querySelector('[data-mat-unit-input]');
    const nameInput = matForm.querySelector('[data-mat-name]');
    let lastAutoName = nameInput?.value || '';
    const syncMatForm = (updateName = false) => {
      const t = typeSel?.value || '';
      const meta = types[t];
      if (!meta) {
        if (gsmWrap) gsmWrap.hidden = true;
        if (gsmInput) gsmInput.required = false;
        return;
      }
      if (gsmWrap) gsmWrap.hidden = !meta.has_grammage;
      if (gsmInput) {
        gsmInput.required = meta.has_grammage;
        if (!meta.has_grammage) gsmInput.value = '';
      }
      if (isNew) {
        if (unitDisplay) unitDisplay.value = meta.unit;
        if (unitInput) unitInput.value = meta.unit;
      }
      if (updateName && nameInput && (nameInput.value === '' || nameInput.value === lastAutoName)) {
        const gsmVal = meta.has_grammage && gsmInput?.value ? ' ' + gsmInput.value + ' gsm' : '';
        lastAutoName = meta.prefix + gsmVal;
        nameInput.value = lastAutoName;
      }
    };
    typeSel?.addEventListener('change', () => syncMatForm(true));
    gsmInput?.addEventListener('input', () => syncMatForm(true));
    syncMatForm(false);
  }

  const poForm = document.querySelector('[data-purchase-form]');
  if (poForm) {
    const formatRp = value => 'Rp' + Math.round(value || 0).toLocaleString('id-ID');
    const recalcPo = () => {
      let total = 0;
      poForm.querySelectorAll('[data-lines] [data-line]').forEach(row => {
        const qty = parseFloat(row.querySelector('[data-po-qty]')?.value || '0') || 0;
        const price = parseFloat(row.querySelector('[data-po-price]')?.value || '0') || 0;
        const sub = qty > 0 && price > 0 ? Math.round(qty * price) : 0;
        total += sub;
        const subEl = row.querySelector('[data-po-subtotal]');
        if (subEl) subEl.textContent = formatRp(sub);
      });
      const totalEl = poForm.querySelector('[data-po-total]');
      if (totalEl) totalEl.textContent = formatRp(total);
    };
    poForm.addEventListener('input', e => {
      if (e.target.matches('[data-po-qty], [data-po-price]')) recalcPo();
    });
    poForm.addEventListener('change', recalcPo);
    poForm.addEventListener('click', e => {
      if (e.target.closest('[data-add-line], [data-remove-line]')) setTimeout(recalcPo, 0);
    });
    recalcPo();
  }

  const spkSched = document.querySelector('[data-spk-scheduler]');
  if (spkSched) {
    const form = spkSched.closest('form');
    const previewUrl = spkSched.dataset.previewUrl;
    const orderType = spkSched.dataset.orderType || 'restock';
    const category = spkSched.dataset.category || 'paperbag';
    const customerDue = spkSched.dataset.customerDue || '';
    const qtyInput = form?.querySelector('[name="quantity"]');
    const startInput = spkSched.querySelector('[data-spk-start-input]');
    const startLabel = spkSched.querySelector('[data-spk-start-label]');
    const matDueInput = spkSched.querySelector('[data-spk-mat-due]');
    const matDueLabel = spkSched.querySelector('[data-spk-mat-label]');
    const matDueNote = spkSched.querySelector('[data-spk-mat-note]');
    const readyInput = spkSched.querySelector('[data-spk-ready-input]');
    const resInput = spkSched.querySelector('[data-spk-resource]');
    const otInput = spkSched.querySelector('[data-spk-overtime]');
    const openBtn = spkSched.querySelector('[data-spk-cal-open]');
    const planBox = spkSched.querySelector('[data-spk-plan-box]');
    const planStart = spkSched.querySelector('[data-plan-start]');
    const planReady = spkSched.querySelector('[data-plan-ready]');
    const planAllocs = spkSched.querySelector('[data-plan-allocations]');
    const planWarn = spkSched.querySelector('[data-plan-due-warning]');
    const otWrap = spkSched.querySelector('[data-plan-overtime-wrap]');
    const otNote = spkSched.querySelector('[data-plan-overtime-note]');

    const dlg = document.getElementById('dialog-spk-calendar');
    const calLabel = dlg?.querySelector('[data-spk-cal-label]');
    const calGrid = dlg?.querySelector('[data-spk-cal-grid]');
    const navBtns = dlg ? [...dlg.querySelectorAll('[data-spk-cal-nav]')] : [];

    let currentMonth = spkSched.dataset.currentMonth || '';
    let reqSeq = 0;

    const fmtNum = n => Math.round(Number(n) || 0).toLocaleString('id-ID');

    const renderCalendar = data => {
      if (!calGrid || !data?.days) return;
      currentMonth = data.month;
      if (calLabel) calLabel.textContent = data.month_label;
      if (navBtns[0]) navBtns[0].dataset.spkCalNav = data.prev_month;
      if (navBtns[1]) navBtns[1].dataset.spkCalNav = data.next_month;

      calGrid.innerHTML = '';
      data.days.forEach(d => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = `month-day-cell spk-cal-day is-${d.tone}${d.in_month ? '' : ' is-outside'}${d.is_today ? ' is-today' : ''}${d.date === startInput?.value ? ' is-selected' : ''}`;
        btn.dataset.pickDate = d.date;
        btn.disabled = !d.selectable;

        const top = document.createElement('div');
        top.className = 'week-day-top';
        const num = document.createElement('span');
        num.className = 'month-day-num';
        num.textContent = d.day_num;
        top.append(num);
        if (d.is_today) {
          const dot = document.createElement('span');
          dot.className = 'week-today-dot';
          dot.textContent = 'Hari ini';
          top.append(dot);
        } else if (d.selectable && d.used_qty > 0) {
          const rem = document.createElement('span');
          rem.className = 'month-spk-dot';
          rem.textContent = 'Sisa ' + fmtNum(d.remaining_qty);
          top.append(rem);
        }
        btn.append(top);

        if (!d.is_working) {
          const txt = document.createElement('span');
          txt.className = 'month-cap-text is-holiday';
          txt.textContent = 'Libur';
          btn.append(txt);
        } else {
          const txt = document.createElement('strong');
          txt.className = 'month-cap-text tabular-nums';
          txt.textContent = `${fmtNum(d.used_qty)} / ${fmtNum(d.daily_capacity)}`;
          btn.append(txt);
        }
        calGrid.append(btn);
      });
    };

    const applyPlan = plan => {
      if (!plan) return;
      if (startInput) startInput.value = plan.start_date;
      if (matDueInput) matDueInput.value = plan.material_due_date || plan.start_date;
      if (matDueLabel && plan.material_due_label) matDueLabel.textContent = plan.material_due_label;
      if (matDueNote && plan.material_due_note) matDueNote.textContent = plan.material_due_note;
      if (startLabel) startLabel.textContent = plan.start_label;
      if (readyInput) {
        readyInput.min = plan.ready_date;
        readyInput.value = plan.ready_date;
      }
      if (planStart) planStart.textContent = plan.start_label;
      if (planReady) planReady.textContent = plan.ready_label;
      if (planAllocs) {
        planAllocs.innerHTML = '';
        (plan.allocations || []).forEach(a => {
          const chip = document.createElement('span');
          chip.className = 'alloc-chip' + (a.overtime_qty > 0 ? ' is-overtime' : '');
          chip.textContent = `${a.label}: ${fmtNum(a.quantity)} pcs` + (a.overtime_qty > 0 ? ` (+${fmtNum(a.overtime_qty)} OT)` : '');
          planAllocs.append(chip);
        });
      }
      if (planWarn) planWarn.hidden = !plan.exceeds_customer_due;
      if (planBox) {
        planBox.hidden = !plan.exceeds_customer_due && !plan.needs_overtime;
        planBox.classList.toggle('is-warning', !!plan.exceeds_customer_due);
      }
      if (otWrap) {
        const showOt = !!plan.needs_overtime;
        otWrap.hidden = !showOt;
        if (!showOt && otInput) otInput.checked = false;
        if (otNote) {
          otNote.textContent = plan.overtime_recommendation
            ? `Rekomendasi lembur opsional: +${fmtNum(plan.overtime_recommendation.overtime_qty)} pcs pada ${plan.overtime_recommendation.date_label}.`
            : (plan.uses_overtime ? `Lembur disetujui: +${fmtNum(plan.total_overtime_qty)} pcs.` : '');
        }
      }
    };

    const fetchPreview = async (monthOverride = null, keepReady = false) => {
      if (!previewUrl) return;
      const mySeq = ++reqSeq;
      const params = new URLSearchParams({
        quantity: String(Math.max(1, parseInt(qtyInput?.value || '1', 10) || 1)),
        start_date: startInput?.value || '',
        category,
        type: orderType,
        allow_overtime: otInput?.checked ? '1' : '0',
      });
      if (resInput?.value) params.set('resource_id', resInput.value);
      if (customerDue) params.set('customer_due_date', customerDue);
      if (monthOverride || currentMonth) params.set('month', monthOverride || currentMonth);

      try {
        const res = await fetch(`${previewUrl}?${params.toString()}`, { headers: { Accept: 'application/json' } });
        if (!res.ok || mySeq !== reqSeq) return;
        const data = await res.json();
        renderCalendar(data);
        if (!keepReady) applyPlan(data.plan);
      } catch {}
    };

    openBtn?.addEventListener('click', () => {
      if (!dlg) return;
      if (!dlg.open) dlg.showModal();
      fetchPreview(currentMonth, true);
    });

    navBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        const target = btn.dataset.spkCalNav;
        if (target) fetchPreview(target, true);
      });
    });

    calGrid?.addEventListener('click', e => {
      const cell = e.target.closest('button[data-pick-date]');
      if (!cell || cell.disabled) return;
      if (startInput) startInput.value = cell.dataset.pickDate;
      currentMonth = cell.dataset.pickDate.slice(0, 7);
      dlg?.close();
      fetchPreview(currentMonth, false);
    });

    let qtyTimer;
    qtyInput?.addEventListener('input', () => {
      clearTimeout(qtyTimer);
      qtyTimer = setTimeout(() => fetchPreview(currentMonth, false), 180);
    });
    resInput?.addEventListener('change', () => fetchPreview(currentMonth, false));
    otInput?.addEventListener('change', () => fetchPreview(currentMonth, false));
  }

  // Dynamic QC inspection form: auto-compute passed = checked - failed, hide defect inputs when failed === 0,
  // live preview sheet, and invalidate stale sample proof when inputs change.
  document.querySelectorAll('[data-qc-form]').forEach(form => {
    const checkedEl = form.querySelector('[name="checked_qty"]');
    const failedEl = form.querySelector('[name="failed"]');
    const passedEl = form.querySelector('[name="passed"]');
    const defectEl = form.querySelector('[data-qc-defect-combined]');
    const defectChoices = Array.from(form.querySelectorAll('[data-qc-defect-choice]'));
    const defectOtherWrap = form.querySelector('[data-qc-defect-other-wrap]');
    const defectOtherEl = form.querySelector('[data-qc-defect-other]');
    const causeEl = form.querySelector('[name="cause"]');
    const reworkEl = form.querySelector('[data-qc-rework]');
    const passRateEl = form.querySelector('[data-qc-pass-rate]');
    const scrapEl = form.querySelector('[name="propose_scrap_qty"]');
    const defectBox = form.querySelector('[data-qc-defect-fields]');
    const maxQty = Math.max(1, parseInt(form.dataset.qcMax || checkedEl?.max || '1', 10) || 1);

    const sampleBtn = form.querySelector('[data-qc-sample-btn]');
    const previewBtn = form.querySelector('[data-qc-preview-btn]');
    const sampleUrlBase = form.dataset.sampleUrl || '';
    const previewUrlBase = form.dataset.previewUrl || '';
    const useSampleInput = form.querySelector('[data-qc-use-sample]');
    const snapshotInput = form.querySelector('[data-qc-sample-snapshot]');
    const proofInput = form.querySelector('[data-qc-proof-input]');
    const previewWrap = form.querySelector('[data-qc-sample-preview]');
    const previewImg = form.querySelector('[data-qc-sample-img]');
    const previewPdf = form.querySelector('[data-qc-sample-pdf]');
    const previewName = form.querySelector('[data-qc-proof-name]');
    const previewBadge = form.querySelector('[data-qc-sample-badge]');
    const previewLink = form.querySelector('[data-qc-sample-link]');
    const clearBtn = form.querySelector('[data-qc-proof-clear]');
    const staleWarn = form.querySelector('[data-qc-sample-stale]');
    let activeBlobUrl = null;

    const buildDefectText = () => {
      const chosen = defectChoices.filter(cb => cb.checked).map(cb => cb.value);
      const hasOther = chosen.includes('Lainnya.');
      if (defectOtherWrap) defectOtherWrap.hidden = !hasOther;
      const otherText = hasOther ? (defectOtherEl?.value || '').trim() : '';
      const merged = chosen.filter(v => v !== 'Lainnya.');
      if (otherText) {
        merged.push(otherText);
      } else if (hasOther) {
        merged.push('Lainnya');
      }
      const text = merged.join('; ');
      if (defectEl) defectEl.value = text;
      return text;
    };

    const currentPayload = () => ({
      checked_qty: parseInt(checkedEl?.value || '0', 10) || 0,
      failed: parseInt(failedEl?.value || '0', 10) || 0,
      defect: buildDefectText(),
      cause: causeEl?.value || '',
      propose_scrap_qty: parseInt(scrapEl?.value || '0', 10) || 0,
    });

    const clearSampleOrFile = (showStale = false) => {
      if (activeBlobUrl) {
        URL.revokeObjectURL(activeBlobUrl);
        activeBlobUrl = null;
      }
      if (useSampleInput) useSampleInput.value = '0';
      if (snapshotInput) snapshotInput.value = '';
      if (previewWrap) previewWrap.hidden = true;
      if (previewImg) { previewImg.hidden = true; previewImg.removeAttribute('src'); }
      if (previewPdf) previewPdf.hidden = true;
      if (previewBadge) previewBadge.hidden = true;
      if (staleWarn) staleWarn.hidden = !showStale;
    };

    const syncQc = () => {
      const checked = Math.min(maxQty, Math.max(1, parseInt(checkedEl?.value || '0', 10) || 0));
      let failed = Math.max(0, parseInt(failedEl?.value || '0', 10) || 0);
      if (failed > checked) {
        failed = checked;
        if (failedEl) failedEl.value = String(failed);
      }
      if (failedEl) failedEl.max = String(checked);
      const passed = Math.max(0, checked - failed);
      if (passedEl) passedEl.value = String(passed);
      if (passRateEl) {
        const rate = checked > 0 ? ((passed / checked) * 100).toFixed(1).replace('.', ',') : '0,0';
        passRateEl.value = `${rate}%`;
      }

      const hasFailed = failed > 0;
      if (defectBox) defectBox.hidden = !hasFailed;
      if (causeEl) causeEl.required = hasFailed;

      let scrap = 0;
      if (scrapEl) {
        scrapEl.max = String(failed);
        scrapEl.readOnly = !hasFailed;
        scrapEl.tabIndex = hasFailed ? 0 : -1;
        if (!hasFailed) {
          scrapEl.value = '0';
        } else {
          scrap = Math.max(0, Math.min(failed, parseInt(scrapEl.value || '0', 10) || 0));
          scrapEl.value = String(scrap);
        }
      }
      const rework = hasFailed ? Math.max(0, failed - scrap) : 0;
      if (reworkEl) reworkEl.value = String(rework);

      if (defectOtherEl) {
        const otherChecked = defectChoices.some(cb => cb.checked && cb.value === 'Lainnya.');
        defectOtherEl.required = hasFailed && otherChecked && defectChoices.filter(cb => cb.checked).length === 1;
      }
      buildDefectText();

      if (useSampleInput?.value === '1' && snapshotInput?.value) {
        const currentJson = JSON.stringify(currentPayload());
        if (currentJson !== snapshotInput.value) {
          clearSampleOrFile(true);
        }
      }
    };

    defectChoices.forEach(cb => cb.addEventListener('change', syncQc));
    defectOtherEl?.addEventListener('input', syncQc);
    [checkedEl, failedEl, causeEl, scrapEl].forEach(el => {
      el?.addEventListener('input', syncQc);
      el?.addEventListener('change', syncQc);
    });
    form.addEventListener('submit', e => {
      syncQc();
      const failed = parseInt(failedEl?.value || '0', 10) || 0;
      if (failed > 0 && buildDefectText() === '') {
        e.preventDefault();
        defectChoices[0]?.focus();
      }
    });
    syncQc();

    previewBtn?.addEventListener('click', () => {
      if (!previewUrlBase) return;
      const snap = currentPayload();
      const params = new URLSearchParams({
        checked_qty: String(snap.checked_qty),
        failed: String(snap.failed),
        defect: snap.defect,
        cause: snap.cause,
        propose_scrap_qty: String(snap.propose_scrap_qty),
      });
      window.open(`${previewUrlBase}?${params.toString()}`, '_blank', 'noopener');
    });

    sampleBtn?.addEventListener('click', () => {
      if (!sampleUrlBase) return;
      syncQc();
      const snap = currentPayload();
      const params = new URLSearchParams({
        checked_qty: String(snap.checked_qty),
        passed: passedEl?.value || '0',
        failed: String(snap.failed),
        defect: snap.defect,
        cause: snap.cause,
        propose_scrap_qty: String(snap.propose_scrap_qty),
      });
      const url = `${sampleUrlBase}?${params.toString()}`;
      if (activeBlobUrl) {
        URL.revokeObjectURL(activeBlobUrl);
        activeBlobUrl = null;
      }
      if (useSampleInput) useSampleInput.value = '1';
      if (snapshotInput) snapshotInput.value = JSON.stringify(snap);
      if (proofInput) proofInput.value = '';
      if (staleWarn) staleWarn.hidden = true;
      if (previewImg) { previewImg.src = url; previewImg.hidden = false; }
      if (previewPdf) previewPdf.hidden = true;
      if (previewName) previewName.textContent = `Contoh bukti (${snap.checked_qty} diperiksa · ${passedEl?.value || 0} lolos · ${snap.failed} gagal)`;
      if (previewBadge) previewBadge.hidden = false;
      if (previewLink) previewLink.href = url;
      if (previewWrap) previewWrap.hidden = false;
    });

    proofInput?.addEventListener('change', () => {
      const file = proofInput.files?.[0];
      if (!file) return;
      clearSampleOrFile(false);
      activeBlobUrl = URL.createObjectURL(file);
      const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
      if (previewImg) {
        previewImg.hidden = isPdf;
        if (!isPdf) previewImg.src = activeBlobUrl;
      }
      if (previewPdf) previewPdf.hidden = !isPdf;
      if (previewName) previewName.textContent = file.name;
      if (previewBadge) previewBadge.hidden = true;
      if (previewLink) previewLink.href = activeBlobUrl;
      if (previewWrap) previewWrap.hidden = false;
    });

    clearBtn?.addEventListener('click', () => {
      if (proofInput) proofInput.value = '';
      clearSampleOrFile(false);
    });
  });
});

(() => {
  document.querySelectorAll('[data-schedule-delivery-form]').forEach((form) => {
    const routineDates = JSON.parse(form.dataset.routineDates || '[]');
    const dateInput = form.querySelector('#sched-date');
    const spkChecks = Array.from(form.querySelectorAll('input[name="work_order_ids[]"]'));
    const optionsStack = form.querySelector('[data-delivery-options-stack]');
    const partialWrap = form.querySelector('[data-partial-wrap]');
    const partialInput = partialWrap?.querySelector('input[type="checkbox"]');
    const addWrap = form.querySelector('[data-additional-wrap]');
    const toggle = form.querySelector('[data-additional-toggle]');
    const reasonWrap = form.querySelector('[data-additional-reason-wrap]');
    const reasonInput = reasonWrap?.querySelector('input, textarea');

    const sync = () => {
      const anyNeedsPartial = spkChecks.some((cb) => cb.checked && cb.dataset.needsPartial === '1');
      if (partialWrap) {
        partialWrap.hidden = !anyNeedsPartial;
        if (!anyNeedsPartial && partialInput) partialInput.checked = false;
      }

      const dateHasRoutine = dateInput ? routineDates.includes(dateInput.value) : false;
      if (addWrap) {
        addWrap.hidden = !dateHasRoutine;
        if (!dateHasRoutine && toggle) toggle.checked = false;
      }

      if (optionsStack) {
        optionsStack.hidden = (!anyNeedsPartial) && (!dateHasRoutine);
      }

      const showReason = Boolean(toggle?.checked && dateHasRoutine);
      if (reasonWrap) reasonWrap.hidden = !showReason;
      if (reasonInput) reasonInput.required = showReason;
    };

    dateInput?.addEventListener('change', sync);
    toggle?.addEventListener('change', sync);
    spkChecks.forEach((cb) => cb.addEventListener('change', sync));
    sync();
  });

  document.querySelectorAll('[data-standalone-additional-toggle]').forEach((toggle) => {
    const form = toggle.closest('form');
    const wrap = form?.querySelector('[data-additional-reason-wrap]');
    const input = wrap?.querySelector('input, textarea');
    const sync = () => {
      if (!wrap) return;
      wrap.hidden = !toggle.checked;
      if (input) input.required = toggle.checked;
    };
    toggle.addEventListener('change', sync);
    sync();
  });
})();
