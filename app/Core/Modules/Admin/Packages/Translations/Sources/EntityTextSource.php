<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Sources;

use Cycle\ActiveRecord\ActiveRecord;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Localization\Contracts\TranslatableSource;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Localization\TranslatableText;
use InvalidArgumentException;

/**
 * Translatable columns of one entity. Text ids are `<pk>.<field>`; a write
 * re-checks the record gate the entity's own edit form uses.
 */
abstract class EntityTextSource implements TranslatableSource
{
    /** @return class-string<ActiveRecord&object{id: int}> */
    abstract protected function entity(): string;

    /**
     * Field => [label key, format, optional]. An optional field may be emptied
     * and is not listed while it has no text at all.
     *
     * @return array<string, array{0: string, 1?: string, 2?: bool}>
     */
    abstract protected function fields(): array;

    abstract protected function url(ActiveRecord $record): string;

    /** Record ability checked on write, with {@see permission()} as the fallback. */
    abstract protected function ability(): string;

    protected function surface(): ?string
    {
        return null;
    }

    /** @return iterable<ActiveRecord&object{id: int}> */
    protected function records(): iterable
    {
        return $this->entity()::query()->fetchAll();
    }

    protected function name(ActiveRecord $record): string
    {
        $first = (string) array_key_first($this->fields());

        return mb_strimwidth(strip_tags(transValue($record->{$first} ?? '')), 0, 60, '…');
    }

    protected function persist(ActiveRecord $record, string $field): void
    {
        $record->save();
    }

    public function texts(): iterable
    {
        foreach ($this->records() as $record) {
            $id = $record->id ?? null;
            if (!is_scalar($id)) {
                continue;
            }

            foreach ($this->fields() as $field => $meta) {
                $value = $record->{$field} ?? null;

                if (( $meta[2] ?? false ) && LocaleText::toMap($value) === []) {
                    continue;
                }

                yield new TranslatableText(
                    (string) $id . '.' . $field,
                    $this->name($record),
                    $value,
                    $meta[1] ?? 'text',
                    $this->url($record),
                    detail: __($meta[0]),
                    surface: $this->surface(),
                    record: (string) $id,
                );
            }
        }
    }

    public function write(string $id, array $map): void
    {
        [$pk, $field] = array_pad(explode('.', $id, 2), 2, '');
        $meta = $this->fields()[$field] ?? null;

        if ($meta === null || !ctype_digit($pk)) {
            throw new InvalidArgumentException('Unknown text ' . $id);
        }

        $record = $this->entity()::findByPK((int) $pk);
        if ($record === null) {
            throw new InvalidArgumentException('Unknown text ' . $id);
        }

        /** @var AdminAuthorization $gate */
        $gate = app(AdminAuthorization::class);
        $gate->authorizeRecord($record, $this->ability(), $this->permission());

        $encoded = LocaleText::encode($map);
        if ($encoded === '' && !( $meta[2] ?? false )) {
            return;
        }

        $record->{$field} = $encoded === '' ? null : $encoded;
        $this->persist($record, $field);
    }
}
