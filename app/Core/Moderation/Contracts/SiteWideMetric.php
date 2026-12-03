<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

/**
 * A staff metric whose numbers are not kept per server (site moderation, a queue): with a report per server it is
 * counted only in the period over every server, never once per server.
 */
interface SiteWideMetric extends StaffMetric
{
}
