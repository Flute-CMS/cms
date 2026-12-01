<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Admin\Packages\Backup\Services\BackupArchiver;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Core\Storage\Backup\BackupManifest;
use Flute\Core\Storage\Backup\DatabaseDumper;
use Flute\Core\Storage\Contracts\StorageDisk;
use Flute\Core\Storage\LocalStorageDisk;
use Flute\Core\Storage\StorageManager;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;
use ZipArchive;

final class BackupCreateCommand extends Command
{
    private const ARCHIVED = ['config', 'storage/app/private', 'public/assets/uploads'];

    public function __construct(
        private StorageManager $storage,
        private string $basePath,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('backup:create')
            ->setDescription(
                'Create an offsite backup bundle (manifest, DB dump, config and private files) on the configured storage disk.',
            )
            ->addOption(
                'disk',
                null,
                InputOption::VALUE_REQUIRED,
                'Target storage disk (defaults to filesystems.backup_disk).',
            )
            ->addOption('no-db', null, InputOption::VALUE_NONE, 'Skip the database dump.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $diskName = (string) (
            $input->getOption('disk') ?? ( function_exists('config') ? config('filesystems.backup_disk') : null )
            ?? 'backups'
        );

        $stamp = gmdate('Ymd-His');
        $prefix = 'backups/' . $stamp;

        try {
            $disk = $this->storage->disk($diskName);
        } catch (Throwable $e) {
            $io->error('Cannot resolve storage disk "' . $diskName . '": ' . $e->getMessage());

            return Command::FAILURE;
        }

        // A DB dump under the web root is downloadable by anyone who guesses the timestamp.
        $publicDir = rtrim(str_replace('\\', '/', $this->basePath), '/') . '/public';
        if ($disk instanceof LocalStorageDisk && str_starts_with($disk->root() . '/', $publicDir . '/')) {
            $io->error('Disk "' . $diskName . '" points inside public/; refusing to write a backup there.');

            return Command::FAILURE;
        }

        $dbResult = ['file' => null, 'dumped' => false];

        try {
            if (!$input->getOption('no-db')) {
                $dbPath = $prefix . '/database.sql';
                $this->store($disk, $dbPath, static fn(string $tmp) => ( new DatabaseDumper() )->dumpTo($tmp));
                $dbResult = ['file' => $dbPath, 'dumped' => true];
            }

            $filesPath = $prefix . '/files.zip';
            $this->store($disk, $filesPath, fn(string $tmp) => $this->archiveFiles($tmp));
        } catch (Throwable $e) {
            logs('backup')->error('Backup failed: ' . $e->getMessage());
            $io->error('Backup failed: ' . $e->getMessage() . ' Re-run with --no-db to back up without the database.');

            return Command::FAILURE;
        }

        $manifest = ( new BackupManifest($this->basePath) )->build(['database' => $dbResult]);
        $manifest['files'] = [
            'file' => $filesPath,
            'includes' => self::ARCHIVED,
            'secret' =>
                'files.zip holds config/ with the encryption key (app.key) and the database password: '
                    . 'without the key a restored database cannot decrypt social tokens, 2FA secrets or gateway keys. '
                    . 'Store this bundle as privately as the server itself.',
        ];

        try {
            $manifestPath = $prefix . '/manifest.json';
            $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

            if ($json === false || !$disk->put($manifestPath, $json)) {
                $io->error('Failed to write backup manifest to disk "' . $diskName . '".');

                return Command::FAILURE;
            }

            $io->success('Backup manifest written: ' . $manifestPath . ' (disk: ' . $diskName . ')');
            $io->writeln('  uploads: ' . ( $manifest['uploads']['count'] ?? 0 ) . ' file(s)');
            $io->writeln('  env keys captured: ' . count((array) ( $manifest['env_keys'] ?? [] )));
            $io->writeln('  database dump: ' . ( $dbResult['dumped'] ? $dbResult['file'] : 'skipped (--no-db)' ));
            $io->writeln('  files: ' . $filesPath . ' (holds the encryption key: keep it private)');

            ( new AdminAuditRecorder() )->record('cli.backup.created', 'backup', $prefix, [
                'disk' => $diskName,
                'database_dumped' => $dbResult['dumped'],
            ]);
        } catch (Throwable $e) {
            $io->error('Backup failed: ' . $e->getMessage());

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * @param callable(string): void $produce writes the file's content into the temporary path it is given
     */
    private function store(StorageDisk $disk, string $path, callable $produce): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'flute-backup-');
        if ($tmp === false) {
            throw new RuntimeException('Cannot create a temporary file for ' . $path . '.');
        }

        $stream = null;

        try {
            $produce($tmp);
            $stream = fopen($tmp, 'rb');
            if ($stream === false || !$disk->writeStream($path, $stream)) {
                throw new RuntimeException('Cannot write ' . $path . ' to the backup disk.');
            }

            if ($disk instanceof LocalStorageDisk) {
                @chmod($disk->root() . '/' . $path, 0o600);
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            @unlink($tmp);
        }
    }

    private function archiveFiles(string $target): void
    {
        $zip = new ZipArchive();
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create the files archive.');
        }

        $base = rtrim(str_replace('\\', '/', $this->basePath), '/');
        foreach (self::ARCHIVED as $dir) {
            $real = realpath($base . '/' . $dir);
            if ($real !== false && is_dir($real)) {
                ( new BackupArchiver() )->addDirectoryToZip($zip, $real, $dir);
            }
        }

        if (!$zip->close()) {
            throw new RuntimeException('Cannot write the files archive.');
        }
    }
}
