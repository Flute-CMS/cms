<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Surfaces;

use Flute\Admin\Packages\Logs\Support\JournalPresenter;
use Flute\Admin\Packages\Roles\Support\PermissionCatalogPresenter;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\ComponentRenderer;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Shell\ProductShell;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Localization\LocaleText;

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
        $event = JournalPresenter::event($log->action);
        $label = $event['detail'] !== '' ? $event['label'] . ' · ' . $event['detail'] : $event['label'];

        $items = [
            ['label' => 'admin-journal.detail.event', 'value' => $label],
            ['label' => 'admin-journal.detail.when', 'value' => $log->createdAt->format('d.m.Y H:i:s')],
            [
                'label' => 'admin-journal.detail.ip',
                'value' => in_array($log->ip, [null, '', '0.0.0.0'], true) ? '—' : $log->ip,
                'copy' => true,
            ],
        ];

        $page = $log->getPayload()['page'] ?? null;
        if (is_string($page) && $page !== '') {
            $items[] = [
                'label' => 'admin-journal.fields.section',
                'value' => JournalPresenter::screen($page, ProductShell::navigationTree(static fn(): bool => true)),
            ];
        }

        return Component::make('card', 'journal-entry-facts')
            ->props(['title' => 'admin-journal.detail.facts'])
            ->child(Component::make('fact-list', 'journal-entry-facts-list')->props([
                'items' => $items,
                'columns' => 2,
            ]));
    }

    /**
     * Fields the journal has a word for stay in view; the action code and raw keys fold under "technical details".
     */
    private function payloadCard(AuditLog $log): Component
    {
        $readable = [];
        $technical = [['label' => 'admin-journal.detail.action', 'value' => $log->action, 'copy' => true]];

        $payload = $log->getPayload() ?? [];
        if ($log->entity === 'settings' && is_array($payload['changed'] ?? null)) {
            $settings = JournalPresenter::settings(
                (string) ( $payload['section'] ?? $log->entityId ),
                array_values($payload['changed']),
            );
            $payload['changed'] = implode(', ', $settings['fields']);
            $payload['section'] = $settings['section'] ?: $payload['section'] ?? '';
        }
        if ($log->action === 'admin.update.channel_switched') {
            foreach (['from', 'to'] as $key) {
                $channel = (string) ( $payload[$key] ?? '' );
                $label = __('admin-update.channel_' . $channel);
                $payload[$key] = $label === 'admin-update.channel_' . $channel ? $channel : $label;
            }
        }

        if ($log->entity === 'role') {
            foreach ($payload as $key => $value) {
                if (str_starts_with((string) $key, 'permissions') && is_array($value) && array_is_list($value)) {
                    $payload[$key] = self::permissionNames($value);
                }
            }
        }

        $raw = [];
        $plain = [];
        $stored = $payload + ( is_array($payload['input'] ?? null) ? $payload['input'] : [] );
        foreach (JournalPresenter::meaningfulMeta($payload) as $key => $value) {
            $original = $stored[$key] ?? null;
            $flat = is_array($original) ? self::flatten($original) : $value;
            $item = [
                'label' => JournalPresenter::field($key),
                'value' => $flat === null ? $value : ( $key === 'status' ? JournalPresenter::word($flat) : $flat ),
                'copy' => true,
            ];

            // A nested value is a storage dump, never something an admin reads in place.
            if ($flat === null) {
                $raw[] = $item;
            } elseif (JournalPresenter::hasField($key)) {
                $readable[] = $item;
            } else {
                $plain[] = $item;
            }
        }

        // Unnamed plain keys fold away only beside fields with a name: alone they are all the entry says about the change.
        if ($readable === []) {
            $readable = $plain;
        } else {
            $raw = [...$plain, ...$raw];
        }
        if ($readable === [] && $raw !== []) {
            $readable[] = [
                'label' => 'admin-journal.detail.touched',
                'value' => implode(', ', array_column($raw, 'label')),
            ];
        }
        $technical = [...$technical, ...$raw];

        $card = Component::make('card', 'journal-entry-payload-card')->props(
            $readable === []
                ? ['title' => 'admin-journal.detail.payload', 'description' => 'admin-journal.detail.no_payload']
                : ['title' => 'admin-journal.detail.payload'],
        );

        if ($readable !== []) {
            $card->child(Component::make('fact-list', 'journal-entry-payload-list')->props([
                'items' => $readable,
                'columns' => 2,
            ]));
        }

        return $card->child(
            Component::make('disclosure', 'journal-entry-technical')
                ->props(['label' => 'admin-journal.detail.technical'])
                ->child(Component::make('fact-list', 'journal-entry-technical-list')->props([
                    'items' => $technical,
                    'columns' => 2,
                ])),
        );
    }

    /**
     * A translated text in the viewer's language, a flat list as one line; null for anything deeper.
     *
     * @param array<array-key, mixed> $value
     */
    private static function flatten(array $value): ?string
    {
        foreach ($value as $item) {
            if (!is_scalar($item) && $item !== null) {
                return null;
            }
        }
        $keys = array_keys($value);
        if (
            $keys !== []
            && array_filter($keys, static fn(int|string $k): bool => !in_array($k, LocaleText::locales(), true)) === []
        ) {
            return LocaleText::pick($value);
        }

        return array_is_list($value)
            ? implode(', ', array_map(static fn(mixed $item): string => JournalPresenter::scalarize($item), $value))
            : null;
    }

    /** @param list<mixed> $names */
    private static function permissionNames(array $names): string
    {
        $shown = 5;
        $labels = array_map(
            static fn(mixed $name): string => PermissionCatalogPresenter::label((string) $name),
            array_slice($names, 0, $shown),
        );
        $list = implode(', ', $labels);

        return (
            count($names) > $shown
                ? (string) __('admin-journal.detail.more_permissions', [
                    'list' => $list,
                    'count' => count($names) - $shown,
                ])
                : $list
        );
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
