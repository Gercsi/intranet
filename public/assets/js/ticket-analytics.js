document.addEventListener('DOMContentLoaded', () => {
    const source = document.querySelector('#ticket-analytics-data');
    if (!source || typeof Chart === 'undefined') return;
    let data = {}; try { data = JSON.parse(source.textContent || '{}'); } catch { return; }
    Chart.defaults.font.family = 'Arial, Helvetica, "Helvetica Neue", sans-serif';
    Chart.defaults.color = '#5f6669';
    const colors = ['#00567C', '#8A8D8E', '#FFBF3B', '#E2231A', '#9F3122', '#BCBBBA', '#236B4B', '#003B55'];
    const rows = (key) => Array.isArray(data[key]) ? data[key] : [];
    const common = { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } };
    const chart = (id, config) => { const canvas = document.querySelector(`#analytics-${id}`); if (canvas) new Chart(canvas, config); };
    const volume = rows('volume'); chart('volume', { type: 'line', data: { labels: volume.map(r => r.day), datasets: [{ label: 'Létrehozott', data: volume.map(r => r.created), borderColor: colors[0], backgroundColor: colors[0], tension: .25 }, { label: 'Megoldott', data: volume.map(r => r.resolved), borderColor: colors[6], backgroundColor: colors[6], tension: .25 }, { label: 'Lezárt', data: volume.map(r => r.closed), borderColor: colors[1], backgroundColor: colors[1], tension: .25 }] }, options: common });
    const grouped = (id, type = 'bar', horizontal = false) => { const values = rows(id); chart(id, { type, data: { labels: values.map(r => r.label), datasets: [{ label: 'Ticketek', data: values.map(r => r.value), backgroundColor: values.map((_, i) => colors[i % colors.length]), borderWidth: 0 }] }, options: type === 'doughnut' ? { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } } : { ...common, indexAxis: horizontal ? 'y' : 'x' } }); };
    grouped('status', 'doughnut'); grouped('priority'); grouped('category', 'bar', true); grouped('queue'); grouped('organization', 'bar', true);
    const sla = rows('sla'); chart('sla', { type: 'line', data: { labels: sla.map(r => r.day), datasets: [{ label: 'Compliance %', data: sla.map(r => r.value), borderColor: colors[0], backgroundColor: 'rgba(0,86,124,.12)', fill: true, tension: .25 }] }, options: { ...common, scales: { y: { beginAtZero: true, max: 100 } } } });

    const form = document.querySelector('[data-analytics-filters]');
    const format = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    form?.querySelectorAll('[data-date-range]').forEach(button => button.addEventListener('click', () => {
        const now = new Date(); let from = new Date(now); let to = new Date(now); const range = button.dataset.dateRange;
        if (/^\d+$/.test(range)) from.setDate(now.getDate() - Number(range) + 1);
        if (range === 'month') from = new Date(now.getFullYear(), now.getMonth(), 1);
        if (range === 'previous-month') { from = new Date(now.getFullYear(), now.getMonth() - 1, 1); to = new Date(now.getFullYear(), now.getMonth(), 0); }
        if (range === 'year') from = new Date(now.getFullYear(), 0, 1);
        form.elements.from.value = format(from); form.elements.to.value = format(to); form.requestSubmit();
    }));
});
