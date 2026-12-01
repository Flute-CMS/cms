<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\SystemHealth;

use Flute\Core\Authorization\CorePermissions;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

final class PermissionCatalogTest extends FluteTestCase
{
    public function test_core_permission_strings_are_declared_in_system_catalog(): void
    {
        $names = array_map(static fn(array $d): string => $d['name'], CorePermissions::declarations());
        $known = array_fill_keys($names, true);
        $used = $this->collectCorePermissionStrings();

        $missing = array_values(array_diff($used, array_keys($known)));

        self::assertSame([], $missing);
    }

    /**
     * @return string[]
     */
    private function collectCorePermissionStrings(): array
    {
        $permissions = [];
        foreach (ProjectFiles::under(self::projectPath('app/Core')) as $path) {
            $source = $this->stripComments((string) file_get_contents($path));

            foreach ($this->extractPermissionStrings($source, $path) as $permission) {
                $permissions[$permission] = true;
            }
        }

        $result = array_keys($permissions);
        sort($result);

        return $result;
    }

    /**
     * @return string[]
     */
    private function extractPermissionStrings(string $source, string $path): array
    {
        $patterns = [
            '/user\(\)->can\(\s*[\'"]([a-z][a-z0-9_.-]+\.[a-z0-9_.-]+)[\'"]/',
            '/[\'"]permission[\'"]\s*=>\s*[\'"]([a-z][a-z0-9_.-]+\.[a-z0-9_.-]+)[\'"]/',
            '/(?:public|protected)\s+(?:\?string\s+)?\$permission\s*=\s*[\'"]([a-z][a-z0-9_.-]+\.[a-z0-9_.-]+)[\'"]/',
            '/[\'"]can:([a-z][a-z0-9_.-]+\.[a-z0-9_.-]+)[\'"]/',
        ];

        if (str_ends_with($path, 'Package.php')) {
            $patterns[] = '/[\'"]([a-z][a-z0-9_.-]+\.[a-z0-9_.-]+)[\'"]/';
        }

        $permissions = [];
        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $source, $matches);
            foreach ($matches[1] ?? [] as $permission) {
                if ($this->looksLikePermission($permission)) {
                    $permissions[$permission] = true;
                }
            }
        }

        return array_keys($permissions);
    }

    /**
     * Comments are dropped first: doc examples such as 'admin.things' are illustrations, not permissions.
     */
    private function stripComments(string $source): string
    {
        $tokens = token_get_all($source);
        $out = '';

        foreach ($tokens as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }

                $out .= $token[1];

                continue;
            }

            $out .= $token;
        }

        return $out;
    }

    private function looksLikePermission(string $value): bool
    {
        if (str_starts_with($value, 'permissions.')) {
            return false;
        }

        return str_starts_with($value, 'admin.');
    }
}
