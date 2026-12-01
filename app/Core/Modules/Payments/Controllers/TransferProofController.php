<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Controllers;

use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Review\TransferReviews;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Storage\PrivateFiles;
use Flute\Core\Support\BaseController;
use Throwable;

/** The payer's «I paid» with the proof, and the proof itself for the payer, staff and a signed bot link. */
class TransferProofController extends BaseController
{
    /** How long a link handed to a messenger stays readable. */
    public const LINK_SECONDS = 86400;

    #[Post('/payment/{transaction}/proof', middleware: ['site_mode:balance', 'throttle:ip,10,60'])]
    public function submit(string $transaction): \Symfony\Component\HttpFoundation\Response
    {
        $invoice = PaymentInvoice::findOne(['transactionId' => $transaction]);
        if (!$invoice instanceof PaymentInvoice) {
            return $this->errors()->notFound();
        }
        if (!PaymentsViewController::canOpen($invoice)) {
            return user()->isLoggedIn() ? $this->errors()->forbidden() : $this->errors()->unauthorized();
        }
        $gateway = PaymentGateway::findOne(['adapter' => $invoice->gateway]);

        try {
            if (!$gateway instanceof PaymentGateway) {
                throw new PaymentException(__('lk.transfer.closed'));
            }
            app(TransferReviews::class)->submit($invoice, $gateway, request()->files->get('proof'));
            toast()->success(__('lk.transfer.sent'))->push();
        } catch (PaymentException $e) {
            toast()->error($e->getMessage())->push();
        } catch (Throwable $e) {
            logs()->error('payments.proof.failed', ['transaction' => $transaction, 'error' => $e::class]);
            toast()->error(__('def.unknown_error'))->push();
        }

        return response()->redirect(url('/payment/' . $invoice->transactionId)->get());
    }

    #[Get('/payment/{transaction}/proof', middleware: 'site_mode:balance')]
    public function show(string $transaction): \Symfony\Component\HttpFoundation\Response
    {
        $invoice = PaymentInvoice::findOne(['transactionId' => $transaction]);
        $proof = $invoice instanceof PaymentInvoice ? TransferReviews::proof($invoice) : null;
        if ($proof === null) {
            return $this->errors()->notFound();
        }

        $signed = self::validSignature(
            $transaction,
            (int) request()->query->get('e', 0),
            (string) request()->query->get('s', ''),
        );
        if (!$signed && !PaymentsViewController::canOpen($invoice) && !user()->can(TransferReviews::PERMISSION)) {
            return user()->isLoggedIn() ? $this->errors()->forbidden() : $this->errors()->unauthorized();
        }

        return app(PrivateFiles::class)->respond(
            $proof['path'],
            'proof-' . $transaction . ( $proof['pdf'] ? '.pdf' : '.jpg' ),
            inline: !$proof['pdf'],
        );
    }

    /** An address a messenger's servers may fetch the proof from for a day — only staff get it. */
    public static function signedUrl(string $transaction): string
    {
        $expires = time() + self::LINK_SECONDS;

        return (
            url('/payment/' . $transaction . '/proof')->get()
            . '?'
            . http_build_query(['e' => $expires, 's' => self::signature($transaction, $expires)])
        );
    }

    private static function validSignature(string $transaction, int $expires, string $signature): bool
    {
        return $signature !== ''
        && $expires >= time()
        && hash_equals(self::signature($transaction, $expires), $signature);
    }

    private static function signature(string $transaction, int $expires): string
    {
        return hash_hmac('sha256', 'payment-proof|' . $transaction . '|' . $expires, AuthenticationService::hmacKey());
    }
}
