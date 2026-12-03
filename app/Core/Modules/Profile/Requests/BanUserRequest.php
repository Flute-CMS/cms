<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Requests;

use Flute\Core\Http\FormRequest;

/**
 * Input rules for the admin "ban user" action; permission, target and self-ban gates stay in the controller.
 */
final class BanUserRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max-str-len:500'],
            'blocked_until' => ['nullable', 'date'],
        ];
    }
}
