<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Admin\UI\Action\ActionExecutor;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Modules\Auth\Wire\SocialSupplementSurface;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SocialSupplementThrottleTest extends IntegrationTestCase
{
    public function test_the_address_budget_is_spent_before_any_input_is_looked_at(): void
    {
        $app = $this->bootApp('/wire', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(FluteRequest::class)->server->set(
            'REMOTE_ADDR',
            '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254),
        );
        $surface = new SocialSupplementSurface();
        $invalid = PageContext::permissive(['login' => '']);

        // Capacity 5 x burst 3: fifteen answers about the input, then the refusal without one.
        for ($attempt = 1; $attempt <= 15; $attempt++) {
            self::assertSame(['flute:form.errors'], $this->events($surface, $invalid), 'attempt ' . $attempt);
        }

        $refused = ( new ActionExecutor() )->execute($surface->actions($invalid), 'complete', $invalid);

        self::assertSame(['flute:toast'], array_column($refused->operations(), 'event'));
        self::assertSame(__('auth.too_many_requests'), $refused->operations()[0]['payload']['message']);
    }

    /** @return list<string> */
    private function events(SocialSupplementSurface $surface, PageContext $context): array
    {
        return array_column(
            (new ActionExecutor())
                ->execute($surface->actions($context), 'complete', $context)
                ->operations(),
            'event',
        );
    }
}
