<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Surface\Contracts;

use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;

/**
 * Server-side host for a lazily-opened, record-scoped admin surface, resolved on demand by id.
 * Read-side IDOR gate: SurfaceController resolves the record (resolveRecord) and checks recordAbility BEFORE any render,
 * so `?_surface=user.edit&id=<foreign>` cannot leak another record's form.
 * Identity is ALWAYS taken from the trusted route/query PK (PageContext::input/
 * routeParam), never from POST body — so a computed surface can never be spoofed.
 * The registry ({@see \Flute\Admin\UI\Surface\AdminSurfaceRegistry}) is the
 * allow-list: an unregistered id resolves to null → 404.
 */
interface AdminSurface
{
    public function id(): string;

    /**
     * Page-level guard, in addition to the `can:admin` middleware; per-action and per-record permissions are checked separately.
     */
    public function authorize(PageContext $context): bool;

    /**
     * Named server actions this surface exposes. Only names registered here can
     * be dispatched — there is no path from an arbitrary `?_action=` to an
     * arbitrary method.
     */
    public function actions(PageContext $context): ActionRegistry;

    /**
     * Resolve the record this surface operates on, from the TRUSTED route/query
     * PK only. Return null when the surface is not record-scoped, or when the
     * id is missing / the record does not exist (controller maps null to 404
     * when a {@see recordAbility} is declared).
     */
    public function resolveRecord(PageContext $context): ?object;

    /**
     * Ability the resolved record must satisfy (e.g. `users.edit`), enforced via
     * AdminAuthorization::authorizeRecord BEFORE render. Return null for surfaces
     * with no per-record gate (the page-level {@see authorize} still applies).
     */
    public function recordAbility(): ?string;

    /**
     * String permission used as the fallback when no policy is registered for
     * the record's ability (parity with the existing permission). Null = no
     * fallback.
     */
    public function recordFallbackPermission(): ?string;

    /**
     * Render the surface body; built lazily on open, never at row render. Return null to signal 404.
     */
    public function render(PageContext $context): ?string;
}
