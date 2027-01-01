<?php

declare(strict_types = 1);

namespace Flute\Core\Wire;

use Flute\Admin\UI\Action\ActionExecutor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Events\EventSerializer;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Authorization\ElevationClass;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Http\WriteGuard;
use LogicException;

/**
 * Thin facade that wires the SHARED wire engine to the public container.
 *
 * Reuses the admin side's ActionExecutor and EventSerializer; only handler resolution and the step-up guard go through the container.
 */
final class WireEngine
{
    /** Request header of a client that can read the events from the body: `X-Wire-Accept: body`. */
    public const ACCEPT_HEADER = 'X-Wire-Accept';

    /** Response header that says where the events are: `X-Wire-Events: body`. */
    public const EVENTS_HEADER = 'X-Wire-Events';

    /** nginx gives all headers of an answer 4 KiB by default, and cookies, CSP and the rest already take over 2 of them. */
    private const HEADER_LIMIT = 1024;

    public static function events(): EventSerializer
    {
        return new EventSerializer();
    }

    /**
     * Events ride in HX-Trigger, or in the body when they outgrow a header and the client reads bodies. Navigation stays in headers.
     *
     * @return array{string, array<string, string>} body and headers of a 200 response
     */
    public static function answer(ActionResult $result, bool $bodyAccepted): array
    {
        $headers = self::events()->toHeaders($result);
        $trigger = $headers['HX-Trigger'] ?? '';

        if (!$bodyAccepted || strlen($trigger) <= self::HEADER_LIMIT) {
            return ['', $headers];
        }

        unset($headers['HX-Trigger']);

        return [
            $trigger,
            $headers
                + [
                    'Content-Type' => 'application/json',
                    self::EVENTS_HEADER => 'body',
                    'HX-Reswap' => 'none',
                ],
        ];
    }

    /**
     * Executor resolving handlers and the elevation guard via the container; works without one (unit tests).
     */
    public static function executor(bool $staff = false): ActionExecutor
    {
        if (!function_exists('app')) {
            return new ActionExecutor();
        }

        return new ActionExecutor(
            static function (string $class): callable {
                $handler = app($class);

                if (!is_callable($handler)) {
                    throw new LogicException(sprintf('Wire action handler "%s" is not invokable.', $class));
                }

                return $handler;
            },
            static function (
                ?string $reason = null,
                ElevationClass $class = ElevationClass::Strict,
                ?int $account = null,
            ): void {
                app(ElevationService::class)->requireElevated($reason, $class, $account);
            },
            static function (object $record, string $ability, ?string $fallback): void {
                app(AdminAuthorization::class)->authorizeRecord($record, $ability, $fallback);
            },
            // A visitor's own step (a login, a cart line) is not a staff action.
            auditsOpenActions: $staff,
            writeGuard: app(WriteGuard::class),
        );
    }
}
