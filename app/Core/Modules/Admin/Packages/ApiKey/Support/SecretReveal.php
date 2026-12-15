<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Support;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Schema\Component;

/**
 * One-time secret card (API key, OAuth secret, webhook signing key): the plaintext travels in the action response only.
 * The card is printed inside its own slot, so a second reveal on the same page still finds it.
 */
final class SecretReveal
{
    private const SLOT = 'data-secret-reveal';

    public static function slot(string $id): Component
    {
        return Component::make('raw', $id)->props([
            'html' => '<div class="ak-reveal-slot" ' . self::SLOT . '></div>',
        ]);
    }

    public static function into(ActionResult $result, string $title, string $text, string $secret): ActionResult
    {
        $html = view('admin-api::reveal', ['title' => $title, 'text' => $text, 'secret' => $secret])->render();

        return $result->replace('[' . self::SLOT . ']', $html);
    }
}
