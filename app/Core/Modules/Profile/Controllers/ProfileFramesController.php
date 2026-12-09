<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Controllers;

use Exception;
use Flute\Core\Database\Entities\User;
use Flute\Core\Enums\CosmeticKind;
use Flute\Core\Events\UserChangedEvent;
use Flute\Core\Exceptions\BalanceNotEnoughException;
use Flute\Core\Exceptions\CosmeticUnavailableException;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Middleware;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Services\CosmeticShopService;
use Flute\Core\Services\CosmeticsService;
use Flute\Core\Services\NicknameStyleService;
use Flute\Core\Services\ProfileColorService;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FileUploader;
use Flute\Core\Support\FluteRequest;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Profile editor: {@see editor()} lazy-loads the editor body; equip/upload/colour endpoints
 * persist and announce the change (UserChangedEvent → HX-Trigger user-change) for live repaint.
 */
#[Route('/profile/')]
#[Middleware(['auth', 'site_mode:profile'])]
class ProfileFramesController extends BaseController
{
    private const LEGACY_FIELDS = [
        'effect_id' => 'effect',
        'profile_frame_id' => 'profile_frame',
        'nick_style_id' => 'nick_style',
        'frame_id' => 'frame',
    ];

    /** Lazy-loaded body of the full-size profile editor (appearance: avatar, frame, theme, banner, effect). */
    #[Get('editor')]
    #[Get('cosmetics')]
    public function editor(FluteRequest $request): View|Response
    {
        $user = user()->getCurrentUser();
        abort_unless($user instanceof User, 403);

        // Opened as an address, the editor is the profile with its modal open.
        if (!$request->isOnlyHtmx()) {
            return redirect((string) url(route('profile.show', ['id' => $user->getUrl()]))->addParams([
                ...$request->query->all(),
                'openEditor' => '1',
            ]));
        }

        return view('flute::partials.profile-editor.index', ['user' => $user]);
    }

    /** The catalogue address opens the editor on the picker of the first enabled kind, owned items and the shop side by side. */
    #[Get('cosmetics/catalog')]
    public function catalog(FluteRequest $request): View|Response
    {
        $user = user()->getCurrentUser();
        if (!$request->query->has('pick') && $user instanceof User && CosmeticsService::userCanEquip($user)) {
            $pickers = [
                'frames' => CosmeticKind::Frame,
                'name-styles' => CosmeticKind::NickStyle,
                'effects' => CosmeticKind::Effect,
                'profile-frames' => CosmeticKind::ProfileFrame,
            ];
            foreach ($pickers as $pick => $kind) {
                if ($kind->enabled()) {
                    $request->query->set('pick', $pick);
                    break;
                }
            }
        }

        return $this->editor($request);
    }

    #[Post('cosmetics', middleware: 'csrf')]
    public function equip(FluteRequest $request): Response
    {
        $user = user()->getCurrentUser();

        if (!$user instanceof User || !CosmeticsService::userCanEquip($user)) {
            abort_if($request->isOnlyHtmx(), 403);

            return redirect((string) url('/'));
        }

        [$kind, $raw] = $this->equipTarget($request);
        $itemId = $raw === null || $raw === '' || $raw === 'none' ? null : (int) $raw;

        if ($kind === null || !CosmeticShopService::equip($user, $kind, $itemId)) {
            if ($request->isOnlyHtmx() || $request->expectsJson()) {
                return new JsonResponse(['success' => false, 'message' => __('profile.shop.not_equippable')], 422);
            }

            flash()->add('error', __('profile.shop.not_equippable'));

            return redirect((string) url(route('profile.show', ['id' => $user->getUrl()])));
        }

        // equip() persists directly; announce it so open pages repaint (HX-Trigger user-change).
        events()->dispatch(new UserChangedEvent($user), UserChangedEvent::NAME);

        if ($request->expectsJson()) {
            return new JsonResponse(['success' => true, 'kind' => $kind->value, 'id' => $itemId]);
        }

        if (!$request->isOnlyHtmx()) {
            flash()->add('success', __('profile.frames.saved'));

            return redirect((string) url(route('profile.show', ['id' => $user->getUrl()])));
        }

        // The editor updated optimistically; the HX-Trigger user-change header carries the result.
        return response()->make('', 200);
    }

    /** Buy a priced cosmetic with the balance. 422 + `missing` when the balance is short. */
    #[Post('cosmetics/buy', middleware: 'csrf')]
    public function buy(FluteRequest $request): JsonResponse
    {
        $user = user()->getCurrentUser();
        $kind = CosmeticKind::tryFrom((string) $request->input('kind'));

        if (!$user instanceof User || !CosmeticsService::userCanEquip($user)) {
            return new JsonResponse(['success' => false], 403);
        }

        throttler()->throttle(['action' => 'cosmetic_buy', 'user' => $user->id], 20, 60, 5);

        try {
            if ($kind === null) {
                throw new CosmeticUnavailableException('Unknown cosmetic kind.');
            }

            $result = CosmeticShopService::purchase($user, $kind, (int) $request->input('id'));
        } catch (CosmeticUnavailableException) {
            return new JsonResponse(['success' => false, 'message' => __('profile.shop.unavailable')], 404);
        } catch (BalanceNotEnoughException $e) {
            $missing = $e->getNeededSum();

            return new JsonResponse([
                'success' => false,
                'error' => 'insufficient_balance',
                'missing' => $missing,
                'balance' => (float) $user->balance,
                'message' => __('profile.shop.not_enough', [
                    ':amount' => number_format($missing, 2, '.', ' '),
                    ':currency' => (string) config('lk.currency_view'),
                ]),
            ], 422);
        }

        return new JsonResponse([
            'success' => true,
            'status' => $result['status'],
            'price' => $result['price'],
            'balance' => (float) $user->balance,
        ]);
    }

