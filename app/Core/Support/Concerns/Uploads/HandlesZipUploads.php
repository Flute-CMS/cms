<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Concerns\Uploads;

use Exception;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;
use ZipArchive;

trait HandlesZipUploads
{
    /**
     * @param int $maxSize Maximum file size in megabytes
     * @param list<string> $sanitizedByCaller otherwise refused extensions (`svg`) the caller rewrites
     *                                        through a sanitizer before storing
     * @return string|null Path to the uploaded file or null in case of an error
     */
    public function uploadZip(UploadedFile $file, int $maxSize, array $sanitizedByCaller = []): ?string
    {
        $safeFilename = bin2hex(random_bytes(16));
        $extension = $file->guessExtension();

        $allowedMimeTypes = ['application/zip', 'application/x-zip-compressed', 'multipart/x-zip'];
        $allowedExtensions = ['zip'];

        $this->validateOriginalName($file->getClientOriginalName());

        if (
            $extension === null
            || !in_array($file->getMimeType(), $allowedMimeTypes, true)
            || !in_array($extension, $allowedExtensions, true)
        ) {
            throw new Exception('Invalid ZIP file type.');
        }

        $this->validateFileSize($file, $maxSize);

        $fileName = $safeFilename . '.' . $extension;
        $file->move($this->getTargetDirectory(), $fileName);

        $filePath = $this->getTargetDirectory() . '/' . $fileName;

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            $this->filesystem->remove($filePath);

            throw new Exception('Invalid ZIP file.');
        }

        $zip->close();

        try {
            $this->inspectZipArchive($filePath, [
                'max_total_size' => $this->convertMegabytesToBytes($maxSize),
                'reject_dangerous_extensions' => true,
                'sanitized_by_caller' => $sanitizedByCaller,
            ]);
        } catch (Throwable $e) {
            $this->filesystem->remove($filePath);

            throw $e;
        }

