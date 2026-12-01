<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Core\Database\Entities\ServerGroup;
use Flute\Core\Servers\ServerGroups;

final class ServerGroupSaver
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public function save(ServerGroup $group, array $input): array
    {
        if (isset($group->id)) {
            $group = ServerGroup::findByPK($group->id) ?? $group;
        }

        $name = trim((string) ( $input['name'] ?? '' ));
        if ($name === '') {
            return ['name' => __('validator.required')];
        }

        // The slug is an identifier: derived once, kept on rename.
        $slug = trim((string) ( $input['slug'] ?? '' ));
        $slug = $slug !== '' ? $this->slugify($slug) : ( isset($group->id) ? $group->slug : $this->slugify($name) );
        $slug = $this->uniqueSlug($slug, $group->id ?? null);

        $group->name = $name;
        $group->slug = $slug;
        $color = trim((string) ( $input['color'] ?? '' ));
        $group->color = $color === '' ? null : $color;
        $description = trim((string) ( $input['description'] ?? '' ));
        $group->description = $description === '' ? null : $description;

        if (!isset($group->id)) {
            $group->position = rep(ServerGroup::class)->select()->count();
        }

        $group->saveOrFail();

        // Membership only when the form carries it; an emptied picker posts just the sentinel.
        if (array_key_exists('servers', $input) || array_key_exists('servers__present', $input)) {
            $ids = array_filter(
                array_map('intval', (array) ( $input['servers'] ?? [] )),
                static fn(int $id): bool => $id > 0,
            );
            app(ServerGroups::class)->sync($group->id, array_values($ids));
        }

        return [];
    }

    private function slugify(string $value): string
    {
        $slug = strtolower(trim($value));
        $slug = preg_replace('/[^a-z0-9]+/u', '-', $slug) ?? '';
        $slug = trim($slug, '-');

        return $slug === '' ? 'group' : $slug;
    }

    private function uniqueSlug(string $slug, ?int $ignoreId): string
    {
        $base = $slug;
        $i = 1;
        while (true) {
            $existing = ServerGroup::findOne(['slug' => $slug]);
            if ($existing === null || $ignoreId !== null && $existing->id === $ignoreId) {
                return $slug;
            }
            $slug = $base . '-' . ++$i;
        }
    }
}
