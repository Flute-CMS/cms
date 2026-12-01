<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Support\LoadedUsers;
use Throwable;

class UserNameRenderer
{
    public const POSITION_BEFORE = 'before';

    public const POSITION_AFTER = 'after';

    public const PRIORITY_HIGH = 100;

    public const PRIORITY_NORMAL = 50;

    public const PRIORITY_LOW = 10;

    // The name is drawn inside lists that swap themselves: `hx-select="unset"` keeps their selector off the profile page.
    private const NAVIGATION = ' hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" hx-select="unset"';

    /**
     * @var array<int, array{callback: callable, position: string, priority: int}>
     */
    protected array $globalDecorators = [];

    /**
     * @var array<int, array<int, array{callback: callable, position: string, priority: int}>>
     */
    protected array $userDecorators = [];

    /**
     * @var array<int, array{callback: callable, priority: int}>
     */
    protected array $nameTransformers = [];

    /**
     * The callback receives (User $user) and must return an HTML string (or empty string to skip).
     */
    public function addGlobalDecorator(
        callable $callback,
        string $position = self::POSITION_AFTER,
        int $priority = self::PRIORITY_NORMAL,
    ): self {
        $this->globalDecorators[] = [
            'callback' => $callback,
            'position' => $position,
            'priority' => $priority,
        ];

        return $this;
    }

    public function addUserDecorator(
        int $userId,
        callable $callback,
        string $position = self::POSITION_AFTER,
        int $priority = self::PRIORITY_NORMAL,
    ): self {
        $this->userDecorators[$userId][] = [
            'callback' => $callback,
            'position' => $position,
            'priority' => $priority,
        ];

        return $this;
    }

    /**
     * The callback receives (string $name, User $user) and must return the modified name string.
     */
    public function addNameTransformer(callable $callback, int $priority = self::PRIORITY_NORMAL): self
    {
        $this->nameTransformers[] = [
            'callback' => $callback,
            'priority' => $priority,
        ];

        return $this;
    }

    /**
     * A role colour may be unreadable on one theme, so it moves toward that theme's text colour only as far as 4.5:1 requires.
     * A browser without `light-dark()` keeps the plain colour.
     */
    public static function readableColor(string $hex): string
    {
        static $memo = [];

        return $memo[$hex] ??= self::computeReadableColor($hex);
    }

    private static function computeReadableColor(string $hex): string
    {
        $on = static function (string $background, string $toward) use ($hex): string {
            $out = $hex;
            for (
                $amount = 0.1;
                $amount <= 1.0 && ProfileColorService::contrast($out, $background) < 4.5;
                $amount += 0.1
            ) {
                $out = ProfileColorService::mixToward($hex, $toward, $amount) ?? $out;
            }

            return $out;
        };

        return (
            'color: '
            . $hex
            . '; color: light-dark('
            . $on('#f4f4f5', '#000000')
            . ', '
            . $on('#1a1b1e', '#ffffff')
            . ')'
        );
    }

    /**
     * @param User   $user     The user entity
     * @param string $class    Additional CSS class for the wrapper
     * @param bool   $withColor Whether to apply role color to the name
     * @param bool   $link     Whether to wrap name in a profile link
     */
    public function render(User $user, string $class = '', bool $withColor = true, bool $link = false): string
    {
        $name = $this->transformName($user->name, $user);

        $decorators = $this->collectDecorators($user);

        $beforeHtml = $this->renderDecorators($decorators, self::POSITION_BEFORE, $user);
        $afterHtml = $this->renderDecorators($decorators, self::POSITION_AFTER, $user);

        $roleColor = $withColor ? $this->getUserRoleColor($user) : null;
        $colorStyle = $roleColor && preg_match('/^#[0-9A-Fa-f]{6}$/', $roleColor)
            ? ' style="' . e(self::readableColor($roleColor)) . '"'
            : '';
        $escapedName = e($name);
        // Equipped nickname style; it keeps the role colour through `currentColor`.
        $style = $user->getNicknameStyleClass();
        $styleClass = $style === '' ? '' : ' ' . e($style);

        $nameHtml = "<span class=\"user-name__text{$styleClass}\"{$colorStyle}>{$escapedName}</span>";

        $url = $link ? $user->profileUrlForViewer() : null;

        if ($url !== null) {
            // The admin shell has no #main: a boosted link there would have no target.
            $navigation = is_admin_path() ? '' : self::NAVIGATION;
            $nameHtml = "<a href=\"{$url}\"{$navigation} data-user-card class=\"user-name__link{$styleClass}\"{$colorStyle}>{$escapedName}</a>";
        }

        $wrapperClass = 'user-name' . ( $class ? ' ' . e($class) : '' );

        return "<span class=\"{$wrapperClass}\">{$beforeHtml}{$nameHtml}{$afterHtml}</span>";
    }

    public function getPlainName(User $user): string
    {
        return $this->transformName($user->name, $user);
    }

    public function getDecoratorsHtml(User $user, string $position = self::POSITION_AFTER): string
    {
        $decorators = $this->collectDecorators($user);

        return $this->renderDecorators($decorators, $position, $user);
    }

    protected function transformName(string $name, User $user): string
    {
        $transformers = $this->nameTransformers;
        usort($transformers, static fn($a, $b) => $b['priority'] <=> $a['priority']);

        foreach ($transformers as $transformer) {
            $name = $transformer['callback']($name, $user);
        }

        return $name;
    }

    protected function collectDecorators(User $user): array
    {
        $decorators = $this->globalDecorators;

        if (isset($this->userDecorators[$user->id])) {
            $decorators = array_merge($decorators, $this->userDecorators[$user->id]);
        }

        usort($decorators, static fn($a, $b) => $b['priority'] <=> $a['priority']);

        return $decorators;
    }

    protected function renderDecorators(array $decorators, string $position, User $user): string
    {
        $html = '';

        foreach ($decorators as $decorator) {
            if ($decorator['position'] !== $position) {
                continue;
            }

            try {
                $result = $decorator['callback']($user);
                if ($result !== null && $result !== '') {
                    $html .= $result;
                }
            } catch (Throwable $e) {
                if (function_exists('logs')) {
                    logs()->error('UserNameRenderer decorator error: ' . $e->getMessage());
                }
            }
        }

        return $html;
    }

    protected function getUserRoleColor(User $user): ?string
    {
        LoadedUsers::loadRoles($user);

        return $user->getPrimaryRole()?->color;
    }
}
