document.addEventListener('DOMContentLoaded', () => {
    const button = document.getElementById('load-ace-newsletter-sample');
    const field = document.getElementById('newsletter-blocks');
    const data = document.getElementById('ace-newsletter-sample-data');

    if (button && field && data) {
        button.addEventListener('click', () => {
            if (field.value.trim() !== '' && !window.confirm('A jelenlegi blokk-konfiguráció helyére betöltsem az ACE mintát?')) return;

            try {
                field.value = JSON.stringify(JSON.parse(data.value), null, 2);
                field.dispatchEvent(new Event('input', { bubbles: true }));
                field.focus();
            } catch (error) {
                window.alert('Az ACE minta jelenleg nem tölthető be. Kérjük, frissítse az oldalt.');
            }
        });
    }

    const editor = document.getElementById('newsletter-editor-form');
    const frame = document.getElementById('newsletter-live-preview-frame');
    const status = document.getElementById('newsletter-live-preview-status');
    if (!editor || !frame || !status || !editor.dataset.livePreviewUrl) return;

    const previewForm = document.createElement('form');
    previewForm.method = 'post';
    previewForm.action = editor.dataset.livePreviewUrl;
    previewForm.target = frame.name;
    previewForm.hidden = true;
    document.body.appendChild(previewForm);

    let timer;
    let submitted = false;
    const setStatus = (label, style) => {
        status.textContent = label;
        status.className = `badge text-bg-${style}`;
    };
    const refresh = () => {
        if (field) {
            try { JSON.parse(field.value); } catch (error) {
                setStatus('Hibás JSON', 'danger');
                return;
            }
        }
        previewForm.replaceChildren();
        for (const [name, value] of new FormData(editor).entries()) {
            if (typeof value !== 'string') continue;
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            previewForm.appendChild(input);
        }
        submitted = true;
        setStatus('Frissítés…', 'secondary');
        previewForm.submit();
    };
    const schedule = () => {
        window.clearTimeout(timer);
        setStatus('Változás…', 'warning');
        timer = window.setTimeout(refresh, 450);
    };

    editor.addEventListener('input', schedule);
    editor.addEventListener('change', schedule);
    frame.addEventListener('load', () => {
        if (submitted) setStatus('Naprakész', 'success');
    });
    window.setTimeout(refresh, 50);
});
