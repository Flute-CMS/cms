<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use Flute\Admin\Packages\MainSettings\Handlers\SaveSectionAction;
use Flute\Admin\Packages\NotificationTemplates\Pages\EmailLayoutPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Settings\SettingsPersister;
use Throwable;

/** Persists mail.layout.*. Colors are checked here because they land in inline style attributes. */
final class SaveEmailLayoutAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $definitions = EmailLayoutPage::registry()->definitionsFor(EmailLayoutPage::SECTION);
        [$posted, $errors] = SaveSectionAction::typedNumbers($definitions, $ctx->all());

        foreach (['accent', 'background', 'surface', 'text'] as $color) {
            $value = $posted[$color] ?? '';
            if (!is_string($value) || !preg_match('/^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/i', $value)) {
                $errors[$color] = __('admin-emails.layout.invalid_color');
            }
        }

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        try {
            ( new SettingsPersister() )->persist($definitions, $posted);
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->toast(__('def.action_failed'), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-emails.layout.saved'), 'success')
            ->markClean('settings-' . EmailLayoutPage::SECTION . '-form');
    }
}
