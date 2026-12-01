<?php

declare(strict_types = 1);

namespace Flute\Core\Bots;

use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Contracts\Featured;
use Flute\Core\Bots\Contracts\PlatformCommand;
use Flute\Core\Bots\Contracts\StaffCommand;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\Entities\User;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Players\Actor;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Surfaces\Values\Field;
use Throwable;

/**
 * The commands every connected bot offers, and the one place a call is checked
 * and run: a platform only turns its update into a {@see BotRequest} and draws
 * the {@see BotReply}.
 */
final class BotCommands
{
    private const NAME = '/\A[a-z0-9_]{1,32}\z/';

    /** Platform command lists cap at 100 entries. */
    private const MAX = 90;

    public const HELP = 'help';

    /** `start` is Telegram's own; `cancel` drops a form. */
    public const RESERVED = ['start', 'cancel'];

    public const PLATFORMS = [BotRequest::TELEGRAM, BotRequest::DISCORD];

    public const GREETING_PUBLIC = 3;

    public const GREETING_STAFF = 1;

    private const UNORDERED = 1_000_000;

    /** @var ?array<string, BotCommand> */
    private ?array $commands = null;

    /** @param ?array<string, mixed> $settings `config('bots')` when null */
    public function __construct(
        private readonly SurfaceRegistry $registry,
        private readonly ?array $settings = null,
    ) {
    }

    /** @return array<string, BotCommand> by name, in registration order */
    public function all(): array
    {
        if ($this->commands !== null) {
            return $this->commands;
        }

        $this->commands = [];
        foreach ($this->registry->providersAs(SurfaceKeys::BOT_COMMAND, BotCommand::class) as $command) {
            try {
                $name = $command->name();
                if (
                    preg_match(self::NAME, $name) !== 1
                    || isset($this->commands[$name])
                    || count($this->commands) >= self::MAX
                ) {
                    logs()->warning('Bot command skipped: bad or taken name', ['command' => $command::class]);

                    continue;
                }
                $this->commands[$name] = $command;
            } catch (Throwable $e) {
                logs()->warning('Bot command failed to register: ' . $e->getMessage(), ['command' => $command::class]);
            }
        }

        return $this->commands;
    }

    public function find(string $key, string $platform = ''): ?BotCommand
    {
        $key = strtolower($key);
        $command = $this->all()[$key] ?? null;

        return $command !== null && $this->enabled($key) && $this->serves($key, $platform) ? $command : null;
    }

    public function keyOf(string $typed, string $platform): ?string
    {
        $key = array_search(strtolower($typed), $this->names(), true);

        return is_string($key) && $this->find($key, $platform) !== null ? $key : null;
    }

    public function enabled(string $key): bool
    {
        return $key === self::HELP || ( $this->overrides($key)['enabled'] ?? true ) !== false;
    }

    /** @return list<string> */
    public function platformsOf(string $key): array
    {
        $own = $this->ownPlatforms($key);
        $chosen = $this->overrides($key)['platforms'] ?? null;
        $picked = is_array($chosen) && $key !== self::HELP ? array_values(array_intersect($own, $chosen)) : [];

        return $picked !== [] ? $picked : $own;
    }

    /** @return list<string> where the command itself can work */
    public function ownPlatforms(string $key): array
    {
        $command = $this->all()[$key] ?? null;
        if (!$command instanceof PlatformCommand) {
            return self::PLATFORMS;
        }

        try {
            $own = array_values(array_intersect(self::PLATFORMS, $command->platforms()));
        } catch (Throwable) {
            $own = [];
        }

        return $own !== [] ? $own : self::PLATFORMS;
    }

    private function serves(string $key, string $platform): bool
    {
        return $platform === '' || in_array($platform, $this->platformsOf($key), true);
    }

    public function nameOf(string $key): string
    {
        return $this->names()[$key] ?? $key;
    }

    public function describe(string $key): string
    {
        $custom = $this->overrides($key)['description'] ?? null;
        $text = is_array($custom) && $custom !== [] ? LocaleText::pick($custom) : '';
        if ($text === '') {
            $command = $this->all()[$key] ?? null;
            $text = $command !== null ? __($command->description()) : '';
        }

        return mb_substr($text, 0, 100);
    }

    public function featured(string $key): bool
    {
        $chosen = $this->overrides($key)['featured'] ?? null;

        return is_bool($chosen) ? $chosen : ( $this->all()[$key] ?? null ) instanceof Featured;
    }

