<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Support;

use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\AvatarFrame;
use Flute\Core\Database\Entities\NicknameStyle;
use Flute\Core\Database\Entities\ProfileEffect;
use Flute\Core\Enums\CosmeticKind;
use Flute\Core\Services\NicknameStyleCss;
use Flute\Core\Services\NicknameStyleService;

/**
 * Validates the create/edit input and copies it onto a catalogue item; the fields differ by kind.
 */
final class CosmeticItemWriter
{
    /** @return array<string, string> field => error; empty when the item was filled */
    public static function fill(
        AvatarFrame|ProfileEffect|NicknameStyle $item,
        CosmeticKind $kind,
        PageContext $ctx,
    ): array {
        $name = trim((string) $ctx->input('name', ''));
        $errors = [];

        if ($name === '') {
            $errors['name'] = __('admin-avatar-frames.messages.name_required');
        }

        if ($item instanceof NicknameStyle) {
            $errors += self::fillStyle($item, $ctx, $name);
        } else {
            $image = trim((string) $ctx->input('image', ''));
            if ($image === '') {
                $errors['image'] = __('admin-avatar-frames.messages.image_required');
            } elseif (!self::isImageAddress($image)) {
                $errors['image'] = __('admin-avatar-frames.messages.image_invalid');
            }
            $item->image = $image;
        }

        if ($errors !== []) {
            return $errors;
        }

        if ($item instanceof AvatarFrame) {
            $item->kind = $kind === CosmeticKind::ProfileFrame ? AvatarFrame::KIND_PROFILE : AvatarFrame::KIND_AVATAR;
        }

        $item->name = mb_substr($name, 0, 255);
        $item->active = (bool) $ctx->input('active', false);
        $item->price = CosmeticAdmin::parsePrice($ctx->input('price', 0));

        return [];
    }

    /** An http(s) URL (the media library hands back absolute ones), or a site path that stays inside public/. */
    private static function isImageAddress(string $image): bool
    {
        if (preg_match('~^https?://[^/\\\\]~i', $image) === 1) {
            return true;
        }

        return preg_match('~^[a-z][a-z0-9+.-]*:|^//|\\\\|(^|/)\.\.(/|$)~i', $image) !== 1;
    }

    /** @return array<string, string> */
    private static function fillStyle(NicknameStyle $style, PageContext $ctx, string $name): array
    {
        $slug = strtolower(trim((string) $ctx->input('slug', '')));
        $look = (string) $ctx->input('look', NickStyleLook::CUSTOM);
        $css = (string) $ctx->input('css', '');
        $font = (string) $ctx->input('font', '');
        $errors = [];

        if ($slug === '') {
            $slug = self::freeSlug(NicknameStyleService::slugify($name), $style);
        } elseif (preg_match('/^[a-z0-9][a-z0-9-]{0,47}$/', $slug) !== 1) {
            $errors['slug'] = __('admin-avatar-frames.messages.slug_invalid');
        } elseif (self::slugTaken($slug, $style)) {
            $errors['slug'] = __('admin-avatar-frames.messages.slug_taken');
        }

        if ($look === NickStyleLook::CUSTOM) {
            $css = NickStyleLook::stripMarker($css);
        }

        if (mb_strlen($css) > NicknameStyleCss::MAX_LENGTH) {
            $errors['css'] = __('admin-avatar-frames.messages.css_too_long');
        } elseif ($look !== NickStyleLook::CUSTOM && NickStyleLook::parse($css)['look'] !== $look) {
            // The browser composes the CSS of a ready look; a stale or empty field is not saved as one.
            $errors['look'] = __('admin-avatar-frames.messages.look_not_built');
        } elseif (NicknameStyleCss::scope($css, 'x') === '') {
            $errors['css'] = __('admin-avatar-frames.messages.css_empty');
        }

        if ($font !== '' && !array_key_exists($font, NicknameStyleService::fonts())) {
            $errors['font'] = __('admin-avatar-frames.messages.font_invalid');
        }

        if ($errors !== []) {
            return $errors;
        }

        $style->slug = $slug;
        $style->css = $css;
        $style->font = $font === '' ? null : $font;
        $style->sort = max(0, min(9999, (int) $ctx->input('sort', 0)));

        return [];
    }

    /** A code made from the name: `style-N` when the name has no latin letters, a number added when taken. */
    private static function freeSlug(string $base, NicknameStyle $style): string
    {
        $base = preg_match('/^[a-z0-9]/', $base) === 1 ? substr($base, 0, 40) : 'style';
        $slug = $base === 'style' ? 'style-1' : $base;

        for ($n = 2; self::slugTaken($slug, $style); $n++) {
            $slug = $base . '-' . $n;
        }

        return $slug;
    }

    private static function slugTaken(string $slug, NicknameStyle $style): bool
    {
        $taken = NicknameStyle::query()->where('slug', $slug);
        if (isset($style->id)) {
            $taken->where('id', '!=', $style->id);
        }

        return (int) $taken->count() > 0;
    }
}
