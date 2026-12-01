<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use RuntimeException;
use Throwable;

/**
 * Access tokens for private cosmetic-pack repositories, per pack id. Kept out of
 * config/ (tracked in git, dumped by the settings screens) in
 * storage/app/cosmetics/pack-tokens.json — not web-exposed, mode 0600 — and each
 * value encrypted with the app key ({@see EncryptService}). Never returned to
 * the admin UI: callers only learn whether a token is set.
 *
 * A token is stored with the repository it was entered for and is handed out for that repository only, so
 * repointing a pack never sends it to another host. An entry without a repository is never handed out.
 */
final class CosmeticPackTokens
{
    public function __construct(
        private ?string $file = null,
    ) {
        $this->file ??= storage_path('app/cosmetics/pack-tokens.json');
    }

    public function has(string $packId, string $repo): bool
    {
        return $this->cipher($packId, $repo) !== null;
    }

    /** Decrypted token for this repository, or null (unset, entered for another one, or undecryptable). */
    public function get(string $packId, string $repo): ?string
    {
        $cipher = $this->cipher($packId, $repo);
        if ($cipher === null) {
            return null;
        }

        try {
            $token = encrypt()->decryptString($cipher);
        } catch (Throwable) {
            return null;
        }

        return $token !== '' ? $token : null;
    }

    /**
     * Store the token for one repository, or remove the pack's token when it is empty.
     *
     * @throws RuntimeException when the token is malformed, has no repository to belong to, or cannot be written
     */
    public function set(string $packId, ?string $token, string $repo = ''): void
    {
        $all = $this->all();
        $token = trim((string) $token);
        if ($token === '') {
            unset($all[$packId]);
        } else {
            if (strlen($token) > 512 || preg_match('/[\s]/', $token)) {
                throw new RuntimeException(__('admin-cosmetics.source.invalid_token'));
            }
            if ($repo === '') {
                throw new RuntimeException(__('admin-cosmetics.source.invalid_repo'));
            }
            $all[$packId] = ['repo' => $repo, 'token' => encrypt()->encryptString($token)];
        }

        $dir = dirname((string) $this->file);
        if (!is_dir($dir) && !@mkdir($dir, 0o700, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create directory: ' . $dir);
        }
        if (file_put_contents((string) $this->file, json_encode($all, JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write the pack tokens file.');
        }
        @chmod((string) $this->file, 0o600);
    }

    private function cipher(string $packId, string $repo): ?string
    {
        $entry = $this->all()[$packId] ?? null;
        if ($repo === '' || !is_array($entry) || ( $entry['repo'] ?? null ) !== $repo) {
            return null;
        }

        return is_string($entry['token'] ?? null) ? $entry['token'] : null;
    }

    /** @return array<string, mixed> */
    private function all(): array
    {
        if (!is_file((string) $this->file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents((string) $this->file), true);

        return is_array($data) ? $data : [];
    }
}