        return 'assets/uploads/' . $fileName;
    }

    /**
     * @param string $zipPath Path to the ZIP file
     * @param string $destination Directory to extract into
     * @return bool True on success
     */
    public function safeExtractZip(string $zipPath, string $destination, array $options = []): bool
    {
        $options['reject_dangerous_extensions'] ??= true;
        $this->inspectZipArchive($zipPath, $options);

        $zip = new ZipArchive();

        if ($zip->open($zipPath) !== true) {
            throw new Exception('Cannot open ZIP file.');
        }

        $realDestination = realpath($destination);
        if ($realDestination === false) {
            $zip->close();

            throw new Exception('Extraction destination does not exist.');
        }

        $skipped = (array) ( $options['skip_entries'] ?? [] );
        $entries = null;
        if ($skipped !== []) {
            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (!in_array($name, $skipped, true)) {
                    $entries[] = $name;
                }
            }
        }

        error_clear_last();
        $extracted = $entries === [] ? true : @$zip->extractTo($destination, $entries);
        $zip->close();

        if ($extracted !== true) {
            throw new Exception('ZIP extraction failed: ' . ( error_get_last()['message'] ?? 'unknown error' ));
        }

        return true;
    }

    /**
     * Inspect a ZIP archive before extraction or public storage.
     */
    public function inspectZipArchive(string $zipPath, array $options = []): void
    {
        $zip = new ZipArchive();

        if ($zip->open($zipPath) !== true) {
            throw new Exception('Cannot open ZIP file.');
        }

        $maxEntries = (int) ( $options['max_entries'] ?? self::DEFAULT_ZIP_MAX_ENTRIES );
        $maxTotalSize = (int) ( $options['max_total_size'] ?? self::DEFAULT_ZIP_MAX_TOTAL_SIZE );
        $minCompressionRatio = (float) ( $options['min_compression_ratio'] ?? self::DEFAULT_ZIP_MIN_COMPRESSION_RATIO );
        $rejectDangerousExtensions = (bool) ( $options['reject_dangerous_extensions'] ?? false );
        $allowedExtensions = $options['allowed_extensions'] ?? null;
        if (is_array($allowedExtensions)) {
            $allowedExtensions = array_map(static fn($ext) => strtolower((string) $ext), $allowedExtensions);
        }

        if ($zip->numFiles > $maxEntries) {
            $zip->close();

            throw new Exception('ZIP contains too many files.');
        }

        $totalSize = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            if ($entryName === false) {
                $zip->close();

                throw new Exception('Invalid ZIP entry.');
            }

            $normalized = str_replace('\\', '/', $entryName);
            $this->assertSafeZipEntryPath($normalized);

            $isDirectory = str_ends_with($normalized, '/');
            $extension = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));

            if (!$isDirectory && $allowedExtensions !== null && !in_array($extension, $allowedExtensions, true)) {
                $zip->close();

                throw new Exception('ZIP contains unsupported file type.');
            }

            if (
                !$isDirectory
                && $rejectDangerousExtensions
                && $this->hasDangerousExtension($normalized, (array) ( $options['sanitized_by_caller'] ?? [] ))
            ) {
                $zip->close();

                throw new Exception('ZIP contains dangerous file type.');
            }

            if ($this->isZipSymlink($zip, $i)) {
                $zip->close();

                throw new Exception('ZIP contains a symbolic link.');
            }

            $stats = $zip->statIndex($i);
            if (!is_array($stats)) {
                $zip->close();

                throw new Exception('Invalid ZIP entry metadata.');
            }

            $size = (int) ( $stats['size'] ?? 0 );
            $compressedSize = (int) ( $stats['comp_size'] ?? 0 );
            $totalSize += $size;

            if ($totalSize > $maxTotalSize) {
                $zip->close();

                throw new Exception('ZIP extracted size exceeds the maximum limit.');
            }

            if ($size > 0 && ( $compressedSize <= 0 || ( $compressedSize / $size ) < $minCompressionRatio )) {
                $zip->close();

                throw new Exception('ZIP compression ratio is suspicious.');
            }
        }

        $zip->close();
    }

    /** extractTo() writes a link as a plain file today; refusing it keeps that from being relied on. */
    private function isZipSymlink(ZipArchive $zip, int $index): bool
    {
        $opsys = 0;
        $attributes = 0;

        return (
            $zip->getExternalAttributesIndex($index, $opsys, $attributes)
            && $opsys === ZipArchive::OPSYS_UNIX
            && ( ( $attributes >> 16 ) & 0o170000 ) === 0o120000
        );
    }

    private function zipArchiveEntryPathStaysInsideRoot(string $normalizedEntryPath): bool
    {
        $parts = array_values(array_filter(
            explode('/', $normalizedEntryPath),
            static fn(string $p): bool => $p !== '',
        ));

        $depth = 0;
        foreach ($parts as $part) {
            if ($part === '.') {
                continue;
            }
            if ($part === '..') {
                $depth--;
                if ($depth < 0) {
                    return false;
                }

                continue;
            }
            $depth++;
        }

        return true;
    }

    private function assertSafeZipEntryPath(string $normalizedEntryPath): void
    {
        if (
            $normalizedEntryPath === ''
            || str_starts_with($normalizedEntryPath, '/')
            || str_contains($normalizedEntryPath, "\0")
            || !$this->zipArchiveEntryPathStaysInsideRoot($normalizedEntryPath)
        ) {
            throw new Exception('ZIP Slip detected.');
        }
    }

    /**
     * @param array<string> $sanitizedByCaller extensions (`svg`) the caller never stores as uploaded:
     *                                        it rewrites each such file through a sanitizer
     */
    private function hasDangerousExtension(string $path, array $sanitizedByCaller = []): bool
    {
        $pattern = '/\.(' . implode('|', array_diff(self::DANGEROUS_EXTENSIONS, $sanitizedByCaller)) . ')(\.|$)/i';

        return preg_match($pattern, basename($path)) === 1;
    }
}
