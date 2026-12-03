<?php

declare(strict_types = 1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

if (function_exists('ini_set')) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
}

if (PHP_OS_FAMILY !== 'Windows') {
    umask(0002);
}

if (!defined('FLUTE_START')) {
    define('FLUTE_START', microtime(true));
}

if (!defined('BASE_PATH')) {
    define('BASE_PATH', __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR);
}

if (!defined('FLUTE_IONCUBE_AVAILABLE')) {
    // Loader 13 ends the request or corrupts memory on the modules the platform encodes today.
    define(
        'FLUTE_IONCUBE_AVAILABLE',
        function_exists('ioncube_loader_iversion') && ioncube_loader_iversion() >= 140000,
    );
}

if (version_compare(PHP_VERSION, '8.2', '<')) {
    http_response_code(500);
    exit('Flute requires PHP version 8.2 or higher.');
}

if (function_exists('ini_set')) {
    // Encoded modules live in each process's own memory, and the first request after an install rebuilds every cache.
    $memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));
    if ($memoryLimit > 0 && $memoryLimit < ( 512 * 1024 * 1024 )) {
        @ini_set('memory_limit', '512M');
    }
    unset($memoryLimit);
}

if (!file_exists(BASE_PATH . 'vendor/autoload.php')) {
    // Web requests never reach here (public/index.php runs the installer gate first); this is the CLI path.
    if (PHP_SAPI === 'cli') {
        exit(
            "Folder \"vendor\" wasn't found.\n"
            . "Run \"composer install\", or open the site in a browser and Flute will download it for you.\n"
        );
    }

    http_response_code(500);
    exit('Folder "vendor" wasn\'t found. Open the site root in a browser to install it.');
}

define('FLUTE_BOOTSTRAP_START', microtime(true));

require_once __DIR__ . '/composer-error.php';

