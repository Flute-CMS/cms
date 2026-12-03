<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Processors;

use Flute\Core\Http\CspNonce;
use Flute\Core\Listeners\HeadersListener;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Omnipay\Common\Message\RedirectResponseInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns an Omnipay redirect into an HTTP response: a GET redirect becomes a 302, anything else an auto-submitting form.
 */
class RedirectResponder
{
    /**
     * @throws PaymentException When a GET redirect has an empty URL.
     */
    public function respond(RedirectResponseInterface $response): Response
    {
        if ($response->getRedirectMethod() !== 'GET') {
            $url = (string) $response->getRedirectUrl();

            return response()->make($this->buildAutoSubmitForm($url, $response->getRedirectData() ?? []), 200, [
                'Content-Security-Policy' => HeadersListener::policy($url),
            ]);
        }

        $redirectUrl = $response->getRedirectUrl();
        if (empty($redirectUrl)) {
            throw new PaymentException('Gateway returned empty redirect URL');
        }

        return response()->redirect($redirectUrl);
    }

    /**
     * Build the self-submitting HTML form used for POST-redirect gateways. All values
     * are HTML-escaped (ENT_QUOTES, UTF-8).
     *
     * @param string $url    Form action URL.
     * @param array  $fields Hidden field name => value pairs.
     */
    public function buildAutoSubmitForm(string $url, array $fields): string
    {
        $escapedUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');

        $inputs = '';
        foreach ($fields as $k => $v) {
            $inputs .= sprintf(
                '<input type="hidden" name="%s" value="%s">',
                htmlspecialchars((string) $k, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'),
            );
        }

        return (
            '<!DOCTYPE html><html><body>'
            . '<form method="POST" action="'
            . $escapedUrl
            . '">'
            . $inputs
            . '</form><script'
            . CspNonce::attribute()
            . '>document.forms[0].submit()</script></body></html>'
        );
    }
}
