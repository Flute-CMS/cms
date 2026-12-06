<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Database\Entities\FooterSocial;

class FooterSocialService
{
    public const CACHE_KEY = 'flute.footer.social';

    public const CACHE_TAG = 'footer';

    protected const CACHE_TIME = 24 * 60 * 60;

    /** @var list<FooterSocial> */
    protected array $footerSocial;

    protected bool $performance;

    public function __construct()
    {
        $this->performance = (bool) is_performance();

        if ($this->performance) {
            $cached = cache()->callback(
                self::CACHE_KEY,
                fn() => $this->getFooterSocial(),
                self::CACHE_TIME,
                [self::CACHE_TAG],
            );
            $this->footerSocial = is_array($cached) ? array_values($cached) : $this->getFooterSocial();
        } else {
            $this->footerSocial = $this->getFooterSocial();
        }
    }

    public function add(FooterSocial $footerSocial): self
    {
        $this->footerSocial[] = $footerSocial;

        return $this;
    }

    /** @return list<FooterSocial> */
    public function all(): array
    {
        return $this->footerSocial;
    }

    /** @return list<FooterSocial> */
    protected function getFooterSocial(): array
    {
        return FooterSocial::query()->orderBy('position', 'ASC')->orderBy('id', 'ASC')->fetchAll();
    }
}
