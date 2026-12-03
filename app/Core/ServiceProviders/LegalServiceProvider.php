<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\Container;
use Flute\Core\Contracts\RequestBootableInterface;
use Flute\Core\Http\CspNonce;
use Flute\Core\Legal\Consents;
use Flute\Core\Legal\CookieConsent;
use Flute\Core\Legal\LegalController;
use Flute\Core\Legal\LegalDocuments;
use Flute\Core\Modules\Auth\Events\RegisterFormRenderingEvent;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Router\FailClosedRoutes;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Template\Template;
use Flute\Core\Template\TemplateAssets;

/**
 * Legal pages at configurable slugs + the cookie-consent runtime.
 *
 * Must boot before SectionsServiceProvider: the router has no priority and the
 * section fallback `/{slug}` would otherwise swallow `/terms`. A module or an
 * attribute route that already owns a slug wins, because it registered first.
 */
final class LegalServiceProvider extends AbstractServiceProvider implements RequestBootableInterface
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            LegalDocuments::class => \DI\autowire(),
        ]);
    }

    public function boot(Container $container): void
    {
        // The journal route is open and unsigned: without shared limiter storage it takes no rows.
        $container->get(FailClosedRoutes::class)->register('legal.cookie_consent', 'legal/cookie-consent');

        /** @var Template $template */
        $template = $container->get(Template::class);
        // @consent('analytics') … @endconsent — scripts inside run only once that category is granted.
        $template->addDirective(
            'consent',
            static fn($expression): string => "<?php \$__fluteConsent[] = {$expression}; ob_start(); ?>",
        );
        $template->addDirective(
            'endconsent',
            static fn(): string => '<?php echo \Flute\Core\Legal\CookieConsent::defer((string) ob_get_clean(), (string) array_pop($__fluteConsent), \Flute\Core\Legal\CookieConsent::enabled()); ?>',
        );

        if (!is_installed()) {
            return;
        }

        events()->addListener(RegisterFormRenderingEvent::NAME, static function (RegisterFormRenderingEvent $event) use (
            $container,
        ): void {
            $required = $container->get(Consents::class)->required();
            if ($required !== []) {
                $event->addBeforeSubmit('ui::partials.legal.consent-field', [
                    'documents' => $required,
                    'id' => 'register-legal-consent',
                ]);
            }
        });

        $router = $container->get(RouterInterface::class);
        $documents = $container->get(LegalDocuments::class);
        $router->registerAttributeRoutesFromClass(LegalController::class);

        foreach ($documents->builtIn() as $document) {
            $router
                ->get('/' . $documents->slug($document), [LegalController::class, 'show'])
                ->defaults('document', $document)
                ->name('legal.' . $document);
        }
    }

    public function bootRequest(Container $container): void
    {
        if (is_cli() || is_admin_path() || !is_installed()) {
            return;
        }

        $enabled = CookieConsent::enabled();
        $src = $container->get(TemplateAssets::class)->assetFunction('Core/Legal/Resources/js/consent.js', true);

        /** @var Template $template */
        $template = $container->get(Template::class);
        $template->prependToSection(
            'head',
            '<script src="'
            . e($src)
            . '" data-enabled="'
            . ( $enabled ? '1' : '0' )
            . '" data-log="'
            . e((string) url('/legal/cookie-consent'))
            . '" defer'
            . CspNonce::attribute()
            . '></script>',
        );

        if ($enabled) {
            $template->prependTemplateToSection('footer', 'flute::partials.cookie-consent');
        }
    }
}
