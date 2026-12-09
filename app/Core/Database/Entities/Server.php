<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\HasMany;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use Flute\Core\Servers\RankPack;

#[Entity]
#[Table(indexes: [
    new Index(columns: ['enabled']),
    new Index(columns: ['connect_key_id']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Server extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;

    #[Column(type: 'string')]
    public string $ip;

    #[Column(type: 'int')]
    public int $port;

    #[Column(type: 'string')]
    public string $mod;

    #[Column(type: 'string', nullable: true)]
    public ?string $rcon = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $display_ip = null;

    #[Column(type: 'integer', nullable: true)]
    public ?int $panel_connection_id = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $panel_identifier = null;

    #[Column(type: 'string', default: 'default')]
    public string $ranks = 'default';

    #[Column(type: 'boolean', default: false)]
    public bool $ranks_premier = false;

    #[Column(type: 'string', default: 'webp')]
    public string $ranks_format = 'webp';

    /** @var array<string, mixed>|null Decoded transparently by the JSON typecast. */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $additional = null;

    /**
     * Spare addresses a player may connect through: admin repeater rows (address, label, countries, check).
     * @var list<array<string, mixed>>|null
     */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $proxies = null;

    /** Pull token of the game companion plugin; only its sha256 hash is stored. */
    #[Column(type: 'string', nullable: true)]
    public ?string $connect_token = null;

    /** Names the server in a request that carries no token: {@see \Flute\Core\Api\GameLink\LinkSignature::keyId()}. */
    #[Column(type: 'string(32)', nullable: true)]
    public ?string $connect_key_id = null;

    /** Non-secret prefix of the pull token, shown in the admin UI for recognition. */
    #[Column(type: 'string', nullable: true)]
    public ?string $connect_token_prefix = null;

    /** Last GameLink heartbeat. */
    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $lastSeenAt = null;

    /** @var list<DatabaseConnection> */
    #[HasMany(target: 'DatabaseConnection', nullable: true)]
    public array $dbconnections = [];

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $updatedAt = null;

    #[Column(type: 'boolean', default: true)]
    public bool $enabled = true;

    /** By id, the one this request already loaded first: a list that names servers row by row asks once per server. */
    public static function byId(int $id): ?self
    {
        $loaded = orm()->getHeap()->find('server', ['id' => $id]);

        return $loaded instanceof self ? $loaded : self::findByPK($id);
    }

    public function getDbConnection(string $integration): ?DatabaseConnection
    {
        foreach ($this->dbconnections as $dbConnection) {
            if (!$dbConnection instanceof DatabaseConnection) {
                continue;
            }

            if (strcasecmp($dbConnection->integration, $integration) === 0) {
                return $dbConnection;
            }
        }

        return null;
    }

    /**
     * All database connections of this server, keyed by integration; falls back to a direct query when not eager-loaded.
     *
     * @return array<string, DatabaseConnection>
     */
    public function dbConnections(): array
    {
        $byIntegration = [];

        if (!empty($this->dbconnections)) {
            foreach ($this->dbconnections as $connection) {
                if ($connection instanceof DatabaseConnection) {
                    $byIntegration[$connection->integration] = $connection;
                }
            }

            return $byIntegration;
        }

        return dbservice()->connectionsOf($this->id);
    }

    public function hasDb(string $integration): bool
    {
        foreach (array_keys($this->dbConnections()) as $key) {
            if (strcasecmp($key, $integration) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Opens a ready-to-use external database for one of this server's integrations; uses the eager-loaded relation when present.
     * @throws \Exception when the server has no usable connection for $integration
     */
    public function db(string $integration): \Cycle\Database\DatabaseInterface
    {
        $connection = $this->getDbConnection($integration);

        return $connection !== null ? dbservice()->openExternal($connection) : dbservice()->open($integration, $this);
    }

    public function getConnectionString(): string
    {
        return empty($this->display_ip) ? $this->ip . ':' . $this->port : $this->display_ip;
    }

    public function setSettings(array $settings): void
    {
        $this->additional = $settings ?: null;
    }

    /**
     * @return array<string, mixed>
     */
    public function getSettings(): array
    {
        return $this->additional ?? [];
    }

    public function getSetting(string $key): mixed
    {
        return $this->getSettings()[$key] ?? null;
    }

    public function getRank(?string $rank, ?int $points): string
    {
        $points ??= 0;

        if ($this->ranks_premier) {
            $rankClass = 'gray-rank';

            if ($points >= 30000) {
                $rankClass = 'gold-rank';
            } elseif ($points >= 25000) {
                $rankClass = 'red-rank';
            } elseif ($points >= 20000) {
                $rankClass = 'pink-rank';
            } elseif ($points >= 15000) {
                $rankClass = 'purple-rank';
            } elseif ($points >= 10000) {
                $rankClass = 'blue-rank';
            } elseif ($points >= 5000) {
                $rankClass = 'wblue-rank';
            }

            return '<div class="premier-rank ' . $rankClass . '">' . number_format($points) . '</div>';
        }

        if ($rank === null || $rank === '' || $rank === '0') {
            return '';
        }

        $safeRank = preg_replace('/[^a-zA-Z0-9_\-]/', '', $rank) ?: '';
        if ($safeRank === '') {
            return '';
        }

        $safeAlt = htmlspecialchars($rank, ENT_QUOTES, 'UTF-8');
        $safeRanksDir = preg_replace('/[^a-zA-Z0-9_\-]/', '', $this->ranks) ?: 'default';

        $pack = RankPack::find($safeRanksDir);

        if ($pack?->style() === 'numeric') {
            if (!ctype_digit($safeRank)) {
                return '';
            }

            // The colour is `#rrggbb` by the manifest's own validation.
            $color = $pack->tier($safeRank);

            return (
                '<span class="rank-numeric"'
                . ( $color === null ? '' : ' style="--rank-color: ' . $color . '; color: ' . $color . '"' )
                . '>'
                . $safeRank
                . '</span>'
            );
        }

        // A set knows its own files, whatever their format; ranks_format is only for a set not found on disk.
        if ($pack !== null && $pack->url($safeRank) !== '') {
            return (
                '<img src="'
                . htmlspecialchars($pack->url($safeRank), ENT_QUOTES, 'UTF-8')
                . '" alt="'
                . htmlspecialchars($pack->title($safeRank) ?? $rank, ENT_QUOTES, 'UTF-8')
                . '" loading="lazy">'
            );
        }
        $safeFormat = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $this->ranks_format) ?: 'webp');
        if (!in_array($safeFormat, ['webp', 'png', 'jpg', 'jpeg', 'gif', 'svg'], true)) {
            $safeFormat = 'webp';
        }

        return (
            '<img src="'
            . asset('assets/img/ranks/' . $safeRanksDir . '/' . $safeRank . '.' . $safeFormat)
            . '" alt="'
            . $safeAlt
            . '" loading="lazy">'
        );
    }
}
