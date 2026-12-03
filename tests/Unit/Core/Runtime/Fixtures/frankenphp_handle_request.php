<?php

declare(strict_types = 1);

if (!function_exists('frankenphp_handle_request')) {
    function frankenphp_handle_request(callable $handler): bool
    {
        $state = &$GLOBALS['worker_epoch_test'];
        $state['calls']++;
        ob_start();
        $handler();
        $state['out'][] = (string) ob_get_clean();
        if (isset($state['probe'])) {
            $state['seen'][] = $state['probe']();
        }
        if ($state['calls'] === ( $state['bumpAt'] ?? 2 )) {
            isset($state['bump']) ? $state['bump']() : file_put_contents($state['file'], '2');
        }

        return $state['calls'] <= 10;
    }
}
