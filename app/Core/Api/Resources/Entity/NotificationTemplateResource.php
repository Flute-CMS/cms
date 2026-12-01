<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Entity;

use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\NotificationTemplate;

/**
 * Notification templates over the REST API, gated by `admin.notifications`; JSON columns are read-only.
 */
final class NotificationTemplateResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return NotificationTemplate::class;
    }

    public function name(): string
    {
        return 'notification-templates';
    }

    public function title(): string
    {
        return 'Notification Templates';
    }

    public function ability(): ?string
    {
        return 'admin.notifications';
    }

    public function filters(): array
    {
        return ['key', 'module', 'layout', 'is_enabled'];
    }

    public function sorts(): array
    {
        return ['id', 'key', 'priority'];
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('id')->describe('Template id'),
            FieldSpec::string('key')->describe('Unique template key — read-only'),
            FieldSpec::string('module')->describe('Owning module — read-only'),
            FieldSpec::string('title')->writable()->rules('required|string'),
            FieldSpec::string('content')->writable()->rules('required|string'),
            FieldSpec::string('icon')->writable()->rules('nullable|string'),
            FieldSpec::string('layout')->writable()->rules('nullable|string'),
            FieldSpec::array('variables')->describe('JSON — read-only'),
            FieldSpec::array('components')->describe('JSON — read-only'),
            FieldSpec::array('channels')->describe('JSON — read-only'),
            FieldSpec::bool('is_enabled')->writable(),
            FieldSpec::bool('is_customized')->writable(),
            FieldSpec::array('original_data')->describe('JSON defaults — read-only'),
            FieldSpec::int('priority')->writable()->rules('nullable|integer'),
            FieldSpec::string('createdAt')->describe('Read-only timestamp'),
            FieldSpec::string('updatedAt')->describe('Read-only timestamp'),
        ];
    }
}
