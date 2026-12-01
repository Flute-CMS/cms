<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Components;

use Flute\Core\Support\FluteComponent;
use Flute\Tests\Support\ComponentTestFactory;
use Flute\Tests\Support\FluteTestCase;

final class FluteComponentTest extends FluteTestCase
{
    public function test_confirm_action_records_unique_action_keys(): void
    {
        $component = ComponentTestFactory::make(TestFluteComponent::class);

        $component->confirmAction([]);
        $component->confirmAction(['actionKey' => 'delete-user']);
        $component->confirmAction(['actionKey' => 'delete-user']);
        $component->recordConfirmedAction('ban-user');

        self::assertSame(['delete-user', 'ban-user'], $component->confirmedActions);
        self::assertTrue($component->hasConfirmedAction('delete-user'));
        self::assertFalse($component->hasConfirmedAction('missing-action'));
    }

    public function test_confirmed_action_can_arrive_from_real_yoyo_request_payload(): void
    {
        $component = ComponentTestFactory::make(TestFluteComponent::class, [
            'confirmed_action' => 'publish-page,clear-cache',
        ]);

        self::assertTrue($component->hasConfirmedAction('publish-page'));
        self::assertTrue($component->hasConfirmedAction('clear-cache'));
        self::assertFalse($component->hasConfirmedAction('delete-user'));
    }

    public function test_legacy_component_still_restores_public_properties(): void
    {
        $component = ComponentTestFactory::make(LegacyBindableComponent::class, [
            'amount' => '99',
            'serverComputedAmount' => '1',
        ]);

        $component->boot([], []);

        self::assertSame('99', $component->amount);
        self::assertSame('1', $component->serverComputedAmount);
    }

    public function test_whitelist_component_restores_only_declared_bindable_properties(): void
    {
        $component = ComponentTestFactory::make(WhitelistBindableComponent::class, [
            'amount' => '99',
            'serverComputedAmount' => '1',
        ]);

        $component->boot([], []);

        self::assertSame('99', $component->amount);
        self::assertSame('server', $component->serverComputedAmount);
    }
}

final class TestFluteComponent extends FluteComponent
{
}

final class LegacyBindableComponent extends FluteComponent
{
    public string $amount = '10';

    public string $serverComputedAmount = 'server';
}

final class WhitelistBindableComponent extends FluteComponent
{
    public string $amount = '10';

    public string $serverComputedAmount = 'server';

    protected function bindableProperties(): ?array
    {
        return ['amount'];
    }
}
