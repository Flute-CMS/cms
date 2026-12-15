<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Shell;

use Flute\Core\Modules\Icons\Services\IconFinder;

/**
 * Flute AI kit globals for a host outside the admin shell; rendered by file path because `admin-ui::` boots only in admin.
 */
final class AiKitConfig
{
    public const SOURCE_KINDS = ['log', 'error', 'sql', 'code', 'other'];

    /**
     * A leading icon is the card TYPE (never changes while a call runs); `state*` marks go in the badge.
     */
    private const CARD_ICONS = [
        'read' => 'lu.eye',
        'write' => 'lu.file-pen',
        'plan' => 'lu.list-checks',
        'tasks' => 'lu.list-todo',
        'agent' => 'lu.git-branch',
        'tool' => 'lu.wrench',
        'stateDone' => 'lu.check',
        'stateError' => 'lu.triangle-alert',
        'stateAwait' => 'lu.shield',
        'stateDenied' => 'lu.x',
        'statePending' => 'lu.circle-dashed',
        'think' => 'lu.brain',
        'chev' => 'lu.chevron-down',
        'copy' => 'lu.copy',
        'check' => 'lu.check',
        'retry' => 'lu.refresh-cw',
        'undo' => 'lu.undo-2',
        'up' => 'lu.thumbs-up',
        'down' => 'lu.thumbs-down',
        'edit' => 'lu.pencil',
        'pause' => 'lu.pause',
        'play' => 'lu.play',
        'fork' => 'lu.git-branch',
        'sendNow' => 'lu.arrow-up',
        'ai' => 'flute.ai',
    ];

    /** @return array<string, string> icon key => SVG markup */
    public static function cardIcons(): array
    {
        $finder = app(IconFinder::class);

        return array_map(static fn(string $path): string => (string) $finder->loadFile($path), self::CARD_ICONS);
    }

    /** JS statements, no `<script>` wrapper. */
    public static function script(): string
    {
        return view()->file(path('app/Core/Modules/Admin/UI/Resources/views/shell/partials/ai-config.blade.php'), [
            'aiCardIcons' => self::cardIcons(),
        ])->render();
    }
}
