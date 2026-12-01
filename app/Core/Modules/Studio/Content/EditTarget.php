<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content;

use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;

final class EditTarget implements EditSurface
{
    public const PERMISSION = 'sections.edit';

    public const PUBLISH = 'sections.publish';

    public const THEME = 'sections.theme';

    private const HOME = 'home';

    private function __construct(
        private readonly SectionPage $entity,
    ) {
    }

    public static function allowed(): bool
    {
        return function_exists('user') && user()->isLoggedIn() && user()->can(self::PERMISSION);
    }

    public static function current(): ?self
    {
        if (!function_exists('request')) {
            return null;
        }

        $path = request()->getPathInfo() ?: '/';
        // An admin request made from the Studio dock (the AI run): the page is the one it was sent from.
        $referer = (string) request()->headers->get('referer', '');

        if (str_starts_with($path, '/admin/') && parse_url($referer, PHP_URL_HOST) === request()->getHost()) {
            $path = (string) parse_url($referer, PHP_URL_PATH);
        }

        return self::at($path);
    }

    public static function at(string $path): ?self
    {
        if (!self::allowed()) {
            return null;
        }

        $slug = trim((string) parse_url(trim($path), PHP_URL_PATH), '/');
        $slug = $slug === '' ? self::HOME : $slug;

        if (str_contains($slug, '/')) {
            return null;
        }

        /** @var SlugMap $slugs */
        $slugs = app(SlugMap::class);
        $id = $slugs->resolve($slug) ?? $slugs->draftOnly($slug);

        return $id === null ? null : self::of($id);
    }

    public static function of(int $id): ?self
    {
        if ($id < 1) {
            return null;
        }

        $page = SectionPage::query()->where('id', $id)->fetchOne();

        return $page instanceof SectionPage ? new self($page) : null;
    }

    public function page(): SectionPage
    {
        return $this->entity;
    }

    public function id(): int
    {
        return $this->entity->id;
    }

    public function zone(): string
    {
        return '';
    }

    public function revision(): int
    {
        return $this->entity->revision;
    }

    public function name(): string
    {
        $title = $this->draft()['meta']['title'] ?? '';

        return is_string($title) && $title !== '' ? $title : $this->entity->name;
    }

    public function draft(): array
    {
        return $this->entity->draft;
    }

    public function published(): array
    {
        return is_array($this->entity->published) ? $this->entity->published : [];
    }

    public function isPublished(): bool
    {
        return $this->entity->published !== null;
    }

    /** The document title is the page name everywhere else, so the two never drift. */
    public function saveDraft(array $doc, int $revision): int
    {
        $title = $doc['meta']['title'] ?? null;

        return app(SectionPageService::class)->saveDraft(
            $this->id(),
            $doc,
            $revision,
            is_string($title) && trim($title) !== '' ? $title : null,
        );
    }

    public function publishDraft(int $revision): int
    {
        return app(SectionPageService::class)->publish($this->id(), $revision);
    }

    public function discardDraft(int $revision): int
    {
        return app(SectionPageService::class)->discardDraft($this->id(), $revision);
    }

    public function reload(): ?EditSurface
    {
        return self::of($this->id());
    }
}
