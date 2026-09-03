<?php
$requestPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$isAdmin = str_contains($requestPath, '/admin/');
$useDataTables = $isAdmin || preg_match('#/tickets/?$#', $requestPath) === 1;
$isActive = static fn (string $needle): string => str_contains($requestPath, $needle) ? ' active' : '';
$hasNewsAdmin = $canAny('news.create') || $canAny('news.edit') || $canAny('news.edit_own') || $canAny('news.approve') || $canAny('news.publish') || $canAny('news.manage_categories');
$hasTicketAnalytics = $canAny('ticket.analytics.view_own_scope') || $canAny('ticket.analytics.view_org') || $canAny('ticket.analytics.view_descendants') || $canAny('ticket.analytics.view_global');
$hasTicketAdmin = $canAny('ticket.manage_categories') || $canAny('ticket.manage_workflow') || $canAny('ticket.manage_routing') || $canAny('ticket.manage_sla') || $canAny('ticket.manage_queues') || $canAny('ticket.view_reports') || $hasTicketAnalytics || $canAny('org.manage');
$hasEventAdmin = $canAny('event.create') || $canAny('event.edit') || $canAny('event.edit_own') || $canAny('event.approve') || $canAny('event.publish') || $canAny('event.manage_categories') || $canAny('event.view_reports');
$hasSurveyAdmin = $canAny('survey.create') || $canAny('survey.edit') || $canAny('survey.publish') || $canAny('survey.view_results');
$hasNewsletterAdmin = $canAny('newsletter.view') || $canAny('newsletter.create') || $canAny('newsletter.edit') || $canAny('newsletter.send');
$hasMailAdmin = $canAny('mail.manage') || $canAny('mail.view_delivery') || $canAny('mail.test');
$hasMediaAdmin = $canAny('media.manage');
$hasThemeAdmin = $canAny('theme.manage');
$hasTrainingAdmin = $canAny('training.course.view') || $canAny('training.course.create') || $canAny('training.course.edit') || $canAny('training.classroom.manage') || $canAny('training.enrollment.manage') || $canAny('training.qualification.view') || $canAny('training.report.view');
$hasBookingAdmin = $canAny('booking.manage') || $canAny('booking.manage_resources') || $canAny('booking.manage_calendar') || $canAny('booking.view_all') || $canAny('booking.view_reports');
$hasGalleryAdmin = $canAny('gallery.create') || $canAny('gallery.edit') || $canAny('gallery.publish') || $canAny('gallery.manage');
$hasIdentityAdmin = $canAny('identity.user.view') || $canAny('organization.view') || $canAny('group.view') || $canAny('rbac.role.view') || $canAny('identity.session.view') || $canAny('audit.view');
$hasAdminAccess = $hasNewsAdmin || $hasTicketAdmin || $hasEventAdmin || $hasSurveyAdmin || $hasNewsletterAdmin || $hasGalleryAdmin || $hasMailAdmin || $hasMediaAdmin || $hasThemeAdmin || $hasTrainingAdmin || $hasBookingAdmin || $hasIdentityAdmin;
$adminHomeUrl = $hasIdentityAdmin
    ? '/admin/identity'
    : ($hasNewsAdmin
        ? '/admin/news'
        : ($hasTicketAdmin
            ? '/admin/tickets'
            : ($hasSurveyAdmin ? '/admin/surveys' : '/admin/events')));
if (!$hasIdentityAdmin && !$hasNewsAdmin && !$hasTicketAdmin && !$hasSurveyAdmin && !$hasEventAdmin) {
    $adminHomeUrl = $hasTrainingAdmin ? '/admin/training' : ($hasBookingAdmin ? '/admin/booking' : ($hasNewsletterAdmin ? '/admin/newsletters' : ($hasGalleryAdmin ? '/admin/galleries' : ($hasMailAdmin ? '/admin/system/mail' : ($hasMediaAdmin ? '/admin/system/media' : '/admin/system/theme')))));
}
$userInitial = mb_strtoupper(mb_substr((string) ($currentUser?->displayName ?? 'U'), 0, 1));
$skipText = $locale === 'en' ? 'Skip to content' : 'Ugrás a tartalomhoz';
$navigationText = $locale === 'en' ? 'Navigation' : 'Navigáció';
$closeText = $locale === 'en' ? 'Close' : 'Bezárás';
$profileText = $locale === 'en' ? 'Profile menu' : 'Profilmenü';
?>
<!doctype html>
<html lang="<?= $e($locale) ?>" data-ui-theme="<?= $e($uiTheme) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="theme-color" content="<?= $e($uiThemeDefinition['dark']) ?>">
    <title><?= $e($t('app.name')) ?></title>
    <link rel="stylesheet" href="<?= $e($url('/assets/vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <?php if($useDataTables):?><link rel="stylesheet" href="<?= $e($url('/assets/vendor/datatables/dataTables.bootstrap5-3.0.2.min.css')) ?>"><link rel="stylesheet" href="<?= $e($url('/assets/vendor/datatables/responsive.bootstrap5-4.0.2.min.css')) ?>"><?php endif;?>
    <link rel="stylesheet" href="<?= $e($url('/assets/css/app.css?v=20260903-themes')) ?>">
