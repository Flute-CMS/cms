<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\Storage\PrivateExposure;
use Flute\Core\Storage\S3StorageDisk;
use Flute\Core\Storage\StorageManager;
use Illuminate\Support\Arr;

final class StorageSection extends SectionProvider
{
    private const S3 = 'filesystems.disks.s3.';

    /**
     * @param list<SettingDefinition> $definitions
     * @param array<string, mixed>    $posted
     * @param ?callable(string): bool $readable
     */
    public static function refusal(
        array $definitions,
        array $posted,
        ?StorageManager $storage = null,
        ?callable $readable = null,
    ): ?string {
        $persister = new SettingsPersister();
        $config = ['filesystems' => (array) config('filesystems')];
        foreach ($definitions as $definition) {
            Arr::set($config, $definition->key, $persister->resolveValue($definition, $posted));
        }
        $exposed = PrivateExposure::exposed($config['filesystems'], $storage, $readable);

        return (
            $exposed === []
                ? null
                : (string) __('admin-main-settings.messages.storage_private_public', [
                    'folders' => PrivateExposure::folders($exposed),
                ])
        );
    }

    protected function sectionId(): string
    {
        return 'storage';
    }

    protected function section(): SettingsSection
    {
        $section = $this
            ->makeSection('sl.linear.folder-with-files', 95)
            ->navGroup(self::N . 'advanced')
            ->docs(self::G . 'storage_s3', 'site/settings-advanced#storage')
            ->notice(static fn(): ?Component => (
                trim((string) config('filesystems.disks.s3.bucket')) === ''
                    ? Component::make('hint', 'settings-storage-providers')->props([
                        'key' => 'storage-providers',
                        'icon' => 'sl.linear.cloud-storage',
                        'title' => 'admin-main-settings.notices.storage_providers_title',
                        'text' => 'admin-main-settings.notices.storage_providers',
                    ])
                    : null
            ));

        return S3StorageDisk::sdkInstalled()
            ? $section
            : $section->banner('public_disk', 's3', 'admin-main-settings.banners.storage_no_sdk');
    }

    protected function definitions(): array
    {
        return [
            $this->disk('filesystems.default', 'public_disk'),
            $this->disk('filesystems.disks.private.driver', 'private_disk'),
            $this->disk('filesystems.disks.backups.driver', 'backup_disk'),
            $this->s3('bucket')->placeholder(self::P . 's3_bucket'),
            $this->s3('key'),
            $this->s3('secret')->control('password'),
            $this
                ->s3('endpoint')
                ->control('url')
                ->placeholder(self::P . 's3_endpoint')
                ->help(self::H . 's3_endpoint'),
            $this->s3('region')->default('us-east-1')->placeholder(self::P . 's3_region'),
            $this
                ->s3('url')
                ->control('url')
                ->placeholder(self::P . 's3_url')
                ->help(self::H . 's3_url'),
            $this
                ->s3('use_path_style_endpoint', 'path_style')
                ->control('switch')
                ->default(true)
                ->advanced()
                ->help(self::H . 's3_path_style'),
        ];
    }

    private function disk(string $key, string $input): SettingDefinition
    {
        return $this
            ->defG($key)
            ->input($input)
            ->sensitive()
            ->group(self::G . 'storage_disks')
            ->control('select')
            ->options([
                'local' => 'admin-main-settings.options.storage.local',
                's3' => 'admin-main-settings.options.storage.s3',
            ])
            ->props(['allowEmpty' => false])
            ->default('local')
            ->label(self::L . $input)
            ->help(self::H . $input);
    }

    private function s3(string $field, ?string $name = null): SettingDefinition
    {
        $name ??= $field;

        return $this
            ->defG(self::S3 . $field)
            ->input('s3_' . $name)
            ->sensitive()
            ->group(self::G . 'storage_s3')
            ->label(self::L . 's3_' . $name);
    }
}
