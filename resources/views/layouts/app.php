<?php
$requestPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$isAdmin = str_contains($requestPath, '/admin/');
$isActive = static fn (string $needle): string => str_contains($requestPath, $needle) ? ' active' : '';
$hasNewsAdmin = $canAny('news.create') || $canAny('news.edit') || $canAny('news.edit_own') || $canAny('news.approve') || $canAny('news.publish') || $canAny('news.manage_categories');
$hasTicketAdmin = $canAny('ticket.manage_categories') || $canAny('ticket.manage_workflow') || $canAny('ticket.manage_routing') || $canAny('ticket.manage_sla') || $canAny('ticket.manage_queues') || $canAny('ticket.view_reports') || $canAny('org.manage');
$hasEventAdmin = $canAny('event.create') || $canAny('event.edit') || $canAny('event.edit_own') || $canAny('event.approve') || $canAny('event.publish') || $canAny('event.manage_categories') || $canAny('event.view_reports');
$hasIdentityAdmin = $canAny('identity.user.view') || $canAny('organization.view') || $canAny('group.view') || $canAny('rbac.role.view') || $canAny('identity.session.view') || $canAny('audit.view');
$hasAdminAccess = $hasNewsAdmin || $hasTicketAdmin || $hasEventAdmin || $hasIdentityAdmin;
$userInitial = mb_strtoupper(mb_substr((string) ($currentUser?->displayName ?? 'U'), 0, 1));
$skipText = $locale === 'en' ? 'Skip to content' : 'Ugrás a tartalomhoz';
$navigationText = $locale === 'en' ? 'Navigation' : 'Navigáció';
$closeText = $locale === 'en' ? 'Close' : 'Bezárás';
$profileText = $locale === 'en' ? 'Profile menu' : 'Profilmenü';
?>
<!doctype html>
<html lang="<?= $e($locale) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= $e($t('app.name')) ?></title>
    <link rel="stylesheet" href="<?= $e($url('/assets/vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= $e($url('/assets/css/app.css?v=20260818-navcontrast2')) ?>">
