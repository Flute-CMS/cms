<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Widgets {
    // @mago-expect lint:function-name
    function transValue(mixed $value): string
    {
        return function_exists('\\transValue') ? \transValue($value) : (string) $value;
    }

    function view(string $name, array $data = []): object
    {
        if ($name !== 'flute::widgets.editor') {
            return \view($name, $data);
        }

        return new class($data['html']) {
            public function __construct(
                private readonly string $html,
            ) {
            }

            public function render(): string
            {
                return $this->html;
            }
        };
    }
}

namespace Flute\Tests\Unit\CoreModules\Page {
    use Flute\Core\Modules\Page\Widgets\EditorWidget;
    use Flute\Tests\Support\FluteTestCase;

    final class EditorWidgetTest extends FluteTestCase
    {
        public function test_stored_content_is_sanitized_before_every_visitor_sees_it(): void
        {
            $html = (string) ( new EditorWidget() )->render([
                'content' =>
                    '<p>Hi <strong>all</strong></p><script>alert(1)</script><img src=x onerror=alert(2)>'
                        . '<a href="javascript&colon;alert(3)">x</a>',
            ]);

            self::assertStringContainsString('<strong>all</strong>', $html);
            self::assertStringNotContainsString('<script', $html);
            self::assertStringNotContainsString('onerror', $html);
            self::assertStringNotContainsString('javascript', $html);
        }
    }
}
