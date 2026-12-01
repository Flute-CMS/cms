<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Http\Fixtures;

use Flute\Core\Http\FormRequest;

final class StoreItemFormRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required',
            'price' => 'required',
            'count' => 'required',
            'active' => 'required',
            'tags' => 'required',
            'meta.color' => 'required',
        ];
    }

    public function messages(): array
    {
        return ['required' => ':attribute is required'];
    }
}
