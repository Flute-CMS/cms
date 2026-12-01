<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Storage\StorageManager;
use Flute\Core\Support\FileUploader;
use Flute\Tests\Support\FluteTestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;

final class FileUploaderConstantsTest extends FluteTestCase
{
    public function test_getTargetDirectory_resolves_uploads_dir_under_public(): void
    {
        $base = '/tmp/flute-uploader-const/';

        $uploader = new ConstAwareFileUploader(new Filesystem(), new NullLogger(), $base);

        self::assertSame($base . 'public/assets/uploads', $uploader->getTargetDirectory());
    }

    public function test_getTargetDirectory_ends_with_canonical_uploads_path(): void
    {
        $base = '/var/www/flute/';

        $uploader = new ConstAwareFileUploader(new Filesystem(), new NullLogger(), $base);

        self::assertStringEndsWith('public/assets/uploads', $uploader->getTargetDirectory());
    }
}

final class ConstAwareFileUploader extends FileUploader
{
    public function __construct(
        Filesystem $filesystem,
        NullLogger $logger,
        private readonly string $testBasePath,
        ?StorageManager $storage = null,
    ) {
        parent::__construct($filesystem, $logger, $storage);
    }

    protected function basePath(): string
    {
        return rtrim(str_replace('\\', '/', $this->testBasePath), '/') . '/';
    }
}
