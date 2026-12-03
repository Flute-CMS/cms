<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Contracts;

/** A command shown in /help under its own heading (a game's commands together) rather than with everyone's. */
interface HelpSection
{
    /** Translation key of the heading; commands with the same key share it. */
    public function section(): string;
}
