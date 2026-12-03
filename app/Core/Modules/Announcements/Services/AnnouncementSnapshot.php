<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Announcements\Services;

use DateTimeInterface;
use Flute\Core\Database\Entities\Announcement;

/**
 * An announcement as plain data: what the per-request rules read and what the
 * active-list cache stores. Times are unix seconds; texts stay raw (a string
 * or a JSON locale map, read with transValue()).
 */
final readonly class AnnouncementSnapshot
{
    /**
     * @param list<int>    $roles
     * @param list<string> $pages
     */
    public function __construct(
        public int $id,
        public string $type,
        public string $status,
        public ?string $title,
        public string $text,
        public ?string $afterText,
        public ?string $buttonLabel,
        public ?string $buttonUrl,
        public string $buttonStyle,
        public bool $buttonNewTab,
        public ?string $buttonIcon,
        public ?string $secondaryButtonLabel,
        public ?string $secondaryButtonUrl,
        public string $secondaryButtonStyle,
        public bool $secondaryButtonNewTab,
        public ?string $secondaryButtonIcon,
        public ?string $url,
        public ?string $icon,
        public ?string $image,
        public string $style,
        public ?int $countdownAt,
        public ?int $startsAt,
        public ?int $endsAt,
        public string $audience,
        public array $roles,
        public string $pagesMode,
        public array $pages,
        public bool $dismissible,
        public string $dismissScope,
        public int $priority,
        public string $trigger,
        public int $delay,
        public string $frequency,
    ) {
    }

    public static function of(Announcement $a): self
    {
        return new self(
            id: $a->id ?? 0,
            type: $a->type,
            status: $a->status,
            title: $a->title,
            text: $a->text,
            afterText: $a->afterText,
            buttonLabel: $a->buttonLabel,
            buttonUrl: $a->buttonUrl,
            buttonStyle: $a->buttonStyle,
            buttonNewTab: $a->buttonNewTab,
            buttonIcon: $a->buttonIcon,
            secondaryButtonLabel: $a->secondaryButtonLabel,
            secondaryButtonUrl: $a->secondaryButtonUrl,
            secondaryButtonStyle: $a->secondaryButtonStyle,
            secondaryButtonNewTab: $a->secondaryButtonNewTab,
            secondaryButtonIcon: $a->secondaryButtonIcon,
            url: $a->url,
            icon: $a->icon,
            image: $a->image,
            style: $a->style,
            countdownAt: self::ts($a->countdownAt),
            startsAt: self::ts($a->startsAt),
            endsAt: self::ts($a->endsAt),
            audience: $a->audience,
            roles: array_values(array_map(intval(...), $a->roles ?? [])),
            pagesMode: $a->pagesMode,
            pages: AnnouncementRules::patterns((string) $a->pages),
            dismissible: $a->dismissible,
            dismissScope: $a->dismissScope,
            priority: $a->priority,
            trigger: $a->popupTrigger,
            delay: $a->popupDelay,
            frequency: $a->frequency,
        );
    }

    /** Content version: a changed announcement shows again to those who dismissed it. */
    public function hash(): string
    {
        $content = [
            $this->type,
            $this->title,
            $this->text,
            $this->afterText,
            $this->buttonLabel,
            $this->buttonUrl,
            $this->image,
            $this->countdownAt,
        ];
        // Appended only when set, so an announcement saved before these fields keeps its token and stays dismissed.
        $added = array_filter(
            [
                $this->secondaryButtonLabel,
                $this->secondaryButtonUrl,
                $this->url,
                $this->icon,
                $this->buttonIcon,
                $this->secondaryButtonIcon,
            ],
            static fn(?string $v): bool => $v !== null,
        );
        if ($added !== []) {
            $content[] = $added;
        }

        return substr(md5((string) json_encode($content)), 0, 8);
    }

    public function token(): string
    {
        return $this->id . '-' . $this->hash();
    }

    private static function ts(?DateTimeInterface $date): ?int
    {
        return $date?->getTimestamp();
    }
}
