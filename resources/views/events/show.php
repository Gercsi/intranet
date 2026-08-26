<?php
$featured = array_values(array_filter($files, static fn (array $file): bool => $file['purpose'] === 'featured'));
$attachments = array_values(array_filter($files, static fn (array $file): bool => $file['purpose'] === 'attachment'));
?>
<div class="event-detail mx-auto">
    <nav class="breadcrumb" aria-label="<?= $e($locale === 'en' ? 'Breadcrumb' : 'Morzsamenü') ?>"><a href="<?= $e($url('/events')) ?>"><?= $e($locale === 'en' ? 'Events' : 'Események') ?></a></nav>
    <?php if ($registrationSaved): ?><div class="alert alert-success" role="status"><?= $e($locale === 'en' ? 'The registration action was successful.' : 'A regisztrációs művelet sikerült.') ?></div><?php endif; ?>
    <article>
        <header class="article-header"><div class="story-kicker"><?= $e($locale === 'en' ? $event['category_name_en'] : $event['category_name']) ?> · <?= $e(strtoupper($event['language'])) ?><?php if ($event['status'] === 'cancelled'): ?> · <?= $e($locale === 'en' ? 'Cancelled' : 'Lemondva') ?><?php endif; ?></div><h1><?= $e($event['title']) ?></h1><p class="lead text-secondary"><?= $e($event['summary']) ?></p><dl class="event-meta"><dt><?= $e($locale === 'en' ? 'Organizer' : 'Szervező') ?></dt><dd><?= $e($event['organizer_name']) ?></dd><dt><?= $e($locale === 'en' ? 'Owning unit' : 'Tulajdonos egység') ?></dt><dd><?= $e($event['owner_name']) ?></dd><?php if ($event['registration_deadline']): ?><dt><?= $e($locale === 'en' ? 'Registration deadline' : 'Jelentkezési határidő') ?></dt><dd><?= $e($dateTime($event['registration_deadline'])) ?></dd><?php endif; ?></dl></header>
        <?php if ($featured): ?><img class="event-detail-image mb-4" src="<?= $e($url('/event-files/' . $featured[0]['id'])) ?>" alt="" fetchpriority="high"><?php endif; ?>
        <div class="news-rich-content"><?= $safeBody ?></div>
    </article>
    <section class="mt-5" aria-labelledby="event-occurrences"><h2 class="section-label" id="event-occurrences"><?= $e($locale === 'en' ? 'Dates and registration' : 'Időpontok és jelentkezés') ?></h2><div class="d-grid gap-3">
        <?php foreach ($occurrences as $item): $registration = $item['my_registration']; $free = $item['capacity'] === null ? null : max(0, (int) $item['capacity'] - (int) $item['registered_count']); ?>
        <section class="surface p-3 p-md-4"><div class="d-flex flex-column flex-lg-row justify-content-between gap-3"><div>
            <h3 class="h5 mb-1"><?= $e($dateTime($item['starts_at'])) ?> – <?= $e($timeOnly($item['ends_at'])) ?></h3>
            <div class="text-secondary"><?= $e($item['effective_location'] ?: ($locale === 'en' ? 'Online event' : 'Online esemény')) ?></div>
            <?php if ($item['effective_online_url']): ?><a href="<?= $e($item['effective_online_url']) ?>" rel="noopener noreferrer"><?= $e($locale === 'en' ? 'Join online' : 'Online csatlakozás') ?></a><?php endif; ?>
            <?php if ($item['registration_enabled']): ?><div class="small mt-2"><?= $e($free === null ? ($locale === 'en' ? 'Unlimited capacity' : 'Korlátlan férőhely') : $item['registered_count'] . ' / ' . $item['capacity'] . ' ' . ($locale === 'en' ? 'places occupied' : 'hely foglalt')) ?></div><?php endif; ?>
            <?php if ($registration && in_array($registration['status'], ['registered', 'waitlisted'], true)): ?><div class="mt-2"><span class="badge status-badge <?= $registration['status'] === 'registered' ? 'text-bg-success' : 'text-bg-warning' ?>"><?= $e($registration['status'] === 'registered' ? ($locale === 'en' ? 'Registered' : 'Már jelentkeztél') : ($locale === 'en' ? 'Waitlist position ' : 'Várólista, ') . $registration['waitlist_position']) ?></span></div>
            <?php elseif ($item['registration_unavailable_reason']): ?><div class="small text-secondary mt-2"><?= $e($item['registration_unavailable_reason']) ?></div><?php endif; ?>
        </div><div class="d-flex flex-wrap align-items-start gap-2">
            <a class="btn btn-outline-secondary" href="<?= $e($url('/events/occurrences/' . $item['id'] . '/ics')) ?>"><?= $e($locale === 'en' ? 'Add to calendar' : 'Naptárhoz adás') ?></a>
            <?php if ($registration && in_array($registration['status'], ['registered', 'waitlisted'], true)): ?><form method="post" action="<?= $e($url('/events/occurrences/' . $item['id'] . '/cancel')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><button class="btn btn-outline-danger"><?= $e($locale === 'en' ? 'Cancel registration' : 'Jelentkezés lemondása') ?></button></form>
            <?php elseif ($item['registration_available']): ?><form method="post" action="<?= $e($url('/events/occurrences/' . $item['id'] . '/register')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><button class="btn btn-primary"><?= $e($item['registration_cta'] === 'waitlist' ? ($locale === 'en' ? 'Join waitlist' : 'Várólistára') : ($locale === 'en' ? 'Register' : 'Jelentkezés')) ?></button></form><?php endif; ?>
        </div></div></section>
        <?php endforeach; ?>
    </div></section>
    <?php if ($attachments): ?><section class="mt-4 pt-4 border-top"><h2 class="h5"><?= $e($locale === 'en' ? 'Attachments' : 'Csatolmányok') ?></h2><div class="list-group list-group-flush"><?php foreach ($attachments as $file): ?><a class="list-group-item px-0" href="<?= $e($url('/event-files/' . $file['id'])) ?>"><?= $e($file['original_name']) ?></a><?php endforeach; ?></div></section><?php endif; ?>
</div>
