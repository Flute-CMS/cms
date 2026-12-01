<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\UI;

use Flute\Tests\Support\FluteTestCase;

final class PublicCompositesContractTest extends FluteTestCase
{
    public function test_public_composites_use_kit_classes_without_losing_runtime_hooks(): void
    {
        $theme = dirname(__DIR__, 4) . '/app/Themes/standard';

        $contracts = [
            'views/components/header/notifications.blade.php' => [
                'data-notification-toggle',
                "@include('flute::components.header.notifications-panel')",
            ],
            // The dropdown lives in its own partial, included by the bell above.
            'views/components/header/notifications-panel.blade.php' => [
                'popover notification-dropdown',
                'data-notification-dropdown',
                'data-notification-count-unread',
                // The count pill is the kit badge from <x-tab-heading badge>: one owner for the markup.
                '<x-tab-heading',
            ],
            'views/components/header/profile.blade.php' => [
                'data-profile-toggle',
                "@include('flute::components.header.profile-menu')",
            ],
            'views/components/header/profile-menu.blade.php' => [
                'popover profile-dropdown',
                'data-profile-dropdown',
            ],
            'views/components/header/language-selector.blade.php' => [
                'popover menu navbar__langs',
                "'menuId' => 'langs'",
                'data-dropdown-open="{{ $menuId }}"',
                'data-dropdown="{{ $menuId }}"',
            ],
            // navigation.js (NavbarMenu) moves each [data-morph-content] panel into one
            // shared morphing viewport; the group/trigger/panel hooks are its contract.
            'views/components/header/nav-menu.blade.php' => [
                'data-navbar-morph',
                'data-nav-group',
                'data-morph-trigger',
                'data-morph-content',
            ],
            'views/components/right-sidebar.blade.php' => [
                'drawer right_sidebar',
                'drawer__backdrop',
                'drawer__content--right',
                'data-a11y-dialog',
            ],
            'views/components/metric.blade.php' => [
                'card card--default metric',
                '<x-progress-bar',
            ],
            'views/components/payments/payment-form.blade.php' => ["'mode' => 'page'"],
            'views/components/payments/payment-form-modal.blade.php' => ["'mode' => 'modal'"],
            'views/partials/payments/form.blade.php' => [
                'id="lk-app"',
                'data-config=',
                'id="lk-form"',
                'data-lk-tpl="redirect"',
                'data-lk-gw-fields',
                'name="currency"',
                'assets/js/lk-payment.js',
            ],
            'views/partials/payments/amount.blade.php' => ['id="lk-amount"', 'data-lk-presets', 'data-lk-hint'],
            'views/partials/payments/methods.blade.php' => [
                'data-lk-gateways',
                'lk-method__radio',
                'name="gateway"',
            ],
            'views/partials/payments/promo.blade.php' => ['data-lk-promo', 'id="lk-promo"', 'data-lk-promo-chip'],
            'views/partials/payments/summary.blade.php' => [
                'id="lk-submit"',
                'data-lk-d="receive"',
                'data-lk-d="extra"',
                'data-lk-reason',
            ],
            'views/partials/payments/recipient.blade.php' => [
                'data-lk-recipient',
                'id="lk-recipient"',
                'name="recipientType"',
                'data-lk-recipient-found',
            ],
            'views/components/auth/login-native.blade.php' => [
                'data-wire-surface="auth.login"',
                'data-auth-step="credentials"',
                'data-field="loginOrEmail"',
            ],
            'views/components/reset/reset-native.blade.php' => [
                'data-wire-surface="auth.password-reset"',
                'data-field="loginOrEmail"',
            ],
        ];

        foreach ($contracts as $file => $needles) {
            $source = file_get_contents($theme . '/' . $file);
            self::assertIsString($source, $file);
            foreach ($needles as $needle) {
                self::assertStringContainsString($needle, $source, $file);
            }
        }

        $payment = file_get_contents($theme . '/views/partials/payments/form.blade.php');
        self::assertStringNotContainsString('data-wire-action=', $payment);
        self::assertStringNotContainsString(
            '@extend .card',
            file_get_contents($theme . '/assets/sass/components/_payment-form.scss'),
        );
    }

    public function test_migrated_public_pages_compose_core_kit_without_losing_flow_hooks(): void
    {
        $base = dirname(__DIR__, 4) . '/app';
        $contracts = [
            'Themes/standard/views/pages/error.blade.php' => ['<x-icon', 'hx-boost="true"', 'data-global-search-open'],
            'Themes/standard/views/pages/lk/success.blade.php' => ['lk-receipt', "paymentStatus: 'success'"],
            'Themes/standard/views/pages/lk/fail.blade.php' => ['lk-receipt', "paymentStatus: 'error'"],
            'Themes/standard/views/partials/profile-tabs/settings-card.blade.php' => [
                // Deliberately not <x-card>: the panel already sits inside one.
                'us-panel',
                'id="tab-content"',
                'data-tab-path',
            ],
            'Core/Modules/GlobalSearch/Resources/views/search-modal.blade.php' => [
                'search-field__group',
                'search-field__input',
                'id="global-search-input"',
            ],
        ];

        foreach ($contracts as $file => $needles) {
            $source = file_get_contents($base . '/' . $file);
            self::assertIsString($source, $file);
            foreach ($needles as $needle) {
                self::assertStringContainsString($needle, $source, $file);
            }
        }
    }

    public function test_task_four_alert_only_borders_maps_to_outline_variant(): void
    {
        $source = file_get_contents(dirname(__DIR__, 4) . '/app/Core/UI/Resources/views/components/alert.blade.php');
        self::assertStringContainsString("' alert--outline'", $source);
    }
}
