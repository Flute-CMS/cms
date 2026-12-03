<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Controllers;

use Flute\Admin\Packages\Server\Services\AdminServersService;
use Flute\Core\Servers\RankPack;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\IconPacks;
use Flute\Core\Support\IconPacks\IconPackException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rank set packs of the server form: upload a zip of rank images, or delete a pack no server uses.
 */
final class RankUploadController extends BaseController
{
    public function upload(FluteRequest $request): Response
    {
        $file = $request->files->get('archive');

        if ($file === null) {
            return $this->json(['success' => false, 'message' => __('admin-server.ranks_upload.no_file')], 422);
        }

        try {
            $report = app(AdminServersService::class)->uploadRankPack($file);
        } catch (\Throwable $e) {
            return $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        app(AuditLogService::class)->record('server.rank_pack.uploaded', 'rank_pack', $report['pack'], [
            'done' => $report['done'],
            'skipped' => $report['skipped'],
            'manifest' => $report['manifest'],
        ]);

        $notes = [];
        if ($report['skipped'] > 0) {
            $notes[] = trans_choice('admin-server.ranks_upload.skipped', $report['skipped']);
        }
        if ($report['manifest'] === 'invalid') {
            $notes[] = __('admin-server.ranks_upload.manifest_invalid');
        }

        return $this->json(['success' => true, 'warning' => $notes !== []]
        + $report
        + [
            'message' => trim(__('admin-server.ranks_upload.success', ['name' => $report['pack']]) . ' '
                . implode(' ', $notes)),
        ]);
    }

    public function delete(FluteRequest $request): Response
    {
        $pack = (string) $request->request->get('pack', '');
        $name = RankPack::find($pack)?->name() ?? $pack;

        try {
            $files = app(IconPacks::class)->delete(RankPack::kind(), $pack);
        } catch (IconPackException $e) {
            return $this->json([
                'success' => false,
                'message' => match ($e->reason) {
                    IconPackException::IN_USE => trans_choice('admin-server.ranks_upload.in_use', $e->count),
                    IconPackException::BUILTIN => __('admin-server.ranks_upload.delete_builtin'),
                    default => __('admin-server.ranks_upload.delete_missing'),
                },
            ], 422);
        }

        app(AuditLogService::class)->record('server.rank_pack.deleted', 'rank_pack', $pack, ['files' => $files]);

        return $this->json([
            'success' => true,
            'message' => __('admin-server.ranks_upload.deleted', ['name' => $name]),
        ]);
    }
}
