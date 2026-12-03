<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Concerns;

use Flute\Core\Database\Entities\AvatarFrame;
use Flute\Core\Database\Entities\User;

/**
 * Equipped cosmetics of a user (avatar, frames, nickname style, profile effect and colors) as the views read them.
 *
 * Composed into {@see User}; kept outside `Entities/`, where every file is read as an entity.
 */
trait HandlesUserCosmetics
{
    /**
     * Bare avatar image URL for <img src>, OIDC picture or meta tags; empty string when neither avatar nor default is set.
     */
    public function getAvatarUrl(): string
    {
        $default = (string) config('profile.default_avatar', '');
        $src = $this->avatar ?? $default;
        if ($src === $default || $src === '') {
            $src = \Flute\Core\Services\AvatarFallback::for($this) ?? $src;
        }

        return $src === '' ? '' : (string) asset($src);
    }

    /**
     * The URL of the equipped avatar frame, or null; the frame overlays getAvatar() output on every call site.
     */
    public function getAvatarFrame(): ?string
    {
        if ($this->avatarFrameId === null || !\Flute\Core\Services\CosmeticsService::framesEnabled()) {
            return null;
        }

        return \Flute\Core\Services\AvatarFrameService::resolveUrl($this->avatarFrameId, AvatarFrame::KIND_AVATAR);
    }

    /** Equipped profile-card frame image URL, or null. */
    public function getProfileFrame(): ?string
    {
        if ($this->profileFrameId === null || !\Flute\Core\Services\CosmeticsService::framesEnabled()) {
            return null;
        }

        return \Flute\Core\Services\AvatarFrameService::resolveUrl($this->profileFrameId, AvatarFrame::KIND_PROFILE);
    }

    /** `nick-style nick-style--{slug}` for the equipped style, or ''. */
    public function getNicknameStyleClass(): string
    {
        if ($this->nicknameStyleId === null || !\Flute\Core\Services\CosmeticsService::colorsEnabled()) {
            return '';
        }

        return \Flute\Core\Services\NicknameStyleService::classFor($this->nicknameStyleId);
    }

    /**
     * Equipped profile-effect overlay URL, or null; per-request cached by ProfileEffectService.
     */
    public function getProfileEffectUrl(): ?string
    {
        if (
            $this->profileEffectId === null
            || !\Flute\Core\Services\CosmeticsService::effectsEnabled()
            || !class_exists(\Flute\Core\Services\ProfileEffectService::class)
        ) {
            return null;
        }

        return \Flute\Core\Services\ProfileEffectService::resolveUrl($this->profileEffectId);
    }

    /**
     * Layer spec of the equipped profile effect for the shared overlay partial, or null.
     * @return list<array<string, int|bool|string>>|null
     */
    public function getProfileEffectSpec(): ?array
    {
        if ($this->getProfileEffectUrl() === null) {
            return null;
        }

        return \Flute\Core\Services\ProfileEffectService::resolveSpec((int) $this->profileEffectId);
    }

    /**
     * The user's chosen profile accent color (hex), or null when unset or the cosmetics color feature is disabled.
     */
    public function getProfileColor(): ?string
    {
        if (!\Flute\Core\Services\CosmeticsService::colorsEnabled()) {
            return null;
        }

        return \Flute\Core\Services\ProfileColorService::isValidHex((string) $this->profileColor)
            ? $this->profileColor
            : null;
    }

    /** Second gradient color; null when unset or colors are disabled. */
    public function getProfileColorSecondary(): ?string
    {
        if (!\Flute\Core\Services\CosmeticsService::colorsEnabled()) {
            return null;
        }

        return \Flute\Core\Services\ProfileColorService::isValidHex((string) $this->profileColorSecondary)
            ? $this->profileColorSecondary
            : null;
    }

    /**
     * Theme-adjusted variants of the profile color so it reads on both themes.
     *
     * @return array{dark: string, light: string}|null
     */
    public function getProfileColorVariants(): ?array
    {
        $color = $this->getProfileColor();

        return $color === null ? null : \Flute\Core\Services\ProfileColorService::variants($color);
    }

    /**
     * Discord-style profile theme from profileColor; null when the user has no custom color (callers fall back to the role color).
     *
     * @return array{
     *   primary: string,
     *   secondary: string,
     *   name: array{dark: string, light: string},
     *   surface: array{dark: string, light: string},
     *   surface2: array{dark: string, light: string}
     * }|null
     */
    public function getProfileTheme(): ?array
    {
        if (!\Flute\Core\Services\CosmeticsService::colorsEnabled()) {
            return null;
        }

        return \Flute\Core\Services\ProfileColorService::theme(
            $this->getProfileColor(),
            $this->getProfileColorSecondary(),
        );
    }

    /**
     * Inline CSS variables for Discord-like card theming. Empty string when unset.
     */
    public function getProfileThemeStyle(): string
    {
        $theme = $this->getProfileTheme();
        if ($theme === null) {
            return '';
        }

        $parts = [
            '--profile-theme-primary:' . $theme['primary'],
            '--profile-theme-secondary:' . $theme['secondary'],
            '--profile-theme-name-dark:' . $theme['name']['dark'],
            '--profile-theme-name-light:' . $theme['name']['light'],
            '--profile-theme-surface-dark:' . $theme['surface']['dark'],
            '--profile-theme-surface-light:' . $theme['surface']['light'],
            '--profile-theme-surface2-dark:' . $theme['surface2']['dark'],
            '--profile-theme-surface2-light:' . $theme['surface2']['light'],
        ];

        return implode(';', $parts);
    }

    /**
     * The canonical avatar accessor: HTML with the frame overlay by default; $html = false returns just the image URL.
     *
     * @param array{size?: int, class?: string, alt?: string, rounded?: bool, frame?: ?string, frameScale?: float} $options
     */
    public function getAvatar(bool $html = true, array $options = []): string
    {
        $url = $this->getAvatarUrl();

        if (!$html) {
            return $url;
        }

        $frame = array_key_exists('frame', $options) ? $options['frame'] : $this->getAvatarFrame();

        $data = [
            'url' => $url,
            'frame' => is_string($frame) && $frame !== '' ? $frame : null,
            'size' => isset($options['size']) ? max(0, (int) $options['size']) : 0,
            'rounded' => ( $options['rounded'] ?? true ) !== false,
            'alt' => (string) ( $options['alt'] ?? $this->name ?? '' ),
            'class' => trim((string) ( $options['class'] ?? '' )),
            'frameScale' => isset($options['frameScale']) ? (float) $options['frameScale'] : 1.34,
            'userId' => $this->id,
        ];

        // Presentation lives in the theme partial, not here; fall back to a bare
        // <img> only if the view layer is unavailable (e.g. a CLI context).
        try {
            return (string) view('flute::partials.user-avatar', $data);
        } catch (\Throwable) {
            return $url === ''
                ? ''
                : '<img src="'
                . htmlspecialchars($url, ENT_QUOTES)
                . '" alt="'
                . htmlspecialchars($data['alt'], ENT_QUOTES)
                . '" loading="lazy">';
        }
    }
}
