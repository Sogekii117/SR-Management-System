// SR Prints - small progressive enhancements.

// Confirm destructive actions with a Bootstrap modal (falls back to window.confirm).
(function () {
  const modalEl = document.getElementById('confirmModal');
  const messageEl = document.getElementById('confirmModalMessage');
  const okButton = document.getElementById('confirmModalOk');
  const modal = (modalEl && window.bootstrap) ? new bootstrap.Modal(modalEl) : null;
  let pendingForm = null;

  document.addEventListener('submit', function (event) {
    const form = event.target;
    if (!form.dataset.confirm) return;
    event.preventDefault();

    if (!modal) {
      if (window.confirm(form.dataset.confirm)) form.submit();
      return;
    }
    pendingForm = form;
    if (messageEl) messageEl.textContent = form.dataset.confirm;
    modal.show();
  });

  if (okButton) {
    okButton.addEventListener('click', function () {
      if (!pendingForm) return;
      const form = pendingForm;
      pendingForm = null;
      modal.hide();
      form.submit();
    });
  }
  if (modalEl) {
    modalEl.addEventListener('hidden.bs.modal', function () { pendingForm = null; });
  }
})();

// Show / hide password fields (any input paired with a .password-toggle button).
document.addEventListener('click', function (event) {
  const button = event.target.closest('.password-toggle');
  if (!button) return;
  const input = document.getElementById(button.dataset.target);
  if (!input) return;
  const show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  button.textContent = show ? 'Hide' : 'Show';
  button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  button.setAttribute('aria-pressed', show ? 'true' : 'false');
});

