document.addEventListener('DOMContentLoaded', () => {
    const labels = {
        query: 'Keresés', search: 'Keresés', code: 'Kód', name: 'Megnevezés', name_hu: 'Magyar név', name_en: 'Angol név',
        description: 'Leírás', category: 'Kategória', category_id: 'Kategória', subcategory_id: 'Alkategória', owner_organizational_unit_id: 'Tulajdonos szervezeti egység',
        organizational_unit_id: 'Szervezeti egység', source_organizational_unit_id: 'Forrás szervezeti egység', destination_organizational_unit_id: 'Cél szervezeti egység',
        requested_destination_organizational_unit_id: 'Kért cél szervezeti egység', parent_id: 'Szülő szervezeti egység', user_id: 'Felhasználó', group_id: 'Csoport', queue_id: 'Queue',
        role_id: 'Szerepkör', permission_ids: 'Permissionök', permission_code: 'Szükséges permission', view_permission_code: 'Mező megtekintési permissionje',
        default_workflow_id: 'Alapértelmezett workflow', workflow_id: 'Workflow', from_status_id: 'Kiinduló státusz', to_status_id: 'Célstátusz',
        priority_id: 'Prioritás', default_priority_id: 'Alapértelmezett prioritás', color: 'Badge színe', sort_order: 'Megjelenési sorrend', priority_order: 'Kiértékelési sorrend',
        type: 'Típus', ticket_prefix: 'Ticket azonosító prefix', field_key: 'Mező technikai kulcsa', field_type: 'Mező típusa', label_hu: 'Magyar címke', label_en: 'Angol címke',
        default_value: 'Alapértelmezett érték', validation_rules: 'Validációs szabályok', options_json: 'Választható opciók', template_id: 'Űrlapsablon', field_id: 'Dinamikus mező', option_key: 'Opció technikai kulcsa',
        version: 'Verzió', sla_behavior: 'SLA-viselkedés', sla_policy_id: 'SLA-szabályzat', policy_id: 'SLA-szabályzat', business_calendar_id: 'Üzleti naptár', calendar_id: 'Üzleti naptár',
        response_minutes: 'Válaszadási cél (perc)', resolution_minutes: 'Megoldási cél (perc)', warning_percent: 'Figyelmeztetési küszöb (%)', timezone: 'Időzóna',
        weekly_schedule: 'Heti munkarend', holiday_date: 'Dátum', working_hours: 'Munkaidő', default_assignee_user_id: 'Alapértelmezett ügyintéző',
        display_name: 'Teljes név', username: 'Felhasználónév', email: 'E-mail cím', locale: 'Nyelv', status: 'Állapot', reason: 'Indoklás', temporary_password: 'Ideiglenes jelszó',
        primary_organizational_unit_id: 'Elsődleges szervezeti egység', additional_organization_ids: 'További szervezeti tagságok', group_ids: 'Csoporttagságok', role_ids: 'Globális szerepkörök',
        manager_user_id: 'Vezető', scope_type: 'Jogosultsági scope típusa', scope_organizational_unit_id: 'Scope szervezeti egysége',
        title: 'Cím', summary: 'Rövid összefoglaló', slug: 'URL slug', author_user_id: 'Szerző', assignee_user_id: 'Hozzárendelt ügyintéző', requester_organizational_unit_id: 'Igénylő szervezeti egysége',
        organization_id: 'Szervezeti egység szűrő', organizational_unit_ids: 'Célzott szervezeti egységek', approval_status: 'Jóváhagyási státusz', status_id: 'Státusz', target_type: 'Célcsoport típusa',
        publish_at: 'Publikálás időpontja', publish_from: 'Publikálás kezdete', publish_to: 'Publikálás vége', expires_at: 'Lejárat időpontja', featured_image: 'Kiemelt kép',
        body: 'Megjegyzés', comment: 'Komment vagy megoldás', visibility: 'Láthatóság', waiting_reason_id: 'Várakozási ok', relation_type: 'Kapcsolat típusa', target_ticket_id: 'Kapcsolódó ticket belső ID',
        public_id: 'Ticketazonosító', view: 'Nézet', attachments: 'Csatolmányok', language: 'Tartalom nyelve'
    };
    const help = {
        code: 'Egyedi, stabil technikai azonosító. Kisbetű, szám, kötőjel vagy aláhúzás használható.',
        sort_order: 'A kisebb szám előrébb jelenik meg.', priority_order: 'A kisebb számú szabály kerül előbb kiértékelésre.',
        field_key: 'A mező adatbázisban használt stabil kulcsa; később lehetőleg ne nevezze át.', option_key: 'Az opció stabil technikai azonosítója.',
        permission_code: 'Csak az ezzel a permissionnel rendelkező felhasználó hajthatja végre az átmenetet.', view_permission_code: 'Üresen hagyva nincs külön mezőszintű permission-korlátozás.',
        validation_rules: 'JSON formátum, például: {"min":1,"max":100}.', options_json: 'Select mező választható értékei JSON objektumként.', weekly_schedule: 'JSON formátumú heti munkarend.', working_hours: 'Opcionális JSON munkaidő-felülírás.',
        sla_behavior: 'Meghatározza, hogy a státuszváltás folytatja, szünetelteti vagy lezárja az SLA mérését.', ticket_prefix: 'A generált ticketazonosítók eleje, például IT vagy HR.',
        scope_type: 'GLOBAL esetén minden szervezeti egységre, ORGANIZATION esetén csak a kijelölt szervezeti fára érvényes.'
    };

    const normalizedName = (control) => (control.name || '').replace(/\[\]$/, '');
    const hasVisibleLabel = (control) => {
        if (control.labels && control.labels.length > 0) return true;
        const previous = control.previousElementSibling;
        return previous?.tagName === 'LABEL';
    };
    const fallback = (name) => name.replace(/_id$/, '').replaceAll('_', ' ').replace(/^./, (letter) => letter.toUpperCase());

    document.querySelectorAll('.employee-content input, .employee-content select, .employee-content textarea, .admin-content input, .admin-content select, .admin-content textarea').forEach((control, index) => {
        const type = (control.getAttribute('type') || '').toLowerCase();
        if (!control.name || control.closest('.survey-question') || ['hidden', 'checkbox', 'radio', 'submit', 'button', 'reset'].includes(type) || hasVisibleLabel(control)) return;
        const name = normalizedName(control);
        const text = control.dataset.label || labels[name] || control.getAttribute('placeholder') || fallback(name);
        if (!text) return;
        if (!control.id) control.id = `field-${name.replace(/[^a-zA-Z0-9_-]/g, '-')}-${index}`;
        const label = document.createElement('label');
        label.className = 'form-label auto-field-label';
        label.htmlFor = control.id;
        label.textContent = text;
        control.before(label);
        if (help[name] && !(control.nextElementSibling?.classList.contains('form-text'))) {
            const hint = document.createElement('div');
            hint.className = 'form-text auto-field-help';
            hint.textContent = help[name];
            control.after(hint);
            const hintId = `${control.id}-help`;
            hint.id = hintId;
            control.setAttribute('aria-describedby', [control.getAttribute('aria-describedby'), hintId].filter(Boolean).join(' '));
        }
    });
});
