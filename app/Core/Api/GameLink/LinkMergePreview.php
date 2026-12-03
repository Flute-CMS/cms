<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

use Flute\Core\Api\GameLink\Contracts\LinkMergePreviewContributor;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * Game-side snapshot taken when a code is claimed; stored on the claim, so the card never changes under the owner.
 */
final class LinkMergePreview
{
    public function __construct(
        private readonly PlayerService $players,
    ) {
    }

    /**
     * @return array{
     *     server: ?string,
     *     player: ?array{name: ?string, first_seen: string, last_seen: ?string},
     *     deliveries: int,
     *     lines: list<array{label: string, value: string}>
     * }
     */
    public function build(IdentityRef $identity, ?Server $server): array
    {
        $player = $this->players->resolvePlayer($identity);

        $deliveries = (int) db()
            ->select()
            ->from('command_deliveries')
            ->where('identity_type', $identity->type)
            ->where('identity_value', $identity->value)
            ->where('status', CommandDelivery::STATUS_DONE)
            ->count();

        $lines = [];
        foreach (app(SurfaceRegistry::class)->providersAs(
            SurfaceKeys::LINK_MERGE_PREVIEW,
            LinkMergePreviewContributor::class,
        ) as $contributor) {
            try {
                foreach ($contributor->preview($identity, $player) as $line) {
                    if (isset($line['label'], $line['value'])) {
                        $lines[] = ['label' => (string) $line['label'], 'value' => (string) $line['value']];
                    }
                }
            } catch (Throwable $e) {
                logs()->warning('gamelink.merge_preview.contributor_failed', [
                    'contributor' => $contributor::class,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'server' => $server?->name,
            'player' => $player === null
                ? null
                : [
                    'name' => $player->name,
                    'first_seen' => $player->createdAt->format(DATE_ATOM),
                    'last_seen' => $player->lastSeenAt?->format(DATE_ATOM),
                ],
            'deliveries' => $deliveries,
            'lines' => array_slice($lines, 0, 8),
        ];
    }
}
