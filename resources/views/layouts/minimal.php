<!doctype html>
<html lang="<?= $e($locale) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="theme-color" content="#00567C">
    <title><?= $e($t('app.name')) ?></title>
    <link rel="stylesheet" href="<?= $e($url('/assets/vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= $e($url('/assets/css/app.css?v=20260821-ace2')) ?>">
</head>
<body class="auth-shell">
    <a class="skip-link" href="#main-content"><?= $e($locale === 'en' ? 'Skip to content' : 'Ugrás a tartalomhoz') ?></a>
    <main id="main-content" class="auth-container">
        <?= $content ?>
    </main>
    <script src="<?= $e($url('/assets/vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>" defer></script>
</body>
</html>
