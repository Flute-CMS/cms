<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\Sitemap\RobotsLines;

final class SeoSection extends SectionProvider
{
    /**
     * Why the posted robots.txt lines cannot be saved, by input name.
     *
     * @param array<string, mixed> $posted
     * @return array<string, string>
     */
    public static function refusal(array $posted): array
    {
        if (!array_key_exists('robots_extra', $posted)) {
            return [];
        }

        $text = is_string($posted['robots_extra']) ? $posted['robots_extra'] : '';
        if (mb_strlen($text) > RobotsLines::MAX_LENGTH) {
            return ['robots_extra' => (string) __('admin-main-settings.messages.robots_extra_long', [
                ':max' => RobotsLines::MAX_LENGTH,
            ])];
        }

        $line = RobotsLines::refusedLine($text);

        return (
            $line === null
                ? []
                : ['robots_extra' => (string) __('admin-main-settings.messages.robots_extra_line', [
                    ':line' => mb_strimwidth($line, 0, 60, '…'),
                ])]
        );
    }

    protected function sectionId(): string
    {
        return 'seo';
    }

    protected function section(): SettingsSection
    {
        return $this
            ->makeSection('sl.linear.magnifer', 12)
            ->navGroup(self::N . 'site')
            ->docs(self::G . 'seo', 'site/settings#branding');
    }

    protected function definitions(): array
    {
        return [
            $this
                ->defG('app.description')
                ->translatable()
                ->group(self::G . 'seo')
                ->control('textarea')
                ->props(['rows' => 3])
                ->label(self::L . 'description')
                ->placeholder(self::P . 'description')
                ->help(self::H . 'description'),
            $this
                ->defG('app.keywords')
                ->translatable()
                ->group(self::G . 'seo')
                ->props(['ai' => false])
                ->label(self::L . 'keywords')
                ->placeholder(self::P . 'keywords')
                ->help(self::H . 'keywords'),
            $this
                ->defG('app.robots')
                ->group(self::G . 'seo')
                ->control('select')
                ->options([
                    'index, follow' => __('admin-main-settings.options.robots.index_follow'),
                    'index, nofollow' => __('admin-main-settings.options.robots.index_nofollow'),
                    'noindex, nofollow' => __('admin-main-settings.options.robots.noindex_nofollow'),
                    'noindex, follow' => __('admin-main-settings.options.robots.noindex_follow'),
                ])
                ->label(self::L . 'robots')
                ->help(self::H . 'robots')
                ->required()
                ->default('index, follow'),
            $this
                ->defG('app.title_template')
                ->input('title_template')
                ->group(self::G . 'seo')
                ->label(self::L . 'title_template')
                ->placeholder(self::P . 'title_template')
                ->help(self::H . 'title_template')
                ->default(':title — :site'),
            $this
                ->defG('app.og_image')
                ->input('og_image')
                ->group(self::G . 'seo')
                ->control('media')
                ->label(self::L . 'og_image')
                ->help(self::H . 'og_image'),
            $this
                ->defG('sitemap.robots_extra')
                ->input('robots_extra')
                ->group(self::G . 'seo')
                ->advanced()
                ->control('textarea')
                ->props(['rows' => 4, 'ai' => false])
                ->label(self::L . 'robots_extra')
                ->placeholder(self::P . 'robots_extra')
                ->help(self::H . 'robots_extra')
                ->default(''),
            $this
                ->defG('sitemap.exclude_paths')
                ->input('sitemap_exclude')
                ->group(self::G . 'seo')
                ->advanced()
                ->control('list')
                ->props(['maxItems' => 100])
                ->label(self::L . 'sitemap_exclude')
                ->placeholder(self::P . 'sitemap_exclude')
                ->help(self::H . 'sitemap_exclude')
                ->default([]),
        ];
    }
}
