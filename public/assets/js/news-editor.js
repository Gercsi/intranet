document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.rich-text-source').forEach((source) => {
        const editor = document.querySelector(`.rich-text-editor[data-source="${source.id}"]`);
        if (!editor) return;
        editor.innerHTML = source.value;
        source.classList.add('visually-hidden');
        const synchronize = () => { source.value = editor.innerHTML; };
        editor.addEventListener('input', synchronize);
        const form = source.closest('form');
        form?.addEventListener('submit', synchronize);
        editor.parentElement?.querySelectorAll('[data-command]').forEach((button) => {
            button.addEventListener('click', () => {
                editor.focus();
                const command = button.dataset.command;
                let value = button.dataset.value || null;
                if (command === 'createLink') {
                    value = window.prompt('https://');
                    if (!value) return;
                    try { const url = new URL(value); if (!['http:', 'https:'].includes(url.protocol)) return; } catch { return; }
                }
                document.execCommand(command, false, value);
            });
        });
    });
});
