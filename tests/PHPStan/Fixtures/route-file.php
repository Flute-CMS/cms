<?php

declare(strict_types = 1);

use Flute\Core\Router\Router;

Router::page('/admin/fixture', 'FixturePage');

( static function (Router $router): void {
    $router->get('/fixture', 'x');
    $router->group(['prefix' => 'x'], static function () use ($router): void {
        $router->post('/fixture', 'x');
    });
} )(Router::getInstance());

function route_file_fixture_helper(Router $router): void
{
    $router->get('/inside-function', 'x');
}

$notARouter = new ArrayObject();
$notARouter->count();
