<?php

declare(strict_types = 1);

namespace Flute\Core\Markdown;

use Closure;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\EditorUpload;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\CommentWriter;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Support\ElapsedTime;
use Flute\Core\Support\FileUploader;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

/**
 * A picture put into an editor text: re-encoded upload with a random name, size and pace from the site settings.
 */
final class EditorUploads
{
    public function __construct(
        private readonly FileUploader $uploader,
        private readonly WriteRestrictions $restrictions,
    ) {
    }

    /** The scope of the core's own editors (comments, discussions): the site's switch alone. */
    public const DISCUSSION = 'discussion';

    /** @var array<string, \Closure(User, string): bool> */
    private static array $policies = [];

    /** @var array<string, Closure(list<string>): list<string>> */
    private static array $references = [];

    public static function enabled(): bool
    {
        return (bool) config('discussion.editor.uploads', true);
    }

    /**
     * Who may put pictures into the editors of one scope: `fn(User $user, string $context): bool`, the context
     * being what the editor was rendered with (a category id, a board…). Only narrows the site's own switch.
     */
    public static function policy(string $scope, \Closure $allows): void
    {
        self::$policies[$scope] = $allows;
    }

    /**
     * Which of the given picture file names the texts of one scope still contain: `fn(list<string> $names):
     * list<string>`. Only a scope that answers this has its unreferenced pictures deleted ({@see sweep()});
     * {@see foundIn()} builds the answer from the columns the texts live in.
     *
     * @param Closure(list<string>): list<string> $used
     */
    public static function references(string $scope, Closure $used): void
    {
        self::$references[$scope] = $used;
    }

    /**
     * The usual answer for {@see references()}: the names found in any row of these `table.column` texts,
     * deleted-but-restorable rows included (their pictures go when the rows are purged).
     *
     * @return Closure(list<string>): list<string>
     */
    public static function foundIn(string ...$columns): Closure
    {
        return static function (array $names) use ($columns): array {
            $used = [];
            foreach ($columns as $target) {
                [$table, $column] = explode('.', $target, 2);
                $left = array_values(array_diff($names, $used));
                if ($left === []) {
                    break;
                }
                $query = db()
                    ->select($column)
                    ->from($table)
                    ->where(static function ($where) use ($left, $column): void {
                        foreach ($left as $name) {
                            $where->orWhere($column, 'LIKE', '%' . $name . '%');
                        }
                    });
                foreach ($query->fetchAll() as $row) {
                    foreach ($left as $name) {
                        if (str_contains((string) $row[$column], $name)) {
                            $used[] = $name;
                        }
                    }
                }
            }

            return array_values(array_unique($used));
        };
    }

    /**
     * The site's switch, then the scope's policy; a scope nobody registered follows the site alone.
     * No scope, no picture: every editor names the place its text goes to.
     */
    public static function allows(User $user, string $scope, string $context = ''): bool
    {
        $policy = self::$policies[$scope] ?? null;

        return $scope !== '' && self::enabled() && ( $policy === null || $policy($user, $context) === true );
    }

    /** Binds the scope and context to the account the editor was rendered for: a request can't pick another. */
    public static function signature(User $user, string $scope, string $context): string
    {
        return hash_hmac(
            'sha256',
            $user->id . '|' . $scope . '|' . $context,
            'editor.upload|' . (string) config('app.key'),
        );
    }

    public static function maxMb(): int
    {
        return min(20, max(1, (int) config('discussion.editor.upload_max_mb', 4)));
    }

    /**
     * @return string the path of the stored picture under `public/`, for `![name](path)`
     * @throws InvalidArgumentException a translated reason for the person
     */
    public function store(User $user, ?UploadedFile $file, string $scope, string $context = ''): string
    {
        if (!self::allows($user, $scope, $context)) {
            throw new InvalidArgumentException((string) __('editor.kit.upload_off'));
        }
        if ($this->restrictions->isRestricted($user, $scope === self::DISCUSSION ? CommentWriter::SCOPE : $scope)) {
            throw new InvalidArgumentException((string) __('editor.kit.upload_restricted'));
        }
        if ($file === null || !$file->isValid()) {
            throw new InvalidArgumentException((string) __('editor.kit.upload_invalid'));
        }
        if ($file->getSize() > ( self::maxMb() * 1024 * 1024 )) {
            throw new InvalidArgumentException((string) __('editor.kit.upload_too_big', ['mb' => self::maxMb()]));
        }
        try {
            throttler()->throttle(
                ['editor.upload', $user->id],
                max(1, (int) config('discussion.editor.uploads_per_hour', 30)),
                3600,
                1,
                force: true,
            );
        } catch (TooManyRequestsException) {
            throw new InvalidArgumentException((string) __('editor.kit.too_fast'));
        }
        try {
            $path = $this->uploader->uploadImage($file, self::maxMb());
        } catch (Throwable $e) {
            logs()->info('editor.upload_refused', ['user' => $user->id, 'error' => $e->getMessage()]);

            throw new InvalidArgumentException((string) __('editor.kit.upload_invalid'));
        }
        if ($path === null) {
            throw new InvalidArgumentException((string) __('editor.kit.upload_invalid'));
        }
        try {
            $row = new EditorUpload();
            $row->path = $path;
            $row->scope = $scope;
            $row->userId = $user->id;
            $row->createdAt = new DateTimeImmutable();
            $row->saveOrFail();
        } catch (Throwable $e) {
            // The picture is still served; it just is never swept.
            logs()->warning('editor.upload_unrecorded', ['path' => $path, 'error' => $e->getMessage()]);
        }

        return $path;
    }

    /**
     * Deletes pictures older than `discussion.editor.orphan_hours` that no text of their scope references.
     * A scope without {@see references()} keeps all its pictures. Returns how many were deleted.
     */
    public function sweep(int $batch = 200): int
    {
        $before = ElapsedTime::shift(
            new DateTimeImmutable(),
            -max(1, (int) config('discussion.editor.orphan_hours', 48)) * 3600,
        );
        $scopes = array_keys(self::$references);
        if ($scopes === []) {
            return 0;
        }
        // ponytail: the least recently checked first, a batch an hour; a site with many thousand pictures
        // in use re-reads them in turn — a "referenced by" table filled on save is the upgrade.
        $rows = EditorUpload::query()
            ->where('created_at', '<', $before)
            ->where('scope', 'IN', new Parameter($scopes))
            ->orderBy('checked_at', 'ASC')
            ->limit($batch)
            ->fetchAll();
        $byScope = [];
        foreach ($rows as $row) {
            $byScope[$row->scope][basename($row->path)] = $row;
        }

        $deleted = 0;
        foreach ($byScope as $scope => $named) {
            try {
                $used = array_flip(self::$references[$scope](array_map('strval', array_keys($named))));
            } catch (Throwable $e) {
                logs()->warning('editor.upload_sweep_failed', ['scope' => $scope, 'error' => $e->getMessage()]);

                continue;
            }
            foreach ($named as $name => $row) {
                if (isset($used[$name])) {
                    $row->checkedAt = new DateTimeImmutable();
                    $row->saveOrFail();

                    continue;
                }
                $this->uploader->removeUploadedFile($row->path);
                $row->delete();
                $deleted++;
            }
        }

        return $deleted;
    }
}
