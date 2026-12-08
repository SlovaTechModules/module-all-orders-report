<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Magento\Sales\Model\ResourceModel\Order\Status\CollectionFactory as StatusCollectionFactory;
use PHPUnit\Framework\TestCase;
use Slova\SalesReport\Model\StatusSource;

class StatusSourceTest extends TestCase
{
    /**
     * Statuses per state of a store with a custom "payment failed" status and a custom return status.
     */
    private const STATES = [
        'canceled' => ['canceled' => 'Canceled'],
        'closed' => ['closed' => 'Closed', 'returned' => 'Returned'],
        'holded' => ['holded' => 'On Hold'],
        'pending_payment' => ['pending_payment' => 'Pending Payment', 'payment_failed' => 'Payment Failed'],
        'payment_review' => ['payment_review' => 'Payment Review'],
        'processing' => ['processing' => 'Processing'],
    ];

    /**
     * @param array<string, mixed> $config path => value
     */
    private function source(array $config): StatusSource
    {
        $orderConfig = $this->createStub(OrderConfig::class);
        $orderConfig->method('getStateStatuses')->willReturnCallback(
            static fn ($state): array => self::STATES[$state] ?? []
        );
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn ($path): mixed => $config[$path] ?? null
        );

        return new StatusSource(
            $this->createStub(StatusCollectionFactory::class),
            $orderConfig,
            $this->createStub(ResourceConnection::class),
            $scopeConfig
        );
    }

    private function excluded(mixed $configValue): array
    {
        $excluded = $this->source([StatusSource::XML_PATH_EXCLUDED => $configValue])->getExcludedStatuses();
        sort($excluded);

        return $excluded;
    }

    private function lost(mixed $configValue): array
    {
        $lost = $this->source([StatusSource::XML_PATH_LOST => $configValue])->getLostStatuses();
        sort($lost);

        return $lost;
    }

    public function testNotConfiguredTheMoneyOfCanceledAndClosedOrdersIsLost(): void
    {
        $this->assertSame(['canceled', 'closed', 'returned'], $this->lost(null));
    }

    public function testConfiguredLostListIsTakenAsIs(): void
    {
        $this->assertSame(
            ['canceled', 'payment_failed', 'returned'],
            $this->lost('returned, payment_failed,canceled')
        );
        $this->assertSame([], $this->lost(''));
    }

    public function testTheTwoListsAreSetApart(): void
    {
        $source = $this->source([
            StatusSource::XML_PATH_EXCLUDED => 'preorder',
            StatusSource::XML_PATH_LOST => 'returned',
        ]);
        $this->assertSame(['preorder'], $source->getExcludedStatuses());
        $this->assertSame(['returned'], $source->getLostStatuses());
    }

    public function testNotConfiguredLeavesOutTheStatesWhoseMoneyIsNotCollected(): void
    {
        $this->assertSame(
            ['canceled', 'closed', 'holded', 'payment_failed', 'payment_review', 'pending_payment', 'returned'],
            $this->excluded(null)
        );
    }

    public function testSavedEmptyLeavesOutNothing(): void
    {
        $this->assertSame([], $this->excluded(''));
    }

    public function testConfiguredListIsTakenAsIs(): void
    {
        $this->assertSame(['canceled', 'preorder'], $this->excluded('preorder,canceled'));
    }
}
