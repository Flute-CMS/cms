<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Core\Http\FormRequest;

final class IntegrationForbiddenFormRequest extends FormRequest
{
    public function rules(): array
    {
        return ['title' => 'required'];
    }

    public function authorize(): bool
    {
        return false;
    }
}
