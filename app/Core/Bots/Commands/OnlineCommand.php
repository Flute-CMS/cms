<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Commands;

use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Contracts\Featured;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\Entities\Server;
use Flute\Core\ServerQuery\CachedServerQuery;

/** Who plays where right now; the "Refresh" button redraws the same message. */
final class OnlineCommand implements BotCommand, Featured
{
    private const SHOWN = 15;

    public function rank(): int
    {
        return 10;
    }

    public function name(): string
    {
        return 'online';
    }

    public function description(): string
    {
        return 'bots.online.description';
    }

    public function options(): array
    {
        return [];
    }

    public function permission(): ?string
    {
        return null;
    }

    public function needsAccount(): bool
    {
        return false;
    }

    public function handle(BotRequest $request): BotReply
    {
        $servers = array_values(array_filter(
            Server::query()->where('enabled', true)->orderBy('id')->limit(self::SHOWN)->fetchAll(),
            static fn(mixed $server): bool => $server instanceof Server,
        ));

        $reply = BotReply::make(__('bots.online.title'))->replace($request->button === 'refresh');
        if ($servers === []) {
            return $reply->line(__('bots.online.none'));
        }

        $results = ( new CachedServerQuery() )->batch($servers);
        $total = 0;
        $up = [];
        $down = [];
        $unknown = [];
        foreach ($servers as $server) {
            // A server missing from the answer is still being asked by another request.
            $result = $results[$server->id] ?? null;
            if ($result === null) {
                $unknown[] = (string) $server->name;
            } elseif ($result->online) {
                $total += $result->players;
                $up[] = [$server, $result];
            } else {
                $down[] = (string) $server->name;
            }
        }
        usort($up, static fn(array $a, array $b): int => $b[1]->players <=> $a[1]->players);
        foreach ($up as [$server, $result]) {
            $reply->fact((string) $server->name, $result->players . ' / ' . $result->maxPlayers);
        }
        $reply->line(
            $up === [] && $unknown === []
                ? __('bots.online.all_offline')
                : __('bots.online.total', [':count' => $total]),
        );
        if ($unknown !== []) {
            $reply->line(__('bots.online.checking', [
                ':count' => count($unknown),
                ':names' => mb_strimwidth(implode(', ', $unknown), 0, 160, '…'),
            ]));
        }
        if ($down !== []) {
            $reply->footer(__('bots.online.offline', [
                ':count' => count($down),
                ':names' => mb_strimwidth(implode(', ', $down), 0, 160, '…'),
            ]));
        }

        return $reply->tone($total > 0 ? BotReply::TONE_GOOD : BotReply::TONE_NEUTRAL)->buttons(
            BotButton::press(__('bots.online.refresh'), 'refresh'),
            BotButton::link(__('bots.open_site'), (string) url('/')),
        );
    }
}
