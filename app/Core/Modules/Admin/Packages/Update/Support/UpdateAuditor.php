<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Support;

use Flute\Admin\Support\AdminAuditRecorder;

final class UpdateAuditor
{
    /**
     * @param array<string,mixed> $extra
     */
    public function requested(string $type, ?string $id = null, array $extra = []): void
    {
        $this->record('admin.update.requested', $type, $id, $extra);
    }

    /**
     * @param array<string,mixed> $extra
     */
    public function completed(string $type, ?string $id, bool $ok, array $extra = []): void
    {
        $this->record($ok ? 'admin.update.completed' : 'admin.update.failed', $type, $id, ['ok' => $ok] + $extra);
    }

    public function channelSwitched(string $from, string $to): void
    {
        ( new AdminAuditRecorder() )->record('admin.update.channel_switched', 'update', null, [
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * @param array<string,mixed> $extra
     */
    private function record(string $action, string $type, ?string $id, array $extra): void
    {
        ( new AdminAuditRecorder() )->record(
            $action,
            'update',
            $id ?? $type,
            [
                'type' => $type,
                'target' => $id,
            ] + $extra,
        );
    }
}