    /** @return ?string `format`, `reserved` or `taken`; null = allowed */
    public function refusesName(string $key, string $name): ?string
    {
        return match (true) {
            preg_match(self::NAME, $name) !== 1 => 'format',
            in_array($name, self::RESERVED, true) => 'reserved',
            in_array($name, array_diff_key($this->names(), [$key => true]), true),
            $name !== $key && isset($this->all()[$name]),
                => 'taken',
            default => null,
        };
    }

    /** @return array<string, mixed> what the admin changed of a command; [] = as it ships */
    public function overrides(string $key): array
    {
        $all = $this->stored()['commands'] ?? [];
        $one = is_array($all) ? $all[$key] ?? [] : [];

        return is_array($one) ? $one : [];
    }

    /** @return list<string> keys in the order the admin set for the greeting */
    public function greeting(): array
    {
        $order = $this->stored()['greeting'] ?? [];

        return is_array($order) ? array_values(array_filter($order, is_string(...))) : [];
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        return $this->settings ?? (array) config('bots', []);
    }

    /** @return array<string, string> key => shown name */
    private function names(): array
    {
        $names = [];
        foreach (array_keys($this->all()) as $key) {
            $custom = $this->overrides($key)['name'] ?? '';
            $names[$key] = is_string($custom)
            && preg_match(self::NAME, $custom) === 1
            && !in_array($custom, self::RESERVED, true)
                ? $custom
                : $key;
        }

        do {
            $counts = array_count_values($names);
            $clash = false;
            foreach ($names as $key => $name) {
                if ($name !== $key && $counts[$name] > 1) {
                    $names[$key] = $key;
                    $clash = true;
                }
            }
        } while ($clash);

        return $names;
    }

    /**
     * `staff` ones are not advertised to everyone but still work when typed.
     *
     * @return list<array{key: string, name: string, description: string, options: list<Field>, private: bool, staff: bool}>
     */
    public function listed(string $platform = ''): array
    {
        $out = [];
        foreach ($this->all() as $name => $command) {
            if ($this->find($name, $platform) === null) {
                continue;
            }

            try {
                $out[] = [
                    'key' => $name,
                    'name' => $this->nameOf($name),
                    'description' => $this->describe($name),
                    'options' => array_values(array_filter(
                        $command->options(),
                        static fn(mixed $field): bool => $field instanceof Field,
                    )),
                    'private' => $command->permission() !== null || $command->needsAccount(),
                    'staff' => self::forStaff($command),
                ];
            } catch (Throwable $e) {
                logs()->warning('Bot command is not listed: ' . $name, ['exception' => $e]);
            }
        }

        return $out;
    }

    public static function forStaff(BotCommand $command): bool
    {
        return $command->permission() !== null || $command instanceof StaffCommand;
    }

    public static function allows(BotCommand $command, ?User $user): bool
    {
        $permission = $command->permission();
        if ($user === null) {
            return $permission === null && !$command->needsAccount() && !$command instanceof StaffCommand;
        }

        return (
            ( $permission === null || Actor::fromUser($user)->can($permission) )
            && ( !$command instanceof StaffCommand || $command->availableTo($user) )
        );
    }

    /**
     * @return array{public: array<string, BotCommand>, staff: array<string, BotCommand>}
     */
    public function offered(?User $user, string $platform): array
    {
        return self::actingAs($user, fn(): array => $this->rank($user, $platform));
    }

    /**
     * Rights as the account's own session sees them: a role lookup of another account misses superuser and implied permissions.
     *
     * @template T
     * @param callable(): T $call
     * @return T
     */
    public static function actingAs(?User $user, callable $call): mixed
    {
        $previous = $user !== null ? user()->getCurrentUser() : $user;
        if ($user !== null && $previous === null) {
            user()->setCurrentUser($user, false);
        }

        try {
            return $call();
        } finally {
            if ($user !== null && $previous === null) {
                user()->clearCurrentUser();
            }
        }
    }

    /** @return array{public: array<string, BotCommand>, staff: array<string, BotCommand>} */
    private function rank(?User $user, string $platform): array
    {
        $out = ['public' => [], 'staff' => []];
        $ranks = [];
        foreach ($this->all() as $name => $command) {
            try {
                if ($this->find($name, $platform) !== null && self::allows($command, $user)) {
                    $ranks[$name] = $this->rankOf($name, $command);
                    $out[self::forStaff($command) ? 'staff' : 'public'][$name] = $command;
                }
            } catch (Throwable $e) {
                logs()->warning('Bot command is not offered: ' . $name, ['exception' => $e]);
            }
        }
        foreach ($out as $group => $commands) {
            $order = array_flip(array_keys($commands));
            uksort(
                $commands,
                static fn(string $a, string $b): int => [$ranks[$a], $order[$a]] <=> [$ranks[$b], $order[$b]],
            );
            $out[$group] = $commands;
        }

        return $out;
    }

