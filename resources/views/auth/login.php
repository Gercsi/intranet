<div class="auth-panel">
    <div class="auth-brand">
        <img class="auth-brand-logo" src="<?= $e($url('/assets/brand/ace-logo-negative.jpg')) ?>" alt="Aeroplex of Central Europe Ltd.">
        <span class="auth-generic-brand"><span class="generic-brand-mark">I</span><span>Vállalati intranet</span></span>
        <div class="auth-brand-copy"><span class="auth-brand-name"><?= $e($t('app.name')) ?></span><span><?= $e($locale === 'en' ? 'Employee portal' : 'Munkatársi portál') ?></span></div>
    </div>
    <div class="auth-form-panel">
            <div class="mb-4"><h1 class="h3 mb-2"><?= $e($t('auth.sign_in')) ?></h1><p class="text-secondary mb-0"><?= $e($locale === 'en' ? 'Use your corporate account.' : 'Használd a vállalati fiókodat.') ?></p></div>
                <?php if (isset($loginError)): ?>
                    <div class="alert alert-danger" role="alert"><?= $e($t($loginError)) ?></div>
                <?php endif; ?>
                <form method="post" action="<?= $e($url('/login')) ?>" novalidate>
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>">
                    <div class="mb-3">
                        <label class="form-label" for="identifier"><?= $e($t('auth.identifier')) ?></label>
                        <input class="form-control form-control-lg <?= isset($errors['identifier']) ? 'is-invalid' : '' ?>" id="identifier" name="identifier" value="<?= $e($identifier ?? '') ?>" autocomplete="username" required autofocus>
                        <?php if (isset($errors['identifier'][0])): ?><div class="invalid-feedback"><?= $e($t($errors['identifier'][0])) ?></div><?php endif; ?>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="password"><?= $e($t('auth.password')) ?></label>
                        <input class="form-control form-control-lg <?= isset($errors['password']) ? 'is-invalid' : '' ?>" id="password" type="password" name="password" autocomplete="current-password" required>
                        <?php if (isset($errors['password'][0])): ?><div class="invalid-feedback"><?= $e($t($errors['password'][0])) ?></div><?php endif; ?>
                    </div>
                    <button class="btn btn-primary w-100" type="submit"><?= $e($t('auth.sign_in')) ?></button>
                </form>
    </div>
</div>
