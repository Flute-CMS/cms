<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Controllers;

use Flute\Admin\Packages\AvatarFrames\Support\NicknameStyleAi;
use Flute\Core\Ai\AiFailure;
use Flute\Core\Database\Entities\NicknameStyle;
use Flute\Core\Services\NicknameStyleCss;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** POST /admin/nickname-styles/ai — sanitized AI style variants for the nickname-style form. */
final class NicknameStyleAiController extends BaseController
{
    public function generate(FluteRequest $request): Response
    {
        $offer = ai()->offer();
        if ($offer !== null) {
            return $this->json(['error' => $offer->text()], 503);
        }

        $prompt = mb_substr(trim((string) $request->input('prompt', '')), 0, 300);
        $refine = mb_substr(trim((string) $request->input('refine', '')), 0, 300);
        $base = mb_substr((string) $request->input('base', ''), 0, NicknameStyleCss::MAX_LENGTH);
        $raw = $request->input('colors', []);
        $colors = [];
        foreach (array_slice(is_array($raw) ? $raw : [], 0, 3) as $color) {
            if (is_string($color) && preg_match('/^#[0-9a-f]{6}$/i', $color) === 1) {
                $colors[] = $color;
            }
        }

        if ($prompt === '' && $refine === '') {
            return $this->json(['error' => __('admin-avatar-frames.ai.prompt_required')], 422);
        }

        // One model call takes 20-60 s; the default 30 s execution limit would kill it mid-reply.
        @set_time_limit(max(30, (int) config('ai.timeout', 180)) + 15);

        try {
            $variants = app(NicknameStyleAi::class)->generate(
                $prompt,
                $colors,
                $refine,
                NicknameStyleCss::scope($base, 'x') === '' ? '' : $base,
                translation()->getLocale(),
            );
        } catch (Throwable $e) {
            logs()->warning('Nickname style AI failed: ' . $e->getMessage());

            return $this->json([
                'error' => AiFailure::notice(AiFailure::classify($e)) ?? __('admin-avatar-frames.ai.failed'),
            ], 502);
        }

        if ($variants === []) {
            return $this->json(['error' => __('admin-avatar-frames.ai.nothing_safe')], 502);
        }

        foreach ($variants as $i => $variant) {
            $variants[$i]['slug'] = self::freeSlug($variant['slug']);
            $variants[$i]['preview'] = NicknameStyleCss::scope($variant['css'], 'ai-preview');
        }

        return $this->json(['variants' => $variants]);
    }

    private static function freeSlug(string $slug): string
    {
        $slug = substr($slug, 0, 40);
        for ($i = 2, $candidate = $slug; $i < 50; $candidate = $slug . '-' . $i++) {
            if ((int) NicknameStyle::query()->where('slug', $candidate)->count() === 0) {
                return $candidate;
            }
        }

        return $slug . '-' . bin2hex(random_bytes(2));
    }
}
