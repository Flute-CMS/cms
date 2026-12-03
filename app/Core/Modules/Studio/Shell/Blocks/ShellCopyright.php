<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Legal\LegalDocuments;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideRenderer;
use Flute\Core\Modules\Studio\Shell\ShellBlock;

/** Copyright line, legal links and the admin's extra footer text. */
final class ShellCopyright extends ShellBlock
{
    protected static function name(): string
    {
        return 'copyright';
    }

    protected static function icon(): string
    {
        return 'sl.linear.copyright';
    }

    protected static function region(): string
    {
        return 'end';
    }

    /** `holder` empty = the site's copyright setting. */
    protected static function settings(): array
    {
        return [Field::text('holder')->max(80)->label('studio-shell.fields.holder')];
    }

    public static function holder(array $settings): string
    {
        $own = trim((string) ( $settings['holder'] ?? '' ));

        return $own !== '' ? $own : ( trim((string) transConfig('app.copyright')) ?: (string) transConfig('app.name') );
    }

    /**
     * The theme's component reads the site setting, so a block with its own holder paints its default template,
     * which `ShellParity` keeps equal to the theme's markup.
     */
    public static function painted(array $settings): ?string
    {
        if (trim((string) ( $settings['holder'] ?? '' )) === '') {
            return null;
        }

        return BlockOverrideRenderer::paint(
            (string) self::template(),
            self::templateModel($settings, [], 'default'),
            self::parts($settings, [], []),
            self::contract(),
        );
    }

    public static function about(string $slot = ''): ?array
    {
        $text = trim(html_entity_decode(
            strip_tags((string) transConfig('app.footer_additional')),
            ENT_QUOTES | ENT_HTML5,
        ));

        return self::kept(
            'studio-shell.about.copyright',
            [mb_strimwidth($text, 0, 140, '…')],
            '/admin/structure/footer',
            'admin.system',
            'studio-shell.about.edit_footer',
        );
    }

    public static function model(array $settings, array $data): array
    {
        $docs = app(LegalDocuments::class);
        $legal = [];

        foreach (['terms', 'privacy', 'offer', 'rules'] as $doc) {
            if ($doc === 'offer' && !config('lk.oferta_view')) {
                continue;
            }

            $legal[] = ['url' => (string) $docs->url($doc), 'title' => __('legal.titles.' . $doc)];
        }

        return [
            'year' => date('Y'),
            'holder' => self::holder($settings),
            'powered' => config('app.flute_copyright') ? '1' : '',
            'version' => (string) app()::VERSION,
            'powered_mark' => (string) asset('assets/img/flute_logo.svg'),
            'legal_label' => __('legal.nav_label'),
            'legal' => $legal,
        ];
    }

    /** Footer text from settings is the admin's markdown, rendered by the server. */
    public static function parts(array $settings, array $data, array $children): array
    {
        $text = (string) transConfig('app.footer_additional');

        return [
            'additional' => trim(strip_tags($text, '<img>')) === ''
                ? ''
                : '<div class="footer__additional">' . markdown()->parse($text) . '</div>',
        ];
    }
}
