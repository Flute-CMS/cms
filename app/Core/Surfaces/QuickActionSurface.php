<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\UserData;
use Flute\Core\Surfaces\Values\Field;
use Flute\Core\Wire\Contracts\WireSurface;

/**
 * Runs module quick actions over a subject (a user, a player) outside the admin panel.
 *
 * Entries are rebuilt per request, so only what this viewer may do to the subject exists; the surface itself is open to all.
 */
final class QuickActionSurface implements WireSurface
{
    /** Fragment with the input form of an action that declares fields. */
    public const FORM = 'form';

    /** Fragment with the menu items of every action, for a menu that loads them when opened. */
    public const MENU = 'menu';

    /** The one modal of the public layout that forms and module fragments open in. */
    public const MODAL = 'flute-action-modal';

    /** @var callable(PageContext): list<array{action: QuickAction, run: callable(FluteRequest): mixed}> */
    private $entries;

    /** @var null|callable(): FluteRequest */
    private $request;

    /**
     * @param callable(PageContext): list<array{action: QuickAction, run: callable(FluteRequest): mixed}> $entries
     * @param null|callable(): FluteRequest $request
     */
    public function __construct(
        private readonly string $id,
        callable $entries,
        ?callable $request = null,
    ) {
        $this->entries = $entries;
        $this->request = $request;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function authorize(PageContext $context): bool
    {
        return true;
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();
        foreach (( $this->entries )($context) as $entry) {
            $action = $entry['action'];
            if (!$action->runs() || $registry->has($action->id)) {
                continue;
            }

            $run = $entry['run'];
            $request = $this->request ?? static fn(): FluteRequest => request();
            $registry->register(ActionDescriptor::make($action->id)
                ->requiresElevation($action->elevated)
                ->handler(static function (PageContext $ctx) use ($action, $run, $request): ActionResult {
                    [, $errors] = Field::check($action->fields, $ctx->all());
                    if ($errors !== []) {
                        return ActionResult::make()->validationErrors($errors);
                    }

                    $outcome = $run($request());
                    // Whatever a staff action did to the account or player, their profile shows it at once.
                    UserData::changed((int) $ctx->input('user', 0));
                    UserData::playersChanged((int) $ctx->input('player', 0));
                    if ($outcome instanceof ActionResult) {
                        return $outcome;
                    }

                    $result = ActionResult::make()
                        ->closeSurface(self::MODAL)
                        ->event('flute:redirect', ['soft' => true]);

                    return is_string($outcome) && $outcome !== '' ? $result->toast($outcome) : $result;
                }));
        }

        return $registry;
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        if ($fragmentId === self::MENU) {
            return $this->menu($context);
        }
        if ($fragmentId !== self::FORM) {
            return null;
        }

        foreach (( $this->entries )($context) as $entry) {
            $action = $entry['action'];
            if ($action->id !== $context->input('action') || !$action->runs() || $action->fields === []) {
                continue;
            }

            return (string) view('ui::partials.action-form', [
                'surface' => $this->id,
                'action' => $action,
                'params' => self::carried($context, $action),
            ]);
        }

        return null;
    }

    private function menu(PageContext $context): string
    {
        $actions = [];
        foreach (( $this->entries )($context) as $entry) {
            $actions[$entry['action']->id] ??= $entry['action'];
        }
        usort($actions, static fn(QuickAction $a, QuickAction $b): int => $a->order <=> $b->order);

        return (string) view('ui::partials.quick-action-menu', [
            'surface' => $this->id,
            'actions' => $actions,
            'params' => self::passed($context, ['action' => true, 'request_id' => true]),
        ]);
    }

    /**
     * Carries the opener's values into the form with a fresh `request_id` (32 hex) per drawn form, so a double send is told apart from two submissions.
     *
     * @return array<string, string>
     */
    public static function carried(PageContext $context, QuickAction $action): array
    {
        $taken = ['action' => true, 'request_id' => true];
        foreach ($action->fields as $field) {
            $taken[$field->name] = true;
        }

        return self::passed($context, $taken) + ['request_id' => bin2hex(random_bytes(16))];
    }

    /**
     * @param array<string, true> $taken
     * @return array<string, string>
     */
    private static function passed(PageContext $context, array $taken): array
    {
        $params = [];
        foreach ($context->all() as $key => $value) {
            if (
                is_string($key)
                && is_scalar($value)
                && !isset($taken[$key])
                && preg_match('/\A[a-z][a-z0-9_]{0,31}\z/', $key) === 1
            ) {
                $params[$key] = (string) $value;
            }
        }

        return $params;
    }
}
