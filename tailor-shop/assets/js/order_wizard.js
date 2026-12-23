/* ============================================================================
   GOLDEN STITCH & FABRIC — 3-Step New Order Wizard Engine
   Handles: Step navigation, live customer search, duplicate phone guard,
   AJAX customer save, returning profile loader, interactive suit SVG diagram,
   real-time billing calculations, complete final confirmation summary,
   sessionStorage draft persistence, and double-submit protection.
   ============================================================================ */
(function () {
  'use strict';

  const DRAFT_KEY = 'gs_new_order_draft_v1';
  const MEASURE_KEYS = [
    'length', 'shoulder', 'chest', 'waist', 'hip', 'sleeves', 'armhole',
    'neck', 'collar', 'ban', 'upper_waist', 'lower_waist', 'shalwar', 'pancha'
  ];
  const MEASURE_LABELS = {
    length: 'Length', shoulder: 'Shoulder', chest: 'Chest', waist: 'Waist (Suit)',
    hip: 'Hip', sleeves: 'Sleeves', armhole: 'Armhole', neck: 'Neck',
    collar: 'Collar', ban: 'Ban', upper_waist: 'Upper Waist',
    lower_waist: 'Waist (Trouser/Shalwar)', shalwar: 'Shalwar', pancha: 'Pancha'
  };

  function $(id) { return document.getElementById(id); }
  function num(v) { const n = parseFloat(v); return Number.isFinite(n) && n >= 0 ? n : 0; }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
  }
  function fmtMoney(val, sym) {
    return (sym || 'Rs. ') + Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  document.addEventListener('DOMContentLoaded', () => {
    const form = $('gsWizardForm');
    if (!form) return;

    const cfg = {
      searchUrl: form.dataset.searchUrl,
      saveCustomerUrl: form.dataset.saveCustomerUrl,
      currency: form.dataset.currency || 'Rs. ',
      nextCustomerCode: form.dataset.nextCustomerCode || 'AUTO',
      nextOrderCode: form.dataset.nextOrderCode || 'AUTO',
      csrf: form.querySelector('input[name="csrf_token"]').value,
      canOverridePayStatus: form.dataset.canOverridePayStatus === '1',
      preloadCustomerId: parseInt(form.dataset.preloadCustomerId || '0', 10) || 0,
      preloadMeasurementId: parseInt(form.dataset.preloadMeasurementId || '0', 10) || 0,
    };

    let currentStep = 1;
    let maxUnlockedStep = 1;
    let isDirty = false;
    let isSubmitting = false;
    let loadedProfiles = [];
    let selectedCustomer = null;

    // Elements
    const stepBtns = document.querySelectorAll('.gs-wizard-step');
    const panels = document.querySelectorAll('.gs-wizard-panel');
    const progressFill = $('wizardProgressFill');
    const alertBox = $('wizardInlineAlert');

    // Step 1 inputs
    const custIdInput = $('wizCustomerId');
    const custCodeInput = $('wizCustomerCode');
    const custNameInput = $('wizFullName');
    const custPhoneInput = $('wizPhone');
    const custWaInput = $('wizWhatsapp');
    const custAddressInput = $('wizAddress');
    const custCityInput = $('wizCity');
    const custSearchInput = $('wizCustomerSearch');
    const custResultsBox = $('wizCustomerResults');
    const custPreviewBox = $('wizCustomerPreview');
    const custDupBanner = $('wizDuplicateBanner');
    const saveCustBtn = $('wizSaveCustomerBtn');
    const newCustModeBtn = $('wizNewCustomerModeBtn');
    const step1NextBtn = $('wizStep1Next');

    // Step 2 inputs
    const profileSelect = $('wizProfileSelect');
    const loadProfileBtn = $('wizLoadProfileBtn');
    const saveProfileChk = $('wizSaveProfileChk');
    const profileMetaWrap = $('wizProfileMetaWrap');
    const profileNameInput = $('wizProfileName');
    const garmentCatSelect = $('wizGarmentCategory');
    const additionalInput = $('wizAdditionalMeasurements');
    const specialInstInput = $('wizSpecialInstructions');
    const resetMeasureBtn = $('wizResetMeasuresBtn');
    const step2BackBtn = $('wizStep2Back');
    const step2NextBtn = $('wizStep2Next');
    const diagUnitBadge = $('diagUnitBadge');
    const diagActiveLabel = $('diagActiveLabel');
    const diagActiveVal = $('diagActiveVal');

    // Step 3 inputs
    const suitTypeInput = $('wizSuitType');
    const qtyInput = $('wizQuantity');
    const fabricInput = $('wizFabricDetails');
    const orderDateInput = $('wizOrderDate');
    const deliveryDateInput = $('wizDeliveryDate');
    const orderStatusSelect = $('wizOrderStatus');
    const stitchingInput = $('wizStitchingCharges');
    const addChargesInput = $('wizAdditionalCharges');
    const discountInput = $('wizDiscount');
    const advanceInput = $('wizAdvancePayment');
    const payRefInput = $('wizPaymentReference');
    const payStatusSelect = $('wizPaymentStatus');
    const payStatusOverrideChk = $('wizOverridePayStatus');
    const step3BackBtn = $('wizStep3Back');
    const saveOrderBtn = $('wizSaveOrderBtn');
    const confirmReceiptBtn = $('wizConfirmReceiptBtn');
    const actionModeInput = $('wizActionMode');

    function showAlert(msg, type = 'danger') {
      if (!alertBox) return;
      alertBox.className = `alert alert-${type} alert-dismissible fade show mb-3`;
      alertBox.innerHTML = `<span>${esc(msg)}</span><button type="button" class="btn-close" data-bs-dismiss="alert"></button>`;
      alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    function clearAlert() {
      if (alertBox) { alertBox.className = 'd-none'; alertBox.innerHTML = ''; }
    }

    function getUnit() {
      const checked = form.querySelector('input[name="unit"]:checked');
      return checked ? checked.value : 'in';
    }

    function getPayMethod() {
      const checked = form.querySelector('input[name="payment_method"]:checked');
      return checked ? checked.value : 'Cash';
    }

    // ------------------------------------------------------------------------
    // STEP NAVIGATION
    // ------------------------------------------------------------------------
    function goToStep(step) {
      if (step < 1 || step > 3) return;
      currentStep = step;
      if (step > maxUnlockedStep) maxUnlockedStep = step;

      panels.forEach(p => {
        p.classList.toggle('is-active', parseInt(p.dataset.step, 10) === step);
      });
      stepBtns.forEach(btn => {
        const s = parseInt(btn.dataset.step, 10);
        btn.classList.toggle('is-active', s === step);
        btn.classList.toggle('is-completed', s < step);
        const numEl = btn.querySelector('.gs-wizard-step-num');
        if (numEl) numEl.innerHTML = s < step ? '<i class="bi bi-check-lg"></i>' : String(s);
        btn.disabled = s > maxUnlockedStep && s > step;
      });
      if (progressFill) {
        progressFill.style.width = step === 1 ? '33.33%' : (step === 2 ? '66.66%' : '100%');
      }

      if (step === 2) {
        syncStep2Header();
        refreshDiagramGuides();
      } else if (step === 3) {
        // Pre-fill garment suit type nicely if blank
        if (suitTypeInput && !suitTypeInput.value.trim() && garmentCatSelect && garmentCatSelect.value) {
          suitTypeInput.value = garmentCatSelect.value;
        }
        recalcPayment();
        renderFinalSummary();
      }
      saveDraft();
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    stepBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        const target = parseInt(btn.dataset.step, 10);
        if (target < currentStep) {
          clearAlert();
          goToStep(target);
        } else if (target === currentStep + 1) {
          if (currentStep === 1 && validateStep1()) goToStep(2);
          if (currentStep === 2 && validateStep2()) goToStep(3);
        }
      });
    });

    // ------------------------------------------------------------------------
    // STEP 1 — CUSTOMER SEARCH, DUPLICATE CHECK & SAVE
    // ------------------------------------------------------------------------
    function renderCustomerPreview(c) {
      if (!c || !c.id) {
        custPreviewBox.classList.add('d-none');
        return;
      }
      const loc = [c.address, c.city].filter(Boolean).join(', ');
      custPreviewBox.classList.remove('d-none');
      custPreviewBox.innerHTML = `
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
          <div class="d-flex align-items-center gap-3">
            <span class="gs-avatar" style="width:46px;height:46px;font-size:.95rem;">${esc((c.full_name || 'GS').split(/\s+/).slice(0,2).map(w=>w[0]||'').join('').toUpperCase())}</span>
            <div>
              <div class="d-flex align-items-center gap-2 flex-wrap">
                <strong class="fs-6 text-white">${esc(c.full_name)}</strong>
                <span class="badge bg-dark border border-warning text-warning">${esc(c.customer_code)}</span>
                <span class="badge bg-success bg-opacity-25 text-success"><i class="bi bi-check-circle me-1"></i>Selected</span>
              </div>
              <div class="small mt-1" style="color:#c8c3b8;">
                <i class="bi bi-telephone me-1 text-warning"></i>${esc(c.mobile_number)}
                ${c.whatsapp_number ? ` &nbsp;·&nbsp; <i class="bi bi-whatsapp me-1 text-success"></i>${esc(c.whatsapp_number)}` : ''}
                ${loc ? `<br><i class="bi bi-geo-alt me-1 text-warning"></i>${esc(loc)}` : ''}
              </div>
            </div>
          </div>
          <div class="text-end small">
            <div style="color:#e9c964;"><strong>${c.profile_count || 0}</strong> saved profiles</div>
            <div style="color:#9e9a8e;">${c.order_count || 0} past orders</div>
            <button type="button" class="btn btn-sm btn-outline-light mt-1 py-0 px-2" id="wizClearCustBtn">Change / New</button>
          </div>
        </div>
      `;
      const clr = $('wizClearCustBtn');
      if (clr) clr.addEventListener('click', switchToNewCustomerMode);
    }

    function applyCustomer(c, loadProfiles = true) {
      selectedCustomer = c;
      custIdInput.value = String(c.id || '');
      custCodeInput.value = c.customer_code || cfg.nextCustomerCode;
      custNameInput.value = c.full_name || '';
      custPhoneInput.value = c.mobile_number || '';
      custWaInput.value = c.whatsapp_number || '';
      custAddressInput.value = c.address || '';
      custCityInput.value = c.city || '';
      custDupBanner.classList.add('d-none');
      renderCustomerPreview(c);
      syncStep2Header();
      if (saveCustBtn) saveCustBtn.innerHTML = '<i class="bi bi-pencil-square me-1"></i>Update Customer';
      if (loadProfiles && c.id) fetchCustomerProfiles(c.id, 0);
      saveDraft();
    }

    function switchToNewCustomerMode() {
      selectedCustomer = null;
      custIdInput.value = '';
      custCodeInput.value = cfg.nextCustomerCode;
      custNameInput.value = '';
      custPhoneInput.value = '';
      custWaInput.value = '';
      custAddressInput.value = '';
      custCityInput.value = '';
      custSearchInput.value = '';
      custDupBanner.classList.add('d-none');
      custPreviewBox.classList.add('d-none');
      loadedProfiles = [];
      populateProfileDropdown([]);
      if (saveCustBtn) saveCustBtn.innerHTML = '<i class="bi bi-person-check me-1"></i>Save Customer';
      if (saveProfileChk) {
        saveProfileChk.checked = true;
        if (profileMetaWrap) profileMetaWrap.classList.remove('d-none');
      }
      custNameInput.focus();
      saveDraft();
    }

    if (newCustModeBtn) newCustModeBtn.addEventListener('click', switchToNewCustomerMode);

    // Debounced live search
    let searchTimer = null;
    async function runCustomerSearch(query) {
      try {
        const res = await fetch(`${cfg.searchUrl}?action=search&q=${encodeURIComponent(query)}`, {
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        const list = data.customers || [];
        if (!list.length) {
          custResultsBox.innerHTML = `<div class="p-3 text-center small text-muted">No matching customers found. Fill the form below to add a new customer.</div>`;
        } else {
          custResultsBox.innerHTML = list.map(c => `
            <div class="gs-cust-result-item" data-cust-json="${esc(JSON.stringify(c))}">
              <div>
                <div class="fw-semibold">${esc(c.full_name)} <span class="badge bg-dark border border-warning text-warning ms-1" style="font-size:.66rem;">${esc(c.customer_code)}</span></div>
                <div class="small text-muted">${esc(c.mobile_number)}${c.city ? ' · ' + esc(c.city) : ''}</div>
              </div>
              <div class="text-end small">
                <span class="gs-badge badge-status-progress">${c.profile_count || 0} profiles</span>
                <div class="text-muted" style="font-size:.7rem;">${c.order_count || 0} orders</div>
              </div>
            </div>
          `).join('');
          custResultsBox.querySelectorAll('.gs-cust-result-item').forEach(item => {
            item.addEventListener('click', () => {
              const obj = JSON.parse(item.dataset.custJson);
              applyCustomer(obj, true);
              custResultsBox.classList.remove('is-open');
              custSearchInput.value = `${obj.full_name} (${obj.customer_code})`;
              clearAlert();
              if (window.gsToast) window.gsToast(`Loaded ${obj.full_name} (${obj.customer_code})`, 'success');
            });
          });
        }
        custResultsBox.classList.add('is-open');
      } catch (_) {}
    }

    if (custSearchInput) {
      custSearchInput.addEventListener('focus', () => runCustomerSearch(custSearchInput.value.trim()));
      custSearchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => runCustomerSearch(custSearchInput.value.trim()), 200);
      });
      document.addEventListener('click', e => {
        if (!e.target.closest('.gs-cust-search-box')) custResultsBox.classList.remove('is-open');
      });
    }

    // Real-time duplicate phone check
    async function checkDuplicatePhone() {
      const phone = custPhoneInput.value.trim();
      const digits = phone.replace(/\D/g, '');
      if (digits.length < 7) {
        custDupBanner.classList.add('d-none');
        return null;
      }
      try {
        const res = await fetch(`${cfg.searchUrl}?action=check_phone&phone=${encodeURIComponent(phone)}&exclude_id=${encodeURIComponent(custIdInput.value || '0')}`);
        const data = await res.json();
        if (data.duplicate && data.customer) {
          const d = data.customer;
          custDupBanner.classList.remove('d-none');
          custDupBanner.innerHTML = `
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
              <div class="small">
                <i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>
                <strong>Existing customer found:</strong> ${esc(d.full_name)} (${esc(d.customer_code)}) — ${esc(d.mobile_number)}
              </div>
              <button type="button" class="btn btn-sm btn-gs-gold py-1 px-2" id="wizUseDupBtn">Select Existing Customer</button>
            </div>
          `;
          $('wizUseDupBtn').addEventListener('click', () => {
            applyCustomer(d, true);
            clearAlert();
          });
          return d;
        }
        custDupBanner.classList.add('d-none');
      } catch (_) {}
      return null;
    }
    if (custPhoneInput) custPhoneInput.addEventListener('blur', checkDuplicatePhone);

    function validateStep1() {
      clearAlert();
      const name = custNameInput.value.trim();
      const phone = custPhoneInput.value.trim();
      const addr = custAddressInput.value.trim();
      let ok = true;
      [custNameInput, custPhoneInput, custAddressInput].forEach(el => el.classList.remove('is-invalid'));

      if (name.length < 2) { custNameInput.classList.add('is-invalid'); ok = false; }
      if (phone.replace(/\D/g, '').length < 7) { custPhoneInput.classList.add('is-invalid'); ok = false; }
      if (addr.length < 3) { custAddressInput.classList.add('is-invalid'); ok = false; }

      if (!ok) {
        showAlert('Please fill in Full Name, a valid Phone Number, and Complete Address before continuing.', 'warning');
      }
      return ok;
    }

    async function saveCustomerToDb(silentSuccess = false) {
      if (!validateStep1()) return false;
      const fd = new FormData();
      fd.append('csrf_token', cfg.csrf);
      fd.append('customer_id', custIdInput.value || '');
      fd.append('full_name', custNameInput.value.trim());
      fd.append('mobile_number', custPhoneInput.value.trim());
      fd.append('whatsapp_number', custWaInput.value.trim());
      fd.append('address', custAddressInput.value.trim());
      fd.append('city', custCityInput.value.trim());

      const origHtml = saveCustBtn.innerHTML;
      saveCustBtn.disabled = true;
      saveCustBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';

      try {
        const res = await fetch(cfg.saveCustomerUrl, { method: 'POST', body: fd });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          if (data.duplicate && data.customer) {
            custDupBanner.classList.remove('d-none');
            custDupBanner.innerHTML = `
              <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="small"><i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>${esc(data.error)}</div>
                <button type="button" class="btn btn-sm btn-gs-gold py-1 px-2" id="wizUseDupBtn2">Select Existing Customer</button>
              </div>
            `;
            $('wizUseDupBtn2').addEventListener('click', () => { applyCustomer(data.customer, true); clearAlert(); });
          } else {
            showAlert(data.error || 'Could not save customer.', 'danger');
          }
          return false;
        }
        if (data.next_customer_code) cfg.nextCustomerCode = data.next_customer_code;
        applyCustomer(data.customer, !custIdInput.value);
        if (!silentSuccess && window.gsToast) window.gsToast(data.message || 'Customer saved.', 'success');
        return true;
      } catch (e) {
        showAlert('Network error while saving customer. Please try again.', 'danger');
        return false;
      } finally {
        saveCustBtn.disabled = false;
        saveCustBtn.innerHTML = custIdInput.value ? '<i class="bi bi-pencil-square me-1"></i>Update Customer' : origHtml;
      }
    }

    if (saveCustBtn) saveCustBtn.addEventListener('click', () => saveCustomerToDb(false));
    if (step1NextBtn) step1NextBtn.addEventListener('click', async () => {
      if (!validateStep1()) return;
      // Ensure customer exists (or save new customer / edited fields cleanly in DB before moving to Step 2)
      const needsSave = !custIdInput.value || (
        selectedCustomer && (
          selectedCustomer.full_name !== custNameInput.value.trim() ||
          selectedCustomer.mobile_number !== custPhoneInput.value.trim() ||
          (selectedCustomer.whatsapp_number || '') !== custWaInput.value.trim() ||
          (selectedCustomer.address || '') !== custAddressInput.value.trim() ||
          (selectedCustomer.city || '') !== custCityInput.value.trim()
        )
      );
      if (needsSave) {
        const saved = await saveCustomerToDb(true);
        if (!saved) return;
      }
      goToStep(2);
    });

    // ------------------------------------------------------------------------
    // STEP 2 — SUIT MEASUREMENTS & INTERACTIVE DIAGRAM
    // ------------------------------------------------------------------------
    function syncStep2Header() {
      const idBadge = $('step2CustId');
      const nameEl = $('step2CustName');
      const phoneEl = $('step2CustPhone');
      if (idBadge) idBadge.textContent = custCodeInput.value || cfg.nextCustomerCode;
      if (nameEl) nameEl.textContent = custNameInput.value.trim() || '—';
      if (phoneEl) phoneEl.textContent = custPhoneInput.value.trim() || '';
    }

    function populateProfileDropdown(profiles, selectId = 0) {
      loadedProfiles = profiles || [];
      if (!profileSelect) return;
      if (!loadedProfiles.length) {
        profileSelect.innerHTML = '<option value="">— No saved profiles yet for this customer —</option>';
        if (loadProfileBtn) loadProfileBtn.disabled = true;
        return;
      }
      profileSelect.innerHTML = '<option value="">— Choose a saved profile to load —</option>' +
        loadedProfiles.map(p => `<option value="${p.id}"${String(selectId) === String(p.id) ? ' selected' : ''}>${esc(p.profile_name)} — ${esc(p.garment_category)} (${esc(p.unit)}, ${esc(p.measured_date || '')})</option>`).join('');
      if (loadProfileBtn) loadProfileBtn.disabled = false;
      if (selectId > 0) loadProfileIntoForm(selectId);
    }

    async function fetchCustomerProfiles(customerId, preselectId = 0) {
      try {
        const res = await fetch(`${cfg.searchUrl}?customer_id=${encodeURIComponent(customerId)}`);
        const data = await res.json();
        populateProfileDropdown(data.measurements || [], preselectId);
      } catch (_) {}
    }

    function loadProfileIntoForm(profileId) {
      const p = loadedProfiles.find(x => String(x.id) === String(profileId));
      if (!p) return;
      // Set unit
      const unitRadio = form.querySelector(`input[name="unit"][value="${p.unit === 'cm' ? 'cm' : 'in'}"]`);
      if (unitRadio) { unitRadio.checked = true; updateUnitLabels(); }
      // Fill all 14 measurement fields
      MEASURE_KEYS.forEach(k => {
        const inp = $('m_' + k);
        if (inp) inp.value = (p[k] !== null && p[k] !== undefined && p[k] !== '') ? p[k] : '';
      });
      if (garmentCatSelect && p.garment_category) garmentCatSelect.value = p.garment_category;
      if (additionalInput) additionalInput.value = p.additional_measurements || '';
      if (specialInstInput) specialInstInput.value = p.special_instructions || '';
      const srcField = $('wizSourceProfileId');
      if (srcField) srcField.value = String(p.id);
      if (profileNameInput && !profileNameInput.value) profileNameInput.value = p.profile_name || '';
      if (saveProfileChk) {
        saveProfileChk.checked = false;
        if (profileMetaWrap) profileMetaWrap.classList.add('d-none');
      }
      refreshDiagramGuides();
      saveDraft();
      if (window.gsToast) window.gsToast(`Loaded "${p.profile_name}" (order keeps its own snapshot).`, 'success');
    }

    if (loadProfileBtn) loadProfileBtn.addEventListener('click', () => {
      if (profileSelect.value) loadProfileIntoForm(profileSelect.value);
    });
    if (profileSelect) profileSelect.addEventListener('change', () => {
      if (profileSelect.value) loadProfileIntoForm(profileSelect.value);
    });

    if (saveProfileChk && profileMetaWrap) {
      saveProfileChk.addEventListener('change', () => {
        profileMetaWrap.classList.toggle('d-none', !saveProfileChk.checked);
      });
    }

    function updateUnitLabels() {
      const u = getUnit();
      document.querySelectorAll('.gs-unit-label').forEach(el => { el.textContent = u; });
      if (diagUnitBadge) diagUnitBadge.textContent = u === 'cm' ? 'cm' : 'in';
      saveDraft();
    }
    form.querySelectorAll('input[name="unit"]').forEach(r => r.addEventListener('change', updateUnitLabels));

    // Interactive SVG highlighting
    function setActiveDiagramGuide(key) {
      document.querySelectorAll('#suitMeasurementSvg .m-guide').forEach(g => {
        g.classList.toggle('is-active', g.dataset.guide === key);
      });
      document.querySelectorAll('.gs-measure-field').forEach(f => {
        f.classList.toggle('is-focused', f.dataset.field === key);
      });
      if (key && MEASURE_LABELS[key]) {
        const inp = $('m_' + key);
        const val = inp && inp.value !== '' ? `${inp.value} ${getUnit()}` : 'Not entered';
        if (diagActiveLabel) diagActiveLabel.textContent = MEASURE_LABELS[key];
        if (diagActiveVal) diagActiveVal.textContent = val;
      }
    }

    function refreshDiagramGuides() {
      const u = getUnit();
      MEASURE_KEYS.forEach(k => {
        const inp = $('m_' + k);
        const g = document.querySelector(`#suitMeasurementSvg .m-guide[data-guide="${k}"]`);
        if (g) g.classList.toggle('has-value', !!(inp && inp.value.trim() !== ''));
      });
      if (diagUnitBadge) diagUnitBadge.textContent = u;
    }

    MEASURE_KEYS.forEach(k => {
      const inp = $('m_' + k);
      if (!inp) return;
      inp.addEventListener('focus', () => setActiveDiagramGuide(k));
      inp.addEventListener('mouseenter', () => setActiveDiagramGuide(k));
      inp.addEventListener('input', () => {
        inp.classList.remove('is-invalid');
        isDirty = true;
        setActiveDiagramGuide(k);
        refreshDiagramGuides();
        saveDraft();
      });
    });

    if (resetMeasureBtn) {
      resetMeasureBtn.addEventListener('click', () => {
        if (!confirm('Reset all measurement fields in Step 2?')) return;
        MEASURE_KEYS.forEach(k => { const inp = $('m_' + k); if (inp) inp.value = ''; });
        if (additionalInput) additionalInput.value = '';
        if (specialInstInput) specialInstInput.value = '';
        const srcField = $('wizSourceProfileId');
        if (srcField) srcField.value = '';
        if (profileSelect) profileSelect.value = '';
        refreshDiagramGuides();
        saveDraft();
        if (window.gsToast) window.gsToast('Measurement fields cleared.', 'warning');
      });
    }

    function validateStep2() {
      clearAlert();
      let valid = true;
      MEASURE_KEYS.forEach(k => {
        const inp = $('m_' + k);
        if (!inp || inp.value.trim() === '') return;
        const v = parseFloat(inp.value);
        if (!Number.isFinite(v) || v < 0 || v > 500) {
          inp.classList.add('is-invalid');
          valid = false;
        }
      });
      if (!valid) {
        showAlert('One or more measurement values are out of range (must be between 0 and 500).', 'warning');
      }
      return valid;
    }

    if (step2BackBtn) step2BackBtn.addEventListener('click', () => { clearAlert(); goToStep(1); });
    if (step2NextBtn) step2NextBtn.addEventListener('click', () => {
      if (validateStep2()) goToStep(3);
    });

    // ------------------------------------------------------------------------
    // STEP 3 — PAYMENTS, LIVE CALCULATIONS & FINAL CONFIRMATION SUMMARY
    // ------------------------------------------------------------------------
    function computePayStatus(netTotal, advance) {
      if (netTotal <= 0.009) return 'paid';
      if (advance >= netTotal - 0.009) return 'paid';
      if (advance > 0.009) return 'partial';
      return 'unpaid';
    }

    function recalcPayment() {
      const stitch = num(stitchingInput.value);
      const addChg = num(addChargesInput.value);
      const disc = num(discountInput.value);
      const subtotal = stitch + addChg;
      const finalTotal = Math.max(0, subtotal - disc);
      const advance = num(advanceInput.value);
      const balance = Math.max(0, finalTotal - advance);

      const elSub = $('calcSubtotal');
      const elDisc = $('calcDiscount');
      const elFinal = $('calcFinalTotal');
      const elAdv = $('calcAdvance');
      const elBal = $('calcRemainingBalance');

      if (elSub) elSub.textContent = fmtMoney(subtotal, cfg.currency);
      if (elDisc) elDisc.textContent = '- ' + fmtMoney(disc, cfg.currency);
      if (elFinal) elFinal.textContent = fmtMoney(finalTotal, cfg.currency);
      if (elAdv) elAdv.textContent = fmtMoney(advance, cfg.currency);
      if (elBal) {
        elBal.textContent = fmtMoney(balance, cfg.currency);
        elBal.className = 'tabular-nums fw-bold fs-4 ' + (balance > 0 ? 'text-danger' : 'text-success');
      }

      const autoStatus = computePayStatus(finalTotal, advance);
      if (payStatusSelect && (!payStatusOverrideChk || !payStatusOverrideChk.checked)) {
        payStatusSelect.value = autoStatus;
      }

      const badge = $('calcPayStatusBadge');
      const activeSt = payStatusSelect ? payStatusSelect.value : autoStatus;
      if (badge) {
        badge.className = 'gs-badge ' + (activeSt === 'paid' ? 'badge-pay-paid' : (activeSt === 'partial' ? 'badge-pay-partial' : 'badge-pay-unpaid'));
        badge.textContent = activeSt === 'paid' ? 'Paid' : (activeSt === 'partial' ? 'Partially Paid' : 'Unpaid');
      }

      renderFinalSummary();
    }

    [stitchingInput, addChargesInput, discountInput, advanceInput, suitTypeInput, qtyInput, fabricInput, orderDateInput, deliveryDateInput, orderStatusSelect, payStatusSelect, payRefInput]
      .forEach(el => {
        if (!el) return;
        el.addEventListener('input', () => { isDirty = true; recalcPayment(); saveDraft(); });
        el.addEventListener('change', () => { isDirty = true; recalcPayment(); saveDraft(); });
      });

    form.querySelectorAll('input[name="payment_method"]').forEach(r => r.addEventListener('change', () => { renderFinalSummary(); saveDraft(); }));

    if (payStatusOverrideChk && payStatusSelect) {
      payStatusOverrideChk.addEventListener('change', () => {
        payStatusSelect.disabled = !payStatusOverrideChk.checked;
        if (!payStatusOverrideChk.checked) recalcPayment();
      });
    }

    function renderFinalSummary() {
      const box = $('wizFinalSummary');
      if (!box) return;
      const u = getUnit();
      const loc = [custAddressInput.value.trim(), custCityInput.value.trim()].filter(Boolean).join(', ');
      const stitch = num(stitchingInput.value);
      const addChg = num(addChargesInput.value);
      const disc = num(discountInput.value);
      const finalTotal = Math.max(0, stitch + addChg - disc);
      const advance = num(advanceInput.value);
      const balance = Math.max(0, finalTotal - advance);
      const payMethod = getPayMethod();
      const paySt = payStatusSelect ? payStatusSelect.value : computePayStatus(finalTotal, advance);
      const payStLabel = paySt === 'paid' ? 'Paid' : (paySt === 'partial' ? 'Partially Paid' : 'Unpaid');

      const filledMeasures = MEASURE_KEYS
        .map(k => ({ label: MEASURE_LABELS[k], val: ($('m_' + k)?.value || '').trim() }))
        .filter(x => x.val !== '');

      const mHtml = filledMeasures.length
        ? filledMeasures.map(m => `<span class="badge bg-dark border border-secondary text-light fw-normal me-1 mb-1">${esc(m.label)}: <strong class="text-warning">${esc(m.val)} ${u}</strong></span>`).join('')
        : '<span class="small" style="color:#9e9a8e;">No numeric measurements entered.</span>';

      const statusLabel = orderStatusSelect.options[orderStatusSelect.selectedIndex]?.text || 'Pending';

      box.innerHTML = `
        <div class="mb-3 pb-2" style="border-bottom:1px solid rgba(212,175,55,.22);">
          <div class="small text-uppercase" style="color:#e9c964;letter-spacing:.08em;">Customer</div>
          <div class="fw-bold text-white">${esc(custNameInput.value || '—')} <span class="small fw-normal" style="color:#9e9a8e;">(${esc(custCodeInput.value)})</span></div>
          <div class="small" style="color:#c8c3b8;">${esc(custPhoneInput.value || '—')}${loc ? ' · ' + esc(loc) : ''}</div>
        </div>
        <div class="mb-3 pb-2" style="border-bottom:1px solid rgba(212,175,55,.22);">
          <div class="small text-uppercase mb-1" style="color:#e9c964;letter-spacing:.08em;">Order Details</div>
          <div class="d-flex justify-content-between small"><span style="color:#9e9a8e;">Order ID</span><strong class="text-white">${esc(cfg.nextOrderCode)}</strong></div>
          <div class="d-flex justify-content-between small"><span style="color:#9e9a8e;">Suit Type</span><strong class="text-white">${esc(suitTypeInput.value || '—')} ×${esc(qtyInput.value || '1')}</strong></div>
          <div class="d-flex justify-content-between small"><span style="color:#9e9a8e;">Order Date</span><span>${esc(orderDateInput.value || '—')}</span></div>
          <div class="d-flex justify-content-between small"><span style="color:#9e9a8e;">Delivery Date</span><strong class="text-warning">${esc(deliveryDateInput.value || '—')}</strong></div>
          <div class="d-flex justify-content-between small"><span style="color:#9e9a8e;">Status</span><span>${esc(statusLabel)}</span></div>
        </div>
        <div class="mb-3 pb-2" style="border-bottom:1px solid rgba(212,175,55,.22);">
          <div class="small text-uppercase mb-1" style="color:#e9c964;letter-spacing:.08em;">Measurements (${filledMeasures.length}/14 · ${u})</div>
          <div>${mHtml}</div>
          ${additionalInput.value.trim() ? `<div class="small mt-1" style="color:#c8c3b8;"><em>Extra:</em> ${esc(additionalInput.value.trim())}</div>` : ''}
          ${specialInstInput.value.trim() ? `<div class="small mt-1" style="color:#c8c3b8;"><em>Notes:</em> ${esc(specialInstInput.value.trim())}</div>` : ''}
        </div>
        <div>
          <div class="gs-summary-row"><span>Total Amount</span><strong class="text-white tabular-nums">${fmtMoney(finalTotal, cfg.currency)}</strong></div>
          <div class="gs-summary-row"><span>Advance Payment</span><strong class="text-success tabular-nums">${fmtMoney(advance, cfg.currency)}</strong></div>
          <div class="gs-summary-row"><span>Remaining Balance</span><strong class="tabular-nums fs-5 ${balance > 0 ? 'text-danger' : 'text-success'}">${fmtMoney(balance, cfg.currency)}</strong></div>
          <div class="gs-summary-row"><span>Payment Method</span><span class="text-white">${esc(payMethod)}</span></div>
          <div class="gs-summary-row"><span>Payment Status</span><span class="badge ${paySt === 'paid' ? 'bg-success' : (paySt === 'partial' ? 'bg-warning text-dark' : 'bg-danger')}">${esc(payStLabel)}</span></div>
        </div>
      `;
    }

    if (step3BackBtn) step3BackBtn.addEventListener('click', () => { clearAlert(); goToStep(2); });

    function validateStep3() {
      clearAlert();
      const stitch = num(stitchingInput.value);
      const addChg = num(addChargesInput.value);
      const disc = num(discountInput.value);
      const subtotal = stitch + addChg;
      const net = Math.max(0, subtotal - disc);
      const adv = num(advanceInput.value);

      if (!suitTypeInput.value.trim()) {
        suitTypeInput.classList.add('is-invalid');
        showAlert('Please enter or select a Suit Type.', 'warning');
        return false;
      }
      if (!orderDateInput.value || !deliveryDateInput.value) {
        showAlert('Both Order Date and Delivery Date are required.', 'warning');
        return false;
      }
      if (disc > subtotal && subtotal > 0) {
        showAlert('Discount cannot exceed the subtotal (Stitching + Additional Charges).', 'warning');
        return false;
      }
      if (adv > net + 0.01) {
        showAlert('Advance payment cannot exceed the Final Total amount.', 'warning');
        return false;
      }
      return true;
    }

    function submitOrder(mode) {
      if (isSubmitting) return;
      if (!validateStep1()) { goToStep(1); return; }
      if (!validateStep2()) { goToStep(2); return; }
      if (!validateStep3()) return;

      // Re-enable pay status select if disabled so its value posts
      if (payStatusSelect) payStatusSelect.disabled = false;
      if (actionModeInput) actionModeInput.value = mode;
      isSubmitting = true;
      isDirty = false;
      try { sessionStorage.removeItem(DRAFT_KEY); } catch (_) {}

      const activeBtn = mode === 'receipt' ? confirmReceiptBtn : saveOrderBtn;
      if (saveOrderBtn) saveOrderBtn.disabled = true;
      if (confirmReceiptBtn) confirmReceiptBtn.disabled = true;
      if (activeBtn) activeBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving Order...';
      form.submit();
    }

    if (saveOrderBtn) saveOrderBtn.addEventListener('click', () => submitOrder('save'));
    if (confirmReceiptBtn) confirmReceiptBtn.addEventListener('click', () => submitOrder('receipt'));

    // ------------------------------------------------------------------------
    // DRAFT PERSISTENCE (sessionStorage — cleared on submit/cancel)
    // ------------------------------------------------------------------------
    function saveDraft() {
      if (isSubmitting) return;
      try {
        const m = {};
        MEASURE_KEYS.forEach(k => { m[k] = $('m_' + k)?.value || ''; });
        const draft = {
          step: currentStep,
          maxStep: maxUnlockedStep,
          selectedCustomer,
          custId: custIdInput.value,
          custCode: custCodeInput.value,
          full_name: custNameInput.value,
          phone: custPhoneInput.value,
          whatsapp: custWaInput.value,
          address: custAddressInput.value,
          city: custCityInput.value,
          unit: getUnit(),
          garment_category: garmentCatSelect?.value || '',
          profile_name: profileNameInput?.value || '',
          save_profile: saveProfileChk?.checked || false,
          source_profile_id: $('wizSourceProfileId')?.value || '',
          measures: m,
          additional: additionalInput?.value || '',
          special: specialInstInput?.value || '',
          suit_type: suitTypeInput?.value || '',
          qty: qtyInput?.value || '1',
          fabric: fabricInput?.value || '',
          order_date: orderDateInput?.value || '',
          delivery_date: deliveryDateInput?.value || '',
          status: orderStatusSelect?.value || 'pending',
          stitching: stitchingInput?.value || '0',
          additional_charges: addChargesInput?.value || '0',
          discount: discountInput?.value || '0',
          advance: advanceInput?.value || '0',
          pay_method: getPayMethod(),
          pay_ref: payRefInput?.value || '',
        };
        sessionStorage.setItem(DRAFT_KEY, JSON.stringify(draft));
      } catch (_) {}
    }

    function restoreDraft() {
      if (cfg.preloadCustomerId > 0) return; // Explicit link from customer/measurement takes priority
      try {
        const raw = sessionStorage.getItem(DRAFT_KEY);
        if (!raw) return;
        const d = JSON.parse(raw);
        if (!d || typeof d !== 'object') return;
        if (d.selectedCustomer && d.custId) {
          applyCustomer(d.selectedCustomer, true);
        } else {
          custNameInput.value = d.full_name || '';
          custPhoneInput.value = d.phone || '';
          custWaInput.value = d.whatsapp || '';
          custAddressInput.value = d.address || '';
          custCityInput.value = d.city || '';
        }
        const ur = form.querySelector(`input[name="unit"][value="${d.unit === 'cm' ? 'cm' : 'in'}"]`);
        if (ur) ur.checked = true;
        updateUnitLabels();
        if (d.measures) MEASURE_KEYS.forEach(k => { if ($('m_' + k) && d.measures[k]) $('m_' + k).value = d.measures[k]; });
        if (d.additional) additionalInput.value = d.additional;
        if (d.special) specialInstInput.value = d.special;
        if (d.garment_category) garmentCatSelect.value = d.garment_category;
        if (d.profile_name) profileNameInput.value = d.profile_name;
        if (d.save_profile && saveProfileChk) { saveProfileChk.checked = true; profileMetaWrap.classList.remove('d-none'); }
        if (d.suit_type) suitTypeInput.value = d.suit_type;
        if (d.qty) qtyInput.value = d.qty;
        if (d.fabric) fabricInput.value = d.fabric;
        if (d.order_date) orderDateInput.value = d.order_date;
        if (d.delivery_date) deliveryDateInput.value = d.delivery_date;
        if (d.status) orderStatusSelect.value = d.status;
        if (d.stitching) stitchingInput.value = d.stitching;
        if (d.additional_charges) addChargesInput.value = d.additional_charges;
        if (d.discount) discountInput.value = d.discount;
        if (d.advance) advanceInput.value = d.advance;
        if (d.pay_ref) payRefInput.value = d.pay_ref;
        const pmr = form.querySelector(`input[name="payment_method"][value="${CSS.escape(d.pay_method || 'Cash')}"]`);
        if (pmr) pmr.checked = true;
        maxUnlockedStep = Math.max(1, Math.min(3, d.maxStep || 1));
        refreshDiagramGuides();
        recalcPayment();
      } catch (_) {}
    }

    // Track dirty state & warn before accidentally leaving
    form.addEventListener('input', () => { isDirty = true; });
    window.addEventListener('beforeunload', e => {
      if (isDirty && !isSubmitting) {
        e.preventDefault();
        e.returnValue = '';
      }
    });

    const cancelLink = $('wizCancelLink');
    if (cancelLink) {
      cancelLink.addEventListener('click', () => {
        isDirty = false;
        try { sessionStorage.removeItem(DRAFT_KEY); } catch (_) {}
      });
    }

    // Preload customer/measurement when navigated from Customer Profile or Measurement History
    if (cfg.preloadCustomerId > 0) {
      fetch(`${cfg.searchUrl}?customer_id=${encodeURIComponent(cfg.preloadCustomerId)}`)
        .then(r => r.json())
        .then(data => {
          if (data.customer) {
            applyCustomer(data.customer, false);
            populateProfileDropdown(data.measurements || [], cfg.preloadMeasurementId);
            if (cfg.preloadMeasurementId > 0) {
              maxUnlockedStep = 2;
              goToStep(2);
            }
          }
        })
        .catch(() => {});
    } else {
      restoreDraft();
    }

    updateUnitLabels();
    refreshDiagramGuides();
    recalcPayment();
  });
})();
