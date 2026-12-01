<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Api;

use Cycle\ActiveRecord\ActiveRecord;
use DateTimeImmutable;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Tests\Support\FluteTestCase;

final class EntityHydrateTest extends FluteTestCase
{
    public function test_a_date_string_and_null_reach_typed_properties_and_a_bad_date_is_a_validation_error(): void
    {
        $row = new class extends ActiveRecord {
            public ?DateTimeImmutable $expires_at = null;

            public ?string $note = 'kept';
        };
        $resource = new class extends AbstractEntityResource {
            public function entity(): string
            {
                return ActiveRecord::class;
            }

            public function name(): string
            {
                return 'things';
            }

            public function title(): string
            {
                return 'Things';
            }

            public function fields(): array
            {
                return [FieldSpec::string('expires_at')->writable(), FieldSpec::string('note')->writable()];
            }
        };

        $resource->hydrate($row, ['expires_at' => '2030-01-02 03:04:05', 'note' => null]);
        self::assertSame('2030-01-02', $row->expires_at?->format('Y-m-d'));
        self::assertNull($row->note);

        $resource->hydrate($row, ['expires_at' => '']);
        self::assertNull($row->expires_at);

        $this->expectException(ApiException::class);
        $resource->hydrate($row, ['expires_at' => 'not a date']);
    }
}
