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

    /* New-job quick customer/vehicle search. */
    const quickRoot = document.getElementById('quick-entry');
    if (quickRoot) {
        const quickInput = document.getElementById('quick_search');
        const quickResults = document.getElementById('quick-results');
        const quickSelected = document.getElementById('quick-selected');
        const quickSelectedCustomer = document.getElementById('quick-selected-customer');
        const quickSelectedVehicle = document.getElementById('quick-selected-vehicle');
        const quickSelectedVehicleRow = document.getElementById('quick-selected-vehicle-row');
        const quickNewFields = document.getElementById('quick-new-fields');
        const quickNewNameField = document.getElementById('quick-new-customer-name-field');
        const quickNewPhoneField = document.getElementById('quick-new-customer-phone-field');
        const quickNewPlateField = document.getElementById('quick-new-vehicle-plate-field');
        const quickCustomerId = document.getElementById('quick_customer_id');
        const quickVehicleId = document.getElementById('quick_vehicle_id');
        const quickClear = document.getElementById('quick-clear');
        const basePath = document.querySelector('meta[name="pg-base-path"]')?.content || '';

        let searchTimer = null;
        let activeRequest = null;

        const showResults = () => {
            quickResults.hidden = false;
            quickInput.setAttribute('aria-expanded', 'true');
        };
        const hideResults = () => {
            quickResults.hidden = true;
            quickInput.setAttribute('aria-expanded', 'false');
            quickResults.replaceChildren();
        };
        const abortActive = () => {
            if (activeRequest) {
                activeRequest.abort();
                activeRequest = null;
            }
        };
        const showMessage = (message) => {
            quickResults.replaceChildren();
            const div = document.createElement('div');
            div.className = 'quick-message';
            div.textContent = message;
            quickResults.appendChild(div);
            showResults();
        };
        const options = () => Array.from(quickResults.querySelectorAll('button.quick-option'));

        const setSelection = (customer, vehicle) => {
            abortActive();
            const c = customer ? {
                id: Number(customer.id) || 0,
                name: String(customer.name || ''),
                phone: String(customer.phone || ''),
            } : null;
            const v = vehicle ? {
                id: Number(vehicle.id) || 0,
                label: String(vehicle.label || ''),
            } : null;

            quickCustomerId.value = c ? String(c.id) : '0';
            quickVehicleId.value = v ? String(v.id) : '0';
            quickSelected.hidden = !c;
            quickSelectedCustomer.textContent = c
                ? c.name + (c.phone !== '' ? ' · ' + c.phone : '')
                : '';
            quickSelectedVehicleRow.hidden = !v;
            quickSelectedVehicle.textContent = v ? v.label : '';

            if (c) {
                quickNewNameField.hidden = true;
                quickNewPhoneField.hidden = true;
                quickNewPlateField.hidden = !!v;
                quickNewFields.hidden = !!v;
            } else {
                quickNewNameField.hidden = false;
                quickNewPhoneField.hidden = false;
                quickNewPlateField.hidden = false;
                quickNewFields.hidden = false;
            }

            quickInput.value = '';
            hideResults();
        };

        const appendGroup = (group) => {
            const customer = group.customer || {};
            const groupEl = document.createElement('div');
            groupEl.className = 'quick-group';

            const customerButton = document.createElement('button');
            customerButton.type = 'button';
            customerButton.className = 'quick-option quick-customer';
            const customerName = document.createElement('span');
            customerName.className = 'quick-option-title';
            customerName.textContent = customer.name || '';
            customerButton.appendChild(customerName);
            if (customer.phone) {
                const customerPhone = document.createElement('span');
                customerPhone.className = 'quick-option-meta';
                customerPhone.textContent = customer.phone;
                customerButton.appendChild(customerPhone);
            }
            customerButton.addEventListener('click', () => {
                setSelection(customer, null);
                quickInput.focus();
            });
            groupEl.appendChild(customerButton);

            const vehicles = Array.isArray(group.vehicles) ? group.vehicles : [];
            if (!vehicles.length) {
                const empty = document.createElement('div');
                empty.className = 'quick-group-note';
                empty.textContent = text('No vehicles yet — select this customer to add one.', 'No vehicles yet — select this customer to add one.');
                groupEl.appendChild(empty);
            }
            vehicles.forEach((vehicle) => {
                const vehicleButton = document.createElement('button');
                vehicleButton.type = 'button';
                vehicleButton.className = 'quick-option quick-vehicle';
                const plate = document.createElement('span');
                plate.className = 'quick-option-title';
                plate.textContent = vehicle.plate || vehicle.label || '';
                vehicleButton.appendChild(plate);
                if (vehicle.name) {
                    const model = document.createElement('span');
                    model.className = 'quick-option-meta';
                    model.textContent = vehicle.name;
                    vehicleButton.appendChild(model);
                }
                vehicleButton.addEventListener('click', () => {
                    setSelection(customer, vehicle);
                    quickInput.focus();
                });
                groupEl.appendChild(vehicleButton);
            });
            if (group.more) {
                const more = document.createElement('div');
                more.className = 'quick-group-note';
                more.textContent = text('More vehicles match. Type more of the plate to narrow the list.', 'More vehicles match. Type more of the plate to narrow the list.');
                groupEl.appendChild(more);
            }
            quickResults.appendChild(groupEl);
        };

        const renderGroups = (groups) => {
            quickResults.replaceChildren();
            if (!groups.length) {
                showMessage(text('No matching customers or vehicles.', 'No matching customers or vehicles.'));
                return;
            }
            groups.forEach(appendGroup);
            showResults();
        };

        const runSearch = (query) => {
            abortActive();
            activeRequest = new AbortController();
            showMessage(text('Searching…', 'Searching…'));
            fetch(basePath + '/order_quick_search.php?q=' + encodeURIComponent(query), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                signal: activeRequest.signal,
            })
                .then((response) => {
                    if (!response.ok) throw new Error('Search failed');
                    return response.json();
                })
                .then((data) => {
                    if (quickInput.value.trim() !== query) return;
                    renderGroups(Array.isArray(data.groups) ? data.groups : []);
                })
                .catch((error) => {
                    if (error && error.name === 'AbortError') return;
                    showMessage(text('Search failed. Try again.', 'Search failed. Try again.'));
                });
        };

        quickInput.addEventListener('input', () => {
            clearTimeout(searchTimer);
            const query = quickInput.value.trim();
            if (query === '') {
                abortActive();
                hideResults();
                return;
            }
            searchTimer = setTimeout(() => runSearch(query), 180);
        });

        quickInput.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                hideResults();
            } else if (event.key === 'ArrowDown' && !quickResults.hidden) {
                const list = options();
                if (list.length) {
                    event.preventDefault();
                    list[0].focus();
                }
            } else if (event.key === 'Enter' && !quickResults.hidden && options().length) {
                event.preventDefault();
            }
        });

        quickResults.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                hideResults();
                quickInput.focus();
                return;
            }
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            const list = options();
            const index = list.indexOf(document.activeElement);
            if (index < 0) return;
            event.preventDefault();
            const next = list[event.key === 'ArrowDown' ? index + 1 : index - 1];
            if (next) next.focus();
        });

        quickClear.addEventListener('click', () => {
            setSelection(null, null);
            quickInput.focus();
        });
        document.addEventListener('click', (event) => {
            if (!quickRoot.contains(event.target)) hideResults();
        });

        let initial = { customer: null, vehicle: null };
        try {
            initial = JSON.parse(quickRoot.dataset.selected || '{}');
        } catch (error) {
            initial = { customer: null, vehicle: null };
        }
        setSelection(initial.customer || null, initial.vehicle || null);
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
