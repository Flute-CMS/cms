<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Debug\Profiler\FileProfilerStorage;
use Flute\Core\Debug\Profiler\Profile;
use Flute\Core\Debug\Profiler\ProfileSummary;
use Flute\Core\Debug\Profiler\Stack\StackProfiler;
use Flute\Core\Debug\Profiler\Stack\StackSummary;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Compact report of a stored request profile: xhprof call-graph (self/inclusive, vendor included)
 * next to the request's phase, SQL and render timings. Two tokens compare a cold and a warm request.
 */
final class ProfileStackCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('profile:stack')
            ->setDescription('Report a stored call-graph profile; pass two tokens for a cold/warm diff.')
            ->addArgument(
                'token',
                InputArgument::OPTIONAL | InputArgument::IS_ARRAY,
                'One profile token, or two (cold warm) for a diff.',
            )
            ->addOption(
                'url',
                null,
                InputOption::VALUE_REQUIRED,
                'Newest profile whose URL contains this, when no token is given.',
            )
            ->addOption('top', null, InputOption::VALUE_REQUIRED, 'Rows per table.', '20')
            ->addOption('raw', null, InputOption::VALUE_NONE, 'Print the raw edge file path too.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $storage = new FileProfilerStorage();
        /** @var list<string> $tokens */
        $tokens = $input->getArgument('token');
        $top = max(5, (int) $input->getOption('top'));

        if ($tokens === []) {
            $rows = $storage->find(1, (string) $input->getOption('url'));
            $tokens = $rows === [] ? [] : [$rows[0]['token']];
        }

        if ($tokens === []) {
            $io->error('No stored profile found; a dev request writes one per token in storage/logs/profiler/.');

            return Command::FAILURE;
        }

        $profiles = [];
        foreach ($tokens as $token) {
            $profile = $storage->read($token);
            if ($profile === null) {
                $io->error("No stored profile for token {$token}.");

                return Command::FAILURE;
            }
            $profiles[] = $profile;
        }

        if (count($profiles) === 2) {
            $this->diff($io, $profiles[0], $profiles[1], $top, (bool) $input->getOption('raw'));
        } else {
            $this->report($io, $profiles[0], $top, (bool) $input->getOption('raw'));
        }

        return Command::SUCCESS;
    }

    private function report(SymfonyStyle $io, Profile $profile, int $top, bool $raw): void
    {
        $summary = ProfileSummary::of($profile);
        $stack = $profile->getCollectorData('stack');
        $rawStack = $this->rawStack($stack);
        $edges = is_array($rawStack['edges'] ?? null) ? $rawStack['edges'] : null;

        $io->title(sprintf(
            '%s %s — %d %s',
            $summary['method'],
            $summary['url'],
            $summary['status'],
            $summary['statusText'],
        ));

        if ($edges === null) {
            $io->note(
                'This request was not call-graph profiled (needs FLUTE_STACK_PROFILER=1 + the xhprof extension).',
            );
            $this->requestTimings($io, $profile, $summary);

            return;
        }

        $totals = StackSummary::totals($edges);
        $views = $profile->getCollectorData('views');
        $wall = $totals['wall'] / 1000;

        $io->section('Totals');
        $io->definitionList(
            ['wall (xhprof)' => sprintf('%.1f ms', $wall)],
            ['request (time panel)' => sprintf('%.1f ms', $summary['ms'])],
            ['sql' => sprintf('%d queries · %.1f ms', $summary['db']['count'], $summary['db']['ms'])],
            ['render' => sprintf(
                '%d views · %.1f ms',
                (int) ( $views['count'] ?? 0 ),
                (float) ( $views['time_ms'] ?? 0 ),
            )],
            [
                'tracked calls' =>
                    number_format($totals['calls']) . ' · ' . number_format($totals['functions']) . ' functions',
            ],
            [
                'runtime' => sprintf(
                    '%s · PHP %s',
                    (string) ( $rawStack['sapi'] ?? '' ),
                    (string) ( $rawStack['php'] ?? '' ),
                ),
            ],
        );

        if ($raw && isset($stack['file'])) {
            $io->writeln('<comment>raw:</comment> storage/logs/profiler/stack/' . $stack['file'] . '.json');
        }

        $this->requestTimings($io, $profile, $summary);
        $this->topTable($io, 'Top self', StackSummary::top($edges, 'self', $top));
        $this->topTable($io, 'Top inclusive', StackSummary::top($edges, 'inclusive', $top));

        $io->section('Self time by code bucket');
        $rows = [];
        foreach (StackSummary::rollup($edges) as $bucket => $row) {
            $rows[] = [
                $bucket,
                sprintf('%.1f ms', $row['self'] / 1000),
                $row['self_pct'] . '%',
                number_format($row['calls']),
            ];
        }
        $io->table(['bucket', 'self', '% wall', 'calls'], $rows);
    }

    private function diff(SymfonyStyle $io, Profile $cold, Profile $warm, int $top, bool $raw): void
    {
        $coldStack = $cold->getCollectorData('stack');
        $warmStack = $warm->getCollectorData('stack');
        $coldEdges = $this->rawStack($coldStack)['edges'] ?? null;
        $warmEdges = $this->rawStack($warmStack)['edges'] ?? null;

        $coldSummary = ProfileSummary::of($cold);
        $warmSummary = ProfileSummary::of($warm);

        $io->title('Cold vs warm');
        $io->table(['', 'cold', 'warm'], [
            ['request', $coldSummary['label'], $warmSummary['label']],
            ['wall (xhprof)', $this->ms($coldEdges), $this->ms($warmEdges)],
            ['request (time panel)', sprintf('%.1f ms', $coldSummary['ms']), sprintf('%.1f ms', $warmSummary['ms'])],
            [
                'sql',
                sprintf('%d · %.1f ms', $coldSummary['db']['count'], $coldSummary['db']['ms']),
                sprintf('%d · %.1f ms', $warmSummary['db']['count'], $warmSummary['db']['ms']),
            ],
            ['render', $this->views($cold), $this->views($warm)],
        ]);

        $this->phaseDiff($io, $coldSummary, $warmSummary);

        if ($coldEdges === null || $warmEdges === null) {
            $io->note('One of the requests has no call graph; pass tokens of two profiled requests.');

            return;
        }

        $coldFunctions = StackSummary::functions($coldEdges);
        $warmFunctions = StackSummary::functions($warmEdges);
        $movers = [];
        foreach ($coldFunctions + $warmFunctions as $fn => $row) {
            $delta = (int) ( $warmFunctions[$fn]['self'] ?? 0 ) - (int) ( $coldFunctions[$fn]['self'] ?? 0 );
            if (abs($delta) < 500) {
                continue;
            }
            $movers[] = [
                'fn' => (string) $fn,
                'delta' => $delta,
                'calls' => (int) ( $warmFunctions[$fn]['calls'] ?? 0 ),
            ];
        }

        usort($movers, static fn($a, $b) => abs($b['delta']) <=> abs($a['delta']));

        $io->section('Biggest self-time movers (warm − cold)');
        $rows = [];
        foreach (array_slice($movers, 0, $top) as $mover) {
            $sign = $mover['delta'] >= 0 ? '+' : '';
            $rows[] = [
                StackSummary::shorten($mover['fn']),
                $sign . sprintf('%.1f ms', $mover['delta'] / 1000),
                number_format($mover['calls']) . ' calls',
            ];
        }
        $io->table(['function', 'Δ self', 'warm calls'], $rows);

        foreach ([$cold, $warm] as $profile) {
            $this->report($io, $profile, min($top, 10), $raw);
            $io->newLine(2);
        }
    }

    private function requestTimings(SymfonyStyle $io, Profile $profile, array $summary): void
    {
        $phases = array_map(static fn($phase) => sprintf('%s %.1f', $phase['label'], $phase['ms']), $summary['phases']);
        $io->section('Request phases (ms)');
        $io->writeln($phases === [] ? '-' : implode('   |   ', $phases));

        $providers = $profile->getCollectorData('time')['providers'] ?? [];
        if (is_array($providers) && $providers !== []) {
            arsort($providers);
            $providers = array_slice($providers, 0, 8, true);
            $io->writeln(
                'slowest providers: '
                    . implode(', ', array_map(
                        static fn($name, $ms) => sprintf('%s %.1f', $name, $ms),
                        array_keys($providers),
                        $providers,
                    )),
            );
        }

        $queries = $summary['queries'];
        if ($queries !== []) {
            usort($queries, static fn($a, $b) => $b['ms'] <=> $a['ms']);
            $io->section('Slowest SQL shapes');
            $rows = [];
            foreach (array_slice($queries, 0, 5) as $query) {
                $flags = [];
                if ($query['nPlusOne']) {
                    $flags[] = 'N+1';
                }
                if ($query['slow']) {
                    $flags[] = 'slow';
                }
                $rows[] = [
                    sprintf('%.1f ms ×%d', $query['ms'], $query['count']),
                    implode(' ', $flags),
                    mb_substr($query['sql'], 0, 90),
                ];
            }
            $io->table(['total', 'flags', 'shape'], $rows);
        }
    }

    private function phaseDiff(SymfonyStyle $io, array $coldSummary, array $warmSummary): void
    {
        $rows = [];
        foreach ($coldSummary['phases'] as $i => $phase) {
            $label = $phase['label'];
            $warmMs = null;
            foreach ($warmSummary['phases'] as $warmPhase) {
                if ($warmPhase['label'] === $label) {
                    $warmMs = $warmPhase['ms'];
                    break;
                }
            }
            $rows[] = [$label, sprintf('%.1f ms', $phase['ms']), $warmMs === null ? '-' : sprintf('%.1f ms', $warmMs)];
        }
        $io->section('Phases');
        $io->table(['phase', 'cold', 'warm'], $rows);
    }

    /**
     * The stored raw stack (edges plus runtime facts) behind a Profile, or null.
     *
     * @param array<string,mixed> $stack
     * @return array<string,mixed>|null
     */
    private function rawStack(array $stack): ?array
    {
        if (( $stack['enabled'] ?? false ) !== true) {
            return null;
        }

        return StackProfiler::read((string) ( $stack['file'] ?? '' ));
    }

    /**
     * @param list<array<string,mixed>> $rows
     */
    private function topTable(SymfonyStyle $io, string $title, array $rows): void
    {
        $io->section($title);
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                StackSummary::shorten((string) $row['function']),
                number_format($row['calls']),
                sprintf('%.2f ms', $row['self'] / 1000),
                sprintf('%.1f%%', $row['self_pct']),
                sprintf('%.2f ms', $row['inclusive'] / 1000),
                sprintf('%.1f%%', $row['inclusive_pct']),
            ];
        }
        $io->table(['function', 'calls', 'self', '% wall', 'incl', '%'], $out);
    }

    /**
     * @param array<string,array<string,int>>|null $edges
     */
    private function ms(?array $edges): string
    {
        return $edges === null ? '-' : sprintf('%.1f ms', StackSummary::totals($edges)['wall'] / 1000);
    }

    private function views(Profile $profile): string
    {
        $views = $profile->getCollectorData('views');

        return sprintf('%d views · %.1f ms', (int) ( $views['count'] ?? 0 ), (float) ( $views['time_ms'] ?? 0 ));
    }
}