    /** The shared stylesheet of every active nickname style; `?v=` busts it on change. */
    public function nickStyles(): Response
    {
        $css = NicknameStyleService::compiled()['css'];

        return new Response($css, 200, [
            'Content-Type' => 'text/css; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * `kind` + `id`, or the legacy per-kind field (`frame_id`, `effect_id`, …).
     *
     * @return array{0: ?CosmeticKind, 1: mixed}
     */
    private function equipTarget(FluteRequest $request): array
    {
        $kind = CosmeticKind::tryFrom((string) $request->input('kind'));
        if ($kind !== null) {
            return [$kind, $request->input('id')];
        }

        foreach (self::LEGACY_FIELDS as $field => $case) {
            if ($request->input($field) !== null) {
                return [CosmeticKind::from($case), $request->input($field)];
            }
        }

        return [CosmeticKind::Frame, null];
    }

    /**
     * Uploads (or resets) the own avatar or banner. The wire/htmx transport drops file inputs, so the picker crops client-side and posts multipart.
     * Persisting fires UserChangedEvent, so the theme's user-change listener live-swaps the images.
     */
    #[Post('cosmetics/image', middleware: ['csrf', 'throttle:user,30,60'])]
    public function uploadImage(FluteRequest $request): JsonResponse
    {
        $user = user()->getCurrentUser();

        if (!$user instanceof User) {
            return $this->json(['success' => false], 403);
        }

        $field = $request->input('field') === 'banner' ? 'banner' : 'avatar';

        if ($request->input('remove') === '1') {
            $old = $user->{$field};
            if ($field === 'avatar') {
                $defaultAvatar = (string) config('profile.default_avatar', 'assets/img/no_avatar.webp');
                $user->avatar = $defaultAvatar !== '' ? $defaultAvatar : null;
            } else {
                $user->banner = null;
            }
            user()->updateUser($user);
            $this->pruneUpload($old);

            return $this->imageResponse($user, $field);
        }

        $file = $request->files->get('image');
        if ($file === null) {
            return $this->json(['success' => false, 'message' => __('profile.frames.upload_error')], 422);
        }

        $maxMb = $field === 'banner'
            ? (int) config('profile.max_banner_size', 5)
            : (int) config('profile.max_avatar_size', 2);
        try {
            $path = app(FileUploader::class)->uploadImage($file, $maxMb > 0 ? $maxMb : 5);
        } catch (Exception) {
            $path = null;
        }

        if ($path === null) {
            return $this->json(['success' => false, 'message' => __('profile.frames.upload_error')], 422);
        }

        $old = $user->{$field};
        $user->{$field} = $path;
        user()->updateUser($user);
        $this->pruneUpload($old);

        return $this->imageResponse($user, $field);
    }

    #[Post('cosmetics/color', middleware: 'csrf')]
    public function saveColor(FluteRequest $request): JsonResponse
    {
        $user = user()->getCurrentUser();

        if (!$user instanceof User || !CosmeticsService::colorsEnabled() || !CosmeticsService::userCanEquip($user)) {
            return $this->json(['success' => false], 403);
        }

        if ($request->input('remove') === '1') {
            $user->profileColor = null;
            $user->profileColorSecondary = null;
        } else {
            $color = (string) $request->input('color');
            if (!ProfileColorService::isValidHex($color)) {
                return $this->json(['success' => false, 'message' => __('profile.frames.upload_error')], 422);
            }
            $user->profileColor = $color;

            $secondary = (string) $request->input('secondary');
            $user->profileColorSecondary = ProfileColorService::isValidHex($secondary) ? $secondary : null;
        }

        user()->updateUser($user);

        return $this->json([
            'success' => true,
            'color' => $user->profileColor,
            'secondary' => $user->profileColorSecondary,
            'variants' => $user->getProfileColorVariants(),
            'theme' => $user->getProfileTheme(),
            'themeStyle' => $user->getProfileThemeStyle(),
        ]);
    }

    private function imageResponse(User $user, string $field): JsonResponse
    {
        $avatar = $user->getAvatarUrl();
        if ($avatar === '') {
            $fallback = (string) config('profile.default_avatar', 'assets/img/no_avatar.webp');
            $avatar = $fallback !== '' ? (string) asset($fallback) : (string) asset('assets/img/no-avatar.webp');
        }

        $banner = '';
        if (is_string($user->banner) && $user->banner !== '') {
            $banner = (string) asset($user->banner);
        } else {
            $defaultBanner = (string) config('profile.default_banner', 'assets/img/no_banner.webp');
            $banner = $defaultBanner !== '' ? (string) asset($defaultBanner) : '';
        }

        return $this->json([
            'success' => true,
            'field' => $field,
            'avatar' => $avatar,
            'banner' => $banner,
        ]);
    }

    private function pruneUpload(mixed $old): void
    {
        if (is_string($old) && str_starts_with($old, 'assets/uploads/')) {
            app(FileUploader::class)->removeUploadedFile($old);
        }
    }
}
