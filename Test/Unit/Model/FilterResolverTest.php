<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Test\Unit\Model;

use DateTimeZone;
use Magento\Framework\App\RequestInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Slova\SalesReport\Model\ChannelSource;
use Slova\SalesReport\Model\FilterResolver;
use Slova\SalesReport\Model\LocalTime;
use Slova\SalesReport\Model\StatusSource;

class FilterResolverTest extends TestCase
{
    /**
     * Statuses orders have now: "received" appeared after the form was sent, "voided" is a canceled one,
     * "pending_payment" is left out by default without being canceled.
     */
    private const KNOWN = [
        'canceled' => 'Canceled',
        'complete' => 'Complete',
        'pending_payment' => 'Pending Payment',
        'processing' => 'Processing',
        'received' => 'Received',
        'voided' => 'Voided',
    ];

    /**
     * @param array<string, mixed> $params
     * @return string[]
     */
    private function statuses(array $params): array
    {
        $localTime = $this->createStub(LocalTime::class);
        $localTime->method('getZone')->willReturn(new DateTimeZone('Europe/Bucharest'));
        $localTime->method('today')->willReturn('2026-12-07');

        $statusSource = $this->createStub(StatusSource::class);
        $statusSource->method('getLabels')->willReturn(self::KNOWN);
        $statusSource->method('getCanceledStatuses')->willReturn(['canceled', 'voided']);
        $statusSource->method('getExcludedStatuses')->willReturn(['canceled', 'pending_payment', 'voided']);
        $statusSource->method('getDefaultStatuses')->willReturn(['complete', 'processing', 'received']);

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn([]);
        $channelSource = $this->createStub(ChannelSource::class);
        $channelSource->method('getChannels')->willReturn([]);

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
        );

        $filter = (new FilterResolver($localTime, $statusSource, $storeManager, $channelSource))->resolve($request);
        $this->assertSame(array_keys(self::KNOWN), $filter->shown);

        return $filter->statuses;
    }

    public function testAStatusThatAppearedAfterTheFormWasSentCounts(): void
    {
        $statuses = $this->statuses([
            'applied' => 1,
            'status' => ['complete', 'processing'],
            'shown' => ['canceled', 'complete', 'processing'],
        ]);

        $this->assertSame(['complete', 'processing', 'received'], $statuses);
    }

    public function testAnExcludedStatusThatAppearedLaterStaysOut(): void
    {
        $statuses = $this->statuses([
            'applied' => 1,
            'status' => ['complete', 'processing', 'received'],
            'shown' => ['canceled', 'complete', 'processing', 'received', 'voided'],
        ]);

        $this->assertSame(['complete', 'processing', 'received'], $statuses);
    }

    public function testAStatusUntickedInTheFormStaysOut(): void
    {
        $statuses = $this->statuses([
            'applied' => 1,
            'status' => ['complete'],
            'shown' => ['canceled', 'complete', 'pending_payment', 'processing', 'received', 'voided'],
        ]);

        $this->assertSame(['complete'], $statuses);
    }

    public function testNothingTickedStillMeansEveryStatus(): void
    {
        $this->assertSame([], $this->statuses(['applied' => 1, 'shown' => ['canceled', 'complete']]));
    }

    public function testLinksWithoutShownKeepTheirList(): void
    {
        $this->assertSame(
            ['complete', 'processing'],
            $this->statuses(['applied' => 1, 'status' => ['complete', 'processing']])
        );
    }

    public function testFirstVisitTakesTheDefaultSelection(): void
    {
        $this->assertSame(['complete', 'processing', 'received'], $this->statuses([]));
    }
}
