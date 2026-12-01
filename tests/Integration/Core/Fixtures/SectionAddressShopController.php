<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Core\Router\Annotations\Route;
use Symfony\Component\HttpFoundation\Response;

#[Route('/{@zzshop.slug:zz-shop}', name: 'zzshop.')]
final class SectionAddressShopController
{
    #[Route('', name: 'index')]
    public function index(): Response
    {
        return new Response('shop');
    }

    #[Route('cart/{id}', name: 'cart')]
    public function cart(string $id): Response
    {
        return new Response('cart ' . $id);
    }
}
