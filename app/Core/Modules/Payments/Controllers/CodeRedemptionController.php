<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Controllers;

use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Services\CodeRedemption;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** The page of a code gateway: buy a code in the gateway's frame, type it, get the balance. */
class CodeRedemptionController extends BaseController
{
    #[Get('/lk/code/{gateway}', middleware: ['auth', 'site_mode:balance'])]
    public function show(string $gateway): Response
    {
        $codes = app(CodeRedemption::class);
        $row = PaymentGateway::findOne(['adapter' => $gateway]);
        $driver = $codes->driver($row);
        if ($driver === null || !$row instanceof PaymentGateway) {
            return $this->errors()->notFound();
        }

        try {
            $shop = $driver->codeShop(payments()->gateways()->context($row));
        } catch (Throwable) {
            $shop = null;
        }

        return response()->view('flute::pages.lk.code', ['gateway' => $row, 'shop' => $shop]);
    }

    #[Post('/lk/code/{gateway}', middleware: ['auth', 'site_mode:balance', 'throttle:ip,10,60'])]
    public function redeem(string $gateway): Response
    {
        $codes = app(CodeRedemption::class);
        $row = PaymentGateway::findOne(['adapter' => $gateway]);
        if ($codes->driver($row) === null || !$row instanceof PaymentGateway) {
            return $this->errors()->notFound();
        }

        try {
            $invoice = $codes->redeem($row, (string) request()->input('code', ''));
            toast()->success(__('lk_code.credited'))->push();

            return response()->redirect(url('/lk/success', ['invoice' => $invoice->transactionId])->get());
        } catch (PaymentException $e) {
            toast()->error($e->getMessage())->push();
        } catch (Throwable $e) {
            logs()->error('payments.code.failed', ['gateway' => $gateway, 'error' => $e::class]);
            toast()->error(__('def.unknown_error'))->push();
        }

        return response()->redirect(CodeRedemption::pageUrl($gateway));
    }
}
