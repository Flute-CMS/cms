<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Toast\ToastBuilder;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;

class FlashService implements FlashBagInterface
{
    public const SUCCESS_TYPE = 'success', ERROR_TYPE = 'error', WARNING_TYPE = 'warning', INFO_TYPE = 'info';

    private SessionService $session;

    private ?FlashBagInterface $flashBag = null;

    private ToastService $toastService;

    public function __construct(SessionService $session, ToastService $toastService)
    {
        $this->session = $session;
        $this->toastService = $toastService;
    }

    public function toast(): ToastBuilder
    {
        return $this->toastService->toast();
    }

    public function add(string $type, mixed $message): void
    {
        $this->getFlashBagForWrite()->add($type, $message);
    }

    public function success(mixed $message): static
    {
        $this->getFlashBagForWrite()->add(self::SUCCESS_TYPE, $message);

        return $this;
    }

    public function error(mixed $message): static
    {
        $this->getFlashBagForWrite()->add(self::ERROR_TYPE, $message);

        return $this;
    }

    public function warning(mixed $message): static
    {
        $this->getFlashBagForWrite()->add(self::WARNING_TYPE, $message);

        return $this;
    }

    public function info(mixed $message): static
    {
        $this->getFlashBagForWrite()->add(self::INFO_TYPE, $message);

        return $this;
    }

    public function set(string $type, string|array $messages): void
    {
        $this->getFlashBagForWrite()->set($type, $messages);
    }

    public function peek(string $type, array $default = []): array
    {
        return $this->getFlashBagForRead()?->peek($type, $default) ?? $default;
    }

    public function peekAll(): array
    {
        return $this->getFlashBagForRead()?->peekAll() ?? [];
    }

    public function get(string $type, array $default = []): array
    {
        return $this->getFlashBagForRead()?->get($type, $default) ?? $default;
    }

    public function all(): array
    {
        return $this->getFlashBagForRead()?->all() ?? [];
    }

    public function setAll(array $messages): void
    {
        $this->getFlashBagForWrite()->setAll($messages);
    }

    public function has(string $type): bool
    {
        return $this->getFlashBagForRead()?->has($type) ?? false;
    }

    public function keys(): array
    {
        return $this->getFlashBagForRead()?->keys() ?? [];
    }

    public function getName(): string
    {
        return $this->getFlashBagForRead()?->getName() ?? 'flashes';
    }

    public function initialize(array &$array): void
    {
        $this->getFlashBagForWrite()->initialize($array);
    }

    public function getStorageKey(): string
    {
        return $this->getFlashBagForRead()?->getStorageKey() ?? '_sf2_flashes';
    }

    public function clear(): mixed
    {
        return $this->getFlashBagForRead()?->clear() ?? [];
    }

    private function getFlashBagForRead(): ?FlashBagInterface
    {
        if (!$this->shouldReadSession()) {
            return null;
        }

        return $this->flashBag ??= $this->session->getFlashBag();
    }

    private function getFlashBagForWrite(): FlashBagInterface
    {
        return $this->flashBag ??= $this->session->getFlashBag();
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
