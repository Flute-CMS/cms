<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Http\Fixtures;

use Flute\Core\Http\FormRequest;

final class ForbiddenFormRequest extends FormRequest
{
    public function rules(): array
    {
        return ['name' => 'required'];
    }

    public function authorize(): bool
    {
        return false;
    }
}
