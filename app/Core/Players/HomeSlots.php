<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

final class HomeSlots
{
    public const STATUS = 'home.status';
    public const ATTENTION = 'home.attention';
    public const ACTIONS = 'home.actions';
    public const FEED = 'home.feed';
    public const ASIDE = 'home.aside';

    public const ALL = [
        self::STATUS,
        self::ATTENTION,
        self::ACTIONS,
        self::FEED,
        self::ASIDE,
    ];
}
