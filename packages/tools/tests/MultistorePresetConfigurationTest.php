<?php
/**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the MIT License
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/MIT
 *
 * @author    George van Engers | PrestaHaven.com
 * @copyright Since 2026 George van Engers
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/ps-multistore.php';

/**
 * testing.json > multistore_configuration: global values of the module written before the configuration form is
 * tested per shop context, for a module whose own values per shop need a global mode (heavennewsletterbridge).
 */
final class MultistorePresetConfigurationTest extends TestCase
{
    public function testWithoutTheOptionNothingIsWritten(): void
    {
        self::assertSame(['values' => [], 'problems' => []], msPresetConfiguration(['module' => 'heavenfoo']));
        self::assertSame(['values' => [], 'problems' => []], msPresetConfiguration(['module' => 'heavenfoo', 'multistore_configuration' => []]));
    }

    public function testTakesTheKeysOfTheModuleAsText(): void
    {
        $preset = msPresetConfiguration(['module' => 'heavenfoo', 'multistore_configuration' => [
            'HEAVENFOO_SHOP_MODE' => 'per_shop', 'HEAVENFOO_LIMIT' => 5, 'HEAVENFOO_ON' => true, 'HEAVENFOO_OFF' => false, 'HEAVENFOO_RATE' => 1.5,
        ]]);

        self::assertSame([], $preset['problems']);
        self::assertSame(['HEAVENFOO_SHOP_MODE' => 'per_shop', 'HEAVENFOO_LIMIT' => '5', 'HEAVENFOO_ON' => '1', 'HEAVENFOO_OFF' => '0', 'HEAVENFOO_RATE' => '1.5'], $preset['values']);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalid(): array
    {
        return [
            'not an object' => [['module' => 'heavenfoo', 'multistore_configuration' => 'per_shop'], 'must be an object'],
            'key of another module' => [['module' => 'heavenfoo', 'multistore_configuration' => ['PS_SHOP_ENABLE' => '0']], "'PS_SHOP_ENABLE' is not a configuration key of the module"],
            'key of a module with the same start' => [['module' => 'heavenfoo', 'multistore_configuration' => ['HEAVENFOOBAR_X' => '1']], "'HEAVENFOOBAR_X' is not a configuration key"],
            'lower-case key' => [['module' => 'heavenfoo', 'multistore_configuration' => ['HEAVENFOO_mode' => '1']], "'HEAVENFOO_mode' is not a configuration key"],
            'list instead of keys' => [['module' => 'heavenfoo', 'multistore_configuration' => ['per_shop']], "'0' is not a configuration key"],
            'no module name' => [['multistore_configuration' => ['_X' => '1']], "'_X' is not a configuration key"],
            'value that is a list' => [['module' => 'heavenfoo', 'multistore_configuration' => ['HEAVENFOO_MODE' => ['a']]], 'the value of HEAVENFOO_MODE must be'],
            'value null' => [['module' => 'heavenfoo', 'multistore_configuration' => ['HEAVENFOO_MODE' => null]], 'the value of HEAVENFOO_MODE must be'],
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalid')]
    public function testRefusesWhatIsNotAValueOfTheModule(array $config, string $problem): void
    {
        $preset = msPresetConfiguration($config);

        self::assertSame([], $preset['values']);
        self::assertCount(1, $preset['problems']);
        self::assertStringContainsString($problem, $preset['problems'][0]);
    }

    public function testKeepsTheValidValuesNextToAProblem(): void
    {
        $preset = msPresetConfiguration(['module' => 'heavenfoo', 'multistore_configuration' => ['HEAVENFOO_MODE' => 'per_shop', 'OTHER_KEY' => '1']]);

        self::assertSame(['HEAVENFOO_MODE' => 'per_shop'], $preset['values']);
        self::assertCount(1, $preset['problems']);
    }
}
