<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Components\Cells;

use Closure;
use Flute\Admin\UI\Support\UrlSanitizer;
use Flute\Core\Support\CoerciveCall;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;

class BadgeLink extends Component
{
    public string $value;

    public string $url;

    public object $_row;

    public string $badgeClass;

    /**
     * @param string $value      Cell value (will be substituted in badge text).
     * @param string|Closure $url Link address. If a string is passed and it contains a placeholder `%s`, it will be replaced with the value.
     *                             If a closure is passed, it will be called with the value as an argument.
     * @param string $badgeClass CSS‑class for badge (default is «badge-primary»).
     */
    public function __construct(string $value, object $_row, string|Closure $url, string $badgeClass = 'primary')
    {
        $this->value = $value;
        $this->_row = $_row;

        if ($url instanceof Closure) {
            $url = (string) CoerciveCall::invoke($url, $value);
        }

        if (str_contains($url, '%s')) {
            $url = sprintf($url, $value);
        }

        $row = $this->_row instanceof \Traversable ? $this->_row : get_object_vars($this->_row);

        foreach ($row as $key => $field) {
            if (!is_object($field) && !is_array($field)) {
                $url = str_replace(":{$key}", (string) $field, $url);
            }

            if (is_object($field) || is_array($field)) {
                $parts = explode('.', (string) $key);
                if (count($parts) > 1) {
                    $current = $field;
                    $path = '';
                    foreach ($parts as $part) {
                        $path .= ( $path ? '.' : '' ) . $part;
                        if (is_object($current) && isset($current->$part)) {
                            $current = $current->$part;
                        } elseif (is_array($current) && isset($current[$part])) {
                            $current = $current[$part];
                        }
                    }
                    if (!is_object($current) && !is_array($current)) {
                        $url = str_replace(":{$path}", (string) $current, $url);
                    }
                }
            }
        }

        $this->url = $url;
        $this->badgeClass = $badgeClass;
    }

    /**
     * @return HtmlString
     */
    public function render()
    {
        // Row values are substituted into the url, so it is untrusted: escaped, and no script schemes.
        $href = htmlspecialchars(UrlSanitizer::clean($this->url) ?? '#', ENT_QUOTES, 'UTF-8');

        if (str_contains($this->url, 'http')) {
            return new HtmlString(sprintf(
                '<a href="%s" class="badge %s" target="_blank" rel="noopener noreferrer">%s</a>',
                $href,
                htmlspecialchars($this->badgeClass, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($this->value, ENT_QUOTES, 'UTF-8'),
            ));
        }

        return new HtmlString(sprintf(
            '<a href="%s" class="badge %s" hx-include="none" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">%s</a>',
            $href,
            htmlspecialchars($this->badgeClass, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($this->value, ENT_QUOTES, 'UTF-8'),
        ));
    }
}
