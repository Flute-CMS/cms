<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Core\Http\FormRequest;

final class IntegrationStoreFormRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title' => 'required',
            'views' => 'required',
        ];
    }

    public function messages(): array
    {
        return ['required' => ':attribute is required'];
    }
}
