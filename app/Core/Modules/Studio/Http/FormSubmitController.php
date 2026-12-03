<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Http;

use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Moderation\ContentGate;
use Flute\Core\Moderation\Exceptions\ContentBlockedException;
use Flute\Core\Moderation\Exceptions\ContentRateLimitedException;
use Flute\Core\Moderation\Exceptions\WriteRestrictedException;
use Flute\Core\Modules\Studio\Components\Forms\FormBlock;
use Flute\Core\Modules\Studio\Components\Forms\FormDelivery;
use Flute\Core\Modules\Studio\Components\Forms\FormFields;
use Flute\Core\Modules\Studio\Components\Forms\FormInput;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * A visitor's answer to a `data-lx-form` in a published block. The fields are the ones the block renders for this
 * visitor; whatever else the request carries is dropped. Answers JSON: `{ok, message}` or `{ok: false, errors, message}`.
 */
final class FormSubmitController extends BaseController
{
    public const ROUTE = '/_sections/form';

    /** Never typed by a person: the behaviour adds it hidden, a bot fills it. */
    public const TRAP = '_lx_trap';

    public const SITE_PER_HOUR = 60;

    private const SCOPE = 'studio.forms';

    public function __construct(
        private readonly FormBlock $blocks,
        private readonly FormDelivery $delivery,
        private readonly ContentGate $gate,
    ) {
    }

    /** @mago-ignore analysis:non-existent-class — Symfony HttpFoundation sits outside the analysed sources */
    #[Route(
        uri: self::ROUTE . '/{kind}/{key}/{block}/{form}',
        methods: ['POST'],
        name: 'studio.form',
        where: [
            'kind' => 'page|zone',
            'key' => '[a-z0-9.-]{1,80}',
            'block' => '[A-Za-z0-9_-]{1,40}',
            'form' => '[a-z][a-z0-9_-]{0,39}',
        ],
        middleware: ['throttle:ip,8,600'],
    )]
    public function submit(string $kind, string $key, string $block, string $form): JsonResponse
    {
        $where = $this->blocks->render($kind, $key, $block);
        $fields = $where === null ? null : FormFields::of($where['html'], $form);

        if ($where === null || $fields === null || $fields['fields'] === []) {
            return $this->answer(404, 'gone');
        }

        $input = request()->request->all();

        if (is_string($input[self::TRAP] ?? null) && $input[self::TRAP] !== '') {
            return $this->answer(200, 'done');
        }

        $checked = FormInput::check($fields['fields'], $input);

        if ($checked['errors'] !== []) {
            return $this->refused($checked['errors']);
        }

        if ($checked['total']) {
            return $this->answer(422, 'too_long_total');
        }

        try {
            $values = $this->gate->admitMany(
                user()->getCurrentUser() ?? new User(),
                self::SCOPE,
                $checked['values'],
                paced: false,
            );
            throttler()->throttle([self::SCOPE, 'site'], self::SITE_PER_HOUR, 3600, force: true);
        } catch (ContentBlockedException $e) {
            return (
                $e->field !== null
                    ? $this->refused([$e->field => $e->getMessage()], translated: true)
                    : $this->answer(422, 'failed')
            );
        } catch (WriteRestrictedException $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()], 403);
        } catch (TooManyRequestsException|ContentRateLimitedException) {
            return $this->answer(429, 'busy');
        }

        $this->delivery->send($form, $fields, $values, $where, $block);

        return $this->answer(200, 'done');
    }

    private function answer(int $status, string $line): JsonResponse
    {
        return $this->json(['ok' => $status === 200, 'message' => __('studio.forms.' . $line)], $status);
    }

    /** @param array<string, string> $errors field => reason, or field => message when $translated */
    private function refused(array $errors, bool $translated = false): JsonResponse
    {
        return $this->json([
            'ok' => false,
            'message' => __('studio.forms.check'),
            'errors' => $translated
                ? $errors
                : array_map(static fn(string $why): string => __('studio.forms.field.' . $why), $errors),
        ], 422);
    }
}
