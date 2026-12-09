<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Contracts;

/**
 * Notification templates a module registers; administrators can customize them in the admin panel.
 */
interface NotificationTemplateProviderInterface
{
    /**
     * @return array<int, array{
     *     key: string,
     *     title: string,
     *     content: string,
     *     icon?: string|null,
     *     layout?: string,
     *     variables: array<string, string>,
     *     components?: array|null,
     *     channels?: array<string>|null,
     *     priority?: int,
     *     permission?: string
     * }>
     */
    public function getNotificationTemplates(): array;

    public function getModuleName(): string;
}
