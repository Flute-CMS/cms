<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Htmx;

use Symfony\Component\HttpFoundation\HeaderBag;

class HtmxRequest
{
    public const HX_BOOSTED = 'HX-Boosted';

    public const HX_CURRENT_URL = 'HX-Current-URL';

    public const HX_HISTORY_RESTORE_REQUEST = 'HX-History-Restore-Request';

    public const HX_PROMPT = 'HX-Prompt';

    public const HX_REQUEST = 'HX-Request';

    public const HX_PRELOADED = 'HX-Preloaded';

    public const HX_TARGET = 'HX-Target';

    public const HX_TRIGGER = 'HX-Trigger';

    public const HX_TRIGGER_NAME = 'HX-Trigger-Name';

    public const X_FLUTE_PREFETCH = 'X-Flute-Prefetch';

    protected HeaderBag $headers;

    public function __construct(HeaderBag $headers)
    {
        $this->headers = $headers;
    }

    public function getCurrentUrl(): ?string
    {
        return $this->headers->get(self::HX_CURRENT_URL);
    }

    public function getPromptResponse(): ?string
    {
        return $this->headers->get(self::HX_PROMPT);
    }

    public function getTarget(): ?string
    {
        return $this->headers->get(self::HX_TARGET);
    }

    public function getTriggerId(): ?string
    {
        return $this->headers->get(self::HX_TRIGGER);
    }

    public function getTriggerName(): ?string
    {
        return $this->headers->get(self::HX_TRIGGER_NAME);
    }

    public function isBoosted(): bool
    {
        return filter_var($this->headers->get(self::HX_BOOSTED, 'false'), FILTER_VALIDATE_BOOLEAN);
    }

    public function isHistoryRestoreRequest(): bool
    {
        return filter_var($this->headers->get(self::HX_HISTORY_RESTORE_REQUEST, 'false'), FILTER_VALIDATE_BOOLEAN);
    }

    public function isHtmxRequest(): bool
    {
        return filter_var($this->headers->get(self::HX_REQUEST, 'false'), FILTER_VALIDATE_BOOLEAN);
    }

    public function isPrefetch(): bool
    {
        return (
            filter_var($this->headers->get(self::X_FLUTE_PREFETCH, 'false'), FILTER_VALIDATE_BOOLEAN)
            // The browser's own read-ahead of a full page (speculation rules).
            || str_contains(strtolower((string) $this->headers->get('Sec-Purpose', '')), 'prefetch')
            || filter_var($this->headers->get(self::HX_PRELOADED, 'false'), FILTER_VALIDATE_BOOLEAN)
        );
    }

    /**
     * True when the layout shell (navbar, footer, sidebar frame) must not be rendered — only the swap target (e.g. #main).
     */
    public function omitsLayoutShell(): bool
    {
        return $this->isHtmxRequest() || $this->isBoosted();
    }
}
