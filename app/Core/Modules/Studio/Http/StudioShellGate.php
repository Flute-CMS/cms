<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Http;

use Flute\Core\Http\CspNonce;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

/** Who gets the editor shell: a real navigation only, and a guest who asked for it is sent to sign in. */
final class StudioShellGate
{
    /**
     * The editor is a whole document, never a fragment: a script that fetches `?studio=1` to swap it into the site page
     * (an htmx link, the soft refresh after logging in) would paint the shell without its styles. Only a request that
     * names itself counts: `Sec-Fetch-Mode` is not `navigate` for a navigation a service worker passes on in Firefox.
     */
    public static function fetched(FluteRequest $request): bool
    {
        return $request->htmx()->isHtmxRequest() || $request->headers->get('X-Flute-Soft') === '1';
    }

    /** htmx follows `HX-Redirect`; a plain fetch sees a failed answer and the soft refresh falls back to navigating. */
    public static function navigate(Response $response, string $url): string
    {
        $response->setStatusCode(Response::HTTP_CONFLICT);
        $response->headers->set('HX-Redirect', $url);

        return '<!DOCTYPE html><a href="' . e($url) . '">' . e(__('studio.launcher.edit')) . '</a>';
    }

    /** A guest asked for the editor: the sign-in opens by itself, and signing in then reloads into the editor. */
    public static function loginPrompt(): string
    {
        return (
            '<script '
            . CspNonce::attribute()
            . '>addEventListener("load",function(){'
            . 'var b=document.querySelector(\'[data-modal-open="auth-modal"]\');if(b)b.click();});</script>'
        );
    }
}
