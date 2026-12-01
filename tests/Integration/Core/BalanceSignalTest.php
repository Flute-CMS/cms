<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Controllers\HeaderItemController;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\User;
use Flute\Core\Events\ResponseEvent;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Template\BalanceSignal;
use Flute\Core\Template\HeaderItems;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Response;

/** A ledger write for the viewer tells the page its balance moved; the header re-fetches only what is registered. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BalanceSignalTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $made = [];

    public function test_a_credit_for_the_viewer_adds_the_event_and_keeps_the_others(): void
    {
        $this->bootApp();
        $viewer = $this->user();
        $other = $this->user();
        user()->setCurrentUser($viewer, announce: false);

        user()->topup(5.0, $other, 'phpunit', 'topup');
        self::assertNull(
            $this->answer()->headers->get('HX-Trigger'),
            'someone else\'s balance is not the viewer\'s news',
        );

        user()->topup(5.0, $viewer, 'phpunit', 'topup');
        $events = json_decode((string) $this->answer('{"toast":{"text":"ok"}}')->headers->get('HX-Trigger'), true);
        self::assertSame(['toast' => ['text' => 'ok'], BalanceSignal::EVENT => []], $events);

        self::assertNull($this->answer()->headers->get('HX-Trigger'), 'one write, one signal');
    }

    public function test_only_a_registered_header_item_is_drawn_again(): void
    {
        $this->bootApp();
        $request = FluteRequest::create('/header/item', 'GET', ['view' => 'flute::layouts.app']);
        $response = ( new HeaderItemController() )->item($request, app(HeaderItems::class));

        self::assertSame('', $response->getContent());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    protected function tearDown(): void
    {
        foreach ($this->made as $id) {
            foreach (BalanceHistory::query()->where(['user_id' => $id])->fetchAll() as $entry) {
                $entry->delete();
            }
            User::findByPK($id)?->delete();
        }
        parent::tearDown();
    }

    private function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Signal';
        $user->email = 'phpunit_signal_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();
        $this->made[] = $user->id;

        return $user;
    }

    private function answer(?string $trigger = null): Response
    {
        $response = new Response('');
        if ($trigger !== null) {
            $response->headers->set('HX-Trigger', $trigger);
        }
        BalanceSignal::onResponse(new ResponseEvent($response));

        return $response;
    }
}
