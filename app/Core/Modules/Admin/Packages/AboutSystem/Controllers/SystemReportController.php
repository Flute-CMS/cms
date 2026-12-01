<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AboutSystem\Controllers;

use Flute\Admin\Packages\AboutSystem\Controllers\Concerns\GeneratesEnvironmentInfo;
use Flute\Admin\Packages\AboutSystem\Controllers\Concerns\GeneratesModulesInfo;
use Flute\Admin\Packages\AboutSystem\Controllers\Concerns\GeneratesPlatformInfo;
use Flute\Admin\Packages\AboutSystem\Controllers\Concerns\GeneratesQueriesAndViewStats;
use Flute\Admin\Packages\AboutSystem\Controllers\Concerns\GeneratesRequestInfo;
use Flute\Admin\Packages\AboutSystem\Controllers\Concerns\GeneratesRoutesStats;
use Flute\Admin\Packages\AboutSystem\Controllers\Concerns\ReportFormatting;
use Flute\Admin\Packages\Logs\Services\LogViewerService;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Support\BaseController;
use Flute\Core\Theme\ThemeManager;
use Flute\Core\Update\Package\IonCubePaths;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class SystemReportController extends BaseController
{
    use GeneratesEnvironmentInfo;
    use GeneratesModulesInfo;
    use GeneratesPlatformInfo;
    use GeneratesQueriesAndViewStats;
    use GeneratesRequestInfo;
    use GeneratesRoutesStats;
    use ReportFormatting;

    protected ModuleManager $moduleManager;

    protected ThemeManager $themeManager;

    protected LogViewerService $logViewerService;

    public function __construct(
        ModuleManager $moduleManager,
        ThemeManager $themeManager,
        LogViewerService $logViewerService,
    ) {
        $this->moduleManager = $moduleManager;
        $this->themeManager = $themeManager;
        $this->logViewerService = $logViewerService;
    }

    public function download(): Response
    {
        $report = $this->generateReport();

        $basename = 'flute_system_report_' . date('Y-m-d_H-i-s');

        if (class_exists(\ZipArchive::class)) {
            $tmpFile = tempnam(sys_get_temp_dir(), 'flute_report_');
            if ($tmpFile === false) {
                $tmpDir = storage_path('app/temp');
                if (!is_dir($tmpDir)) {
                    @mkdir($tmpDir, 0o775, true);
                }

                $tmpFile = tempnam($tmpDir, 'flute_report_');
            }

            $zip = new \ZipArchive();
            if ($tmpFile !== false && $zip->open($tmpFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                $zip->addFromString($basename . '.txt', $report);
                $zip->close();

                $zipContent = file_get_contents($tmpFile);
                @unlink($tmpFile);

                if ($zipContent !== false) {
                    $response = new Response($zipContent);
                    $response->headers->set('Content-Type', 'application/zip');
                    $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
                        ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                        $basename . '.zip',
                    ));

                    return $response;
                }
            }

            if ($tmpFile !== false) {
                @unlink($tmpFile);
            }
        }

        $response = new Response($report);
        $response->headers->set('Content-Type', 'text/plain; charset=utf-8');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $basename . '.txt',
        ));

        return $response;
    }

    protected function generateReport(): string
    {
        $sections = [
            $this->generateHeader(),
            $this->generateSystemSection(),
            $this->generatePhpSection(),
            $this->generateServerSection(),
            $this->generateExtensionsSection(),
            $this->generateModulesSection(),
            $this->generateModulesPerformanceStatsSection(),
            $this->generateProvidersPerformanceStatsSection(),
            $this->generateRoutesPerformanceStatsSection(),
            $this->generateQueriesPerformanceStatsSection(),
            $this->generateWidgetsPerformanceStatsSection(),
            $this->generateViewsPerformanceStatsSection(),
            $this->generateThemesSection(),
            $this->generateDatabaseSection(),
            $this->generateCacheSection(),
            $this->generateComposerSection(),
            $this->generateDirectoriesSection(),
            $this->generateConfigSection(),
            $this->generateSessionSection(),
            $this->generateRequestSection(),
            $this->generateFullLogsSection(),
        ];

        return implode("\n\n", array_filter($sections));
    }

    protected function generateHeader(): string
    {
        $lines = [
            'FLUTE CMS SYSTEM REPORT',
            'Generated: ' . date('Y-m-d H:i:s T'),
            '',
        ];

        $lines[] = '--- IONCUBE STATUS ---';

        $ioncubeLoaded = extension_loaded('ionCube Loader');
        $lines[] = 'ionCube Loader: ' . ( $ioncubeLoaded ? 'LOADED' : 'NOT LOADED' );

        if ($ioncubeLoaded) {
            if (function_exists('ioncube_loader_version')) {
                $lines[] = 'ionCube Version: ' . ioncube_loader_version();
            }

            $recommendation = IonCubePaths::currentRecommendation(path('app/Modules'));
            $lines[] = $recommendation === null
                ? 'encoded_paths covers installed encoded modules'
                : 'Suggested PHP configuration: ' . $recommendation;
        }

        $lines[] = '';
        $lines[] = 'Performance stats: auto-collected, cached 7 days (modules, providers, routes, queries, widgets, views).';

        return implode("\n", $lines);
    }
}
