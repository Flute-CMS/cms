<?php

declare(strict_types = 1);

namespace Flute\Core\Privacy\Jobs;

use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\Notification;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserConsent;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;
use Flute\Core\Privacy\Contracts\PersonalDataContributor;
use Flute\Core\Privacy\Support\GdprPaths;
use Flute\Core\Privacy\Support\TableSections;
use Flute\Core\Queue\Contracts\JobInterface;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * Collects a user's personal data into a JSON archive (GDPR data-portability).
 * Reads every readable personal section through the ORM and writes a
 * single file to the local filesystem:
 *
 *     storage/app/gdpr-exports/{userId}-{token}.json
 *
 * Idempotent-ish: the file path is derived from user id + token, so re-running
 * the same request overwrites that user's own export and never appends.
 *
 * READ-ONLY w.r.t. user data — it only persists an audit record and the export
 * file; it never mutates the entities it reads.
 */
final class ExportUserDataJob implements JobInterface
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly SurfaceRegistry $surfaces,
        private readonly TableSections $tables,
    ) {
    }

    public function handle(array $payload): void
    {
        $userId = (int) ( $payload['user_id'] ?? 0 );
        $token = is_string($payload['token'] ?? null) ? $payload['token'] : '';

        if ($userId <= 0 || $token === '') {
            return;
        }

        $user = User::findByPK($userId);
        if (!$user instanceof User) {
            return;
        }

        $this->audit->record('privacy.export_requested', 'user', $userId, ['token' => $token]);

        $archive = $this->buildArchive($user);

        $path = GdprPaths::exportFile($userId, $token);
        $this->writeArchive($path, $archive);

        $this->audit->record('privacy.export_completed', 'user', $userId, [
            'token' => $token,
            'path' => $path,
            'sections' => array_keys($archive['data']),
            'incomplete' => $archive['incomplete'] ?? [],
        ]);

        if (( $payload['notify'] ?? false ) === true) {
            $this->notifyReady($user, $token);
        }
    }

    public static function downloadUrl(#[\SensitiveParameter] string $token): string
    {
        return rtrim((string) config('app.url', ''), '/') . '/profile/privacy/export/' . $token;
    }

    private function notifyReady(User $user, #[\SensitiveParameter] string $token): void
    {
        try {
            app(NotificationTemplateService::class)->send('core.data_export_ready', $user, [
                'url' => self::downloadUrl($token),
            ]);
        } catch (Throwable $e) {
            logs('security')->warning('GDPR export: ready notification failed: ' . $e->getMessage());
        }
    }

    /**
     * @return array{generated_at: string, user_id: int, data: array<string, mixed>, incomplete?: list<string>}
     */
    private function buildArchive(User $user): array
    {
        $archive = [
            'generated_at' => ( new \DateTimeImmutable() )->format(DATE_ATOM),
            'user_id' => $user->id,
            'data' => [],
        ];

        $failed = [];
        $sections =
            [
                'profile' => fn(): array => $this->profile($user),
                'roles' => fn(): array => $this->roles($user),
                'social_networks' => fn(): array => $this->socialNetworks($user->id),
                'balance_history' => fn(): array => $this->balanceHistory($user->id),
                'payments' => fn(): array => $this->tables->payments($user->id),
                'notifications' => fn(): array => $this->notifications($user->id),
                'devices' => fn(): array => $this->devices($user->id),
                'consents' => fn(): array => $this->consents($user->id),
            ] + $this->tables->activity($user->id);

        foreach ($sections as $section => $read) {
            try {
                $archive['data'][$section] = $read();
            } catch (Throwable $e) {
                $archive['data'][$section] = [];
                $failed[] = $section;
                logs('security')->warning('GDPR export: failed to read ' . $section . ': ' . $e->getMessage());
            }
        }

        foreach ($this->surfaces->providersAs(
            SurfaceKeys::PRIVACY_CONTRIBUTOR,
            PersonalDataContributor::class,
        ) as $contributor) {
            $key = '';

            try {
                $key = $contributor->key();

                if (preg_match('/^[a-z0-9_.]{1,64}$/', $key) !== 1 || array_key_exists($key, $archive['data'])) {
                    throw new \RuntimeException('section name is malformed or taken');
                }

                $archive['data'][$key] = $contributor->export($user);
            } catch (Throwable $e) {
                $failed[] = $key !== '' ? $key : $contributor::class;
                logs('security')->warning(
                    'GDPR export: contributor ' . $contributor::class . ' failed: ' . $e->getMessage(),
                );
            }
        }

        // The archive says what it lacks instead of passing for complete.
        if ($failed !== []) {
            $archive['incomplete'] = $failed;
        }

        return $archive;
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(User $user): array
    {
        return [
            'id' => $user->id,
            'login' => $user->login,
            'name' => $user->name,
            'uri' => $user->uri,
            'email' => $user->email,
            'avatar' => $user->avatar,
            'banner' => $user->banner,
            'verified' => $user->verified,
            'approved' => $user->approved,
            'balance' => $user->balance,
            'created_at' => $this->date($user->createdAt),
            'last_logged' => $this->date($user->last_logged),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function roles(User $user): array
    {
        $roles = [];

        foreach ($user->getSortedRoles() as $role) {
            $roles[] = [
                'id' => $role->id ?? null,
                'name' => $role->name,
            ];
        }

        return $roles;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function socialNetworks(int $userId): array
    {
        $rows = [];

        foreach ($this->fetchFor(UserSocialNetwork::class, $userId) as $social) {
            if (!$social instanceof UserSocialNetwork) {
                continue;
            }

            $rows[] = [
                'network' => $social->socialNetwork->key ?? null,
                'value' => $social->value,
                'url' => $social->url,
                'name' => $social->name,
                'linked_at' => $this->date($social->linkedAt),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function balanceHistory(int $userId): array
    {
        $rows = [];

        foreach ($this->fetchFor(BalanceHistory::class, $userId) as $entry) {
            if (!$entry instanceof BalanceHistory) {
                continue;
            }

            $rows[] = [
                'type' => $entry->type,
                'amount' => $entry->amount,
                'balance_after' => $entry->balanceAfter,
                'source' => $entry->source,
                'description' => $entry->description,
                'created_at' => $this->date($entry->createdAt),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function notifications(int $userId): array
    {
        $rows = [];

        foreach ($this->fetchFor(Notification::class, $userId) as $notification) {
            if (!$notification instanceof Notification) {
                continue;
            }

            $rows[] = [
                'title' => $notification->title,
                'content' => $notification->content,
                'type' => $notification->type,
                'url' => $notification->url,
                'viewed' => $notification->viewed,
                'created_at' => $this->date($notification->createdAt),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function devices(int $userId): array
    {
        $rows = [];

        foreach ($this->fetchFor(UserDevice::class, $userId) as $device) {
            if (!$device instanceof UserDevice) {
                continue;
            }

            $rows[] = [
                'device_details' => $device->deviceDetails,
                'ip' => $device->ip,
                'created_at' => $this->date($device->createdAt),
                'last_used_at' => $this->date($device->lastUsedAt),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function consents(int $userId): array
    {
        $rows = [];

        foreach ($this->fetchFor(UserConsent::class, $userId) as $consent) {
            if (!$consent instanceof UserConsent) {
                continue;
            }

            $rows[] = [
                'document' => $consent->document,
                'version' => $consent->version,
                'locale' => $consent->locale,
                'source' => $consent->source,
                'accepted_at' => $this->date($consent->acceptedAt),
            ];
        }

        return $rows;
    }

    /**
     * @param class-string $entity
     *
     * @return iterable<object>
     */
    private function fetchFor(string $entity, int $userId): iterable
    {
        /** @var iterable<object> $rows */
        $rows = $entity::query()->where('user_id', $userId)->fetchAll();

        return $rows;
    }

    private function date(?\DateTimeInterface $value): ?string
    {
        return $value?->format(DATE_ATOM);
    }

    /**
     * @param array<string, mixed> $archive
     */
    private function writeArchive(string $path, array $archive): void
    {
        GdprPaths::ensureExportDir();

        file_put_contents(
            $path,
            (string) json_encode($archive, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX,
        );

        @chmod($path, 0o600);
    }
}
