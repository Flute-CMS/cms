<?php

declare(strict_types = 1);

namespace Flute\Core\Ai;

/** The one step that brings the assistant to this site. */
enum AiOffer: string
{
    case Key = 'key';
    case Install = 'install';
    case Enable = 'enable';
    case Subscribe = 'subscribe';
    case Settings = 'settings';

    /**
     * @param bool $bound a backend answers the AI seam
     * @param bool $installed its module is on this site
     * @param bool $withheld that module is kept off by its licence, so switching it on changes nothing
     */
    public static function pick(
        bool $bound,
        bool $installed,
        bool $withheld,
        bool $connected,
        bool $subscribed,
    ): self {
        return match (true) {
            !$bound && $installed && !$withheld => self::Enable,
            !$connected => self::Key,
            !$bound && !$installed => self::Install,
            !$subscribed => self::Subscribe,
            $bound => self::Settings,
            default => self::Enable,
        };
    }

    public function text(): string
    {
        return __('ai-offer.' . $this->value . '.text');
    }

    public function action(): string
    {
        return __('ai-offer.' . $this->value . '.action');
    }

    /** Opens in a new tab: every other step is a page of this admin panel. */
    public function external(): bool
    {
        return $this === self::Subscribe;
    }
}
