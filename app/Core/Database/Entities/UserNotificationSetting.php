<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;

#[Entity]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
#[Index(columns: ['user_id'], unique: true)]
class UserNotificationSetting extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: 'User', nullable: false)]
    public User $user;

    /**
     * Global channel preferences: {"email": true, "inapp": true}
     *
     * @var array<string, mixed>|null Decoded transparently by the JSON typecast.
     */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $channel_settings = null;

    /**
     * Per-template overrides: {"example.purchase_success": {"email": false}, "auth.login": {"inapp": false}}
     *
     * @var array<string, mixed>|null Decoded transparently by the JSON typecast.
     */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $template_settings = null;

    #[Column(type: 'boolean', nullable: true)]
    public ?bool $sound = null;

    #[Column(type: 'boolean', nullable: true)]
    public ?bool $mention_sound = null;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $updatedAt = null;

    /**
     * The account's sound choices as markup attribute values: 'true' / 'false', '' while never chosen.
     *
     * @return array{sound: string, mention_sound: string}
     */
    public static function soundAttributes(int $userId): array
    {
        $setting = self::findOne(['user_id' => $userId]);
        $flag = static fn(?bool $on): string => $on === null ? '' : ( $on ? 'true' : 'false' );

        return ['sound' => $flag($setting?->sound), 'mention_sound' => $flag($setting?->mention_sound)];
    }

    public function getChannelSettings(): array
    {
        return $this->normalizeChannelSettings($this->channel_settings ?? []);
    }

    public function setChannelSettings(array $data): void
    {
        $normalized = $this->normalizeChannelSettings($data);
        $this->channel_settings = $normalized ?: null;
    }

    public function getTemplateSettings(): array
    {
        return $this->normalizeTemplateSettings($this->template_settings ?? []);
    }

    public function setTemplateSettings(array $data): void
    {
        $normalized = $this->normalizeTemplateSettings($data);
        $this->template_settings = $normalized ?: null;
    }

    public function isChannelEnabled(string $channel): bool
    {
        $settings = $this->getChannelSettings();

        return isset($settings[$channel]) ? (bool) $settings[$channel] : true;
    }

    public function isTemplateChannelEnabled(string $templateKey, string $channel): bool
    {
        $templateSettings = $this->getTemplateSettings();

        if (isset($templateSettings[$templateKey][$channel])) {
            return (bool) $templateSettings[$templateKey][$channel];
        }

        return $this->isChannelEnabled($channel);
    }

    private function normalizeChannelSettings(array $settings): array
    {
        $normalized = [];
        foreach ($settings as $channel => $enabled) {
            if (!is_string($channel) || $channel === '' || !is_scalar($enabled)) {
                continue;
            }

            $enabled = filter_var($enabled, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($enabled === null) {
                continue;
            }

            $normalized[$channel] = $enabled;
        }

        return $normalized;
    }

    private function normalizeTemplateSettings(array $settings): array
    {
        $normalized = [];
        foreach ($settings as $template => $channels) {
            if (!is_string($template) || $template === '' || !is_array($channels)) {
                continue;
            }

            $normalizedChannels = $this->normalizeChannelSettings($channels);
            if ($normalizedChannels !== []) {
                $normalized[$template] = $normalizedChannels;
            }
        }

        return $normalized;
    }
}
