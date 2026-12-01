<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Translation;

use Flute\Core\Localization\CommunityTranslations;
use Flute\Core\Localization\InterfaceOverrides;
use Flute\Core\Modules\Translation\Services\OverridableTranslator;
use Flute\Core\Modules\Translation\Services\TranslationFilesystem;
use Flute\Core\Modules\Translation\Services\TranslationService;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Translation\Loader\PhpFileLoader;

final class OverridableTranslatorTest extends FluteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/flute-overrides-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/cache', 0o777, true);
        file_put_contents(
            $this->dir . '/def.php',
            "<?php return ['search' => 'Search', 'hello' => 'Hello, :name', 'members' => 'members: :count', 'facts' => ':total total, :count count', 'items' => '{0} none|{1} one item|]1,Inf[ :count items', 'pct' => '%count% done'];",
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/{,cache/}*', GLOB_BRACE) ?: [] as $file) {
            is_file($file) && unlink($file);
        }
        @rmdir($this->dir . '/cache');
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function test_override_wins_over_the_file_and_reset_restores_it(): void
    {
        $overrides = ['def.search' => 'Find'];
        $translator = $this->translator(static function () use (&$overrides): array {
            return $overrides;
        });

        self::assertSame('Find', $translator->trans('search', [], 'def', 'en'));
        self::assertSame('Search', $translator->original('def', 'search', 'en'));

        $overrides = [];
        $translator->addResource('file', $this->dir . '/def.php', 'en', 'def');

        self::assertSame('Search', $translator->trans('search', [], 'def', 'en'));
    }

    public function test_compiled_file_that_returns_no_catalogue_is_read_from_the_sources(): void
    {
        $this->translator(null)->trans('search', [], 'def', 'en');
        foreach (glob($this->dir . '/cache/*.php') ?: [] as $file) {
            file_put_contents($file, '<?php return false;');
        }

        self::assertSame('Search', $this->translator(null)->trans('search', [], 'def', 'en'));
    }

    public function test_compiled_catalogue_never_serves_an_old_override(): void
    {
        self::assertSame('Find', $this->translator(static fn(): array => ['def.search' => 'Find'])->trans(
            'search',
            [],
            'def',
            'en',
        ));
        self::assertNotEmpty(glob($this->dir . '/cache/catalogue.en.*.php'));

        self::assertSame('Seek', $this->translator(static fn(): array => ['def.search' => 'Seek'])->trans(
            'search',
            [],
            'def',
            'en',
        ));
        self::assertSame('Search', $this->translator(null)->trans('search', [], 'def', 'en'));
        self::assertCount(1, glob($this->dir . '/cache/catalogue.en.*.php') ?: []);
    }

    public function test_overrides_only_apply_to_their_locale(): void
    {
        $translator = $this->translator(static fn(string $locale): array => (
            $locale === 'ru' ? ['def.search' => 'Найти'] : []
        ));

        self::assertSame('Search', $translator->trans('search', [], 'def', 'en'));
    }

    public function test_a_later_source_reaches_catalogues_loaded_before_it(): void
    {
        $translator = $this->translator(static fn(): array => ['def.search' => 'Find']);
        self::assertSame('Find', $translator->trans('search', [], 'def', 'en'));

        $translator->overrideWith(static fn(): array => ['def.search' => 'Seek', 'def.hello' => 'Hi, :name']);

        self::assertSame('Seek', $translator->trans('search', [], 'def', 'en'));
        self::assertSame('Hi, Ann', $translator->trans('hello', [':name' => 'Ann'], 'def', 'en'));
        self::assertSame('Search', $translator->original('def', 'search', 'en'));
    }

    public function test_admin_interface_edits_sit_under_a_module_layer(): void
    {
        $file = $this->dir . '/overrides.json';
        file_put_contents($file, '{"en": {"def.search": "Admin find", "def.pct": "%count% ready"}}');
        $service = $this->service(static fn(): array => []);
        ( new \ReflectionProperty(TranslationService::class, 'interface') )->setValue(
            $service,
            new InterfaceOverrides($file),
        );

        $service->overrideWith(static fn(): array => ['def.search' => 'Studio find']);

        self::assertSame('Studio find', $service->trans('def.search'));
        self::assertSame('7 ready', $service->trans('def.pct', ['count' => 7]));
        self::assertSame('%count% done', $service->original('def.pct', 'en'));

        $service->overrideWith(null);
        self::assertSame('Admin find', $service->trans('def.search'));
    }

    public function test_service_reports_rendered_keys_with_the_raw_template(): void
    {
        $service = $this->service(static fn(): array => ['def.hello' => 'Hi, :name']);
        $seen = [];
        $service->observeWith(static function (string $key, string $value, ?string $template) use (&$seen): void {
            $seen[] = [$key, $value, $template];
        });

        self::assertSame('Hi, Ann', $service->trans('def.hello', ['name' => 'Ann']));
        self::assertSame('Search', $service->trans('def.search'));
        self::assertSame('def.missing', $service->trans('def.missing'));
        self::assertSame(
            [
                ['def.hello',  'Hi, Ann', 'Hi, :name'],
                ['def.search', 'Search',  null],
            ],
            $seen,
        );
        self::assertSame('Hello, :name', $service->original('def.hello', 'en'));
    }

    public function test_count_param_does_not_strip_a_leading_word_colon(): void
    {
        $service = $this->service(static fn(): array => []);

        self::assertSame('members: 3', $service->trans('def.members', ['count' => 3]));
        self::assertSame('7 done', $service->trans('def.pct', ['count' => 7]));
    }

    public function test_plural_forms_still_pluralise_on_count(): void
    {
        $service = $this->service(static fn(): array => []);

        self::assertSame('none', $service->trans('def.items', ['count' => 0]));
        self::assertSame('one item', $service->trans('def.items', ['count' => 1]));
        self::assertSame('5 items', $service->trans('def.items', ['count' => 5]));
    }

    public function test_only_placeholders_are_replaced_never_bare_words(): void
    {
        $service = $this->service(static fn(): array => []);

        self::assertSame('2 total, 9 count', $service->trans('def.facts', ['total' => 2, 'count' => 9]));
        self::assertSame(
            ['{x}' => 1, ':a' => 2, '%b%' => 3, ':c' => 4, '%c%' => 4],
            TranslationService::placeholders([
                '{x}' => 1,
                ':a' => 2,
                '%b%' => 3,
                'c' => 4,
            ]),
        );
    }

    public function test_a_file_registered_after_the_catalogue_was_compiled_is_read_from_the_file(): void
    {
        $this->translator(null)->trans('search', [], 'def', 'en');
        file_put_contents($this->dir . '/late.php', "<?php return ['label' => 'Late text'];");

        $next = $this->translator(static fn(): array => ['late.label' => 'Owner text']);
        $next->addResource('file', $this->dir . '/late.php', 'en', 'late');
        self::assertSame('label', $this->translator(null)->trans('label', [], 'late', 'en'));

        $plain = $this->translator(null);
        $plain->fill($this->dir . '/late.php', 'late', 'en');
        self::assertSame('Late text', $plain->trans('label', [], 'late', 'en'));

        $next->fill($this->dir . '/late.php', 'late', 'en');
        self::assertSame('Owner text', $next->trans('label', [], 'late', 'en'));
    }

    private function translator(?\Closure $overrides): OverridableTranslator
    {
        $translator = new OverridableTranslator('en', $this->dir . '/cache');
        $translator->addLoader('file', new PhpFileLoader());
        $translator->addResource('file', $this->dir . '/def.php', 'en', 'def');
        $translator->overrideWith($overrides);

        return $translator;
    }

    /** The service without its request-bound constructor, wired to the fixture domain. */
    private function service(\Closure $overrides): TranslationService
    {
        $service = ( new \ReflectionClass(TranslationService::class) )->newInstanceWithoutConstructor();
        $file = (string) realpath($this->dir . '/def.php');
        $set = static fn(string $name, mixed $value) => ( new \ReflectionProperty(
            TranslationService::class,
            $name,
        ) )->setValue($service, $value);

        $set('translator', $this->translator($overrides));
        $set('fs', new TranslationFilesystem());
        $set('domainFileIndex', ['en' => ['def' => $file]]);
        $set('loadedFiles', [$file => true]);
        $set('community', new CommunityTranslations($this->dir . '/community'));

        return $service;
    }
}
