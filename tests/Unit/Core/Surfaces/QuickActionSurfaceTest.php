<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Surfaces;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\UserCardAction;
use Flute\Core\Modules\Profile\UserCard;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\QuickActionSurface;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Surfaces\Values\Field;
use Flute\Core\Surfaces\Values\FragmentTarget;
use PHPUnit\Framework\TestCase;

final class QuickActionSurfaceTest extends TestCase
{
    private static function user(int $id): User
    {
        $user = new User();
        $user->id = $id;

        return $user;
    }

    /** @param \ArrayObject<int, array<string, mixed>> $handled */
    private static function probe(QuickAction $action, \ArrayObject $handled, mixed $outcome = 'Done'): UserCardAction
    {
        return new class($action, $handled, $outcome) implements UserCardAction {
            public function __construct(
                private readonly QuickAction $action,
                private readonly \ArrayObject $handled,
                private readonly mixed $outcome,
            ) {
            }

            public function getAction(User $subject, ?User $viewer): ?QuickAction
            {
                // Nobody acts on themselves, and a guest does not act at all.
                return $viewer === null || $viewer->id === $subject->id ? null : $this->action;
            }

            public function handle(User $subject, FluteRequest $request): mixed
            {
                $this->handled[] = ['user' => $subject->id] + $request->request->all();

                return $this->outcome;
            }
        };
    }

    /**
     * Mirrors the profile provider's surface, with the session and database replaced.
     * @param list<string> $granted
     * @param array<string, mixed> $post
     */
    private static function surface(
        SurfaceRegistry $registry,
        ?User $viewer,
        array $granted = [],
        array $post = [],
    ): QuickActionSurface {
        $card = new UserCard($registry);
        $can = static fn(string $permission): bool => in_array($permission, $granted, true);

        return new QuickActionSurface(
            UserCard::ACTIONS_SURFACE,
            static function (PageContext $ctx) use ($card, $viewer, $can): array {
                $subject = self::user((int) $ctx->input('user'));

                return array_map(
                    static fn(array $entry): array => [
                        'action' => $entry['action'],
                        'run' => static fn(FluteRequest $request): mixed => $entry['provider']->handle(
                            $subject,
                            $request,
                        ),
                    ],
                    $card->actions($subject, $viewer, $can),
                );
            },
            static fn(): FluteRequest => FluteRequest::create('/wire', 'POST', $post),
        );
    }

    private static function dispatch(
        QuickActionSurface $surface,
        string $name,
        array $input = ['user' => 1],
    ): ActionResult {
        $ctx = PageContext::permissive($input);
        $descriptor = $surface->actions($ctx)->get($name);
        self::assertNotNull($descriptor, 'action is not reachable');

        return $descriptor->run($ctx, static fn(string $class): callable => new $class());
    }

    public function test_action_runs_for_a_viewer_who_has_the_right(): void
    {
        $handled = new \ArrayObject();
        $registry = new SurfaceRegistry();
        $registry->add(
            SurfaceKeys::USER_CARD_ACTION,
            self::probe(new QuickAction('mod.warn', 'Warn', visibility: Audience::PUBLIC), $handled),
            permission: 'mod.warn',
        );

        $result = self::dispatch(self::surface($registry, self::user(2), ['mod.warn']), 'mod.warn');

        self::assertSame([['user' => 1]], $handled->getArrayCopy());
        self::assertContains(
            ['event' => 'flute:toast', 'payload' => ['message' => 'Done', 'type' => 'success']],
            $result->operations(),
        );
    }

    public function test_action_is_unreachable_without_the_right_or_when_it_does_not_apply_to_the_pair(): void
    {
        $handled = new \ArrayObject();
        $registry = new SurfaceRegistry();
        $registry->add(
            SurfaceKeys::USER_CARD_ACTION,
            self::probe(new QuickAction('mod.warn', 'Warn', visibility: Audience::PUBLIC), $handled),
            permission: 'mod.warn',
        );
        $registry->add(SurfaceKeys::USER_CARD_ACTION, self::probe(new QuickAction('mod.note', 'Note'), $handled));
        $ctx = PageContext::permissive(['user' => 1]);

        self::assertFalse(self::surface($registry, self::user(2))->actions($ctx)->has('mod.warn'), 'no permission');
        self::assertFalse(self::surface($registry, null, ['mod.warn'])->actions($ctx)->has('mod.warn'), 'guest');
        self::assertFalse(
            self::surface($registry, self::user(1), ['mod.warn'])->actions($ctx)->has('mod.warn'),
            'self',
        );
        self::assertFalse(self::surface($registry, self::user(2))->actions($ctx)->has('mod.note'), 'staff-only');
        self::assertTrue(self::surface($registry, self::user(2), ['admin.users'])->actions($ctx)->has('mod.note'));
        self::assertSame([], $handled->getArrayCopy());
    }

