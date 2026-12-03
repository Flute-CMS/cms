<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai;

use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsProviderInterface;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Core\Ai\Capabilities\Support\SettingsWrite;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SettingsWriteTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
    }

    private function provider(): SettingsProviderInterface
    {
        return new class() implements SettingsProviderInterface {
            public function register(SettingsRegistry $registry): void
            {
                $registry->register(
                    SettingDefinition::make('demo.limit')
                        ->section('demo')
                        ->control('number')
                        ->props([
                            'min' => 1,
                            'max' => 10,
                        ]),
                    SettingDefinition::make('demo.title')->section('demo')->control('text'),
                    SettingDefinition::make('demo.cover')->section('demo')->control('media'),
                    SettingDefinition::make('demo.slug')->section('demo')->address('demo'),
                    SettingDefinition::make('demo.on')->section('demo')->control('switch'),
                    SettingDefinition::make('demo.look')
                        ->section('demo')
                        ->control('buttongroup')
                        ->options(['grid' => 'Grid', 'list' => 'List']),
                    SettingDefinition::make('demo.kinds')
                        ->section('demo')
                        ->control('chips')
                        ->options(['a' => 'A', 'b' => 'B']),
                    SettingDefinition::make('demo.must')
                        ->section('demo')
                        ->control('multiselect')
                        ->required()
                        ->options([3 => 'Three']),
                    SettingDefinition::make('demo.rows')
                        ->section('demo')
                        ->control('repeater')
                        ->props([
                            'columns' => [['key' => 'code', 'type' => 'text', 'required' => true], ['key' => 'note']],
                        ]),
                );
            }
        };
    }

    public function testNumberOutsideTheRangeIsRefusedNotClamped(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('limit: at most 10 (got 50)');
        SettingsWrite::set($this->provider(), 'demo', 'limit', 50);
    }

    public function testNumberBelowTheRangeIsRefused(): void
    {
        $this->expectExceptionMessage('limit: at least 1 (got 0)');
        SettingsWrite::set($this->provider(), 'demo', 'limit', 0);
    }

    public function testTrueIsNoNumber(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SettingsWrite::set($this->provider(), 'demo', 'limit', true);
    }

    public function testLocaleOnAPlainSettingIsRefused(): void
    {
        $this->expectExceptionMessage('title: not translatable');
        SettingsWrite::set($this->provider(), 'demo', 'title', 'Hi', 'en');
    }

    public function testRowsAreCheckedAsTheScreenChecksThem(): void
    {
        $this->expectExceptionMessage('rows: validator.rows.required');
        SettingsWrite::set($this->provider(), 'demo', 'rows', [['code' => '', 'note' => 'no code']]);
    }

    public function testRowsOnlyGoToARepeater(): void
    {
        $this->expectExceptionMessage('title: takes one value, not a list');
        SettingsWrite::set($this->provider(), 'demo', 'title', [['code' => 'x']]);
    }

    public function testAPictureIsAPathNotMarkup(): void
    {
        $this->expectExceptionMessage('cover: an image path');
        SettingsWrite::set($this->provider(), 'demo', 'cover', "x') ; background:url('//evil");
    }

    public function testAChoiceIsOneOfItsOptions(): void
    {
        $this->expectExceptionMessage('look: one of: grid, list');
        SettingsWrite::set($this->provider(), 'demo', 'look', 'cards');
    }

    public function testChipsTakeAListOfTheirOptions(): void
    {
        $this->expectExceptionMessage('kinds: one of: a, b');
        SettingsWrite::set($this->provider(), 'demo', 'kinds', ['a', 'z']);
    }

    public function testOneNumberForAMultiChoiceIsTakenAsAListOfOne(): void
    {
        $this->expectExceptionMessage('kinds: one of: a, b');
        SettingsWrite::set($this->provider(), 'demo', 'kinds', 7);
    }

    public function testARequiredMultiChoiceCannotBeCleared(): void
    {
        $this->expectExceptionMessage('must: required, cannot be cleared');
        SettingsWrite::set($this->provider(), 'demo', 'must', null);
    }

    public function testABatchIsRefusedWholeBeforeAnyWrite(): void
    {
        $this->expectExceptionMessage('limit: at most 10');
        SettingsWrite::apply($this->provider(), 'demo', ['title' => 'Fine', 'limit' => 99]);
    }

    public function testTheAddressStaysOnTheScreen(): void
    {
        $this->expectExceptionMessage('No setting "slug"');
        SettingsWrite::set($this->provider(), 'demo', 'slug', 'elsewhere');
    }

    public function testASwitchTakesTrueOrFalse(): void
    {
        $this->expectExceptionMessage('on: true or false');
        SettingsWrite::apply($this->provider(), 'demo', ['on' => 'perhaps']);
    }

    public function testAnEmptyBatchIsRefused(): void
    {
        $this->expectExceptionMessage('Nothing to change.');
        SettingsWrite::apply($this->provider(), 'demo', []);
    }
}
