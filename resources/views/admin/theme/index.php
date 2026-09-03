<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div><div class="text-uppercase text-primary small">Rendszer</div><h1 class="h2">Megjelenési témák</h1><p class="text-secondary mb-0">Válassz egységes arculatot a teljes intranethez. A váltás nem módosít tartalmat vagy jogosultságot.</p></div>
    <span class="badge text-bg-light border px-3 py-2">Aktív: <?= $e($themes[$activeTheme]['name']) ?></span>
</div>
<?php if ($message): ?><div class="alert alert-success"><?= $e($message) ?></div><?php endif; ?>
<form method="post" action="<?= $e($url('/admin/system/theme')) ?>" class="theme-picker" data-theme-picker data-active-theme="<?= $e($activeTheme) ?>">
    <input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>">
    <div class="row g-4">
        <?php foreach ($themes as $code => $theme): ?>
            <div class="col-12 col-md-6 col-xxl-3">
                <label class="theme-option<?= $code === $activeTheme ? ' is-active' : '' ?>" data-preview-theme="<?= $e($code) ?>">
                    <input class="form-check-input" type="radio" name="theme" value="<?= $e($code) ?>" <?= $code === $activeTheme ? 'checked' : '' ?>>
                    <span class="theme-preview" aria-hidden="true">
                        <span class="theme-preview-header"><span class="theme-preview-brand">INTRANET</span><span class="theme-preview-avatar"></span></span>
                        <span class="theme-preview-body"><span class="theme-preview-nav"><i></i><i></i><i></i></span><span class="theme-preview-content"><b></b><i></i><i></i><em></em></span></span>
                    </span>
                    <span class="theme-option-copy"><strong><?= $e($theme['name']) ?></strong><small><?= $e($theme['description']) ?></small></span>
                    <span class="theme-palette" aria-label="A téma színpalettája">
                        <?php foreach ($theme['colors'] as $role => $color): ?><span class="theme-swatch theme-swatch-<?= $e($role) ?>" title="<?= $e($role.': '.$color) ?>"><span class="visually-hidden"><?= $e($role.': '.$color) ?></span></span><?php endforeach; ?>
                    </span>
                    <span class="theme-selected-label"><?= $code === $activeTheme ? 'Jelenleg aktív' : 'Kiválasztás' ?></span>
                </label>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="theme-picker-actions"><p class="small text-secondary mb-0">Az előnézet kiválasztáskor azonnal megjelenik; a rendszer csak a „Téma alkalmazása” gombbal menti el.</p><button class="btn btn-primary" type="submit">Téma alkalmazása</button></div>
</form>
