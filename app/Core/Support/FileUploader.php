<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Exception;
use Flute\Core\Storage\PublicFiles;
use Flute\Core\Storage\StorageManager;
use Flute\Core\Support\Concerns\Uploads\HandlesImageUploads;
use Flute\Core\Support\Concerns\Uploads\HandlesZipUploads;
use Flute\Core\Support\Media\ImageVariants;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class FileUploader
{
    use HandlesImageUploads;
    use HandlesZipUploads;

    private const DEFAULT_ZIP_MAX_ENTRIES = 5000;

    private const DEFAULT_ZIP_MAX_TOTAL_SIZE = 250 * 1024 * 1024;

    private const DEFAULT_ZIP_MIN_COMPRESSION_RATIO = 0.001;

    private const TARGET_DIRECTORY = 'public/assets/uploads';

    public const IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    private string $targetDirectory;

    private Filesystem $filesystem;

    private LoggerInterface $logger;

    private ?StorageManager $storage;

    private ?PublicFiles $publicFiles = null;

    /** Regex fragments matched against a basename as `\.(frag)(\.|$)`. */
    private const DANGEROUS_EXTENSIONS = [
        'php',
        'phtml',
        'php3',
        'php4',
        'php5',
        'php7',
        'php8',
        'pht',
        'phpt',
        'phps',
        'phar',
        'exe',
        'sh',
        'bat',
        'cmd',
        'com',
        'scr',
        'vbs',
        'jsp',
        'asp',
        'aspx',
        'cgi',
        'pl',
        'py',
        'shtml',
        'svg',
        'htaccess',
        'htpasswd',
        'user\\.ini',
    ];

    public function __construct(
        Filesystem $filesystem,
        LoggerInterface $logger,
        ?StorageManager $storage = null,
    ) {
        $this->filesystem = $filesystem;
        $this->logger = $logger;
        $this->storage = $storage;
        $this->targetDirectory = self::TARGET_DIRECTORY;
    }

    public function publicFiles(): ?PublicFiles
    {
        if ($this->storage === null) {
            return null;
        }

        return $this->publicFiles ??= new PublicFiles($this->storage, $this->basePath() . 'public/');
    }

    private function persistToDisk(string $relativePath, string $localPath): void
    {
        $this->publicFiles()?->publish($relativePath, $localPath);
    }

    public function removeUploadedFile(?string $relativePath): void
    {
        if ($relativePath === null || $relativePath === '') {
            return;
        }

        if (str_starts_with($relativePath, 'assets/img/')) {
            return;
        }

        ImageVariants::delete($relativePath);
        $this->publicFiles()?->delete(ltrim($relativePath, '/'));

        $fullPath = $this->basePath() . 'public/' . $relativePath;
        $uploadsDir = realpath($this->getTargetDirectory());

        if ($uploadsDir === false) {
            return;
        }

        $realPath = realpath($fullPath);
        $uploadsDir = rtrim(str_replace('\\', '/', $uploadsDir), '/') . '/';
        $realPath = $realPath === false ? false : str_replace('\\', '/', $realPath);

        if ($realPath !== false && str_starts_with($realPath, $uploadsDir) && is_file($realPath)) {
            $this->filesystem->remove($realPath);
        }
    }

    /**
     * Writes bytes the caller already validated (a sanitized SVG, a cleaned sticker) as a new upload; nothing is checked here.
     * The name is ours (random hex + extension), never the client's.
     *
     * @mago-ignore analysis:mixed-method-access,mixed-operand — legacy untyped properties
     */
    public function putUpload(string $fileName, string $contents): string
    {
        if (preg_match('/^[a-f0-9]{32}\.(svg|png|jpg|gif|webp|webm|json)$/', $fileName) !== 1) {
            throw new Exception('Invalid upload name.');
        }

        $this->filesystem->mkdir($this->getTargetDirectory());
        $this->filesystem->dumpFile($this->getTargetDirectory() . '/' . $fileName, $contents);
        $this->persistToDisk('assets/uploads/' . $fileName, $this->getTargetDirectory() . '/' . $fileName);

        return 'assets/uploads/' . $fileName;
    }

    public function replaceUpload(string $freshName, string $targetName): void
    {
        $dir = $this->getTargetDirectory();
        $files = $this->publicFiles();

        foreach ([$freshName, $targetName] as $name) {
            if (
                $name !== basename($name)
                || !is_file($dir . '/' . $name) && !( $files?->exists('assets/uploads/' . $name) ?? false )
            ) {
                throw new Exception('Upload not found.');
            }
        }
        ImageVariants::delete('assets/uploads/' . $targetName);

        if (!is_file($dir . '/' . $freshName)) {
            if ($files === null || !$files->move('assets/uploads/' . $freshName, 'assets/uploads/' . $targetName)) {
                throw new Exception('Upload not found.');
            }
            $this->filesystem->remove($dir . '/' . $targetName);

            return;
        }

        $this->filesystem->rename($dir . '/' . $freshName, $dir . '/' . $targetName, true);
        $files?->forget('assets/uploads/' . $targetName);
        $this->persistToDisk('assets/uploads/' . $targetName, $dir . '/' . $targetName);
    }

    public function getTargetDirectory(): string
    {
        return $this->basePath() . $this->targetDirectory;
    }

    protected function basePath(): string
    {
        $basePath = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 3) . DIRECTORY_SEPARATOR;

        return rtrim((string) $basePath, DIRECTORY_SEPARATOR . '/') . DIRECTORY_SEPARATOR;
    }

    /**
     * The checks every stored upload passes, whatever its kind: no executable or
     * server-config name, not empty, not above the limit.
     *
     * @throws Exception
     */
    public function assertStorable(UploadedFile $file, int $maxSizeMb): void
    {
        $this->validateOriginalName($file->getClientOriginalName());
        $this->validateFileSize($file, $maxSizeMb);
    }

    private function validateOriginalName(string $originalName): void
    {
        $originalName = str_replace("\0", '', $originalName);

        $pattern = '/\.(' . implode('|', self::DANGEROUS_EXTENSIONS) . ')(\.|$)/i';
        if (preg_match($pattern, $originalName)) {
            throw new Exception('Suspicious file extension detected.');
        }
    }

    private function validateFileSize(UploadedFile $file, int $maxSize): void
    {
        $fileSize = $file->getSize();
        $maxSizeBytes = $this->convertMegabytesToBytes($maxSize);

        if ($fileSize === false || $fileSize === 0 || $fileSize > $maxSizeBytes) {
            throw new Exception('File size exceeds the maximum limit of ' . $maxSize . ' MB.');
        }
    }

    /**
     * @param float $megabytes Size in megabytes
     * @return int Size in bytes
     */
    private function convertMegabytesToBytes(float $megabytes): int
    {
        return (int) round($megabytes * 1024 * 1024);
    }
}
