<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Requests;

use Flute\Core\Http\FormRequest;

/**
 * Input rules for the admin "add balance" action; permission and target gates stay in the controller.
 */
final class AddBalanceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01'],
        ];
    }
}
