<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Core\Router\Annotations\Route;
use Symfony\Component\HttpFoundation\Response;

final class SectionAddressForumController
{
    #[Route('/{@zzforum.slug:zz-forum}/topic/{id}', name: 'zzforum.topic')]
    public function topic(string $id): Response
    {
        return new Response('topic ' . $id);
    }
}
