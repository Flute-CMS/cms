<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Permissions;

use Flute\Core\Authorization\CorePermissions;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

/**
 * Every permission string used to gate access must be registered: an unregistered one is always-true or always-false.
 */
final class PermissionUsageIntegrityTest extends FluteTestCase
{
    public function test_every_used_permission_is_registered(): void
    {
        $registry = new PermissionRegistry();
        $registry->registerMany(CorePermissions::declarations());

        // A module declares its own in its manifest.
        foreach (glob(self::projectPath('app/Modules') . '/*/module.json') ?: [] as $manifest) {
            $registry->registerMany(json_decode((string) file_get_contents($manifest), true)['permissions'] ?? []);
        }

        $used = $this->collectUsedPermissionStrings();

        // Sanity: the scanner actually found something.
        self::assertNotEmpty($used, 'Permission usage scanner found no permission strings — scanner is broken.');

        $missing = [];
        foreach ($used as $permission) {
            if (!$registry->has($permission)) {
                $missing[] = $permission;
            }
        }

        sort($missing);

        self::assertSame(
            [],
            $missing,
            "These permission strings are used in code but missing from the PermissionRegistry catalog:\n  "
                . implode("\n  ", $missing),
        );
    }

    /**
     * @return list<string>
     */
    private function collectUsedPermissionStrings(): array
    {
        $found = [];

        foreach (ProjectFiles::under(self::projectPath('app')) as $file) {
            $contents = (string) file_get_contents($file);

            foreach ($this->extractPermissionStrings($contents) as $permission) {
                $found[$permission] = true;
            }
        }

        return array_keys($found);
    }

    /**
     * Only admin.* / sections.* literals inside can/canAll/canAny/requirePermission/getPermissions calls:
     * conservative on purpose, so i18n keys and other dotted strings are not swept in.
     * @return list<string>
     */
    private function extractPermissionStrings(string $contents): array
    {
        $result = [];

        $callPattern = '/(?:->can|->canAll|->canAny|requirePermission|function\s+getPermissions)\s*\(.*?\)/s';

        if (!preg_match_all($callPattern, $contents, $callMatches)) {
            // getPermissions bodies span multiple lines; also scan return arrays.
            $callMatches = [[]];
        }

        $blocks = $callMatches[0];

        if (preg_match_all(
            '/function\s+getPermissions\s*\([^)]*\)\s*:\s*array\s*\{(.*?)\}/s',
            $contents,
            $bodyMatches,
        )) {
            foreach ($bodyMatches[1] as $body) {
                $blocks[] = $body;
            }
        }

        foreach ($blocks as $block) {
            if (preg_match_all('/[\'"]((?:admin|sections)\.[a-z0-9_.]+)[\'"]/', $block, $litMatches)) {
                foreach ($litMatches[1] as $literal) {
                    $result[$literal] = true;
                }
            }
            // Bare 'admin' is the getPermissions default.
            if (preg_match_all('/[\'"](admin)[\'"]/', $block, $bare)) {
                foreach ($bare[1] as $literal) {
                    $result[$literal] = true;
                }
            }
        }

        return array_keys($result);
    }
}
