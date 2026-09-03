document.addEventListener('DOMContentLoaded', () => {
    const input = document.querySelector('textarea[name="blocks_json"]');
    if (!input) return;

    const templates = {
        heading: {type: 'heading', text: 'Új fejezet'}, rich_text: {type: 'rich_text', html: '<p>Új szöveges tartalom</p>'},
        image: {type: 'image', url: 'https://', caption: 'Képaláírás'}, image_text: {type: 'image_text', url: 'https://', html: '<p>Kép melletti szöveg</p>'},
        two_column: {type: 'two_column', left_html: '<p>Bal oszlop</p>', right_html: '<p>Jobb oszlop</p>'}, callout: {type: 'callout', text: 'Kiemelt információ'},
        warning: {type: 'warning', text: 'Figyelmeztetés'}, info: {type: 'info', text: 'Fontos információ'}, file: {type: 'file', url: '/training-files/ID', text: 'Fájl megnyitása'},
        download: {type: 'download', url: '/training-files/ID', text: 'Dokumentum letöltése'}, video: {type: 'video', url: 'https://'}, media: {type: 'media', url: 'https://'},
        quiz_question: {type: 'quiz_question', text: 'Köztes kérdés'}, knowledge_check: {type: 'knowledge_check', text: 'Tudásellenőrzés'}, divider: {type: 'divider'},
    };
    const fields = {
        heading: [['text', 'Címsor', 'input']], rich_text: [['html', 'Formázott HTML', 'textarea']], image: [['url', 'Kép URL', 'input'], ['caption', 'Képaláírás', 'input']],
        image_text: [['url', 'Kép URL', 'input'], ['html', 'Szöveg', 'textarea']], two_column: [['left_html', 'Bal oszlop', 'textarea'], ['right_html', 'Jobb oszlop', 'textarea']],
        callout: [['text', 'Kiemelt szöveg', 'textarea']], warning: [['text', 'Figyelmeztetés', 'textarea']], info: [['text', 'Információ', 'textarea']],
        file: [['url', 'Fájl URL', 'input'], ['text', 'Link szövege', 'input']], download: [['url', 'Fájl URL', 'input'], ['text', 'Link szövege', 'input']],
        video: [['url', 'Videó URL', 'input']], media: [['url', 'Média URL', 'input']], quiz_question: [['text', 'Kérdés / instrukció', 'textarea']],
        knowledge_check: [['text', 'Kérdés / instrukció', 'textarea']], divider: [],
    };

    let blocks = parse();
    const host = input.parentElement, toolbar = document.createElement('div'), shell = document.createElement('div'), editor = document.createElement('div'), list = document.createElement('div'), preview = document.createElement('div'), advanced = document.createElement('details'), summary = document.createElement('summary');
    toolbar.className = 'training-block-toolbar'; shell.className = 'training-block-editor-shell'; editor.className = 'training-block-visual'; list.className = 'training-block-list'; preview.className = 'training-block-preview'; preview.setAttribute('aria-live', 'polite'); advanced.className = 'training-json-advanced'; summary.textContent = 'Haladó JSON szerkesztés';
    advanced.append(summary, input); editor.append(list, advanced); shell.append(editor, preview); const fieldLabel = host.querySelector('.form-label'); fieldLabel.insertAdjacentElement('afterend', toolbar); toolbar.insertAdjacentElement('afterend', shell);

    Object.entries(templates).forEach(([type, template]) => {
        const button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-sm btn-outline-secondary'; button.textContent = '+ ' + type.replaceAll('_', ' ');
        button.addEventListener('click', () => { blocks.push(structuredClone(template)); sync(); render(); }); toolbar.append(button);
    });
    input.addEventListener('input', () => { const parsed = parse(false); if (parsed) { blocks = parsed; render(); } });

    function parse(report = true) {
        try { const value = JSON.parse(input.value || '[]'); if (!Array.isArray(value)) throw new Error(); input.setCustomValidity(''); return value; }
        catch { if (report) { input.setCustomValidity('A tartalmi blokkok JSON formátuma hibás.'); input.reportValidity(); } return report ? [] : null; }
    }
    function sync() { input.value = JSON.stringify(blocks, null, 2); input.setCustomValidity(''); }
    function move(from, to) { if (to < 0 || to >= blocks.length || from === to) return; const [item] = blocks.splice(from, 1); blocks.splice(to, 0, item); sync(); render(); }
    function render() { renderCards(); renderPreview(); }
    function renderCards() {
        list.replaceChildren();
        blocks.forEach((block, index) => {
            const card = document.createElement('article'); card.className = 'training-block-card'; card.draggable = true;
            card.addEventListener('dragstart', event => { event.dataTransfer.setData('text/plain', String(index)); card.classList.add('is-dragging'); }); card.addEventListener('dragend', () => card.classList.remove('is-dragging')); card.addEventListener('dragover', event => event.preventDefault()); card.addEventListener('drop', event => { event.preventDefault(); move(Number(event.dataTransfer.getData('text/plain')), index); });
            const head = document.createElement('div'), title = document.createElement('strong'), actions = document.createElement('div'); head.className = 'training-block-card-head'; actions.className = 'btn-group btn-group-sm'; title.textContent = (index + 1) + '. ' + String(block.type || 'ismeretlen').replaceAll('_', ' ');
            [['↑', index - 1, 'Blokk feljebb'], ['↓', index + 1, 'Blokk lejjebb']].forEach(([label, target, aria]) => { const button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-outline-secondary'; button.textContent = label; button.setAttribute('aria-label', aria); button.addEventListener('click', () => move(index, target)); actions.append(button); });
            const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'btn btn-outline-danger'; remove.textContent = '×'; remove.setAttribute('aria-label', 'Blokk törlése'); remove.addEventListener('click', () => { blocks.splice(index, 1); sync(); render(); }); actions.append(remove); head.append(title, actions); card.append(head);
            (fields[block.type] || [['text', 'Tartalom', 'textarea']]).forEach(([key, labelText, kind]) => card.append(control(block, key, labelText, kind)));
            const layout = document.createElement('div'); layout.className = 'row g-2 mt-1'; layout.append(selectControl(block, 'alignment', 'Igazítás', ['left', 'center', 'right']), selectControl(block, 'width', 'Szélesség', ['normal', 'narrow', 'wide', 'full']), selectControl(block, 'background', 'Háttér', ['default', 'subtle', 'accent'])); card.append(layout); list.append(card);
        });
        if (!blocks.length) { const empty = document.createElement('p'); empty.className = 'empty-state'; empty.textContent = 'Adj hozzá tartalmi blokkot az eszköztárról.'; list.append(empty); }
    }
    function control(block, key, labelText, kind) {
        const wrap = document.createElement('label'), field = document.createElement(kind); wrap.className = 'form-label d-block mt-2'; wrap.append(document.createTextNode(labelText)); field.className = 'form-control'; if (kind === 'textarea') field.rows = 3; field.value = String(block[key] || ''); field.addEventListener('input', () => { block[key] = field.value; sync(); renderPreview(); }); wrap.append(field); return wrap;
    }
    function selectControl(block, key, labelText, options) {
        const wrap = document.createElement('label'), select = document.createElement('select'); wrap.className = 'col-12 col-md-4 form-label'; wrap.append(document.createTextNode(labelText)); select.className = 'form-select form-select-sm'; options.forEach(value => { const option = document.createElement('option'); option.value = value; option.textContent = value; option.selected = (block[key] || options[0]) === value; select.append(option); }); select.addEventListener('change', () => { block[key] = select.value; sync(); renderPreview(); }); wrap.append(select); return wrap;
    }
    function renderPreview() {
        preview.replaceChildren();
        blocks.forEach((block, index) => {
            const section = document.createElement('section'); section.className = 'training-preview-block training-preview-' + String(block.background || 'default'); section.style.textAlign = ['left', 'center', 'right'].includes(block.alignment) ? block.alignment : 'left';
            const label = document.createElement('small'); label.textContent = (index + 1) + '. ' + String(block.type || 'ismeretlen').replaceAll('_', ' '); section.append(label);
            if (block.type === 'divider') section.append(document.createElement('hr'));
            else if (block.type === 'two_column') { const row = document.createElement('div'); row.className = 'training-preview-columns'; row.append(textBox(block.left_html), textBox(block.right_html)); section.append(row); }
            else { const content = document.createElement(block.type === 'heading' ? 'h3' : 'p'); content.textContent = plain(block.text || block.caption || block.html || block.url || ''); section.append(content); } preview.append(section);
        });
        if (!blocks.length) preview.textContent = 'Az előnézet itt jelenik meg.';
    }
    function textBox(value) { const box = document.createElement('div'); box.textContent = plain(value || ''); return box; }
    function plain(value) { const parsed = new DOMParser().parseFromString(String(value), 'text/html'); return parsed.body.textContent || ''; }
    render();
});
