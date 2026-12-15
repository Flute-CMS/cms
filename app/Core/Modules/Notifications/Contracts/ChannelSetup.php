<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Contracts;

/** A channel the site has to set up first: the admin's notification settings lock its switch and link to the page that does it. */
interface ChannelSetup
{
    /** Admin page that sets the channel up; null once it is ready. */
    public function setupUrl(): ?string;
}
