document.addEventListener('DOMContentLoaded', () => {
    if (typeof window.DataTable !== 'function') return;

    const convertLegacyLists = () => {
        document.querySelectorAll('.admin-content .card-body > hr').forEach((separator) => {
            const first = separator.nextElementSibling;
            if (!first || first.matches('.table-responsive, table, script, style')) return;

            let records = [];
            let replaceTarget = null;
            if (first.classList.contains('list-group')) {
                records = [...first.children];
                replaceTarget = first;
            } else {
                let node = first;
                while (node && !node.matches('script, style')) {
                    const next = node.nextElementSibling;
                    if (node.matches('div, article')) records.push(node);
                    node = next;
                }
            }
            if (records.length === 0) return;

            const wrapper = document.createElement('div');
            wrapper.className = 'table-responsive admin-generated-table-wrap';
            const table = document.createElement('table');
            table.className = 'table align-middle admin-data-table';
            table.dataset.adminTable = 'true';
            table.innerHTML = '<thead><tr><th>Rekord</th><th data-orderable="false">Művelet</th></tr></thead><tbody></tbody>';
            const body = table.tBodies[0];

            records.forEach((record) => {
                const row = body.insertRow();
                const content = row.insertCell();
                const actions = row.insertCell();
                actions.className = 'admin-table-actions';
                let actionNodes = [...record.querySelectorAll(':scope > button, :scope > form, :scope > a.btn')];
                if (actionNodes.length === 0) {
                    const actionContainer = record.lastElementChild;
                    if (actionContainer?.matches('div') && actionContainer.querySelector('button, form, a.btn')) actionNodes = [actionContainer];
                }
                actionNodes.forEach((action) => actions.append(action));
                content.append(record);
            });
            wrapper.append(table);
            if (replaceTarget) replaceTarget.replaceWith(wrapper);
            else separator.after(wrapper);
            separator.remove();
        });
    };

    convertLegacyLists();

    document.querySelectorAll('.admin-content table, table[data-data-table]').forEach((table) => {
        if (!table.tHead || !table.tBodies.length || table.dataset.datatableInitialized === 'true') return;
        table.dataset.adminTable = 'true';
        table.dataset.pageLength = '5';
        table.dataset.datatableInitialized = 'true';
        table.classList.add('admin-data-table');
        const headers = [...table.tHead.querySelectorAll('th')];
        const nonSortable = headers
            .map((header, index) => ({ header, index }))
            .filter(({ header }) => header.dataset.orderable === 'false' || /^(művelet|műveletek)?$/i.test(header.textContent.trim()))
            .map(({ index }) => index);

        new DataTable(table, {
            pageLength: 5,
            lengthMenu: [5, 10, 15, 25, 100],
            responsive: true,
            autoWidth: false,
            order: [],
            columnDefs: nonSortable.length ? [{ targets: nonSortable, orderable: false, searchable: false }] : [],
            layout: {
                topStart: 'pageLength',
                topEnd: 'search',
                bottomStart: 'info',
                bottomEnd: 'paging'
            },
            language: {
                emptyTable: 'Nincs megjeleníthető rekord.',
                zeroRecords: 'Nincs a keresésnek megfelelő rekord.',
                search: 'Keresés:',
                searchPlaceholder: 'Kód, név, szervezet, státusz…',
                lengthMenu: '_MENU_ rekord oldalanként',
                info: '_START_–_END_ / _TOTAL_ rekord',
                infoEmpty: '0 rekord',
                infoFiltered: '(_MAX_ rekordból szűrve)',
                paginate: { first: 'Első', last: 'Utolsó', next: 'Következő', previous: 'Előző' }
            }
        });
    });
});
