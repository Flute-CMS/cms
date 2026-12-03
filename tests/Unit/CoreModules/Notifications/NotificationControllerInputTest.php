<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Notifications {
    use Flute\Core\Modules\Notifications\Controllers\NotificationController;
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Support\FluteTestCase;
    use Symfony\Component\HttpFoundation\JsonResponse;

    final class NotificationControllerInputTest extends FluteTestCase
    {
        public function test_delete_rejects_non_numeric_id_without_touching_service(): void
        {
            $service = new NotificationControllerSpyService();
            $controller = new TestableNotificationController($service);

            $response = $controller->delete(new FluteRequest(), '12abc');

            self::assertSame(422, $response->getStatusCode());
            self::assertSame([], $service->deleted);
        }

        public function test_read_accepts_positive_integer_string_id(): void
        {
            $service = new NotificationControllerSpyService();
            $controller = new TestableNotificationController($service);

            $response = $controller->read(new FluteRequest(), '42');

            self::assertSame(200, $response->getStatusCode());
            self::assertSame([42], $service->viewed);
        }
    }

    final class TestableNotificationController extends NotificationController
    {
        public function __construct(
            private readonly NotificationControllerSpyService $service,
        ) {
        }

        public function json(array $data, int $status = 200): JsonResponse
        {
            return new JsonResponse($data, $status);
        }

        public function success($message = null, int $status = 200): JsonResponse
        {
            return new JsonResponse(['success' => $message], $status);
        }

        protected function notifications(): mixed
        {
            return $this->service;
        }
    }

    final class NotificationControllerSpyService
    {
        /** @var list<int> */
        public array $deleted = [];

        /** @var list<int> */
        public array $viewed = [];

        public function delete(int $id): void
        {
            $this->deleted[] = $id;
        }

        public function setViewed(int $id): void
        {
            $this->viewed[] = $id;
        }
    }
}
