<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Cycle\Migrations\Migration;
use Flute\Core\Modules\Studio\Revisions\VersionChain;
use RuntimeException;

class OrmDefault9da0fe7fa1c948bb8db28bb00ead0444 extends Migration
{
    protected const DATABASE = 'default';

    private const BATCH = 1000;

    public function up(): void
    {
        $this->table('site_versions')
        ->addColumn('changed', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('summary', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('link_menu_overrides')
        ->alterColumn('hidden', 'boolean', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
        $this->table('comments')
        ->addColumn('published_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
        $this->table('payment_reversals')
        ->addColumn('gateway_amount_places', 'tinyInteger', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 4,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();

        $db = $this->database();

        // A server row used to hold false for "not set"; kept, it would now override a global hide for that server.
        $db
            ->update('link_menu_overrides', ['hidden' => null])
            ->where('server_id', '!=', null)
            ->where('hidden', false)
            ->run();

        $this->fillPublishedAt();
    }

    public function down(): void
    {
        $db = $this->database();
        $amounts = $this->legacyReversalAmounts();
        $this->assertNoServerShowsAGlobalHide();

        foreach ($amounts as $id => $minor) {
            $db
                ->update('payment_reversals', ['gateway_amount_minor' => $minor, 'gateway_amount_places' => null])
                ->where('id', $id)
                ->run();
        }

        // The code before this migration reads every snapshot as a whole site.
        $chain = new VersionChain($db);
        $deltas = $db->select(['id', 'kind'])->from('site_versions')->where('snapshot', 'LIKE', '%"base":%')->orderBy('id');
        foreach ($deltas->fetchAll() as $row) {
            $id = (int) $row['id'];
            $raw = $db->select('snapshot')->from('site_versions')->where('id', $id)->run()->fetchColumn();
            $snapshot = json_decode((string) $raw, true);
            if (is_array($snapshot) && isset($snapshot['base'])) {
                $chain->materialize($id, $snapshot, (string) $row['kind']);
            }
        }

        $db->update('link_menu_overrides', ['hidden' => false])->where('hidden', null)->run();

        $this->table('payment_reversals')
        ->dropColumn('gateway_amount_places')
        ->update();
        $this->table('comments')
        ->dropColumn('published_at')
        ->update();
        $this->table('link_menu_overrides')
        ->alterColumn('hidden', 'boolean', [
            'nullable' => false,
            'defaultValue' => '0',
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
        $this->table('site_versions')
        ->dropColumn('changed')
        ->dropColumn('summary')
        ->update();
    }

    /**
     * Every comment that was ever public. Legacy rows carry no publish mark, so the audit decides: a pending comment
     * counts as public only after an approval or a restore on record (one posted public and sent back by an edit is
     * announced again when approved); a hidden one is public unless its last hiding said it never was.
     */
    private function fillPublishedAt(): void
    {
        $db = $this->database();
        $db
            ->update('comments', ['published_at' => new Fragment('created_at')])
            ->where('published_at', null)
            ->where('status', 'NOT IN', new Parameter(['pending', 'hidden']))
            ->run();

        $last = 0;
        do {
            $comments = $db
                ->select('id', 'status')
                ->from('comments')
                ->where('published_at', null)
                ->where('status', 'IN', new Parameter(['pending', 'hidden']))
                ->where('id', '>', $last)
                ->orderBy('id')
                ->limit(self::BATCH)
                ->fetchAll();
            if ($comments === []) {
                break;
            }
            $last = (int) $comments[array_key_last($comments)]['id'];
            $ids = array_map(static fn(array $row): string => (string) $row['id'], $comments);

            $public = array_flip(array_map('intval', array_column($db
                ->select('entity_id')
                ->distinct()
                ->from('audit_logs')
                ->where('entity', 'comment')
                ->where('action', 'IN', new Parameter(['discussion.comment.approved', 'discussion.comment.restored']))
                ->where('entity_id', 'IN', new Parameter($ids))
                ->fetchAll(), 'entity_id')));

            $lastHidings = array_column($db
                ->select(new Fragment('MAX(id) AS id'))
                ->from('audit_logs')
                ->where('entity', 'comment')
                ->where('action', 'discussion.comment.hidden')
                ->where('entity_id', 'IN', new Parameter($ids))
                ->groupBy('entity_id')
                ->fetchAll(), 'id');
            $neverPublished = [];
            if ($lastHidings !== []) {
                foreach ($db
                    ->select('entity_id', 'payload')
                    ->from('audit_logs')
                    ->where('id', 'IN', new Parameter($lastHidings))
                    ->fetchAll() as $row) {
                    $payload = is_string($row['payload']) ? json_decode($row['payload'], true) : null;
                    $neverPublished[(int) $row['entity_id']] = is_array($payload)
                        && ( $payload['never_published'] ?? null ) === true;
                }
            }

            $publish = [];
            foreach ($comments as $row) {
                $id = (int) $row['id'];
                $wasPublic = $row['status'] === 'hidden' ? !( $neverPublished[$id] ?? false ) : isset($public[$id]);
                if ($wasPublic) {
                    $publish[] = $id;
                }
            }

            if ($publish !== []) {
                $db
                    ->update('comments', ['published_at' => new Fragment('created_at')])
                    ->where('id', 'IN', new Parameter($publish))
                    ->run();
            }
        } while (count($comments) === self::BATCH);
    }

    /**
     * Before this migration a server row's false meant "not set", so a server shown against a global hide would
     * lose the item on rollback.
     *
     * @throws RuntimeException such a row exists; nothing is changed
     */
    private function assertNoServerShowsAGlobalHide(): void
    {
        $db = $this->database();
        $hidden = [];
        $global = $db->select('item_id')->from('link_menu_overrides')->where('server_id', null)->where('hidden', true);
        foreach ($global->fetchAll() as $row) {
            $hidden[(string) $row['item_id']] = true;
        }

        $shown = [];
        $servers = $db
            ->select('item_id', 'server_id')
            ->from('link_menu_overrides')
            ->where('server_id', '!=', null)
            ->where('hidden', false);
        foreach ($servers->fetchAll() as $row) {
            if (isset($hidden[(string) $row['item_id']])) {
                $shown[] = $row['item_id'] . '@' . $row['server_id'];
            }
        }

        if ($shown !== []) {
            throw new RuntimeException(
                'link_menu_overrides shows ' . implode(', ', $shown) . ' on a server while the item is hidden '
                . 'everywhere else; the column before this migration cannot say that. Nothing was changed.',
            );
        }
    }

    /**
     * Refund amounts written with their own scale, brought back to the ×100 the old code reads.
     *
     * @return array<int, int|null> id => amount
     * @throws RuntimeException an amount finer than 0.01; nothing is changed
     */
    private function legacyReversalAmounts(): array
    {
        $amounts = [];
        $finer = [];
        foreach ($this->database()
            ->select('id', 'gateway_amount_minor', 'gateway_amount_places')
            ->from('payment_reversals')
            ->where('gateway_amount_places', '!=', null)
            ->fetchAll() as $row) {
            $id = (int) $row['id'];
            $places = (int) $row['gateway_amount_places'];
            if ($row['gateway_amount_minor'] === null) {
                $amounts[$id] = null;
                continue;
            }
            $minor = (int) $row['gateway_amount_minor'];
            if ($places <= 2) {
                $amounts[$id] = $minor * 10 ** ( 2 - $places );
                continue;
            }
            $step = 10 ** ( $places - 2 );
            if ($minor % $step !== 0) {
                $finer[] = $id;
                continue;
            }
            $amounts[$id] = intdiv($minor, $step);
        }

        if ($finer !== []) {
            throw new RuntimeException(
                'payment_reversals rows ' . implode(', ', $finer) . ' hold refunds finer than 0.01 (a three-decimal '
                . 'currency); the column before this migration keeps hundredths only and would change them. '
                . 'Nothing was changed.',
            );
        }

        return $amounts;
    }
}
