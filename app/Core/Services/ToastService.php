<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Toast\Toast;
use Flute\Core\Toast\ToastBuilder;

class ToastService
{
    private const TOASTS_KEY = '_flute_toasts';

    private SessionService $session;

    public function __construct(SessionService $session)
    {
        $this->session = $session;
    }

    public function toast(): ToastBuilder
    {
        return new ToastBuilder($this);
    }

    public function addToast(Toast $toast): void
    {
        $toasts = $this->session->get(self::TOASTS_KEY, []);
        $toasts[] = $toast;
        $this->session->set(self::TOASTS_KEY, $toasts);
    }

    /**
     * @return Toast[]
     */
    public function getToasts(): array
    {
        if (!$this->shouldReadSession()) {
            return [];
        }

        $toasts = $this->session->get(self::TOASTS_KEY, []);
        $this->session->remove(self::TOASTS_KEY);

        return $toasts;
    }

    private function shouldReadSession(): bool
    {
        if ($this->session->isStarted() || session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }

        try {
            return request()->hasSessionCookie();
        } catch (\Throwable) {
            return false;
        }
    }
}
