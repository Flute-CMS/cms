<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Settings\SettingsSection;

final class FooterSection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'footer';
    }

    protected function section(): SettingsSection
    {
        return $this->makeSection('sl.linear.sidebar-minimalistic', 14)->navGroup(self::N . 'site');
    }

    protected function definitions(): array
    {
        $siteName = $this->siteName();

        return [
            $this
                ->defG('app.copyright')
                ->translatable()
                ->group(self::G . 'footer')
                ->label(self::L . 'copyright_text')
                ->help(self::H . 'copyright_text')
                ->placeholder($siteName !== '' ? $siteName : self::P . 'copyright_text'),
            $this
                ->defG('app.footer_description')
                ->translatable()
                ->group(self::G . 'footer')
                ->control('textarea')
                ->props(['rows' => 3])
                ->label(self::L . 'footer_description')
                ->help(self::H . 'footer_description')
                ->placeholder(self::P . 'footer_description'),
            $this
                ->defG('app.footer_additional')
                ->translatable()
                ->group(self::G . 'footer')
                ->control('richtext')
                ->label(self::L . 'footer_additional')
                ->help(self::H . 'footer_additional')
                ->placeholder(self::P . 'footer_additional'),
        ];
    }
}
