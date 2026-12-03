<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Controllers;

use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Modules\Payments\Exceptions\WalletException;
use Flute\Core\Modules\Payments\Recipients\AccountRecipientResolver;
use Flute\Core\Modules\Payments\Services\BalanceTransferService;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Services\TwoFactorService;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Signed-in balance transfer to another user; every refusal is a translated WalletException message, sent as a toast.
 */
final class WalletController extends BaseController
{
    #[Get(uri: '/wallet/transfer', name: 'wallet.transfer.form', middleware: ['auth', 'site_mode:balance'])]
    public function transferForm(FluteRequest $request): mixed
    {
        if (!BalanceTransferService::enabled()) {
            return $this->error(__('wallet.errors.transfer_disabled'), 404);
        }

        $sender = user()->getCurrentUser();
        $to = (int) $request->input('to', 0);
        $recipient = $to > 0 && $to !== $sender->id ? User::findByPK($to) : null;

        return view('flute::partials.wallet.transfer-form', [
            'recipient' => $recipient instanceof User ? $recipient : null,
            'needsCode' => app(TwoFactorService::class)->isEnabledForUser($sender),
            'feePercent' => BalanceTransferService::feePercent(),
        ]);
    }

    #[Post(uri: '/wallet/transfer', name: 'wallet.transfer', middleware: ['auth', 'csrf', 'site_mode:balance'])]
    public function transfer(FluteRequest $request): Response
    {
        $sender = user()->getCurrentUser();

        return $this->run(function () use ($request, $sender): string {
            $this->throttle('wallet_transfer_' . $sender->id, 5, 60, 3);

            $recipient = $this->resolveRecipient((string) $request->input('recipient', ''));

            // Step-up: an account with 2FA confirms every transfer with a fresh code.
            $twoFactor = app(TwoFactorService::class);
            if (
                $twoFactor->isEnabledForUser($sender)
                && !$twoFactor->verifyCode($sender, trim((string) $request->input('code', '')))
            ) {
                throw new WalletException(__('wallet.errors.code_2fa'));
            }

            $amount = $request->input('amount', '');
            if (!is_numeric($amount)) {
                throw new WalletException(__('wallet.errors.amount_invalid'));
            }

            $result = app(BalanceTransferService::class)->transfer($sender, $recipient, (float) $amount);

            return __('wallet.transfer.success', [
                ':amount' => $this->money($result['amount']),
                ':name' => $recipient->name,
            ]);
        });
    }

    /** @throws WalletException */
    private function resolveRecipient(string $input): User
    {
        $resolver = new AccountRecipientResolver();
        $normalized = $resolver->normalize($input);
        $user = $normalized !== null ? $resolver->resolve($normalized) : null;

        if (!$user instanceof User || $user->isTemporary()) {
            throw new WalletException(__('wallet.errors.recipient_not_found'));
        }

        return $user;
    }

    /** @param callable(): string $action returns the success message */
    private function run(callable $action): Response
    {
        try {
            $message = $action();
        } catch (WalletException $e) {
            return $this->fail($e->getMessage(), 422);
        } catch (TooManyRequestsException) {
            return $this->fail(__('wallet.errors.too_many'), 429);
        } catch (Throwable $e) {
            logs()->error('wallet.action_failed', ['error' => $e->getMessage()]);

            return $this->fail(__('def.unknown_error'), 500);
        }

        $this->toast($message, 'success');

        return $this->success($message);
    }

    private function fail(string $message, int $status): Response
    {
        $this->toast($message, 'error');

        return $this->error($message, $status);
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2, '.', ' ') . ' ' . config('lk.currency_view', '');
    }
}
