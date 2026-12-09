<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** `<x-account-button>`: the site's own window when it signs in or tops up in one, the page by its route name otherwise; no top-up button while the site takes none. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AccountButtonTest extends IntegrationTestCase
{
    public function test_sign_in_and_top_up_open_the_window_of_the_site_or_lead_to_the_page(): void
    {
        $this->bootApp('/');
        $tmp = sys_get_temp_dir() . '/flute-account-button-' . bin2hex(random_bytes(6));
        mkdir($tmp, 0o777, true);
        template()->addNamespace('zzaccount', $tmp);
        file_put_contents($tmp . '/probe.blade.php', <<<'BLADE'
            <x-account-button to="login" size="small" class="mine" />|<x-account-button to="topup" type="secondary">Add funds</x-account-button>|<x-account-button to="topup" href="/zz-donate" />
            BLADE);

        $config = app(ConfigurationService::class);
        $config->set('app.balance_enabled', true);
        cache()->delete('flute.payment_gateways');
        if (!payments()->isTopUpAvailable()) {
            $closed = (string) preg_replace('/\s+/', ' ', view('zzaccount::probe')->render());
            self::assertStringNotContainsString('Add funds', $closed, 'no gateway, no top-up button');
        }

        $gateway = new PaymentGateway();
        $gateway->name = 'PHPUnit account button';
        $gateway->adapter = 'PhpunitAccountButton';
        $gateway->image = null;
        $gateway->enabled = true;
        $gateway->saveOrFail();
        cache()->delete('flute.payment_gateways');

        try {
            $config->set('auth.only_modal', true);
            $config->set('lk.only_modal', true);
            [$login, $topup, $own] = explode(
                '|',
                (string) preg_replace('/\s+/', ' ', view('zzaccount::probe')->render()),
            );

            self::assertMatchesRegularExpression(
                '~^ ?<button [^>]*data-modal-open="auth-modal"[^>]*> '
                . preg_quote(__('def.login'), '~')
                . ' </button>~',
                $login,
            );
            self::assertStringContainsString('mine', $login);
            self::assertStringContainsString('button--sm', $login);
            self::assertStringNotContainsString('href=', $login);
            self::assertMatchesRegularExpression(
                '~<button [^>]*data-modal-open="lk-modal"[^>]*> Add funds </button>~',
                $topup,
            );
            self::assertMatchesRegularExpression(
                '~<a [^>]*href="[^"]*/zz-donate"~',
                $own,
                'an address of the owner wins over the window',
            );
            self::assertStringNotContainsString('data-modal-open', $own);

            $config->set('auth.only_modal', false);
            $config->set('lk.only_modal', false);
            [$login, $topup] = explode('|', (string) preg_replace('/\s+/', ' ', view('zzaccount::probe')->render()));

            self::assertMatchesRegularExpression(
                '~<a [^>]*href="[^"]*' . preg_quote(route('login'), '~') . '"~',
                $login,
            );
            self::assertMatchesRegularExpression('~<a [^>]*href="[^"]*' . preg_quote(route('lk'), '~') . '"~', $topup);
            self::assertStringNotContainsString('data-modal-open', $login . $topup);
        } finally {
            db()->delete('payment_gateways', ['id' => $gateway->id])->run();
            cache()->delete('flute.payment_gateways');
            exec('rm -rf ' . escapeshellarg($tmp));
        }
    }
}
