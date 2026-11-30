/**
 * TrueReward Phase 2 Frontend UI Interactions
 * Note: Sample / UI-only behavior. No backend persistence or real auth in Phase 2.
 */
(function () {
  'use strict';

  function qs(selector, root) {
    return (root || document).querySelector(selector);
  }

  function qsa(selector, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(selector));
  }

  function showLiveToast(message, variant) {
    var container = qs('#tr-toast-region');
    if (!container) return;
    var alertClass = variant === 'danger' ? 'tr-badge-danger' : (variant === 'warning' ? 'tr-badge-warning' : 'tr-badge-success');
    container.innerHTML =
      '<div class="tr-card p-3 mb-3 d-flex align-items-center justify-content-between gap-2" role="status" aria-live="polite">' +
      '  <div class="d-flex align-items-center gap-2">' +
      '    <span class="tr-badge ' + alertClass + '">UI Preview</span>' +
      '    <span class="small fw-medium">' + escapeHtml(message) + '</span>' +
      '  </div>' +
      '  <button type="button" class="btn-close" aria-label="Dismiss notification"></button>' +
      '</div>';
    var closeBtn = qs('.btn-close', container);
    if (closeBtn) {
      closeBtn.addEventListener('click', function () {
        container.innerHTML = '';
      });
    }
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  /* ------------------------------------------------------------------------
     1. Client-side Form Validation & Demo Submit Notice
     ------------------------------------------------------------------------ */
  function initDemoForms() {
    // Client-side validation for real backend-submitted forms (only stops submit if invalid)
    qsa('form[data-tr-validate-form]').forEach(function (form) {
      form.addEventListener('submit', function (event) {
        form.classList.add('was-validated');
        if (!form.checkValidity()) {
          event.preventDefault();
          var firstInvalid = qs(':invalid', form);
          if (firstInvalid) firstInvalid.focus();
          showLiveToast('Please correct the highlighted fields before continuing.', 'danger');
        }
      });
    });

    qsa('form[data-tr-demo-form]').forEach(function (form) {
      form.addEventListener('submit', function (event) {
        event.preventDefault();
        form.classList.add('was-validated');
        if (!form.checkValidity()) {
          var firstInvalid = qs(':invalid', form);
          if (firstInvalid) firstInvalid.focus();
          showLiveToast('Please correct the highlighted fields before continuing.', 'danger');
          return;
        }
        var targetModalId = form.getAttribute('data-tr-success-modal');
        if (targetModalId && window.bootstrap) {
          var modalEl = qs(targetModalId);
          if (modalEl) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
          }
        }
        var msg = form.getAttribute('data-tr-demo-message') || 'Frontend preview validated. Backend persistence will be connected in later phases.';
        showLiveToast(msg, 'success');
      });
    });

    // Password confirm match helper
    var pwd = qs('#reg-password');
    var confirmPwd = qs('#reg-password-confirm');
    if (pwd && confirmPwd) {
      var syncConfirm = function () {
        if (confirmPwd.value && pwd.value !== confirmPwd.value) {
          confirmPwd.setCustomValidity('Passwords do not match.');
        } else {
          confirmPwd.setCustomValidity('');
        }
      };
      pwd.addEventListener('input', syncConfirm);
      confirmPwd.addEventListener('input', syncConfirm);
    }

    // Password show/hide toggles
    qsa('[data-tr-toggle-password]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var input = qs(btn.getAttribute('data-tr-toggle-password'));
        if (!input) return;
        var isHidden = input.type === 'password';
        input.type = isHidden ? 'text' : 'password';
        btn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
        btn.textContent = isHidden ? 'Hide' : 'Show';
      });
    });
  }

  /* ------------------------------------------------------------------------
     2. Product Code Canonicalization & Manual Entry Formatting
     ------------------------------------------------------------------------ */
  function formatProductCode(raw) {
    var clean = raw.toUpperCase().replace(/[^23456789ABCDEFGHJKLMNPQRSTUVWXYZ]/g, '').slice(0, 20);
    return clean.replace(/(.{4})(?=.)/g, '$1-');
  }

  function initManualCodeInput() {
    var input = qs('#manual-product-code');
    if (!input) return;

    input.addEventListener('input', function () {
      var formatted = formatProductCode(input.value);
      input.value = formatted;
    });

    qsa('[data-tr-sample-code]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        input.value = btn.getAttribute('data-tr-sample-code') || '';
        input.focus();
      });
    });

    var form = qs('#manual-claim-form');
    if (form) {
      form.addEventListener('submit', function (event) {
        event.preventDefault();
        var raw = input.value.replace(/-/g, '').trim();
        if (raw.length !== 20) {
          input.setCustomValidity('Enter all 20 characters of your packaging code.');
          form.classList.add('was-validated');
          input.focus();
          return;
        }
        input.setCustomValidity('');
        // Route to corresponding demo claim-result state
        var stateMap = {
          '7K9M4P2Q8X3N6V5R2T4W': 'success',
          '9A2B3C4D5E6F7G8H9J2K': 'redeemed_self',
          '4M5N6P7Q8R9S2T3U4V5W': 'redeemed_other',
          '3X4Y5Z6A7B8C9D2E3F4G': 'blocked',
          '8H9J2K3L4M5N6P7Q8R9S': 'rate_limited'
        };
        var state = stateMap[raw] || 'invalid';
        var baseUrl = form.getAttribute('data-tr-result-url') || '?page=customer/claim-result';
        window.location.href = baseUrl + '&state=' + encodeURIComponent(state) + '&code=' + encodeURIComponent(input.value);
      });
    }
  }

  /* ------------------------------------------------------------------------
     3. Customer QR Scanner Interface (html5-qrcode + Safe Fallback States)
     ------------------------------------------------------------------------ */
  function initQrScanner() {
    var scannerBox = qs('#tr-qr-reader');
    if (!scannerBox) return;

    var startBtn = qs('#btn-start-camera');
    var stopBtn = qs('#btn-stop-camera');
    var deniedAlert = qs('#qr-permission-denied');
    var idleState = qs('#qr-idle-state');
    var statusLabel = qs('#qr-scanner-status');
    var html5Scanner = null;

    function setScannerState(mode, message) {
      if (statusLabel) statusLabel.textContent = message;
      if (deniedAlert) deniedAlert.classList.toggle('d-none', mode !== 'denied');
      if (idleState) idleState.classList.toggle('d-none', mode === 'scanning');
      if (startBtn) startBtn.classList.toggle('d-none', mode === 'scanning');
      if (stopBtn) stopBtn.classList.toggle('d-none', mode !== 'scanning');
    }

    if (startBtn) {
      startBtn.addEventListener('click', function () {
        if (typeof window.Html5Qrcode === 'undefined') {
          setScannerState('denied', 'Camera QR library unavailable offline; please use manual code entry below.');
          return;
        }
        try {
          html5Scanner = new window.Html5Qrcode('tr-qr-reader');
          setScannerState('scanning', 'Requesting camera permission...');
          html5Scanner.start(
            { facingMode: 'environment' },
            { fps: 10, qrbox: { width: 210, height: 210 } },
            function (decodedText) {
              if (html5Scanner) {
                html5Scanner.stop().catch(function () {});
              }
              var baseUrl = scannerBox.getAttribute('data-tr-result-url') || '?page=customer/claim-result';
              window.location.href = baseUrl + '&state=success&code=' + encodeURIComponent(decodedText);
            },
            function () {
              // Ignore per-frame decode misses
            }
          ).then(function () {
            setScannerState('scanning', 'Camera active — align QR code inside the frame.');
          }).catch(function () {
            setScannerState('denied', 'Camera access was denied or no camera device was found.');
          });
        } catch (err) {
          setScannerState('denied', 'Unable to initialize camera scanner on this browser.');
        }
      });
    }

    if (stopBtn) {
      stopBtn.addEventListener('click', function () {
        if (html5Scanner) {
          html5Scanner.stop().catch(function () {});
        }
        setScannerState('idle', 'Camera paused. Ready to scan or enter code manually.');
      });
    }

    var simDeniedBtn = qs('#btn-simulate-camera-denied');
    if (simDeniedBtn) {
      simDeniedBtn.addEventListener('click', function () {
        setScannerState('denied', 'Simulated camera permission denied state.');
      });
    }
  }

  /* ------------------------------------------------------------------------
     4. Instant Reward Preview Calculator (Customer Redemption Screen)
     ------------------------------------------------------------------------ */
  function initRewardPreview() {
    var previewRoot = qs('#tr-reward-preview-root');
    if (!previewRoot) return;

    var qtyInput = qs('#preview-quantity');
    var unitCost = parseInt(previewRoot.getAttribute('data-unit-cost') || '0', 10);
    var available = parseInt(previewRoot.getAttribute('data-available-points') || '0', 10);
    var maxStock = parseInt(previewRoot.getAttribute('data-max-stock') || '1', 10);
    var nextCost = parseInt(previewRoot.getAttribute('data-next-reward-cost') || '0', 10);
    var nextName = previewRoot.getAttribute('data-next-reward-name') || 'Next Reward';

    var totalCostEl = qs('#preview-total-cost');
    var resultingEl = qs('#preview-resulting-balance');
    var nextGapEl = qs('#preview-next-reward-gap');
    var confirmBtn = qs('#btn-confirm-redeem');
    var warningEl = qs('#preview-insufficient-warning');

    function updatePreview() {
      var qty = Math.max(1, Math.min(maxStock, parseInt(qtyInput ? qtyInput.value : '1', 10) || 1));
      if (qtyInput) qtyInput.value = String(qty);
      var totalCost = unitCost * qty;
      var resulting = available - totalCost;
      var sufficient = resulting >= 0;

      if (totalCostEl) totalCostEl.textContent = totalCost.toLocaleString() + ' pts';
      if (resultingEl) {
        resultingEl.textContent = resulting.toLocaleString() + ' pts';
        resultingEl.className = 'fw-bold ' + (sufficient ? 'text-tr-primary' : 'text-tr-danger');
      }
      if (warningEl) warningEl.classList.toggle('d-none', sufficient);
      if (confirmBtn) confirmBtn.disabled = !sufficient;

      if (nextGapEl) {
        if (!sufficient) {
          nextGapEl.textContent = 'Need ' + Math.abs(resulting).toLocaleString() + ' more points to redeem this selection.';
        } else if (nextCost > 0 && nextCost > resulting) {
          nextGapEl.textContent = (nextCost - resulting).toLocaleString() + ' more points needed for ' + nextName + ' (' + nextCost.toLocaleString() + ' pts).';
        } else if (nextCost > 0) {
          nextGapEl.textContent = 'You will still have enough points for ' + nextName + '.';
        } else {
          nextGapEl.textContent = 'No higher-tier reward gap to display.';
        }
      }
    }

    if (qtyInput) {
      qtyInput.addEventListener('input', updatePreview);
    }
    updatePreview();
  }

  /* ------------------------------------------------------------------------
     5. Dashboard Expiry Policy Preview Toggle (Disabled by Default)
     ------------------------------------------------------------------------ */
  function initExpiryNudgePreview() {
    var toggle = qs('#toggle-expiry-preview');
    var disabledBox = qs('#expiry-disabled-state');
    var activeBox = qs('#expiry-active-nudge');
    if (!toggle || !disabledBox || !activeBox) return;

    toggle.addEventListener('change', function () {
      var showNudge = toggle.checked;
      disabledBox.classList.toggle('d-none', showNudge);
      activeBox.classList.toggle('d-none', !showNudge);
    });
  }

  /* ------------------------------------------------------------------------
     6. Table Search, Status Filter & Client-Side Pagination
     ------------------------------------------------------------------------ */
  function initTableFilters() {
    qsa('[data-tr-filter-table]').forEach(function (container) {
      var tableSelector = container.getAttribute('data-tr-filter-table');
      var table = qs(tableSelector);
      if (!table) return;

      var searchInput = qs('[data-tr-search]', container);
      var statusSelect = qs('[data-tr-status-filter]', container);
      var emptyRow = qs('[data-tr-empty-row]', table);
      var countLabel = qs('[data-tr-result-count]', container);
      var rows = qsa('tbody tr[data-tr-row]', table);

      function applyFilters() {
        var term = searchInput ? searchInput.value.trim().toLowerCase() : '';
        var status = statusSelect ? statusSelect.value.trim().toLowerCase() : '';
        var visible = 0;

        rows.forEach(function (row) {
          var text = row.textContent.toLowerCase();
          var rowStatus = (row.getAttribute('data-tr-status') || '').toLowerCase();
          var matchText = !term || text.indexOf(term) !== -1;
          var matchStatus = !status || status === 'all' || rowStatus === status;
          var show = matchText && matchStatus;
          row.classList.toggle('d-none', !show);
          if (show) visible++;
        });

        if (emptyRow) emptyRow.classList.toggle('d-none', visible > 0);
        if (countLabel) countLabel.textContent = visible + ' of ' + rows.length + ' shown';
      }

      if (searchInput) searchInput.addEventListener('input', applyFilters);
      if (statusSelect) statusSelect.addEventListener('change', applyFilters);
      applyFilters();
    });
  }

  /* ------------------------------------------------------------------------
     7. Star Rating Picker (Product Feedback Form)
     ------------------------------------------------------------------------ */
  function initRatingPicker() {
    var picker = qs('#tr-rating-picker');
    if (!picker) return;
    var hiddenInput = qs('#feedback-rating-value');
    var labelEl = qs('#feedback-rating-label');
    var buttons = qsa('button[data-rating]', picker);

    function setRating(val) {
      if (hiddenInput) hiddenInput.value = String(val);
      if (labelEl) labelEl.textContent = val + ' out of 5 stars selected';
      buttons.forEach(function (btn) {
        var r = parseInt(btn.getAttribute('data-rating'), 10);
        var active = r <= val;
        btn.classList.toggle('btn-tr-amber', active);
        btn.classList.toggle('btn-tr-outline', !active);
        btn.setAttribute('aria-pressed', r === val ? 'true' : 'false');
      });
    }

    buttons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        setRating(parseInt(btn.getAttribute('data-rating'), 10));
      });
    });
    setRating(parseInt(hiddenInput ? hiddenInput.value : '5', 10) || 5);
  }

  /* ------------------------------------------------------------------------
     8. Admin Dashboard Chart.js Visualizations
     ------------------------------------------------------------------------ */
  function initAdminCharts() {
    var claimsCanvas = qs('#chart-weekly-claims');
    var categoryCanvas = qs('#chart-category-share');
    if (!claimsCanvas && !categoryCanvas) return;

    if (typeof window.Chart === 'undefined') {
      qsa('[data-tr-chart-fallback]').forEach(function (el) {
        el.classList.remove('d-none');
      });
      return;
    }

    if (claimsCanvas) {
      new window.Chart(claimsCanvas.getContext('2d'), {
        type: 'bar',
        data: {
          labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
          datasets: [
            {
              label: 'Verified Code Claims',
              data: [42, 56, 49, 68, 74, 91, 63],
              backgroundColor: '#0F5C4D',
              borderRadius: 8
            },
            {
              label: 'Reward Redemptions',
              data: [11, 14, 12, 19, 22, 27, 18],
              backgroundColor: '#F2A93B',
              borderRadius: 8
            }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { position: 'bottom' }
          },
          scales: {
            y: { beginAtZero: true, grid: { color: '#E3E8E4' } },
            x: { grid: { display: false } }
          }
        }
      });
    }

    if (categoryCanvas) {
      new window.Chart(categoryCanvas.getContext('2d'), {
        type: 'doughnut',
        data: {
          labels: ['Beverages', 'Personal Care', 'Home Care'],
          datasets: [{
            data: [54, 31, 15],
            backgroundColor: ['#0F5C4D', '#F2A93B', '#5B6B65'],
            borderWidth: 2,
            borderColor: '#FFFFFF'
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { position: 'bottom' }
          }
        }
      });
    }
  }

  /* ------------------------------------------------------------------------
     9. Print QR Sheet & Sample QR SVG Generator
     ------------------------------------------------------------------------ */
  function initPrintQrSheet() {
    var printBtn = qs('#btn-print-qr-sheet');
    if (printBtn) {
      printBtn.addEventListener('click', function () {
        window.print();
      });
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    initDemoForms();
    initManualCodeInput();
    initQrScanner();
    initRewardPreview();
    initExpiryNudgePreview();
    initTableFilters();
    initRatingPicker();
    initAdminCharts();
    initPrintQrSheet();
  });
})();
