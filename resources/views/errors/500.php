<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6">
        <div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4 p-md-5 text-center">
            <div class="error-mark mx-auto mb-3" aria-hidden="true">!</div>
            <h1 class="h3 mb-3"><?= $e($t('error.title')) ?></h1>
            <p class="text-secondary"><?= $e($t('error.message')) ?></p>
            <p class="small mb-0"><strong><?= $e($t('error.reference')) ?>:</strong> <code><?= $e($requestId) ?></code></p>
            <?php if (isset($details) && $details !== null): ?><pre class="text-start bg-light p-3 mt-4 rounded overflow-auto"><?= $e($details) ?></pre><?php endif; ?>
        </div></div>
    </div>
</div>
