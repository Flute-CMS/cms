<?php

declare(strict_types = 1);

namespace Flute\Admin\Support;

use Flute\Admin\UI\PageContext;
use Flute\Core\Router\Middlewares\RequestIdMiddleware;
use Flute\Core\Services\AuditLogService;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

/**
 * Fail-soft: a failed audit write never breaks the mutation it records.
 */
final class AdminAuditRecorder
{
    /** @var list<string> */
    private const READ_ONLY_PREFIXES = [
        'open',
        'check',
        'refresh',
        'download',
        'test',
        'edit',
        'add',
        'ask',
        'pick',
    ];

    /**
     * Read-only wire calls (status polls, pickers, history) are never audited.
     *
     * @var list<string>
     */
    public const READ_ONLY_ACTIONS = [
        'status',
        'state',
        'icons',
        'links',
        'history',
    ];

    /** @var list<string> */
    private const MUTATING_CREATE_ACTIONS = [
        'create',
        'createbackup',
        'creategateway',
    ];

    /** @var list<string> */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'new_password',
        'current_password',
        'key',
        'plain',
        'secret',
        'token',
        '_token',
        'csrf',
        'api_key',
        'two_factor',
        'twofactor',
        'twoFactorCode',
        '2fa',
    ];

    /**
     * @param array<string,mixed>|null $payload
     */
    public function record(
        string $action,
        string $entity,
        string|int|null $entityId = null,
        ?array $payload = null,
    ): void {
        if (!function_exists('app')) {
            return;
        }

        try {
            app(AuditLogService::class)->record($action, $entity, $entityId, $this->envelope($payload));
        } catch (Throwable $e) {
            if (function_exists('logs')) {
                logs('security')->warning($action . ' audit hook failed: ' . $e->getMessage());
            }
        }
    }

    public function written(): int
    {
        if (!function_exists('app')) {
            return 0;
        }

        try {
            return app(AuditLogService::class)->written();
        } catch (Throwable) {
            return 0;
        }
    }

    public function recordAction(string $actionName, PageContext $ctx): void
    {
        if (!self::isMutatingAction($actionName)) {
            return;
        }

        $this->record('admin.action.' . $actionName, 'admin', null, [
            'page' => $this->currentPage(),
            'input' => $this->sanitizeInput($ctx->all()),
        ]);
    }

    /** The admin screen the action ran on: wire and surface calls post elsewhere, so the referer names it. */
    private function currentPage(): ?string
    {
        if (!function_exists('request')) {
            return null;
        }

        try {
            $request = request();
            $referer = (string) $request->headers->get('referer', '');
            $path =
                $referer !== '' && parse_url($referer, PHP_URL_HOST) === $request->getHost()
                    ? parse_url($referer, PHP_URL_PATH)
                    : $request->getPathInfo();

            return is_string($path) && str_starts_with($path, '/admin') && !str_starts_with($path, '/admin/ui/')
                ? $path
                : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param array<string,mixed>|null $payload
     *
     * @return array<string,mixed>|null
     */
    public function envelope(?array $payload): ?array
    {
        $requestId = $this->currentRequestId();
        if ($requestId === null && ( $payload === null || $payload === [] )) {
            return $payload;
        }

        return array_filter(
            ['request_id' => $requestId] + ( $payload ?? [] ),
            static fn(mixed $value): bool => $value !== null,
        );
    }

    public function currentRequestId(): ?string
    {
        if (!function_exists('request')) {
            return null;
        }

        try {
            $id = request()->attributes->get(RequestIdMiddleware::ATTRIBUTE);

            return is_string($id) && $id !== '' ? $id : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function isMutatingAction(string $actionName): bool
    {
        $lower = strtolower($actionName);
        if (in_array($lower, self::READ_ONLY_ACTIONS, true)) {
            return false;
        }

        foreach (self::READ_ONLY_PREFIXES as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                return false;
            }
        }

        if (str_starts_with($lower, 'create')) {
            return in_array($lower, self::MUTATING_CREATE_ACTIONS, true);
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $input
     *
     * @return array<array-key, mixed>
     */
    public function sanitizeInput(array $input): array
    {
        $sanitized = [];
        foreach ($input as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                $sanitized[$key] = '[redacted]';

                continue;
            }

            if ($value instanceof UploadedFile) {
                $sanitized[$key] = '[file]';

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizeInput($value);

                continue;
            }

            if (is_scalar($value) || $value === null) {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    private function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::SENSITIVE_KEYS as $sensitive) {
            // Substring match: driver settings arrive prefixed (settings__secretKey); an exact match leaked PSP credentials into the log.
            if (str_contains($lower, $sensitive)) {
                return true;
            }
        }

        return false;
    }
}
