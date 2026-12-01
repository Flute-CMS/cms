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

final class CommunityLayerTest extends FluteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/flute-layer-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/cache', 0o777, true);
        file_put_contents($this->dir . '/def.php', "<?php return ['search' => 'Search'];");
    }

    protected function tearDown(): void
    {
        $this->remove($this->dir);
        parent::tearDown();
    }

    public function test_admin_beats_community_and_community_beats_file(): void
    {
        $community = new CommunityTranslations($this->dir . '/community');
        $community->write(['en' => ['def.search' => 'Community']]);
        $admin = new InterfaceOverrides($this->dir . '/overrides.json');
        $admin->put(['en' => ['def.search' => 'Admin']]);

        $service = $this->service($community, $admin);
        $service->overrideWith(static fn(): array => []);

        self::assertSame('Admin', $service->trans('def.search'));

        $service = $this->service($community, new InterfaceOverrides($this->dir . '/empty.json'));
        $service->overrideWith(static fn(): array => []);

        self::assertSame('Community', $service->trans('def.search'));
    }

    public function test_the_module_slot_beats_both(): void
    {
        $community = new CommunityTranslations($this->dir . '/community');
        $community->write(['en' => ['def.search' => 'Community']]);
        $admin = new InterfaceOverrides($this->dir . '/overrides.json');
        $admin->put(['en' => ['def.search' => 'Admin']]);

        $service = $this->service($community, $admin);
        $service->overrideWith(static fn(): array => ['def.search' => 'Module']);

        self::assertSame('Module', $service->trans('def.search'));
    }

    private function service(CommunityTranslations $community, InterfaceOverrides $interface): TranslationService
    {
        $service = ( new \ReflectionClass(TranslationService::class) )->newInstanceWithoutConstructor();
        $file = (string) realpath($this->dir . '/def.php');
        $set = static fn(string $name, mixed $value) => ( new \ReflectionProperty(
            TranslationService::class,
            $name,
        ) )->setValue($service, $value);

        $set('translator', $this->translator());
        $set('fs', new TranslationFilesystem());
        $set('domainFileIndex', ['en' => ['def' => $file]]);
        $set('loadedFiles', [$file => true]);
        $set('community', $community);
        $set('interface', $interface);

        return $service;
    }

    private function translator(): OverridableTranslator
    {
        $translator = new OverridableTranslator('en', $this->dir . '/cache');
        $translator->addLoader('file', new PhpFileLoader());
        $translator->addResource('file', $this->dir . '/def.php', 'en', 'def');

        return $translator;
    }

    private function remove(string $path): void
    {
        if (is_dir($path)) {
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $this->remove($path . '/' . $entry);
            }
            @rmdir($path);
        } elseif (is_file($path)) {
            @unlink($path);
        }
    }
}
