<div class="auth-panel">
    <div class="auth-brand">
        <img class="auth-brand-logo" src="<?= $e($url('/assets/brand/ace-logo-negative.jpg')) ?>" alt="Aeroplex of Central Europe Ltd.">
        <span class="auth-generic-brand"><span class="generic-brand-mark">I</span><span>Vállalati intranet</span></span>
        <div class="auth-brand-copy"><span class="auth-brand-name"><?= $e($t('app.name')) ?></span><span><?= $e($locale === 'en' ? 'Account security' : 'Fiókbiztonság') ?></span></div>
    </div>
    <div class="auth-form-panel">
        <div class="mb-4">
            <h1 class="h3 mb-2"><?= $e($locale === 'en' ? 'Change your password' : 'Jelszó megváltoztatása') ?></h1>
            <p class="text-secondary mb-0"><?= $e($locale === 'en' ? 'You must choose a new password before continuing.' : 'A továbblépéshez új jelszót kell megadnod.') ?></p>
        </div>
        <form method="post" action="<?= $e($url('/password/change')) ?>" novalidate>
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>">
            <div class="mb-3">
                <label class="form-label" for="password"><?= $e($locale === 'en' ? 'New password' : 'Új jelszó') ?></label>
                <input class="form-control form-control-lg <?= isset($errors['password']) ? 'is-invalid' : '' ?>" id="password" type="password" name="password" autocomplete="new-password" required autofocus>
                <div class="form-text"><?= $e($locale === 'en' ? 'At least 14 characters, with upper- and lowercase letters, a number and a special character.' : 'Legalább 14 karakter, kis- és nagybetű, szám és speciális karakter.') ?></div>
                <?php if (isset($errors['password'][0])): ?><div class="invalid-feedback"><?= $e($errors['password'][0]) ?></div><?php endif; ?>
            </div>
            <div class="mb-4">
                <label class="form-label" for="password_confirmation"><?= $e($locale === 'en' ? 'Confirm new password' : 'Új jelszó megerősítése') ?></label>
                <input class="form-control form-control-lg <?= isset($errors['password_confirmation']) ? 'is-invalid' : '' ?>" id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required>
                <?php if (isset($errors['password_confirmation'][0])): ?><div class="invalid-feedback"><?= $e($errors['password_confirmation'][0]) ?></div><?php endif; ?>
            </div>
            <button class="btn btn-primary w-100" type="submit"><?= $e($locale === 'en' ? 'Save new password' : 'Új jelszó mentése') ?></button>
        </form>
        <form method="post" action="<?= $e($url('/logout')) ?>" class="mt-3">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>">
            <button class="btn btn-outline-secondary w-100" type="submit"><?= $e($locale === 'en' ? 'Sign out' : 'Kijelentkezés') ?></button>
        </form>
    </div>
</div>