// Dynamic order item rows (orders/create).
(function () {
  const container = document.getElementById('order-items');
  if (!container) return;

  const template = document.getElementById('order-item-template');
  const addButton = document.getElementById('add-order-item');
  const products = JSON.parse(document.getElementById('product-data')?.textContent || '[]');

  function escapeHtml(value) {
    return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

  function productOptions() {
    return '<option value="">Select product…</option>' + products.map(function (p) {
      return '<option value="' + p.id + '">' + escapeHtml(p.name) + '</option>';
    }).join('');
  }

  function variantOptions(productId, selectedId) {
    const product = products.find(function (p) { return String(p.id) === String(productId); });
    const variants = product ? (product.variants || []) : [];
    let html = '<option value="">No size / default</option>';
    variants.forEach(function (v) {
      html += '<option value="' + v.id + '" data-price="' + v.price + '"' +
        (String(v.id) === String(selectedId) ? ' selected' : '') + '>' + escapeHtml(v.name) + '</option>';
    });
    return html;
  }

  function renumber() {
    container.querySelectorAll('.order-item-row').forEach(function (row, index) {
      row.querySelectorAll('[data-name]').forEach(function (field) {
        field.name = 'items[' + index + '][' + field.dataset.name + ']';
      });
    });
    recalc();
  }

  function recalc() {
    let subtotal = 0;
    container.querySelectorAll('.order-item-row').forEach(function (row) {
      const qty = parseFloat(row.querySelector('[data-name="quantity"]').value) || 0;
      const price = parseFloat(row.querySelector('[data-name="unit_price"]').value) || 0;
      const discount = parseFloat(row.querySelector('[data-name="line_discount"]').value) || 0;
      const line = Math.max(0, qty * price - discount);
      row.querySelector('.line-total').textContent = line.toFixed(2);
      subtotal += line;
    });
    const orderDiscount = parseFloat(document.getElementById('order-discount')?.value) || 0;
    const total = Math.max(0, subtotal - orderDiscount);
    document.querySelectorAll('.js-subtotal').forEach(function (el) { el.textContent = subtotal.toFixed(2); });
    document.querySelectorAll('.js-discount').forEach(function (el) { el.textContent = orderDiscount.toFixed(2); });
    document.querySelectorAll('.js-total').forEach(function (el) { el.textContent = total.toFixed(2); });

    const payment = parseFloat(document.getElementById('initial-payment')?.value) || 0;
    const balanceEl = document.getElementById('order-balance');
    if (balanceEl) {
      const balance = total - payment;
      balanceEl.textContent = balance < -0.004 ? '0.00 (payment exceeds total)' : balance.toFixed(2);
      balanceEl.classList.toggle('text-danger', balance < -0.004);
    }
  }

  function pricingFor(productId, variantId) {
    const product = products.find(function (p) { return String(p.id) === String(productId); });
    if (!product) return null;
    if (variantId) {
      const variant = (product.variants || []).find(function (v) { return String(v.id) === String(variantId); });
      if (variant) return variant;
    }
    return product;
  }

  function updatePricing(row) {
    const summary = row.querySelector('.pricing-summary');
    if (!summary) return;
    const productId = row.querySelector('[data-name="product_id"]')?.value;
    const variantId = row.querySelector('[data-name="product_variant_id"]')?.value;
    const priceInput = row.querySelector('[data-name="unit_price"]');
    const info = pricingFor(productId, variantId);
    summary.innerHTML = '';
    if (!info) return;

    const cost = Number(info.cost) || 0;
    const price = parseFloat(priceInput?.value) || 0;
    const suggested = Number(info.price ?? info.base_price ?? 0);
    const margin = price > 0 && cost > 0 ? ((price - cost) / price * 100) : null;
    const main = document.createElement('div');
    main.innerHTML = '<strong>Suggested ₱ ' + suggested.toFixed(2) + '</strong> from product setup'
      + ' · Est. cost ₱ ' + cost.toFixed(2)
      + (margin !== null ? ' · margin ' + margin.toFixed(1) + '%' : '');
    summary.appendChild(main);
    const note = document.createElement('div');
    note.className = 'text-muted';
    note.textContent = 'You can change the unit price for this order.';
    summary.appendChild(note);
    if (info.warnings && info.warnings.length) {
      const warning = document.createElement('div');
      warning.className = 'text-danger';
      warning.textContent = info.warnings.join(' ');
      summary.appendChild(warning);
    }
  }

  function bindRow(row) {
    const productSelect = row.querySelector('[data-name="product_id"]');
    const variantSelect = row.querySelector('[data-name="product_variant_id"]');
    const priceInput = row.querySelector('[data-name="unit_price"]');

    if (productSelect) {
      productSelect.addEventListener('change', function () {
        if (variantSelect) variantSelect.innerHTML = variantOptions(productSelect.value);
        const info = pricingFor(productSelect.value, '');
        if (info && priceInput) priceInput.value = Number(info.price ?? info.base_price ?? 0).toFixed(2);
        updatePricing(row);
        recalc();
      });
    }
    if (variantSelect) {
      variantSelect.addEventListener('change', function () {
        const info = pricingFor(productSelect ? productSelect.value : '', variantSelect.value);
        if (info && priceInput) priceInput.value = Number(info.price ?? 0).toFixed(2);
        updatePricing(row);
        recalc();
      });
    }
    row.querySelectorAll('[data-name="quantity"], [data-name="unit_price"], [data-name="line_discount"]').forEach(function (field) {
      field.addEventListener('input', function () {
        updatePricing(row);
        recalc();
      });
    });

    const remove = row.querySelector('.remove-item');
    if (remove) remove.addEventListener('click', function () {
      row.remove();
      renumber();
    });
    updatePricing(row);
  }

  function addRow() {
    const wrapper = document.createElement('div');
    wrapper.innerHTML = template.innerHTML;
    const row = wrapper.firstElementChild;
    row.querySelector('[data-name="product_id"]').innerHTML = productOptions();
    container.appendChild(row);
    bindRow(row);
    renumber();
  }

  if (addButton) addButton.addEventListener('click', addRow);
  container.querySelectorAll('.order-item-row').forEach(bindRow);
  document.getElementById('order-discount')?.addEventListener('input', recalc);
  document.getElementById('initial-payment')?.addEventListener('input', recalc);
  renumber();
})();
