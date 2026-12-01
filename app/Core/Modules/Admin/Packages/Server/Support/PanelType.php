<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

/**
 * UI and credential descriptor per connection type; operations live on PanelProvider, not here.
 */
final class PanelType
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $logoView,
        public readonly string $credentialKind,
        public readonly ?string $fixedBaseUrl,
        public readonly string $descKey,
        // Per-type labels for url_user_key fields; otherwise generic admin-server.creds.*.
        public readonly ?string $userLabelKey = null,
        public readonly ?string $userHelpKey = null,
        public readonly ?string $secretLabelKey = null,
        public readonly ?string $secretHelpKey = null,
    ) {
    }

    public function userLabelKey(): string
    {
        return $this->userLabelKey ?? 'admin-server.creds.username.label';
    }

    public function userHelpKey(): string
    {
        return $this->userHelpKey ?? 'admin-server.creds.username.help';
    }

    public function secretLabelKey(): string
    {
        return $this->secretLabelKey ?? 'admin-server.creds.key.label';
    }

    public function secretHelpKey(): string
    {
        return $this->secretHelpKey ?? 'admin-server.creds.key.help';
    }

    public function isTokenOnly(): bool
    {
        return $this->credentialKind === PanelTypeCatalog::KIND_TOKEN;
    }
}
