<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery;

class QueryResult
{
    /** Nothing listens (ICMP unreachable / TCP refused), unlike a silent ERROR_NO_ANSWER. */
    public const ERROR_CLOSED = 'closed';

    public const ERROR_NO_ANSWER = 'no_answer';

    public const ERROR_WRONG_PROTOCOL = 'wrong_protocol';

    /** Ban, rate limit or query disabled; the text is in `$additional['message']`. */
    public const ERROR_REFUSED = 'refused';

    public const ERROR_NEEDS_SETTING = 'needs_setting';

    public const ERROR_UNSUPPORTED = 'unsupported';

    public bool $online = false;

    public int $players = 0;

    public int $maxPlayers = 0;

    public ?string $hostname = null;

    public ?string $map = null;

    public ?string $game = null;

    public ?string $version = null;

    public ?string $mode = null;

    /** Already counted in `$players`; null = the protocol does not tell. */
    public ?int $bots = null;

    public ?bool $password = null;

    /** Anti-cheat on (VAC, BattlEye, PunkBuster…). */
    public ?bool $secure = null;

    public ?int $queue = null;

    /** @var list<string> */
    public array $tags = [];

    /** One of ERROR_*. */
    public ?string $error = null;

    /** @var array<int, array{name: string, score: int, time: float}> */
    public array $playersData = [];

    /** @var array<string, mixed> */
    public array $additional = [];

    public static function failed(string $error, ?string $message = null): self
    {
        $result = new self();
        $result->error = $error;
        if ($message !== null && $message !== '') {
            $result->additional['message'] = $message;
        }

        return $result;
    }
}
