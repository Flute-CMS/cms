<?php

declare(strict_types = 1);

namespace Flute\Core\Ai;

use Flute\Core\Ai\Review\Findings;
use Flute\Core\Ai\Review\NoFindings;
use Flute\Core\Ai\Speech\NoSpeech;
use Flute\Core\Ai\Speech\SpeechToText;
use Flute\Core\Support\AbstractServiceProvider;

/** "Not available" answers of the AI seams a feature may call without the AI implementation; it binds over them. */
final class AiContractsServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            SpeechToText::class => \DI\create(NoSpeech::class),
            Findings::class => \DI\create(NoFindings::class),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
    }
}
