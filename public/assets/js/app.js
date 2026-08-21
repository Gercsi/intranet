document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('input[type="date"], input[type="datetime-local"]').forEach((input) => {
        const dateOnly = input.type === 'date';
        if (!input.min) input.min = dateOnly ? '1900-01-01' : '1900-01-01T00:00';
        if (!input.max) input.max = dateOnly ? '2100-12-31' : '2100-12-31T23:59';
    });

    const recurrence = document.querySelector('#event-recurrence');
    const recurrenceUntil = document.querySelector('#event-recurrence-until');
    if (recurrence && recurrenceUntil) {
        const updateRecurrence = () => {
            const disabled = recurrence.value === 'none';
            recurrenceUntil.disabled = disabled;
            recurrenceUntil.closest('.recurrence-dependent')?.classList.toggle('d-none', disabled);
        };
        recurrence.addEventListener('change', updateRecurrence);
        updateRecurrence();
    }
    document.querySelectorAll('[data-auto-submit]').forEach((control) => {
        control.addEventListener('change', () => control.form?.requestSubmit());
    });

    document.querySelectorAll('[data-admin-form="field"]').forEach((form) => {
        const type = form.elements.namedItem('field_type');
        const options = form.querySelector('[data-select-options]');
        const optionsInput = form.elements.namedItem('options_json');
        if (!type || !options || !optionsInput) return;
        const refresh = () => {
            const selectType = ['single_select', 'multi_select'].includes(type.value);
            options.classList.toggle('d-none', !selectType);
            optionsInput.required = selectType;
            optionsInput.disabled = !selectType;
        };
        type.addEventListener('change', refresh);
        type.addEventListener('field-type:refresh', refresh);
        refresh();
    });

    document.querySelectorAll('select[name="category_id"]').forEach((category) => {
        const scope = category.closest('form') || document;
        const subcategory = scope.querySelector('select[name="subcategory_id"]');
        if (!subcategory) return;
        const options = [...subcategory.options];
        const placeholder = options[0];
        const defaultLabel = placeholder?.textContent || 'Nincs kiválasztva';
        const refresh = (clearSelection) => {
            if (clearSelection) subcategory.value = '';
            const selectedCategory = category.value;
            let available = 0;
            options.forEach((option, index) => {
                if (index === 0) return;
                const visible = selectedCategory !== '' && option.dataset.category === selectedCategory;
                option.hidden = !visible;
                option.disabled = !visible;
                if (visible) available += 1;
                if (!visible && option.selected) subcategory.value = '';
            });
            subcategory.disabled = selectedCategory === '' || available === 0;
            if (placeholder) {
                placeholder.textContent = selectedCategory === ''
                    ? 'Válassz előbb kategóriát'
                    : (available === 0 ? (subcategory.dataset.emptyLabel || 'Nincs elérhető alkategória') : defaultLabel);
            }
        };
        category.addEventListener('change', () => refresh(true));
        category.addEventListener('dependent:refresh', () => refresh(false));
        refresh(false);
    });

    document.querySelectorAll('[data-admin-edit]').forEach((button) => {
        button.addEventListener('click', () => {
            const form = document.querySelector(`[data-admin-form="${button.dataset.adminEdit}"]`);
            if (!form) return;
            let values = {};
            try { values = JSON.parse(button.dataset.values || '{}'); } catch { return; }
            form.querySelectorAll('input[type="checkbox"]').forEach((input) => { input.checked = false; });
            Object.entries(values).forEach(([name, value]) => {
                const input = form.elements.namedItem(name);
                if (!input) return;
                if (input.type === 'checkbox') input.checked = Number(value) === 1 || value === true;
                else input.value = value ?? '';
            });
            form.querySelectorAll('select[name="category_id"]').forEach((input) => input.dispatchEvent(new Event('dependent:refresh')));
            form.querySelectorAll('select[name="field_type"]').forEach((input) => input.dispatchEvent(new Event('field-type:refresh')));
            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            form.querySelector('input:not([type="hidden"]), select, textarea')?.focus();
        });
    });

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm || 'Biztosan folytatja?')) event.preventDefault();
        });
    });

    document.querySelectorAll('[data-watcher-form]').forEach((form) => {
        const search = form.querySelector('[data-watcher-search]');
        const select = form.querySelector('[data-watcher-select]');
        const confirmation = form.querySelector('[name="outside_scope_confirmed"]');
        const options = select ? [...select.options] : [];
        search?.addEventListener('input', () => {
            const query = search.value.trim().toLocaleLowerCase();
            options.forEach((option, index) => { if (index > 0) option.hidden = query !== '' && !option.text.toLocaleLowerCase().includes(query); });
        });
        form.addEventListener('submit', (event) => {
            const selected = select?.selectedOptions[0];
            if (!selected || selected.value === '') return;
            if (selected.dataset.insideScope === '0') {
                const accepted = window.confirm('A kiválasztott felhasználó nem tartozik sem az igénylő, sem a megoldó szervezeti egységhez. Biztosan meg szeretnéd osztani vele a ticketet?');
                if (!accepted) { event.preventDefault(); return; }
                confirmation.value = '1';
            }
        });
    });
});
