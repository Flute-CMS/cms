<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Webhooks;

use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\WebhookSubscription;
use Flute\Core\Webhooks\WebhookService;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use ReflectionMethod;

/**
 * assertSafeUrl is the SSRF guard, run at registration and again at send time (DNS rebinding).
 * ownerMayReceive: a subscription receives only while its owner still holds admin.boss.
 */
final class WebhookServiceSecurityTest extends FluteTestCase
{
    public function test_rejects_non_https_scheme(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ( new WebhookService() )->assertSafeUrl('http://example.com/hook');
    }

    public function test_rejects_url_without_host(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ( new WebhookService() )->assertSafeUrl('https:///hook');
    }

    public function test_rejects_credentials_in_url(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ( new WebhookService() )->assertSafeUrl('https://user:pass@example.com/hook');
    }

    public function test_rejects_loopback_host(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ( new WebhookService() )->assertSafeUrl('https://127.0.0.1/hook');
    }

    public function test_rejects_cloud_metadata_ip(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ( new WebhookService() )->assertSafeUrl('https://169.254.169.254/latest/meta-data');
    }

    public function test_rejects_private_lan_ip(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ( new WebhookService() )->assertSafeUrl('https://192.168.1.20/hook');
    }

    public function test_rejects_ipv4_mapped_ipv6_loopback(): void
    {
        // ::ffff:127.0.0.1 unwraps to 127.0.0.1 — PublicHost must see through it.
        $this->expectException(InvalidArgumentException::class);
        ( new WebhookService() )->assertSafeUrl('https://[::ffff:127.0.0.1]/hook');
    }

    public function test_accepts_public_https_ip_literal(): void
    {
        $ips = ( new WebhookService() )->assertSafeUrl('https://8.8.8.8/hook');

        self::assertSame(['8.8.8.8'], $ips);
    }

    private function ownerMayReceive(WebhookSubscription $sub): bool
    {
        $m = new ReflectionMethod(WebhookService::class, 'ownerMayReceive');
        $m->setAccessible(true);

        return $m->invoke(new WebhookService(), $sub);
    }

    public function test_ownerless_subscription_may_receive(): void
    {
        $sub = new WebhookSubscription();
        $sub->user = null;

        self::assertTrue($this->ownerMayReceive($sub));
    }

    public function test_subscription_owned_by_boss_admin_may_receive(): void
    {
        $permission = new Permission();
        $permission->name = 'admin.boss';

        $role = new Role();
        $role->name = 'Owner';
        $role->permissions = [$permission];

        $user = new User();
        $user->roles = [$role];

        $sub = new WebhookSubscription();
        $sub->user = $user;

        self::assertTrue($this->ownerMayReceive($sub));
    }

    public function test_subscription_owned_by_non_admin_is_blocked(): void
    {
        $permission = new Permission();
        $permission->name = 'admin.servers';

        $role = new Role();
        $role->name = 'Moderator';
        $role->permissions = [$permission];

        $user = new User();
        $user->roles = [$role];

        $sub = new WebhookSubscription();
        $sub->user = $user;

        self::assertFalse($this->ownerMayReceive($sub));
    }

    public function test_subscription_owned_by_user_with_no_roles_is_blocked(): void
    {
        $user = new User();
        $user->roles = [];

        $sub = new WebhookSubscription();
        $sub->user = $user;

        self::assertFalse($this->ownerMayReceive($sub));
    }
}
