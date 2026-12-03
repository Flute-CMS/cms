<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Surfaces;

use Flute\Admin\Packages\Logs\Support\JournalPresenter;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\ComponentRenderer;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\AuditLog;

/**
 * One journal entry, opened over the list. Read-only; payload keys go through JournalPresenter::meaningfulMeta(), which drops credential-shaped values.
 * Only the core audit source resolves to a record; module sources get a notice instead of a wrong body.
 */
final class JournalEntrySurface implements AdminSurface
{
    public const ID = 'journal.entry';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.journal');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return new ActionRegistry();
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = self::auditId($context);
        if ($id === null) {
            return null;
        }

        $select = AuditLog::query()->load('actor')->where('id', $id);

        // Same scope as the journal list: without view_all only one's own entries open.
        if (!user()->can('admin.journal.view_all')) {
            $viewerId = user()->getCurrentUser()?->id;
            if ($viewerId === null) {
                return null;
            }
            $select->where('actor_id', $viewerId);
        }

        return $select->fetchOne();
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return null;
    }

    public function render(PageContext $context): ?string
    {
        $log = $this->resolveRecord($context);

        if (!$log instanceof AuditLog) {
            return ( new ComponentRenderer() )->render(Schema::make([
                Component::make('alert', 'journal-entry-missing')->props([
                    'variant' => 'info',
                    'title' => 'admin-journal.detail.unavailable',
                    'text' => 'admin-journal.detail.unavailable_text',
                ]),
            ]));
        }

        return ( new ComponentRenderer() )->render(Schema::make([
            $this->factsCard($log),
            $this->payloadCard($log),
        ]));
    }

    private function factsCard(AuditLog $log): Component
    {
        $items = [
            ['label' => 'admin-journal.detail.action', 'value' => $log->action, 'copy' => true],
            ['label' => 'admin-journal.detail.when', 'value' => $log->createdAt->format('d.m.Y H:i:s')],
            ['label' => 'admin-journal.detail.ip', 'value' => (string) ( $log->ip ?? '—' ), 'copy' => true],
        ];

        return Component::make('card', 'journal-entry-facts')
            ->props(['title' => 'admin-journal.detail.facts'])
            ->child(Component::make('fact-list', 'journal-entry-facts-list')->props([
                'items' => $items,
                'columns' => 2,
            ]));
    }

    private function payloadCard(AuditLog $log): Component
    {
        $meta = JournalPresenter::meaningfulMeta($log->getPayload() ?? []);

        if ($meta === []) {
            return Component::make('card', 'journal-entry-payload-card')->props([
                'title' => 'admin-journal.detail.payload',
                'description' => 'admin-journal.detail.no_payload',
            ]);
        }

        $items = [];
        foreach ($meta as $key => $value) {
            $items[] = ['label' => JournalPresenter::field($key), 'value' => $value, 'copy' => true];
        }

        return Component::make('card', 'journal-entry-payload-card')
            ->props(['title' => 'admin-journal.detail.payload'])
            ->child(Component::make('fact-list', 'journal-entry-payload-list')->props([
                'items' => $items,
                'columns' => 2,
            ]));
    }

    private static function auditId(PageContext $context): ?int
    {
        $raw = (string) $context->input('id');

        if (!str_starts_with($raw, 'audit:')) {
            return null;
        }

        $id = substr($raw, 6);

        return ctype_digit($id) ? (int) $id : null;
    }
}