    /** Lower leads; `PHP_INT_MAX` = not featured. */
    public function placeOf(string $key): int
    {
        $command = $this->all()[$key] ?? null;

        return $command !== null ? $this->rankOf($key, $command) : PHP_INT_MAX;
    }

    private function rankOf(string $key, BotCommand $command): int
    {
        if (!$this->featured($key)) {
            return PHP_INT_MAX;
        }
        $at = array_search($key, $this->greeting(), true);

        return is_int($at)
            ? $at
            : self::UNORDERED + ( $command instanceof Featured ? $command->rank() : self::UNORDERED );
    }

    /** @return list<BotButton> */
    public function shortcuts(?User $user, string $platform, int $limit = 4): array
    {
        $offered = $this->offered($user, $platform);
        unset($offered['public'][self::HELP]);
        $featured = fn(array $commands): array => array_filter($commands, $this->featured(...), ARRAY_FILTER_USE_KEY);
        $staff = array_slice($featured($offered['staff']), 0, self::GREETING_STAFF, true);
        $picked = array_slice($featured($offered['public']), 0, $limit - count($staff), true) + $staff;

        $out = [];
        foreach (array_keys($picked) as $name) {
            $out[] = BotButton::command($this->describe($name), $name);
        }

        return $out;
    }

    public function refuses(BotRequest $request): ?BotReply
    {
        $command = $this->find($request->name, $request->platform);
        if ($command === null) {
            return self::refusal(isset($this->all()[$request->name]) ? 'bots.errors.off' : 'bots.errors.unknown');
        }

        if (
            $request->user === null
            && ( $command->permission() !== null || $command->needsAccount() || $command instanceof StaffCommand )
        ) {
            return self::refusal('bots.errors.not_linked')
                ->buttons(BotButton::link(__('bots.link_account'), (string) url('/profile/settings?tab=social')));
        }
        $permission = $command->permission();
        if ($permission !== null && $request->user !== null && !Actor::fromUser($request->user)->can($permission)) {
            return self::refusal('bots.errors.forbidden');
        }

        return null;
    }

    /** Never throws. */
    public function run(BotRequest $request): BotReply
    {
        return self::actingAs($request->user, fn(): BotReply => $this->checkAndRun($request));
    }

    private function checkAndRun(BotRequest $request): BotReply
    {
        $command = $this->find($request->name, $request->platform);
        $refused = $this->refuses($request);
        if ($command === null || $refused !== null) {
            return $refused ?? self::refusal('bots.errors.unknown');
        }

        try {
            return $this->withoutOff($command->handle($request), $request->platform);
        } catch (Throwable $e) {
            logs()->error('Bot command failed: ' . $e->getMessage(), [
                'command' => $request->name,
                'platform' => $request->platform,
                'exception' => $e,
            ]);

            $buttons = [BotButton::command(__('bots.help.button'), 'help')];
            // Only a plain call is safe to repeat: a pressed button or given values may have changed something.
            if ($request->button === null && $request->args === []) {
                array_unshift($buttons, BotButton::command(__('bots.retry'), $request->name));
            }

            return BotReply::make('', __('bots.errors.failed'))
                ->tone(BotReply::TONE_BAD)
                ->private()
                ->buttons(...$buttons);
        }
    }

    private function withoutOff(BotReply $reply, string $platform): BotReply
    {
        $rows = [];
        foreach ($reply->buttons as $row) {
            $kept = array_values(array_filter(
                $row,
                fn(BotButton $button): bool => (
                    $button->command === null
                    || !isset($this->all()[$button->command])
                    || $this->find($button->command, $platform) !== null
                ),
            ));
            if ($kept !== []) {
                $rows[] = $kept;
            }
        }
        $reply->buttons = $rows;

        return $reply;
    }

    private static function refusal(string $key): BotReply
    {
        $reply = BotReply::make('', __($key))->tone(BotReply::TONE_BAD)->private();

        return $key === 'bots.errors.not_linked'
            ? $reply
            : $reply->buttons(BotButton::command(__('bots.help.button'), 'help'));
    }
}
