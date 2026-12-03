<?php

use Flute\Core\Modules\Sections\Renderer\ModuleDocumentRenderer;
use Flute\Core\Modules\Sections\Renderer\ShellPlacement;
use Flute\Core\Modules\Sections\Renderer\ZoneRenderer;

// Helpers are concatenated into one file, so no declare(strict_types) here.
if (!function_exists('section_zone')) {
    function section_zone(string $key): string
    {
        try {
            return app(ZoneRenderer::class)->render($key);
        } catch (\Throwable $e) {
            logs('sections')->warning('sections.zone_failed', ['key' => $key, 'error' => $e->getMessage()]);

            return '';
        }
    }
}

if (!function_exists('section_zone_regions')) {
    /**
     * @param list<string> $boosted
     * @return array<string, string>
     */
    function section_zone_regions(string $key, array $boosted = []): array
    {
        try {
            return app(ZoneRenderer::class)->regions($key, $boosted);
        } catch (\Throwable $e) {
            logs('sections')->warning('sections.zone_failed', ['key' => $key, 'error' => $e->getMessage()]);

            return array_fill_keys(ShellPlacement::REGIONS, '');
        }
    }
}

if (!function_exists('section_zone_oob')) {
    function section_zone_oob(string $key, string $type): string
    {
        try {
            return app(ZoneRenderer::class)->oob($key, $type);
        } catch (\Throwable $e) {
            logs('sections')->warning('sections.zone_failed', ['key' => $key, 'error' => $e->getMessage()]);

            return '';
        }
    }
}

if (!function_exists('module_document')) {
    function module_document(string $owner): string
    {
        try {
            return app(ModuleDocumentRenderer::class)->render($owner);
        } catch (\Throwable $e) {
            logs('sections')->warning('sections.document_failed', ['owner' => $owner, 'error' => $e->getMessage()]);

            return '';
        }
    }
}
