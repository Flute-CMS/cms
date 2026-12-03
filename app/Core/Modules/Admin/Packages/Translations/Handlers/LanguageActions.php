<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Handlers;

use Flute\Admin\Packages\Translations\Pages\LanguagesPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Localization\Languages;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Translation\Services\CommunityTranslationSync;

final class LanguageActions
{
    public static function add(PageContext $ctx): ActionResult
    {
        $code = (string) $ctx->input('code');
        if (!in_array($code, Languages::addable(), true)) {
            return ActionResult::make()->validationErrors(['code' => __('validator.required')]);
        }

        Languages::show($code, filter_var($ctx->input('visible'), FILTER_VALIDATE_BOOLEAN));
        // What the community has already translated arrives without waiting for the schedule.
        SWRQueue::queue('core.language-added', static fn() => app(CommunityTranslationSync::class)->run());

        return ActionResult::make()
            ->toast(__('admin-translations.languages.added', [':lang' => __('langs.' . $code)]), 'success')
            ->location((string) url(LanguagesPage::URL));
    }

    public static function toggle(PageContext $ctx): ActionResult
    {
        $code = self::code($ctx);
        if ($code === null) {
            return self::refused();
        }

        $on = !in_array($code, LocaleText::locales(), true);
        Languages::show($code, $on);

        return ActionResult::make()
            ->toast(__('admin-translations.languages.' . ( $on ? 'shown' : 'hidden' ), [
                ':lang' => __('langs.' . $code),
            ]), 'success')
            ->reload(LanguagesPage::TABLE);
    }

    public static function remove(PageContext $ctx): ActionResult
    {
        $code = self::code($ctx);
        if ($code === null) {
            return self::refused();
        }

        Languages::remove($code);

        return ActionResult::make()
            ->toast(__('admin-translations.languages.removed', [':lang' => __('langs.' . $code)]), 'success')
            ->location((string) url(LanguagesPage::URL));
    }

    /** A language on the list other than the site's default one. */
    private static function code(PageContext $ctx): ?string
    {
        $code = (string) $ctx->input('id');

        return in_array($code, Languages::editable(), true) && $code !== LocaleText::defaultLocale() ? $code : null;
    }

    private static function refused(): ActionResult
    {
        return ActionResult::make()->toast(__('admin-translations.languages.default_locked'), 'error');
    }
}
