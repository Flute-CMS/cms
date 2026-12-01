<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Api;

use Cycle\ActiveRecord\ActiveRecord;

/**
 * Extends ActiveRecord only for the type contract: no ORM call is made, so no database is needed.
 */
final class ApiContractRowDouble extends ActiveRecord
{
    public int $id = 0;

    public string $name = '';

    public string $secret = '';

    public string $hidden_note = '';
}
