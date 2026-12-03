<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;
use Flute\Core\Auth\SocialTokens;

/** Social links kept OAuth tokens open in `additional`: they are sealed as on a first read. Safe to run again. */
class OrmDefaultSealOpenSocialTokens extends Migration
{
    protected const DATABASE = 'default';

    private const BATCH = 500;

    public function up(): void
    {
        $db = $this->database();
        $last = 0;

        do {
            $rows = $db
                ->select('l.id', 'l.additional', 'n.key')
                ->from('user_social_networks as l')
                ->innerJoin('social_networks', 'n')
                ->on('n.id', 'l.socialNetwork_id')
                ->where('l.id', '>', $last)
                ->orderBy('l.id')
                ->limit(self::BATCH)
                ->fetchAll();

            foreach ($rows as $row) {
                $last = (int) $row['id'];
                $additional = json_decode((string) $row['additional'], true);
                $sealed = is_array($additional) ? SocialTokens::sealOpen($additional, (string) $row['key']) : null;
                if ($sealed !== null) {
                    $db->update(
                        'user_social_networks',
                        ['additional' => $sealed === [] ? null : json_encode($sealed)],
                        ['id' => $last],
                    )->run();
                }
            }
        } while (count($rows) === self::BATCH);
    }

    public function down(): void
    {
    }
}
