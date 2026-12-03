# Admin UI runtime — dirty guard only

The generic `FluteAdminUI` runtime (eventbus, surface-manager, toast-manager,
focus-trap, shortcut-manager, component-reloader) was removed 2026-08-06: it was
never enqueued by any view, so `window.FluteAdminUI.toasts` / `.surfaces` were
always undefined and every consumer branch was dead.

What remains: `dirty-guard.js`, loaded standalone from
`Resources/views/ui/shell-chrome.blade.php`. It owns `window.FluteAdminUI.dirty`
and is consumed by `UI/Resources/assets/admin-savebar.js` and `admin-tables-*.js`.

Surfaces, toasts and tables are served by `UI/Resources/assets/*` (shell-*.js,
admin-tables-*.js, admin-fieldkit.js) and by the core kit (`app/Core/UI/Resources/assets/kit/`).
