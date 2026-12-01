<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Sections\Downloads\PrivateFiles;
use Flute\Core\Modules\Sections\Fields\SettingsValidator;
use Flute\Core\Modules\Sections\Sections\Catalog\DownloadSection;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** «Download»: the file kept privately, handed out by a signed link, members-only when asked, replacements audited. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DownloadSectionTest extends IntegrationTestCase
{
    public function test_a_stored_file_is_served_by_a_signed_link_only(): void
    {
        $app = $this->bootApp('/');
        $admin = User::query()->orderBy('id')->fetchOne();
        self::assertInstanceOf(User::class, $admin);
        $files = $app->get(PrivateFiles::class);
        $store = static function (string $body, string $replaces = '') use ($files, $admin): array {
            $tmp = tempnam(sys_get_temp_dir(), 'dl');
            file_put_contents((string) $tmp, $body);

            return $files->store(
                $admin,
                new UploadedFile((string) $tmp, '../evil name.cfg', null, null, true),
                $replaces,
            );
        };
        $first = $store('bind "x" "+jump"');
        $second = $store('sensitivity 1.2', $first['id']);

        self::assertSame('evil name.cfg', $first['name'], 'no path from the client');
        self::assertStringNotContainsString('public', (string) $files->path($first['id']));
        $audit = db()
            ->select('action', 'entity_id', 'payload')
            ->from('audit_logs')
            ->where('entity', PrivateFiles::AUDIT_ENTITY)
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->fetchAll()[0];
        self::assertSame(['sections.download.replaced', $second['id']], [$audit['action'], $audit['entity_id']]);
        self::assertSame($first['id'], json_decode((string) $audit['payload'], true)['replaces']);

        try {
            ( new SettingsValidator() )->validate(['file' => '../../etc/passwd'], DownloadSection::fields());
            self::fail('a path is not a file id');
        } catch (\Flute\Core\Modules\Sections\Document\SectionDocumentException $e) {
            self::assertStringContainsString('invalid_file', $e->getMessage() . json_encode($e->errors));
        }

        $data = ( new DownloadSection() )->data(['file' => $second['id']], new SectionContext());
        self::assertSame(200, $this->fetch($app, (string) parse_url($data['link'], PHP_URL_PATH))->getStatusCode());
        $forged = (string) preg_replace(
            '/\.[a-f0-9]{32}$/',
            '.' . str_repeat('0', 32),
            (string) parse_url($data['link'], PHP_URL_PATH),
        );
        self::assertSame(404, $this->fetch($app, $forged)->getStatusCode());

        $members = ( new DownloadSection() )->data([
            'file' => $second['id'],
            'audience' => 'users',
        ], new SectionContext());
        self::assertSame(401, $this->fetch($app, (string) parse_url($members['link'], PHP_URL_PATH))->getStatusCode());
    }

    private function fetch(\Flute\Core\App $app, string $path): \Symfony\Component\HttpFoundation\Response
    {
        $request = FluteRequest::create($path, 'GET');
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }
}
