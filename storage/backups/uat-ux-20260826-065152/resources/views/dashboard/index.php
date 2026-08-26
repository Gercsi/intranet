<?php
$allItems = array_values($items ?? []);
$featuredItems = array_values(array_filter($allItems, static fn (array $item): bool => (bool) $item['is_featured']));
$featuredStory = $featuredItems[0] ?? null;
$latest = array_slice(array_values(array_filter($allItems, static fn (array $item): bool => $featuredStory === null || (int) $item['id'] !== (int) $featuredStory['id'])), 0, 5);
$date = static fn (?string $value): string => $value === null ? '' : (new DateTimeImmutable($value, new DateTimeZone('UTC')))->format('Y. m. d.');
$eventDate = static fn (string $value): DateTimeImmutable => (new DateTimeImmutable($value, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($eventTimezone));
$categoryName = static fn (array $item): string => $locale === 'en' ? (string) $item['category_name_en'] : (string) $item['category_name'];
?>
<section aria-labelledby="portal-title">
    <div class="page-header">
        <div class="page-header-copy">
            <p class="page-eyebrow"><?= $e($locale === 'en' ? 'Employee portal' : 'Munkatársi portál') ?></p>
            <h1 class="page-title" id="portal-title"><?= $e($locale === 'en' ? 'Company information' : 'Vállalati információk') ?></h1>
            <p class="page-description"><?= $e($locale === 'en' ? 'News, services and upcoming events.' : 'Hírek, ügyintézés és közelgő események.') ?></p>
        </div>
    </div>

    <form class="portal-search" id="portal-search" method="get" action="<?= $e($url('/')) ?>" role="search">
        <label class="visually-hidden" for="portal-query"><?= $e($locale === 'en' ? 'Search news' : 'Hírek keresése') ?></label>
        <input class="form-control" id="portal-query" name="query" value="<?= $e($filters['query'] ?? '') ?>" placeholder="<?= $e($locale === 'en' ? 'Search news' : 'Hírek keresése') ?>">
        <?php if (!empty($filters['category_id'])): ?><input type="hidden" name="category_id" value="<?= $e($filters['category_id']) ?>"><?php endif; ?>
        <?php if (!empty($filters['locale'])): ?><input type="hidden" name="locale" value="<?= $e($filters['locale']) ?>"><?php endif; ?>
        <button class="btn btn-primary" type="submit"><?= $e($locale === 'en' ? 'Search' : 'Keresés') ?></button>
    </form>

    <div class="portal-grid">
        <div class="portal-primary">
            <?php if ($featuredStory !== null): ?>
                <section class="mb-4" aria-labelledby="featured-news-title">
                    <p class="section-label"><?= $e($t('news.featured')) ?></p>
                    <article class="featured-story">
                        <div class="featured-story-media">
                            <?php if ($featuredStory['featured_file_id'] !== null): ?><img src="<?= $e($url('/news-files/' . $featuredStory['featured_file_id'])) ?>" alt="" fetchpriority="high"><?php endif; ?>
                        </div>
                        <div class="featured-story-body">
                            <div class="story-kicker"><?= $e($categoryName($featuredStory)) ?> · <?= $e(mb_strtoupper($featuredStory['locale'])) ?></div>
                            <h2 id="featured-news-title"><a class="stretched-link text-reset text-decoration-none" href="<?= $e($url('/news/' . $featuredStory['id'])) ?>"><?= $e($featuredStory['title']) ?></a></h2>
                            <p class="text-secondary"><?= $e($featuredStory['summary']) ?></p>
                            <div class="story-meta"><?= $e($featuredStory['author_name']) ?> · <?= $e($date($featuredStory['published_at'])) ?></div>
                        </div>
                    </article>
                </section>
            <?php endif; ?>

            <section id="news-feed" aria-labelledby="latest-news-title">
                <div class="d-flex align-items-center justify-content-between gap-3 mb-2">
                    <h2 class="section-label mb-0" id="latest-news-title"><?= $e($locale === 'en' ? 'Latest news' : 'Legfrissebb hírek') ?></h2>
                    <?php if (($filters['query'] ?? '') !== '' || ($filters['category_id'] ?? '') !== '' || ($filters['locale'] ?? '') !== ''): ?><a class="small" href="<?= $e($url('/')) ?>#news-feed"><?= $e($locale === 'en' ? 'Clear filters' : 'Szűrők törlése') ?></a><?php endif; ?>
                </div>
                <?php if ($latest !== []): ?>
                    <div class="news-list">
                        <?php foreach ($latest as $item): ?>
                            <article class="news-list-item">
                                <?php if ($item['featured_file_id'] !== null): ?><img class="news-list-thumb" src="<?= $e($url('/news-files/' . $item['featured_file_id'])) ?>" alt="" loading="lazy"><?php else: ?><div class="news-list-placeholder" aria-hidden="true"><?= $e($locale === 'en' ? 'News' : 'Hír') ?></div><?php endif; ?>
                                <div>
                                    <div class="story-meta"><?= $e($categoryName($item)) ?> · <?= $e($date($item['published_at'])) ?> · <?= $e(mb_strtoupper($item['locale'])) ?></div>
                                    <h3><a class="stretched-link text-reset text-decoration-none" href="<?= $e($url('/news/' . $item['id'])) ?>"><?= $e($item['title']) ?></a></h3>
                                    <p><?= $e($item['summary']) ?></p>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php elseif ($featuredStory === null): ?>
                    <div class="empty-state"><p class="mb-0"><?= $e($t('news.feed.empty')) ?></p></div>
                <?php endif; ?>
                <details class="mt-3">
                    <summary class="small fw-semibold"><?= $e($locale === 'en' ? 'News filters' : 'Hírszűrők') ?></summary>
                    <form class="filter-panel mt-2" method="get" action="<?= $e($url('/')) ?>">
                        <div class="row g-2 align-items-end">
                            <div class="col-12 col-md-5"><label class="form-label" for="news-filter-query"><?= $e($locale === 'en' ? 'Search' : 'Keresés') ?></label><input class="form-control" id="news-filter-query" name="query" value="<?= $e($filters['query'] ?? '') ?>"></div>
                            <div class="col-7 col-md-4"><label class="form-label" for="news-filter-category"><?= $e($t('news.form.category')) ?></label><select class="form-select" id="news-filter-category" name="category_id"><option value=""><?= $e($t('news.filter.all')) ?></option><?php foreach ($categories as $category): ?><option value="<?= $e($category['id']) ?>" <?= (string) ($filters['category_id'] ?? '') === (string) $category['id'] ? 'selected' : '' ?>><?= $e($locale === 'en' ? $category['name_en'] : $category['name_hu']) ?></option><?php endforeach; ?></select></div>
                            <div class="col-5 col-md-2"><label class="form-label" for="news-filter-language"><?= $e($locale === 'en' ? 'Language' : 'Nyelv') ?></label><select class="form-select" id="news-filter-language" name="locale"><option value=""><?= $e($t('news.filter.all')) ?></option><option value="hu" <?= ($filters['locale'] ?? '') === 'hu' ? 'selected' : '' ?>>HU</option><option value="en" <?= ($filters['locale'] ?? '') === 'en' ? 'selected' : '' ?>>EN</option></select></div>
                            <div class="col-12 col-md-1 d-grid"><button class="btn btn-outline-primary" type="submit"><?= $e($t('news.filter.apply')) ?></button></div>
                        </div>
                    </form>
                </details>
            </section>
        </div>

        <aside class="portal-rail" aria-label="<?= $e($locale === 'en' ? 'Quick access and events' : 'Gyors elérés és események') ?>">
            <section>
                <h2 class="section-label"><?= $e($locale === 'en' ? 'Quick access' : 'Gyors elérés') ?></h2>
                <nav class="quick-links" aria-label="<?= $e($locale === 'en' ? 'Quick access' : 'Gyors elérés') ?>">
                    <?php if ($canAny('ticket.create')): ?><a href="<?= $e($url('/tickets/create')) ?>"><?= $e($locale === 'en' ? 'New ticket' : 'Új ticket') ?></a><?php endif; ?>
                    <?php if ($canAny('ticket.view_own') || $canAny('ticket.view_created')): ?><a href="<?= $e($url('/tickets')) ?>"><?= $e($locale === 'en' ? 'My tickets' : 'Saját ticketjeim') ?></a><?php endif; ?>
                    <?php if ($canAny('event.view')): ?><a href="<?= $e($url('/events')) ?>"><?= $e($t('nav.events')) ?></a><?php endif; ?>
                    <a href="#news-feed"><?= $e($t('nav.news')) ?></a>
                    <a href="<?= $e($url('/notifications')) ?>"><?= $e($locale === 'en' ? 'Notifications' : 'Értesítések') ?></a>
                </nav>
            </section>
            <?php if (($upcomingEvents ?? []) !== []): ?>
                <section aria-labelledby="upcoming-events-title">
                    <div class="d-flex justify-content-between align-items-center mb-2"><h2 class="section-label mb-0" id="upcoming-events-title"><?= $e($locale === 'en' ? 'Upcoming events' : 'Közelgő események') ?></h2><a class="small" href="<?= $e($url('/events')) ?>"><?= $e($locale === 'en' ? 'All' : 'Összes') ?></a></div>
                    <div class="compact-events">
                        <?php foreach (array_slice($upcomingEvents, 0, 4) as $event): $eventLocal = $eventDate($event['starts_at']); ?>
                            <article class="compact-event"><div class="compact-event-date"><span><?= $e($eventLocal->format('m.')) ?></span><strong><?= $e($eventLocal->format('d')) ?></strong></div><div><h3><a class="stretched-link text-reset text-decoration-none" href="<?= $e($url('/events/' . $event['event_id'])) ?>"><?= $e($event['title']) ?></a></h3><div class="story-meta"><?= $e($eventLocal->format('H:i')) ?> · <?= $e($event['effective_location'] ?: ($locale === 'en' ? 'Online' : 'Online')) ?></div></div></article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </aside>
    </div>
</section>
