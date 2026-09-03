document.addEventListener('DOMContentLoaded', () => {
    const picker = document.querySelector('[data-theme-picker]');
    if (!picker) return;
    const root = document.documentElement;
    const original = picker.dataset.activeTheme || 'ace';
    const options = [...picker.querySelectorAll('input[name="theme"]')];
    const render = (value) => {
        root.dataset.uiTheme = value;
        picker.querySelectorAll('.theme-option').forEach((card) => card.classList.toggle('is-selected', card.querySelector('input')?.checked));
    };
    options.forEach((option) => option.addEventListener('change', () => render(option.value)));
    window.addEventListener('pagehide', () => { root.dataset.uiTheme = original; });
});
