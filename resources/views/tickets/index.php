<?php $badge=static fn(string $c):string=>in_array($c,['primary','secondary','success','danger','warning','info','dark'],true)?$c:'secondary'; ?>
<div class="page-header">
    <div class="page-header-copy"><p class="page-eyebrow"><?= $e($locale === 'en' ? 'Self-service' : 'Ügyintézés') ?></p><h1 class="page-title">Ticketek</h1><p class="page-description">Saját és hozzám rendelt ticketek.</p></div>
    <div class="page-actions"><?php if($canAny('ticket.create')): ?><a class="btn btn-primary" href="<?= $e($url('/tickets/create')) ?>">Új ticket</a><?php endif; ?></div>
</div>
<div class="ticket-view-tabs nav nav-pills gap-2 mb-3 overflow-x-auto flex-nowrap">
<?php foreach(['requester'=>'Saját ticketjeim','created'=>'Általam létrehozott','watched'=>'Követett','assigned'=>'Hozzám rendelt','queue'=>'Queue ticketjei','unassigned'=>'Nincs felelős','waiting'=>'Várakozik','breached'=>'Lejárt SLA','critical'=>'Kritikus','recent'=>'Nemrég frissült'] as $key=>$label): ?>
    <a class="nav-link text-nowrap <?= $view===$key?'active':'' ?>" href="<?= $e($url('/tickets?view='.$key)) ?>"><?= $e($label) ?></a>
<?php endforeach; ?>
</div>
<form class="filter-panel mb-3" method="get">
    <input type="hidden" name="view" value="<?= $e($view) ?>">
    <div class="row g-2">
        <div class="col-12 col-md-3"><label class="form-label" for="ticket-search">Keresés</label><input class="form-control" id="ticket-search" name="query" value="<?= $e($filters['query']??'') ?>" placeholder="Cím vagy leírás"></div>
        <div class="col-6 col-md-2"><label class="form-label" for="ticket-public-id">Ticket azonosító</label><input class="form-control" id="ticket-public-id" name="public_id" value="<?= $e($filters['public_id']??'') ?>" placeholder="pl. IT-2026-0012"></div>
        <div class="col-6 col-md-2"><label class="form-label" for="ticket-status">Státusz</label><select class="form-select" id="ticket-status" name="status_id"><option value="">Minden státusz</option><?php foreach($options['statuses'] as $item): ?><option value="<?= (int)$item['id'] ?>" <?= (string)($filters['status_id']??'')===(string)$item['id']?'selected':'' ?>><?= $e($locale==='en'?($item['name_en']??$item['code']):($item['name_hu']??$item['code'])) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><label class="form-label" for="ticket-priority">Prioritás</label><select class="form-select" id="ticket-priority" name="priority_id"><option value="">Minden prioritás</option><?php foreach($options['priorities'] as $item): ?><option value="<?= (int)$item['id'] ?>" <?= (string)($filters['priority_id']??'')===(string)$item['id']?'selected':'' ?>><?= $e($locale==='en'?($item['name_en']??$item['code']):($item['name_hu']??$item['code'])) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><label class="form-label" for="ticket-category">Kategória</label><select class="form-select" id="ticket-category" name="category_id"><option value="">Minden kategória</option><?php foreach($options['categories'] as $item): ?><option value="<?= (int)$item['id'] ?>" <?= (string)($filters['category_id']??'')===(string)$item['id']?'selected':'' ?>><?= $e($locale==='en'?$item['name_en']:$item['name_hu']) ?></option><?php endforeach; ?></select></div>
        <div class="col-12 col-md-1 d-flex align-items-end"><button class="btn btn-outline-primary w-100">Szűrés</button></div>
    </div>
</form>
<div class="surface overflow-hidden">
<?php if($items===[]): ?><div class="empty-state border-0"><p class="mb-3">Ebben a nézetben jelenleg nincs ticket.</p><?php if($canAny('ticket.create')): ?><a class="btn btn-primary" href="<?= $e($url('/tickets/create')) ?>">Új ticket</a><?php endif; ?></div><?php else: ?>
    <div class="table-responsive"><table class="table align-middle mb-0 ticket-table" data-data-table><thead><tr><th>Ticket</th><th>Státusz</th><th>Prioritás</th><th class="d-none d-lg-table-cell">Igénylő</th><th class="d-none d-xl-table-cell">Queue / felelős</th><th>Frissítve</th></tr></thead><tbody>
    <?php foreach($items as $item): ?><tr>
        <td><a class="ticket-primary-link" href="<?= $e($url('/tickets/'.(int)$item['id'])) ?>"><span class="ticket-primary-id"><?= $e($item['public_id']) ?></span><span class="ticket-primary-title"><?= $e($item['title']) ?></span></a><div class="small text-secondary"><?= $e($item['category_name']) ?><?= $item['subcategory_name']!==''?' · '.$e($item['subcategory_name']):'' ?><?= $item['visibility']==='restricted'?' · Érzékeny':'' ?></div></td>
        <td><span class="badge status-badge text-bg-<?= $e($badge((string)$item['status_color'])) ?>"><?= $e($item['status_name']) ?></span></td>
        <td><span class="badge text-bg-<?= $e($badge((string)$item['priority_color'])) ?>"><?= $e($item['priority_name']) ?></span></td>
        <td class="d-none d-lg-table-cell"><?= $e($item['requester_name']) ?></td><td class="d-none d-xl-table-cell"><div><?= $e($item['queue_name']?:$item['destination_name']) ?></div><small class="text-secondary"><?= $e($item['assignee_name']?:'Nincs felelős') ?></small></td><td class="text-nowrap" data-order="<?= $e($item['updated_at']) ?>"><small><?= $e($dateTime($item['updated_at'])) ?></small></td>
    </tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?>
</div>
