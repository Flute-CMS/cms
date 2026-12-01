<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Exception;

/**
 * What to do about errors whose cause is known from the message alone.
 */
final class FluteExceptionHints
{
    /** @var array<string, array{pattern: string, command: ?string}> */
    private const HINTS = [
        'schema' => ['pattern' => '~SQLSTATE\[42S(02|22)\]~', 'command' => 'php flute migrate'],
        'db_down' => [
            'pattern' => '~SQLSTATE\[HY000\] \[(2002|2003|2006)\]|Connection refused~',
            'command' => null,
        ],
        'db_auth' => ['pattern' => '~SQLSTATE\[(HY000|28000)\] \[1045\]~', 'command' => null],
    ];

    /**
     * @return array{title: string, text: string, command: ?string}|null
     */
    public static function for(string $message, FluteExceptionLang $lang): ?array
    {
        foreach (self::HINTS as $key => $hint) {
            if (preg_match($hint['pattern'], $message) === 1) {
                return [
                    'title' => $lang->get('hint.' . $key . '.title'),
                    'text' => $lang->get('hint.' . $key . '.text'),
                    'command' => $hint['command'],
                ];
            }
        }

        return null;
    }
}
