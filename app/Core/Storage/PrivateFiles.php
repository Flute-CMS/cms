<?php

declare(strict_types = 1);

namespace Flute\Core\Storage;

use Exception;
use finfo;
use Flute\Core\Storage\Contracts\StorageDisk;
use Flute\Core\Support\FileUploader;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Files not everyone may see: kept on the `private` disk outside the web root, handed out only by a controller.
 * No download-by-path route: a module's controller checks access, then calls {@see respond()}.
 */
final class PrivateFiles
{
    public const DISK = 'private';

    /**
     * Private files kept in the S3 bucket whatever driver the private disk has, for a module that lets the owner
     * send its files off the server: a row naming this disk keeps pointing at the bucket after the owner moves `private`.
     */
    public const REMOTE_DISK = 'private_remote';

    /** How long a link signed by a remote backend lives. */
    private const LINK_SECONDS = 60;

    private const SNIFF_BYTES = 8192;

    public function __construct(
        private readonly StorageManager $storage,
        private readonly FileUploader $uploader,
    ) {
    }

    public function disk(): StorageDisk
    {
        return $this->storage->disk(self::DISK);
    }

    /**
     * Stores an upload as it came; an image must first go through FileUploader::sanitizeImage().
     *
     * @throws Exception an executable name, an empty or oversized file, a path outside the disk
     */
    public function store(UploadedFile $file, string $path, int $maxSizeMb): void
    {
        $this->uploader->assertStorable($file, $maxSizeMb);

        $source = fopen($file->getPathname(), 'rb');
        if ($source === false) {
            throw new Exception('The upload could not be read.');
        }

        try {
            if (!$this->disk()->writeStream($path, $source)) {
                throw new Exception('The file could not be stored.');
            }
        } finally {
            fclose($source);
        }
    }

    /**
     * Send a private file. **The caller has already checked that this viewer may read it.**
     *
     * The type comes from the content, never the name: only allow-listed images are sent as themselves, everything else downloads.
     */
    public function respond(string $path, string $downloadName, bool $inline = false): Response
    {
        $disk = $this->disk();

        try {
            $link = $disk->temporaryUrl($path, self::LINK_SECONDS, $inline ? null : $downloadName);
            if ($link !== null) {
                return self::guarded(new RedirectResponse($link));
            }

            $stream = $disk instanceof LocalStorageDisk && !$disk->contains($path) ? null : $disk->readStream($path);
            $size = $stream === null ? null : $disk->size($path);
        } catch (InvalidArgumentException) {
            $stream = null;
            $size = null;
        }

        if (!is_resource($stream)) {
            return self::guarded(new Response('', Response::HTTP_NOT_FOUND));
        }

        $head = (string) fread($stream, self::SNIFF_BYTES);
        $type = (string) ( new finfo(FILEINFO_MIME_TYPE) )->buffer($head);
        $image = in_array($type, FileUploader::IMAGE_MIME_TYPES, true);

        $response = new StreamedResponse(static function () use ($stream, $head): void {
            echo $head;
            // Not fpassthru(): into an output buffer (`output_buffering` of php.ini) it hands the whole file at once.
            while (!feof($stream) && ( $chunk = fread($stream, 65_536) ) !== false) {
                echo $chunk;
            }
            fclose($stream);
        });
        $response->headers->set('Content-Type', $image ? $type : 'application/octet-stream');
        $response->headers->set('Content-Disposition', self::disposition($downloadName, $image && $inline));
        if ($size !== null) {
            $response->headers->set('Content-Length', (string) $size);
        }

        return self::guarded($response);
    }

    /** Remove everything a module keeps under `$area` (its own directory, never the disk root). */
    public function purge(string $area): bool
    {
        try {
            return $this->disk()->deleteDirectory($area);
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** A Content-Disposition header for a name that came from anywhere: control characters, quotes and folders are dropped. */
    public static function disposition(string $downloadName, bool $inline = false): string
    {
        return HeaderUtils::makeDisposition(
            $inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
            self::name($downloadName),
            self::name($downloadName, ascii: true),
        );
    }

    public static function guarded(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");

        return $response;
    }

    private static function name(string $name, bool $ascii = false): string
    {
        $name = (string) preg_replace('/[\x00-\x1F\x7F"]+/', '', basename(str_replace('\\', '/', $name)));
        if ($ascii) {
            $name = (string) preg_replace('/[^\x20-\x7E]|%/', '_', $name);
        }

        return trim($name) === '' ? 'file' : $name;
    }
}
