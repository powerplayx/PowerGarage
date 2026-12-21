(() => {
    'use strict';

    const form = document.getElementById('order-form');
    if (!form) return;

    let labels = {};
    try {
        labels = JSON.parse(form.dataset.i18n || '{}');
    } catch (error) {
        labels = {};
    }
    const text = (key, fallback) => labels[key] || fallback;

    const currency = form.dataset.currency || '฿';
    const customerSelect = document.getElementById('customer_id');
    const vehicleSelect = document.getElementById('vehicle_id');
    const vehicleHint = document.getElementById('vehicle-hint');
    const rowsContainer = document.getElementById('item-rows');
    const addButton = document.getElementById('add-item');
    const template = document.getElementById('item-row-template');

    const formatMoney = (value) => {
        const signed = value < 0 ? -1 : 1;
        return (signed < 0 ? '-' : '') + currency
            + Math.abs(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    const numberValue = (element) => {
        if (!element) return 0;
        const value = parseFloat(String(element.value).replace(/,/g, ''));
        return Number.isFinite(value) ? value : 0;
    };

    /* Keep the vehicle list in sync with the selected customer. */
    const allVehicleOptions = vehicleSelect
        ? Array.from(vehicleSelect.options).map((option) => ({
            value: option.value,
            label: option.textContent,
            customer: option.dataset.customer || '',
            selected: option.selected,
        }))
        : [];

    const filterVehicles = () => {
        if (!vehicleSelect || !customerSelect) return;

        const customerId = customerSelect.value;
        const currentValue = vehicleSelect.value;
        const matches = allVehicleOptions.filter((option) => option.value !== '' && option.customer === customerId);

        vehicleSelect.innerHTML = '';

        const placeholder = document.createElement('option');
        placeholder.value = '';
        if (!customerId) {
            placeholder.textContent = text('Select a customer first…', 'Select a customer first…');
        } else if (!matches.length) {
            placeholder.textContent = text('No vehicles for this customer', 'No vehicles for this customer');
        } else {
            placeholder.textContent = text('Select a vehicle…', 'Select a vehicle…');
        }
        vehicleSelect.appendChild(placeholder);

        matches.forEach((item) => {
            const option = document.createElement('option');
            option.value = item.value;
            option.textContent = item.label;
            option.dataset.customer = item.customer;
            if (item.value === currentValue) option.selected = true;
            vehicleSelect.appendChild(option);
        });

        // A selected option that is not valid for this customer must not be submitted.
        if (!matches.some((item) => item.value === vehicleSelect.value)) {
            vehicleSelect.value = '';
        }
        vehicleSelect.disabled = !customerId || !matches.length;

        if (vehicleHint) {
            vehicleHint.textContent = '';
            if (!customerId) {
                vehicleHint.textContent = text('Choose a customer to see their vehicles.', 'Choose a customer to see their vehicles.');
            } else if (!matches.length) {
                vehicleHint.appendChild(document.createTextNode(text('This customer has no vehicles yet. ', 'This customer has no vehicles yet. ')));
                const link = document.createElement('a');
                const basePath = document.querySelector('meta[name="pg-base-path"]')?.content || '';
                link.href = basePath + '/vehicle_form.php?customer_id=' + encodeURIComponent(customerId);
                link.target = '_blank';
                link.rel = 'noopener';
                link.textContent = text('Add a vehicle', 'Add a vehicle');
                vehicleHint.appendChild(link);
                vehicleHint.appendChild(document.createTextNode(text(' (opens in a new tab), then reload this page.', ' (opens in a new tab), then reload this page.')));
            } else {
                vehicleHint.textContent = matches.length + ' ' + text(matches.length === 1 ? 'vehicle' : 'vehicles', matches.length === 1 ? 'vehicle' : 'vehicles') + text(' for this customer.', ' for this customer.');
            }
        }
    };

    if (customerSelect) {
        filterVehicles();
        customerSelect.addEventListener('change', filterVehicles);
    }

    /* Line items and live totals. */
    const updateTotals = () => {
        if (!rowsContainer) return;

        let labor = 0;
        let parts = 0;

        rowsContainer.querySelectorAll('[data-item-row]').forEach((row) => {
            const type = row.querySelector('.item-type')?.value === 'part' ? 'part' : 'labor';
            const quantity = Math.max(0, numberValue(row.querySelector('.item-qty')));
            const unitPrice = Math.max(0, numberValue(row.querySelector('.item-price')));
            const lineTotal = Math.round(quantity * unitPrice * 100) / 100;

            if (type === 'part') parts += lineTotal;
            else labor += lineTotal;

            const lineTotalElement = row.querySelector('[data-line-total]');
            if (lineTotalElement) lineTotalElement.textContent = formatMoney(lineTotal);
        });

        const subtotal = Math.round((labor + parts) * 100) / 100;
        const discountInput = numberValue(document.getElementById('discount'));
        const discount = Math.min(subtotal, Math.max(0, discountInput));
        const taxRate = Math.min(100, Math.max(0, numberValue(document.getElementById('tax_rate'))));
        const taxable = Math.max(0, Math.round((subtotal - discount) * 100) / 100);
        const tax = Math.round(taxable * taxRate) / 100;
        const total = Math.round((taxable + tax) * 100) / 100;

        const setText = (id, text) => {
            const element = document.getElementById(id);
            if (element) element.textContent = text;
        };

        setText('sum-labor', formatMoney(labor));
        setText('sum-parts', formatMoney(parts));
        setText('sum-subtotal', formatMoney(subtotal));
        setText('sum-discount', '-' + formatMoney(discount));
        setText('sum-tax-label', '(' + (Math.round(taxRate * 100) / 100) + '%)');
        setText('sum-tax', formatMoney(tax));
        setText('sum-total', formatMoney(total));
    };

    if (rowsContainer) {
        form.addEventListener('input', (event) => {
            if (event.target instanceof Element && event.target.closest('#items-editor')) updateTotals();
        });

        form.addEventListener('input', (event) => {
            if (!(event.target instanceof Element)) return;
            if (['discount', 'tax_rate'].includes(event.target.id)) updateTotals();
        });

        rowsContainer.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target.closest('[data-remove-item]') : null;
            if (!target) return;
            const row = target.closest('[data-item-row]');
            if (row) row.remove();
            updateTotals();
        });

        if (addButton && template) {
            addButton.addEventListener('click', () => {
                const fragment = template.content.cloneNode(true);
                const row = fragment.querySelector('[data-item-row]');
                rowsContainer.appendChild(fragment);
                updateTotals();
                const description = row?.querySelector('.item-desc');
                if (description) description.focus();
            });
        }

        updateTotals();
    }
})();
