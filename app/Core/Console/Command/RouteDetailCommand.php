<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Closure;
use Flute\Core\Router\Router;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class RouteDetailCommand extends Command
{
    protected Router $router;

    public function __construct(Router $router)
    {
        $this->router = $router;
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('route:detail')
            ->setDescription('Displays detailed information about a specified route')
            ->addArgument('path', InputArgument::REQUIRED, 'Route path (URI)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $path = '/' . trim($input->getArgument('path'), '/');

        $matches = [];

        foreach ($this->router->getRoutes() as $routeName => $symfonyRoute) {
            if ($symfonyRoute->getPath() === $path) {
                $matches[$routeName] = $symfonyRoute;
            }
        }

        if ($matches === []) {
            $output->writeln("<error>Route with path '{$path}' not found.</error>");

            return Command::FAILURE;
        }

        if (count($matches) > 1) {
            $output->writeln(sprintf("<comment>%d routes share the path '%s'.</comment>", count($matches), $path));
        }

        foreach ($matches as $routeName => $foundRoute) {
            $output->writeln("<info>Information about route '{$routeName}':</info>");

            $table = new Table($output);
            $table->setHeaders(['Parameter', 'Value']);

            $table->addRow(['Name', $routeName]);
            $table->addRow(['Methods', implode(', ', $foundRoute->getMethods())]);
            $table->addRow(['URI', $foundRoute->getPath()]);
            $table->addRow(['Action', $this->getActionRepresentation($foundRoute->getDefault('_controller'))]);
            $table->addRow(['Middleware', implode(',', $foundRoute->getDefault('_middleware') ?? [])]);

            foreach ($foundRoute->getRequirements() as $param => $regex) {
                if (in_array($param, ['_scheme', '_method'])) {
                    continue;
                }
                $table->addRow([$param, $regex]);
            }

            $table->render();
        }

        return Command::SUCCESS;
    }

    private function getActionRepresentation(mixed $action): string
    {
        if (is_string($action)) {
            return $action;
        } elseif (is_array($action)) {
            if (is_object($action[0])) {
                $class = get_class($action[0]);
            } else {
                $class = $action[0];
            }

            return $class . '@' . $action[1];
        } elseif ($action instanceof Closure) {
            return 'Closure';
        }

        return 'Unknown';
    }
}
