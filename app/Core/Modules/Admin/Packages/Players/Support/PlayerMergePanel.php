<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Support;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\Players\Tables\PlayerCardTables;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerMerge;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerService;

/** The "merge profiles" section of the player card: the search, the look-alikes and the merges already made. */
final class PlayerMergePanel
{
    /**
     * @param list<array{id: int, name: string, steam: string}> $candidates {@see MergeCandidates::forPlayer()}
     * @return list<Component>
     */
    public static function components(Player $player, array $candidates): array
    {
        $action = (string) url(route('admin.players.show', ['player' => $player->id, '_action' => 'mergePlayer']));
        $avatar = PlayerService::linkedUser($player)?->avatar;
        $winnerAvatar = $avatar !== null && $avatar !== '' ? (string) url($avatar) : null;

        return [
            Component::make('card', 'player-merge-search')
                ->props(['title' => 'admin-players.merge.title'])
                ->children([
                    Component::make('raw', 'player-merge-scheme')->props([
                        'html' => (string) view('admin::players.merge-diagram', [
                            'winner' => $player->name ?? '#' . $player->id,
                            'winnerAvatar' => $winnerAvatar,
                        ])->toHtml(),
                    ]),
                    Form::make('player-merge-form')
                        ->action($action)
                        ->method('post')
                        ->dirtyGuard(false)
                        ->fields([
                            Select::make('id', __('admin-players.merge.manual'))
                                ->remote('players')
                                ->searchable(true)
                                ->required()
                                ->placeholder(__('admin-players.merge.search_placeholder'))
                                ->help('admin-players.merge.manual_help'),
                            Component::make('button', 'player-merge-submit')->props([
                                'type' => 'submit',
                                'variant' => 'secondary',
                                'icon' => 'sl.linear.branching-paths-up',
                                'label' => 'admin-players.merge.do',
                            ]),
                        ]),
                    PlayerCardTables::mergeCandidates($candidates),
                ]),
            Component::make('card', 'player-merge-history-card')
                ->props(['title' => 'admin-players.merge.history'])
                ->children([PlayerCardTables::mergeHistory(self::history($player))]),
        ];
    }

    /**
     * @return list<array{id: int, loserName: string, at: string, actor: string}>
     */
    private static function history(Player $player): array
    {
        $merges = array_values([...PlayerMerge::findAll(['winner_id' => $player->id, 'undone_at' => null])]);
        $actorIds = array_values(array_unique(array_filter(array_map(
            static fn(PlayerMerge $m): ?int => $m->actorId,
            $merges,
        ))));
        $actors = [];
        foreach ($actorIds === []
            ? []
            : User::query()->where('id', 'IN', new Parameter($actorIds))->fetchAll() as $actor) {
            $actors[$actor->id] = $actor->name;
        }

        $out = [];
        foreach ($merges as $merge) {
            $snapshot = $merge->snapshot;
            $out[] = [
                'id' => $merge->id,
                'loserName' => is_array($snapshot['loser'] ?? null)
                    ? (string) ( $snapshot['loser']['name'] ?? '—' )
                    : '—',
                'at' => PlayerCardTables::moment($merge->createdAt),
                'actor' => (string) ( $actors[$merge->actorId ?? 0] ?? '—' ),
            ];
        }

        return $out;
    }
}
