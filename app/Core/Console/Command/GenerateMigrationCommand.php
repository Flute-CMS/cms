<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use DirectoryIterator;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\EntityMigrationGenerator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

class GenerateMigrationCommand extends Command
{
    private const GLOBAL_CHOICE = '[global: storage/migrations]';

    protected function configure()
    {
        $this
            ->setName('generate:migration')
            ->setDescription('Generates a real schema-diff migration (up/down) from entity attributes vs the database.')
            ->setHelp(
                'Compiles the desired ORM schema from entity attributes, diffs it against the live database, '
                . 'and writes an up()/down() migration. Reports "no changes" when the schema is already in sync.',
            )
            ->addOption('global', null, InputOption::VALUE_NONE, 'Core tables only, into storage/migrations')
            ->addOption(
                'module',
                null,
                InputOption::VALUE_REQUIRED,
                'Tables of this module only, into its database/migrations; the module need not be installed',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var QuestionHelper $helper */
        $helper = $this->getHelper('question');

        $modules = $this->getModules();

        $target = $input->getOption('global') ? self::GLOBAL_CHOICE : $input->getOption('module');
        if ($target === null) {
            // No default: an empty answer must never end as a migration somebody did not ask for.
            $question = new ChoiceQuestion('Where should the migration live?', [
                self::GLOBAL_CHOICE,
                ...array_values($modules),
            ]);
            $question->setMaxAttempts(1);

            try {
                $target = $input->isInteractive() ? $helper->ask($input, $output, $question) : null;
            } catch (Throwable) {
                $target = null;
            }
        }
        if ($target !== self::GLOBAL_CHOICE && !isset($modules[(string) $target])) {
            $io->error(
                $target === null
                    ? 'Nothing was chosen. Say where the migration goes: --global or --module=<Name>.'
                    : "There is no module {$target} in app/Modules.",
            );

            return Command::FAILURE;
        }

        try {
            /** @var DatabaseConnection $db */
            $db = app(DatabaseConnection::class);

            // A migration carries the tables of its own side only: the drift of the other side is left to it.
            if ($target === self::GLOBAL_CHOICE) {
                $directory = path('storage/migrations');
                // All of app/Core, whether or not a provider registered the directory in this run.
                $scopeDirs = self::coreDirs([path('app/Core'), ...$db->entityDirs()]);
            } else {
                $directory = BASE_PATH . '/app/Modules/' . $target . '/database/migrations';
                $scopeDirs = EntityMigrationGenerator::moduleEntityDirs($target);
                // The entities of a module that is not installed here are not in the schema yet.
                array_map($db->addDir(...), $scopeDirs);
            }

            $created = $db->generateMigrationDiff($directory, scopeDirs: $scopeDirs);
        } catch (Throwable $e) {
            $io->error('Migration generation failed: ' . $e->getMessage());

            return Command::FAILURE;
        }

        if ($created === []) {
            $io->success('Schema already in sync with the database — nothing to generate.');

            return Command::SUCCESS;
        }

        foreach ($created as $file) {
            $io->success('Migration created: ' . $file);
        }

        return Command::SUCCESS;
    }

    /**
     * @param list<string> $dirs entity directories of the whole schema
     * @return list<string> those that are not a module's
     */
    public static function coreDirs(array $dirs): array
    {
        return array_values(array_filter(
            $dirs,
            static fn(string $dir): bool => !str_contains(str_replace('\\', '/', $dir), '/app/Modules/'),
        ));
    }

    private function getModules(): array
    {
        $modulesDir = BASE_PATH . '/app/Modules';
        $modules = [];

        if (is_dir($modulesDir)) {
            foreach (new DirectoryIterator($modulesDir) as $fileInfo) {
                if ($fileInfo->isDir() && !$fileInfo->isDot()) {
                    $modules[$fileInfo->getFilename()] = $fileInfo->getFilename();
                }
            }
        }

        return $modules;
    }
}
