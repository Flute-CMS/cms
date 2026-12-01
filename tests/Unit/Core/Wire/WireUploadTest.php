<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Wire\WireEngine;
use Flute\Core\Wire\WireUpload;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** A file posted to a wire action reaches it beside the input and is checked by content and size on the server. */
final class WireUploadTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** @var list<string> */
    private array $temp = [];

    protected function tearDown(): void
    {
        foreach ($this->temp as $path) {
            @unlink($path);
        }
    }

    public function test_a_png_within_the_limit_reaches_the_action(): void
    {
        $result = $this->post(['picture' => $this->upload((string) base64_decode(self::PNG, true), 'face.png')]);

        self::assertTrue($result->isOk());
        self::assertSame('stored 70', $this->toast($result));
    }

    public function test_size_and_type_are_refused_beside_the_field_whatever_the_name_says(): void
    {
        $big = $this->post(['picture' => $this->upload(str_repeat("\x89PNG", 100), 'big.png')]);
        self::assertSame(['picture'], array_keys($this->errors($big)));
        self::assertStringStartsWith('validator.upload.size', $this->errors($big)['picture'][0]);

        $text = $this->post(['picture' => $this->upload('<?php echo 1;', 'face.png')]);
        self::assertStringStartsWith('validator.upload.type', $this->errors($text)['picture'][0]);

        $broken = $this->post(['picture' => new UploadedFile(__FILE__, 'x.png', null, UPLOAD_ERR_PARTIAL, true)]);
        self::assertStringStartsWith('validator.upload.failed', $this->errors($broken)['picture'][0]);

        $ini = $this->post(['picture' => new UploadedFile(__FILE__, 'x.png', null, UPLOAD_ERR_INI_SIZE, true)]);
        self::assertStringStartsWith('validator.upload.size', $this->errors($ini)['picture'][0]);
    }

    public function test_no_file_is_for_the_action_to_judge_and_a_derived_context_keeps_the_files(): void
    {
        self::assertSame('nothing', $this->toast($this->post([])));

        $context = PageContext::permissive(['a' => 1], [], ['picture' => $this->upload('x', 'x.txt')]);
        self::assertNotNull($context->withInput(['b' => 2])->file('picture'));
        self::assertNull($context->file('other'));
    }

    /** @param array<string, mixed> $files */
    private function post(array $files): ActionResult
    {
        $actions = ( new ActionRegistry() )->register(ActionDescriptor::make(
            'avatar',
        )->handler(static function (PageContext $ctx): ActionResult {
            [$file, $why] = WireUpload::take($ctx, 'picture', 100, ['image/png']);
            if ($why !== null) {
                return ActionResult::make()->validationErrors(['picture' => [$why]]);
            }

            return ActionResult::make()->toast($file === null ? 'nothing' : 'stored ' . $file->getSize());
        }));

        return WireEngine::executor()->execute($actions, 'avatar', PageContext::permissive([], [], $files));
    }

    private function upload(string $bytes, string $name): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'wire');
        file_put_contents($path, $bytes);
        $this->temp[] = $path;

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    private function toast(ActionResult $result): string
    {
        foreach ($result->operations() as $operation) {
            if ($operation['event'] === 'flute:toast') {
                return (string) $operation['payload']['message'];
            }
        }

        return '';
    }

    /** @return array<string, list<string>> */
    private function errors(ActionResult $result): array
    {
        foreach ($result->operations() as $operation) {
            if ($operation['event'] === 'flute:form.errors') {
                return $operation['payload']['errors'];
            }
        }

        return [];
    }
}
