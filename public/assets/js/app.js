document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-auto-submit]').forEach((control) => {
        control.addEventListener('change', () => control.form?.requestSubmit());
    });

    const category = document.querySelector('#category_id');
    const subcategory = document.querySelector('#subcategory_id');
    if (category && subcategory) {
        const filterSubcategories = () => {
            const selected = category.value;
            [...subcategory.options].forEach((option, index) => {
                if (index === 0) return;
                option.hidden = option.dataset.category !== selected;
                option.disabled = option.hidden;
                if (option.hidden && option.selected) subcategory.value = '';
            });
        };
        category.addEventListener('change', filterSubcategories);
        filterSubcategories();
    }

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
            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            form.querySelector('input:not([type="hidden"]), select, textarea')?.focus();
        });
    });

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm || 'Biztosan folytatja?')) event.preventDefault();
        });
    });
});
