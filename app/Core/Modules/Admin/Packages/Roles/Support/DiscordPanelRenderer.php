<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Support;

/**
 * One render path for the Discord panel, shared by the page and every action that swaps it in place.
 * @param array|null $probe result of {@see DiscordProbe::probe()}
 * @param array|null $sync  result of {@see DiscordSyncRunner::run()}
 */
final class DiscordPanelRenderer
{
    public static function render(?array $probe = null, ?array $sync = null): string
    {
        return (string) view('admin-roles::discord-panel', [
            'status' => ( new DiscordProbe() )->status(),
            'probe' => $probe,
            'sync' => $sync,
            // Credentials are gated by admin.socials; everyone else still sees status, test and sync.
            'canEditKeys' => (bool) user()->can('admin.socials'),
        ])->toHtml();
    }
}
