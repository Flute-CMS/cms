<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Capabilities\Support;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\ElevationRequiredException;
use InvalidArgumentException;
use Throwable;

final class Act
{
    public const CONFIRM =
        'Confirm the login first: the screen asks for it too. By a key without a session this'
            . ' stays unavailable while the site asks for a confirmed login.';

    public static function elevated(?string $reason = null): void
    {
        try {
            app(ElevationService::class)->requireElevated($reason);
        } catch (ElevationRequiredException $e) {
            throw new InvalidArgumentException(self::CONFIRM, 0, $e);
        }
    }

    public static function by(): User
    {
        return user()->getCurrentUser() ?? throw new InvalidArgumentException('No signed-in account.');
    }

    /**
     * A `$refusals` exception or a required login confirmation comes back as InvalidArgumentException, so the
     * model reads it. `$words` phrases a refusal whose message alone does not say it.
     *
     * @template T
     * @template E of Throwable
     * @param callable(): T $work
     * @param list<class-string<E>> $refusals
     * @param (callable(E): string)|null $words
     * @return T
     */
    public static function run(
        callable $work,
        array $refusals = [],
        bool $elevated = false,
        ?callable $words = null,
    ): mixed {
        if ($elevated) {
            self::elevated();
        }

        try {
            return $work();
        } catch (ElevationRequiredException $e) {
            throw new InvalidArgumentException(self::CONFIRM, 0, $e);
        } catch (Throwable $e) {
            foreach ($refusals as $refusal) {
                if ($e instanceof $refusal) {
                    throw new InvalidArgumentException($words !== null ? $words($e) : $e->getMessage(), 0, $e);
                }
            }

            throw $e;
        }
    }

    /**
     * Goes through the screen's own handler so the write gets its checks and audit; form errors and error toasts
     * come back as one refusal.
     *
     * @param callable(PageContext): ActionResult $handler
     * @param array<string, mixed> $input
     * @throws InvalidArgumentException with the screen's refusals
     */
    public static function screen(callable $handler, array $input): ActionResult
    {
        $result = $handler(new PageContext($input, [], static fn(array $permissions): bool => user()->can(
            $permissions,
        )));
        $refused = [];

        foreach ($result->operations() as ['event' => $event, 'payload' => $payload]) {
            if ($event === 'flute:form.errors') {
                foreach ((array) ( $payload['errors'] ?? [] ) as $field => $message) {
                    $refused[] = $field . ': ' . implode(' ', (array) $message);
                }
            } elseif ($event === 'flute:toast' && ( $payload['type'] ?? '' ) === 'error') {
                $refused[] = (string) $payload['message'];
            }
        }

        if ($refused !== [] || !$result->isOk()) {
            throw new InvalidArgumentException($refused === [] ? 'Refused.' : implode('; ', $refused));
        }

        return $result;
    }

    /**
     * Field-keyed refusals as one sentence: `field: phrase; …`, a phrase key translated, a form-wide one unprefixed.
     *
     * @param array<array-key, mixed> $errors
     */
    public static function refusal(array $errors): string
    {
        $words = [];

        foreach ($errors as $field => $phrase) {
            $prefix = is_string($field) && $field !== '_form' ? $field . ': ' : '';
            $words[] = $prefix . __(is_scalar($phrase) ? (string) $phrase : (string) json_encode($phrase));
        }

        return implode('; ', $words);
    }
}
