<?php
$featured = array_values(array_filter($files, static fn (array $file): bool => $file['purpose'] === 'featured'));
$attachments = array_values(array_filter($files, static fn (array $file): bool => $file['purpose'] === 'attachment'));
?>
<article class="news-detail mx-auto">
    <nav class="breadcrumb" aria-label="<?= $e($locale === 'en' ? 'Breadcrumb' : 'Morzsamenü') ?>"><a href="<?= $e($url('/portal')) ?>#news-feed"><?= $e($t('news.back_to_feed')) ?></a></nav>
    <header class="article-header">
        <div class="story-kicker"><?= $e($locale === 'en' ? $news->categoryNameEn : $news->categoryName) ?> · <?= $e(mb_strtoupper($news->locale)) ?><?php if ($news->featured): ?> · <?= $e($t('news.featured')) ?><?php endif; ?></div>
        <h1><?= $e($news->title) ?></h1>
        <p class="lead text-secondary mb-3"><?= $e($news->summary) ?></p>
        <div class="story-meta"><?= $e($news->authorName) ?> · <?= $e($dateTime($news->publishedAt ?? $news->publishAt ?? $news->createdAt)) ?></div>
    </header>
    <?php if ($featured !== []): ?><img class="news-detail-image mb-4" src="<?= $e($url('/news-files/' . $featured[0]['id'])) ?>" alt="" fetchpriority="high"><?php endif; ?>
    <div class="news-rich-content"><?php /* allowlist-purified again on read for legacy records */ ?><?= $safeBody ?></div>
    <?php if ($news->requiresAcknowledgement): ?>
        <section class="acknowledgement-panel my-4" aria-labelledby="ack-title"><h2 id="ack-title" class="h5"><?= $e($t('news.ack_required')) ?></h2><?php if ($acknowledged): ?><p class="mb-0 text-success fw-semibold" role="status"><?= $e($t('news.acknowledged')) ?></p><?php else: ?><form method="post" action="<?= $e($url('/news/' . $news->id . '/acknowledge')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><button class="btn btn-primary" type="submit"><?= $e($t('news.acknowledge')) ?></button></form><?php endif; ?></section>
    <?php endif; ?>
    <?php if ($attachments !== []): ?><section class="mt-4 pt-4 border-top" aria-labelledby="article-attachments"><h2 id="article-attachments" class="h5"><?= $e($t('news.attachments')) ?></h2><div class="list-group list-group-flush"><?php foreach ($attachments as $file): ?><a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center px-0" href="<?= $e($url('/news-files/' . $file['id'])) ?>"><span><?= $e($file['original_name']) ?></span><small class="text-secondary"><?= $e(number_format((int) $file['size_bytes'] / 1024, 0)) ?> KB</small></a><?php endforeach; ?></div></section><?php endif; ?>
    <?php if($linkedSurveys!==[]):?><section class="mt-4 p-4 rounded-4 bg-light" aria-labelledby="linked-surveys"><h2 id="linked-surveys" class="h4">Kapcsolódó kérdőív</h2><?php foreach($linkedSurveys as$survey):?><a class="btn btn-primary me-2 mt-2" href="<?= $e($url('/surveys/'.(int)$survey['id'])) ?>"><?= $e($survey['title']) ?> →</a><?php endforeach;?></section><?php endif;?>
</article>
