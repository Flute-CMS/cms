<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Forms;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\User;
use Flute\Core\Webhooks\WebhookCard;
use Flute\Core\Webhooks\WebhookService;
use Throwable;

/**
 * Where an accepted answer goes: a site notification to everyone who publishes the site (in the site and, where
 * linked, in Telegram; the template has no e-mail) and the `studio.form_submitted` webhook, which a module also
 * hears in-process as `WebhookEventFired`. Nothing is stored by the form itself. No step may fail the visitor's request.
 *
 * @phpstan-import-type Form from FormFields
 */
final class FormDelivery
{
    public const TEMPLATE = 'studio.form_submitted';

    public const EVENT = 'studio.form_submitted';

    public const PERMISSION = 'sections.publish';

    private const MAX_PEOPLE = 50;

    /**
     * @param Form $form
     * @param array<string, string> $values
     * @param array{html: string, page: string, url: string} $where
     */
    public function send(string $name, array $form, array $values, array $where, string $block): void
    {
        $fields = [];

        foreach ($form['fields'] as $field) {
            $value = $values[$field['name']] ?? '';

            if ($value !== '') {
                $fields[] = [
                    'name' => $field['name'],
                    'label' => $field['label'],
                    'value' => $field['type'] === 'select' ? $field['options'][$value] ?? $value : $value,
                    'type' => $field['type'],
                ];
            }
        }

        $payload = [
            'form' => $name,
            'title' => $form['title'],
            'page' => $where['page'],
            'url' => $where['url'],
            'block' => $block,
            'fields' => array_map(static fn(array $f): array => array_diff_key($f, ['type' => 1]), $fields),
            'submitted_at' => gmdate(DATE_ATOM),
        ];

        try {
            app(WebhookService::class)->dispatch(self::EVENT, $payload);
        } catch (Throwable $e) {
            logs()->warning('studio.form_webhook_failed: ' . $e->getMessage());
        }

        foreach ($this->staff() as $user) {
            try {
                notify(self::TEMPLATE, $user, [
                    'form' => $form['title'],
                    'page' => $where['page'],
                    'lines' => self::lines($fields, $user->locale),
                    'url' => $where['url'],
                ]);
            } catch (Throwable $e) {
                logs()->warning('studio.form_notify_failed: ' . $e->getMessage());
            }
        }
    }

    /** The webhook card a chat subscription posts. @param array<string, mixed> $payload */
    public static function card(array $payload, string $locale): WebhookCard
    {
        $fields = [];

        foreach (is_array($payload['fields'] ?? null) ? $payload['fields'] : [] as $field) {
            if (is_array($field) && is_string($field['label'] ?? null) && is_string($field['value'] ?? null)) {
                $fields[$field['label']] = $field['value'];
            }
        }

        return new WebhookCard(
            __(
                'studio.forms.webhook.title',
                [
                    'form' => (string) ( $payload['title'] ?? '' ),
                    'page' => (string) ( $payload['page'] ?? '' ),
                ],
                $locale,
            ),
            url: is_string($payload['url'] ?? null) ? $payload['url'] : null,
            fields: $fields,
        );
    }

    /** @param list<array{label: string, value: string, type: string}> $fields */
    private static function lines(array $fields, ?string $locale): string
    {
        // The bell shows two lines of a notification: one run of «label: value» pairs reads there and in a chat alike.
        return implode(' · ', array_map(
            static fn(array $f): string => (
                $f['label']
                . ': '
                . (
                    $f['type'] === 'checkbox' && $f['value'] === '1'
                        ? __('studio.forms.notify.checked', [], $locale)
                        : $f['value']
                )
            ),
            $fields,
        ));
    }

    /**
     * @return list<User>
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-argument,mixed-array-access — Cycle DBAL sits outside the analysed sources
     */
    private function staff(): array
    {
        try {
            $ids = array_column(
                db()
                    ->select('ur.user_id')
                    ->distinct()
                    ->from('user_roles AS ur')
                    ->innerJoin('role_permissions', 'rp')
                    ->on('rp.role_id', 'ur.role_id')
                    ->innerJoin('permissions', 'p')
                    ->on('p.id', 'rp.permission_id')
                    ->where('p.name', 'IN', new Parameter([self::PERMISSION, 'admin.boss']))
                    ->limit(self::MAX_PEOPLE)
                    ->fetchAll(),
                'user_id',
            );

            return array_values(array_filter(array_map(static fn(mixed $id): ?User => User::findByPK(
                (int) $id,
            ), $ids)));
        } catch (Throwable $e) {
            logs()->warning('studio.form_staff_failed: ' . $e->getMessage());

            return [];
        }
    }
}
