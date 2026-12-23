/* Golden Stitch & Fabric — Core Client Interactions */
(function () {
  'use strict';

  const THEME_KEY = 'gs_theme';
  const SIDEBAR_KEY = 'gs_sidebar_collapsed';

  // 1. Dark / Light Mode Toggle
  function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    document.querySelectorAll('[data-theme-icon]').forEach(icon => {
      icon.className = theme === 'dark' ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill';
    });
    window.dispatchEvent(new CustomEvent('gs:theme-change', { detail: { theme } }));
  }

  document.addEventListener('DOMContentLoaded', () => {
    const savedTheme = localStorage.getItem(THEME_KEY) || 'light';
    applyTheme(savedTheme);

    document.querySelectorAll('[data-toggle-theme]').forEach(btn => {
      btn.addEventListener('click', () => {
        const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        localStorage.setItem(THEME_KEY, next);
        applyTheme(next);
      });
    });

    // 2. Sidebar Collapse (Desktop) & Drawer (Mobile)
    if (window.innerWidth >= 992 && localStorage.getItem(SIDEBAR_KEY) === '1') {
      document.body.classList.add('sidebar-collapsed');
    }

    document.querySelectorAll('[data-toggle-sidebar]').forEach(btn => {
      btn.addEventListener('click', () => {
        if (window.innerWidth < 992) {
          document.body.classList.toggle('sidebar-mobile-open');
        } else {
          document.body.classList.toggle('sidebar-collapsed');
          localStorage.setItem(SIDEBAR_KEY, document.body.classList.contains('sidebar-collapsed') ? '1' : '0');
        }
      });
    });

    const backdrop = document.getElementById('gsSidebarBackdrop');
    if (backdrop) {
      backdrop.addEventListener('click', () => document.body.classList.remove('sidebar-mobile-open'));
    }

    // 3. Auto-show Bootstrap Toasts from server flashes
    document.querySelectorAll('.toast').forEach(el => {
      try {
        const t = new bootstrap.Toast(el, { delay: 4800 });
        t.show();
      } catch (_) {}
    });

    // 4. Reusable Delete / Action Confirmation Modal
    const confirmModalEl = document.getElementById('gsConfirmModal');
    const confirmForm = document.getElementById('gsConfirmForm');
    if (confirmModalEl && confirmForm) {
      const modal = new bootstrap.Modal(confirmModalEl);
      document.addEventListener('click', e => {
        const trigger = e.target.closest('[data-confirm-action]');
        if (!trigger) return;
        e.preventDefault();
        confirmForm.setAttribute('action', trigger.getAttribute('data-confirm-action') || '');
        document.getElementById('gsConfirmTitle').textContent = trigger.getAttribute('data-confirm-title') || 'Confirm Action';
        document.getElementById('gsConfirmMessage').textContent = trigger.getAttribute('data-confirm-message') || 'Are you sure you want to proceed?';
        const btn = document.getElementById('gsConfirmBtn');
        btn.textContent = trigger.getAttribute('data-confirm-btn') || 'Confirm';
        btn.className = 'btn ' + (trigger.getAttribute('data-confirm-class') || 'btn-danger');
        document.getElementById('gsConfirmId').value = trigger.getAttribute('data-confirm-id') || '';
        const reasonWrap = document.getElementById('gsConfirmReasonWrap');
        const reasonInput = document.getElementById('gsConfirmReason');
        if (trigger.getAttribute('data-confirm-require-reason') === '1') {
          reasonWrap.classList.remove('d-none');
          reasonInput.required = true;
          reasonInput.value = '';
        } else {
          reasonWrap.classList.add('d-none');
          reasonInput.required = false;
          reasonInput.value = '';
        }
        modal.show();
      });
    }

    // 5. Double-submit protection on POST forms (prevents duplicate payment/order submits!)
    document.querySelectorAll('form[data-guard-submit]').forEach(form => {
      form.addEventListener('submit', e => {
        if (form.dataset.submitting === '1') {
          e.preventDefault();
          return false;
        }
        if (!form.checkValidity()) {
          return;
        }
        form.dataset.submitting = '1';
        const submitBtn = form.querySelector('button[type="submit"]:not([formnovalidate])');
        if (submitBtn) {
          submitBtn.dataset.origHtml = submitBtn.innerHTML;
          submitBtn.disabled = true;
          submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status"></span>Saving...';
        }
      });
    });

    // 6. Initialize Bootstrap tooltips
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
      try { new bootstrap.Tooltip(el); } catch (_) {}
    });

    // 7. Quick live client-side table filter
    document.querySelectorAll('[data-table-filter]').forEach(input => {
      const targetSel = input.getAttribute('data-table-filter');
      input.addEventListener('input', () => {
        const q = input.value.trim().toLowerCase();
        document.querySelectorAll(targetSel + ' tbody tr').forEach(tr => {
          tr.style.display = q === '' || tr.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
      });
    });
  });

  // Expose helper for programmatic toast
  window.gsToast = function (message, type) {
    const container = document.getElementById('gsToastContainer');
    if (!container) return;
    const icon = type === 'danger' ? 'bi-x-circle-fill text-danger'
      : type === 'warning' ? 'bi-exclamation-triangle-fill text-warning'
      : 'bi-check-circle-fill text-success';
    const el = document.createElement('div');
    el.className = 'toast gs-toast align-items-center border-0 mb-2';
    el.setAttribute('role', 'alert');
    el.innerHTML = `<div class="d-flex"><div class="toast-body d-flex align-items-center gap-2"><i class="bi ${icon}"></i><span></span></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>`;
    el.querySelector('span').textContent = message;
    container.appendChild(el);
    const t = new bootstrap.Toast(el, { delay: 4200 });
    el.addEventListener('hidden.bs.toast', () => el.remove());
    t.show();
  };
})();