    public function test_sensitive_action_asks_to_confirm_the_login(): void
    {
        $registry = new SurfaceRegistry();
        $handled = new \ArrayObject();
        $registry->add(SurfaceKeys::USER_CARD_ACTION, self::probe(
            new QuickAction('mod.ban', 'Ban', elevated: true, visibility: Audience::PUBLIC),
            $handled,
        ));
        $registry->add(SurfaceKeys::USER_CARD_ACTION, self::probe(
            new QuickAction('mod.report', 'Report', visibility: Audience::PUBLIC),
            $handled,
        ));
        $ctx = PageContext::permissive(['user' => 1]);
        $actions = self::surface($registry, self::user(2))->actions($ctx);

        self::assertTrue($actions->get('mod.ban')->needsElevation($ctx));
        self::assertFalse($actions->get('mod.report')->needsElevation($ctx));
    }

    public function test_declared_input_is_validated_before_the_provider_runs(): void
    {
        $registry = new SurfaceRegistry();
        $handled = new \ArrayObject();
        $registry->add(SurfaceKeys::USER_CARD_ACTION, self::probe(
            new QuickAction(
                'mod.mute',
                'Mute',
                fields: [
                    new Field('reason', 'Reason', required: true, max: 20),
                    new Field('scope', 'Where', Field::SELECT, options: ['chat' => 'Chat', 'voice' => 'Voice']),
                ],
                visibility: Audience::PUBLIC,
            ),
            $handled,
        ));

        $bad = self::dispatch(
            self::surface($registry, self::user(2), post: ['scope' => 'everywhere']),
            'mod.mute',
            ['user' => 1, 'scope' => 'everywhere'],
        );
        self::assertFalse($bad->isOk());
        self::assertSame(['reason', 'scope'], array_keys($bad->operations()[0]['payload']['errors']));
        self::assertSame([], $handled->getArrayCopy());

        $post = ['reason' => 'spam', 'scope' => 'chat'];
        $ok = self::dispatch(self::surface($registry, self::user(2), post: $post), 'mod.mute', ['user' => 1] + $post);
        self::assertTrue($ok->isOk());
        self::assertSame([['user' => 1, 'reason' => 'spam', 'scope' => 'chat']], $handled->getArrayCopy());
    }

    public function test_every_drawn_form_is_issued_an_id_of_its_own_that_the_opener_cannot_set(): void
    {
        $context = PageContext::permissive([
            'user' => 1,
            'action' => 'mod.mute',
            'reason' => 'x',
            'request_id' => 'mine',
        ]);
        $action = new QuickAction('mod.mute', 'Mute', fields: [new Field('reason', 'Reason')]);

        $first = QuickActionSurface::carried($context, $action);
        self::assertSame(['user', 'request_id'], array_keys($first));
        self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $first['request_id']);
        self::assertNotSame($first['request_id'], QuickActionSurface::carried($context, $action)['request_id']);
    }

    public function test_a_numeric_query_key_is_not_carried(): void
    {
        $context = PageContext::permissive(['user' => 1, 0 => 'x']);
        $action = new QuickAction('mod.mute', 'Mute', fields: [new Field('reason', 'Reason')]);

        self::assertSame(['user', 'request_id'], array_keys(QuickActionSurface::carried($context, $action)));
    }

    public function test_a_fragment_address_carries_the_place_of_the_button_without_losing_its_own_keys(): void
    {
        $target = new FragmentTarget('bans', 'form', ['player' => 7, 'type' => 'ban']);

        self::assertSame('/wire?_surface=bans&_fragment=form&player=7&type=ban', $target->path());
        parse_str(
            (string) parse_url($target->path([
                'server_id' => 3,
                'message_id' => 'm-1',
                'player' => 99,
                '_surface' => 'other',
                '_fragment' => 'other',
            ]), PHP_URL_QUERY),
            $query,
        );
        self::assertSame(
            [
                '_surface' => 'bans',
                '_fragment' => 'form',
                'player' => '7',
                'type' => 'ban',
                'server_id' => '3',
                'message_id' => 'm-1',
            ],
            $query,
        );
    }

    public function test_a_link_or_fragment_action_posts_nothing_and_an_own_result_is_kept(): void
    {
        $registry = new SurfaceRegistry();
        $handled = new \ArrayObject();
        $own = ActionResult::make()->toast('Queued', 'info');
        $registry->add(SurfaceKeys::USER_CARD_ACTION, self::probe(
            new QuickAction(
                'clans.invite',
                'Invite',
                fragment: new FragmentTarget('clans', 'invite'),
                visibility: Audience::PUBLIC,
            ),
            $handled,
        ));
        $registry->add(SurfaceKeys::USER_CARD_ACTION, self::probe(
            new QuickAction('shop.gift', 'Gift', url: '/shop/gift/1', visibility: Audience::PUBLIC),
            $handled,
        ));
        $registry->add(SurfaceKeys::USER_CARD_ACTION, self::probe(
            new QuickAction('demo.rec', 'Record', visibility: Audience::PUBLIC),
            $handled,
            $own,
        ));
        $surface = self::surface($registry, self::user(2));
        $actions = $surface->actions(PageContext::permissive(['user' => 1]));

        self::assertFalse($actions->has('clans.invite'));
        self::assertFalse($actions->has('shop.gift'));
        self::assertSame($own, self::dispatch($surface, 'demo.rec'));
    }
}
