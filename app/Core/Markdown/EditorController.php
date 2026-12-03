<?php

declare(strict_types = 1);

namespace Flute\Core\Markdown;

use Flute\Core\Database\Entities\User;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;

/** The kit editor's two requests: a picture put into the text, and who `@log…` may name. */
final class EditorController extends BaseController
{
    #[Route('/editor/upload', name: 'editor.upload', methods: ['POST'], middleware: ['auth', 'csrf'])]
    public function upload(FluteRequest $request, EditorUploads $uploads): JsonResponse
    {
        $user = user()->getCurrentUser();
        if (!$user instanceof User) {
            return json(['error' => (string) __('editor.kit.upload_invalid')], 403);
        }
        $scope = (string) $request->query->get('scope', '');
        $context = (string) $request->query->get('context', '');
        if (
            $scope === ''
            || !hash_equals(EditorUploads::signature($user, $scope, $context), (string) $request->query->get('sig', ''))
        ) {
            return json(['error' => (string) __('editor.kit.upload_invalid')], 403);
        }
        try {
            $file = $request->files->get('image');
            $url = $uploads->store($user, $file instanceof UploadedFile ? $file : null, $scope, $context);
        } catch (InvalidArgumentException $e) {
            return json(['error' => $e->getMessage()], 422);
        }

        return json(['url' => $url]);
    }

    /** Accounts whose login starts with the typed letters: login, name, avatar. */
    #[Route('/editor/mentions', name: 'editor.mentions', methods: ['GET'], middleware: ['auth', 'throttle:user,60,60'])]
    public function mentions(FluteRequest $request): JsonResponse
    {
        $q = (string) $request->input('q', '');
        // People know each other by the shown name, not the login: either one finds them.
        if (preg_match('/\A[\p{L}\p{N}_.-]{1,32}\z/u', $q) !== 1) {
            return json([]);
        }
        $like = addcslashes($q, '%_\\') . '%';
        $users = User::query()
            ->where(static fn($where) => $where->where('login', 'LIKE', $like)->orWhere('name', 'LIKE', $like))
            ->where('isTemporary', false)
            ->where('id', '!=', (int) user()->getCurrentUser()?->id)
            ->orderBy('login')
            ->limit(8)
            ->fetchAll();

        $rows = [];
        foreach ($users as $u) {
            if ($u instanceof User && (string) $u->login !== '') {
                $rows[] = ['login' => (string) $u->login, 'name' => (string) $u->name, 'avatar' => $u->getAvatarUrl()];
            }
        }

        return json($rows);
    }
}
