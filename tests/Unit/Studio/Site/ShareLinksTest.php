<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Site;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Entities\SiteVersion;
use Flute\Core\Modules\Studio\Revisions\ShareLinks;
use Flute\Core\Modules\Studio\Revisions\VersionStore;
use Flute\Tests\Support\FluteTestCase;

final class ShareLinksTest extends FluteTestCase
{
    private DatabaseInterface $db;

    private ShareLinks $links;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = SiteDatabase::make();
        $this->links = new ShareLinks($this->db);
    }

    public function test_a_token_resolves_and_only_its_hash_is_stored(): void
    {
        $made = $this->links->create('24h', null, '/rules', 7);

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $made['token']);
        self::assertSame('/rules', $this->links->resolve($made['token'])['path'] ?? null);

        $stored = $this->db->select('token_hash')->from(ShareLinks::TABLE)->fetchAll();
        self::assertSame(ShareLinks::hash($made['token']), $stored[0]['token_hash']);
        self::assertStringNotContainsString($made['token'], json_encode($stored));
    }

    public function test_a_wrong_or_malformed_token_resolves_to_nothing(): void
    {
        $made = $this->links->create('1h', null, '/', null);

        self::assertNull($this->links->resolve(strrev($made['token'])));
        self::assertNull($this->links->resolve('short'));
        self::assertNull($this->links->resolve($made['token'] . "'"));
    }

    public function test_a_link_stops_working_when_it_expires(): void
    {
        $now = new \DateTimeImmutable('2026-09-24 10:00:00');
        $version = ( new VersionStore($this->db) )->record(SiteVersion::CHECKPOINT, ['layers' => []]);
        $made = $this->links->create('1h', $version, '/', null, $now);

        self::assertSame(
            $version,
            $this->links->resolve($made['token'], $now->modify('+59 minutes'))['versionId'] ?? null,
        );
        self::assertNull($this->links->resolve($made['token'], $now->modify('+61 minutes')));
        self::assertSame([], $this->links->list($now->modify('+2 hours')));
    }

    public function test_a_link_to_a_missing_version_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->links->create('1h', 404, '/', null);
    }

    public function test_a_revoked_link_stops_working_at_once(): void
    {
        $made = $this->links->create('7d', null, '/', null);

        self::assertTrue($this->links->revoke($made['id']));
        self::assertNull($this->links->resolve($made['token']));
        self::assertNull($this->links->find($made['id']));
        self::assertFalse($this->links->revoke($made['id']), 'revoking twice changes nothing');
    }

    public function test_an_unknown_lifetime_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->links->create('forever', null, '/', null);
    }

    public function test_a_link_never_leads_off_the_site(): void
    {
        self::assertSame(
            '/evil.example/x',
            ShareLinks::path('//evil.example/x'),
            'a protocol-relative URL becomes a local path',
        );
        self::assertSame('/', ShareLinks::path('/\\evil.example'));
        self::assertSame('/news', ShareLinks::path('news'));
        self::assertSame('/news?x=1', ShareLinks::path('/news?x=1'));
    }
}