</head>
<body class="<?= $isAdmin ? 'admin-shell' : 'employee-shell' ?>">
    <a class="skip-link" href="#main-content"><?= $e($skipText) ?></a>

    <?php if (!$isAdmin): ?>
        <header class="employee-header">
            <div class="portal-container employee-header-inner">
                <button class="nav-toggle d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#employeeNavigation" aria-controls="employeeNavigation" aria-label="<?= $e($navigationText) ?>"><span></span><span></span><span></span></button>
                <a class="employee-brand" href="<?= $e($url('/portal')) ?>" aria-label="Vállalati intranet"><img class="brand-logo-full" src="<?= $e($url('/assets/brand/ace-logo-negative.jpg')) ?>" alt=""><img class="brand-logo-mark" src="<?= $e($url('/assets/brand/ace-mark-black.png')) ?>" alt=""><span class="generic-brand"><span class="generic-brand-mark">I</span><span>Vállalati intranet</span></span></a>
                <nav class="employee-nav d-none d-lg-flex" aria-label="<?= $e($navigationText) ?>">
                    <a class="employee-nav-link<?= str_ends_with($requestPath, '/portal') ? ' active' : '' ?>" href="<?= $e($url('/portal')) ?>"><?= $e($t('nav.home')) ?></a>
                    <a class="employee-nav-link" href="<?= $e($url('/portal')) ?>#news-feed"><?= $e($t('nav.news')) ?></a>
                    <?php if ($canAny('training.view')): ?><a class="employee-nav-link<?= $e($isActive('/training')) ?>" href="<?= $e($url('/training')) ?>"><?= $e($locale === 'en' ? 'Learning' : 'Képzések') ?></a><?php endif; ?>
                    <?php if ($canAny('booking.view')): ?><a class="employee-nav-link<?= $e($isActive('/booking')) ?>" href="<?= $e($url('/booking')) ?>"><?= $e($locale === 'en' ? 'Bookings' : 'Foglalások') ?></a><?php endif; ?>
                    <?php if ($canAny('ticket.view_own') || $canAny('ticket.view_created') || $canAny('ticket.view_department') || $canAny('ticket.view_assigned')): ?><a class="employee-nav-link<?= $e($isActive('/tickets')) ?>" href="<?= $e($url('/tickets')) ?>"><?= $e($t('nav.tickets')) ?></a><?php endif; ?>
                    <?php if ($canAny('event.view')): ?><a class="employee-nav-link<?= $e($isActive('/events')) ?>" href="<?= $e($url('/events')) ?>"><?= $e($t('nav.events')) ?></a><?php endif; ?>
                    <?php if ($canAny('survey.view')): ?><a class="employee-nav-link<?= $e($isActive('/surveys')) ?>" href="<?= $e($url('/surveys')) ?>"><?= $e($locale==='en'?'Surveys':'Kérdőívek') ?></a><?php endif; ?>
                    <?php if ($canAny('gallery.view')): ?><a class="employee-nav-link<?= $e($isActive('/galleries')) ?>" href="<?= $e($url('/galleries')) ?>"><?= $e($locale==='en'?'Gallery':'Galéria') ?></a><?php endif; ?>
                </nav>
                <div class="employee-tools">
                    <a class="tool-link d-none d-md-inline-flex" href="<?= $e($url('/portal')) ?>#portal-search"><?= $e($locale === 'en' ? 'Search' : 'Keresés') ?></a>
                    <a class="tool-link" href="<?= $e($url('/notifications')) ?>"><?= $e($locale === 'en' ? 'Notifications' : 'Értesítések') ?></a>
                    <div class="dropdown">
                        <button class="profile-trigger" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= $e($profileText) ?>"><span class="profile-initial" aria-hidden="true"><?= $e($userInitial) ?></span><span class="profile-name d-none d-xl-inline"><?= $e($currentUser?->displayName ?? '') ?></span></button>
                        <div class="dropdown-menu dropdown-menu-end profile-menu">
                            <div class="profile-menu-header"><strong><?= $e($currentUser?->displayName ?? '') ?></strong><span><?= $e($locale === 'en' ? 'Signed in' : 'Bejelentkezve') ?></span></div>
                            <?php if ($hasAdminAccess): ?><a class="dropdown-item" href="<?= $e($url($adminHomeUrl)) ?>"><?= $e($t('nav.admin')) ?></a><?php endif; ?>
                            <form class="profile-locale" method="post" action="<?= $e($url('/locale')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><label for="profile-locale"><?= $e($locale === 'en' ? 'Language' : 'Nyelv') ?></label><select class="form-select form-select-sm" id="profile-locale" name="locale" data-auto-submit><option value="hu" <?= $locale === 'hu' ? 'selected' : '' ?>><?= $e($t('language.hu')) ?></option><option value="en" <?= $locale === 'en' ? 'selected' : '' ?>><?= $e($t('language.en')) ?></option></select></form>
                            <div class="dropdown-divider"></div>
                            <form method="post" action="<?= $e($url('/logout')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><button class="dropdown-item" type="submit"><?= $e($t('auth.sign_out')) ?></button></form>
                        </div>
                    </div>
                </div>
            </div>
        </header>
        <aside class="offcanvas offcanvas-start employee-mobile-nav" tabindex="-1" id="employeeNavigation" aria-label="<?= $e($navigationText) ?>">
            <div class="offcanvas-header"><span class="d-flex align-items-center gap-2"><img class="offcanvas-brand-mark" src="<?= $e($url('/assets/brand/ace-mark-black.png')) ?>" alt=""><strong>Intranet</strong></span><button class="btn-close" type="button" data-bs-dismiss="offcanvas" aria-label="<?= $e($closeText) ?>"></button></div>
            <nav class="offcanvas-body mobile-nav-list">
                <a href="<?= $e($url('/portal')) ?>"><?= $e($t('nav.home')) ?></a>
                <a href="<?= $e($url('/portal')) ?>#news-feed"><?= $e($t('nav.news')) ?></a>
                <?php if ($canAny('training.view')): ?><a href="<?= $e($url('/training')) ?>"><?= $e($locale === 'en' ? 'Learning' : 'Képzések') ?></a><?php endif; ?>
                <?php if ($canAny('booking.view')): ?><a href="<?= $e($url('/booking')) ?>"><?= $e($locale === 'en' ? 'Bookings' : 'Foglalások') ?></a><?php endif; ?>
                <?php if ($canAny('ticket.view_own') || $canAny('ticket.view_created') || $canAny('ticket.view_department') || $canAny('ticket.view_assigned')): ?><a href="<?= $e($url('/tickets')) ?>"><?= $e($t('nav.tickets')) ?></a><?php endif; ?>
                <?php if ($canAny('event.view')): ?><a href="<?= $e($url('/events')) ?>"><?= $e($t('nav.events')) ?></a><?php endif; ?>
                <?php if ($canAny('survey.view')): ?><a href="<?= $e($url('/surveys')) ?>"><?= $e($locale === 'en' ? 'Surveys' : 'Kérdőívek') ?></a><?php endif; ?>
                <?php if ($canAny('gallery.view')): ?><a href="<?= $e($url('/galleries')) ?>"><?= $e($locale === 'en' ? 'Gallery' : 'Galéria') ?></a><?php endif; ?>
                <a href="<?= $e($url('/notifications')) ?>"><?= $e($locale === 'en' ? 'Notifications' : 'Értesítések') ?></a>
                <?php if ($hasAdminAccess): ?><a href="<?= $e($url($adminHomeUrl)) ?>"><?= $e($t('nav.admin')) ?></a><?php endif; ?>
            </nav>
        </aside>
        <main id="main-content" class="employee-content"><div class="portal-container portal-main"><?= $content ?></div></main>
    <?php else: ?>
        <header class="admin-topbar">
            <button class="nav-toggle d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminNavigation" aria-controls="adminNavigation" aria-label="<?= $e($navigationText) ?>"><span></span><span></span><span></span></button>
            <a class="admin-topbar-brand" href="<?= $e($url('/portal')) ?>" aria-label="Vállalati intranet"><img class="brand-logo-full" src="<?= $e($url('/assets/brand/ace-logo-negative.jpg')) ?>" alt=""><img class="brand-logo-mark" src="<?= $e($url('/assets/brand/ace-mark-black.png')) ?>" alt=""><span class="generic-brand"><span class="generic-brand-mark">I</span><span>Vállalati intranet</span></span></a><span class="admin-context"><?= $e($t('nav.admin')) ?></span>
            <div class="admin-topbar-actions"><a href="<?= $e($url('/')) ?>"><?= $e($locale === 'en' ? 'Employee portal' : 'Munkatársi portál') ?></a><div class="dropdown"><button class="profile-trigger profile-trigger-admin" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= $e($profileText) ?>"><span class="profile-initial" aria-hidden="true"><?= $e($userInitial) ?></span><span class="profile-name d-none d-md-inline"><?= $e($currentUser?->displayName ?? '') ?></span></button><div class="dropdown-menu dropdown-menu-end profile-menu"><form class="profile-locale" method="post" action="<?= $e($url('/locale')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><label for="admin-locale"><?= $e($locale === 'en' ? 'Language' : 'Nyelv') ?></label><select class="form-select form-select-sm" id="admin-locale" name="locale" data-auto-submit><option value="hu" <?= $locale === 'hu' ? 'selected' : '' ?>><?= $e($t('language.hu')) ?></option><option value="en" <?= $locale === 'en' ? 'selected' : '' ?>><?= $e($t('language.en')) ?></option></select></form><div class="dropdown-divider"></div><form method="post" action="<?= $e($url('/logout')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><button class="dropdown-item" type="submit"><?= $e($t('auth.sign_out')) ?></button></form></div></div></div>
        </header>
        <aside class="offcanvas-lg offcanvas-start admin-sidebar" tabindex="-1" id="adminNavigation" aria-label="<?= $e($navigationText) ?>">
            <div class="offcanvas-header d-lg-none"><span class="d-flex align-items-center gap-2"><img class="offcanvas-brand-mark" src="<?= $e($url('/assets/brand/ace-mark-black.png')) ?>" alt=""><strong><?= $e($t('nav.admin')) ?></strong></span><button class="btn-close" type="button" data-bs-dismiss="offcanvas" aria-label="<?= $e($closeText) ?>"></button></div>
            <div class="offcanvas-body admin-sidebar-body"><div class="admin-sidebar-title"><?= $e($t('nav.admin')) ?></div><nav class="admin-navigation">
                <?php if ($hasBookingAdmin): ?><details class="admin-nav-group" <?= str_contains($requestPath, '/admin/booking') ? 'open' : '' ?>><summary><?= $e($locale === 'en' ? 'Bookings' : 'Foglalások') ?></summary><div><a href="<?= $e($url('/admin/booking')) ?>"><?= $e($locale === 'en' ? 'Resources and bookings' : 'Erőforrások és foglalások') ?></a><a href="<?= $e($url('/booking/calendar?all=1')) ?>"><?= $e($locale === 'en' ? 'Calendar' : 'Naptár') ?></a></div></details><?php endif; ?>
                <?php if ($hasIdentityAdmin): ?><a class="admin-nav-link<?= $e($isActive('/admin/identity')) ?>" href="<?= $e($url('/admin/identity')) ?>"><?= $e($locale === 'en' ? 'Overview' : 'Áttekintés') ?></a><?php endif; ?>
                <?php if ($hasNewsAdmin || $hasEventAdmin || $hasSurveyAdmin || $hasNewsletterAdmin || $hasGalleryAdmin): ?><details class="admin-nav-group" <?= str_contains($requestPath, '/admin/news') || str_contains($requestPath, '/admin/events') || str_contains($requestPath, '/admin/surveys') || str_contains($requestPath, '/admin/newsletters') || str_contains($requestPath,'/admin/galleries') ? 'open' : '' ?>><summary><?= $e($locale === 'en' ? 'Content' : 'Tartalom') ?></summary><div><?php if ($hasNewsAdmin): ?><a href="<?= $e($url('/admin/news')) ?>"><?= $e($t('news.admin.title')) ?></a><?php endif; ?><?php if ($canAny('news.manage_categories')): ?><a href="<?= $e($url('/admin/news/categories')) ?>"><?= $e($t('news.admin.categories')) ?></a><?php endif; ?><?php if($canAny('news.manage_reactions')):?><a href="<?= $e($url('/admin/news/reactions')) ?>"><?= $e($locale==='en'?'Reactions':'Reakciók') ?></a><?php endif;?><?php if ($hasNewsletterAdmin): ?><a href="<?= $e($url('/admin/newsletters')) ?>"><?= $e($locale === 'en' ? 'Newsletters' : 'Hírlevelek') ?></a><?php endif; ?><?php if($hasGalleryAdmin):?><a href="<?= $e($url('/admin/galleries')) ?>"><?= $e($locale==='en'?'Galleries':'Galériák') ?></a><?php endif;?><?php if ($hasEventAdmin): ?><a href="<?= $e($url('/admin/events')) ?>"><?= $e($locale === 'en' ? 'Events' : 'Események') ?></a><?php endif; ?><?php if ($canAny('event.manage_categories')): ?><a href="<?= $e($url('/admin/events/categories')) ?>"><?= $e($locale === 'en' ? 'Event categories' : 'Eseménykategóriák') ?></a><?php endif; ?><?php if ($hasSurveyAdmin): ?><a href="<?= $e($url('/admin/surveys')) ?>"><?= $e($locale === 'en' ? 'Surveys & quizzes' : 'Kérdőívek és quiz-ek') ?></a><?php endif; ?></div></details><?php endif; ?>
                <?php if ($hasTicketAdmin): ?><details class="admin-nav-group" <?= str_contains($requestPath, '/admin/tickets') ? 'open' : '' ?>><summary>Ticketing</summary><div><?php if ($canAny('ticket.manage_categories') || $canAny('ticket.manage_workflow') || $canAny('ticket.manage_routing') || $canAny('ticket.manage_sla') || $canAny('ticket.manage_queues') || $canAny('org.manage')): ?><a href="<?= $e($url('/admin/tickets')) ?>"><?= $e($locale === 'en' ? 'Configuration' : 'Konfiguráció') ?></a><?php endif; ?><?php if ($canAny('ticket.view_reports')): ?><a href="<?= $e($url('/admin/tickets/report')) ?>"><?= $e($locale === 'en' ? 'Reports' : 'Riportok') ?></a><?php endif; ?><?php if($hasTicketAnalytics):?><a href="<?= $e($url('/admin/tickets/analytics')) ?>">Analytics</a><?php endif;?></div></details><?php endif; ?>
                <?php if ($hasIdentityAdmin): ?><details class="admin-nav-group" <?= str_contains($requestPath, '/admin/identity') ? 'open' : '' ?>><summary>Identity &amp; Organization</summary><div><?php if ($canAny('identity.user.view')): ?><a href="<?= $e($url('/admin/identity/users')) ?>"><?= $e($locale === 'en' ? 'Users' : 'Felhasználók') ?></a><?php endif; ?><?php if ($canAny('organization.view')): ?><a href="<?= $e($url('/admin/identity/organizations')) ?>"><?= $e($locale === 'en' ? 'Organizational units' : 'Szervezeti egységek') ?></a><a href="<?= $e($url('/admin/identity/memberships')) ?>"><?= $e($locale === 'en' ? 'Memberships' : 'Tagságok') ?></a><?php endif; ?><?php if ($canAny('group.view')): ?><a href="<?= $e($url('/admin/identity/groups')) ?>"><?= $e($locale === 'en' ? 'Groups' : 'Csoportok') ?></a><?php endif; ?><?php if ($canAny('rbac.role.view')): ?><a href="<?= $e($url('/admin/identity/rbac')) ?>"><?= $e($locale === 'en' ? 'Roles and permissions' : 'Szerepkörök és jogosultságok') ?></a><?php endif; ?><?php if ($canAny('identity.session.view')): ?><a href="<?= $e($url('/admin/identity/sessions')) ?>"><?= $e($locale === 'en' ? 'Sessions' : 'Sessionök') ?></a><?php endif; ?></div></details><?php endif; ?>
                <?php if ($canAny('audit.view') || $hasMailAdmin || $hasMediaAdmin || $hasThemeAdmin): ?><details class="admin-nav-group" <?= str_contains($requestPath, '/audit') || str_contains($requestPath, '/admin/system') ? 'open' : '' ?>><summary><?= $e($locale === 'en' ? 'System' : 'Rendszer') ?></summary><div><?php if($hasThemeAdmin):?><a href="<?= $e($url('/admin/system/theme')) ?>"><?= $e($locale==='en'?'Appearance':'Megjelenés') ?></a><?php endif;?><?php if($hasMailAdmin):?><a href="<?= $e($url('/admin/system/mail')) ?>"><?= $e($locale==='en'?'Email & notifications':'E-mail és értesítések') ?></a><?php endif;?><?php if($hasMediaAdmin):?><a href="<?= $e($url('/admin/system/media')) ?>"><?= $e($locale==='en'?'Media':'Média') ?></a><?php endif;?><?php if($canAny('audit.view')):?><a href="<?= $e($url('/admin/identity/audit')) ?>">Audit</a><?php endif;?></div></details><?php endif; ?>
                <?php if ($hasTrainingAdmin): ?><details class="admin-nav-group" <?= str_contains($requestPath, '/admin/training') ? 'open' : '' ?>><summary><?= $e($locale === 'en' ? 'Learning' : 'Oktatás') ?></summary><div><?php if ($canAny('training.course.view') || $canAny('training.course.create') || $canAny('training.course.edit') || $canAny('training.classroom.manage')): ?><a href="<?= $e($url('/admin/training')) ?>"><?= $e($locale === 'en' ? 'Courses and classrooms' : 'Kurzusok és tantermek') ?></a><?php endif; ?><?php if ($canAny('training.qualification.view')): ?><a href="<?= $e($url('/admin/training/qualifications')) ?>"><?= $e($locale === 'en' ? 'Qualification matrix' : 'Képzettségi mátrix') ?></a><?php endif; ?></div></details><?php endif; ?>
            </nav></div>
        </aside>
        <main id="main-content" class="admin-content"><div class="admin-content-inner"><?= $content ?></div></main>
    <?php endif; ?>
    <script src="<?= $e($url('/assets/vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>" defer></script>
    <?php if($useDataTables):?><script src="<?= $e($url('/assets/vendor/datatables/jquery-3.7.1.min.js')) ?>" defer></script><script src="<?= $e($url('/assets/vendor/datatables/dataTables-3.0.2.min.js')) ?>" defer></script><script src="<?= $e($url('/assets/vendor/datatables/dataTables.bootstrap5-3.0.2.min.js')) ?>" defer></script><script src="<?= $e($url('/assets/vendor/datatables/dataTables.responsive-4.0.2.min.js')) ?>" defer></script><script src="<?= $e($url('/assets/vendor/datatables/responsive.bootstrap5-4.0.2.min.js')) ?>" defer></script><?php endif;?>
    <script src="<?= $e($url('/assets/js/app.js?v=20260821-ticket-options')) ?>" defer></script>
    <script src="<?= $e($url('/assets/js/form-labels.js?v=20260821-ticket-options')) ?>" defer></script>
    <?php if($isAdmin):?><script src="<?= $e($url('/assets/js/searchable-multiselect.js?v=20260826-uat')) ?>" defer></script><?php endif;?>
    <?php if($useDataTables):?><script src="<?= $e($url('/assets/js/admin-tables.js?v=20260826-uat')) ?>" defer></script><?php endif;?>
    <script src="<?= $e($url('/assets/js/news-editor.js')) ?>" defer></script>
    <script src="<?= $e($url('/assets/js/survey-picker.js')) ?>" defer></script>
    <script src="<?= $e($url('/assets/js/newsletter-editor.js?v=20260902-live-preview')) ?>" defer></script>
    <?php if(str_contains($requestPath,'/training')):?><script src="<?= $e($url('/assets/js/training-player.js?v=20260903')) ?>" defer></script><?php endif;?>
    <?php if(str_contains($requestPath,'/admin/training')):?><script src="<?= $e($url('/assets/js/training-editor.js?v=20260903')) ?>" defer></script><?php endif;?>
    <?php if(str_contains($requestPath,'/admin/system/theme')):?><script src="<?= $e($url('/assets/js/theme-picker.js?v=20260903')) ?>" defer></script><?php endif;?>
    <?php if(str_contains($requestPath,'/admin/tickets/analytics')):?><script src="<?= $e($url('/assets/vendor/chartjs/chart.umd.min.js')) ?>" defer></script><script src="<?= $e($url('/assets/js/ticket-analytics.js?v=20260821-ace')) ?>" defer></script><?php endif;?>
</body>
</html>