set_error_handler(function ($severity, $message, $file, $line) {
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        return true;
    }

    if (!( error_reporting() & $severity )) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

require_once BASE_PATH . 'app/Helpers/Env.php';

try {
    $loader = require BASE_PATH . 'vendor/autoload.php';
} catch (Throwable $e) {
    restore_error_handler();
    displayComposerError($e, BASE_PATH);
}

restore_error_handler();

if (FLUTE_IONCUBE_AVAILABLE) {
    \Flute\Core\Update\Package\IonCubePaths::narrowDefault(BASE_PATH . 'app/Modules');
}
\Flute\Core\Support\StoragePermissionFixer::ensurePermissions(BASE_PATH);

use Flute\Core\App;
use Flute\Core\Modules\Admin\Providers\AdminServiceProvider;
use Flute\Core\Modules\Auth\Providers\AuthServiceProvider;
use Flute\Core\Modules\GlobalSearch\Providers\GlobalSearchServiceProvider;
use Flute\Core\Modules\Home\Providers\HomeServiceProvider;
use Flute\Core\Modules\Icons\Providers\IconServiceProvider;
use Flute\Core\Modules\Installer\Providers\InstallerServiceProvider;
use Flute\Core\Modules\Notifications\Providers\NotificationServiceProvider;
use Flute\Core\Modules\Page\Providers\PageServiceProvider;
use Flute\Core\Modules\Payments\Providers\PaymentServiceProvider;
use Flute\Core\Modules\Profile\Providers\ProfileServiceProvider;
use Flute\Core\Modules\Search\Providers\SearchServiceProvider;
use Flute\Core\Modules\Sections\Providers\SectionsServiceProvider;
use Flute\Core\Modules\Studio\Providers\StudioServiceProvider;
use Flute\Core\Modules\Tips\Providers\TipsServiceProvider;
use Flute\Core\Modules\Translation\Providers\TranslationServiceProvider;
use Flute\Core\Router\Providers\AttributeRouteServiceProvider;
use Flute\Core\ServiceProviders\AuthorizationServiceProvider;
use Flute\Core\ServiceProviders\BreadcrumbServiceProvider;
use Flute\Core\ServiceProviders\CacheServiceProvider;
use Flute\Core\ServiceProviders\CacheWarmupServiceProvider;
use Flute\Core\ServiceProviders\ConfigurationServiceProvider;
use Flute\Core\ServiceProviders\CookieServiceProvider;
use Flute\Core\ServiceProviders\CronServiceProvider;
use Flute\Core\ServiceProviders\DatabaseServiceProvider;
use Flute\Core\ServiceProviders\EmailServiceProvider;
use Flute\Core\ServiceProviders\EncryptServiceProvider;
use Flute\Core\ServiceProviders\EventsServiceProvider;
use Flute\Core\ServiceProviders\FileSystemServiceProvider;
use Flute\Core\ServiceProviders\FlashServiceProvider;
use Flute\Core\ServiceProviders\FooterServiceProvider;
use Flute\Core\ServiceProviders\GameServerServiceProvider;
use Flute\Core\ServiceProviders\LoggerServiceProvider;
use Flute\Core\ServiceProviders\ModulesServiceProvider;
use Flute\Core\ServiceProviders\NavbarServiceProvider;
use Flute\Core\ServiceProviders\RequestServiceProvider;
use Flute\Core\ServiceProviders\RouterServiceProvider;
use Flute\Core\ServiceProviders\SessionServiceProvider;
use Flute\Core\ServiceProviders\SteamServiceProvider;
use Flute\Core\ServiceProviders\SymfonyErrorHandlerServiceProvider;
use Flute\Core\ServiceProviders\SystemHealthServiceProvider;
use Flute\Core\ServiceProviders\ThrottlerServiceProvider;
use Flute\Core\ServiceProviders\UpdateServiceProvider;
use Flute\Core\ServiceProviders\UserServiceProvider;
use Flute\Core\ServiceProviders\ViewServiceProvider;

$app = new App($loader);

App::setInstance($app);

$app->setBasePath(BASE_PATH);

$helperFiles = glob(BASE_PATH . 'app' . DIRECTORY_SEPARATOR . 'Helpers' . DIRECTORY_SEPARATOR . '*.php') ?: [];
sort($helperFiles);
foreach ($helperFiles as $helperFile) {
    require_once $helperFile;
}

define('FLUTE_CONTAINER_START', microtime(true));

$app
    ->serviceProvider(FileSystemServiceProvider::class)
    ->serviceProvider(ConfigurationServiceProvider::class)
    ->serviceProvider(\Flute\Core\Api\Providers\ApiServiceProvider::class)
    ->serviceProvider(RequestServiceProvider::class)
    ->serviceProvider(TranslationServiceProvider::class)
    ->serviceProvider(EventsServiceProvider::class)
    ->serviceProvider(LoggerServiceProvider::class)
    ->serviceProvider(CacheServiceProvider::class)
    ->serviceProvider(CacheWarmupServiceProvider::class)
    ->serviceProvider(SessionServiceProvider::class)
    ->serviceProvider(CronServiceProvider::class)
    ->serviceProvider(SymfonyErrorHandlerServiceProvider::class)
    ->serviceProvider(DatabaseServiceProvider::class)
    ->serviceProvider(SystemHealthServiceProvider::class)
    ->serviceProvider(CookieServiceProvider::class)
    ->serviceProvider(EncryptServiceProvider::class)
    ->serviceProvider(BreadcrumbServiceProvider::class)
    ->serviceProvider(EmailServiceProvider::class)
    ->serviceProvider(FlashServiceProvider::class)
    ->serviceProvider(ViewServiceProvider::class)
    ->serviceProvider(RouterServiceProvider::class)
    ->serviceProvider(AttributeRouteServiceProvider::class)
    ->serviceProvider(\Flute\Core\Api\Providers\ApiRoutesServiceProvider::class)
    // Theme aliases win over core ones. Must boot before AuthorizationServiceProvider: module boots render views eagerly.
    ->serviceProvider(\Flute\Core\UI\Providers\UIKitServiceProvider::class)
    ->serviceProvider(InstallerServiceProvider::class)
    ->serviceProvider(AuthServiceProvider::class)
    ->serviceProvider(NotificationServiceProvider::class)
    ->serviceProvider(UserServiceProvider::class)
    ->serviceProvider(AuthorizationServiceProvider::class)
    ->serviceProvider(NavbarServiceProvider::class)
    ->serviceProvider(FooterServiceProvider::class)
    ->serviceProvider(ThrottlerServiceProvider::class)
    ->serviceProvider(PaymentServiceProvider::class)
    ->serviceProvider(SteamServiceProvider::class)
    ->serviceProvider(GameServerServiceProvider::class)
    ->serviceProvider(UpdateServiceProvider::class)
    ->serviceProvider(ModulesServiceProvider::class)
    ->serviceProvider(ProfileServiceProvider::class)
    ->serviceProvider(PageServiceProvider::class)
    ->serviceProvider(\Flute\Core\Wire\Providers\WireServiceProvider::class)
    ->serviceProvider(\Flute\Core\ServiceProviders\LegalServiceProvider::class)
    // Before Sections: `/staff` must be registered ahead of the `/{slug}` page fallback.
    ->serviceProvider(\Flute\Core\ServiceProviders\ModerationServiceProvider::class)
    ->serviceProvider(\Flute\Core\Ai\AiContractsServiceProvider::class)
    ->serviceProvider(\Flute\Core\ServiceProviders\DiscussionServiceProvider::class)
    ->serviceProvider(\Flute\Core\ServiceProviders\BotsServiceProvider::class)
    // `/robots.txt`, `/sitemap.xml`, `/metrics`: one segment each, so ahead of the `/{slug}` fallback too.
    ->serviceProvider(\Flute\Core\ServiceProviders\MetricsServiceProvider::class)
    ->serviceProvider(\Flute\Core\ServiceProviders\SitemapServiceProvider::class)
    ->serviceProvider(SectionsServiceProvider::class)
    ->serviceProvider(StudioServiceProvider::class)
    ->serviceProvider(TipsServiceProvider::class)
    ->serviceProvider(SearchServiceProvider::class)
    ->serviceProvider(GlobalSearchServiceProvider::class)
    ->serviceProvider(\Flute\Core\Modules\Announcements\Providers\AnnouncementsServiceProvider::class)
    ->serviceProvider(HomeServiceProvider::class)
    ->serviceProvider(\Flute\Core\ServiceProviders\PlayersServiceProvider::class)
    ->serviceProvider(\Flute\Core\ServiceProviders\JournalServiceProvider::class)
    ->serviceProvider(AdminServiceProvider::class)
    ->serviceProvider(\Flute\Admin\UI\Shell\AdminUIShellServiceProvider::class)
    ->serviceProvider(IconServiceProvider::class)
    ->serviceProvider(\Flute\Core\ServiceProviders\QueueServiceProvider::class)
    ->serviceProvider(\Flute\Core\ServiceProviders\StorageServiceProvider::class)
    ->serviceProvider(\Flute\Core\ServiceProviders\IdempotencyServiceProvider::class)
    ->serviceProvider(\Flute\Core\ServiceProviders\PrivacyServiceProvider::class)
    ->serviceProvider(\Flute\Core\ServiceProviders\DevReloadServiceProvider::class)
    ->serviceProvider(\Flute\Core\Wire\Providers\WirePublicSurfacesServiceProvider::class)
    ->serviceProvider(\Flute\Admin\UI\Surface\AdminSurfaceServiceProvider::class)
    // AuthWireProvider is a deprecated no-op kept for FQCN compatibility; not booted.
    ->serviceProvider(\Flute\Core\Modules\Auth\Providers\AuthWireServiceProvider::class)
    ->serviceProvider(\Flute\Core\Modules\Payments\Wire\PaymentWireServiceProvider::class)
    ->serviceProvider(\Flute\Core\Debug\Providers\DebugServiceProvider::class);

$app->buildContainer();

define('FLUTE_CONTAINER_END', microtime(true));

$app->bootServiceProviders();

if (!defined('FLUTE_DEBUG')) {
    define('FLUTE_DEBUG', function_exists('is_debug') && is_debug());
}

return $app;
