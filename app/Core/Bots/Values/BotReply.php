<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Values;

use DateTimeInterface;
use Flute\Core\Surfaces\Values\Field;

/**
 * What a command answers, with no platform in it: each bot draws it in its own
 * current message format.
 */
final class BotReply
{
    public const TONE_NEUTRAL = 'neutral';
    public const TONE_GOOD = 'good';
    public const TONE_WARN = 'warn';
    public const TONE_BAD = 'bad';

    public string $title = '';

    /** @var list<string> plain paragraphs */
    public array $text = [];

    /** @var list<array{label: string, value: string, at: ?DateTimeInterface, heading: bool}> */
    public array $facts = [];

    /** @var list<list<BotButton>> rows */
    public array $buttons = [];

    public ?string $image = null;

    public string $tone = self::TONE_NEUTRAL;

    public string $footer = '';

    /** Only the caller sees it, also in a group or a server channel. */
    public bool $private = false;

    /** Redraw the message the pressed button sits on instead of sending a new one. */
    public bool $replace = false;

    /** @var list<Field> asked before the command runs again with `$formButton` */
    public array $form = [];

    public string $formButton = '';

    /** @var array<string, string> */
    public array $formArgs = [];

    public static function make(string $title = '', string ...$text): self
    {
        $reply = new self();
        $reply->title = $title;
        $reply->text = array_values($text);

        return $reply;
    }

    /**
     * Ask for input first: the command is called again with {@see BotRequest::$button} =
     * `$button` and the answers in its arguments. `$title` names the form.
     *
     * @param list<Field> $fields
     * @param array<string, string> $args carried over to that call
     */
    public static function ask(string $title, string $button, array $fields, array $args = []): self
    {
        $reply = self::make($title);
        $reply->form = array_values($fields);
        $reply->formButton = $button;
        $reply->formArgs = $args;
        $reply->private = true;

        return $reply;
    }

    public function line(string $text): self
    {
        $this->text[] = $text;

        return $this;
    }

    /** A "label — value" row; `$at` shows the moment in the reader's own time zone. */
    public function fact(string $label, string $value, ?DateTimeInterface $at = null): self
    {
        $this->facts[] = ['label' => $label, 'value' => $value, 'at' => $at, 'heading' => false];

        return $this;
    }

    public function section(string $title): self
    {
        $this->facts[] = ['label' => $title, 'value' => '', 'at' => null, 'heading' => true];

        return $this;
    }

    /** One row of buttons. */
    public function buttons(BotButton ...$buttons): self
    {
        if ($buttons !== []) {
            $this->buttons[] = array_values($buttons);
        }

        return $this;
    }

    public function image(?string $url): self
    {
        $this->image = $url !== null && preg_match('#\Ahttps?://#i', $url) === 1 ? $url : null;

        return $this;
    }

    public function tone(string $tone): self
    {
        $this->tone = $tone;

        return $this;
    }

    public function footer(string $footer): self
    {
        $this->footer = $footer;

        return $this;
    }

    public function private(bool $private = true): self
    {
        $this->private = $private;

        return $this;
    }

    public function replace(bool $replace = true): self
    {
        $this->replace = $replace;

        return $this;
    }
}
