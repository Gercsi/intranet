document.addEventListener('DOMContentLoaded', () => {
    const selects = [...document.querySelectorAll('.admin-content select[multiple]')];
    if (selects.length === 0 || typeof bootstrap === 'undefined') return;

    const modalElement = document.createElement('div');
    modalElement.className = 'modal fade';
    modalElement.tabIndex = -1;
    modalElement.setAttribute('aria-hidden', 'true');
    modalElement.innerHTML = `
        <div class="modal-dialog modal-dialog-scrollable modal-lg"><div class="modal-content">
            <div class="modal-header"><h2 class="modal-title h5"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Bezárás"></button></div>
            <div class="modal-body"><label class="form-label" for="searchable-multiselect-search">Keresés</label><input class="form-control mb-3" id="searchable-multiselect-search" type="search" placeholder="Keresés névre vagy kódra…" autocomplete="off"><div class="d-flex flex-wrap gap-2 mb-3"><button class="btn btn-sm btn-outline-secondary" type="button" data-select-visible>Összes kijelölése a jelenlegi szűrésben</button><button class="btn btn-sm btn-outline-secondary" type="button" data-clear-selection>Kijelölések törlése</button></div><div class="searchable-multiselect-options" role="group"></div></div>
            <div class="modal-footer justify-content-between"><div class="searchable-multiselect-count" role="status" aria-live="polite"></div><div class="d-flex gap-2"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Mégse</button><button type="button" class="btn btn-primary" data-save-selection>Kiválasztás mentése</button></div></div>
        </div></div>`;
    document.body.append(modalElement);
    const modal = new bootstrap.Modal(modalElement);
    const title = modalElement.querySelector('.modal-title');
    const search = modalElement.querySelector('#searchable-multiselect-search');
    const optionsContainer = modalElement.querySelector('.searchable-multiselect-options');
    const count = modalElement.querySelector('.searchable-multiselect-count');
    let active = null;
    let working = new Set();
    let opener = null;

    const groupOf = (option) => option.parentElement?.tagName === 'OPTGROUP' ? option.parentElement.label : (option.textContent.includes(' · ') ? option.textContent.split(' · ')[0] : '');
    const labelOf = (option) => option.textContent.trim();
    const visibleOptions = () => active ? [...active.options].filter((option) => !option.hidden && option.value !== '') : [];
    const updateCount = () => { count.textContent = `${working.size} jogosultság/érték kiválasztva`; };

    const renderOptions = () => {
        const term = search.value.trim().toLocaleLowerCase('hu');
        optionsContainer.replaceChildren();
        let lastGroup = null;
        let visible = 0;
        [...active.options].forEach((option, index) => {
            if (option.value === '') return;
            const searchable = `${option.textContent} ${option.dataset.search || ''}`.toLocaleLowerCase('hu');
            option.hidden = term !== '' && !searchable.includes(term);
            if (option.hidden) return;
            visible += 1;
            const group = groupOf(option);
            if (group && group !== lastGroup) {
                const heading = document.createElement('h3');
                heading.className = 'searchable-multiselect-group';
                heading.textContent = group;
                optionsContainer.append(heading);
                lastGroup = group;
            }
            const label = document.createElement('label');
            label.className = 'searchable-multiselect-option';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.className = 'form-check-input';
            checkbox.value = option.value;
            checkbox.id = `multi-option-${active.dataset.multiIndex}-${index}`;
            checkbox.checked = working.has(option.value);
            checkbox.addEventListener('change', () => { checkbox.checked ? working.add(option.value) : working.delete(option.value); updateCount(); });
            const text = document.createElement('span');
            text.textContent = labelOf(option);
            label.append(checkbox, text);
            optionsContainer.append(label);
        });
        if (visible === 0) {
            const empty = document.createElement('p');
            empty.className = 'text-secondary mb-0';
            empty.textContent = 'Nincs a keresésnek megfelelő elem.';
            optionsContainer.append(empty);
        }
        updateCount();
    };

    const updateSummary = (select) => {
        const summary = select._multiSummary;
        const selected = [...select.selectedOptions];
        summary.replaceChildren();
        if (selected.length === 0) {
            const empty = document.createElement('span');
            empty.className = 'text-secondary small';
            empty.textContent = 'Nincs kiválasztva elem.';
            summary.append(empty);
            return;
        }
        selected.slice(0, 2).forEach((option) => {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'selection-chip';
            chip.textContent = `${labelOf(option)} ×`;
            chip.setAttribute('aria-label', `${labelOf(option)} eltávolítása`);
            chip.addEventListener('click', () => { option.selected = false; updateSummary(select); });
            summary.append(chip);
        });
        if (selected.length > 2) {
            const more = document.createElement('span');
            more.className = 'selection-chip selection-chip-more';
            more.textContent = `+ ${selected.length - 2} további`;
            summary.append(more);
        }
    };

    selects.forEach((select, index) => {
        select.dataset.multiIndex = String(index);
        select.classList.add('searchable-multiselect-native');
        const wrapper = document.createElement('div');
        wrapper.className = 'searchable-multiselect';
        const summary = document.createElement('div');
        summary.className = 'searchable-multiselect-summary';
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-outline-primary btn-sm';
        const associatedLabel = select.labels?.[0]?.textContent.trim() || select.previousElementSibling?.textContent.trim() || 'Értékek';
        button.textContent = `${associatedLabel} módosítása`;
        button.addEventListener('click', () => { active = select; opener = button; working = new Set([...select.selectedOptions].map((option) => option.value)); title.textContent = associatedLabel; search.value = ''; renderOptions(); modal.show(); });
        select.after(wrapper);
        wrapper.append(summary, button);
        select._multiSummary = summary;
        updateSummary(select);
    });

    search.addEventListener('input', renderOptions);
    modalElement.querySelector('[data-select-visible]').addEventListener('click', () => { visibleOptions().forEach((option) => working.add(option.value)); renderOptions(); });
    modalElement.querySelector('[data-clear-selection]').addEventListener('click', () => { working.clear(); renderOptions(); });
    modalElement.querySelector('[data-save-selection]').addEventListener('click', () => { [...active.options].forEach((option) => { option.selected = working.has(option.value); }); active.dispatchEvent(new Event('change', { bubbles: true })); updateSummary(active); modal.hide(); });
    modalElement.addEventListener('shown.bs.modal', () => search.focus());
    modalElement.addEventListener('hidden.bs.modal', () => opener?.focus());
});
