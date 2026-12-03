<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Events;

use Flute\Admin\UI\Action\ActionResult;

/**
 * Serializes an {@see ActionResult} into HTMX headers. Repeated events become lists so none are dropped.
 * Navigation uses HX-Location / HX-Redirect and must travel on a 2xx response, never a 3xx.
 */
final class EventSerializer
{
    /**
     * @return array<string, mixed>
     */
    public function toTriggerArray(ActionResult $result): array
    {
        $operations = $result->operations();

        $counts = [];
        foreach ($operations as $op) {
            $counts[$op['event']] = ( $counts[$op['event']] ?? 0 ) + 1;
        }

        /** @var array<string, mixed> $grouped */
        $grouped = [];
        foreach ($operations as $op) {
            $event = $op['event'];

            if ($counts[$event] === 1) {
                $grouped[$event] = $op['payload'];
                continue;
            }

            if (!isset($grouped[$event]) || !is_array($grouped[$event])) {
                $grouped[$event] = [];
            }

            /** @var array<int, mixed> $payloads */
            $payloads = $grouped[$event];
            $payloads[] = $op['payload'];
            $grouped[$event] = $payloads;
        }

        // A translatable value was saved: the sidebar's "untranslated" badge refreshes in place.
        if (\Flute\Core\Localization\LocaleText::changed()) {
            $grouped['flute:i18n.changed'] = [];
        }

        return $grouped;
    }

    public function toTriggerHeader(ActionResult $result): ?string
    {
        $trigger = $this->toTriggerArray($result);

        if ($trigger === []) {
            return null;
        }

        // HX-Trigger values are ISO-8859-1 per spec: raw UTF-8 decodes as mojibake, so non-ASCII is escaped as JSON unicode escapes.
        return json_encode($trigger, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array<string, string>
     */
    public function toHeaders(ActionResult $result): array
    {
        /** @var array<string, string> $headers */
        $headers = [];

        $trigger = $this->toTriggerHeader($result);
        if ($trigger !== null) {
            $headers['HX-Trigger'] = $trigger;
        }

        $redirect = $result->getRedirect();
        if (is_string($redirect)) {
            $headers['HX-Redirect'] = $redirect;
        }

        $location = $result->getLocation();
        if (is_string($location)) {
            $headers['HX-Location'] = $location;
        }

        return $headers;
    }
}
