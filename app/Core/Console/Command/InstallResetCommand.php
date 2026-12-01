<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Services\ConfigurationService;
use Flute\Core\Template\Template;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

/**
 * Explicit CLI path to re-open the installer.
 * Requires --force AND the exact configured site name (config app.name).
 */
class InstallResetCommand extends Command
{
    public function __construct(
        private ?ConfigurationService $configService = null,
        private ?string $storagePath = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('install:reset')
            ->setDescription('Resets installation markers so the installer can run again.')
            ->addArgument(
                'site-name',
                InputArgument::REQUIRED,
                'Confirmation: must equal the configured site name (config app.name).',
            )
            ->addOption('force', null, InputOption::VALUE_NONE, 'Required to confirm this destructive reset.')
            ->setHelp(
                'Deletes the storage/.installed marker, sets installer.finished = false in the configuration '
                . 'and clears the template cache, re-opening the web installer. '
                . 'Refuses to run without --force or when the site name does not match config app.name.',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$input->getOption('force')) {
            $io->error(
                'Refusing to reset the installation: the --force flag is required. '
                . 'Run again with --force and the exact site name (config app.name) to confirm.',
            );

            return Command::FAILURE;
        }

        $config = $this->configService ?? app(ConfigurationService::class);
        $siteName = (string) $config->get('app.name', '');
        $confirmation = (string) $input->getArgument('site-name');

        if ($siteName === '' || $confirmation !== $siteName) {
            $io->error(sprintf(
                'Refusing to reset the installation: confirmation "%s" does not match the configured site name. '
                . 'Pass the exact value of config app.name to confirm.',
                $confirmation,
            ));

            return Command::FAILURE;
        }

        $done = [];

        // The marker is what IsInstalledMiddleware checks.
        $marker = $this->storageBasePath() . '/.installed';

        if (file_exists($marker)) {
            @unlink($marker);
            $done[] = 'Deleted installed marker: ' . $marker;
        } else {
            $done[] = 'Installed marker already absent: ' . $marker;
        }

        // Same flag the installer writes (InstallerConfig::markAsInstalled).
        $installer = $config->get('installer', []);

        if (!is_array($installer)) {
            $installer = [];
        }

        $installer['finished'] = false;
        $config->set('installer', $installer);
        $config->save();
        $done[] = 'Set installer.finished = false in the configuration.';

        // Same paths template:clear clears.
        $viewsGlob =
            ( $this->storagePath !== null ? $this->storageBasePath() . '/app/views' : Template::compiledDirectory() )
            . '/*';

        try {
            ( new Filesystem() )->remove(glob($viewsGlob) ?: []);
            $done[] = 'Cleared template cache: ' . $viewsGlob;
        } catch (Throwable $e) {
            $done[] =
                'Failed to clear template cache (' . $e->getMessage() . ') — clear it manually via template:clear.';
        }

        foreach ($done as $line) {
            $io->writeln(' - ' . $line);
        }

        $io->success('Installation reset complete. Open the site to run the installer again.');

        return Command::SUCCESS;
    }

    private function storageBasePath(): string
    {
        if ($this->storagePath !== null) {
            return rtrim(str_replace('\\', '/', $this->storagePath), '/');
        }

        if (function_exists('storage_path')) {
            return rtrim(str_replace('\\', '/', storage_path()), '/');
        }

        $basePath = defined('BASE_PATH') ? BASE_PATH : getcwd() . DIRECTORY_SEPARATOR;

        return rtrim(str_replace('\\', '/', $basePath), '/') . '/storage';
    }
}
