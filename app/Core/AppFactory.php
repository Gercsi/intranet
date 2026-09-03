<?php

declare(strict_types=1);

namespace Intranet\Core;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Assessment\AnswerEvaluator;
use Intranet\Core\Audience\AudienceResolver;
use Intranet\Core\Auth\AuthenticationManager;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\LocalAuthenticationProvider;
use Intranet\Core\Auth\LoginRateLimiter;
use Intranet\Core\Auth\SessionAuthenticator;
use Intranet\Core\Auth\UserRepository;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionGrantRepository;
use Intranet\Core\Config\Config;
use Intranet\Core\Database\Connection;
use Intranet\Core\Error\ErrorHandler;
use Intranet\Core\Http\Application;
use Intranet\Core\Http\Middleware\AuthenticationMiddleware;
use Intranet\Core\Http\Middleware\PasswordChangeRequiredMiddleware;
use Intranet\Core\Http\Middleware\CsrfMiddleware;
use Intranet\Core\Http\Middleware\SecurityHeadersMiddleware;
use Intranet\Core\Http\Router;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\I18n\Translator;
use Intranet\Core\I18n\DateTimeFormatter;
use Intranet\Core\Logging\LoggerFactory;
use Intranet\Core\Mail\MailConfiguration;
use Intranet\Core\Mail\MailHealthService;
use Intranet\Core\Mail\MailQueueRepository;
use Intranet\Core\Mail\MessageTemplateRepository;
use Intranet\Core\Mail\SmtpTransport;
use Intranet\Core\Mail\TemplateRenderer;
use Intranet\Core\Security\CsrfTokenManager;
use Intranet\Core\Security\Escaper;
use Intranet\Core\Session\DatabaseSessionHandler;
use Intranet\Core\Session\NativeSessionStore;
use Intranet\Core\Session\SecureSessionManager;
use Intranet\Core\Validation\Validator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Core\Theme\ThemeService;
use Intranet\Modules\Identity\Controllers\AuthController;
use Intranet\Modules\Identity\Controllers\IdentityAdminController;
use Intranet\Modules\Identity\Controllers\LocaleController;
use Intranet\Modules\Identity\Repositories\IdentityAdminRepository;
use Intranet\Modules\Identity\Services\IdentityAdminService;
use Intranet\Modules\Event\Controllers\EventAdminController;
use Intranet\Modules\Event\Controllers\EventController;
use Intranet\Modules\Event\Controllers\EventFileController;
use Intranet\Modules\Event\Policies\EventPolicy;
use Intranet\Modules\Event\Repositories\EventAudienceRepository;
use Intranet\Modules\Event\Repositories\EventFileRepository;
use Intranet\Modules\Event\Repositories\EventNotificationRepository;
use Intranet\Modules\Event\Repositories\EventRepository;
use Intranet\Modules\Event\Services\EventFileStorage;
use Intranet\Modules\Event\Services\EventRegistrationService;
use Intranet\Modules\Event\Services\EventService;
use Intranet\Modules\News\Controllers\NewsAdminController;
use Intranet\Modules\News\Controllers\NewsCategoryController;
use Intranet\Modules\News\Controllers\NewsFeedController;
use Intranet\Modules\News\Controllers\NewsFileController;
use Intranet\Modules\News\Controllers\NewsReportController;
use Intranet\Modules\News\Controllers\NewsEngagementController;
use Intranet\Modules\News\Controllers\EngagementAdminController;
use Intranet\Modules\News\Controllers\PublicNewsController;
use Intranet\Modules\News\Policies\NewsPolicy;
use Intranet\Modules\News\Repositories\NewsAudienceRepository;
use Intranet\Modules\News\Repositories\NewsCategoryRepository;
use Intranet\Modules\News\Repositories\NewsFileRepository;
use Intranet\Modules\News\Repositories\NewsLookupRepository;
use Intranet\Modules\News\Repositories\NewsReadRepository;
use Intranet\Modules\News\Repositories\NewsReportRepository;
use Intranet\Modules\News\Repositories\NewsEngagementRepository;
use Intranet\Modules\News\Repositories\NewsRepository;
use Intranet\Modules\News\Services\NewsCategoryService;
use Intranet\Modules\News\Services\NewsContentSanitizer;
use Intranet\Modules\News\Services\NewsFileStorage;
use Intranet\Modules\News\Services\NewsInputFactory;
use Intranet\Modules\News\Services\NewsReadService;
use Intranet\Modules\News\Services\NewsService;
use Intranet\Modules\News\Services\NewsEngagementService;
use Intranet\Modules\News\Services\NewsSlugger;
use Intranet\Modules\Ticket\Controllers\TicketAdminController;
use Intranet\Modules\Ticket\Controllers\TicketAnalyticsController;
use Intranet\Modules\Ticket\Controllers\TicketController;
use Intranet\Modules\Ticket\Controllers\TicketFileController;
use Intranet\Modules\Ticket\Controllers\TicketReportController;
use Intranet\Modules\Ticket\Controllers\NotificationController;
use Intranet\Modules\Ticket\Policies\TicketPolicy;
use Intranet\Modules\Ticket\Repositories\TicketAccessRepository;
use Intranet\Modules\Ticket\Repositories\TicketAnalyticsRepository;
use Intranet\Modules\Ticket\Repositories\TicketConfigRepository;
use Intranet\Modules\Ticket\Repositories\TicketEventRepository;
use Intranet\Modules\Ticket\Repositories\TicketFileRepository;
use Intranet\Modules\Ticket\Repositories\TicketRepository;
use Intranet\Modules\Ticket\Repositories\NotificationRepository;
use Intranet\Modules\Ticket\Services\BusinessCalendarService;
use Intranet\Modules\Ticket\Services\DynamicFieldService;
use Intranet\Modules\Ticket\Services\TicketAdminService;
use Intranet\Modules\Ticket\Services\TicketFileStorage;
use Intranet\Modules\Ticket\Services\TicketService;
use Intranet\Modules\Ticket\Services\TicketSlaService;
use Intranet\Modules\Survey\Controllers\SurveyController;
use Intranet\Modules\Survey\Controllers\SurveyAdminController;
use Intranet\Modules\Survey\Policies\SurveyPolicy;
use Intranet\Modules\Survey\Repositories\SurveyRepository;
use Intranet\Modules\Survey\Services\SurveyService;
use Intranet\Modules\Mail\Controllers\MailAdminController;
use Intranet\Modules\Newsletter\Controllers\NewsletterAdminController;
use Intranet\Modules\Newsletter\Repositories\NewsletterRepository;
use Intranet\Modules\Newsletter\Services\NewsletterRenderer;
use Intranet\Modules\Newsletter\Services\NewsletterService;
use Intranet\Modules\Gallery\Controllers\GalleryController;
use Intranet\Modules\Gallery\Controllers\GalleryAdminController;
use Intranet\Modules\Gallery\Controllers\GalleryFileController;
use Intranet\Modules\Gallery\Repositories\GalleryRepository;
use Intranet\Modules\Gallery\Services\GalleryService;
use Intranet\Modules\Gallery\Services\GalleryStorage;
use Intranet\Modules\Booking\Controllers\BookingAdminController;
use Intranet\Modules\Booking\Controllers\BookingController;
use Intranet\Modules\Booking\Policies\BookingPolicy;
use Intranet\Modules\Booking\Repositories\BookingRepository;
use Intranet\Modules\Booking\Services\BookingNotificationService;
use Intranet\Modules\Booking\Services\BookingService;
use Intranet\Modules\System\Controllers\ThemeAdminController;
use Intranet\Modules\Training\Controllers\TrainingAdminController;
use Intranet\Modules\Training\Controllers\TrainingController;
use Intranet\Modules\Training\Controllers\TrainingFileController;
use Intranet\Modules\Training\Policies\TrainingPolicy;
use Intranet\Modules\Training\Repositories\TrainingRepository;
use Intranet\Modules\Training\Services\CertificatePdfGenerator;
use Intranet\Modules\Training\Services\TrainingFileStorage;
use Intranet\Modules\Training\Services\TrainingNotificationService;
use Intranet\Modules\Training\Services\TrainingService;

