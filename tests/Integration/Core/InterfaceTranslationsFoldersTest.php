<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\Translations\Sources\InterfaceSource;
use Flute\Core\Localization\TranslatableText;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A lang folder a module loads from anywhere in its tree (not only `Resources/lang`) is on the Interface screen. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class InterfaceTranslationsFoldersTest extends IntegrationTestCase
{
    public function test_a_nested_lang_folder_is_listed(): void
    {
        $this->bootApp('/');
        $root = sys_get_temp_dir() . '/flute-nested-lang-' . getmypid();
        $dir = $root . '/app/Modules/Example/Parts/One/lang';
        foreach (['en' => 'Shop id', 'ru' => 'Номер магазина'] as $locale => $text) {
            @mkdir($dir . '/' . $locale, 0o777, true);
            file_put_contents(
                $dir . '/' . $locale . '/zznested.php',
                '<?php return ' . var_export(['fields' => ['shop' => $text]], true) . ';',
            );
        }

        try {
            translation()->loadTranslationsFromDirectory($dir);
            $source = new InterfaceSource();

            $row = null;
            foreach ($source->texts() as $text) {
                if ($text instanceof TranslatableText && $text->id === 'zznested.fields.shop') {
                    $row = $text;
                }
            }

            self::assertSame(
                app()->getLang() === 'ru' ? 'Номер магазина' : 'Shop id',
                __('zznested.fields.shop'),
                'a folder loaded after the catalogue was compiled is read for the language in use',
            );
            self::assertNotNull($row, 'the nested folder reaches the screen');
            self::assertSame('Example · zznested', $row->group);
            self::assertSame('Shop id', $row->value['en'] ?? null);
        } finally {
            exec('rm -rf ' . escapeshellarg($root));
        }
    }
}