</head>
<body class="<?= $isAdmin ? 'admin-shell' : 'employee-shell' ?>">
    <a class="skip-link" href="#main-content"><?= $e($skipText) ?></a>

    <?php if (!$isAdmin): ?>
        <header class="employee-header">
            <div class="portal-container employee-header-inner">
                <button class="nav-toggle d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#employeeNavigation" aria-controls="employeeNavigation" aria-label="<?= $e($navigationText) ?>"><span></span><span></span><span></span></button>
                <a class="employee-brand" href="<?= $e($url('/')) ?>"><span class="employee-brand-name"><?= $e($t('app.name')) ?></span><span class="employee-brand-context"><?= $e($locale === 'en' ? 'Employee portal' : 'Munkatársi portál') ?></span></a>
                <nav class="employee-nav d-none d-lg-flex" aria-label="<?= $e($navigationText) ?>">
                    <a class="employee-nav-link<?= $requestPath === '/intranet/public/' || $requestPath === '/' ? ' active' : '' ?>" href="<?= $e($url('/')) ?>"><?= $e($t('nav.home')) ?></a>
                    <a class="employee-nav-link" href="<?= $e($url('/')) ?>#news-feed"><?= $e($t('nav.news')) ?></a>
                    <?php if ($canAny('ticket.view_own') || $canAny('ticket.view_created') || $canAny('ticket.view_department') || $canAny('ticket.view_assigned')): ?><a class="employee-nav-link<?= $e($isActive('/tickets')) ?>" href="<?= $e($url('/tickets')) ?>"><?= $e($t('nav.tickets')) ?></a><?php endif; ?>
                    <?php if ($canAny('event.view')): ?><a class="employee-nav-link<?= $e($isActive('/events')) ?>" href="<?= $e($url('/events')) ?>"><?= $e($t('nav.events')) ?></a><?php endif; ?>
                </nav>
                <div class="employee-tools">
                    <a class="tool-link d-none d-md-inline-flex" href="<?= $e($url('/')) ?>#portal-search"><?= $e($locale === 'en' ? 'Search' : 'Keresés') ?></a>
                    <a class="tool-link" href="<?= $e($url('/notifications')) ?>"><?= $e($locale === 'en' ? 'Notifications' : 'Értesítések') ?></a>
                    <div class="dropdown">
                        <button class="profile-trigger" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= $e($profileText) ?>"><span class="profile-initial" aria-hidden="true"><?= $e($userInitial) ?></span><span class="profile-name d-none d-xl-inline"><?= $e($currentUser?->displayName ?? '') ?></span></button>
                        <div class="dropdown-menu dropdown-menu-end profile-menu">
                            <div class="profile-menu-header"><strong><?= $e($currentUser?->displayName ?? '') ?></strong><span><?= $e($locale === 'en' ? 'Signed in' : 'Bejelentkezve') ?></span></div>
                            <?php if ($hasAdminAccess): ?><a class="dropdown-item" href="<?= $e($hasIdentityAdmin ? $url('/admin/identity') : ($hasNewsAdmin ? $url('/admin/news') : ($hasTicketAdmin ? $url('/admin/tickets') : $url('/admin/events')))) ?>"><?= $e($t('nav.admin')) ?></a><?php endif; ?>
                            <form class="profile-locale" method="post" action="<?= $e($url('/locale')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><label for="profile-locale"><?= $e($locale === 'en' ? 'Language' : 'Nyelv') ?></label><select class="form-select form-select-sm" id="profile-locale" name="locale" data-auto-submit><option value="hu" <?= $locale === 'hu' ? 'selected' : '' ?>><?= $e($t('language.hu')) ?></option><option value="en" <?= $locale === 'en' ? 'selected' : '' ?>><?= $e($t('language.en')) ?></option></select></form>
                            <div class="dropdown-divider"></div>
                            <form method="post" action="<?= $e($url('/logout')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><button class="dropdown-item" type="submit"><?= $e($t('auth.sign_out')) ?></button></form>
                        </div>
                    </div>
                </div>
            </div>
        </header>
        <aside class="offcanvas offcanvas-start employee-mobile-nav" tabindex="-1" id="employeeNavigation" aria-label="<?= $e($navigationText) ?>">
            <div class="offcanvas-header"><strong><?= $e($t('app.name')) ?></strong><button class="btn-close" type="button" data-bs-dismiss="offcanvas" aria-label="<?= $e($closeText) ?>"></button></div>
            <nav class="offcanvas-body mobile-nav-list"><a href="<?= $e($url('/')) ?>"><?= $e($t('nav.home')) ?></a><a href="<?= $e($url('/')) ?>#news-feed"><?= $e($t('nav.news')) ?></a><?php if ($canAny('ticket.view_own') || $canAny('ticket.view_created') || $canAny('ticket.view_department') || $canAny('ticket.view_assigned')): ?><a href="<?= $e($url('/tickets')) ?>"><?= $e($t('nav.tickets')) ?></a><?php endif; ?><?php if ($canAny('event.view')): ?><a href="<?= $e($url('/events')) ?>"><?= $e($t('nav.events')) ?></a><?php endif; ?><a href="<?= $e($url('/notifications')) ?>"><?= $e($locale === 'en' ? 'Notifications' : 'Értesítések') ?></a><?php if ($hasAdminAccess): ?><a href="<?= $e($hasIdentityAdmin ? $url('/admin/identity') : ($hasNewsAdmin ? $url('/admin/news') : ($hasTicketAdmin ? $url('/admin/tickets') : $url('/admin/events')))) ?>"><?= $e($t('nav.admin')) ?></a><?php endif; ?></nav>
        </aside>
        <main id="main-content" class="employee-content"><div class="portal-container portal-main"><?= $content ?></div></main>
    <?php else: ?>
        <header class="admin-topbar">
            <button class="nav-toggle d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminNavigation" aria-controls="adminNavigation" aria-label="<?= $e($navigationText) ?>"><span></span><span></span><span></span></button>
            <a class="admin-topbar-brand" href="<?= $e($url('/')) ?>"><?= $e($t('app.name')) ?></a><span class="admin-context"><?= $e($t('nav.admin')) ?></span>
            <div class="admin-topbar-actions"><a href="<?= $e($url('/')) ?>"><?= $e($locale === 'en' ? 'Employee portal' : 'Munkatársi portál') ?></a><div class="dropdown"><button class="profile-trigger profile-trigger-admin" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= $e($profileText) ?>"><span class="profile-initial" aria-hidden="true"><?= $e($userInitial) ?></span><span class="profile-name d-none d-md-inline"><?= $e($currentUser?->displayName ?? '') ?></span></button><div class="dropdown-menu dropdown-menu-end profile-menu"><form class="profile-locale" method="post" action="<?= $e($url('/locale')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><label for="admin-locale"><?= $e($locale === 'en' ? 'Language' : 'Nyelv') ?></label><select class="form-select form-select-sm" id="admin-locale" name="locale" data-auto-submit><option value="hu" <?= $locale === 'hu' ? 'selected' : '' ?>><?= $e($t('language.hu')) ?></option><option value="en" <?= $locale === 'en' ? 'selected' : '' ?>><?= $e($t('language.en')) ?></option></select></form><div class="dropdown-divider"></div><form method="post" action="<?= $e($url('/logout')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><button class="dropdown-item" type="submit"><?= $e($t('auth.sign_out')) ?></button></form></div></div></div>
        </header>
        <aside class="offcanvas-lg offcanvas-start admin-sidebar" tabindex="-1" id="adminNavigation" aria-label="<?= $e($navigationText) ?>">
            <div class="offcanvas-header d-lg-none"><strong><?= $e($t('nav.admin')) ?></strong><button class="btn-close" type="button" data-bs-dismiss="offcanvas" aria-label="<?= $e($closeText) ?>"></button></div>
            <div class="offcanvas-body admin-sidebar-body"><div class="admin-sidebar-title"><?= $e($t('nav.admin')) ?></div><nav class="admin-navigation">
                <?php if ($hasIdentityAdmin): ?><a class="admin-nav-link<?= $e($isActive('/admin/identity')) ?>" href="<?= $e($url('/admin/identity')) ?>"><?= $e($locale === 'en' ? 'Overview' : 'Áttekintés') ?></a><?php endif; ?>
                <?php if ($hasNewsAdmin || $hasEventAdmin): ?><details class="admin-nav-group" <?= str_contains($requestPath, '/admin/news') || str_contains($requestPath, '/admin/events') ? 'open' : '' ?>><summary><?= $e($locale === 'en' ? 'Content' : 'Tartalom') ?></summary><div><?php if ($hasNewsAdmin): ?><a href="<?= $e($url('/admin/news')) ?>"><?= $e($t('news.admin.title')) ?></a><?php endif; ?><?php if ($canAny('news.manage_categories')): ?><a href="<?= $e($url('/admin/news/categories')) ?>"><?= $e($t('news.admin.categories')) ?></a><?php endif; ?><?php if ($hasEventAdmin): ?><a href="<?= $e($url('/admin/events')) ?>"><?= $e($locale === 'en' ? 'Events' : 'Események') ?></a><?php endif; ?><?php if ($canAny('event.manage_categories')): ?><a href="<?= $e($url('/admin/events/categories')) ?>"><?= $e($locale === 'en' ? 'Event categories' : 'Eseménykategóriák') ?></a><?php endif; ?></div></details><?php endif; ?>
                <?php if ($hasTicketAdmin): ?><details class="admin-nav-group" <?= str_contains($requestPath, '/admin/tickets') ? 'open' : '' ?>><summary>Ticketing</summary><div><?php if ($canAny('ticket.manage_categories') || $canAny('ticket.manage_workflow') || $canAny('ticket.manage_routing') || $canAny('ticket.manage_sla') || $canAny('ticket.manage_queues') || $canAny('org.manage')): ?><a href="<?= $e($url('/admin/tickets')) ?>"><?= $e($locale === 'en' ? 'Configuration' : 'Konfiguráció') ?></a><?php endif; ?><?php if ($canAny('ticket.view_reports')): ?><a href="<?= $e($url('/admin/tickets/report')) ?>"><?= $e($locale === 'en' ? 'Reports' : 'Riportok') ?></a><?php endif; ?></div></details><?php endif; ?>
                <?php if ($hasIdentityAdmin): ?><details class="admin-nav-group" <?= str_contains($requestPath, '/admin/identity') ? 'open' : '' ?>><summary>Identity &amp; Organization</summary><div><?php if ($canAny('identity.user.view')): ?><a href="<?= $e($url('/admin/identity/users')) ?>"><?= $e($locale === 'en' ? 'Users' : 'Felhasználók') ?></a><?php endif; ?><?php if ($canAny('organization.view')): ?><a href="<?= $e($url('/admin/identity/organizations')) ?>"><?= $e($locale === 'en' ? 'Organizational units' : 'Szervezeti egységek') ?></a><a href="<?= $e($url('/admin/identity/memberships')) ?>"><?= $e($locale === 'en' ? 'Memberships' : 'Tagságok') ?></a><?php endif; ?><?php if ($canAny('group.view')): ?><a href="<?= $e($url('/admin/identity/groups')) ?>"><?= $e($locale === 'en' ? 'Groups' : 'Csoportok') ?></a><?php endif; ?><?php if ($canAny('rbac.role.view')): ?><a href="<?= $e($url('/admin/identity/rbac')) ?>"><?= $e($locale === 'en' ? 'Roles and permissions' : 'Szerepkörök és jogosultságok') ?></a><?php endif; ?><?php if ($canAny('identity.session.view')): ?><a href="<?= $e($url('/admin/identity/sessions')) ?>"><?= $e($locale === 'en' ? 'Sessions' : 'Sessionök') ?></a><?php endif; ?></div></details><?php endif; ?>
                <?php if ($canAny('audit.view')): ?><details class="admin-nav-group" <?= str_contains($requestPath, '/audit') ? 'open' : '' ?>><summary><?= $e($locale === 'en' ? 'System' : 'Rendszer') ?></summary><div><a href="<?= $e($url('/admin/identity/audit')) ?>">Audit</a></div></details><?php endif; ?>
            </nav></div>
        </aside>
        <main id="main-content" class="admin-content"><div class="admin-content-inner"><?= $content ?></div></main>
    <?php endif; ?>
    <script src="<?= $e($url('/assets/vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>" defer></script>
    <script src="<?= $e($url('/assets/js/app.js')) ?>" defer></script>
    <script src="<?= $e($url('/assets/js/form-labels.js')) ?>" defer></script>
    <script src="<?= $e($url('/assets/js/news-editor.js')) ?>" defer></script>
</body>
</html>
