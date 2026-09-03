<div class="page-header"><div><div class="page-eyebrow">Training Center</div><h1 class="page-title">Képzéseim</h1><p class="page-description">Kötelező és választható képzések, határidők és certificate-ek.</p></div></div>
<form method="get" action="<?= $e($url('/training')) ?>" class="card card-body mb-4"><div class="row g-2 align-items-end"><div class="col-12 col-md"><label class="form-label" for="training-search">Keresés course, kategória, képzettség vagy trainer szerint</label><input class="form-control" id="training-search" name="q" value="<?= $e($search) ?>" placeholder="Például: tűzvédelem"></div><div class="col-12 col-md-auto"><button class="btn btn-primary w-100" type="submit">Keresés</button></div><?php if($search!==''):?><div class="col-12 col-md-auto"><a class="btn btn-outline-secondary w-100" href="<?= $e($url('/training')) ?>">Szűrés törlése</a></div><?php endif;?></div></form>
<?php
$groups = [
    'not_started' => 'Kötelező / még nem kezdett', 'in_progress' => 'Folyamatban',
    'exam_available' => 'Vizsgára vár', 'pending_grading' => 'Értékelésre vár',
    'overdue' => 'Lejárt határidejű', 'failed' => 'Sikertelen',
    'completed' => 'Elvégzett', 'expired' => 'Lejárt',
];
foreach ($groups as $status => $label):
    $items = array_values(array_filter($enrollments, fn ($item) => $item['status'] === $status));
    if (!$items) continue;
?>
<section class="mb-4"><h2 class="h5 mb-3"><?= $e($label) ?></h2><div class="training-card-grid">
<?php foreach ($items as $item): ?><a class="training-card" href="<?= $e($url('/training/'.$item['id'])) ?>">
    <span class="story-kicker"><?= $e($item['course_code']) ?> · v<?= (int)$item['version_number'] ?></span>
    <strong><?= $e($item['course_title']) ?></strong>
    <span class="text-secondary small"><?= $e($item['classroom_name']) ?> · <?= (int)$item['estimated_duration_minutes'] ?> perc</span>
    <progress class="w-100 mt-3" max="100" value="<?= (float)$item['progress_percentage'] ?>"><?= (float)$item['progress_percentage'] ?>%</progress>
    <span class="d-flex justify-content-between gap-2 small"><span><?= $e(strtoupper($item['status'])) ?></span><span><?= $e($item['due_at'] ? 'Határidő: '.$dateOnly($item['due_at']) : 'Nincs határidő') ?></span></span>
</a><?php endforeach; ?></div></section>
<?php endforeach; ?>
<section><h2 class="h5 mb-3">Certificate-ek</h2><?php if (!$certificates): ?><div class="empty-state">Még nincs kiadott certificate.</div><?php else: ?><div class="training-card-grid"><?php foreach ($certificates as $cert): ?><article class="training-card"><span class="badge text-bg-<?= $cert['status']==='valid'?'success':'danger' ?>"><?= $e(strtoupper($cert['status'])) ?></span><strong><?= $e($cert['course_title']) ?></strong><span class="small text-secondary"><?= $e($cert['certificate_number']) ?></span><span class="small"><?= $cert['expires_at']?'Lejár: '.$e($dateOnly($cert['expires_at'])):'Nem jár le' ?></span><a class="btn btn-sm btn-outline-primary mt-2" target="_blank" href="<?= $e($url('/training/certificates/'.$cert['id'].'.pdf')) ?>">Certificate PDF</a></article><?php endforeach; ?></div><?php endif; ?></section>
