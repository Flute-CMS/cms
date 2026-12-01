<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

class TemplateRenderTiming
{
    /** @var array<string,float> */
    private static array $times = [];

    public static function add(string $view, float $seconds): void
    {
        if (!isset(self::$times[$view])) {
            self::$times[$view] = 0.0;
        }
        self::$times[$view] += $seconds;
    }

    /**
     * @return array<string, float>
     */
    public static function all(): array
    {
        return self::$times;
    }
}
