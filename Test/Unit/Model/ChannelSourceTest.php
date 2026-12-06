<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;
use Slova\SalesReport\Model\ChannelSource;

class ChannelSourceTest extends TestCase
{
    private const COLUMNS = ['orders', 'grand_total'];

    /**
     * @param string[] $installedCodes Payment methods that have a model in configuration
     * @return ChannelSource
     */
    private function source(array $installedCodes): ChannelSource
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(
            static fn (string $path): ?string => in_array(
                preg_replace('#^payment/(.+)/model$#', '$1', $path),
                $installedCodes,
                true
            ) ? 'Some\\Model' : null
        );

        return new ChannelSource($config, [
            'slova_trendyol' => 'Trendyol',
            'slova_emag' => 'eMAG',
            'emag_fbe' => 'eMAG',
        ]);
    }

    public function testGroupsPaymentMethodsIntoWebsiteAndMarketplaces(): void
    {
        $payments = [
            ['key' => 'cashondelivery', 'orders' => 10, 'grand_total' => 500.0],
            ['key' => 'slova_emag', 'orders' => 3, 'grand_total' => 150.0],
            ['key' => 'checkmo', 'orders' => 2, 'grand_total' => 80.0],
            ['key' => 'emag_fbe', 'orders' => 1, 'grand_total' => 60.0],
            ['key' => 'slova_trendyol', 'orders' => 4, 'grand_total' => 300.0],
        ];

        $rows = $this->source(['slova_trendyol', 'slova_emag'])->group($payments, self::COLUMNS, 'Own website');

        $this->assertSame(['Own website', 'Trendyol', 'eMAG'], array_column($rows, 'label'));
        $this->assertSame([12, 4, 4], array_column($rows, 'orders'));
        $this->assertSame([580.0, 300.0, 210.0], array_column($rows, 'grand_total'));
    }

    public function testInstalledMarketplaceWithoutOrdersIsAZeroRow(): void
    {
        $payments = [['key' => 'cashondelivery', 'orders' => 5, 'grand_total' => 100.0]];

        $rows = $this->source(['slova_trendyol'])->group($payments, self::COLUMNS, 'Own website');

        $this->assertSame(['Own website', 'Trendyol'], array_column($rows, 'label'));
        $this->assertSame([5, 0], array_column($rows, 'orders'));
    }

    public function testNoMarketplaceMeansNoChannelTable(): void
    {
        $payments = [['key' => 'cashondelivery', 'orders' => 5, 'grand_total' => 100.0]];

        $this->assertSame([], $this->source([])->group($payments, self::COLUMNS, 'Own website'));
    }

    public function testChannelsOfTheFilterAreTheWebsiteAndInstalledMarketplaces(): void
    {
        $this->assertSame(
            [ChannelSource::WEBSITE, 'Trendyol', 'eMAG'],
            $this->source(['slova_trendyol', 'emag_fbe'])->getChannels()
        );
        $this->assertSame([], $this->source([])->getChannels());
    }

    public function testOrdersOfAnUninstalledMarketplaceStillCount(): void
    {
        $payments = [['key' => 'slova_emag', 'orders' => 2, 'grand_total' => 40.0]];

        $rows = $this->source([])->group($payments, self::COLUMNS, 'Own website');

        $this->assertSame(['Own website', 'eMAG'], array_column($rows, 'label'));
        $this->assertSame([0, 2], array_column($rows, 'orders'));
    }
}