final class AppFactory
{
    public static function create(Config $config): Application
    {
        $baseDir = $config->requireString('app.base_dir');
        $connection = new Connection($config);
        $session = new NativeSessionStore();
        $csrf = new CsrfTokenManager($session);
        $auth = new AuthContext();
        $authorizer = new Authorizer($auth, new PermissionGrantRepository($connection));
        $urls = new UrlGenerator((string) $config->get('app.base_path', ''));
        $translator = new Translator(
            $baseDir . '/resources/lang', $session,
            (string) $config->get('app.locale', 'hu'),
            (string) $config->get('app.fallback_locale', 'en'),
        );
        $themeService = new ThemeService($connection);
        $views = new ViewRenderer($baseDir . '/resources/views', new Escaper(), $translator, $urls, $csrf, $auth, $authorizer, new DateTimeFormatter((string) $config->get('app.timezone', 'Europe/Budapest')), $themeService);
        $logger = LoggerFactory::create($baseDir . '/storage/logs/intranet.log', (string) $config->get('logging.level', 'warning'));
        $errorHandler = new ErrorHandler($logger, $views, (bool) $config->get('app.debug', false));

        $sessionHandler = new DatabaseSessionHandler(
            $connection,
            (int) $config->get('session.lifetime', 7200),
            $config->requireString('app.key'),
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
        );
        $sessionManager = new SecureSessionManager($config, $sessionHandler, $session);
        $users = new UserRepository($connection);
        $sessionAuth = new SessionAuthenticator($session, $users, $auth, $csrf);
        $rateLimiter = new LoginRateLimiter(
            $connection, $config->requireString('app.key'),
            (int) $config->get('security.login_max_attempts', 5),
            (int) $config->get('security.login_window', 900),
        );
        $authentication = new AuthenticationManager([new LocalAuthenticationProvider($users, $rateLimiter)]);
        $audit = new AuditLogger($connection);

        $mailConfiguration = MailConfiguration::fromConfig($config);
        $smtpTransport = new SmtpTransport($mailConfiguration);
        $mailTemplates = new MessageTemplateRepository($connection);
        $mailQueue = new MailQueueRepository($connection);

        $authController = new AuthController($authentication, $sessionAuth, $auth, new Validator(), $views, $urls, $audit, $users);
        $localeController = new LocaleController($translator, $urls);
        $authRequired = new AuthenticationMiddleware($auth, $urls);
        $csrfMiddleware = new CsrfMiddleware($csrf);

        $newsRepository = new NewsRepository($connection);
        $eventRepository = new EventRepository($connection);
        $surveyRepository = new SurveyRepository($connection);
        $newsAudienceRepository = new NewsAudienceRepository($connection);
        $newsCategoryRepository = new NewsCategoryRepository($connection);
        $newsLookupRepository = new NewsLookupRepository($connection);
        $newsReadRepository = new NewsReadRepository($connection);
        $newsFileRepository = new NewsFileRepository($connection);
        $newsPolicy = new NewsPolicy($auth, $authorizer);
        $uploadPath = (string) $config->get('upload.path', 'storage/private/uploads');
        if (!preg_match('/^(?:[A-Za-z]:[\\\\\/]|\/)/', $uploadPath)) { $uploadPath = $baseDir . '/' . $uploadPath; }
        $newsFileStorage = new NewsFileStorage($uploadPath, (int) $config->get('upload.max_bytes', 10_485_760), (string) $config->get('app.env', 'production'), $newsFileRepository,$connection);
        $newsContentSanitizer = new NewsContentSanitizer($baseDir . '/storage/cache/htmlpurifier');
        $newsService = new NewsService(
            $connection, $newsRepository, $newsAudienceRepository, $newsPolicy,
            $newsContentSanitizer, new NewsSlugger(), $audit, $auth,
        );
        $newsAdminController = new NewsAdminController(
            $newsRepository, $newsAudienceRepository, $newsCategoryRepository, $newsLookupRepository,
            $newsFileRepository, $newsFileStorage, new NewsInputFactory((string) $config->get('app.timezone', 'Europe/Budapest')),
            $newsService, $newsContentSanitizer, $newsPolicy, $surveyRepository, $authorizer, $auth, $views, $urls, (string) $config->get('app.timezone', 'Europe/Budapest'),
        );
        $newsEngagementRepository = new NewsEngagementRepository($connection);
        $newsFeedController = new NewsFeedController(
            $newsRepository, $newsCategoryRepository, $newsFileRepository, $newsReadRepository,
            new NewsReadService($newsRepository, $newsReadRepository, $auth), $newsContentSanitizer, $eventRepository, $surveyRepository,$newsEngagementRepository, $authorizer, $auth, $views, $urls,
        );
        $newsEngagementController = new NewsEngagementController(new NewsEngagementService($newsRepository,$newsEngagementRepository,$authorizer,$auth,$audit),$urls,$views);
        $engagementAdminController = new EngagementAdminController($connection,$newsEngagementRepository,$authorizer,$auth,$audit,$views,$urls);
        $newsCategoryController = new NewsCategoryController(
            $newsCategoryRepository, new NewsCategoryService($newsCategoryRepository, $authorizer, $auth, $audit),
            $authorizer, $views, $urls,
        );
        $newsReportController = new NewsReportController($newsRepository, new NewsReportRepository($connection), $newsPolicy, $views);
        $newsFileController = new NewsFileController($newsFileRepository, $newsRepository, $newsPolicy, $newsFileStorage, $auth, $authorizer);
        $publicNewsController = new PublicNewsController($newsRepository, $newsFileRepository, $newsFileStorage, $newsContentSanitizer, $views);

        $ticketRepository = new TicketRepository($connection);
        $ticketConfigRepository = new TicketConfigRepository($connection);
        $ticketAccessRepository = new TicketAccessRepository($connection);
        $ticketEventRepository = new TicketEventRepository($connection);
        $ticketFileRepository = new TicketFileRepository($connection);
        $ticketPolicy = new TicketPolicy($auth, $authorizer, $ticketAccessRepository);
        $ticketSla = new TicketSlaService($connection, new BusinessCalendarService($connection), $ticketEventRepository);
        $ticketFileStorage = new TicketFileStorage($uploadPath, (int) $config->get('upload.max_bytes', 10_485_760), (string) $config->get('app.env', 'production'), $ticketFileRepository);
        $ticketService = new TicketService(
            $connection, $ticketRepository, $ticketConfigRepository,
            new DynamicFieldService($connection, $ticketConfigRepository, $authorizer), $ticketSla, $ticketPolicy,
            $ticketEventRepository, $audit, $auth,
        );
        $ticketController = new TicketController(
            $ticketRepository, $ticketConfigRepository, $ticketFileRepository, $ticketService, $ticketFileStorage,
            $ticketPolicy, $authorizer, $auth, $views, $urls,
        );
        $ticketFileController = new TicketFileController($ticketFileRepository, $ticketRepository, $ticketPolicy, $ticketFileStorage);
        $ticketAdminController = new TicketAdminController(
            $ticketConfigRepository, new TicketAdminService($connection, $authorizer, $audit), $authorizer, $auth, $views, $urls,
        );
        $ticketReportController = new TicketReportController($ticketRepository, $authorizer, $auth, $views);
        $ticketAnalyticsController = new TicketAnalyticsController(new TicketAnalyticsRepository($connection), $ticketConfigRepository, $authorizer, $auth, $views);
        $notificationController = new NotificationController(new NotificationRepository($connection), $auth, $views, $urls);
        $identityAdminRepository = new IdentityAdminRepository($connection, $config->requireString('app.key'), (int) $config->get('security.login_window', 900));
        $identityAdminController = new IdentityAdminController(
            $identityAdminRepository,
            new IdentityAdminService($connection, $authorizer, $audit, $identityAdminRepository),
            $authorizer, $auth, $views, $urls,
        );

        $eventAudience = new EventAudienceRepository($connection);
        $eventFiles = new EventFileRepository($connection);
        $eventPolicy = new EventPolicy($connection, $auth, $authorizer);
        $eventNotifications = new EventNotificationRepository($connection);
        $eventFileStorage = new EventFileStorage($uploadPath, (int) $config->get('upload.max_bytes', 10_485_760), (string) $config->get('app.env', 'production'), $eventFiles);
        $eventService = new EventService($connection, $eventRepository, $eventAudience, $eventNotifications, $eventPolicy, $newsContentSanitizer, $audit, $auth, $authorizer, (string) $config->get('app.timezone', 'Europe/Budapest'));
        $eventRegistrations = new EventRegistrationService($connection, $eventRepository, $eventAudience, $eventNotifications, $eventPolicy, $audit, $auth);
        $eventController = new EventController($eventRepository, $eventAudience, $eventFiles, $eventRegistrations, $newsContentSanitizer, $authorizer, $auth, $views, $urls, (string) $config->get('app.timezone', 'Europe/Budapest'));
        $eventAdminController = new EventAdminController($eventRepository, $eventAudience, $eventFiles, $eventFileStorage, $eventService, $newsContentSanitizer, $eventRegistrations, $eventPolicy, $authorizer, $auth, $views, $urls, (string) $config->get('app.timezone', 'Europe/Budapest'));
        $eventFileController = new EventFileController($eventFiles, $eventRepository, $eventPolicy, $eventFileStorage, $auth);

        $surveyPolicy = new SurveyPolicy($authorizer);
        $surveyService = new SurveyService($connection,$surveyRepository,$surveyPolicy,$auth,$audit,$config->requireString('app.key'));
        $surveyController = new SurveyController($surveyRepository,$surveyService,$auth,$views,$urls);
        $surveyAdminController = new SurveyAdminController($surveyRepository,$surveyService,$surveyPolicy,$newsLookupRepository,$auth,$views,$urls);
        $mailAdminController = new MailAdminController(
            $connection,$mailConfiguration,new MailHealthService($connection,$mailConfiguration,$smtpTransport),$mailTemplates,
            new TemplateRenderer(),$mailQueue,$newsContentSanitizer,$authorizer,$auth,$audit,$views,$urls,
        );
        $newsletterRepository = new NewsletterRepository($connection);
        $newsletterService = new NewsletterService(
            $connection,$newsletterRepository,$newsRepository,new AudienceResolver($connection),new NewsletterRenderer(),$mailQueue,
            $newsContentSanitizer,$authorizer,$auth,$audit,(string)$config->get('app.url',''),$mailConfiguration->maxAttempts,
        );
        $newsletterAdminController = new NewsletterAdminController($newsletterRepository,$newsletterService,$newsRepository,$newsLookupRepository,$authorizer,$views,$urls);
        $galleryRepository = new GalleryRepository($connection);
        $galleryStorage = new GalleryStorage($uploadPath,(int)$config->get('upload.max_bytes',10_485_760),(string)$config->get('app.env','production'),$galleryRepository);
        $galleryService = new GalleryService($connection,$galleryRepository,$authorizer,$auth,$audit,(string)$config->get('app.timezone','Europe/Budapest'));
        $galleryController = new GalleryController($galleryRepository,$authorizer,$auth,$views);
        $galleryAdminController = new GalleryAdminController($galleryRepository,$galleryService,$galleryStorage,$newsLookupRepository,$authorizer,$auth,$views,$urls);
        $galleryFileController = new GalleryFileController($galleryRepository,$galleryStorage,$authorizer,$auth);
        $themeAdminController = new ThemeAdminController($themeService,$authorizer,$auth,$audit,$views,$urls);
        $trainingRepository = new TrainingRepository($connection);
        $trainingPolicy = new TrainingPolicy($authorizer,$auth);
        $trainingNotifications = new TrainingNotificationService($connection,$mailQueue,$urls,$mailConfiguration->maxAttempts);
        $trainingService = new TrainingService($connection,$trainingRepository,$trainingPolicy,$auth,$audit,new AudienceResolver($connection),$trainingNotifications,$newsContentSanitizer,new AnswerEvaluator());
        $trainingStorage = new TrainingFileStorage($connection,$uploadPath,(int)$config->get('upload.max_bytes',10_485_760),(string)$config->get('app.env','production'));
        $trainingController = new TrainingController($trainingRepository,$trainingService,$trainingPolicy,$authorizer,$auth,new CertificatePdfGenerator(),$views,$urls);
        $trainingAdminController = new TrainingAdminController($trainingRepository,$trainingService,$authorizer,$auth,$views,$urls);
        $trainingFileController = new TrainingFileController($trainingStorage,$trainingRepository,$authorizer,$auth,$audit,$urls,(int)$config->get('training.video_max_bytes',524_288_000));
        $bookingRepository = new BookingRepository($connection);
        $bookingPolicy = new BookingPolicy($authorizer,$auth);
        $bookingNotifications = new BookingNotificationService($connection,$mailQueue,$urls,$mailConfiguration->maxAttempts);
        $bookingService = new BookingService($connection,$bookingRepository,$bookingPolicy,$auth,$audit,$bookingNotifications);
        $bookingController = new BookingController($bookingRepository,$bookingService,$authorizer,$auth,$views,$urls);
        $bookingAdminController = new BookingAdminController($bookingRepository,$bookingService,$authorizer,$auth,$views,$urls);

        $router = new Router();
        $router->add('GET', '/login', [$authController, 'showLogin']);
        $router->add('POST', '/login', [$authController, 'login']);
        $router->add('POST', '/logout', [$authController, 'logout'], [$authRequired]);
        $router->add('GET', '/password/change', [$authController, 'showPasswordChange'], [$authRequired]);
        $router->add('POST', '/password/change', [$authController, 'changePassword'], [$authRequired]);
        $router->add('POST', '/locale', [$localeController, 'update']);
        $router->add('GET', '/', [$publicNewsController, 'index']);
        $router->add('GET', '/public/news/{id:\\d+}', [$publicNewsController, 'show']);
        $router->add('GET', '/public/news-files/{id:\\d+}', [$publicNewsController, 'file']);
        $router->add('GET', '/portal', [$newsFeedController, 'index'], [$authRequired]);
        $router->add('GET', '/training', [$trainingController, 'index'], [$authRequired]);
        $router->add('GET', '/training/{id:\\d+}', [$trainingController, 'show'], [$authRequired]);
        $router->add('GET', '/training/{id:\\d+}/lessons/{lesson:\\d+}', [$trainingController, 'player'], [$authRequired]);
        $router->add('POST', '/training/{id:\\d+}/lessons/{lesson:\\d+}/complete', [$trainingController, 'complete'], [$authRequired]);
        $router->add('POST', '/training/{id:\\d+}/assessments/{assessment:\\d+}/start', [$trainingController, 'startExam'], [$authRequired]);
        $router->add('GET', '/training/attempts/{id:\\d+}', [$trainingController, 'attempt'], [$authRequired]);
        $router->add('POST', '/training/attempts/{id:\\d+}', [$trainingController, 'submitExam'], [$authRequired]);
        $router->add('GET', '/training/certificates/{id:\\d+}.pdf', [$trainingController, 'certificate'], [$authRequired]);
        $router->add('GET', '/training-files/{id:\\d+}', [$trainingFileController, 'download'], [$authRequired]);
        $router->add('GET', '/booking', [$bookingController, 'index'], [$authRequired]);
        $router->add('GET', '/booking/calendar', [$bookingController, 'calendar'], [$authRequired]);
        $router->add('GET', '/booking/resources/{id:\\d+}', [$bookingController, 'show'], [$authRequired]);
        $router->add('POST', '/booking/resources/{id:\\d+}', [$bookingController, 'create'], [$authRequired]);
        $router->add('POST', '/booking/resources/{id:\\d+}/waitlist', [$bookingController, 'waitlist'], [$authRequired]);
        $router->add('POST', '/booking/{id:\\d+}/cancel', [$bookingController, 'cancel'], [$authRequired]);
        $router->add('GET', '/admin/booking', [$bookingAdminController, 'index'], [$authRequired]);
        $router->add('GET', '/admin/booking/resources/create', [$bookingAdminController, 'create'], [$authRequired]);
        $router->add('GET', '/admin/booking/resources/{id:\\d+}/edit', [$bookingAdminController, 'edit'], [$authRequired]);
        $router->add('POST', '/admin/booking/resources', [$bookingAdminController, 'save'], [$authRequired]);
        $router->add('POST', '/admin/booking/resource-types', [$bookingAdminController, 'type'], [$authRequired]);
        $router->add('POST', '/admin/booking/resources/{id:\\d+}/availability', [$bookingAdminController, 'availability'], [$authRequired]);
        $router->add('POST', '/admin/booking/resources/{id:\\d+}/overrides', [$bookingAdminController, 'override'], [$authRequired]);
        $router->add('POST', '/admin/booking/resources/{id:\\d+}/fields', [$bookingAdminController, 'field'], [$authRequired]);
        $router->add('POST', '/admin/booking/bookings/{id:\\d+}/decision', [$bookingAdminController, 'decision'], [$authRequired]);
        $router->add('POST', '/admin/booking/bookings/{id:\\d+}/cancel', [$bookingAdminController, 'cancel'], [$authRequired]);
        $router->add('POST', '/admin/booking/bookings/{id:\\d+}/status', [$bookingAdminController, 'status'], [$authRequired]);
        $router->add('GET', '/admin/booking/report.csv', [$bookingAdminController, 'csv'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}/files', [$trainingFileController, 'upload'], [$authRequired]);
        $router->add('GET', '/admin/training', [$trainingAdminController, 'index'], [$authRequired]);
        $router->add('GET', '/admin/training/certificates/verify', [$trainingAdminController, 'verifyCertificate'], [$authRequired]);
        $router->add('GET', '/admin/training/create', [$trainingAdminController, 'create'], [$authRequired]);
        $router->add('POST', '/admin/training', [$trainingAdminController, 'save'], [$authRequired]);
        $router->add('GET', '/admin/training/qualifications', [$trainingAdminController, 'qualifications'], [$authRequired]);
        $router->add('GET', '/admin/training/{id:\\d+}/edit', [$trainingAdminController, 'edit'], [$authRequired]);
        $router->add('GET', '/admin/training/{id:\\d+}/report', [$trainingAdminController, 'report'], [$authRequired]);
        $router->add('GET', '/admin/training/{id:\\d+}/report.csv', [$trainingAdminController, 'reportCsv'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}/certificates/{certificate:\\d+}/revoke', [$trainingAdminController, 'revokeCertificate'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}', [$trainingAdminController, 'save'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}/versions/{version:\\d+}/publish', [$trainingAdminController, 'publish'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}/versions', [$trainingAdminController, 'version'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}/versions/{version:\\d+}', [$trainingAdminController, 'updateVersion'], [$authRequired]);
        $router->add('POST', '/admin/training/qualifications', [$trainingAdminController, 'qualification'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}/qualifications', [$trainingAdminController, 'linkQualification'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}/recertification', [$trainingAdminController, 'recertification'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}/classrooms', [$trainingAdminController, 'classroom'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}/modules', [$trainingAdminController, 'module'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}/lessons', [$trainingAdminController, 'lesson'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}/questions', [$trainingAdminController, 'question'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}/assessments', [$trainingAdminController, 'assessment'], [$authRequired]);
        $router->add('POST', '/admin/training/{id:\\d+}/classrooms/{classroom:\\d+}/enroll', [$trainingAdminController, 'enroll'], [$authRequired]);
        $router->add('GET', '/news/{id:\\d+}', [$newsFeedController, 'show'], [$authRequired]);
        $router->add('POST', '/news/{id:\\d+}/acknowledge', [$newsFeedController, 'acknowledge'], [$authRequired]);
        $router->add('POST', '/news/{id:\\d+}/comments', [$newsEngagementController, 'comment'], [$authRequired]);
        $router->add('POST', '/news/{id:\\d+}/reaction', [$newsEngagementController, 'react'], [$authRequired]);
        $router->add('POST', '/news/comments/moderate', [$newsEngagementController, 'moderate'], [$authRequired]);
        $router->add('GET', '/news-files/{id:\\d+}', [$newsFileController, 'download'], [$authRequired]);
        $router->add('GET', '/admin/news', [$newsAdminController, 'index'], [$authRequired]);
        $router->add('GET', '/surveys', [$surveyController, 'index'], [$authRequired]);
        $router->add('GET', '/surveys/{id:\\d+}', [$surveyController, 'show'], [$authRequired]);
        $router->add('POST', '/surveys/{id:\\d+}/submit', [$surveyController, 'submit'], [$authRequired]);
        $router->add('GET', '/admin/surveys', [$surveyAdminController, 'index'], [$authRequired]);
        $router->add('GET', '/admin/surveys/create', [$surveyAdminController, 'create'], [$authRequired]);
        $router->add('POST', '/admin/surveys', [$surveyAdminController, 'save'], [$authRequired]);
        $router->add('GET', '/admin/surveys/{id:\\d+}/edit', [$surveyAdminController, 'edit'], [$authRequired]);
        $router->add('POST', '/admin/surveys/{id:\\d+}/questions', [$surveyAdminController, 'question'], [$authRequired]);
        $router->add('POST', '/admin/surveys/{id:\\d+}/questions/delete', [$surveyAdminController, 'deleteQuestion'], [$authRequired]);
        $router->add('POST', '/admin/surveys/{id:\\d+}/{action:open|closed|archived|duplicate}', [$surveyAdminController, 'action'], [$authRequired]);
        $router->add('GET', '/admin/surveys/{id:\\d+}/report', [$surveyAdminController, 'report'], [$authRequired]);
        $router->add('GET', '/admin/surveys/{id:\\d+}/export', [$surveyAdminController, 'export'], [$authRequired]);
        $router->add('GET', '/admin/system/mail', [$mailAdminController, 'index'], [$authRequired]);
        $router->add('POST', '/admin/system/mail/test-connection', [$mailAdminController, 'testConnection'], [$authRequired]);
        $router->add('POST', '/admin/system/mail/test-email', [$mailAdminController, 'testEmail'], [$authRequired]);
        $router->add('POST', '/admin/system/mail/templates', [$mailAdminController, 'saveTemplate'], [$authRequired]);
        $router->add('POST', '/admin/system/mail/flows', [$mailAdminController, 'saveFlow'], [$authRequired]);
        $router->add('POST', '/admin/system/mail/preview', [$mailAdminController, 'preview'], [$authRequired]);
        $router->add('GET', '/admin/system/theme', [$themeAdminController, 'index'], [$authRequired]);
        $router->add('POST', '/admin/system/theme', [$themeAdminController, 'update'], [$authRequired]);
        $router->add('GET', '/admin/newsletters', [$newsletterAdminController, 'index'], [$authRequired]);
        $router->add('GET', '/admin/newsletters/create', [$newsletterAdminController, 'create'], [$authRequired]);
        $router->add('POST', '/admin/newsletters', [$newsletterAdminController, 'save'], [$authRequired]);
        $router->add('GET', '/admin/newsletters/{id:\\d+}/edit', [$newsletterAdminController, 'edit'], [$authRequired]);
        $router->add('POST', '/admin/newsletters/{id:\\d+}/send', [$newsletterAdminController, 'send'], [$authRequired]);
        $router->add('POST', '/admin/newsletters/{id:\\d+}/force-test', [$newsletterAdminController, 'forceTest'], [$authRequired]);
        $router->add('GET', '/admin/newsletters/{id:\\d+}/preview', [$newsletterAdminController, 'preview'], [$authRequired]);
        $router->add('GET', '/admin/newsletters/{id:\\d+}/preview-document', [$newsletterAdminController, 'previewDocument'], [$authRequired]);
        $router->add('POST', '/admin/newsletters/preview-live', [$newsletterAdminController, 'livePreview'], [$authRequired]);
        $router->add('POST', '/admin/newsletters/{id:\\d+}/schedule', [$newsletterAdminController, 'schedule'], [$authRequired]);
        $router->add('POST', '/admin/newsletters/{id:\\d+}/duplicate', [$newsletterAdminController, 'duplicate'], [$authRequired]);
        $router->add('GET', '/admin/newsletters/{id:\\d+}/runs/{run:\\d+}', [$newsletterAdminController, 'run'], [$authRequired]);
        $router->add('GET', '/galleries', [$galleryController, 'index'], [$authRequired]);
        $router->add('GET', '/galleries/{id:\\d+}', [$galleryController, 'show'], [$authRequired]);
        $router->add('GET', '/gallery-files/{id:\\d+}', [$galleryFileController, 'show'], [$authRequired]);
        $router->add('GET', '/admin/galleries', [$galleryAdminController, 'index'], [$authRequired]);
        $router->add('GET', '/admin/galleries/create', [$galleryAdminController, 'create'], [$authRequired]);
        $router->add('POST', '/admin/galleries', [$galleryAdminController, 'save'], [$authRequired]);
        $router->add('GET', '/admin/galleries/{id:\\d+}/edit', [$galleryAdminController, 'edit'], [$authRequired]);
        $router->add('POST', '/admin/galleries/{id:\\d+}/images', [$galleryAdminController, 'image'], [$authRequired]);
        $router->add('POST', '/admin/galleries/{id:\\d+}/archive', [$galleryAdminController, 'archive'], [$authRequired]);
        $router->add('GET', '/admin/news/create', [$newsAdminController, 'create'], [$authRequired]);
        $router->add('POST', '/admin/news', [$newsAdminController, 'store'], [$authRequired]);
        $router->add('GET', '/admin/news/categories', [$newsCategoryController, 'index'], [$authRequired]);
        $router->add('POST', '/admin/news/categories', [$newsCategoryController, 'store'], [$authRequired]);
        $router->add('POST', '/admin/news/categories/{id:\\d+}', [$newsCategoryController, 'update'], [$authRequired]);
        $router->add('GET', '/admin/news/reactions', [$engagementAdminController, 'reactions'], [$authRequired]);
        $router->add('POST', '/admin/news/reactions', [$engagementAdminController, 'saveReaction'], [$authRequired]);
        $router->add('GET', '/admin/system/media', [$engagementAdminController, 'media'], [$authRequired]);
        $router->add('POST', '/admin/system/media', [$engagementAdminController, 'saveMedia'], [$authRequired]);
        $router->add('GET', '/admin/news/{id:\\d+}/edit', [$newsAdminController, 'edit'], [$authRequired]);
        $router->add('POST', '/admin/news/{id:\\d+}', [$newsAdminController, 'update'], [$authRequired]);
        $router->add('GET', '/admin/news/{id:\\d+}/preview', [$newsAdminController, 'preview'], [$authRequired]);
        $router->add('GET', '/admin/news/{id:\\d+}/report', [$newsReportController, 'show'], [$authRequired]);
        $router->add('POST', '/admin/news/{id:\\d+}/submit', [$newsAdminController, 'submit'], [$authRequired]);
        $router->add('POST', '/admin/news/{id:\\d+}/approve', [$newsAdminController, 'approve'], [$authRequired]);
        $router->add('POST', '/admin/news/{id:\\d+}/reject', [$newsAdminController, 'reject'], [$authRequired]);
        $router->add('POST', '/admin/news/{id:\\d+}/publish', [$newsAdminController, 'publish'], [$authRequired]);
        $router->add('POST', '/admin/news/{id:\\d+}/archive', [$newsAdminController, 'archive'], [$authRequired]);
        $router->add('GET', '/tickets', [$ticketController, 'index'], [$authRequired]);
        $router->add('GET', '/tickets/create', [$ticketController, 'create'], [$authRequired]);
        $router->add('POST', '/tickets', [$ticketController, 'store'], [$authRequired]);
        $router->add('GET', '/tickets/{id:\\d+}', [$ticketController, 'show'], [$authRequired]);
        $router->add('POST', '/tickets/{id:\\d+}/comments', [$ticketController, 'comment'], [$authRequired]);
        $router->add('POST', '/tickets/{id:\\d+}/assign', [$ticketController, 'assign'], [$authRequired]);
        $router->add('POST', '/tickets/{id:\\d+}/priority', [$ticketController, 'priority'], [$authRequired]);
        $router->add('POST', '/tickets/{id:\\d+}/transition', [$ticketController, 'transition'], [$authRequired]);
        $router->add('POST', '/tickets/{id:\\d+}/cancel', [$ticketController, 'cancel'], [$authRequired]);
        $router->add('POST', '/tickets/{id:\\d+}/watch', [$ticketController, 'watch'], [$authRequired]);
        $router->add('POST', '/tickets/{id:\\d+}/unwatch', [$ticketController, 'unwatch'], [$authRequired]);
        $router->add('POST', '/tickets/{id:\\d+}/relations', [$ticketController, 'relation'], [$authRequired]);
        $router->add('POST', '/tickets/{id:\\d+}/relations/delete', [$ticketController, 'deleteRelation'], [$authRequired]);
        $router->add('POST', '/tickets/{id:\\d+}/attachments', [$ticketController, 'attachment'], [$authRequired]);
        $router->add('GET', '/ticket-files/{id:\\d+}', [$ticketFileController, 'download'], [$authRequired]);
        $router->add('GET', '/admin/tickets', [$ticketAdminController, 'index'], [$authRequired]);
        $router->add('GET', '/admin/tickets/report', [$ticketReportController, 'index'], [$authRequired]);
        $router->add('GET', '/admin/tickets/analytics', [$ticketAnalyticsController, 'index'], [$authRequired]);
        $router->add('POST', '/admin/tickets/{kind:[a-z_]+}/remove', [$ticketAdminController, 'remove'], [$authRequired]);
        $router->add('POST', '/admin/tickets/{kind:[a-z_]+}', [$ticketAdminController, 'save'], [$authRequired]);
        $router->add('GET', '/notifications', [$notificationController, 'index'], [$authRequired]);
        $router->add('POST', '/notifications/{id:\\d+}/read', [$notificationController, 'read'], [$authRequired]);
        $router->add('GET', '/admin/identity', [$identityAdminController, 'dashboard'], [$authRequired]);
        $router->add('GET', '/admin/identity/users', [$identityAdminController, 'users'], [$authRequired]);
        $router->add('GET', '/admin/identity/users/{id:\\d+}', [$identityAdminController, 'user'], [$authRequired]);
        $router->add('GET', '/admin/identity/organizations', [$identityAdminController, 'organizations'], [$authRequired]);
        $router->add('GET', '/admin/identity/memberships', [$identityAdminController, 'memberships'], [$authRequired]);
        $router->add('GET', '/admin/identity/groups', [$identityAdminController, 'groups'], [$authRequired]);
        $router->add('GET', '/admin/identity/rbac', [$identityAdminController, 'rbac'], [$authRequired]);
        $router->add('GET', '/admin/identity/sessions', [$identityAdminController, 'sessions'], [$authRequired]);
        $router->add('GET', '/admin/identity/audit', [$identityAdminController, 'audit'], [$authRequired]);
        $router->add('POST', '/admin/identity/{action:[a-z_]+}', [$identityAdminController, 'save'], [$authRequired]);
        $router->add('GET', '/events', [$eventController, 'index'], [$authRequired]);
        $router->add('GET', '/events/calendar', [$eventController, 'calendar'], [$authRequired]);
        $router->add('GET', '/events/{id:\\d+}', [$eventController, 'show'], [$authRequired]);
        $router->add('POST', '/events/occurrences/{id:\\d+}/register', [$eventController, 'register'], [$authRequired]);
        $router->add('POST', '/events/occurrences/{id:\\d+}/cancel', [$eventController, 'cancelRegistration'], [$authRequired]);
        $router->add('GET', '/events/occurrences/{id:\\d+}/ics', [$eventController, 'ics'], [$authRequired]);
        $router->add('GET', '/event-files/{id:\\d+}', [$eventFileController, 'download'], [$authRequired]);
        $router->add('GET', '/admin/events', [$eventAdminController, 'index'], [$authRequired]);
        $router->add('GET', '/admin/events/create', [$eventAdminController, 'create'], [$authRequired]);
        $router->add('POST', '/admin/events', [$eventAdminController, 'save'], [$authRequired]);
        $router->add('GET', '/admin/events/categories', [$eventAdminController, 'categories'], [$authRequired]);
        $router->add('POST', '/admin/events/categories', [$eventAdminController, 'categorySave'], [$authRequired]);
        $router->add('GET', '/admin/events/{id:\\d+}/edit', [$eventAdminController, 'edit'], [$authRequired]);
        $router->add('POST', '/admin/events/{id:\\d+}', [$eventAdminController, 'update'], [$authRequired]);
        $router->add('GET', '/admin/events/{id:\\d+}/preview', [$eventAdminController, 'preview'], [$authRequired]);
        $router->add('POST', '/admin/events/{id:\\d+}/occurrence', [$eventAdminController, 'occurrence'], [$authRequired]);
        $router->add('GET', '/admin/events/{id:\\d+}/participants', [$eventAdminController, 'participants'], [$authRequired]);
        $router->add('POST', '/admin/events/{id:\\d+}/registrations', [$eventAdminController, 'registration'], [$authRequired]);
        $router->add('POST', '/admin/events/{id:\\d+}/attendance', [$eventAdminController, 'attendance'], [$authRequired]);
        $router->add('GET', '/admin/events/{id:\\d+}/report', [$eventAdminController, 'report'], [$authRequired]);
        $router->add('GET', '/admin/events/{id:\\d+}/report.csv', [$eventAdminController, 'csv'], [$authRequired]);
        $router->add('POST', '/admin/events/{id:\\d+}/{action:submit|approve|reject|publish|cancel|archive|duplicate}', [$eventAdminController, 'action'], [$authRequired]);
        $router->add('GET', '/health', static fn (): \Intranet\Core\Http\Response => \Intranet\Core\Http\Response::json(['status' => 'ok']));

        return new Application(
            $router,
            [new SecurityHeadersMiddleware(), $csrfMiddleware, new PasswordChangeRequiredMiddleware($auth, $urls)],
            $sessionManager,
            $sessionAuth,
            $errorHandler,
        );
    }
}
