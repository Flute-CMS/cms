<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\SessionService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Support\Fixtures\TestableRedirectResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class RedirectResponseTest extends FluteTestCase
{
    public function test_back_url_rejects_protocol_relative_external_and_same_host_different_port(): void
    {
        $response = $this->responseForHost('https://cms.test:443');

        self::assertSame('/', $response->sanitize('//evil.test/path'));
        self::assertSame('/', $response->sanitize('/\\evil.test/path'));
        self::assertSame('/', $response->sanitize("/\t/evil.test/path"));
        self::assertSame('/', $response->sanitize('https://evil.test/path'));
        self::assertSame('/', $response->sanitize('https://cms.test:444/admin'));
        self::assertSame('/admin/users?tab=roles', $response->sanitize('/admin/users?tab=roles'));
        self::assertSame('https://cms.test/admin', $response->sanitize('https://cms.test/admin'));
    }

    public function test_back_applies_sanitized_target_status_and_headers(): void
    {
        $request = FluteRequest::create(
            'https://cms.test/current',
            'GET',
            [],
            [],
            [],
            [
                'HTTP_REFERER' => '//evil.test/phish',
            ],
        );
        $response = new TestableRedirectResponse(
            $request,
            $this->createStub(SessionService::class),
            $this->createStub(RouterInterface::class),
            '/current',
        );

        $response->back(303, ['X-Test' => 'yes']);

        self::assertSame('/', $response->getTargetUrl());
        self::assertSame(303, $response->getStatusCode());
        self::assertSame('yes', $response->headers->get('X-Test'));
    }

    public function test_uploaded_files_are_removed_from_nested_flashed_input(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'flute-upload-');
        file_put_contents($tmpFile, 'avatar');

        $uploadedFile = new UploadedFile($tmpFile, 'avatar.png', 'image/png', null, true);
        $response = $this->responseForHost('https://cms.test');

        $cleaned = $response->stripFiles([
            'name' => 'Ada',
            'avatar' => $uploadedFile,
            'profile' => [
                'bio' => 'engineer',
                'gallery' => [
                    $uploadedFile,
                    'cover' => $uploadedFile,
                ],
            ],
        ]);

        self::assertSame(
            [
                'name' => 'Ada',
                'profile' => [
                    'bio' => 'engineer',
                    'gallery' => [],
                ],
            ],
            $cleaned,
        );
    }

    public function test_with_input_strips_uploaded_files_before_flashing_session_state(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'flute-upload-');
        file_put_contents($tmpFile, 'avatar');

        $uploadedFile = new UploadedFile($tmpFile, 'avatar.png', 'image/png', null, true);
        $request = FluteRequest::create('https://cms.test/profile', 'POST', [
            'name' => 'Ada',
            'profile' => [
                'avatar' => $uploadedFile,
                'bio' => 'engineer',
            ],
        ]);
        $session = $this->createMock(SessionService::class);
        $flashed = [];
        $session
            ->expects($this->exactly(2))
            ->method('set')
            ->willReturnCallback(static function (string $key, mixed $value) use (&$flashed): void {
                $flashed[$key] = $value;
            });

        $response = new TestableRedirectResponse(
            $request,
            $session,
            $this->createStub(RouterInterface::class),
            '/profile',
        );

        $response->withInput();

        self::assertSame('Ada', $flashed['__input_name']);
        self::assertSame(['bio' => 'engineer'], $flashed['__input_profile']);
        self::assertFalse($this->containsUploadedFile($flashed));
    }

    private function containsUploadedFile(mixed $value): bool
    {
        if ($value instanceof UploadedFile) {
            return true;
        }

        if (!is_array($value)) {
            return false;
        }

        foreach ($value as $nested) {
            if ($this->containsUploadedFile($nested)) {
                return true;
            }
        }

        return false;
    }

    private function responseForHost(string $url): TestableRedirectResponse
    {
        return new TestableRedirectResponse(
            FluteRequest::create($url . '/current'),
            $this->createStub(SessionService::class),
            $this->createStub(RouterInterface::class),
            '/current',
        );
    }
}
