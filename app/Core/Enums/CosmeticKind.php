<?php

declare(strict_types = 1);

namespace Flute\Core\Enums;

use Cycle\ActiveRecord\Query\ActiveQuery;
use Flute\Core\Database\Entities\AvatarFrame;
use Flute\Core\Database\Entities\NicknameStyle;
use Flute\Core\Database\Entities\ProfileEffect;
use Flute\Core\Services\AvatarFrameService;
use Flute\Core\Services\CosmeticsService;
use Flute\Core\Services\NicknameStyleService;
use Flute\Core\Services\ProfileEffectService;

/**
 * The four equippable cosmetic kinds. Avatar and profile frames share the avatar_frames table, split by its kind column.
 */
enum CosmeticKind: string
{
    case Frame = 'frame';
    case ProfileFrame = 'profile_frame';
    case Effect = 'effect';
    case NickStyle = 'nick_style';

    /** @return class-string<AvatarFrame|ProfileEffect|NicknameStyle> */
    public function entity(): string
    {
        return match ($this) {
            self::Frame, self::ProfileFrame => AvatarFrame::class,
            self::Effect => ProfileEffect::class,
            self::NickStyle => NicknameStyle::class,
        };
    }

    /** User property holding the equipped item id. */
    public function userField(): string
    {
        return match ($this) {
            self::Frame => 'avatarFrameId',
            self::ProfileFrame => 'profileFrameId',
            self::Effect => 'profileEffectId',
            self::NickStyle => 'nicknameStyleId',
        };
    }

    /** Site-wide switch (Admin → Settings → Cosmetics). Profile frames follow frames, nick styles follow colors. */
    public function enabled(): bool
    {
        return match ($this) {
            self::Frame, self::ProfileFrame => CosmeticsService::framesEnabled(),
            self::Effect => CosmeticsService::effectsEnabled(),
            self::NickStyle => CosmeticsService::colorsEnabled(),
        };
    }

    /**
     * Every item of this kind, active or not.
     *
     * @return ActiveQuery<AvatarFrame|ProfileEffect|NicknameStyle>
     */
    public function query(): ActiveQuery
    {
        $query = $this->entity()::query();

        return match ($this) {
            self::Frame => $query->where('kind', AvatarFrame::KIND_AVATAR),
            self::ProfileFrame => $query->where('kind', AvatarFrame::KIND_PROFILE),
            default => $query,
        };
    }

    public function find(int $id): AvatarFrame|ProfileEffect|NicknameStyle|null
    {
        return $id > 0 ? $this->query()->where('id', $id)->fetchOne() : null;
    }

    /** Drop the per-request resolver cache after a catalogue mutation. */
    public function flushCache(): void
    {
        match ($this) {
            self::Frame, self::ProfileFrame => AvatarFrameService::flushCache(),
            self::Effect => ProfileEffectService::flushCache(),
            self::NickStyle => NicknameStyleService::flushCache(),
        };
    }

    /** Human label translation key (`profile.shop.kinds.*`). */
    public function label(): string
    {
        return 'profile.shop.kinds.' . $this->value;
    }
}
