<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Downloads\PrivateFiles;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

/** A file to download (a config, a client, a map pack): name and size, one button, a signed link; members only if asked. */
final class DownloadSection extends Section
{
    public static function key(): string
    {
        return 'download';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta(
            label: 'sections.catalog.download.label',
            icon: 'sl.linear.download-minimalistic',
            category: 'content',
            dataPolicy: new DataPolicy(ttl: 600, cacheEmpty: false, failSoft: true),
        );
    }

    public static function starter(): array
    {
        return [
            'title' => self::starterText('download.title'),
            'subtitle' => self::starterText('download.subtitle'),
            'button' => self::starterText('download.button'),
        ];
    }

    public static function fields(): array
    {
        return [
            Field::text('title')->max(80)->default('Download'),
            Field::textarea('subtitle')->max(300),
            Field::file('file')->label('sections.catalog.download.file'),
            Field::text('button')->max(40)->label('sections.catalog.download.button'),
            Field::select('audience')
                ->options([
                    'all' => 'sections.catalog.download.audience_all',
                    'users' => 'sections.catalog.download.audience_users',
                ])
                ->default('all')
                ->label('sections.catalog.download.audience'),
        ];
    }

    public static function view(): string
    {
        return 'sections::sections.download';
    }

    public function data(array $settings, SectionContext $ctx): array
    {
        $files = app(PrivateFiles::class);
        $id = (string) ( $settings['file'] ?? '' );
        $meta = $files->meta($id);
        if ($meta === null) {
            return [];
        }

        return [
            'name' => $meta['name'],
            'size' => $meta['size'],
            'link' => $files->link($id, ( $settings['audience'] ?? 'all' ) === 'users'),
        ];
    }
}
