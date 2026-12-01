<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Controllers;

use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Modules\Auth\Middlewares\SocialSupplementMiddleware;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class SocialSupplementController extends BaseController
{
    #[Get('/social/supplement', middleware: SocialSupplementMiddleware::class)]
    public function getPage(FluteRequest $request): Response|View
    {
        $encrypted = session()->get('social_supplement');
        if (!$encrypted) {
            flash()->error(__('auth.supplement.session_expired'));

            return response()->redirect(route('login'));
        }

        try {
            $data = json_decode(encrypt()->decrypt($encrypted), true);
        } catch (\Throwable $e) {
            session()->remove('social_supplement');
            flash()->error(__('auth.supplement.session_expired'));

            return response()->redirect(route('login'));
        }

        if (empty($data['issued_at']) || ( time() - $data['issued_at'] ) > 900) {
            session()->remove('social_supplement');
            flash()->error(__('auth.supplement.session_expired'));

            return response()->redirect(route('login'));
        }

        $socialId = $data['social_id'] ?? null;
        $social = $socialId ? SocialNetwork::findByPK($socialId) : null;

        breadcrumb()->add(transConfig('app.name'), (string) url('/'))->add(__('auth.supplement.header'));

        return view('flute::pages.social-supplement', [
            'providerKey' => $social !== null ? $social->key : $data['provider_key'] ?? '',
            'providerIcon' => $social !== null ? $social->icon : '',
        ]);
    }
}
