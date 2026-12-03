<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Support;

use Flute\Core\Database\Entities\User;

final class BroadcastVariables
{
    public const NAMES = ['name', 'login', 'balance', 'site_name', 'site_url'];

    public static function used(string ...$texts): bool
    {
        foreach ($texts as $text) {
            if (preg_match('/\{(' . implode('|', self::NAMES) . ')\}/', $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{name: string, label: string}> chips for the editor fields */
    public static function chips(): array
    {
        return array_map(static fn(string $name): array => [
            'name' => $name,
            'label' => (string) __('admin-notifications.wizard.variables.' . $name),
        ], self::NAMES);
    }

    /** @return array<string, string> */
    public static function of(User $user): array
    {
        return [
            'name' => (string) $user->name,
            'login' => (string) ( $user->login ?? '' ),
            'balance' =>
                rtrim(rtrim(number_format((float) $user->balance, 2, '.', ' '), '0'), '.')
                    . ' '
                    . (string) config('lk.currency_view', ''),
            'site_name' => (string) transConfig('app.name', $user->locale ?? null),
            'site_url' => rtrim((string) url('/'), '/'),
        ];
    }

    /**
     * @param array<string, string> $values
     * @param bool $markdown the text is Markdown (the bell): a value is inserted as literal text, never as markup
     */
    public static function fill(string $text, array $values, bool $markdown = false): string
    {
        return (string) preg_replace_callback(
            '/\{(' . implode('|', self::NAMES) . ')\}/',
            static fn(array $m): string => $markdown
                ? (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!>|~])/', '\\\\$1', $values[$m[1]] ?? '')
                : $values[$m[1]] ?? '',
            $text,
        );
    }
}
