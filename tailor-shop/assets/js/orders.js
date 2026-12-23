/* Golden Stitch & Fabric — Dynamic Order Builder & Measurement Loader */
(function () {
  'use strict';

  function num(val) {
    const n = parseFloat(val);
    return Number.isFinite(n) && n >= 0 ? n : 0;
  }

  function fmt(val, symbol) {
    return (symbol || 'Rs. ') + val.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('gsOrderForm');
    if (!form) return;

    const currency = form.dataset.currency || 'Rs. ';
    const ajaxUrl = form.dataset.measurementsUrl || '';
    const customerSelect = document.getElementById('orderCustomerSelect');
    const measurementSelect = document.getElementById('orderMeasurementSelect');
    const measurementPreview = document.getElementById('measurementPreviewBox');
    const itemsContainer = document.getElementById('orderItemsContainer');
    const addItemBtn = document.getElementById('addOrderItemBtn');

    const discountInput = document.getElementById('orderDiscount');
    const advanceInput = document.getElementById('orderAdvance');
    const existingPaid = num(form.dataset.existingPaid || 0);

    function recalcTotals() {
      let stitching = 0;
      let additional = 0;
      let qtyTotal = 0;

      itemsContainer.querySelectorAll('.order-item-row').forEach(row => {
        const qty = Math.max(1, parseInt(row.querySelector('.item-qty').value || '1', 10) || 1);
        const unit = num(row.querySelector('.item-unit').value);
        const add = num(row.querySelector('.item-add').value);
        const lineSub = qty * unit;
        const lineTot = lineSub + add;

        row.querySelector('.item-line-total').textContent = fmt(lineTot, currency);
        stitching += lineSub;
        additional += add;
        qtyTotal += qty;
      });

      const discount = num(discountInput ? discountInput.value : 0);
      const subtotal = stitching + additional;
      const netTotal = Math.max(0, subtotal - discount);
      const advance = advanceInput ? num(advanceInput.value) : 0;
      const totalPaid = existingPaid + advance;
      const balance = Math.max(0, netTotal - totalPaid);

      const elQty = document.getElementById('sumQty');
      const elStitch = document.getElementById('sumStitching');
      const elAdd = document.getElementById('sumAdditional');
      const elDisc = document.getElementById('sumDiscount');
      const elTotal = document.getElementById('sumTotal');
      const elPaid = document.getElementById('sumPaid');
      const elBalance = document.getElementById('sumBalance');

      if (elQty) elQty.textContent = qtyTotal + (qtyTotal === 1 ? ' suit' : ' suits');
      if (elStitch) elStitch.textContent = fmt(stitching, currency);
      if (elAdd) elAdd.textContent = fmt(additional, currency);
      if (elDisc) elDisc.textContent = '- ' + fmt(discount, currency);
      if (elTotal) elTotal.textContent = fmt(netTotal, currency);
      if (elPaid) elPaid.textContent = fmt(totalPaid, currency);
      if (elBalance) elBalance.textContent = fmt(balance, currency);
    }

    function wireRow(row) {
      row.querySelectorAll('input').forEach(inp => inp.addEventListener('input', recalcTotals));
      const removeBtn = row.querySelector('.remove-item-btn');
      if (removeBtn) {
        removeBtn.addEventListener('click', () => {
          if (itemsContainer.querySelectorAll('.order-item-row').length > 1) {
            row.remove();
            recalcTotals();
          }
        });
      }
    }

    itemsContainer.querySelectorAll('.order-item-row').forEach(wireRow);

    if (addItemBtn) {
      addItemBtn.addEventListener('click', () => {
        const first = itemsContainer.querySelector('.order-item-row');
        const clone = first.cloneNode(true);
        clone.querySelectorAll('input').forEach(inp => {
          if (inp.classList.contains('item-qty')) inp.value = '1';
          else if (inp.classList.contains('item-unit') || inp.classList.contains('item-add')) inp.value = '0';
          else inp.value = '';
        });
        clone.querySelector('.item-line-total').textContent = fmt(0, currency);
        itemsContainer.appendChild(clone);
        wireRow(clone);
        recalcTotals();
      });
    }

    if (discountInput) discountInput.addEventListener('input', recalcTotals);
    if (advanceInput) advanceInput.addEventListener('input', recalcTotals);
    recalcTotals();

    // Load saved customer measurement profiles dynamically via AJAX
    let profilesCache = [];
    function renderMeasurementPreview(profileId) {
      if (!measurementPreview) return;
      const p = profilesCache.find(x => String(x.id) === String(profileId));
      if (!p) {
        measurementPreview.innerHTML = '<div class="text-muted small">Select a saved measurement profile to preview and attach a snapshot to this order.</div>';
        return;
      }
      const pairs = [
        ['Length', p.length], ['Shoulder', p.shoulder], ['Chest', p.chest], ['Waist', p.waist],
        ['Hip', p.hip], ['Sleeves', p.sleeves], ['Armhole', p.armhole], ['Neck', p.neck],
        ['Collar', p.collar], ['Ban', p.ban], ['Upper Waist', p.upper_waist], ['Trouser Waist', p.lower_waist],
        ['Shalwar', p.shalwar], ['Pancha', p.pancha]
      ].filter(([, v]) => v !== null && v !== '' && v !== undefined);

      const grid = pairs.map(([label, val]) =>
        `<span class="badge bg-transparent border text-reset me-1 mb-1 fw-normal">${label}: <strong>${val} ${p.unit}</strong></span>`
      ).join('');

      measurementPreview.innerHTML = `
        <div class="d-flex justify-content-between align-items-center mb-2">
          <strong class="small">${escapeHtml(p.profile_name)} (${escapeHtml(p.garment_category)})</strong>
          <span class="small text-muted">${escapeHtml(p.measured_date || '')}</span>
        </div>
        <div class="mb-1">${grid || '<span class="small text-muted">No numeric fields filled.</span>'}</div>
        ${p.special_instructions ? `<div class="small text-muted mt-1"><i class="bi bi-info-circle me-1"></i>${escapeHtml(p.special_instructions)}</div>` : ''}
      `;
    }

    function escapeHtml(s) {
      return String(s || '').replace(/[&<>"']/g, ch => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[ch]));
    }

    async function loadMeasurementsForCustomer(customerId, selectedId) {
      if (!measurementSelect || !ajaxUrl) return;
      if (!customerId) {
        profilesCache = [];
        measurementSelect.innerHTML = '<option value="">— Select customer first —</option>';
        renderMeasurementPreview('');
        return;
      }
      measurementSelect.innerHTML = '<option value="">Loading profiles...</option>';
      try {
        const res = await fetch(ajaxUrl + '?customer_id=' + encodeURIComponent(customerId), {
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!res.ok) throw new Error('Network error');
        const data = await res.json();
        profilesCache = data.measurements || [];
        let html = '<option value="">— No measurement attached —</option>';
        profilesCache.forEach(m => {
          const sel = String(selectedId || '') === String(m.id) ? ' selected' : '';
          html += `<option value="${m.id}"${sel}>${escapeHtml(m.profile_name)} — ${escapeHtml(m.garment_category)} (${escapeHtml(m.measured_date)})</option>`;
        });
        measurementSelect.innerHTML = html;
        if (!selectedId && profilesCache.length > 0) {
          measurementSelect.value = String(profilesCache[0].id);
        }
        renderMeasurementPreview(measurementSelect.value);
        const addLink = document.getElementById('newMeasurementForCustomerLink');
        if (addLink && data.new_measurement_url) {
          addLink.href = data.new_measurement_url;
          addLink.classList.remove('d-none');
        }
      } catch (err) {
        measurementSelect.innerHTML = '<option value="">Could not load measurements</option>';
      }
    }

    if (customerSelect) {
      customerSelect.addEventListener('change', () => loadMeasurementsForCustomer(customerSelect.value, ''));
      if (customerSelect.value) {
        loadMeasurementsForCustomer(customerSelect.value, measurementSelect ? (measurementSelect.dataset.selected || '') : '');
      }
    }
    if (measurementSelect) {
      measurementSelect.addEventListener('change', () => renderMeasurementPreview(measurementSelect.value));
    }
  });
})();
