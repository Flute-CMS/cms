<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Revisions;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Support\ElapsedTime;

/**
 * Read-only links to the draft for people without an admin login. Only the SHA-256 of the 32-byte token is stored.
 * A link expires on its own and can be revoked; both are checked on every request.
 */
final class ShareLinks
{
    public const TABLE = 'site_share_links';

    /** Lifetimes an editor can pick, in seconds. */
    public const TTL = ['1h' => 3600, '24h' => 86400, '7d' => 604800];

    public const PATH_MAX = 255;

    /** @mago-ignore analysis:non-existent-class-like */
    public function __construct(
        private readonly DatabaseInterface $db,
    ) {
    }

    /**
     * @return array{id: int, token: string} the only time the raw token exists
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment — Cycle DBAL sits outside the analysed sources
     */
    public function create(string $ttl, ?int $versionId, string $path, ?int $by, ?\DateTimeImmutable $now = null): array
    {
        $seconds = self::TTL[$ttl] ?? throw new \InvalidArgumentException('ttl');

        if (
            $versionId !== null
            && $this->db->select('id')->from(VersionStore::TABLE)->where('id', $versionId)->count() === 0
        ) {
            throw new \InvalidArgumentException('version');
        }

        $now ??= new \DateTimeImmutable();
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        $id = $this->db
            ->insert(self::TABLE)
            ->values([
                'token_hash' => self::hash($token),
                'version_id' => $versionId,
                'path' => self::path($path),
                'created_by' => $by,
                'created_at' => $now,
                'expires_at' => ElapsedTime::shift($now, $seconds),
            ])
            ->run();

        return ['id' => is_numeric($id) ? (int) $id : 0, 'token' => $token];
    }

    /** @return array{id: int, versionId: ?int, path: string, expiresAt: string}|null a link that works right now */
    public function resolve(string $token, ?\DateTimeImmutable $now = null): ?array
    {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
            return null;
        }

        return $this->active(['token_hash' => self::hash($token)], $now)[0] ?? null;
    }

    /**
     * The same check by id: a viewer's session remembers the link, never the token.
     *
     * @return array{id: int, versionId: ?int, path: string, expiresAt: string}|null
     */
    public function find(int $id, ?\DateTimeImmutable $now = null): ?array
    {
        return $this->active(['id' => $id], $now)[0] ?? null;
    }

    /** @return list<array{id: int, versionId: ?int, path: string, expiresAt: string}> newest first */
    public function list(?\DateTimeImmutable $now = null): array
    {
        return $this->active([], $now);
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment */
    public function revoke(int $id, ?\DateTimeImmutable $now = null): bool
    {
        $affected = $this->db->update(
            self::TABLE,
            ['revoked_at' => $now ?? new \DateTimeImmutable()],
            [
                'id' => $id,
                'revoked_at' => null,
            ],
        )->run();

        return $affected > 0;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Only a local path (one leading slash, no backslash or space): a share link never redirects off the site. */
    public static function path(string $path): string
    {
        $path = '/' . ltrim(trim($path), '/');

        return preg_match('/[\s\\\\]/', $path) === 1 ? '/' : mb_substr($path, 0, self::PATH_MAX);
    }

    /**
     * @return list<array{id: int, versionId: ?int, path: string, expiresAt: string}>
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,invalid-iterator,mixed-array-access
     */
    private function active(array $where, ?\DateTimeImmutable $now): array
    {
        $query = $this->db
            ->select(['id', 'version_id', 'path', 'expires_at'])
            ->from(self::TABLE)
            ->where('revoked_at', null)
            ->where('expires_at', '>', $now ?? new \DateTimeImmutable());

        foreach ($where as $column => $value) {
            $query->where($column, $value);
        }

        $out = [];

        foreach ($query->orderBy('id', 'DESC')->limit(50)->fetchAll() as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'versionId' => is_numeric($row['version_id'] ?? null) ? (int) $row['version_id'] : null,
                'path' => (string) $row['path'],
                'expiresAt' => (string) $row['expires_at'],
            ];
        }

        return $out;
    }
}
