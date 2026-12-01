<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Controllers;

use Flute\Admin\Packages\Modules\Services\ArchiveInstallException;
use Flute\Admin\Packages\Modules\Services\ModuleArchiveInstaller;
use Flute\Admin\Packages\Modules\Services\ModuleUploadInstaller;
use Flute\Admin\Packages\Modules\Services\ThemeArchiveInstaller;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Theme\ThemeManager;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Target of the upload modal (surface `modules.upload`): one ZIP, a module or a
 * theme, told apart by its manifest. Answers JSON:
 *  - success: {success: true, message, kind, key, name, url, …}
 *  - failure: {error: message, code, stage} — `error` keeps the old shape,
 *    `code` is one of `admin-modules.upload.errors.*`.
 */
class ModulesController extends BaseController
{
    /** Upper bound for an archive; the effective one may be lower ({@see maxUploadBytes()}). */
    public const MAX_FILE_SIZE = 52428800;

    public const ALLOWED_MIME_TYPES = [
        'application/zip',
        'application/x-zip-compressed',
        'application/octet-stream', // Some systems may use this for zip files
    ];

    protected ModuleArchiveInstaller $archive;

    public function __construct()
    {
        $this->archive = new ModuleArchiveInstaller();
    }

    /** What PHP will actually accept: the 50 MB cap or a lower upload/post limit. */
    public static function maxUploadBytes(): int
    {
        return (int) min(self::MAX_FILE_SIZE, UploadedFile::getMaxFilesize());
    }

    public function installModule(FluteRequest $request): Response
    {
        if (!user()->can('admin.boss')) {
            return $this->fail(ArchiveInstallException::of('forbidden', [], 'verify', 403));
        }

        $filePath = null;

        try {
            $filePath = $this->receive($request->files->get('module_archive'));
            $replace = (string) $request->request->get('replace', '') === '1';

            if (ModuleArchiveInstaller::detectZipKind($filePath) === 'theme') {
                $key = ( new ThemeArchiveInstaller($this->archive) )->install($filePath, $replace);
                $name = (string) ( app(ThemeManager::class)->getThemeData($key)['name'] ?? $key );

                return $this->json([
                    'success' => true,
                    'kind' => 'theme',
                    'key' => $key,
                    'name' => $name,
                    'message' => __('admin-modules.upload.done.theme', ['name' => $name]),
                    'url' => (string) url('/admin/themes'),
                ]);
            }

            $module = ( new ModuleUploadInstaller($this->archive) )->install($filePath, $replace);

            return $this->json([
                'success' => true,
                'kind' => 'module',
                'message' => __(
                    $module['updated']
                        ? 'admin-modules.upload.done.module_updated'
                        : 'admin-modules.upload.done.module',
                    ['name' => $module['name']],
                ),
                'url' => (string) url('/admin/modules/' . $module['key']),
                'settings' => $module['settings'] !== '' ? (string) url($module['settings']) : '',
            ] + $module);
        } catch (ArchiveInstallException $e) {
            return $this->fail($e);
        } catch (Throwable $e) {
            logs('modules')->error('Archive upload error: ' . $e->getMessage(), ['exception' => $e]);

            return $this->fail(ArchiveInstallException::of('install_failed', [], 'install', 500));
        } finally {
            if ($filePath !== null && is_file($filePath)) {
                unlink($filePath);
            }
        }
    }

    /**
     * Check the upload and move it to storage. Returns the stored path.
     *
     * @throws ArchiveInstallException
     */
    protected function receive(mixed $file): string
    {
        if (!$file instanceof UploadedFile || $file->getError() === UPLOAD_ERR_NO_FILE) {
            throw ArchiveInstallException::of('no_file');
        }

        $limit = ['size' => (int) round(self::maxUploadBytes() / 1048576) . ' MB'];
        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw ArchiveInstallException::of('file_too_large', $limit, 'upload', 413);
        }
        if (!$file->isValid()) {
            throw ArchiveInstallException::of('upload_failed', [], 'upload', 500);
        }
        if ($file->getSize() > self::maxUploadBytes()) {
            throw ArchiveInstallException::of('file_too_large', $limit, 'upload', 413);
        }

        $mime = $file->getMimeType() ?: $this->archive->getFileMimeType($file->getPathname());
        if (
            strtolower((string) $file->getClientOriginalExtension()) !== 'zip'
            || !in_array($mime, self::ALLOWED_MIME_TYPES, true)
        ) {
            logs()->warning("Rejected archive upload, mime type: {$mime}");

            throw ArchiveInstallException::of('not_zip');
        }

        $dir = $this->archive->prepareTemporaryDirectory('app/temp/modules');
        $name = bin2hex(random_bytes(8)) . '.zip';
        $file->move($dir, $name);

        return $dir . '/' . $name;
    }

    protected function fail(ArchiveInstallException $e): Response
    {
        $request = app(FluteRequest::class);
        if (!$request->expectsJson() && !$request->isAjax()) {
            return $this->error($e->getMessage(), $e->status);
        }

        return $this->json([
            'success' => false,
            'error' => $e->getMessage(),
            'code' => $e->errorCode,
            'stage' => $e->stage,
        ], $e->status);
    }
}
