<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Ai\Capabilities\Support\Act;
use Flute\Core\Services\UserService;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ActScreenRightsTest extends FluteTestCase
{
    public function testAScreenHandlerChecksTheActingUsersRights(): void
    {
        require_once \BASE_PATH . 'tests/Support/isolated_app.php';
        require_once \BASE_PATH . 'app/Helpers/User.php';

        $user = $this->createMock(UserService::class);
        $user->method('can')->willReturnCallback(static fn(array $p): bool => $p === ['admin.allowed']);
        $GLOBALS['__isolated_services'] = [UserService::class => $user];

        $result = Act::screen(static fn(PageContext $c): ActionResult => ActionResult::make()->toast(
            ( $c->can('admin.allowed') ? 'yes' : 'no' ) . ( $c->can('admin.denied') ? 'yes' : 'no' ),
        ), []);

        self::assertSame('yesno', $result->operations()[0]['payload']['message']);
    }
}
