<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Modules\Notifications\Contracts\NotificationTemplateProviderInterface;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NotificationTemplateRegisterTest extends IntegrationTestCase
{
    public function test_a_provider_update_reaches_the_row_while_the_template_is_cached(): void
    {
        $this->bootApp('/');
        $key = 'phpunit.register.' . bin2hex(random_bytes(4));
        $service = new NotificationTemplateService();

        try {
            $service->registerTemplate(['key' => $key, 'title' => 'Old', 'content' => 'Old text']);
            self::assertNotNull($service->getByKey($key));
            // A cached copy outlives the ORM heap, as on the next request.
            orm()->getHeap()->clean();

            $service->registerTemplate(['key' => $key, 'title' => 'New', 'content' => 'New text']);

            orm()->getHeap()->clean();
            $row = NotificationTemplate::findOne(['key' => $key]);
            self::assertInstanceOf(NotificationTemplate::class, $row);
            self::assertSame('New text', $row->content);
            self::assertCount(1, NotificationTemplate::query()->where('key', $key));
        } finally {
            NotificationTemplate::findOne(['key' => $key])?->delete();
            cache()->delete('notification.template.' . md5($key));
        }
    }

    public function test_a_broken_template_does_not_stop_the_rest_of_its_provider(): void
    {
        $this->bootApp('/');
        $key = 'phpunit.register.' . bin2hex(random_bytes(4));
        $provider = new class($key) implements NotificationTemplateProviderInterface {
            public function __construct(
                private readonly string $key,
            ) {
            }

            public function getNotificationTemplates(): array
            {
                return [['title' => 'No key'], ['key' => $this->key, 'title' => 'Fine', 'content' => 'Fine text']];
            }

            public function getModuleName(): string
            {
                return 'Example';
            }
        };

        try {
            ( new NotificationTemplateService() )->registerFromProvider($provider);

            self::assertNotNull(NotificationTemplate::findOne(['key' => $key]));
        } finally {
            NotificationTemplate::findOne(['key' => $key])?->delete();
            cache()->delete('notification.template.' . md5($key));
        }
    }
}
