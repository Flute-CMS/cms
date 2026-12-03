<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Controllers;

use Flute\Core\Database\Entities\PasswordResetToken;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Illuminate\View\View;

class PasswordResetController extends BaseController
{
    public function getReset(FluteRequest $request): View
    {
        breadcrumb()->add(transConfig('app.name'), (string) url('/'))->add(__('auth.header.reset'));

        return view('flute::pages.reset');
    }

    public function getResetWithToken(FluteRequest $request, string $token): View
    {
        breadcrumb()->add(transConfig('app.name'), (string) url('/'))->add(__('auth.header.reset'));

        return view('flute::pages.reset-token', [
            'token' => $token,
            'valid' => self::usable($token),
        ]);
    }

    /** A used link is gone from the table, an old one has expired: either way the form could only fail. */
    public static function usable(string $token): bool
    {
        try {
            $row = auth()->checkPasswordResetToken($token);

            return $row instanceof PasswordResetToken && $row->expiry >= new \DateTimeImmutable();
        } catch (\Throwable) {
            return false;
        }
    }
}
