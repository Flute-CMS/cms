<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Sections;

use Cycle\Migrations\Capsule;
use Cycle\Migrations\Migration;
use Flute\Core\Database\DatabaseConnection;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StoredRichTextMigrationTest extends IntegrationTestCase
{
    private ?int $page = null;

    public function test_a_link_saved_before_the_fix_loses_its_address_and_clean_pages_are_not_rewritten(): void
    {
        $this->bootApp('/')->get(DatabaseConnection::class)->getOrm();

        $clean = '<p>Hi <a href="https://example.test/">rules</a></p>';
        $doc = static fn(string $body): string => json_encode([
            'version' => 3,
            'sections' => [['id' => 's_text0001', 'type' => 'ui.text', 'settings' => ['body' => $body]]],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        db()
            ->insert('section_pages')
            ->values([
                'name' => 'phpunit-richtext',
                'draft' => $doc($clean),
                'published' => $doc('<p><a href="javascript:alert(1)">x</a></p>'),
            ])
            ->run();
        $this->page = (int) db()
            ->select('id')
            ->from('section_pages')
            ->where('name', 'phpunit-richtext')
            ->fetchAll()[0]['id'];

        require_once
            self::projectPath('app/Core/Database/Migrations/20261017.120000_0_0_default_recheck_stored_rich_text.php');
        $migration = ( new \Migration\OrmDefaultRecheckStoredRichText() )->withCapsule(new Capsule(db()));
        self::assertInstanceOf(Migration::class, $migration);
        $migration->up();
        $row = $this->row();

        self::assertSame($doc($clean), $row['draft']);
        self::assertSame(
            '<p><a>x</a></p>',
            json_decode((string) $row['published'], true)['sections'][0]['settings']['body'],
        );

        $migration->up();

        self::assertSame($row, $this->row(), 'a second run changes nothing');
    }

    protected function tearDown(): void
    {
        try {
            if ($this->page !== null) {
                db()->delete('section_pages')->where('id', $this->page)->run();
            }
        } finally {
            parent::tearDown();
        }
    }

    /** @return array<string, mixed> */
    private function row(): array
    {
        return db()->select('draft', 'published')->from('section_pages')->where('id', $this->page)->fetchAll()[0];
    }
}
